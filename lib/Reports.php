<?php
declare(strict_types=1);

/**
 * Report definitions (docs/system-flow.md section 9). Each report has one fixed definition,
 * so the same numbers appear on screen, in PDF, and in Excel.
 *
 * Column types: text, date, int, number, money. Each report returns:
 *   title, subtitle, columns [label, type, width, align], rows (raw values), totals (positional, optional)
 */
final class Reports
{
    /** key => [label, roles allowed, needs a payroll period] */
    public const LIST = [
        'daily_attendance' => ['roles' => ['admin', 'owner'], 'range' => 'day'],
        'attendance_summary' => ['roles' => ['admin', 'owner'], 'range' => 'month'],
        'leave_utilization' => ['roles' => ['admin', 'owner'], 'range' => 'year'],
        'coverage_gaps' => ['roles' => ['admin', 'owner'], 'range' => 'month'],
        'payroll_register' => ['roles' => ['finance', 'owner'], 'range' => 'period'],
        'headcount' => ['roles' => ['owner'], 'range' => 'month'],
        'device_health' => ['roles' => ['admin', 'owner'], 'range' => 'week'],
    ];

    public static function allowed(string $key, string $role): bool
    {
        return isset(self::LIST[$key]) && in_array($role, self::LIST[$key]['roles'], true);
    }

    /** Builds one report. $from and $to are Y-m-d dates. $periodId is used by the payroll register. */
    public static function build(string $key, string $from, string $to, int $periodId = 0): array
    {
        return match ($key) {
            'daily_attendance' => self::dailyAttendance($from),
            'attendance_summary' => self::attendanceSummary($from, $to),
            'leave_utilization' => self::leaveUtilization($from, $to),
            'coverage_gaps' => self::coverageGaps($from, $to),
            'payroll_register' => self::payrollRegister($periodId),
            'headcount' => self::headcount($from, $to),
            'device_health' => self::deviceHealth($from, $to),
            default => throw new InvalidArgumentException('Unknown report: ' . $key),
        };
    }

    private static function dailyAttendance(string $date): array
    {
        $rows = DB::all(
            "SELECT u.full_name, e.employee_code, s.name AS station, a.time_in, a.time_out, a.late_minutes, a.status, a.is_rest_day, a.half_day_leave
             FROM attendance a
             JOIN users u ON u.id = a.user_id
             LEFT JOIN employees e ON e.user_id = a.user_id
             LEFT JOIN stations s ON s.id = e.station_id
             WHERE a.work_date = ? AND a.is_rest_day = 0
             ORDER BY s.name, u.full_name",
            [$date]
        );
        $leave = (int) DB::value(
            "SELECT COUNT(*) FROM leave_requests WHERE status = 'approved' AND ? BETWEEN start_date AND end_date",
            [$date]
        );
        $out = [];
        $counts = ['present' => 0, 'late' => 0, 'absent' => 0, 'missing' => 0];
        foreach ($rows as $r) {
            $present = $r['time_in'] !== null;
            $counts['present'] += $present ? 1 : 0;
            $counts['late'] += (int) $r['late_minutes'] > 0 ? 1 : 0;
            $counts['absent'] += $r['status'] === 'absent' ? 1 : 0;
            $counts['missing'] += $r['status'] === 'missing_punch' ? 1 : 0;
            $out[] = [
                (string) $r['full_name'],
                (string) ($r['employee_code'] ?? ''),
                (string) ($r['station'] ?? ''),
                $r['time_in'] !== null ? fmt_time((string) $r['time_in']) : '—',
                $r['time_out'] !== null ? fmt_time((string) $r['time_out']) : '—',
                (int) $r['late_minutes'],
                (string) $r['status'],
            ];
        }
        return [
            'title' => t('reports.daily_attendance'),
            'subtitle' => fmt_date($date),
            'columns' => [
                [t('common.name'), 'text', 40, 'L'], [t('common.code'), 'text', 16, 'L'], [t('common.station'), 'text', 30, 'L'],
                [t('reports.col_time_in'), 'text', 14, 'L'], [t('reports.col_time_out'), 'text', 14, 'L'],
                [t('reports.col_late_min'), 'int', 14, 'R'], [t('common.status'), 'text', 22, 'L'],
            ],
            'rows' => $out,
            'totals' => [t('common.total'), '', '', $counts['present'] . ' ' . t('reports.present'), $counts['late'] . ' ' . t('reports.late'), '', $counts['absent'] . ' ' . t('reports.absent') . ' · ' . $leave . ' ' . t('reports.on_leave')],
            'summary' => ['present' => $counts['present'], 'late' => $counts['late'], 'absent' => $counts['absent'], 'missing' => $counts['missing'], 'leave' => $leave],
        ];
    }

