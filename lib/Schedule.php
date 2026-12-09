<?php
declare(strict_types=1);

/**
 * Work schedule: who works which shift on which date.
 *
 * The plan of a day comes from (first match wins):
 *   1. a one-day override (approved shift swap or leave cover),
 *   2. the shift assignment active on that date (fixed shift with an
 *      effective date range and rest days).
 * Approved holidays and approved leave are attached to the result.
 *
 * Load once for many people and dates, then ask day() per person/date.
 */
final class Schedule
{
    private static ?array $shiftCache = null;
    private static array $holidayCache = [];

    private array $assignments = [];
    private array $overrides = [];
    private array $leaves = [];
    private array $employees = [];

    /** Loads everything needed for the users between two dates. */
    public static function load(array $userIds, string $from, string $to): self
    {
        $book = new self();
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if (!$userIds) {
            return $book;
        }
        $in = DB::placeholders(count($userIds));

        foreach (DB::all("SELECT user_id, station_id, start_date, last_day, employee_code FROM employees WHERE user_id IN ($in)", $userIds) as $row) {
            $book->employees[(int) $row['user_id']] = $row;
        }
        foreach (DB::all(
            "SELECT * FROM shift_assignments WHERE user_id IN ($in) AND effective_from <= ? AND (effective_to IS NULL OR effective_to >= ?)
             ORDER BY user_id, effective_from DESC, id DESC",
            array_merge($userIds, [$to, $from])
        ) as $row) {
            $book->assignments[(int) $row['user_id']][] = $row;
        }
        foreach (DB::all(
            "SELECT * FROM schedule_overrides WHERE user_id IN ($in) AND work_date BETWEEN ? AND ?",
            array_merge($userIds, [$from, $to])
        ) as $row) {
            $book->overrides[(int) $row['user_id']][(string) $row['work_date']] = $row;
        }
        foreach (DB::all(
            "SELECT r.id, r.user_id, r.leave_type_id, r.start_date, r.end_date, r.half_day, t.is_paid, t.code, t.name_en, t.name_tl
             FROM leave_requests r JOIN leave_types t ON t.id = r.leave_type_id
             WHERE r.user_id IN ($in) AND r.status = 'approved' AND r.start_date <= ? AND r.end_date >= ?",
            array_merge($userIds, [$to, $from])
        ) as $row) {
            $book->leaves[(int) $row['user_id']][] = $row;
        }
        self::loadHolidays($from, $to);
        return $book;
    }

    // -----------------------------------------------------------------
    // Shifts and holidays (cached per request)
    // -----------------------------------------------------------------
    public static function shifts(bool $activeOnly = false): array
    {
        if (self::$shiftCache === null) {
            self::$shiftCache = [];
            foreach (DB::all('SELECT * FROM shifts ORDER BY start_time, name') as $row) {
                self::$shiftCache[(int) $row['id']] = $row;
            }
        }
        if (!$activeOnly) {
            return self::$shiftCache;
        }
        return array_filter(self::$shiftCache, static fn ($s) => (int) $s['is_active'] === 1);
    }

