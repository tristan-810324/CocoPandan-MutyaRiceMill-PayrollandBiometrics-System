<?php
declare(strict_types=1);

/**
 * Payroll engine (docs/system-flow.md section 7).
 *
 * Period flow: open -> draft (computed, Finance review) -> submitted
 *              -> finalized (Owner approved, locked) -> released
 *
 * Pay of one person in a period:
 *   basic pay        = daily rate x scheduled workdays (+ hours worked on days without a schedule)
 *   less             = absences, unpaid leave, late and undertime (per minute)
 *   plus             = holiday premiums, rest-day work, approved overtime, night differential,
 *                      allowance per day worked, Finance adjustments, leave conversion (final pay),
 *                      13th month (December 16-31 period and final pay)
 *   gross pay        = basic - less + plus
 *   deductions       = SSS, PhilHealth, Pag-IBIG (monthly, split per cutoff), withholding tax,
 *                      cash advance installments, other deductions
 *   net pay          = gross - deductions
 */
final class Payroll
{
    public const EDITABLE = ['open', 'draft'];
    public const WARNING_CODES = ['missing_punch', 'pending_corrections', 'pending_ot', 'pending_leave', 'needs_review', 'future_days', 'no_schedule', 'no_rate', 'above_cap', 'negative_net', 'high_net', 'unmatched_punches'];

    // -----------------------------------------------------------------
    // Periods
    // -----------------------------------------------------------------

    /** Halves of a month: [[start, end, pay date], ...]. Pay dates: 15th and 30th (last day in February). */
    public static function halvesOf(string $anyDate): array
    {
        $ym = substr($anyDate, 0, 7);
        $last = (int) date('t', strtotime($ym . '-01'));
        return [
            [$ym . '-01', $ym . '-15', $ym . '-15'],
            [$ym . '-16', $ym . '-' . sprintf('%02d', $last), $ym . '-' . sprintf('%02d', min(30, $last))],
        ];
    }

    /** Next pay date on or after a date (15th and 30th), or null. */
    public static function nextPayDate(?string $from = null): ?string
    {
        $from = $from ?? today();
        $month = substr($from, 0, 7) . '-01';
        foreach ([$month, date('Y-m-01', strtotime($month . ' +1 month'))] as $m) {
            foreach (self::halvesOf($m) as [$start, $end, $pay]) {
                if ($pay >= $from) {
                    return $pay;
                }
            }
        }
        return null;
    }

    /** Creates the periods of the previous and the current month when missing. */
    public static function ensurePeriods(?string $date = null): int
    {
        $date = $date ?? today();
        $created = 0;
        foreach ([date('Y-m-01', strtotime(substr($date, 0, 7) . '-01 -1 month')), substr($date, 0, 7) . '-01'] as $month) {
            foreach (self::halvesOf($month) as [$start, $end, $pay]) {
                $n = DB::exec('INSERT IGNORE INTO payroll_periods (period_start, period_end, pay_date) VALUES (?, ?, ?)', [$start, $end, $pay]);
                if ($n > 0) {
                    $created++;
                    Audit::log('payroll.period_opened', 'Payroll period ' . $start . ' to ' . $end . ' opened', 'payroll_period', (int) DB::value('SELECT id FROM payroll_periods WHERE period_start = ? AND period_end = ?', [$start, $end]));
                }
            }
        }
        return $created;
    }

    public static function period(int $id): ?array
    {
        return DB::one('SELECT * FROM payroll_periods WHERE id = ?', [$id]);
    }

    public static function periodLabel(array $p): string
    {
        return fmt_date((string) $p['period_start'], 'M j') . ' – ' . fmt_date((string) $p['period_end']);
    }

    /** People on the payroll of a period. */
    public static function people(array $period, ?int $onlyUser = null): array
    {
        $sql = "SELECT u.id, u.full_name, u.email, u.language, u.status, u.role, e.*
                FROM users u JOIN employees e ON e.user_id = u.id
                WHERE u.role IN ('admin','finance','employee')
                  AND e.start_date <= ? AND (e.last_day IS NULL OR e.last_day >= ?)
                  AND (u.status <> 'deactivated' OR e.last_day IS NOT NULL)";
        $params = [(string) $period['period_end'], (string) $period['period_start']];
        if ($onlyUser !== null) {
            $sql .= ' AND u.id = ?';
            $params[] = $onlyUser;
        }
        return DB::all($sql . ' ORDER BY u.full_name', $params);
    }

    // -----------------------------------------------------------------
    // Compute
    // -----------------------------------------------------------------

    /** Computes (or recomputes) a period. Returns ['ok' => bool, 'error' => ?key, 'count' => int]. */
    public static function compute(int $periodId, ?int $actorId = null, ?int $onlyUser = null): array
    {
        $period = self::period($periodId);
        if ($period === null) {
            return ['ok' => false, 'error' => 'common.err_not_found', 'count' => 0];
        }
        if (!in_array($period['status'], self::EDITABLE, true)) {
            return ['ok' => false, 'error' => 'payroll.err_not_editable', 'count' => 0];
        }
        $from = (string) $period['period_start'];
        $to = (string) $period['period_end'];
        $people = self::people($period, $onlyUser);
        $ids = array_map(static fn ($p) => (int) $p['id'], $people);

        $book = Schedule::load($ids, add_days($from, -10), $to);
        $att = [];
        if ($ids) {
            foreach (DB::all(
                'SELECT * FROM attendance WHERE user_id IN (' . DB::placeholders(count($ids)) . ') AND work_date BETWEEN ? AND ?',
                array_merge($ids, [add_days($from, -10), $to])
            ) as $a) {
                $att[(int) $a['user_id']][(string) $a['work_date']] = $a;
            }
        }

        $count = 0;
        DB::tx(static function () use ($people, $period, $book, $att, $onlyUser, $ids, $periodId, &$count) {
            foreach ($people as $p) {
                self::computeEntry($p, $period, $book, $att[(int) $p['id']] ?? []);
                $count++;
            }
            if ($onlyUser === null) {
                // People no longer on this payroll
                if ($ids) {
                    DB::exec('DELETE FROM payroll_entries WHERE period_id = ? AND user_id NOT IN (' . DB::placeholders(count($ids)) . ')', array_merge([$periodId], $ids));
                } else {
                    DB::exec('DELETE FROM payroll_entries WHERE period_id = ?', [$periodId]);
                }
            }
            DB::exec(
                "UPDATE payroll_periods SET status = 'draft', computed_at = NOW(), warnings_ack_by = NULL, warnings_ack_at = NULL WHERE id = ?",
                [$periodId]
            );
        });

        $warnings = self::periodWarnings($periodId);
        Audit::log('payroll.computed', 'Payroll ' . $from . ' to ' . $to . ' computed for ' . $count . ' people', 'payroll_period', $periodId, 'ok', ['people' => $count, 'only_user' => $onlyUser], $actorId);
        if ($warnings && $onlyUser === null) {
            Audit::log('payroll.warnings', count($warnings) . ' kind(s) of warnings to review', 'payroll_period', $periodId, 'warning', ['warnings' => $warnings], $actorId);
        }
        return ['ok' => true, 'error' => null, 'count' => $count];
    }