    private static function attendanceSummary(string $from, string $to): array
    {
        $rows = DB::all(
            "SELECT u.full_name, e.employee_code,
                    SUM(a.time_in IS NOT NULL) AS days,
                    SUM(a.late_minutes > 0) AS late_days,
                    SUM(a.ot_approved_minutes) AS ot_minutes,
                    SUM(a.status = 'absent') AS absences
             FROM attendance a
             JOIN users u ON u.id = a.user_id
             LEFT JOIN employees e ON e.user_id = a.user_id
             WHERE a.work_date BETWEEN ? AND ? AND a.is_rest_day = 0
             GROUP BY a.user_id, u.full_name, e.employee_code
             ORDER BY u.full_name",
            [$from, $to]
        );
        $out = [];
        $tot = [0, 0, 0, 0];
        foreach ($rows as $r) {
            $ot = round((int) $r['ot_minutes'] / 60, 2);
            $out[] = [(string) $r['full_name'], (string) ($r['employee_code'] ?? ''), (int) $r['days'], (int) $r['late_days'], $ot, (int) $r['absences']];
            $tot[0] += (int) $r['days'];
            $tot[1] += (int) $r['late_days'];
            $tot[2] += $ot;
            $tot[3] += (int) $r['absences'];
        }
        return [
            'title' => t('reports.attendance_summary'),
            'subtitle' => fmt_date($from) . ' – ' . fmt_date($to),
            'columns' => [
                [t('common.name'), 'text', 40, 'L'], [t('common.code'), 'text', 16, 'L'],
                [t('reports.col_days'), 'int', 12, 'R'], [t('reports.col_late_days'), 'int', 14, 'R'],
                [t('reports.col_ot_hours'), 'number', 14, 'R'], [t('reports.col_absences'), 'int', 12, 'R'],
            ],
            'rows' => $out,
            'totals' => [t('common.total'), '', $tot[0], $tot[1], round($tot[2], 2), $tot[3]],
        ];
    }

    private static function leaveUtilization(string $from, string $to): array
    {
        $rows = DB::all(
            "SELECT u.full_name, lt.code, lt.name_en, SUM(CASE WHEN lr.status = 'approved' THEN lr.days ELSE 0 END) AS used,
                    SUM(CASE WHEN lr.status IN ('waiting_replacement','waiting_admin','waiting_owner') THEN lr.days ELSE 0 END) AS pending
             FROM leave_requests lr
             JOIN users u ON u.id = lr.user_id
             JOIN leave_types lt ON lt.id = lr.leave_type_id
             WHERE lr.start_date <= ? AND lr.end_date >= ?
             GROUP BY lr.user_id, u.full_name, lt.id, lt.code, lt.name_en
             ORDER BY u.full_name, lt.code",
            [$to, $from]
        );
        $out = [];
        $used = 0.0;
        $pending = 0.0;
        foreach ($rows as $r) {
            $out[] = [(string) $r['full_name'], (string) $r['name_en'], (float) $r['used'], (float) $r['pending']];
            $used += (float) $r['used'];
            $pending += (float) $r['pending'];
        }
        return [
            'title' => t('reports.leave_utilization'),
            'subtitle' => fmt_date($from) . ' – ' . fmt_date($to),
            'columns' => [
                [t('common.name'), 'text', 40, 'L'], [t('reports.col_leave_type'), 'text', 36, 'L'],
                [t('reports.col_used'), 'number', 14, 'R'], [t('reports.col_pending'), 'number', 14, 'R'],
            ],
            'rows' => $out,
            'totals' => [t('common.total'), '', round($used, 2), round($pending, 2)],
        ];
    }

    private static function coverageGaps(string $from, string $to): array
    {
        $rows = DB::all(
            "SELECT lc.cover_date, u.full_name AS absent_name, lc.status
             FROM leave_coverage lc
             JOIN leave_requests lr ON lr.id = lc.leave_request_id
             JOIN users u ON u.id = lr.user_id
             WHERE lc.cover_date BETWEEN ? AND ? AND lc.status IN ('none_found','gap_accepted')
             ORDER BY lc.cover_date",
            [$from, $to]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[] = [fmt_date((string) $r['cover_date']), (string) $r['absent_name'], (string) $r['status']];
        }
        return [
            'title' => t('reports.coverage_gaps'),
            'subtitle' => fmt_date($from) . ' – ' . fmt_date($to),
            'columns' => [
                [t('common.date'), 'text', 24, 'L'], [t('common.name'), 'text', 50, 'L'], [t('common.status'), 'text', 30, 'L'],
            ],
            'rows' => $out,
            'totals' => [t('common.total'), '', count($out)],
        ];
    }