    public static function shift(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }
        return self::shifts()[$id] ?? null;
    }

    public static function forgetCache(): void
    {
        self::$shiftCache = null;
        self::$holidayCache = [];
    }

    private static function loadHolidays(string $from, string $to): void
    {
        foreach (DB::all("SELECT * FROM holidays WHERE status = 'approved' AND holiday_date BETWEEN ? AND ?", [$from, $to]) as $row) {
            self::$holidayCache[(string) $row['holiday_date']] = $row;
        }
        foreach (date_range($from, $to) as $d) {
            if (!array_key_exists($d, self::$holidayCache)) {
                self::$holidayCache[$d] = null;
            }
        }
    }

    /** Approved holiday on a date, or null. */
    public static function holiday(string $date): ?array
    {
        if (!array_key_exists($date, self::$holidayCache)) {
            self::$holidayCache[$date] = DB::one("SELECT * FROM holidays WHERE status = 'approved' AND holiday_date = ?", [$date]);
        }
        return self::$holidayCache[$date];
    }

    /**
     * Start/end of a shift on a date. A shift that ends at or before its
     * start time ends the next day (night shift).
     * Returns [start, end, paid_minutes, total_minutes, midpoint].
     */
    public static function times(array $shift, string $date): array
    {
        $start = $date . ' ' . substr((string) $shift['start_time'], 0, 8);
        $endDate = substr((string) $shift['end_time'], 0, 5) <= substr((string) $shift['start_time'], 0, 5) ? add_days($date, 1) : $date;
        $end = $endDate . ' ' . substr((string) $shift['end_time'], 0, 8);
        if (strlen($start) === 16) {
            $start .= ':00';
        }
        if (strlen($end) === 16) {
            $end .= ':00';
        }
        $total = minutes_between($start, $end);
        $paid = max(0, $total - (int) $shift['break_minutes']);
        $mid = add_minutes($start, intdiv($total, 2));
        return [$start, $end, $paid, $total, $mid];
    }

    public static function shiftLabel(?array $shift): string
    {
        if ($shift === null) {
            return t('schedule.off');
        }
        return $shift['name'] . ' · ' . fmt_time((string) $shift['start_time']) . '–' . fmt_time((string) $shift['end_time']);
    }

    /** CSS class used for a shift in grids (day / mid / night / other). */
    public static function shiftClass(?array $shift): string
    {
        if ($shift === null) {
            return 'shift-off';
        }
        $hour = (int) substr((string) $shift['start_time'], 0, 2);
        if ($hour >= 18 || $hour < 4) {
            return 'shift-night';
        }
        if ($hour >= 9) {
            return 'shift-mid';
        }
        return 'shift-day';
    }

    // -----------------------------------------------------------------
    // The plan of one person on one date
    // -----------------------------------------------------------------
    public function employed(int $userId, string $date): bool
    {
        $emp = $this->employees[$userId] ?? null;
        if ($emp === null) {
            return false;
        }
        return (string) $emp['start_date'] <= $date && ($emp['last_day'] === null || (string) $emp['last_day'] >= $date);
    }

    public function assignmentOn(int $userId, string $date): ?array
    {
        foreach ($this->assignments[$userId] ?? [] as $a) {
            if ((string) $a['effective_from'] <= $date && ($a['effective_to'] === null || (string) $a['effective_to'] >= $date)) {
                return $a;
            }
        }
        return null;
    }

    public function overrideOn(int $userId, string $date): ?array
    {
        return $this->overrides[$userId][$date] ?? null;
    }

    public function leaveOn(int $userId, string $date): ?array
    {
        foreach ($this->leaves[$userId] ?? [] as $l) {
            if ((string) $l['start_date'] <= $date && (string) $l['end_date'] >= $date) {
                return $l;
            }
        }
        return null;
    }

    /**
     * Returns the plan of a day:
     *  employed, scheduled (has a shift), shift_id, shift, station_id,
     *  start, end, paid_minutes, midpoint, is_rest_day, override (swap|cover|null),
     *  has_assignment, holiday (row|null), leave (row|null), half_day (none|am|pm),
     *  on_leave_full (bool)
     */
    public function day(int $userId, string $date): array
    {
        $emp = $this->employees[$userId] ?? null;
        $out = [
            'user_id' => $userId,
            'date' => $date,
            'employed' => $this->employed($userId, $date),
            'scheduled' => false,
            'shift_id' => null,
            'shift' => null,
            'station_id' => $emp ? ($emp['station_id'] !== null ? (int) $emp['station_id'] : null) : null,
            'start' => null,
            'end' => null,
            'paid_minutes' => 0,
            'midpoint' => null,
            'is_rest_day' => false,
            'override' => null,
            'override_id' => null,
            'has_assignment' => false,
            'holiday' => self::holiday($date),
            'leave' => null,
            'half_day' => 'none',
            'on_leave_full' => false,
        ];
        if (!$out['employed']) {
            return $out;
        }

        $assignment = $this->assignmentOn($userId, $date);
        $out['has_assignment'] = $assignment !== null;
        $baseRest = false;
        if ($assignment !== null) {
            $iso = (int) date('N', strtotime($date));
            $restDays = array_filter(array_map('intval', explode(',', (string) $assignment['rest_days'])));
            $baseRest = in_array($iso, $restDays, true);
        }

        $override = $this->overrideOn($userId, $date);
        $shiftId = null;
        if ($override !== null) {
            $out['override'] = (string) $override['kind'];
            $out['override_id'] = (int) $override['id'];
            if ($override['shift_id'] !== null) {
                $shiftId = (int) $override['shift_id'];
                if ($override['station_id'] !== null) {
                    $out['station_id'] = (int) $override['station_id'];
                }
                // A cover on a rest day is rest-day work; a swap replaces the day normally
                $out['is_rest_day'] = $override['kind'] === 'cover' ? $baseRest : false;
            } else {
                $out['is_rest_day'] = true;
            }
        } elseif ($assignment !== null && !$baseRest) {
            $shiftId = (int) $assignment['shift_id'];
        } else {
            $out['is_rest_day'] = $assignment !== null;
        }

        $shift = self::shift($shiftId);
        if ($shift !== null) {
            [$start, $end, $paid, , $mid] = self::times($shift, $date);
            $out['scheduled'] = true;
            $out['shift_id'] = $shiftId;
            $out['shift'] = $shift;
            $out['start'] = $start;
            $out['end'] = $end;
            $out['paid_minutes'] = $paid;
            $out['midpoint'] = $mid;
        }

        if ($out['scheduled']) {
            $leave = $this->leaveOn($userId, $date);
            if ($leave !== null) {
                $out['leave'] = $leave;
                $out['half_day'] = (string) $leave['half_day'];
                $out['on_leave_full'] = $leave['half_day'] === 'none';
            }
        }
        return $out;
    }

    /** A scheduled working day that is not a holiday (counts for leave and attendance). */
    public static function isWorkday(array $day): bool
    {
        return $day['employed'] && $day['scheduled'] && $day['holiday'] === null;
    }

    /** Expected start/end of a day, adjusted for half-day leave. Returns [start, end, paid_minutes]. */
    public static function expected(array $day): array
    {
        if (!$day['scheduled']) {
            return [null, null, 0];
        }
        $start = $day['start'];
        $end = $day['end'];
        $paid = (int) $day['paid_minutes'];
        if ($day['half_day'] === 'am') {
            $start = $day['midpoint'];
            $paid = intdiv($paid, 2);
        } elseif ($day['half_day'] === 'pm') {
            $end = $day['midpoint'];
            $paid = intdiv($paid, 2);
        }
        return [$start, $end, $paid];
    }

    // -----------------------------------------------------------------
    // Helpers for one person / one date
    // -----------------------------------------------------------------
    public static function dayFor(int $userId, string $date): array
    {
        return self::load([$userId], $date, $date)->day($userId, $date);
    }

    /** Rest days text, e.g. "Sun" or "Sat, Sun". */
    public static function restDaysLabel(string $restDays): string
    {
        $days = array_filter(array_map('intval', explode(',', $restDays)));
        if (!$days) {
            return t('schedule.no_rest_day');
        }
        sort($days);
        return implode(', ', array_map(static fn ($d) => weekday_name($d), $days));
    }

    /** Active staff (people on payroll) who are employed between two dates. */
    public static function staffIds(string $from, string $to, ?int $stationId = null): array
    {
        $sql = "SELECT u.id FROM users u JOIN employees e ON e.user_id = u.id
                WHERE u.role IN ('admin','finance','employee') AND u.status IN ('active','invited','suspended')
                  AND e.start_date <= ? AND (e.last_day IS NULL OR e.last_day >= ?)";
        $params = [$to, $from];
        if ($stationId !== null) {
            $sql .= ' AND e.station_id = ?';
            $params[] = $stationId;
        }
        return array_map('intval', DB::column($sql . ' ORDER BY u.full_name', $params));
    }
}
