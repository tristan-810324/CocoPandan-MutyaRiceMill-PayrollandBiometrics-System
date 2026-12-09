<?php
declare(strict_types=1);

/**
 * Attendance engine: punches, day calculation, corrections, overtime,
 * admin-assisted entries and the automatic jobs (auto-close, absent,
 * tardiness warning).
 *
 * Rules (docs/system-flow.md section 5):
 * - Work date of a night shift = the date the shift starts.
 * - Late: time in after shift start + grace; counted from shift start.
 * - Undertime: time out before shift end - grace; counted to shift end.
 * - Overtime candidate: time out after shift end + threshold; counted
 *   from shift end; needs approval before payroll counts it.
 * - Exact to the minute, no rounding.
 */
final class Attendance
{
    public const TYPES = ['time_in', 'lunch_out', 'lunch_in', 'time_out'];

    // -----------------------------------------------------------------
    // Locks and rows
    // -----------------------------------------------------------------

    /** True when the date is inside a finalized or released payroll period. */
    public static function locked(string $date): bool
    {
        return (bool) DB::value(
            "SELECT 1 FROM payroll_periods WHERE status IN ('finalized','released') AND ? BETWEEN period_start AND period_end LIMIT 1",
            [$date]
        );
    }

    /** Gets (or creates) the attendance row of a person for a work date. */
    public static function row(int $userId, string $date): array
    {
        $row = DB::one('SELECT * FROM attendance WHERE user_id = ? AND work_date = ?', [$userId, $date]);
        if ($row !== null) {
            return $row;
        }
        $day = Schedule::dayFor($userId, $date);
        DB::exec(
            'INSERT IGNORE INTO attendance (user_id, work_date, shift_id, station_id, scheduled_start, scheduled_end, paid_minutes, is_rest_day, half_day_leave)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId, $date, $day['shift_id'], $day['station_id'], $day['start'], $day['end'],
                $day['scheduled'] ? (int) $day['paid_minutes'] : null, $day['is_rest_day'] ? 1 : 0, $day['half_day'],
            ]
        );
        return DB::one('SELECT * FROM attendance WHERE user_id = ? AND work_date = ?', [$userId, $date]);
    }

    /** Active punches of a day, keyed by type (latest wins). */
    public static function punches(int $attendanceId, bool $includeInactive = false): array
    {
        return DB::all(
            'SELECT p.*, u.full_name AS entered_by_name, d.name AS device_name
             FROM attendance_punches p
             LEFT JOIN users u ON u.id = p.entered_by
             LEFT JOIN devices d ON d.id = p.device_id
             WHERE p.attendance_id = ?' . ($includeInactive ? '' : ' AND p.is_active = 1') . '
             ORDER BY p.punch_time, p.id',
            [$attendanceId]
        );
    }

    // -----------------------------------------------------------------
    // Applying a punch
    // -----------------------------------------------------------------

    /**
     * Finds the work date of a punch. A punch belongs to a scheduled day when
     * it falls between 4 hours before the shift start and 6 hours after the
     * shift end. An open day of the previous date wins (night shift time out).
     */
    public static function workDateFor(int $userId, string $time): string
    {
        $date = substr($time, 0, 10);
        $prev = add_days($date, -1);
        $book = Schedule::load([$userId], $prev, $date);
        $candidates = [];
        foreach ([$prev, $date] as $d) {
            $day = $book->day($userId, $d);
            if ($day['scheduled'] && $time >= add_minutes((string) $day['start'], -240) && $time <= add_minutes((string) $day['end'], 360)) {
                $candidates[$d] = true;
            }
        }
        $prevRow = DB::one('SELECT time_in, time_out FROM attendance WHERE user_id = ? AND work_date = ?', [$userId, $prev]);
        $prevOpen = $prevRow !== null && $prevRow['time_in'] !== null && $prevRow['time_out'] === null && (string) $prevRow['time_in'] < $time;
        if (isset($candidates[$prev]) && ($prevOpen || !isset($candidates[$date]))) {
            return $prev;
        }
        if (isset($candidates[$date])) {
            return $date;
        }
        if ($prevOpen && minutes_between((string) $prevRow['time_in'], $time) <= 16 * 60) {
            return $prev;
        }
        return $date;
    }

    /**
     * Guesses the type of a punch from what is already recorded and the
     * time of day. Returns [type, needs_review].
     */
    public static function classify(array $row, array $day, string $t): array
    {
        $in = $row['time_in'];
        $lo = $row['lunch_out'];
        $li = $row['lunch_in'];
        $out = $row['time_out'];

        if (!$day['scheduled'] || $day['half_day'] !== 'none') {
            // No lunch tracking: first punch = time in, later punches = time out
            if ($in === null) {
                return ['time_in', false];
            }
            if ($t < (string) $in) {
                return ['extra', true];
            }
            return ['time_out', false];
        }

        [$expStart, $expEnd] = Schedule::expected($day);
        $mid = (string) $day['midpoint'];
        $lunchFrom = add_minutes($mid, -150);
        $lunchTo = add_minutes($mid, 150);

        if ($in === null) {
            if ($t < $mid) {
                return ['time_in', false];
            }
            if ($t < add_minutes((string) $expEnd, -60)) {
                return ['time_in', true];
            }
            return ['time_out', true];
        }
        if ($t < $lunchFrom) {
            return ['extra', true];
        }
        if ($t <= $lunchTo) {
            if ($lo === null && $out === null) {
                return ['lunch_out', false];
            }
            if ($lo !== null && $li === null && $out === null) {
                return ['lunch_in', false];
            }
            return ['time_out', false];
        }
        if ($lo !== null && $li === null && $out === null && $t < add_minutes((string) $expEnd, -60)) {
            return ['lunch_in', true];
        }
        return ['time_out', false];
    }

    /**
     * Records a punch.
     * $type null = classify automatically (biometric).
     * $forceDate = work date to use (corrections and edits).
     * $extra: device_id, entered_by, punch_log_id, correction_id, reason
     * Returns ['result' => applied|duplicate|locked, 'attendance_id' => ?int, 'type' => ?string, 'review' => bool]
     */
    public static function applyPunch(int $userId, string $time, ?string $type, string $source, array $extra = [], ?string $forceDate = null): array
    {
        return DB::tx(static function () use ($userId, $time, $type, $source, $extra, $forceDate) {
            $date = $forceDate ?? self::workDateFor($userId, $time);
            if (self::locked($date)) {
                return ['result' => 'locked', 'attendance_id' => null, 'type' => null, 'review' => false, 'date' => $date];
            }
            $row = self::row($userId, $date);
            // Lock the row so two punches at the same moment do not race
            $row = DB::one('SELECT * FROM attendance WHERE id = ? FOR UPDATE', [(int) $row['id']]);
            $day = Schedule::dayFor($userId, $date);

            if ($source === 'biometric') {
                $window = max(0, Settings::int('duplicate_punch_minutes'));
                $near = DB::value(
                    'SELECT COUNT(*) FROM attendance_punches WHERE attendance_id = ? AND is_active = 1
                     AND punch_time BETWEEN ? AND ?',
                    [(int) $row['id'], add_minutes($time, -$window), add_minutes($time, $window)]
                );
                if ((int) $near > 0) {
                    return ['result' => 'duplicate', 'attendance_id' => (int) $row['id'], 'type' => null, 'review' => false, 'date' => $date];
                }
            }

            $review = false;
            if ($type === null) {
                [$type, $review] = self::classify($row, $day, $time);
            }

            if ($type !== 'extra') {
                $existing = $row[$type] ?? null;
                if ($existing !== null && $source === 'biometric') {
                    // Out-of-order sync: keep the latest time out, the earliest time in
                    $keepExisting = ($type === 'time_out' && (string) $existing > $time) || ($type !== 'time_out' && (string) $existing < $time);
                    if ($keepExisting) {
                        $type = 'extra';
                        $review = true;
                    }
                }
            }

            if ($type !== 'extra') {
                DB::exec(
                    "UPDATE attendance_punches SET is_active = 0 WHERE attendance_id = ? AND punch_type = ? AND is_active = 1",
                    [(int) $row['id'], $type]
                );
            }
            DB::insert(
                'INSERT INTO attendance_punches (attendance_id, punch_type, punch_time, source, device_id, entered_by, punch_log_id, correction_id, reason, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    (int) $row['id'], $type, $time, $source,
                    $extra['device_id'] ?? null, $extra['entered_by'] ?? null, $extra['punch_log_id'] ?? null,
                    $extra['correction_id'] ?? null, isset($extra['reason']) ? mb_substr((string) $extra['reason'], 0, 255) : null,
                    $type === 'extra' ? 0 : 1,
                ]
            );

            $sets = [];
            $params = [];
            if ($type !== 'extra') {
                $sets[] = $type . ' = ?';
                $params[] = $time;
            }
            if ($review) {
                $sets[] = 'needs_review = 1';
            }
            if ($source === 'admin_assisted') {
                $sets[] = 'has_admin_assisted = 1';
            }
            if ($source === 'correction') {
                $sets[] = 'has_correction = 1';
            }
            if ($sets) {
                $params[] = (int) $row['id'];
                DB::exec('UPDATE attendance SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
            }
            self::recalc((int) $row['id']);
            return ['result' => 'applied', 'attendance_id' => (int) $row['id'], 'type' => $type, 'review' => $review, 'date' => $date];
        });
    }

    /** Removes the active punch of a type (admin edit). */
    public static function clearPunch(int $attendanceId, string $type): void
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Unknown punch type');
        }
        DB::exec('UPDATE attendance_punches SET is_active = 0 WHERE attendance_id = ? AND punch_type = ? AND is_active = 1', [$attendanceId, $type]);
        DB::exec("UPDATE attendance SET $type = NULL WHERE id = ?", [$attendanceId]);
        self::recalc($attendanceId);
    }

    // -----------------------------------------------------------------
    // Day calculation
    // -----------------------------------------------------------------

    /** Recomputes late, undertime, worked, night and overtime minutes and the status. */
    public static function recalc(int $attendanceId): void
    {
        $a = DB::one('SELECT * FROM attendance WHERE id = ?', [$attendanceId]);
        if ($a === null) {
            return;
        }
        $userId = (int) $a['user_id'];
        $date = (string) $a['work_date'];
        $day = Schedule::dayFor($userId, $date);

        $in = $a['time_in'] !== null ? (string) $a['time_in'] : null;
        $lo = $a['lunch_out'] !== null ? (string) $a['lunch_out'] : null;
        $li = $a['lunch_in'] !== null ? (string) $a['lunch_in'] : null;
        $out = $a['time_out'] !== null ? (string) $a['time_out'] : null;

        $grace = max(0, Settings::int('grace_minutes'));
        $threshold = max(0, Settings::int('ot_threshold_minutes'));
        [$expStart, $expEnd] = Schedule::expected($day);
        $break = $day['scheduled'] ? max(0, minutes_between((string) $day['start'], (string) $day['end']) - (int) $day['paid_minutes']) : 60;

        $late = 0;
        if ($in !== null && $expStart !== null) {
            $diff = minutes_between($expStart, $in);
            if ($diff > $grace) {
                $late = $diff;
            }
        }
        $under = 0;
        if ($out !== null && $expEnd !== null) {
            $diff = minutes_between($out, $expEnd);
            if ($diff > $grace) {
                $under = $diff;
            }
        }

        $worked = 0;
        $breakFrom = null;
        $breakTo = null;
        if ($in !== null && $out !== null && $out > $in) {
            $span = minutes_between($in, $out);
            if ($lo !== null && $li !== null && $li > $lo && $lo >= $in && $li <= $out) {
                $breakFrom = $lo;
                $breakTo = $li;
                $brk = minutes_between($lo, $li);
            } elseif ($span >= 300) {
                $brk = $break;
                $center = $day['scheduled'] && $day['half_day'] === 'none' ? (string) $day['midpoint'] : add_minutes($in, intdiv($span, 2));
                $breakFrom = add_minutes($center, -intdiv($brk, 2));
                $breakTo = add_minutes($breakFrom, $brk);
            } else {
                $brk = 0;
            }
            $worked = max(0, $span - $brk);
        }

        $ot = 0;
        if ($out !== null) {
            if ($expEnd !== null) {
                $after = minutes_between($expEnd, $out);
                if ($after > $threshold) {
                    $ot = $after;
                }
            } else {
                $normal = max(1, Settings::int('hours_per_day')) * 60;
                if ($worked - $normal > $threshold) {
                    $ot = $worked - $normal;
                }
            }
        }

        $night = 0;
        if ($in !== null && $out !== null && $out > $in) {
            $night = self::nightMinutes($in, $out);
            if ($breakFrom !== null && $breakTo !== null) {
                $night -= self::nightMinutes($breakFrom, $breakTo);
            }
            $night = max(0, $night);
        }

        $hasAny = $in !== null || $lo !== null || $li !== null || $out !== null;
        if ($in !== null && $out !== null) {
            $status = 'complete';
        } elseif (!$hasAny) {
            $status = $a['status'] === 'absent' ? 'absent' : 'open';
        } elseif ($a['closed_at'] !== null) {
            $status = 'missing_punch';
        } else {
            $status = 'open';
        }

        $otStatus = (string) $a['ot_status'];
        $otApproved = (int) $a['ot_approved_minutes'];
        if ($ot <= 0) {
            $otStatus = 'none';
            $otApproved = 0;
        } elseif ($otStatus === 'none') {
            $otStatus = 'pending';
        } elseif ($otStatus === 'approved') {
            $otApproved = min($otApproved, $ot);
        }

        DB::exec(
            'UPDATE attendance SET shift_id = ?, station_id = ?, scheduled_start = ?, scheduled_end = ?, paid_minutes = ?, is_rest_day = ?, half_day_leave = ?,
                    status = ?, late_minutes = ?, undertime_minutes = ?, worked_minutes = ?, night_minutes = ?, ot_minutes = ?, ot_status = ?, ot_approved_minutes = ?
             WHERE id = ?',
            [
                $day['shift_id'], $day['station_id'] ?? ($a['station_id'] !== null ? (int) $a['station_id'] : null), $day['start'], $day['end'],
                $day['scheduled'] ? (int) $day['paid_minutes'] : null, $day['is_rest_day'] ? 1 : 0, $day['half_day'],
                $status, min(65535, $late), min(65535, $under), min(65535, $worked), min(65535, $night), min(65535, $ot), $otStatus, min(65535, $otApproved),
                $attendanceId,
            ]
        );
    }

    /** Minutes between two times that fall inside the night window (default 10 PM - 6 AM). */
    public static function nightMinutes(string $from, string $to): int
    {
        if ($to <= $from) {
            return 0;
        }
        $startClock = Settings::get('night_start', '22:00');
        $endClock = Settings::get('night_end', '06:00');
        if (!valid_time($startClock) || !valid_time($endClock)) {
            $startClock = '22:00';
            $endClock = '06:00';
        }
        $total = 0;
        $first = add_days(substr($from, 0, 10), -1);
        $last = substr($to, 0, 10);
        foreach (date_range($first, $last) as $d) {
            $wStart = $d . ' ' . substr($startClock, 0, 5) . ':00';
            $wEnd = (substr($endClock, 0, 5) <= substr($startClock, 0, 5) ? add_days($d, 1) : $d) . ' ' . substr($endClock, 0, 5) . ':00';
            $s = max($from, $wStart);
            $e = min($to, $wEnd);
            if ($e > $s) {
                $total += minutes_between($s, $e);
            }
        }
        return $total;
    }

    // -----------------------------------------------------------------
    // Biometric punches from the bridge
    // -----------------------------------------------------------------

    /**
     * Stores one punch sent by the bridge and applies it.
     * Returns the result: applied, duplicate, already, unmatched, outside_employment, ignored, invalid.
     */
    public static function ingest(string $serial, string $pin, string $time, ?string $verify = null): string
    {
        $serial = mb_substr(trim($serial), 0, 60);
        $pin = mb_substr(trim($pin), 0, 20);
        $ts = strtotime($time);
        if ($serial === '' || $pin === '' || $ts === false || $ts > time() + 300 || $ts < strtotime('-400 days')) {
            return 'invalid';
        }
        $time = date('Y-m-d H:i:s', $ts);

        $device = DB::one('SELECT * FROM devices WHERE serial_no = ?', [$serial]);
        $logId = DB::insert(
            "INSERT IGNORE INTO punch_logs (device_id, device_serial, device_user_id, punch_time, verify_mode, result) VALUES (?, ?, ?, ?, ?, 'unmatched')",
            [$device ? (int) $device['id'] : null, $serial, $pin, $time, $verify !== null ? mb_substr($verify, 0, 20) : null]
        );
        if ($logId === 0) {
            return 'already';
        }
        if ($device === null || (int) $device['is_active'] !== 1) {
            return 'unmatched';
        }
        return self::processLog($logId);
    }

    /** Applies a stored punch log (also used to re-process unmatched punches). */
    public static function processLog(int $logId): string
    {
        $log = DB::one('SELECT * FROM punch_logs WHERE id = ?', [$logId]);
        if ($log === null) {
            return 'invalid';
        }
        $device = $log['device_id'] !== null
            ? DB::one('SELECT * FROM devices WHERE id = ?', [(int) $log['device_id']])
            : DB::one('SELECT * FROM devices WHERE serial_no = ?', [(string) $log['device_serial']]);
        if ($device === null || (int) $device['is_active'] !== 1) {
            return 'unmatched';
        }
        $emp = DB::one(
            'SELECT e.user_id, e.start_date, e.last_day, u.status, u.full_name, u.role
             FROM employees e JOIN users u ON u.id = e.user_id WHERE e.device_user_id = ?',
            [(string) $log['device_user_id']]
        );
        $time = (string) $log['punch_time'];
        if ($emp === null) {
            DB::exec('UPDATE punch_logs SET device_id = ?, result = ? WHERE id = ?', [(int) $device['id'], 'unmatched', $logId]);
            return 'unmatched';
        }
        $userId = (int) $emp['user_id'];
        $date = substr($time, 0, 10);
        if ($emp['status'] === 'deactivated' || (string) $emp['start_date'] > $date || ($emp['last_day'] !== null && add_days((string) $emp['last_day'], 1) < $date)) {
            DB::exec("UPDATE punch_logs SET device_id = ?, user_id = ?, result = 'outside_employment' WHERE id = ?", [(int) $device['id'], $userId, $logId]);
            return 'outside_employment';
        }

        $res = self::applyPunch($userId, $time, null, 'biometric', ['device_id' => (int) $device['id'], 'punch_log_id' => $logId]);
        $result = $res['result'] === 'applied' ? 'applied' : ($res['result'] === 'duplicate' ? 'duplicate' : 'ignored');
        DB::exec(
            'UPDATE punch_logs SET device_id = ?, user_id = ?, attendance_id = ?, result = ? WHERE id = ?',
            [(int) $device['id'], $userId, $res['attendance_id'], $result, $logId]
        );

        // The device works again: close a "down" report automatically
        DB::exec('UPDATE devices SET last_punch_at = GREATEST(COALESCE(last_punch_at, ?), ?) WHERE id = ?', [$time, $time, (int) $device['id']]);
        if ((int) $device['is_down'] === 1) {
            Devices::clearDown((int) $device['id'], true);
        }

        if ($res['result'] === 'locked') {
            Audit::warning('attendance.punch_locked', 'Punch ignored: payroll period already finalized', 'user', $userId, ['time' => $time, 'date' => $res['date']]);
            return 'ignored';
        }
        if ($res['result'] !== 'applied') {
            return $result;
        }

        $att = DB::one('SELECT * FROM attendance WHERE id = ?', [(int) $res['attendance_id']]);
        Audit::log('attendance.punch', $emp['full_name'] . ': ' . $res['type'] . ' ' . fmt_time($time), 'attendance', (int) $res['attendance_id'], $res['review'] ? 'warning' : 'ok', ['type' => $res['type'], 'time' => $time, 'device' => $device['serial_no']]);
        self::afterPunch($att, (string) $res['type'], $time, (bool) $res['review']);
        return 'applied';
    }

    /** Notifications and flags after a punch was recorded. */
    private static function afterPunch(array $att, string $type, string $time, bool $review): void
    {
        $userId = (int) $att['user_id'];
        $recent = strtotime($time) >= time() - 2 * 3600;
        if ($type === 'time_in') {
            if ((int) $att['late_minutes'] > 0) {
                Audit::log('attendance.late', 'Late by ' . $att['late_minutes'] . ' min', 'attendance', (int) $att['id'], 'warning', ['minutes' => (int) $att['late_minutes']]);
                if ($recent) {
                    Notify::user($userId, 'punch_in_late', ['time' => fmt_time($time), 'minutes' => (int) $att['late_minutes']], 'employee/attendance.php');
                }
                self::checkTardiness($userId, substr((string) $att['work_date'], 0, 7));
            } elseif ($recent) {
                Notify::user($userId, 'punch_in_ontime', ['time' => fmt_time($time)], 'employee/attendance.php');
            }
        } elseif ($type === 'time_out') {
            if ((int) $att['undertime_minutes'] > 0) {
                Audit::log('attendance.early_out', 'Early out by ' . $att['undertime_minutes'] . ' min', 'attendance', (int) $att['id'], 'warning', ['minutes' => (int) $att['undertime_minutes']]);
            }
            if ($recent) {
                Notify::user($userId, 'punch_out', ['time' => fmt_time($time)], 'employee/attendance.php');
            }
        }
        if ($review) {
            Audit::warning('attendance.needs_review', 'Punch could not be matched clearly; day marked Needs review', 'attendance', (int) $att['id'], ['time' => $time]);
        }
    }

    // -----------------------------------------------------------------
    // Admin-assisted entry (device down)
    // -----------------------------------------------------------------

    /** True when "now" is inside the hours of any active shift. */
    public static function inShiftHours(?int $now = null): bool
    {
        $now = $now ?? time();
        $stamp = date('Y-m-d H:i:s', $now);
        foreach (Schedule::shifts(true) as $shift) {
            foreach ([date('Y-m-d', $now - 86400), date('Y-m-d', $now)] as $d) {
                [$start, $end] = Schedule::times($shift, $d);
                if ($stamp >= $start && $stamp <= $end) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Checks whether the device really looks broken. Returns the reasons
     * found (empty = the device looks healthy and assisted entry is blocked).
     */
    public static function deviceProblems(array $device): array
    {
        $reasons = [];
        if ((int) $device['is_down'] === 1) {
            $reasons[] = 'down';
        }
        $hb = max(1, Settings::int('device_heartbeat_minutes'));
        if ($device['last_heartbeat_at'] === null || strtotime((string) $device['last_heartbeat_at']) < time() - $hb * 60) {
            $reasons[] = 'no_heartbeat';
        }
        $idle = max(1, Settings::int('device_idle_minutes'));
        if (self::inShiftHours() && ($device['last_punch_at'] === null || strtotime((string) $device['last_punch_at']) < time() - $idle * 60)) {
            $reasons[] = 'no_punches';
        }
        return $reasons;
    }

    /**
     * Admin records a punch for an employee because the device is down.
     * Returns ['ok' => bool, 'error' => ?translation key, 'reasons' => []]
     */
    public static function recordAssisted(int $adminId, int $userId, string $type, string $time, int $deviceId, string $reason): array
    {
        if ($adminId === $userId) {
            return ['ok' => false, 'error' => 'attendance.err_own_entry'];
        }
        if (!in_array($type, self::TYPES, true)) {
            return ['ok' => false, 'error' => 'attendance.err_type'];
        }
        $ts = strtotime($time);
        if ($ts === false || $ts > time() + 120 || $ts < time() - 12 * 3600) {
            return ['ok' => false, 'error' => 'attendance.err_assisted_time'];
        }
        $time = date('Y-m-d H:i:00', $ts);
        $device = DB::one('SELECT * FROM devices WHERE id = ? AND is_active = 1', [$deviceId]);
        if ($device === null) {
            return ['ok' => false, 'error' => 'attendance.err_device'];
        }
        $emp = DB::one(
            "SELECT u.id, u.full_name, u.status, e.start_date, e.last_day FROM users u JOIN employees e ON e.user_id = u.id
             WHERE u.id = ? AND u.role IN ('admin','finance','employee')",
            [$userId]
        );
        if ($emp === null || $emp['status'] === 'deactivated') {
            return ['ok' => false, 'error' => 'attendance.err_employee'];
        }
        $reasons = self::deviceProblems($device);
        if (!$reasons) {
            Audit::warning('attendance.assisted_blocked', 'Assisted entry blocked: device "' . $device['name'] . '" looks healthy', 'user', $userId, [
                'device' => $device['serial_no'], 'type' => $type, 'time' => $time,
            ]);
            return ['ok' => false, 'error' => 'attendance.err_device_healthy', 'reasons' => []];
        }
        $date = self::workDateFor($userId, $time);
        if ((string) $emp['start_date'] > $date || ($emp['last_day'] !== null && (string) $emp['last_day'] < $date)) {
            return ['ok' => false, 'error' => 'attendance.err_not_employed'];
        }
        $res = self::applyPunch($userId, $time, $type, 'admin_assisted', [
            'device_id' => $deviceId, 'entered_by' => $adminId, 'reason' => $reason,
        ], $date);
        if ($res['result'] === 'locked') {
            return ['ok' => false, 'error' => 'attendance.err_locked'];
        }
        Audit::log('attendance.admin_assisted', 'Admin-assisted ' . $type . ' for ' . $emp['full_name'] . ' at ' . fmt_time($time), 'attendance', (int) $res['attendance_id'], 'warning', [
            'employee_id' => $userId, 'type' => $type, 'time' => $time, 'device' => $device['serial_no'], 'checks' => $reasons, 'reason' => $reason,
        ]);
        Notify::user($userId, 'punch_assisted', ['type_t' => 'punch.' . $type, 'time' => fmt_time($time)], 'employee/attendance.php');
        $att = DB::one('SELECT * FROM attendance WHERE id = ?', [(int) $res['attendance_id']]);
        if ($att !== null && $type === 'time_in' && (int) $att['late_minutes'] > 0) {
            self::checkTardiness($userId, substr((string) $att['work_date'], 0, 7));
        }
        return ['ok' => true, 'error' => null, 'reasons' => $reasons, 'attendance_id' => (int) $res['attendance_id']];
    }

    // -----------------------------------------------------------------
    // Corrections (forgotten punch)
    // -----------------------------------------------------------------

    /** Last moment a correction for that day can be filed. */
    public static function correctionDeadline(int $userId, string $date): string
    {
        $day = Schedule::dayFor($userId, $date);
        $base = $day['scheduled'] ? (string) $day['end'] : $date . ' 23:59:59';
        return date('Y-m-d H:i:s', strtotime($base) + max(1, Settings::int('correction_window_hours')) * 3600);
    }

    /**
     * Employee files a correction. Returns ['ok' => bool, 'errors' => [field => message]]
     */
    public static function submitCorrection(int $userId, string $date, string $type, string $clock, string $reason, ?string $evidence): array
    {
        $errors = [];
        if (!valid_date($date) || $date > today()) {
            $errors['work_date'] = t('attendance.err_date');
        }
        if (!in_array($type, self::TYPES, true)) {
            $errors['punch_type'] = t('attendance.err_type');
        }
        if (!valid_time($clock)) {
            $errors['punch_time'] = t('attendance.err_time');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            $errors['reason'] = t('attendance.err_reason');
        } elseif (mb_strlen($reason) > 500) {
            $errors['reason'] = t('form.too_long', ['max' => 500]);
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }

        $emp = DB::one('SELECT start_date, last_day FROM employees WHERE user_id = ?', [$userId]);
        if ($emp === null || (string) $emp['start_date'] > $date || ($emp['last_day'] !== null && (string) $emp['last_day'] < $date)) {
            return ['ok' => false, 'errors' => ['work_date' => t('attendance.err_not_employed')]];
        }
        if (self::locked($date)) {
            return ['ok' => false, 'errors' => ['work_date' => t('attendance.err_locked')]];
        }
        if (now() > self::correctionDeadline($userId, $date)) {
            return ['ok' => false, 'errors' => ['work_date' => t('attendance.err_window', ['hours' => Settings::int('correction_window_hours')])]];
        }

        // Build the date-time. A night shift time out after midnight is on the next calendar day.
        $day = Schedule::dayFor($userId, $date);
        $time = $date . ' ' . substr($clock, 0, 5) . ':00';
        if ($day['scheduled']) {
            if ($time < add_minutes((string) $day['start'], -240)) {
                $time = add_days($date, 1) . ' ' . substr($clock, 0, 5) . ':00';
            }
            if ($time < add_minutes((string) $day['start'], -240) || $time > add_minutes((string) $day['end'], 360)) {
                return ['ok' => false, 'errors' => ['punch_time' => t('attendance.err_time_range')]];
            }
        }
        if ($time > now()) {
            return ['ok' => false, 'errors' => ['punch_time' => t('attendance.err_future')]];
        }
        $pending = DB::value(
            "SELECT COUNT(*) FROM attendance_corrections WHERE user_id = ? AND work_date = ? AND punch_type = ? AND status = 'pending'",
            [$userId, $date, $type]
        );
        if ((int) $pending > 0) {
            return ['ok' => false, 'errors' => ['punch_type' => t('attendance.err_pending_exists')]];
        }
        $att = DB::one('SELECT * FROM attendance WHERE user_id = ? AND work_date = ?', [$userId, $date]);
        if ($att !== null && $att[$type] !== null && substr((string) $att[$type], 0, 16) === substr($time, 0, 16)) {
            return ['ok' => false, 'errors' => ['punch_time' => t('attendance.err_same_time')]];
        }

        $id = DB::insert(
            'INSERT INTO attendance_corrections (user_id, attendance_id, work_date, punch_type, requested_time, reason, evidence_path) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$userId, $att ? (int) $att['id'] : null, $date, $type, $time, $reason, $evidence]
        );
        $who = DB::one('SELECT full_name, role FROM users WHERE id = ?', [$userId]);
        $name = (string) ($who['full_name'] ?? '');
        Audit::log('attendance.correction_requested', $name . ' asked to correct ' . $type . ' on ' . $date, 'correction', $id, 'ok', ['type' => $type, 'time' => $time]);
        // Nobody decides their own request: an Admin's correction goes to the Owner
        if (($who['role'] ?? '') === 'admin') {
            Notify::roles(['owner'], 'correction_new', ['name' => $name, 'date' => $date], 'owner/approvals.php');
        } else {
            Notify::roles(['admin'], 'correction_new', ['name' => $name, 'date' => $date], 'admin/attendance.php?tab=corrections', $userId);
        }
        return ['ok' => true, 'errors' => [], 'id' => $id];
    }

    /**
     * Who decides corrections and overtime: Admin for staff, the Owner for
     * Admins. Nobody decides their own.
     */
    public static function canDecide(int $deciderId, int $subjectId): bool
    {
        if ($deciderId === $subjectId) {
            return false;
        }
        $roles = [];
        foreach (DB::all('SELECT id, role FROM users WHERE id IN (?, ?)', [$deciderId, $subjectId]) as $r) {
            $roles[(int) $r['id']] = (string) $r['role'];
        }
        $decider = $roles[$deciderId] ?? '';
        return ($roles[$subjectId] ?? '') === 'admin' ? $decider === 'owner' : $decider === 'admin';
    }

    /** Admin approves or rejects a correction. Returns null on success or an error translation key. */
    public static function decideCorrection(int $deciderId, int $id, bool $approve, string $note): ?string
    {
        $c = DB::one('SELECT * FROM attendance_corrections WHERE id = ?', [$id]);
        if ($c === null || $c['status'] !== 'pending') {
            return 'attendance.err_not_pending';
        }
        if ((int) $c['user_id'] === $deciderId) {
            return 'common.err_own_request';
        }
        if (!self::canDecide($deciderId, (int) $c['user_id'])) {
            return 'common.err_forbidden';
        }
        $note = trim($note);
        if (!$approve && mb_strlen($note) < 3) {
            return 'form.reason_required';
        }
        if ($approve && self::locked((string) $c['work_date'])) {
            return 'attendance.err_locked';
        }
        $done = DB::tx(static function () use ($c, $deciderId, $approve, $note, $id): bool {
            $n = DB::exec(
                "UPDATE attendance_corrections SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ? AND status = 'pending'",
                [$approve ? 'approved' : 'rejected', $deciderId, $note !== '' ? mb_substr($note, 0, 255) : null, $id]
            );
            if ($n === 0) {
                return false; // decided at the same moment by someone else
            }
            if ($approve) {
                $res = self::applyPunch((int) $c['user_id'], (string) $c['requested_time'], (string) $c['punch_type'], 'correction', [
                    'entered_by' => $deciderId, 'correction_id' => $id, 'reason' => $c['reason'],
                ], (string) $c['work_date']);
                if ($res['attendance_id']) {
                    DB::exec('UPDATE attendance_corrections SET attendance_id = ? WHERE id = ?', [$res['attendance_id'], $id]);
                    // A day closed as "missing punch" re-opens its status calculation
                    self::recalc((int) $res['attendance_id']);
                }
            }
            return true;
        });
        if (!$done) {
            return 'attendance.err_not_pending';
        }
        $name = (string) DB::value('SELECT full_name FROM users WHERE id = ?', [(int) $c['user_id']]);
        Audit::log(
            $approve ? 'attendance.correction_approved' : 'attendance.correction_rejected',
            ($approve ? 'Approved' : 'Rejected') . ' correction of ' . $name . ' (' . $c['punch_type'] . ', ' . $c['work_date'] . ')',
            'correction',
            $id,
            'ok',
            ['note' => $note]
        );
        Notify::user((int) $c['user_id'], $approve ? 'correction_approved' : 'correction_rejected', ['date' => (string) $c['work_date'], 'note' => $note], 'employee/attendance.php');
        return null;
    }

    // -----------------------------------------------------------------
    // Overtime approval
    // -----------------------------------------------------------------
    public static function decideOvertime(int $deciderId, int $attendanceId, bool $approve, int $minutes, string $note): ?string
    {
        $a = DB::one('SELECT a.*, u.full_name FROM attendance a JOIN users u ON u.id = a.user_id WHERE a.id = ?', [$attendanceId]);
        if ($a === null || $a['ot_status'] !== 'pending') {
            return 'attendance.err_not_pending';
        }
        if ((int) $a['user_id'] === $deciderId) {
            return 'common.err_own_request';
        }
        if (!self::canDecide($deciderId, (int) $a['user_id'])) {
            return 'common.err_forbidden';
        }
        $note = trim($note);
        if (!$approve && mb_strlen($note) < 3) {
            return 'form.reason_required';
        }
        if (self::locked((string) $a['work_date'])) {
            return 'attendance.err_locked';
        }
        $minutes = $approve ? max(1, min((int) $a['ot_minutes'], $minutes > 0 ? $minutes : (int) $a['ot_minutes'])) : 0;
        $n = DB::exec(
            "UPDATE attendance SET ot_status = ?, ot_approved_minutes = ?, ot_decided_by = ?, ot_decided_at = NOW() WHERE id = ? AND ot_status = 'pending'",
            [$approve ? 'approved' : 'rejected', $minutes, $deciderId, $attendanceId]
        );
        if ($n === 0) {
            return 'attendance.err_not_pending';
        }
        Audit::log(
            $approve ? 'attendance.ot_approved' : 'attendance.ot_rejected',
            ($approve ? 'Approved ' . minutes_label($minutes) : 'Rejected') . ' overtime of ' . $a['full_name'] . ' on ' . $a['work_date'],
            'attendance',
            $attendanceId,
            'ok',
            ['minutes' => $minutes, 'candidate' => (int) $a['ot_minutes'], 'note' => $note]
        );
        Notify::user((int) $a['user_id'], $approve ? 'ot_approved' : 'ot_rejected', ['date' => (string) $a['work_date'], 'hours' => minutes_label($minutes)], 'employee/attendance.php');
        return null;
    }

    // -----------------------------------------------------------------
    // Admin edit of a day (fixing a "Needs review" day)
    // -----------------------------------------------------------------
    public static function adminEdit(int $adminId, int $attendanceId, string $type, ?string $clock, string $reason): ?string
    {
        $a = DB::one('SELECT a.*, u.full_name FROM attendance a JOIN users u ON u.id = a.user_id WHERE a.id = ?', [$attendanceId]);
        if ($a === null) {
            return 'common.err_not_found';
        }
        if ((int) $a['user_id'] === $adminId) {
            return 'attendance.err_own_entry';
        }
        if (!in_array($type, self::TYPES, true)) {
            return 'attendance.err_type';
        }
        if (self::locked((string) $a['work_date'])) {
            return 'attendance.err_locked';
        }
        if (mb_strlen(trim($reason)) < 5) {
            return 'attendance.err_reason';
        }
        if ($clock === null || $clock === '') {
            self::clearPunch($attendanceId, $type);
            $time = null;
        } else {
            if (!valid_time($clock)) {
                return 'attendance.err_time';
            }
            $date = (string) $a['work_date'];
            $time = $date . ' ' . substr($clock, 0, 5) . ':00';
            if ($a['scheduled_start'] !== null && $time < add_minutes((string) $a['scheduled_start'], -240)) {
                $time = add_days($date, 1) . ' ' . substr($clock, 0, 5) . ':00';
            }
            if ($time > now()) {
                return 'attendance.err_future';
            }
            self::applyPunch((int) $a['user_id'], $time, $type, 'admin_edit', ['entered_by' => $adminId, 'reason' => $reason], $date);
        }
        Audit::log('attendance.edited', 'Edited ' . $type . ' of ' . $a['full_name'] . ' on ' . $a['work_date'], 'attendance', $attendanceId, 'warning', [
            'type' => $type, 'old' => $a[$type], 'new' => $time, 'reason' => $reason,
        ]);
        return null;
    }

    public static function markReviewed(int $adminId, int $attendanceId): ?string
    {
        $a = DB::one('SELECT user_id, work_date FROM attendance WHERE id = ?', [$attendanceId]);
        if ($a === null) {
            return 'common.err_not_found';
        }
        if ((int) $a['user_id'] === $adminId) {
            return 'attendance.err_own_entry';
        }
        DB::exec('UPDATE attendance SET needs_review = 0 WHERE id = ?', [$attendanceId]);
        Audit::log('attendance.reviewed', 'Day marked as reviewed', 'attendance', $attendanceId);
        return null;
    }

    // -----------------------------------------------------------------
    // Automatic jobs
    // -----------------------------------------------------------------

    /** Closes days without a time out, 2 hours after the shift end. Returns how many. */
    public static function autoClose(): int
    {
        $hours = max(0, Settings::int('missing_close_hours'));
        $rows = DB::all(
            "SELECT a.*, u.full_name FROM attendance a JOIN users u ON u.id = a.user_id
             WHERE a.status = 'open' AND a.time_out IS NULL
               AND (a.time_in IS NOT NULL OR a.lunch_out IS NOT NULL OR a.lunch_in IS NOT NULL)"
        );
        $count = 0;
        foreach ($rows as $a) {
            $first = (string) ($a['time_in'] ?? $a['lunch_out'] ?? $a['lunch_in']);
            $deadline = $a['scheduled_end'] !== null ? add_minutes((string) $a['scheduled_end'], $hours * 60) : add_minutes($first, 16 * 60);
            if (now() < $deadline) {
                continue;
            }
            $n = DB::exec("UPDATE attendance SET status = 'missing_punch', closed_at = NOW() WHERE id = ? AND status = 'open'", [(int) $a['id']]);
            if ($n === 0) {
                continue;
            }
            $count++;
            Audit::log('attendance.missing_punch', $a['full_name'] . ': day closed with a missing punch', 'attendance', (int) $a['id'], 'warning', ['date' => $a['work_date']]);
            Notify::user((int) $a['user_id'], 'missing_punch', ['date' => (string) $a['work_date']], 'employee/attendance.php');
            Notify::roles(['admin'], 'missing_punch_admin', ['name' => $a['full_name'], 'date' => (string) $a['work_date']], 'admin/attendance.php?date=' . $a['work_date'], (int) $a['user_id']);
        }
        return $count;
    }

    /** Marks scheduled days without any punch and without leave as absent. Returns how many. */
    public static function autoAbsent(): int
    {
        $hours = max(0, Settings::int('missing_close_hours'));
        $from = add_days(today(), -2);
        $to = today();
        $ids = DB::column(
            "SELECT u.id FROM users u JOIN employees e ON e.user_id = u.id
             WHERE u.role IN ('admin','finance','employee') AND u.status IN ('active','invited')
               AND e.start_date <= ? AND (e.last_day IS NULL OR e.last_day >= ?)",
            [$to, $from]
        );
        if (!$ids) {
            return 0;
        }
        $ids = array_map('intval', $ids);
        $book = Schedule::load($ids, $from, $to);
        $count = 0;
        foreach (date_range($from, $to) as $date) {
            if (self::locked($date)) {
                continue;
            }
            foreach ($ids as $userId) {
                $day = $book->day($userId, $date);
                if (!Schedule::isWorkday($day) || $day['on_leave_full']) {
                    continue;
                }
                if (now() < add_minutes((string) $day['end'], $hours * 60)) {
                    continue;
                }
                $att = DB::one('SELECT * FROM attendance WHERE user_id = ? AND work_date = ?', [$userId, $date]);
                if ($att !== null && ($att['status'] === 'absent' || $att['time_in'] !== null || $att['time_out'] !== null || $att['lunch_out'] !== null || $att['lunch_in'] !== null)) {
                    continue;
                }
                if ($att === null) {
                    $att = self::row($userId, $date);
                }
                $n = DB::exec("UPDATE attendance SET status = 'absent' WHERE id = ? AND time_in IS NULL AND time_out IS NULL AND status <> 'absent'", [(int) $att['id']]);
                if ($n === 0) {
                    continue;
                }
                $count++;
                $name = (string) DB::value('SELECT full_name FROM users WHERE id = ?', [$userId]);
                Audit::log('attendance.absent', $name . ' marked absent', 'attendance', (int) $att['id'], 'warning', ['date' => $date]);
                Notify::user($userId, 'absent', ['date' => $date], 'employee/attendance.php');
                Notify::roles(['admin'], 'absent_admin', ['name' => $name, 'date' => $date], 'admin/attendance.php?date=' . $date, $userId);
            }
        }
        return $count;
    }

    /** Warns the employee and the Admin when late more than the limit in a month (once per month). */
    public static function checkTardiness(int $userId, string $month): void
    {
        $limit = max(0, Settings::int('tardy_limit'));
        $count = (int) DB::value(
            'SELECT COUNT(*) FROM attendance WHERE user_id = ? AND late_minutes > 0 AND work_date BETWEEN ? AND ?',
            [$userId, $month . '-01', date('Y-m-t', strtotime($month . '-01'))]
        );
        if ($count <= $limit) {
            return;
        }
        $already = DB::value(
            "SELECT COUNT(*) FROM activity_logs WHERE event = 'attendance.tardiness_warning' AND subject_type = 'user' AND subject_id = ?
             AND JSON_UNQUOTE(JSON_EXTRACT(meta, '$.month')) = ?",
            [$userId, $month]
        );
        if ((int) $already > 0) {
            return;
        }
        $name = (string) DB::value('SELECT full_name FROM users WHERE id = ?', [$userId]);
        Audit::log('attendance.tardiness_warning', $name . ' was late ' . $count . ' times in ' . $month, 'user', $userId, 'warning', ['month' => $month, 'count' => $count]);
        $monthLabel = date('F Y', strtotime($month . '-01'));
        Notify::user($userId, 'tardy_warning', ['count' => $count, 'month' => $monthLabel], 'employee/attendance.php');
        Notify::roles(['admin'], 'tardy_warning_admin', ['name' => $name, 'count' => $count, 'month' => $monthLabel], 'admin/attendance.php', $userId);
    }

    /** Daily job: tardiness check for the current month. */
    public static function tardinessSweep(): void
    {
        $month = date('Y-m');
        $ids = DB::column('SELECT DISTINCT user_id FROM attendance WHERE late_minutes > 0 AND work_date BETWEEN ? AND ?', [$month . '-01', today()]);
        foreach ($ids as $id) {
            self::checkTardiness((int) $id, $month);
        }
    }

    // -----------------------------------------------------------------
    // Display helpers
    // -----------------------------------------------------------------

    /** Status key of a day for badges (day.* in status_badge). */
    public static function dayStatus(?array $att, array $day): string
    {
        if ($att !== null && (int) ($att['needs_review'] ?? 0) === 1) {
            return 'needs_review';
        }
        if ($att !== null) {
            if ($att['status'] === 'absent') {
                return 'absent';
            }
            if ($att['status'] === 'missing_punch') {
                return 'missing_punch';
            }
            if ($att['time_in'] !== null && (int) $att['late_minutes'] > 0) {
                return 'late';
            }
            if ($att['status'] === 'complete') {
                return 'on_time';
            }
            if ($att['time_in'] !== null) {
                return 'open';
            }
        }
        if ($day['on_leave_full']) {
            return 'on_leave';
        }
        if ($day['holiday'] !== null && !$day['scheduled']) {
            return 'holiday';
        }
        if ($day['holiday'] !== null) {
            return 'holiday';
        }
        if (!$day['scheduled']) {
            return 'rest_day';
        }
        return 'scheduled';
    }

    /** Totals of a month for one person: late count/minutes, approved OT, absences, missing punches. */
    public static function monthTotals(int $userId, string $month): array
    {
        $from = $month . '-01';
        $to = date('Y-m-t', strtotime($from));
        $row = DB::one(
            "SELECT COALESCE(SUM(late_minutes > 0), 0) AS late_count, COALESCE(SUM(late_minutes), 0) AS late_minutes,
                    COALESCE(SUM(CASE WHEN ot_status = 'approved' THEN ot_approved_minutes ELSE 0 END), 0) AS ot_minutes,
                    COALESCE(SUM(status = 'absent'), 0) AS absences, COALESCE(SUM(status = 'missing_punch'), 0) AS missing,
                    COALESCE(SUM(time_in IS NOT NULL), 0) AS days_present, COALESCE(SUM(undertime_minutes), 0) AS undertime_minutes
             FROM attendance WHERE user_id = ? AND work_date BETWEEN ? AND ?",
            [$userId, $from, $to]
        );
        return array_map('intval', $row ?? []);
    }
}
