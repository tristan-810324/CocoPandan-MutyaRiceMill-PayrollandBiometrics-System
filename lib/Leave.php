<?php
declare(strict_types=1);

/**
 * Leave engine (docs/system-flow.md section 6):
 * credits and accrual, validation, replacement search, approvals,
 * cancellation.
 *
 * Request status flow:
 *   waiting_replacement -> waiting_admin -> (waiting_owner) -> approved
 *                                         \-> rejected / cancelled
 */
final class Leave
{
    public const OPEN = ['waiting_replacement', 'waiting_admin', 'waiting_owner'];

    /** Coverage statuses an Admin can still change by hand (assign someone, accept the gap). */
    private const COVER_OPEN = ['searching', 'requested', 'none_found'];

    private static ?array $types = null;

    // -----------------------------------------------------------------
    // Leave types and credits
    // -----------------------------------------------------------------
    public static function types(bool $activeOnly = true): array
    {
        if (self::$types === null) {
            self::$types = [];
            foreach (DB::all('SELECT * FROM leave_types ORDER BY sort_order, id') as $row) {
                self::$types[(int) $row['id']] = $row;
            }
        }
        return $activeOnly ? array_filter(self::$types, static fn ($t) => (int) $t['is_active'] === 1) : self::$types;
    }

    public static function type(int $id): ?array
    {
        return self::types(false)[$id] ?? null;
    }

    public static function forgetTypes(): void
    {
        self::$types = null;
    }

    /** Name of a type in a language. */
    public static function typeName(array $type, ?string $lang = null): string
    {
        $lang = $lang ?? I18n::lang();
        return (string) ($lang === 'tl' ? $type['name_tl'] : $type['name_en']);
    }

    /**
     * Credits per leave type for a year:
     * [type_id => [type, credited, used, pending, available (null = no limit)]]
     */
    public static function balances(int $userId, int $year): array
    {
        $credited = [];
        foreach (DB::all('SELECT leave_type_id, SUM(amount) AS total FROM leave_ledger WHERE user_id = ? AND year = ? GROUP BY leave_type_id', [$userId, $year]) as $r) {
            $credited[(int) $r['leave_type_id']] = (float) $r['total'];
        }
        $used = [];
        $pending = [];
        foreach (DB::all(
            "SELECT leave_type_id, status, SUM(days) AS total FROM leave_requests
             WHERE user_id = ? AND YEAR(start_date) = ? AND status IN ('approved','waiting_replacement','waiting_admin','waiting_owner')
             GROUP BY leave_type_id, status",
            [$userId, $year]
        ) as $r) {
            if ($r['status'] === 'approved') {
                $used[(int) $r['leave_type_id']] = ($used[(int) $r['leave_type_id']] ?? 0) + (float) $r['total'];
            } else {
                $pending[(int) $r['leave_type_id']] = ($pending[(int) $r['leave_type_id']] ?? 0) + (float) $r['total'];
            }
        }
        $out = [];
        foreach (self::types() as $id => $type) {
            $c = round($credited[$id] ?? 0, 2);
            $u = round($used[$id] ?? 0, 2);
            $p = round($pending[$id] ?? 0, 2);
            $out[$id] = [
                'type' => $type,
                'credited' => $c,
                'used' => $u,
                'pending' => $p,
                'available' => (int) $type['is_paid'] === 1 ? round(max(0, $c - $u - $p), 2) : null,
            ];
        }
        return $out;
    }

    /**
     * Monthly accrual and yearly grants (safe to run many times).
     * Monthly types: 1/12 of the yearly credit for every month in which
     * the person is employed on the 15th (credited from the 1st).
     * Yearly (statutory) types: granted in full once a year.
     */
    public static function accrue(?int $onlyUser = null, ?string $asOf = null): int
    {
        $asOf = $asOf ?? today();
        $year = (int) substr($asOf, 0, 4);
        $month = (int) substr($asOf, 5, 2);
        $yearStart = sprintf('%04d-01-01', $year);
        $sql = "SELECT e.user_id, e.start_date, e.last_day FROM employees e JOIN users u ON u.id = e.user_id
                WHERE u.role IN ('admin','finance','employee') AND u.status <> 'deactivated'
                  AND e.start_date <= ? AND (e.last_day IS NULL OR e.last_day >= ?)";
        $params = [$asOf, $yearStart];
        if ($onlyUser !== null) {
            $sql .= ' AND e.user_id = ?';
            $params[] = $onlyUser;
        }
        $people = DB::all($sql, $params);
        $added = 0;
        foreach ($people as $p) {
            foreach (self::types() as $typeId => $type) {
                $annual = (float) $type['annual_days'];
                if ($annual <= 0 || (int) $type['is_paid'] !== 1) {
                    continue;
                }
                if ($type['accrual'] === 'annual') {
                    $added += DB::exec(
                        "INSERT IGNORE INTO leave_ledger (user_id, leave_type_id, year, amount, kind, period_month, note) VALUES (?, ?, ?, ?, 'grant', 0, 'Yearly credit')",
                        [(int) $p['user_id'], $typeId, $year, $annual]
                    );
                    continue;
                }
                for ($m = 1; $m <= $month; $m++) {
                    // Credited when the person is employed on the 15th of the month
                    $mid = sprintf('%04d-%02d-15', $year, $m);
                    if ((string) $p['start_date'] > $mid || ($p['last_day'] !== null && (string) $p['last_day'] < $mid)) {
                        continue;
                    }
                    $amount = round($annual * $m / 12, 2) - round($annual * ($m - 1) / 12, 2);
                    $added += DB::exec(
                        "INSERT IGNORE INTO leave_ledger (user_id, leave_type_id, year, amount, kind, period_month, note) VALUES (?, ?, ?, ?, 'accrual', ?, 'Monthly credit')",
                        [(int) $p['user_id'], $typeId, $year, round($amount, 2), $m]
                    );
                }
            }
        }
        return $added;
    }

    /** Manual credit adjustment by the Admin (logged). */
    public static function adjust(int $adminId, int $userId, int $typeId, int $year, float $amount, string $note): ?string
    {
        if ($adminId === $userId) {
            return 'common.err_own_request';
        }
        if (self::type($typeId) === null || abs($amount) < 0.01 || abs($amount) > 365) {
            return 'leave.err_adjust';
        }
        if (mb_strlen(trim($note)) < 5) {
            return 'form.reason_required';
        }
        DB::insert(
            "INSERT INTO leave_ledger (user_id, leave_type_id, year, amount, kind, period_month, note, created_by) VALUES (?, ?, ?, ?, 'adjustment', NULL, ?, ?)",
            [$userId, $typeId, $year, round($amount, 2), mb_substr($note, 0, 255), $adminId]
        );
        Audit::log('leave.credit_adjusted', 'Leave credit adjusted by ' . num($amount) . ' day(s)', 'user', $userId, 'ok', ['type_id' => $typeId, 'year' => $year, 'amount' => $amount, 'note' => $note]);
        return null;
    }

    // -----------------------------------------------------------------
    // Validation
    // -----------------------------------------------------------------