    /** Is the regular holiday paid when not worked (DOLE: present or on paid leave the workday before)? */
    private static function holidayEligible(int $uid, string $date, Schedule $book, array $att): bool
    {
        if (Settings::get('holiday_unworked_rule', 'prior_day') === 'always') {
            return true;
        }
        for ($i = 1; $i <= 10; $i++) {
            $prev = add_days($date, -$i);
            $day = $book->day($uid, $prev);
            if (!$day['employed']) {
                return false;
            }
            if (!Schedule::isWorkday($day)) {
                continue;
            }
            $a = $att[$prev] ?? null;
            if ($a !== null && $a['time_in'] !== null) {
                return true;
            }
            return $day['leave'] !== null && (int) $day['leave']['is_paid'] === 1;
        }
        return true;
    }

    private static function computeEntry(array $p, array $period, Schedule $book, array $att): void
    {
        $uid = (int) $p['id'];
        $periodId = (int) $period['id'];
        $from = (string) $period['period_start'];
        $to = (string) $period['period_end'];

        $rate = round((float) $p['daily_rate'], 2);
        $hoursPerDay = max(1, Settings::int('hours_per_day'));
        $hourly = $rate / $hoursPerDay;
        $perMinute = $hourly / 60;
        $otRate = Settings::float('ot_rate');
        $otPremium = Settings::float('ot_premium_rest_holiday');
        $ndRate = Settings::float('night_diff_rate');
        $restRate = Settings::float('rest_day_rate');
        $specialRate = Settings::float('special_holiday_rate');
        $regularRate = Settings::float('regular_holiday_rate');
        $specialRest = Settings::float('special_rest_rate');
        $regularRest = Settings::float('regular_rest_rate');
        $closeMinutes = max(0, Settings::int('missing_close_hours')) * 60;
        $now = now();

        $c = [
            'scheduled_days' => 0.0, 'present_days' => 0.0, 'absent_days' => 0.0, 'paid_leave_days' => 0.0, 'unpaid_leave_days' => 0.0,
            'worked_days' => 0.0, 'future_days' => 0.0, 'holiday_paid_days' => 0, 'special_unworked' => 0, 'no_schedule_days' => 0,
            'late' => 0, 'under' => 0, 'ot_minutes' => 0, 'night_minutes' => 0, 'missing' => 0, 'review' => 0,
        ];
        $money = ['unscheduled_pay' => 0.0, 'holiday_pay' => 0.0, 'rest_day_pay' => 0.0, 'ot_pay' => 0.0, 'night_pay' => 0.0];
        $days = [];

        foreach (date_range($from, $to) as $d) {
            $day = $book->day($uid, $d);
            if (!$day['employed']) {
                continue;
            }
            $a = $att[$d] ?? null;
            $worked = $a !== null && $a['time_in'] !== null;
            $holType = $day['holiday'] !== null ? (string) $day['holiday']['type'] : null;
            $mult = 1.0;
            $kind = '';

            if ($a !== null) {
                if ((int) $a['needs_review'] === 1) {
                    $c['review']++;
                }
                if ($worked && $a['time_out'] === null && $a['status'] === 'missing_punch') {
                    $c['missing']++;
                }
            }

            if ($day['scheduled'] && !$day['is_rest_day']) {
                // A regular workday (including swapped days)
                if ($holType === 'special' && !$worked) {
                    $c['special_unworked']++;
                    $days[] = [$d, 'special_holiday_off'];
                    continue;
                }
                $c['scheduled_days'] += 1;
                if ($holType === 'regular' && !$worked) {
                    if (self::holidayEligible($uid, $d, $book, $att)) {
                        $c['holiday_paid_days']++;
                        $days[] = [$d, 'regular_holiday_paid'];
                    } else {
                        $c['absent_days'] += 1;
                        $days[] = [$d, 'regular_holiday_unpaid'];
                    }
                    continue;
                }
                $leave = $day['leave'];
                if ($leave !== null && $day['half_day'] === 'none') {
                    if ((int) $leave['is_paid'] === 1) {
                        $c['paid_leave_days'] += 1;
                        $days[] = [$d, 'paid_leave'];
                    } else {
                        $c['unpaid_leave_days'] += 1;
                        $days[] = [$d, 'unpaid_leave'];
                    }
                    continue;
                }
                $portion = 1.0;
                if ($leave !== null) {
                    $portion = 0.5;
                    if ((int) $leave['is_paid'] === 1) {
                        $c['paid_leave_days'] += 0.5;
                    } else {
                        $c['unpaid_leave_days'] += 0.5;
                    }
                }
                if ($worked) {
                    $c['present_days'] += $portion;
                    $c['worked_days'] += $portion;
                    $c['late'] += (int) $a['late_minutes'];
                    if ($a['time_out'] !== null) {
                        $c['under'] += (int) $a['undertime_minutes'];
                    }
                    if ($holType === 'regular') {
                        $money['holiday_pay'] += $rate * $portion * max(0, $regularRate - 1);
                        $mult = $regularRate;
                        $kind = 'worked_regular_holiday';
                    } elseif ($holType === 'special') {
                        $money['holiday_pay'] += $rate * $portion * max(0, $specialRate - 1);
                        $mult = $specialRate;
                        $kind = 'worked_special_holiday';
                    } else {
                        $kind = $leave !== null ? 'half_leave_worked' : 'present';
                    }
                } else {
                    $over = $day['end'] !== null && $now >= add_minutes((string) $day['end'], $closeMinutes);
                    if ($over) {
                        $c['absent_days'] += $portion;
                        $kind = 'absent';
                    } else {
                        $c['present_days'] += $portion;
                        $c['future_days'] += $portion;
                        $kind = 'not_yet';
                    }
                }
            } else {
                // Rest day, cover on a rest day, or a day without any schedule
                $isRest = (bool) $day['is_rest_day'];
                if (!$day['scheduled'] && !$day['has_assignment'] && $day['override'] === null) {
                    $c['no_schedule_days']++;
                }
                if (!$worked) {
                    if ($holType === 'regular' && $isRest && self::holidayEligible($uid, $d, $book, $att)) {
                        $money['holiday_pay'] += $rate;
                        $c['holiday_paid_days']++;
                        $days[] = [$d, 'regular_holiday_paid'];
                    }
                    continue;
                }
                $minutes = min((int) $a['worked_minutes'], $hoursPerDay * 60);
                if ($holType === 'regular') {
                    $mult = $isRest ? $regularRest : $regularRate;
                } elseif ($holType === 'special') {
                    $mult = $isRest ? $specialRest : $specialRate;
                } elseif ($isRest) {
                    $mult = $restRate;
                }
                $pay = $hourly * $minutes / 60 * $mult;
                if ($holType !== null) {
                    $money['holiday_pay'] += $pay;
                    $kind = 'worked_holiday_rest';
                } elseif ($isRest) {
                    $money['rest_day_pay'] += $pay;
                    $kind = 'worked_rest_day';
                } else {
                    $money['unscheduled_pay'] += $pay;
                    $kind = 'worked_no_schedule';
                }
                $c['worked_days'] += 1;
            }

            // Approved overtime and night differential of the day
            if ($a !== null && $worked) {
                $ot = $a['ot_status'] === 'approved' ? (int) $a['ot_approved_minutes'] : 0;
                if ($ot > 0) {
                    $otMult = $mult > 1.0 ? $mult * $otPremium : $otRate;
                    $money['ot_pay'] += $hourly * $ot / 60 * $otMult;
                    $c['ot_minutes'] += $ot;
                }
                $night = (int) $a['night_minutes'];
                if ($night > 0) {
                    $paidWork = min((int) $a['worked_minutes'], $day['scheduled'] ? (int) $day['paid_minutes'] : $hoursPerDay * 60) + $ot;
                    $nd = min($night, $paidWork);
                    $money['night_pay'] += $hourly * $nd / 60 * $ndRate * $mult;
                    $c['night_minutes'] += $nd;
                }
            }
            if ($kind !== '') {
                $days[] = [$d, $kind];
            }
        }

        $basic = round($rate * $c['scheduled_days'] + $money['unscheduled_pay'], 2);
        $absentDed = round($rate * $c['absent_days'], 2);
        $unpaidDed = round($rate * $c['unpaid_leave_days'], 2);
        $lateDed = round($perMinute * $c['late'], 2);
        $underDed = round($perMinute * $c['under'], 2);
        $allowance = round((float) $p['allowance_per_day'] * $c['worked_days'], 2);

        $items = DB::all('SELECT * FROM payroll_items WHERE period_id = ? AND user_id = ? ORDER BY id', [$periodId, $uid]);
        $otherEarnings = 0.0;
        $otherDeductions = 0.0;
        foreach ($items as $it) {
            if ($it['direction'] === 'earning') {
                $otherEarnings += (float) $it['amount'];
            } else {
                $otherDeductions += (float) $it['amount'];
            }
        }

        // Final pay: unused convertible leave is paid out
        $isFinal = $p['last_day'] !== null && (string) $p['last_day'] >= $from && (string) $p['last_day'] <= $to;
        $leaveConversion = 0.0;
        $conversionLines = [];
        if ($isFinal) {
            $year = (int) substr((string) $p['last_day'], 0, 4);
            foreach (Leave::balances($uid, $year) as $typeId => $b) {
                if ((int) $b['type']['convertible_on_exit'] !== 1 || $b['available'] === null) {
                    continue;
                }
                $daysLeft = max(0.0, (float) $b['credited'] - (float) $b['used']);
                if ($daysLeft > 0) {
                    $amount = round($daysLeft * $rate, 2);
                    $leaveConversion += $amount;
                    $conversionLines[] = ['type_id' => $typeId, 'code' => $b['type']['code'], 'days' => $daysLeft, 'amount' => $amount];
                }
            }
        }

        // 13th month: December 16-31 period, or pro-rated in the final pay
        $netBasic = $basic - $absentDed - $unpaidDed - $lateDed - $underDed;
        $thirteenth = 0.0;
        if (substr($from, 5) === '12-16' || $isFinal) {
            $year = substr($to, 0, 4);
            $other = DB::one(
                "SELECT COALESCE(SUM(e.basic_pay - e.absent_deduction - e.unpaid_leave_deduction - e.late_deduction - e.undertime_deduction), 0) AS basic,
                        COALESCE(SUM(e.thirteenth_month), 0) AS paid
                 FROM payroll_entries e JOIN payroll_periods p ON p.id = e.period_id
                 WHERE e.user_id = ? AND YEAR(p.period_start) = ? AND p.id <> ? AND p.status <> 'open'",
                [$uid, (int) $year, $periodId]
            );
            $thirteenth = round(max(0.0, ((float) $other['basic'] + $netBasic) / 12 - (float) $other['paid']), 2);
        }

        $gross = round(
            $netBasic + $money['holiday_pay'] + $money['rest_day_pay'] + $money['ot_pay'] + $money['night_pay']
            + $allowance + $otherEarnings + $leaveConversion + $thirteenth,
            2
        );

        // Government contributions: monthly amount, half in the 1st cutoff, the rest in the 2nd
        $regularComp = max(0.0, $gross - $thirteenth - $leaveConversion);
        $firstHalf = substr($from, 8, 2) === '01';
        $prior = ['sss_ee' => 0.0, 'sss_er' => 0.0, 'sss_ec' => 0.0, 'philhealth_ee' => 0.0, 'philhealth_er' => 0.0, 'pagibig_ee' => 0.0, 'pagibig_er' => 0.0];
        if ($firstHalf) {
            $monthly = $isFinal ? $regularComp : $regularComp * 2;
            $share = $isFinal ? 1.0 : 0.5;
            $priorComp = 0.0;
        } else {
            $first = DB::one(
                "SELECT e.* FROM payroll_entries e JOIN payroll_periods p ON p.id = e.period_id
                 WHERE e.user_id = ? AND p.period_start = ? AND p.status <> 'open'",
                [$uid, substr($from, 0, 8) . '01']
            );
            $priorComp = $first !== null ? max(0.0, (float) $first['gross_pay'] - (float) $first['thirteenth_month'] - (float) $first['leave_conversion']) : 0.0;
            if ($first !== null) {
                foreach (array_keys($prior) as $k) {
                    $prior[$k] = (float) $first[$k];
                }
            }
            $monthly = $priorComp + $regularComp;
            $share = 1.0;
        }
        $sss = GovRates::sss($monthly, $to);
        $ph = GovRates::philhealth($monthly, $to);
        $pi = GovRates::pagibig($monthly, $to);
        $part = static function (float $monthlyAmount, float $already) use ($share, $firstHalf): float {
            return $firstHalf ? round($monthlyAmount * $share, 2) : round(max(0.0, $monthlyAmount - $already), 2);
        };
        $contrib = [
            'sss_ee' => $part($sss['ee'], $prior['sss_ee']),
            'sss_er' => $part($sss['er'], $prior['sss_er']),
            'sss_ec' => $part($sss['ec'], $prior['sss_ec']),
            'philhealth_ee' => $part($ph['ee'], $prior['philhealth_ee']),
            'philhealth_er' => $part($ph['er'], $prior['philhealth_er']),
            'pagibig_ee' => $part($pi['ee'], $prior['pagibig_ee']),
            'pagibig_er' => $part($pi['er'], $prior['pagibig_er']),
        ];
        if ($regularComp <= 0 && $firstHalf) {
            foreach ($contrib as $k => $v) {
                $contrib[$k] = 0.0;
            }
        }

        // Withholding tax: 13th month (up to 90,000) and up to 10 days of converted leave are tax-exempt
        $exempt = min($thirteenth, 90000.0) + min($leaveConversion, $rate * 10);
        $taxable = round(max(0.0, $gross - $exempt - $contrib['sss_ee'] - $contrib['philhealth_ee'] - $contrib['pagibig_ee']), 2);
        $tax = GovRates::tax($taxable, $to);

        // Cash advance installments
        $advanceTotal = 0.0;
        $advanceLines = [];
        $advances = DB::all(
            "SELECT * FROM cash_advances WHERE user_id = ? AND status IN ('approved','paid') AND decided_at IS NOT NULL AND DATE(decided_at) <= ? ORDER BY id",
            [$uid, $to]
        );
        foreach ($advances as $ca) {
            DB::exec('DELETE FROM cash_advance_deductions WHERE cash_advance_id = ? AND period_id = ?', [(int) $ca['id'], $periodId]);
            if ($ca['status'] !== 'approved') {
                continue;
            }
            $done = (float) DB::value('SELECT COALESCE(SUM(amount), 0) FROM cash_advance_deductions WHERE cash_advance_id = ?', [(int) $ca['id']]);
            $remaining = round((float) $ca['amount'] - $done, 2);
            $installment = round(min((float) $ca['installment_amount'], $remaining), 2);
            if ($installment <= 0) {
                continue;
            }
            DB::insert('INSERT INTO cash_advance_deductions (cash_advance_id, period_id, amount) VALUES (?, ?, ?)', [(int) $ca['id'], $periodId, $installment]);
            $advanceTotal += $installment;
            $advanceLines[] = ['id' => (int) $ca['id'], 'amount' => $installment, 'remaining_after' => round($remaining - $installment, 2)];
        }

        $totalDeductions = round($contrib['sss_ee'] + $contrib['philhealth_ee'] + $contrib['pagibig_ee'] + $tax + $advanceTotal + $otherDeductions, 2);
        $net = round($gross - $totalDeductions, 2);

        // Warnings for Finance to clear or acknowledge
        $warnings = [];
        $add = static function (string $code, $count = 1) use (&$warnings): void {
            if ($count > 0) {
                $warnings[] = ['code' => $code, 'count' => $count];
            }
        };
        $add('missing_punch', $c['missing']);
        $add('needs_review', $c['review']);
        $add('pending_corrections', (int) DB::value("SELECT COUNT(*) FROM attendance_corrections WHERE user_id = ? AND status = 'pending' AND work_date BETWEEN ? AND ?", [$uid, $from, $to]));
        $add('pending_ot', (int) DB::value("SELECT COUNT(*) FROM attendance WHERE user_id = ? AND ot_status = 'pending' AND work_date BETWEEN ? AND ?", [$uid, $from, $to]));
        $add('pending_leave', (int) DB::value("SELECT COUNT(*) FROM leave_requests WHERE user_id = ? AND status IN ('waiting_replacement','waiting_admin','waiting_owner') AND start_date <= ? AND end_date >= ?", [$uid, $to, $from]));
        $add('future_days', round((float) $c['future_days'], 2));
        $add('no_schedule', $c['no_schedule_days']);
        if ($rate <= 0) {
            $add('no_rate');
        }
        $cap = Settings::float('salary_daily_cap');
        if ($cap > 0 && $rate > $cap) {
            $add('above_cap');
        }
        if ($net < 0) {
            $add('negative_net');
        }
        $prevNet = DB::value(
            "SELECT e.net_pay FROM payroll_entries e JOIN payroll_periods p ON p.id = e.period_id
             WHERE e.user_id = ? AND p.period_end < ? AND p.status <> 'open' ORDER BY p.period_end DESC LIMIT 1",
            [$uid, $from]
        );
        $ratio = max(1.1, Settings::float('high_net_ratio'));
        if ($prevNet !== null && (float) $prevNet > 0 && $net > (float) $prevNet * $ratio && $thirteenth <= 0 && $leaveConversion <= 0) {
            $add('high_net');
        }

        $details = [
            'rates' => ['daily' => $rate, 'hourly' => round($hourly, 4), 'per_minute' => round($perMinute, 4)],
            'counts' => $c,
            'money' => array_map(static fn ($v) => round($v, 2), $money),
            'contribution_basis' => ['monthly' => round($monthly, 2), 'prior_comp' => round($priorComp, 2), 'msc' => $sss['msc']],
            'taxable' => $taxable,
            'leave_conversion' => $conversionLines,
            'advances' => $advanceLines,
            'days' => $days,
        ];

        $values = [
            'daily_rate' => $rate,
            'scheduled_days' => $c['scheduled_days'],
            'present_days' => $c['present_days'],
            'absent_days' => $c['absent_days'],
            'paid_leave_days' => $c['paid_leave_days'],
            'unpaid_leave_days' => $c['unpaid_leave_days'],
            'basic_pay' => $basic,
            'absent_deduction' => $absentDed,
            'unpaid_leave_deduction' => $unpaidDed,
            'late_minutes' => $c['late'],
            'late_deduction' => $lateDed,
            'undertime_minutes' => $c['under'],
            'undertime_deduction' => $underDed,
            'holiday_pay' => round($money['holiday_pay'], 2),
            'rest_day_pay' => round($money['rest_day_pay'], 2),
            'ot_minutes' => $c['ot_minutes'],
            'ot_pay' => round($money['ot_pay'], 2),
            'night_minutes' => $c['night_minutes'],
            'night_pay' => round($money['night_pay'], 2),
            'allowance_pay' => $allowance,
            'other_earnings' => round($otherEarnings, 2),
            'leave_conversion' => round($leaveConversion, 2),
            'thirteenth_month' => $thirteenth,
            'gross_pay' => $gross,
            'sss_ee' => $contrib['sss_ee'],
            'philhealth_ee' => $contrib['philhealth_ee'],
            'pagibig_ee' => $contrib['pagibig_ee'],
            'withholding_tax' => $tax,
            'cash_advance' => round($advanceTotal, 2),
            'other_deductions' => round($otherDeductions, 2),
            'total_deductions' => $totalDeductions,
            'net_pay' => $net,
            'taxable_income' => $taxable,
            'sss_er' => $contrib['sss_er'],
            'sss_ec' => $contrib['sss_ec'],
            'philhealth_er' => $contrib['philhealth_er'],
            'pagibig_er' => $contrib['pagibig_er'],
            'is_final_pay' => $isFinal ? 1 : 0,
            'warnings' => $warnings ? json_encode($warnings) : null,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
        ];
        $cols = array_keys($values);
        $sql = 'INSERT INTO payroll_entries (period_id, user_id, ' . implode(', ', $cols) . ', computed_at) VALUES (?, ?, '
            . DB::placeholders(count($cols)) . ', NOW()) ON DUPLICATE KEY UPDATE '
            . implode(', ', array_map(static fn ($col) => $col . ' = VALUES(' . $col . ')', $cols)) . ', computed_at = NOW(), payslip_path = NULL, emailed_at = NULL';
        DB::exec($sql, array_merge([$periodId, $uid], array_values($values)));
    }