    private static function payrollRegister(int $periodId): array
    {
        $period = DB::one('SELECT * FROM payroll_periods WHERE id = ?', [$periodId]);
        $entries = $period === null ? [] : DB::all(
            "SELECT u.full_name, e.employee_code, pe.gross_pay, pe.total_deductions, pe.net_pay
             FROM payroll_entries pe
             JOIN users u ON u.id = pe.user_id
             LEFT JOIN employees e ON e.user_id = pe.user_id
             WHERE pe.period_id = ?
             ORDER BY u.full_name",
            [$periodId]
        );
        $out = [];
        $g = $d = $n = 0.0;
        foreach ($entries as $r) {
            $out[] = [(string) $r['full_name'], (string) ($r['employee_code'] ?? ''), (float) $r['gross_pay'], (float) $r['total_deductions'], (float) $r['net_pay']];
            $g += (float) $r['gross_pay'];
            $d += (float) $r['total_deductions'];
            $n += (float) $r['net_pay'];
        }
        return [
            'title' => t('reports.payroll_register'),
            'subtitle' => $period === null ? '—' : Payroll::periodLabel($period) . ' · ' . t('common.status') . ': ' . t('payroll.stage_' . $period['status']),
            'columns' => [
                [t('common.name'), 'text', 40, 'L'], [t('common.code'), 'text', 16, 'L'],
                [t('reports.col_gross'), 'money', 18, 'R'], [t('reports.col_deductions'), 'money', 18, 'R'], [t('reports.col_net'), 'money', 18, 'R'],
            ],
            'rows' => $out,
            'totals' => [t('common.total'), '', round($g, 2), round($d, 2), round($n, 2)],
        ];
    }

    private static function headcount(string $from, string $to): array
    {
        $byStation = DB::all(
            "SELECT COALESCE(s.name, ?) AS station, COUNT(*) AS n
             FROM users u
             LEFT JOIN employees e ON e.user_id = u.id
             LEFT JOIN stations s ON s.id = e.station_id
             WHERE u.status = 'active' AND u.role IN ('admin','finance','employee')
             GROUP BY s.name ORDER BY s.name",
            [t('common.none')]
        );
        $new = (int) DB::value(
            "SELECT COUNT(*) FROM employees WHERE start_date BETWEEN ? AND ?",
            [$from, $to]
        );
        $left = (int) DB::value(
            "SELECT COUNT(*) FROM users WHERE status = 'deactivated' AND deactivated_at BETWEEN ? AND ?",
            [$from . ' 00:00:00', $to . ' 23:59:59']
        );
        $out = [];
        $total = 0;
        foreach ($byStation as $r) {
            $out[] = [(string) $r['station'], (int) $r['n']];
            $total += (int) $r['n'];
        }
        $out[] = [t('reports.new_hires'), $new];
        $out[] = [t('reports.deactivated'), $left];
        return [
            'title' => t('reports.headcount'),
            'subtitle' => fmt_date($from) . ' – ' . fmt_date($to),
            'columns' => [[t('common.station'), 'text', 60, 'L'], [t('reports.col_count'), 'int', 20, 'R']],
            'rows' => $out,
            'totals' => [t('common.total'), $total],
        ];
    }

    private static function deviceHealth(string $from, string $to): array
    {
        $devices = DB::all('SELECT id, name, serial_no FROM devices WHERE is_active = 1 ORDER BY name');
        $out = [];
        foreach ($devices as $d) {
            $uptime = Devices::uptime((int) $d['id'], $from, $to);
            $assisted = (int) DB::value(
                "SELECT COUNT(*) FROM attendance_punches WHERE device_id = ? AND source = 'admin_assisted' AND is_active = 1 AND DATE(punch_time) BETWEEN ? AND ?",
                [(int) $d['id'], $from, $to]
            );
            $out[] = [(string) $d['name'], (string) $d['serial_no'], $uptime === null ? '—' : round($uptime, 1) . '%', $assisted];
        }
        return [
            'title' => t('reports.device_health'),
            'subtitle' => fmt_date($from) . ' – ' . fmt_date($to),
            'columns' => [
                [t('common.name'), 'text', 40, 'L'], [t('devices.col_serial'), 'text', 26, 'L'],
                [t('reports.col_uptime'), 'text', 16, 'R'], [t('reports.col_assisted'), 'int', 18, 'R'],
            ],
            'rows' => $out,
            'totals' => [],
        ];
    }
}