    /** Scheduled workdays between two dates. Returns [days, list of dates]. */
    public static function countDays(int $userId, string $start, string $end, string $half): array
    {
        $book = Schedule::load([$userId], $start, $end);
        $dates = [];
        foreach (date_range($start, $end) as $d) {
            if (Schedule::isWorkday($book->day($userId, $d))) {
                $dates[] = $d;
            }
        }
        $days = (float) count($dates);
        if ($half !== 'none' && count($dates) === 1) {
            $days = 0.5;
        }
        return [$days, $dates];
    }

    /**
     * Checks a request (also used for the live preview and again at approval).
     * Returns errors, days, dates, needs_owner, attachment_required, balance.
     */
    public static function check(int $userId, int $typeId, string $start, string $end, string $half, ?int $ignoreRequestId = null): array
    {
        $out = ['errors' => [], 'days' => 0.0, 'dates' => [], 'needs_owner' => false, 'attachment_required' => false, 'balance' => null, 'type' => null];
        $type = self::type($typeId);
        if ($type === null || (int) $type['is_active'] !== 1) {
            $out['errors']['leave_type_id'] = t('leave.err_type');
        }
        if (!valid_date($start)) {
            $out['errors']['start_date'] = t('form.invalid_date');
        }
        if (!valid_date($end)) {
            $out['errors']['end_date'] = t('form.invalid_date');
        }
        if ($out['errors']) {
            return $out;
        }
        $out['type'] = $type;
        if ($end < $start) {
            $out['errors']['end_date'] = t('leave.err_end_before_start');
            return $out;
        }
        if (substr($start, 0, 4) !== substr($end, 0, 4)) {
            $out['errors']['end_date'] = t('leave.err_cross_year');
            return $out;
        }
        if (count(date_range($start, $end)) > 150) {
            $out['errors']['end_date'] = t('leave.err_too_long');
            return $out;
        }
        if (!in_array($half, ['none', 'am', 'pm'], true)) {
            $half = 'none';
        }
        if ($half !== 'none' && ($start !== $end || (int) $type['allow_half_day'] !== 1)) {
            $out['errors']['half_day'] = t('leave.err_half_day');
        }

        $emp = DB::one('SELECT start_date, last_day FROM employees WHERE user_id = ?', [$userId]);
        if ($emp === null || $start < (string) $emp['start_date'] || ($emp['last_day'] !== null && $end > (string) $emp['last_day'])) {
            $out['errors']['start_date'] = t('leave.err_not_employed');
            return $out;
        }

        $today = today();
        if ($ignoreRequestId === null) {
            if ($start < $today) {
                $late = (int) $type['late_filing_days'];
                if ($late <= 0) {
                    $out['errors']['start_date'] = t('leave.err_past');
                } elseif ($start < add_days($today, -$late)) {
                    $out['errors']['start_date'] = t('leave.err_late_filing', ['days' => $late]);
                }
            } elseif ((int) $type['min_notice_days'] > 0 && $start < add_days($today, (int) $type['min_notice_days'])) {
                $out['errors']['start_date'] = t('leave.err_notice', [
                    'days' => (int) $type['min_notice_days'],
                    'date' => fmt_date(add_days($today, (int) $type['min_notice_days'])),
                ]);
            }
        }
        if ($out['errors']) {
            return $out;
        }

        foreach (date_range($start, $end) as $d) {
            if (Attendance::locked($d)) {
                $out['errors']['start_date'] = t('leave.err_locked');
                return $out;
            }
        }

        [$days, $dates] = self::countDays($userId, $start, $end, $half);
        $out['days'] = $days;
        $out['dates'] = $dates;
        if ($days <= 0) {
            $out['errors']['end_date'] = t('leave.err_no_workdays');
            return $out;
        }

        $overlap = (int) DB::value(
            "SELECT COUNT(*) FROM leave_requests WHERE user_id = ? AND status IN ('approved','waiting_replacement','waiting_admin','waiting_owner')
             AND start_date <= ? AND end_date >= ? AND id <> ?",
            [$userId, $end, $start, $ignoreRequestId ?? 0]
        );
        if ($overlap > 0) {
            $out['errors']['start_date'] = t('leave.err_overlap');
        }

        if ((int) $type['is_paid'] === 1) {
            $bal = self::balances($userId, (int) substr($start, 0, 4))[$typeId] ?? null;
            $available = $bal !== null ? (float) $bal['available'] : 0.0;
            if ($ignoreRequestId !== null) {
                $own = DB::one('SELECT days, status FROM leave_requests WHERE id = ?', [$ignoreRequestId]);
                if ($own !== null && in_array($own['status'], self::OPEN, true)) {
                    $available += (float) $own['days'];
                }
            }
            $out['balance'] = ['available' => round($available, 2), 'after' => round($available - $days, 2)];
            if ($days > $available + 0.001) {
                $out['errors']['leave_type_id'] = t('leave.err_balance', ['available' => num($available), 'days' => num($days)]);
            }
        }
        $out['needs_owner'] = $days > Settings::float('leave_owner_threshold_days');
        $out['attachment_required'] = $type['attachment_after_days'] !== null && $days > (float) $type['attachment_after_days'];
        return $out;
    }

    /** "Jan 5 – Jan 7, 2027" or "Jan 5, 2027" (+ AM/PM). */
    public static function rangeText(array $r): string
    {
        $start = (string) $r['start_date'];
        $end = (string) $r['end_date'];
        $text = $start === $end ? fmt_date($start) : (substr($start, 0, 4) === substr($end, 0, 4) ? fmt_date($start, 'M j') . ' – ' . fmt_date($end) : fmt_date($start) . ' – ' . fmt_date($end));
        if (($r['half_day'] ?? 'none') !== 'none') {
            $text .= ' (' . strtoupper((string) $r['half_day']) . ')';
        }
        return $text;
    }

    // -----------------------------------------------------------------
    // Submit
    // -----------------------------------------------------------------