    // -----------------------------------------------------------------
    // Warnings
    // -----------------------------------------------------------------

    /** Warning counts of a whole period: [code => people affected]. */
    public static function periodWarnings(int $periodId): array
    {
        $out = [];
        foreach (DB::column('SELECT warnings FROM payroll_entries WHERE period_id = ? AND warnings IS NOT NULL', [$periodId]) as $json) {
            foreach (json_decode((string) $json, true) ?: [] as $w) {
                $out[$w['code']] = ($out[$w['code']] ?? 0) + 1;
            }
        }
        $period = self::period($periodId);
        if ($period !== null) {
            $unmatched = (int) DB::value(
                "SELECT COUNT(*) FROM punch_logs WHERE result = 'unmatched' AND punch_time BETWEEN ? AND ?",
                [(string) $period['period_start'] . ' 00:00:00', (string) $period['period_end'] . ' 23:59:59']
            );
            if ($unmatched > 0) {
                $out['unmatched_punches'] = $unmatched;
            }
        }
        return $out;
    }

    public static function entryWarnings(array $entry): array
    {
        return $entry['warnings'] ? (json_decode((string) $entry['warnings'], true) ?: []) : [];
    }

    // -----------------------------------------------------------------
    // Adjustments (Finance)
    // -----------------------------------------------------------------
    public static function addItem(array $actor, int $periodId, int $userId, string $direction, string $category, string $description, ?float $amount, string $reason): array
    {
        if ($actor['role'] !== 'finance') {
            return ['ok' => false, 'errors' => ['_' => t('common.err_forbidden')]];
        }
        $errors = [];
        $period = self::period($periodId);
        if ($period === null || !in_array($period['status'], self::EDITABLE, true)) {
            return ['ok' => false, 'errors' => ['_' => t('payroll.err_not_editable')]];
        }
        if ((int) $actor['id'] === $userId) {
            return ['ok' => false, 'errors' => ['_' => t('payroll.err_own_pay')]];
        }
        if (!self::people($period, $userId)) {
            return ['ok' => false, 'errors' => ['user_id' => t('payroll.err_not_on_payroll')]];
        }
        if (!in_array($direction, ['earning', 'deduction'], true)) {
            $errors['direction'] = t('form.invalid_choice');
        }
        if (!in_array($category, ['allowance', 'bonus', 'adjustment', 'damage', 'other'], true)) {
            $errors['category'] = t('form.invalid_choice');
        }
        $description = trim($description);
        if (mb_strlen($description) < 2 || mb_strlen($description) > 120) {
            $errors['description'] = t('payroll.err_description');
        }
        if ($amount === null || $amount <= 0 || $amount > 1000000) {
            $errors['amount'] = t('payroll.err_amount');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            $errors['reason'] = t('form.reason_required');
        } elseif (mb_strlen($reason) > 255) {
            $errors['reason'] = t('form.too_long', ['max' => 255]);
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $id = DB::insert(
            'INSERT INTO payroll_items (period_id, user_id, direction, category, description, amount, reason, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$periodId, $userId, $direction, $category, $description, round((float) $amount, 2), $reason, (int) $actor['id']]
        );
        $name = (string) DB::value('SELECT full_name FROM users WHERE id = ?', [$userId]);
        Audit::log('payroll.adjustment_added', ucfirst($direction) . ' ' . money($amount) . ' for ' . $name . ': ' . $description, 'payroll_period', $periodId, 'ok', [
            'item_id' => $id, 'user_id' => $userId, 'direction' => $direction, 'category' => $category, 'amount' => $amount, 'reason' => $reason,
        ]);
        self::compute($periodId, (int) $actor['id'], $userId);
        return ['ok' => true, 'errors' => []];
    }

    public static function removeItem(array $actor, int $itemId): ?string
    {
        if ($actor['role'] !== 'finance') {
            return 'common.err_forbidden';
        }
        $item = DB::one('SELECT i.*, p.status FROM payroll_items i JOIN payroll_periods p ON p.id = i.period_id WHERE i.id = ?', [$itemId]);
        if ($item === null) {
            return 'common.err_not_found';
        }
        if (!in_array($item['status'], self::EDITABLE, true)) {
            return 'payroll.err_not_editable';
        }
        if ((int) $item['user_id'] === (int) $actor['id']) {
            return 'payroll.err_own_pay';
        }
        DB::exec('DELETE FROM payroll_items WHERE id = ?', [$itemId]);
        Audit::log('payroll.adjustment_removed', 'Removed adjustment "' . $item['description'] . '" (' . money($item['amount']) . ')', 'payroll_period', (int) $item['period_id'], 'ok', ['user_id' => (int) $item['user_id']]);
        self::compute((int) $item['period_id'], (int) $actor['id'], (int) $item['user_id']);
        return null;
    }

    // -----------------------------------------------------------------
    // Submit, approve, return, release, reopen
    // -----------------------------------------------------------------

    /** Finance sends the period to the Owner. $ack = warning codes ticked by Finance. */
    public static function submit(int $periodId, array $actor, array $ack): ?string
    {
        if ($actor['role'] !== 'finance') {
            return 'common.err_forbidden';
        }
        $period = self::period($periodId);
        if ($period === null || $period['status'] !== 'draft') {
            return 'payroll.err_not_draft';
        }
        if ((int) DB::value('SELECT COUNT(*) FROM payroll_entries WHERE period_id = ?', [$periodId]) === 0) {
            return 'payroll.err_empty';
        }
        $warnings = self::periodWarnings($periodId);
        foreach (array_keys($warnings) as $code) {
            if (!in_array($code, $ack, true)) {
                return 'payroll.err_ack_required';
            }
        }
        $n = DB::exec(
            "UPDATE payroll_periods SET status = 'submitted', submitted_by = ?, submitted_at = NOW(), returned_note = NULL,
                    warnings_ack_by = ?, warnings_ack_at = ? WHERE id = ? AND status = 'draft'",
            [(int) $actor['id'], $warnings ? (int) $actor['id'] : null, $warnings ? now() : null, $periodId]
        );
        if ($n === 0) {
            return 'payroll.err_not_draft';
        }
        Audit::log('payroll.submitted', 'Payroll ' . self::periodLabel($period) . ' submitted to the Owner', 'payroll_period', $periodId, 'ok', ['acknowledged' => array_keys($warnings)]);
        Notify::roles(['owner'], 'payroll_submitted', ['period' => self::periodLabel($period)], 'finance/period.php?id=' . $periodId);
        return null;
    }

    public static function approve(int $periodId, array $owner): ?string
    {
        if ($owner['role'] !== 'owner') {
            return 'common.err_forbidden';
        }
        $period = self::period($periodId);
        if ($period === null || $period['status'] !== 'submitted') {
            return 'payroll.err_not_submitted';
        }
        $n = DB::exec("UPDATE payroll_periods SET status = 'finalized', approved_by = ?, approved_at = NOW() WHERE id = ? AND status = 'submitted'", [(int) $owner['id'], $periodId]);
        if ($n === 0) {
            return 'payroll.err_not_submitted';
        }
        Audit::log('payroll.approved', 'Payroll ' . self::periodLabel($period) . ' approved and locked', 'payroll_period', $periodId);
        Notify::roles(['finance'], 'payroll_approved', ['period' => self::periodLabel($period)], 'finance/period.php?id=' . $periodId);
        return null;
    }

    public static function returnToFinance(int $periodId, array $owner, string $note): ?string
    {
        if ($owner['role'] !== 'owner') {
            return 'common.err_forbidden';
        }
        $period = self::period($periodId);
        if ($period === null || $period['status'] !== 'submitted') {
            return 'payroll.err_not_submitted';
        }
        $note = trim($note);
        if (mb_strlen($note) < 5) {
            return 'form.reason_required';
        }
        DB::exec("UPDATE payroll_periods SET status = 'draft', returned_note = ?, submitted_by = NULL, submitted_at = NULL WHERE id = ? AND status = 'submitted'", [mb_substr($note, 0, 500), $periodId]);
        Audit::log('payroll.returned', 'Payroll ' . self::periodLabel($period) . ' returned to Finance', 'payroll_period', $periodId, 'warning', ['note' => $note]);
        Notify::roles(['finance'], 'payroll_returned', ['period' => self::periodLabel($period), 'note' => $note], 'finance/period.php?id=' . $periodId);
        return null;
    }

    /** Totals of a period (count, gross, deductions, net). */
    public static function totals(int $periodId): array
    {
        $row = DB::one(
            'SELECT COUNT(*) AS people, COALESCE(SUM(gross_pay), 0) AS gross, COALESCE(SUM(total_deductions), 0) AS deductions, COALESCE(SUM(net_pay), 0) AS net,
                    COALESCE(SUM(sss_er + sss_ec + philhealth_er + pagibig_er), 0) AS employer_share
             FROM payroll_entries WHERE period_id = ?',
            [$periodId]
        );
        return [
            'people' => (int) $row['people'],
            'gross' => (float) $row['gross'],
            'deductions' => (float) $row['deductions'],
            'net' => (float) $row['net'],
            'employer_share' => (float) $row['employer_share'],
        ];
    }

    /** Finance releases payslips after the Owner approved. Returns null or an error key. */
    public static function release(int $periodId, array $actor): ?string
    {
        if ($actor['role'] !== 'finance') {
            return 'common.err_forbidden';
        }
        $period = self::period($periodId);
        if ($period === null || $period['status'] !== 'finalized') {
            return 'payroll.err_not_finalized';
        }
        @set_time_limit(600);
        $entries = DB::all(
            'SELECT e.*, u.full_name, u.email, u.language, u.status AS user_status FROM payroll_entries e JOIN users u ON u.id = e.user_id WHERE e.period_id = ?',
            [$periodId]
        );
        foreach ($entries as $entry) {
            $path = Payslip::save($entry, $period);
            DB::exec('UPDATE payroll_entries SET payslip_path = ? WHERE id = ?', [$path, (int) $entry['id']]);
        }
        $n = DB::exec("UPDATE payroll_periods SET status = 'released', released_by = ?, released_at = NOW() WHERE id = ? AND status = 'finalized'", [(int) $actor['id'], $periodId]);
        if ($n === 0) {
            return 'payroll.err_not_finalized';
        }

        // Cash advances fully paid
        foreach (DB::all(
            "SELECT ca.id, ca.amount, COALESCE(SUM(CASE WHEN p.status = 'released' THEN d.amount ELSE 0 END), 0) AS paid
             FROM cash_advances ca LEFT JOIN cash_advance_deductions d ON d.cash_advance_id = ca.id LEFT JOIN payroll_periods p ON p.id = d.period_id
             WHERE ca.status = 'approved' GROUP BY ca.id, ca.amount"
        ) as $ca) {
            if ((float) $ca['paid'] + 0.005 >= (float) $ca['amount']) {
                DB::exec("UPDATE cash_advances SET status = 'paid' WHERE id = ?", [(int) $ca['id']]);
                Audit::log('cash_advance.paid', 'Cash advance fully paid', 'cash_advance', (int) $ca['id']);
            }
        }

        // Final pay: record the leave payout so the credits are used up
        foreach ($entries as $entry) {
            if ((int) $entry['is_final_pay'] !== 1) {
                continue;
            }
            $details = json_decode((string) $entry['details'], true) ?: [];
            foreach ($details['leave_conversion'] ?? [] as $line) {
                DB::exec(
                    "INSERT IGNORE INTO leave_ledger (user_id, leave_type_id, year, amount, kind, period_month, note, created_by)
                     VALUES (?, ?, ?, ?, 'payout', ?, 'Converted to cash in final pay', ?)",
                    [(int) $entry['user_id'], (int) $line['type_id'], (int) substr((string) $period['period_end'], 0, 4), -1 * (float) $line['days'], (int) substr((string) $period['period_end'], 5, 2), (int) $actor['id']]
                );
            }
        }

        Audit::log('payroll.released', 'Payslips of ' . self::periodLabel($period) . ' released to ' . count($entries) . ' people', 'payroll_period', $periodId);

        $label = self::periodLabel($period);
        foreach ($entries as $entry) {
            $fresh = DB::one('SELECT payslip_path FROM payroll_entries WHERE id = ?', [(int) $entry['id']]);
            Notify::user((int) $entry['user_id'], 'payslip_released', ['period' => $label, 'net' => money($entry['net_pay'])], 'employee/payslip.php?period=' . $periodId);
            $lang = I18n::pick($entry['language'] ?? null);
            $sent = Mailer::toUser(
                ['email' => $entry['email'], 'full_name' => $entry['full_name'], 'language' => $lang],
                'email.payslip_subject',
                'email.payslip_heading',
                ['email.payslip_line', 'email.payslip_net_line'],
                ['period' => $label, 'net' => money($entry['net_pay'], false), 'pay_date' => fmt_date((string) $period['pay_date'])],
                'email.open_portal',
                app_url('employee/payslip.php', ['period' => $periodId]),
                'registration',
                $fresh['payslip_path'] ?? null,
                'Payslip-' . $period['period_start'] . '.pdf'
            );
            if ($sent) {
                DB::exec('UPDATE payroll_entries SET emailed_at = NOW() WHERE id = ?', [(int) $entry['id']]);
            }
        }
        return null;
    }

    /** Owner reopens a finalized or released period (logged with a reason). */
    public static function reopen(int $periodId, array $owner, string $reason): ?string
    {
        if ($owner['role'] !== 'owner') {
            return 'common.err_forbidden';
        }
        $period = self::period($periodId);
        if ($period === null || !in_array($period['status'], ['finalized', 'released'], true)) {
            return 'payroll.err_not_reopenable';
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            return 'payroll.err_reopen_reason';
        }
        DB::tx(static function () use ($periodId, $owner, $reason, $period) {
            DB::exec(
                "UPDATE payroll_periods SET status = 'draft', reopened_by = ?, reopened_at = NOW(), reopen_reason = ?,
                        submitted_by = NULL, submitted_at = NULL, approved_by = NULL, approved_at = NULL, released_by = NULL, released_at = NULL,
                        warnings_ack_by = NULL, warnings_ack_at = NULL
                 WHERE id = ?",
                [(int) $owner['id'], mb_substr($reason, 0, 500), $periodId]
            );
            if ($period['status'] === 'released') {
                DB::exec(
                    "DELETE l FROM leave_ledger l JOIN payroll_entries e ON e.user_id = l.user_id
                     WHERE e.period_id = ? AND e.is_final_pay = 1 AND l.kind = 'payout' AND l.note = 'Converted to cash in final pay'
                       AND l.year = ? AND l.period_month = ?",
                    [$periodId, (int) substr((string) $period['period_end'], 0, 4), (int) substr((string) $period['period_end'], 5, 2)]
                );
                foreach (DB::all(
                    "SELECT ca.id, ca.amount, COALESCE(SUM(CASE WHEN p.status = 'released' THEN d.amount ELSE 0 END), 0) AS paid
                     FROM cash_advances ca LEFT JOIN cash_advance_deductions d ON d.cash_advance_id = ca.id LEFT JOIN payroll_periods p ON p.id = d.period_id
                     WHERE ca.status = 'paid' GROUP BY ca.id, ca.amount"
                ) as $ca) {
                    if ((float) $ca['paid'] + 0.005 < (float) $ca['amount']) {
                        DB::exec("UPDATE cash_advances SET status = 'approved' WHERE id = ?", [(int) $ca['id']]);
                    }
                }
            }
        });
        Audit::log('payroll.reopened', 'Payroll ' . self::periodLabel($period) . ' reopened', 'payroll_period', $periodId, 'warning', ['reason' => $reason, 'was' => $period['status']]);
        Notify::roles(['finance'], 'payroll_reopened', ['period' => self::periodLabel($period), 'note' => $reason], 'finance/period.php?id=' . $periodId);
        return null;
    }

    /** Cron: compute periods that ended (status open) and tell Finance. */
    public static function autoCompute(): int
    {
        $done = 0;
        foreach (DB::all("SELECT * FROM payroll_periods WHERE status = 'open' AND period_end < ? ORDER BY period_start", [today()]) as $p) {
            $res = self::compute((int) $p['id']);
            if ($res['ok']) {
                $done++;
                Notify::roles(['finance'], 'payroll_ready', ['period' => self::periodLabel($p)], 'finance/period.php?id=' . (int) $p['id']);
            }
        }
        return $done;
    }

    // -----------------------------------------------------------------
    // Cash advances (Admin requests, Owner approves)
    // -----------------------------------------------------------------
    public static function requestAdvance(array $admin, int $userId, ?float $amount, int $installments, string $reason): array
    {
        if ($admin['role'] !== 'admin') {
            return ['ok' => false, 'errors' => ['_' => t('common.err_forbidden')]];
        }
        $errors = [];
        if ((int) $admin['id'] === $userId) {
            $errors['user_id'] = t('common.err_own_request');
        }
        $emp = DB::one("SELECT u.id, u.full_name FROM users u JOIN employees e ON e.user_id = u.id WHERE u.id = ? AND u.status = 'active' AND u.role IN ('admin','finance','employee')", [$userId]);
        if ($emp === null) {
            $errors['user_id'] = t('form.invalid_choice');
        }
        if ($amount === null || $amount <= 0 || $amount > 500000) {
            $errors['amount'] = t('payroll.err_amount');
        }
        if ($installments < 1 || $installments > 24) {
            $errors['installments'] = t('cash.err_installments');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            $errors['reason'] = t('form.reason_required');
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $installment = round(ceil($amount / $installments * 100) / 100, 2);
        $id = DB::insert(
            'INSERT INTO cash_advances (user_id, amount, installments, installment_amount, reason, requested_by) VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, round($amount, 2), $installments, $installment, $reason, (int) $admin['id']]
        );
        Audit::log('cash_advance.requested', 'Cash advance of ' . money($amount) . ' requested for ' . $emp['full_name'], 'cash_advance', $id, 'ok', ['amount' => $amount, 'installments' => $installments]);
        Notify::roles(['owner'], 'cash_advance_requested', ['name' => $emp['full_name'], 'amount' => money($amount)], 'owner/approvals.php');
        return ['ok' => true, 'errors' => [], 'id' => $id];
    }

    public static function decideAdvance(array $owner, int $id, bool $approve, string $note): ?string
    {
        if ($owner['role'] !== 'owner') {
            return 'common.err_forbidden';
        }
        $ca = DB::one('SELECT ca.*, u.full_name FROM cash_advances ca JOIN users u ON u.id = ca.user_id WHERE ca.id = ?', [$id]);
        if ($ca === null || $ca['status'] !== 'pending') {
            return 'cash.err_not_pending';
        }
        if (!$approve && mb_strlen(trim($note)) < 3) {
            return 'form.reason_required';
        }
        DB::exec(
            "UPDATE cash_advances SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ? AND status = 'pending'",
            [$approve ? 'approved' : 'rejected', (int) $owner['id'], trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null, $id]
        );
        Audit::log($approve ? 'cash_advance.approved' : 'cash_advance.rejected', ($approve ? 'Approved' : 'Rejected') . ' cash advance of ' . $ca['full_name'], 'cash_advance', $id, 'ok', ['note' => $note]);
        Notify::user((int) $ca['user_id'], $approve ? 'cash_advance_approved' : 'cash_advance_rejected', ['amount' => money($ca['amount']), 'installment' => money($ca['installment_amount'])], 'employee/payslips.php');
        if ($ca['requested_by'] !== null) {
            Notify::user((int) $ca['requested_by'], $approve ? 'cash_advance_approved_admin' : 'cash_advance_rejected_admin', ['name' => $ca['full_name'], 'amount' => money($ca['amount'])], 'admin/cash-advances.php');
        }
        return null;
    }

    public static function cancelAdvance(array $admin, int $id): ?string
    {
        $ca = DB::one('SELECT * FROM cash_advances WHERE id = ?', [$id]);
        if ($ca === null || $ca['status'] !== 'pending') {
            return 'cash.err_not_pending';
        }
        // Only the Admin who made the request (or the Owner) can cancel it
        if ($admin['role'] !== 'owner' && ($admin['role'] !== 'admin' || (int) $ca['requested_by'] !== (int) $admin['id'])) {
            return 'cash.err_not_yours';
        }
        DB::exec("UPDATE cash_advances SET status = 'cancelled' WHERE id = ? AND status = 'pending'", [$id]);
        Audit::log('cash_advance.cancelled', 'Cash advance request cancelled', 'cash_advance', $id);
        return null;
    }

    /** Amount still to be deducted from an approved advance (released periods count as paid). */
    public static function advanceBalance(array $ca): float
    {
        $paid = (float) DB::value(
            "SELECT COALESCE(SUM(d.amount), 0) FROM cash_advance_deductions d JOIN payroll_periods p ON p.id = d.period_id WHERE d.cash_advance_id = ? AND p.status = 'released'",
            [(int) $ca['id']]
        );
        return round(max(0.0, (float) $ca['amount'] - $paid), 2);
    }
}