    /** Returns ['ok' => bool, 'errors' => [], 'id' => ?int] */
    public static function submit(array $user, int $typeId, string $start, string $end, string $half, string $reason, ?string $attachment): array
    {
        $userId = (int) $user['id'];
        $check = self::check($userId, $typeId, $start, $end, $half);
        $errors = $check['errors'];
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            $errors['reason'] = t('leave.err_reason');
        } elseif (mb_strlen($reason) > 1000) {
            $errors['reason'] = t('form.too_long', ['max' => 1000]);
        }
        if (!$errors && $check['attachment_required'] && $attachment === null) {
            $errors['attachment'] = t('leave.err_attachment', ['days' => num((float) $check['type']['attachment_after_days'])]);
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'id' => null];
        }
        $type = $check['type'];
        $half = $start === $end && in_array($half, ['am', 'pm'], true) ? $half : 'none';

        $id = DB::tx(static function () use ($userId, $typeId, $start, $end, $half, $reason, $attachment, $check, $type) {
            $id = DB::insert(
                "INSERT INTO leave_requests (user_id, leave_type_id, start_date, end_date, half_day, days, reason, attachment_path, status, needs_owner)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'waiting_replacement', ?)",
                [$userId, $typeId, $start, $end, $half, $check['days'], $reason, $attachment, $check['needs_owner'] ? 1 : 0]
            );
            if ((int) $type['needs_replacement'] === 1 && $half === 'none') {
                $book = Schedule::load([$userId], $start, $end);
                foreach ($check['dates'] as $d) {
                    $day = $book->day($userId, $d);
                    $past = $day['end'] !== null && (string) $day['start'] <= now();
                    DB::insert(
                        'INSERT INTO leave_coverage (leave_request_id, cover_date, station_id, shift_id, status) VALUES (?, ?, ?, ?, ?)',
                        [$id, $d, $day['station_id'], $day['shift_id'], $past ? 'not_needed' : 'searching']
                    );
                }
            }
            return $id;
        });
        $name = (string) $user['full_name'];
        Audit::log('leave.submitted', $name . ' filed ' . $type['code'] . ' leave for ' . num($check['days']) . ' day(s)', 'leave', $id, 'ok', [
            'start' => $start, 'end' => $end, 'days' => $check['days'], 'type' => $type['code'],
        ]);
        self::advance($id);
        return ['ok' => true, 'errors' => [], 'id' => $id];
    }

    /** Status after the replacement step: Admins' own leave goes straight to the Owner. */
    private static function approverStatus(array $request): string
    {
        $role = (string) DB::value('SELECT role FROM users WHERE id = ?', [(int) $request['user_id']]);
        return $role === 'admin' ? 'waiting_owner' : 'waiting_admin';
    }

    /** Moves a request forward: searches replacements, then hands it to the approver. */
    public static function advance(int $requestId): void
    {
        $r = DB::one('SELECT * FROM leave_requests WHERE id = ?', [$requestId]);
        if ($r === null || $r['status'] !== 'waiting_replacement') {
            return;
        }
        foreach (DB::all("SELECT * FROM leave_coverage WHERE leave_request_id = ? AND status = 'searching' ORDER BY cover_date", [$requestId]) as $c) {
            self::searchCover($c, $r);
        }
        $open = (int) DB::value("SELECT COUNT(*) FROM leave_coverage WHERE leave_request_id = ? AND status IN ('searching','requested')", [$requestId]);
        if ($open > 0) {
            return;
        }
        $gap = (int) DB::value("SELECT COUNT(*) FROM leave_coverage WHERE leave_request_id = ? AND status IN ('none_found','gap_accepted')", [$requestId]) > 0;
        $next = self::approverStatus($r);
        $n = DB::exec("UPDATE leave_requests SET status = ?, coverage_gap = ? WHERE id = ? AND status = 'waiting_replacement'", [$next, $gap ? 1 : 0, $requestId]);
        if ($n === 0) {
            return;
        }
        $name = (string) DB::value('SELECT full_name FROM users WHERE id = ?', [(int) $r['user_id']]);
        $params = ['name' => $name, 'dates' => self::rangeText($r)];
        if ($gap) {
            Audit::warning('leave.coverage_gap', 'No replacement found for some days', 'leave', $requestId);
        }
        if ($next === 'waiting_owner') {
            Notify::roles(['owner'], 'leave_waiting_owner', $params, 'owner/approvals.php');
        } else {
            Notify::roles(['admin'], $gap ? 'leave_waiting_gap' : 'leave_waiting_admin', $params, 'admin/leave-view.php?id=' . $requestId, (int) $r['user_id']);
        }
    }

    // -----------------------------------------------------------------
    // Replacement search
    // -----------------------------------------------------------------

    /**
     * People who could cover a day, best first (spec 6.4). Off-duty people qualify. Someone already
     * working qualifies when the cover does not overlap their shift and the day stays within the
     * regular hours. $forOvertime lifts the hours limit (the manual "overtime" option).
     */
    public static function candidates(array $coverage, array $request, bool $excludeAsked = true, bool $forOvertime = false): array
    {
        $date = (string) $coverage['cover_date'];
        $stationId = $coverage['station_id'] !== null ? (int) $coverage['station_id'] : null;
        $shift = Schedule::shift($coverage['shift_id'] !== null ? (int) $coverage['shift_id'] : null);
        if ($shift === null) {
            return [];
        }
        [$cStart, $cEnd, $cPaid] = Schedule::times($shift, $date);
        $maxMinutes = (int) round(Settings::float('hours_per_day') * 60);

        $sql = "SELECT u.id, u.full_name, e.employee_code FROM users u JOIN employees e ON e.user_id = u.id
                WHERE u.role IN ('admin','finance','employee') AND u.status = 'active' AND u.id <> ?
                  AND e.start_date <= ? AND (e.last_day IS NULL OR e.last_day >= ?)";
        $params = [(int) $request['user_id'], $date, $date];
        if ($stationId !== null) {
            $sql .= ' AND (e.station_id = ? OR EXISTS (SELECT 1 FROM employee_skills s WHERE s.user_id = u.id AND s.station_id = ?))';
            $params[] = $stationId;
            $params[] = $stationId;
        }
        if ($excludeAsked) {
            $sql .= ' AND u.id NOT IN (SELECT candidate_id FROM leave_cover_requests WHERE coverage_id = ?)';
            $params[] = (int) $coverage['id'];
        }
        $pool = DB::all($sql, $params);
        if (!$pool) {
            return [];
        }
        $ids = array_map(static fn ($p) => (int) $p['id'], $pool);
        $in = DB::placeholders(count($ids));

        $busy = array_flip(array_map('intval', DB::column(
            "SELECT user_id FROM leave_requests WHERE user_id IN ($in) AND status IN ('approved','waiting_replacement','waiting_admin','waiting_owner')
               AND start_date <= ? AND end_date >= ?
             UNION SELECT c.covered_by FROM leave_coverage c WHERE c.covered_by IN ($in) AND c.cover_date = ? AND c.status IN ('accepted','assigned')
             UNION SELECT cr.candidate_id FROM leave_cover_requests cr JOIN leave_coverage c ON c.id = cr.coverage_id
                   WHERE cr.candidate_id IN ($in) AND c.cover_date = ? AND cr.status = 'pending' AND cr.coverage_id <> ?",
            array_merge($ids, [$date, $date], $ids, [$date], $ids, [$date, (int) $coverage['id']])
        )));

        $book = Schedule::load($ids, add_days($date, -1), add_days($date, 1));
        $weekStart = date('Y-m-d', strtotime($date . ' -' . ((int) date('N', strtotime($date)) - 1) . ' days'));
        $hours = [];
        foreach (DB::all(
            "SELECT user_id, SUM(worked_minutes) AS m FROM attendance WHERE user_id IN ($in) AND work_date BETWEEN ? AND ? GROUP BY user_id",
            array_merge($ids, [$weekStart, add_days($weekStart, 6)])
        ) as $r) {
            $hours[(int) $r['user_id']] = (int) $r['m'];
        }
        $covers = [];
        foreach (DB::all(
            "SELECT covered_by, COUNT(*) AS n FROM leave_coverage WHERE covered_by IN ($in) AND status IN ('accepted','assigned')
             AND cover_date BETWEEN ? AND ? GROUP BY covered_by",
            array_merge($ids, [add_days($date, -30), $date])
        ) as $r) {
            $covers[(int) $r['covered_by']] = (int) $r['n'];
        }

        $coverStartMin = (int) substr((string) $shift['start_time'], 0, 2) * 60 + (int) substr((string) $shift['start_time'], 3, 2);
        $out = [];
        foreach ($pool as $p) {
            $uid = (int) $p['id'];
            if (isset($busy[$uid])) {
                continue;
            }
            $day = $book->day($uid, $date);
            if (!$day['employed'] || $day['override'] !== null) {
                continue; // not employed, or already off or working a swap or cover that day
            }
            if ($day['scheduled']) {
                if (strtotime((string) $day['start']) < strtotime($cEnd) && strtotime((string) $day['end']) > strtotime($cStart)) {
                    continue; // would overlap the own shift
                }
                if (!$forOvertime && (int) $day['paid_minutes'] + $cPaid > $maxMinutes) {
                    continue; // over the regular hours
                }
            }
            $prev = $book->day($uid, add_days($date, -1));
            if ($prev['scheduled'] && strtotime((string) $prev['end']) > strtotime($cStart) - 8 * 3600) {
                continue; // needs 8 hours of rest before
            }
            $next = $book->day($uid, add_days($date, 1));
            if ($next['scheduled'] && strtotime((string) $next['start']) < strtotime($cEnd) + 8 * 3600) {
                continue; // and after
            }
            $assign = $book->assignmentOn($uid, $date);
            $own = $assign !== null ? Schedule::shift((int) $assign['shift_id']) : null;
            $distance = 720;
            if ($own !== null) {
                $m = (int) substr((string) $own['start_time'], 0, 2) * 60 + (int) substr((string) $own['start_time'], 3, 2);
                $diff = abs($m - $coverStartMin);
                $distance = min($diff, 1440 - $diff);
            }
            $out[] = [
                'id' => $uid,
                'name' => $p['full_name'],
                'code' => $p['employee_code'],
                'week_minutes' => $hours[$uid] ?? 0,
                'recent_covers' => $covers[$uid] ?? 0,
                'shift_distance' => $distance,
                'on_duty' => (bool) $day['scheduled'],
            ];
        }
        usort($out, static function ($a, $b) {
            return [$a['week_minutes'], $a['recent_covers'], $a['shift_distance'], $a['code']]
                <=> [$b['week_minutes'], $b['recent_covers'], $b['shift_distance'], $b['code']];
        });
        return $out;
    }

    private static function searchCover(array $coverage, array $request): void
    {
        $date = (string) $coverage['cover_date'];
        $shift = Schedule::shift($coverage['shift_id'] !== null ? (int) $coverage['shift_id'] : null);
        $hours = max(1, Settings::int('replacement_reply_hours'));
        $expires = time() + $hours * 3600;
        if ($shift !== null) {
            [$start] = Schedule::times($shift, $date);
            $expires = min($expires, strtotime($start) - 30 * 60);
        }
        $best = $expires > time() + 10 * 60 ? (self::candidates($coverage, $request)[0] ?? null) : null;
        if ($best === null) {
            DB::exec("UPDATE leave_coverage SET status = 'none_found' WHERE id = ? AND status = 'searching'", [(int) $coverage['id']]);
            Audit::warning('leave.no_replacement', 'No replacement available for ' . $date, 'leave', (int) $request['id'], ['date' => $date]);
            return;
        }
        $rank = 1 + (int) DB::value('SELECT COUNT(*) FROM leave_cover_requests WHERE coverage_id = ?', [(int) $coverage['id']]);
        DB::insert(
            'INSERT INTO leave_cover_requests (coverage_id, candidate_id, rank_no, expires_at) VALUES (?, ?, ?, ?)',
            [(int) $coverage['id'], $best['id'], min(255, $rank), date('Y-m-d H:i:s', $expires)]
        );
        DB::exec("UPDATE leave_coverage SET status = 'requested' WHERE id = ?", [(int) $coverage['id']]);
        $name = (string) DB::value('SELECT full_name FROM users WHERE id = ?', [(int) $request['user_id']]);
        Audit::log('leave.replacement_requested', 'Asked ' . $best['name'] . ' to cover ' . $date, 'leave', (int) $request['id'], 'ok', ['candidate_id' => $best['id'], 'date' => $date]);
        Notify::user($best['id'], 'cover_request', [
            'name' => $name, 'date' => $date, 'shift' => $shift ? $shift['name'] : '', 'until' => date('M j, g:i A', $expires),
        ], 'employee/leave.php?tab=cover');
    }

    /** The candidate accepts or declines. Returns null or an error key. */
    public static function respondCover(int $candidateId, int $coverRequestId, bool $accept): ?string
    {
        $cr = DB::one(
            'SELECT cr.*, c.leave_request_id, c.cover_date, c.status AS coverage_status, c.id AS coverage_id
             FROM leave_cover_requests cr JOIN leave_coverage c ON c.id = cr.coverage_id WHERE cr.id = ?',
            [$coverRequestId]
        );
        if ($cr === null || (int) $cr['candidate_id'] !== $candidateId) {
            return 'common.err_not_found';
        }
        if ($cr['status'] !== 'pending') {
            return 'leave.err_cover_closed';
        }
        $request = DB::one('SELECT * FROM leave_requests WHERE id = ?', [(int) $cr['leave_request_id']]);
        if (strtotime((string) $cr['expires_at']) <= time() || $request === null || $request['status'] !== 'waiting_replacement') {
            self::expireCovers();
            return 'leave.err_cover_closed';
        }
        if ($accept) {
            $still = array_filter(
                self::candidates(DB::one('SELECT * FROM leave_coverage WHERE id = ?', [(int) $cr['coverage_id']]), $request, false),
                static fn ($c) => $c['id'] === $candidateId
            );
            if (!$still) {
                return 'leave.err_cover_conflict';
            }
        }
        DB::tx(static function () use ($cr, $accept, $candidateId, $coverRequestId) {
            DB::exec("UPDATE leave_cover_requests SET status = ?, responded_at = NOW() WHERE id = ? AND status = 'pending'", [$accept ? 'accepted' : 'declined', $coverRequestId]);
            if ($accept) {
                DB::exec("UPDATE leave_coverage SET status = 'accepted', covered_by = ? WHERE id = ?", [$candidateId, (int) $cr['coverage_id']]);
            } else {
                DB::exec("UPDATE leave_coverage SET status = 'searching' WHERE id = ? AND status = 'requested'", [(int) $cr['coverage_id']]);
            }
        });
        $candidateName = (string) DB::value('SELECT full_name FROM users WHERE id = ?', [$candidateId]);
        Audit::log(
            $accept ? 'leave.replacement_accepted' : 'leave.replacement_declined',
            $candidateName . ($accept ? ' accepted' : ' declined') . ' to cover ' . $cr['cover_date'],
            'leave',
            (int) $request['id']
        );
        if ($accept) {
            Notify::user((int) $request['user_id'], 'cover_accepted', ['name' => $candidateName, 'date' => (string) $cr['cover_date']], 'employee/leave.php');
        }
        self::advance((int) $request['id']);
        return null;
    }

    /** Cron: cover requests not answered in time move to the next candidate. */
    public static function expireCovers(): int
    {
        $rows = DB::all(
            "SELECT cr.id, cr.candidate_id, c.leave_request_id, c.cover_date, c.id AS coverage_id FROM leave_cover_requests cr
             JOIN leave_coverage c ON c.id = cr.coverage_id
             WHERE cr.status = 'pending' AND cr.expires_at <= NOW()"
        );
        $requests = [];
        foreach ($rows as $r) {
            $n = DB::exec("UPDATE leave_cover_requests SET status = 'expired' WHERE id = ? AND status = 'pending'", [(int) $r['id']]);
            if ($n === 0) {
                continue;
            }
            DB::exec("UPDATE leave_coverage SET status = 'searching' WHERE id = ? AND status = 'requested'", [(int) $r['coverage_id']]);
            Audit::log('leave.replacement_expired', 'Cover request for ' . $r['cover_date'] . ' expired', 'leave', (int) $r['leave_request_id']);
            Notify::user((int) $r['candidate_id'], 'cover_expired', ['date' => (string) $r['cover_date']], 'employee/leave.php?tab=cover');
            $requests[(int) $r['leave_request_id']] = true;
        }
        foreach (array_keys($requests) as $id) {
            self::advance($id);
        }
        return count($rows);
    }

    // -----------------------------------------------------------------
    // Admin options for days without a replacement
    // -----------------------------------------------------------------

    /** Admin picks someone (off duty = cover, on duty = overtime). */
    public static function assignCover(int $adminId, int $coverageId, int $userId): ?string
    {
        $c = DB::one('SELECT c.*, r.user_id AS requester_id, r.status AS request_status, r.id AS request_id FROM leave_coverage c JOIN leave_requests r ON r.id = c.leave_request_id WHERE c.id = ?', [$coverageId]);
        if ($c === null || !in_array($c['request_status'], self::OPEN, true) || !in_array($c['status'], self::COVER_OPEN, true)) {
            return 'common.err_not_found';
        }
        if (!Attendance::canDecide($adminId, (int) $c['requester_id'])) {
            return (int) $c['requester_id'] === $adminId ? 'common.err_own_request' : 'leave.err_not_allowed';
        }
        if ($userId === (int) $c['requester_id']) {
            return 'leave.err_cover_self';
        }
        $user = DB::one("SELECT u.id, u.full_name FROM users u JOIN employees e ON e.user_id = u.id WHERE u.id = ? AND u.status = 'active' AND u.role IN ('admin','finance','employee')", [$userId]);
        if ($user === null) {
            return 'leave.err_cover_person';
        }
        $date = (string) $c['cover_date'];
        $conflict = (int) DB::value(
            "SELECT (SELECT COUNT(*) FROM leave_requests WHERE user_id = ? AND status IN ('approved','waiting_replacement','waiting_admin','waiting_owner') AND start_date <= ? AND end_date >= ?)
                  + (SELECT COUNT(*) FROM leave_coverage WHERE covered_by = ? AND cover_date = ? AND status IN ('accepted','assigned') AND id <> ?)",
            [$userId, $date, $date, $userId, $date, $coverageId]
        );
        if ($conflict > 0) {
            return 'leave.err_cover_conflict';
        }
        $plan = Schedule::dayFor($userId, $date);
        if ($plan['override'] !== null && !$plan['scheduled']) {
            return 'leave.err_override_conflict'; // off that day because of a swap
        }
        $coverShift = $c['shift_id'] !== null ? Schedule::shift((int) $c['shift_id']) : null;
        if ($plan['scheduled'] && $coverShift !== null) {
            [$cStart, $cEnd] = Schedule::times($coverShift, $date);
            if (strtotime((string) $plan['start']) < strtotime($cEnd) && strtotime((string) $plan['end']) > strtotime($cStart)) {
                return 'leave.err_cover_overlap'; // already working their own shift at the same time
            }
        }
        DB::exec("UPDATE leave_cover_requests SET status = 'withdrawn' WHERE coverage_id = ? AND status = 'pending'", [$coverageId]);
        DB::exec("UPDATE leave_coverage SET status = 'assigned', covered_by = ?, assigned_by = ? WHERE id = ?", [$userId, $adminId, $coverageId]);
        Audit::log('leave.cover_assigned', 'Assigned ' . $user['full_name'] . ' to cover ' . $date, 'leave', (int) $c['request_id'], 'ok', ['user_id' => $userId, 'date' => $date]);
        $requester = (string) DB::value('SELECT full_name FROM users WHERE id = ?', [(int) $c['requester_id']]);
        Notify::user($userId, 'cover_assigned', ['name' => $requester, 'date' => $date], 'employee/schedule.php');
        self::refreshGap((int) $c['request_id']);
        self::advance((int) $c['request_id']); // all days settled: the request moves on to the approver
        return null;
    }

    /** Admin accepts the gap for a day (flagged in schedule and reports). */
    public static function acceptGap(int $adminId, int $coverageId): ?string
    {
        $c = DB::one('SELECT c.*, r.user_id AS requester_id, r.status AS request_status FROM leave_coverage c JOIN leave_requests r ON r.id = c.leave_request_id WHERE c.id = ?', [$coverageId]);
        if ($c === null || !in_array($c['request_status'], self::OPEN, true) || !in_array($c['status'], ['none_found', 'searching', 'requested'], true)) {
            return 'common.err_not_found';
        }
        if (!Attendance::canDecide($adminId, (int) $c['requester_id'])) {
            return (int) $c['requester_id'] === $adminId ? 'common.err_own_request' : 'leave.err_not_allowed';
        }
        DB::exec("UPDATE leave_cover_requests SET status = 'withdrawn' WHERE coverage_id = ? AND status = 'pending'", [$coverageId]);
        DB::exec("UPDATE leave_coverage SET status = 'gap_accepted', assigned_by = ? WHERE id = ?", [$adminId, $coverageId]);
        Audit::warning('leave.gap_accepted', 'Coverage gap accepted for ' . $c['cover_date'], 'leave', (int) $c['leave_request_id'], ['date' => $c['cover_date']]);
        self::refreshGap((int) $c['leave_request_id']);
        self::advance((int) $c['leave_request_id']);
        return null;
    }

    /** Starts the replacement search again for days without a replacement. */
    public static function searchAgain(int $adminId, int $requestId): ?string
    {
        $r = DB::one('SELECT * FROM leave_requests WHERE id = ?', [$requestId]);
        if ($r === null || !in_array($r['status'], ['waiting_admin', 'waiting_owner'], true)) {
            return 'common.err_not_found';
        }
        if (!Attendance::canDecide($adminId, (int) $r['user_id'])) {
            return (int) $r['user_id'] === $adminId ? 'common.err_own_request' : 'leave.err_not_allowed';
        }
        $n = DB::exec("UPDATE leave_coverage SET status = 'searching' WHERE leave_request_id = ? AND status = 'none_found'", [$requestId]);
        if ($n === 0) {
            return 'leave.err_nothing_to_search';
        }
        DB::exec("UPDATE leave_requests SET status = 'waiting_replacement' WHERE id = ?", [$requestId]);
        Audit::log('leave.search_again', 'Replacement search restarted', 'leave', $requestId);
        self::advance($requestId);
        return null;
    }

    private static function refreshGap(int $requestId): void
    {
        $gap = (int) DB::value("SELECT COUNT(*) FROM leave_coverage WHERE leave_request_id = ? AND status IN ('none_found','gap_accepted')", [$requestId]) > 0;
        DB::exec('UPDATE leave_requests SET coverage_gap = ? WHERE id = ?', [$gap ? 1 : 0, $requestId]);
    }

    // -----------------------------------------------------------------
    // Decisions
    // -----------------------------------------------------------------

    /**
     * $action: approve | reject | recommend_approve | recommend_reject
     * Returns null on success or an error translation key.
     */
    public static function decide(array $decider, int $requestId, string $action, string $note): ?string
    {
        $r = DB::one('SELECT r.*, u.full_name, u.email, u.language, u.role AS requester_role FROM leave_requests r JOIN users u ON u.id = r.user_id WHERE r.id = ?', [$requestId]);
        if ($r === null) {
            return 'common.err_not_found';
        }
        $deciderId = (int) $decider['id'];
        if ((int) $r['user_id'] === $deciderId) {
            return 'common.err_own_request';
        }
        $note = trim($note);
        if (!in_array($action, self::decisionsFor($decider, $r), true)) {
            return 'leave.err_not_allowed';
        }
        if (in_array($action, ['reject', 'recommend_reject'], true) && mb_strlen($note) < 3) {
            return 'form.reason_required';
        }

        if ($action === 'recommend_approve' || $action === 'recommend_reject') {
            // The Owner gets a request that can actually be approved: no open or missing days
            if ($action === 'recommend_approve' && (int) DB::value("SELECT COUNT(*) FROM leave_coverage WHERE leave_request_id = ? AND status IN ('searching','requested','none_found')", [$requestId]) > 0) {
                return 'leave.err_unresolved_gap';
            }
            DB::exec(
                "UPDATE leave_requests SET status = 'waiting_owner', admin_reviewed_by = ?, admin_reviewed_at = NOW(), admin_note = ?, admin_recommendation = ? WHERE id = ? AND status = 'waiting_admin'",
                [$deciderId, $note !== '' ? mb_substr($note, 0, 500) : null, $action === 'recommend_approve' ? 'approve' : 'reject', $requestId]
            );
            Audit::log('leave.recommended', 'Admin recommends to ' . ($action === 'recommend_approve' ? 'approve' : 'reject'), 'leave', $requestId, 'ok', ['note' => $note]);
            Notify::roles(['owner'], 'leave_waiting_owner', ['name' => $r['full_name'], 'dates' => self::rangeText($r)], 'owner/approvals.php');
            return null;
        }

        $type = self::type((int) $r['leave_type_id']);
        if ($action === 'approve') {
            $unresolved = (int) DB::value("SELECT COUNT(*) FROM leave_coverage WHERE leave_request_id = ? AND status IN ('searching','requested','none_found')", [$requestId]);
            if ($unresolved > 0) {
                return 'leave.err_unresolved_gap';
            }
            $check = self::check((int) $r['user_id'], (int) $r['leave_type_id'], (string) $r['start_date'], (string) $r['end_date'], (string) $r['half_day'], $requestId);
            if ($check['errors']) {
                return 'leave.err_recheck_failed';
            }
            try {
                DB::tx(static function () use ($r, $requestId, $deciderId, $note, $check) {
                    $n = DB::exec(
                        "UPDATE leave_requests SET status = 'approved', days = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ? AND status IN ('waiting_admin','waiting_owner')",
                        [$check['days'], $deciderId, $note !== '' ? mb_substr($note, 0, 500) : null, $requestId]
                    );
                    if ($n === 0) {
                        throw new RuntimeException('changed');
                    }
                    foreach (DB::all("SELECT * FROM leave_coverage WHERE leave_request_id = ? AND status IN ('accepted','assigned') AND covered_by IS NOT NULL", [$requestId]) as $c) {
                        $plan = Schedule::dayFor((int) $c['covered_by'], (string) $c['cover_date']);
                        if ($plan['scheduled']) {
                            continue; // working anyway: covers with overtime, no schedule change
                        }
                        DB::insert(
                            "INSERT INTO schedule_overrides (user_id, work_date, shift_id, station_id, kind, source_id, created_by) VALUES (?, ?, ?, ?, 'cover', ?, ?)",
                            [(int) $c['covered_by'], (string) $c['cover_date'], $c['shift_id'], $c['station_id'], (int) $c['id'], $deciderId]
                        );
                    }
                    // Days already marked absent (late filing) become leave days
                    DB::exec(
                        "DELETE FROM attendance WHERE user_id = ? AND work_date BETWEEN ? AND ? AND status = 'absent' AND time_in IS NULL AND time_out IS NULL",
                        [(int) $r['user_id'], (string) $r['start_date'], (string) $r['end_date']]
                    );
                });
            } catch (mysqli_sql_exception $e) {
                if ((int) $e->getCode() === 1062) {
                    return 'leave.err_override_conflict';
                }
                throw $e;
            } catch (RuntimeException $e) {
                if ($e->getMessage() === 'changed') {
                    return 'leave.err_not_allowed';
                }
                throw $e;
            }
            foreach (DB::column('SELECT id FROM attendance WHERE user_id = ? AND work_date BETWEEN ? AND ?', [(int) $r['user_id'], (string) $r['start_date'], (string) $r['end_date']]) as $attId) {
                Attendance::recalc((int) $attId);
            }
            Audit::log('leave.approved', 'Approved leave of ' . $r['full_name'] . ' (' . self::rangeText($r) . ')', 'leave', $requestId, 'ok', ['note' => $note]);
            foreach (DB::all("SELECT covered_by, cover_date FROM leave_coverage WHERE leave_request_id = ? AND status IN ('accepted','assigned') AND covered_by IS NOT NULL", [$requestId]) as $c) {
                Notify::user((int) $c['covered_by'], 'cover_confirmed', ['name' => $r['full_name'], 'date' => (string) $c['cover_date']], 'employee/schedule.php');
            }
        } else {
            $n = DB::exec(
                "UPDATE leave_requests SET status = 'rejected', decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ? AND status IN ('waiting_replacement','waiting_admin','waiting_owner')",
                [$deciderId, mb_substr($note, 0, 500), $requestId]
            );
            if ($n === 0) {
                return 'leave.err_not_allowed';
            }
            self::releaseCoverage($requestId, (string) $r['full_name']);
            Audit::log('leave.rejected', 'Rejected leave of ' . $r['full_name'] . ' (' . self::rangeText($r) . ')', 'leave', $requestId, 'ok', ['note' => $note]);
        }

        $approved = $action === 'approve';
        $lang = I18n::pick($r['language'] ?? null);
        $typeName = $type ? self::typeName($type, $lang) : '';
        Notify::user((int) $r['user_id'], $approved ? 'leave_approved' : 'leave_rejected', [
            'type_en' => $type ? $type['name_en'] : '', 'type_tl' => $type ? $type['name_tl'] : '',
            'dates' => self::rangeText($r), 'note' => $note,
        ], 'employee/leave.php');
        Mailer::toUser(
            ['email' => $r['email'], 'full_name' => $r['full_name'], 'language' => $lang],
            'email.leave_decision_subject',
            $approved ? 'email.leave_approved_heading' : 'email.leave_rejected_heading',
            $note !== '' ? ['email.leave_decision_line', 'email.leave_note_line'] : ['email.leave_decision_line'],
            ['type' => $typeName, 'dates' => self::rangeText($r), 'days' => num((float) $r['days']), 'note' => $note],
            'email.open_portal',
            app_url('employee/leave.php')
        );
        return null;
    }

    /** Frees the people who agreed to cover (reject or cancel). */
    private static function releaseCoverage(int $requestId, string $requesterName): void
    {
        $covers = DB::all("SELECT id, covered_by, cover_date FROM leave_coverage WHERE leave_request_id = ? AND status IN ('accepted','assigned') AND covered_by IS NOT NULL", [$requestId]);
        DB::exec("UPDATE leave_cover_requests SET status = 'withdrawn' WHERE status = 'pending' AND coverage_id IN (SELECT id FROM leave_coverage WHERE leave_request_id = ?)", [$requestId]);
        DB::exec("UPDATE leave_coverage SET status = 'released' WHERE leave_request_id = ? AND status IN ('accepted','assigned','requested','searching')", [$requestId]);
        foreach ($covers as $c) {
            DB::exec("DELETE FROM schedule_overrides WHERE kind = 'cover' AND source_id = ?", [(int) $c['id']]);
            Notify::user((int) $c['covered_by'], 'cover_released', ['name' => $requesterName, 'date' => (string) $c['cover_date']], 'employee/schedule.php');
        }
    }

    /** Employee cancels a request (approved leave: only before it starts). */
    public static function cancel(int $userId, int $requestId): ?string
    {
        $r = DB::one('SELECT r.*, u.full_name FROM leave_requests r JOIN users u ON u.id = r.user_id WHERE r.id = ? AND r.user_id = ?', [$requestId, $userId]);
        if ($r === null) {
            return 'common.err_not_found';
        }
        if ($r['status'] === 'approved') {
            if ((string) $r['start_date'] <= today()) {
                return 'leave.err_cancel_started';
            }
        } elseif (!in_array($r['status'], self::OPEN, true)) {
            return 'leave.err_not_allowed';
        }
        $wasApproved = $r['status'] === 'approved';
        $n = DB::exec(
            "UPDATE leave_requests SET status = 'cancelled', cancelled_at = NOW() WHERE id = ? AND status IN ('approved','waiting_replacement','waiting_admin','waiting_owner')",
            [$requestId]
        );
        if ($n === 0) {
            return 'leave.err_not_allowed';
        }
        self::releaseCoverage($requestId, (string) $r['full_name']);
        foreach (DB::column('SELECT id FROM attendance WHERE user_id = ? AND work_date BETWEEN ? AND ?', [$userId, (string) $r['start_date'], (string) $r['end_date']]) as $attId) {
            Attendance::recalc((int) $attId);
        }
        Audit::log('leave.cancelled', $r['full_name'] . ' cancelled leave (' . self::rangeText($r) . ')', 'leave', $requestId);
        if ($wasApproved || in_array($r['status'], ['waiting_admin', 'waiting_owner'], true)) {
            Notify::roles(['admin'], 'leave_cancelled', ['name' => $r['full_name'], 'dates' => self::rangeText($r)], 'admin/leave.php', $userId);
        }
        return null;
    }

    /** Urgency colour of a request in the queue: red (starts within 2 days), yellow (waiting for replacement), green (ready). */
    public static function urgency(array $r): string
    {
        if ((string) $r['start_date'] <= add_days(today(), 2)) {
            return 'red';
        }
        if ($r['status'] === 'waiting_replacement') {
            return 'yellow';
        }
        return 'green';
    }

    // -----------------------------------------------------------------
    // Rules and queries for the admin pages (admin/leave.php, admin/leave-view.php)
    // -----------------------------------------------------------------

    /**
     * Decisions the decider may take on a request right now: approve, reject, recommend_approve,
     * recommend_reject. Admins decide staff leave (when it needs the Owner they recommend instead).
     * The Owner decides Admin leave and the recommended staff leave. Nobody decides their own leave.
     */
    public static function decisionsFor(array $decider, array $r): array
    {
        if ((int) $decider['id'] === (int) $r['user_id']) {
            return [];
        }
        $status = (string) $r['status'];
        $adminRequester = (string) ($r['requester_role'] ?? '') === 'admin';
        if ($decider['role'] === 'owner') {
            if ($status === 'waiting_owner') {
                return ['approve', 'reject'];
            }
            return $adminRequester && in_array($status, self::OPEN, true) ? ['reject'] : [];
        }
        if ($decider['role'] !== 'admin' || $adminRequester) {
            return [];
        }
        $actions = [];
        if (in_array($status, ['waiting_replacement', 'waiting_admin'], true)) {
            $actions[] = 'reject';
        }
        if ($status === 'waiting_admin') {
            if ((int) $r['needs_owner'] === 1) {
                $actions[] = 'recommend_approve';
                $actions[] = 'recommend_reject';
            } else {
                $actions[] = 'approve';
            }
        }
        return $actions;
    }

    /** Whether the viewer may assign someone, accept a gap or search again (Admin for staff, Owner for Admin leave). */
    public static function canCover(array $viewer, array $r): bool
    {
        return in_array((string) $r['status'], self::OPEN, true) && Attendance::canDecide((int) $viewer['id'], (int) $r['user_id']);
    }

    /** Whether the viewer may open the request. Admins see staff leave and their own; the Owner sees Admin leave, what waits for the Owner and what the Owner decided. */
    public static function visibleTo(array $viewer, array $r): bool
    {
        $me = (int) $viewer['id'];
        if ((int) $r['user_id'] === $me) {
            return true;
        }
        $adminRequester = (string) ($r['requester_role'] ?? '') === 'admin';
        if ($viewer['role'] === 'owner') {
            return $adminRequester || (string) $r['status'] === 'waiting_owner' || (int) ($r['decided_by'] ?? 0) === $me;
        }
        return $viewer['role'] === 'admin' && !$adminRequester;
    }

    /** SQL condition and parameters for the requests a viewer may list (same rules as visibleTo). */
    private static function scope(array $viewer): array
    {
        $me = (int) $viewer['id'];
        if ($viewer['role'] === 'owner') {
            return ["(u.role = 'admin' OR r.status = 'waiting_owner' OR r.decided_by = ? OR r.user_id = ?)", [$me, $me]];
        }
        if ($viewer['role'] === 'admin') {
            return ["(u.role <> 'admin' OR r.user_id = ?)", [$me]];
        }
        return ['1 = 0', []];
    }

    /** Tab counts for the queue: open, replacement, approval, decided, and urgent (starts within 2 days). */
    public static function counts(array $viewer): array
    {
        [$scope, $params] = self::scope($viewer);
        $row = DB::one(
            "SELECT SUM(r.status IN ('waiting_replacement','waiting_admin','waiting_owner')) AS open_n,
                    SUM(r.status = 'waiting_replacement') AS replacement_n,
                    SUM(r.status IN ('waiting_admin','waiting_owner')) AS approval_n,
                    SUM(r.status IN ('approved','rejected','cancelled')) AS decided_n,
                    SUM(r.status IN ('waiting_replacement','waiting_admin','waiting_owner') AND r.start_date <= ?) AS urgent_n
             FROM leave_requests r JOIN users u ON u.id = r.user_id WHERE $scope",
            array_merge([add_days(today(), 2)], $params)
        );
        return array_map(static fn ($v) => (int) $v, $row ?? []);
    }

    /** Requests of one queue tab: open | replacement | approval | decided. Open tabs: urgent first, then by start date. */
    public static function queue(array $viewer, string $tab): array
    {
        [$scope, $params] = self::scope($viewer);
        $where = match ($tab) {
            'replacement' => "r.status = 'waiting_replacement'",
            'approval' => "r.status IN ('waiting_admin','waiting_owner')",
            'decided' => "r.status IN ('approved','rejected','cancelled')",
            default => "r.status IN ('waiting_replacement','waiting_admin','waiting_owner')",
        };
        $decided = $tab === 'decided';
        $rows = DB::all(
            "SELECT r.id, r.user_id, r.start_date, r.end_date, r.half_day, r.days, r.status, r.needs_owner, r.coverage_gap,
                    r.admin_recommendation, r.created_at, r.decided_at, r.cancelled_at, r.updated_at,
                    u.full_name, u.photo_path, u.role AS requester_role, e.employee_code, s.name AS station_name,
                    lt.code AS type_code, lt.name_en, lt.name_tl,
                    (SELECT COUNT(*) FROM leave_coverage c WHERE c.leave_request_id = r.id AND c.status NOT IN ('not_needed','released')) AS cover_total,
                    (SELECT COUNT(*) FROM leave_coverage c WHERE c.leave_request_id = r.id AND c.status IN ('accepted','assigned')) AS cover_done,
                    (SELECT COUNT(*) FROM leave_coverage c WHERE c.leave_request_id = r.id AND c.status IN ('searching','requested')) AS cover_open,
                    (SELECT COUNT(*) FROM leave_coverage c WHERE c.leave_request_id = r.id AND c.status = 'none_found') AS cover_gap,
                    (SELECT COUNT(*) FROM leave_coverage c WHERE c.leave_request_id = r.id AND c.status = 'gap_accepted') AS cover_accepted_gap
             FROM leave_requests r
             JOIN users u ON u.id = r.user_id
             JOIN employees e ON e.user_id = r.user_id
             LEFT JOIN stations s ON s.id = e.station_id
             JOIN leave_types lt ON lt.id = r.leave_type_id
             WHERE $scope AND $where
             ORDER BY " . ($decided ? 'COALESCE(r.decided_at, r.cancelled_at, r.updated_at) DESC' : 'r.start_date, r.created_at') . ' LIMIT ' . ($decided ? 200 : 500),
            $params
        );
        foreach ($rows as $i => $row) {
            $rows[$i]['urgency'] = in_array($row['status'], self::OPEN, true) ? self::urgency($row) : null;
        }
        if (!$decided) {
            $rank = ['red' => 0, 'yellow' => 1, 'green' => 2];
            usort($rows, static fn ($a, $b) => [$rank[$a['urgency']] ?? 3, (string) $a['start_date']] <=> [$rank[$b['urgency']] ?? 3, (string) $b['start_date']]);
        }
        return $rows;
    }

    /** One request with the names and type needed by the detail page. */
    public static function detail(int $requestId): ?array
    {
        return DB::one(
            "SELECT r.*, u.full_name, u.role AS requester_role, u.language, e.employee_code, s.name AS station_name,
                    lt.code AS type_code, lt.name_en, lt.name_tl, lt.is_paid, lt.needs_replacement,
                    d.full_name AS decider_name, rv.full_name AS reviewer_name
             FROM leave_requests r
             JOIN users u ON u.id = r.user_id
             JOIN employees e ON e.user_id = r.user_id
             LEFT JOIN stations s ON s.id = e.station_id
             JOIN leave_types lt ON lt.id = r.leave_type_id
             LEFT JOIN users d ON d.id = r.decided_by
             LEFT JOIN users rv ON rv.id = r.admin_reviewed_by
             WHERE r.id = ?",
            [$requestId]
        );
    }

    /** Coverage per day of a request, with who covers it or who was asked. */
    public static function coverageRows(int $requestId): array
    {
        return DB::all(
            "SELECT c.*, st.name AS station_name, sh.name AS shift_name, sh.start_time, sh.end_time,
                    cu.full_name AS covered_name, au.full_name AS asked_name, cr.expires_at AS asked_until
             FROM leave_coverage c
             LEFT JOIN stations st ON st.id = c.station_id
             LEFT JOIN shifts sh ON sh.id = c.shift_id
             LEFT JOIN users cu ON cu.id = c.covered_by
             LEFT JOIN leave_cover_requests cr ON cr.coverage_id = c.id AND cr.status = 'pending'
             LEFT JOIN users au ON au.id = cr.candidate_id
             WHERE c.leave_request_id = ?
             ORDER BY c.cover_date",
            [$requestId]
        );
    }

    /** Audit events of one request, newest first. */
    /**
     * One person's leave requests, newest first. can_cancel follows cancel(): open requests,
     * and approved leave that has not started yet.
     */
    public static function mine(int $userId, int $limit = 50): array
    {
        $rows = DB::all(
            "SELECT r.*, lt.name_en, lt.name_tl, lt.is_paid
             FROM leave_requests r JOIN leave_types lt ON lt.id = r.leave_type_id
             WHERE r.user_id = ? ORDER BY r.id DESC LIMIT " . max(1, min(200, $limit)),
            [$userId]
        );
        $today = today();
        foreach ($rows as $i => $row) {
            $rows[$i]['can_cancel'] = in_array($row['status'], self::OPEN, true)
                || ($row['status'] === 'approved' && (string) $row['start_date'] > $today);
        }
        return $rows;
    }

    /**
     * Replacement requests sent to one person, open ones first (then newest first).
     * is_open: still waiting for an answer = pending, not expired, and the leave still waits for a replacement.
     */
    public static function myCovers(int $userId, int $limit = 30): array
    {
        $rows = DB::all(
            "SELECT cr.id AS cover_id, cr.status, cr.expires_at, cr.responded_at,
                    c.cover_date, c.status AS coverage_status, r.status AS request_status,
                    ru.full_name AS requester_name, st.name AS station_name,
                    sh.name AS shift_name, sh.start_time, sh.end_time
             FROM leave_cover_requests cr
             JOIN leave_coverage c ON c.id = cr.coverage_id
             JOIN leave_requests r ON r.id = c.leave_request_id
             JOIN users ru ON ru.id = r.user_id
             LEFT JOIN stations st ON st.id = c.station_id
             LEFT JOIN shifts sh ON sh.id = c.shift_id
             WHERE cr.candidate_id = ?
             ORDER BY cr.id DESC LIMIT " . max(1, min(200, $limit)),
            [$userId]
        );
        $now = time();
        foreach ($rows as $i => $row) {
            $rows[$i]['is_open'] = $row['status'] === 'pending'
                && strtotime((string) $row['expires_at']) > $now
                && $row['request_status'] === 'waiting_replacement';
        }
        // Stable sort (PHP 8+): open requests move to the top, the order inside each group is kept.
        usort($rows, static fn (array $a, array $b): int => $b['is_open'] <=> $a['is_open']);
        return $rows;
    }

    public static function history(int $requestId, int $limit = 40): array
    {
        return DB::all(
            "SELECT l.created_at, l.event, l.message, l.result, u.full_name AS actor_name
             FROM activity_logs l LEFT JOIN users u ON u.id = l.actor_id
             WHERE l.subject_type = 'leave' AND l.subject_id = ?
             ORDER BY l.id DESC LIMIT " . max(1, $limit),
            [$requestId]
        );
    }
}
