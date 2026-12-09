<?php
declare(strict_types=1);

/**
 * Shift swaps: two people trade what they work on one date.
 *
 *   requester asks -> partner accepts (pending_admin) -> Admin approves
 *
 * Approval writes one schedule override per person (kind 'swap'), so the
 * requester works the partner's plan of that day and the partner works the
 * requester's. When one of the two is an Admin, the Owner decides instead
 * (nobody decides their own request).
 */
final class Swaps
{
    public const OPEN = ['pending_partner', 'pending_admin'];
    public const MAX_DAYS_AHEAD = 60;
    public const REST_HOURS = 8;

    // -----------------------------------------------------------------
    // Reading
    // -----------------------------------------------------------------

    /** A swap with both names and roles, or null. */
    public static function find(int $id): ?array
    {
        return DB::one(
            'SELECT s.*, a.full_name AS requester_name, a.role AS requester_role, a.language AS requester_language,
                    b.full_name AS partner_name, b.role AS partner_role, d.full_name AS decider_name
             FROM shift_swaps s
             JOIN users a ON a.id = s.requester_id
             JOIN users b ON b.id = s.partner_id
             LEFT JOIN users d ON d.id = s.decided_by
             WHERE s.id = ?',
            [$id]
        );
    }

    /** Swaps of one person, newest first. */
    public static function forUser(int $userId, int $limit = 30): array
    {
        return DB::all(
            'SELECT s.*, a.full_name AS requester_name, b.full_name AS partner_name
             FROM shift_swaps s
             JOIN users a ON a.id = s.requester_id
             JOIN users b ON b.id = s.partner_id
             WHERE s.requester_id = ? OR s.partner_id = ?
             ORDER BY (s.status IN (\'pending_partner\',\'pending_admin\')) DESC, s.swap_date DESC, s.id DESC
             LIMIT ' . max(1, min(200, $limit)),
            [$userId, $userId]
        );
    }

    /** People someone may swap with: active, same station, on the schedule. */
    public static function partnerOptions(int $userId): array
    {
        $station = DB::value('SELECT station_id FROM employees WHERE user_id = ?', [$userId]);
        $sql = "SELECT u.id, u.full_name FROM users u JOIN employees e ON e.user_id = u.id
                WHERE u.id <> ? AND u.status = 'active' AND u.role IN ('admin','finance','employee')
                  AND (e.last_day IS NULL OR e.last_day >= CURDATE())";
        $params = [$userId];
        if ($station === null) {
            $sql .= ' AND e.station_id IS NULL';
        } else {
            $sql .= ' AND e.station_id = ?';
            $params[] = (int) $station;
        }
        $out = [];
        foreach (DB::all($sql . ' ORDER BY u.full_name', $params) as $row) {
            $out[(string) $row['id']] = (string) $row['full_name'];
        }
        return $out;
    }

    /** Short text of a day plan: shift name and hours, rest day, or off. */
    public static function planText(?array $day): string
    {
        if ($day === null || !$day['employed']) {
            return t('schedule.not_employed');
        }
        if ($day['scheduled']) {
            return Schedule::shiftLabel($day['shift']);
        }
        return t('schedule.rest_day');
    }

    /** Who decides: Admin, or the Owner when an Admin is one of the two. */
    public static function deciderRole(array $swap): string
    {
        return $swap['requester_role'] === 'admin' || $swap['partner_role'] === 'admin' ? 'owner' : 'admin';
    }

    public static function canDecide(array $decider, array $swap): bool
    {
        $id = (int) $decider['id'];
        if ($id === (int) $swap['requester_id'] || $id === (int) $swap['partner_id']) {
            return false;
        }
        return $decider['role'] === self::deciderRole($swap);
    }

    // -----------------------------------------------------------------
    // Checks
    // -----------------------------------------------------------------

    /**
     * Checks that the two people can trade their plans on a date.
     * Returns ['error' => ?translation key, 'requester' => day|null, 'partner' => day|null].
     */
    public static function check(int $requesterId, int $partnerId, string $date, ?int $ignoreSwapId = null): array
    {
        $out = ['error' => null, 'requester' => null, 'partner' => null];
        if (!valid_date($date)) {
            $out['error'] = 'swap.err_date';
            return $out;
        }
        if ($date < today() || $date > add_days(today(), self::MAX_DAYS_AHEAD)) {
            $out['error'] = 'swap.err_date_range';
            return $out;
        }
        if ($requesterId === $partnerId) {
            $out['error'] = 'swap.err_self';
            return $out;
        }
        $people = [];
        foreach (DB::all(
            "SELECT u.id, u.status, u.role, e.station_id FROM users u JOIN employees e ON e.user_id = u.id
             WHERE u.id IN (?, ?) AND u.role IN ('admin','finance','employee')",
            [$requesterId, $partnerId]
        ) as $row) {
            $people[(int) $row['id']] = $row;
        }
        if (!isset($people[$requesterId], $people[$partnerId])) {
            $out['error'] = 'swap.err_partner';
            return $out;
        }
        if ($people[$requesterId]['status'] !== 'active' || $people[$partnerId]['status'] !== 'active') {
            $out['error'] = 'swap.err_partner';
            return $out;
        }
        $sa = $people[$requesterId]['station_id'];
        $sb = $people[$partnerId]['station_id'];
        if (($sa === null) !== ($sb === null) || ($sa !== null && (int) $sa !== (int) $sb)) {
            $out['error'] = 'swap.err_station';
            return $out;
        }
        if (Attendance::locked($date)) {
            $out['error'] = 'attendance.err_locked';
            return $out;
        }

        $book = Schedule::load([$requesterId, $partnerId], add_days($date, -1), add_days($date, 1));
        $a = $book->day($requesterId, $date);
        $b = $book->day($partnerId, $date);
        $out['requester'] = $a;
        $out['partner'] = $b;
        if (!$a['employed'] || !$b['employed'] || !$a['has_assignment'] || !$b['has_assignment']) {
            $out['error'] = 'swap.err_no_schedule';
            return $out;
        }
        if ($a['override'] !== null || $b['override'] !== null) {
            $out['error'] = 'swap.err_already_changed';
            return $out;
        }
        if ((int) $a['shift_id'] === (int) $b['shift_id']) {
            $out['error'] = 'swap.err_same_plan';
            return $out;
        }

        $busy = (int) DB::value(
            "SELECT (SELECT COUNT(*) FROM leave_requests WHERE user_id IN (?, ?) AND start_date <= ? AND end_date >= ?
                       AND status IN ('approved','waiting_replacement','waiting_admin','waiting_owner'))",
            [$requesterId, $partnerId, $date, $date]
        );
        if ($busy > 0) {
            $out['error'] = 'swap.err_on_leave';
            return $out;
        }
        $covering = (int) DB::value(
            "SELECT (SELECT COUNT(*) FROM leave_coverage WHERE covered_by IN (?, ?) AND cover_date = ? AND status IN ('accepted','assigned'))
                  + (SELECT COUNT(*) FROM leave_cover_requests cr JOIN leave_coverage c ON c.id = cr.coverage_id
                     WHERE cr.candidate_id IN (?, ?) AND c.cover_date = ? AND cr.status = 'pending')",
            [$requesterId, $partnerId, $date, $requesterId, $partnerId, $date]
        );
        if ($covering > 0) {
            $out['error'] = 'swap.err_covering';
            return $out;
        }

        $open = (int) DB::value(
            "SELECT COUNT(*) FROM shift_swaps WHERE swap_date = ? AND status IN ('pending_partner','pending_admin') AND id <> ?
               AND (requester_id IN (?, ?) OR partner_id IN (?, ?))",
            [$date, (int) $ignoreSwapId, $requesterId, $partnerId, $requesterId, $partnerId]
        );
        if ($open > 0) {
            $out['error'] = 'swap.err_pending_exists';
            return $out;
        }

        // Too late: a shift of that day already started, or someone already punched
        $now = now();
        foreach ([$a, $b] as $day) {
            if ($day['scheduled'] && (string) $day['start'] <= $now) {
                $out['error'] = 'swap.err_started';
                return $out;
            }
        }
        $punched = (int) DB::value(
            'SELECT COUNT(*) FROM attendance WHERE user_id IN (?, ?) AND work_date = ? AND (time_in IS NOT NULL OR time_out IS NOT NULL)',
            [$requesterId, $partnerId, $date]
        );
        if ($punched > 0) {
            $out['error'] = 'swap.err_started';
            return $out;
        }

        // Each person still gets 8 hours of rest before and after the new shift
        foreach ([[$requesterId, $b], [$partnerId, $a]] as [$uid, $newPlan]) {
            if (!$newPlan['scheduled']) {
                continue;
            }
            $prev = $book->day($uid, add_days($date, -1));
            $next = $book->day($uid, add_days($date, 1));
            if ($prev['scheduled'] && strtotime((string) $prev['end']) > strtotime((string) $newPlan['start']) - self::REST_HOURS * 3600) {
                $out['error'] = 'swap.err_rest';
                return $out;
            }
            if ($next['scheduled'] && strtotime((string) $next['start']) < strtotime((string) $newPlan['end']) + self::REST_HOURS * 3600) {
                $out['error'] = 'swap.err_rest';
                return $out;
            }
        }
        return $out;
    }

    // -----------------------------------------------------------------
    // Actions
    // -----------------------------------------------------------------

    /** Returns [error key|null, new id|null]. */
    public static function request(array $requester, int $partnerId, string $date, string $reason): array
    {
        if (!in_array($requester['role'], ['admin', 'finance', 'employee'], true)) {
            return ['common.err_forbidden', null];
        }
        $reason = trim(preg_replace('/\s+/', ' ', $reason) ?? '');
        if (mb_strlen($reason) > 255) {
            return ['swap.err_reason_long', null];
        }
        $check = self::check((int) $requester['id'], $partnerId, $date);
        if ($check['error'] !== null) {
            return [$check['error'], null];
        }
        $id = DB::insert(
            "INSERT INTO shift_swaps (requester_id, partner_id, swap_date, reason, status) VALUES (?, ?, ?, ?, 'pending_partner')",
            [(int) $requester['id'], $partnerId, $date, $reason !== '' ? $reason : null]
        );
        $partnerName = (string) DB::value('SELECT full_name FROM users WHERE id = ?', [$partnerId]);
        Audit::log('schedule.swap_requested', $requester['full_name'] . ' asked ' . $partnerName . ' to swap on ' . $date, 'swap', $id, 'ok', ['date' => $date]);
        Notify::user($partnerId, 'swap_request', ['name' => (string) $requester['full_name'], 'date' => $date], 'employee/schedule.php?tab=swaps');
        return [null, $id];
    }

    /** The partner accepts or declines. */
    public static function respond(array $partner, int $swapId, bool $accept): ?string
    {
        $s = self::find($swapId);
        if ($s === null || (int) $s['partner_id'] !== (int) $partner['id']) {
            return 'common.err_not_found';
        }
        if ($s['status'] !== 'pending_partner') {
            return 'swap.err_not_open';
        }
        $date = (string) $s['swap_date'];
        if ($accept) {
            $check = self::check((int) $s['requester_id'], (int) $s['partner_id'], $date, $swapId);
            if ($check['error'] !== null) {
                return $check['error'];
            }
        }
        $n = DB::exec(
            'UPDATE shift_swaps SET status = ?, partner_responded_at = NOW() WHERE id = ? AND status = \'pending_partner\'',
            [$accept ? 'pending_admin' : 'declined', $swapId]
        );
        if ($n === 0) {
            return 'swap.err_not_open';
        }
        $params = ['name' => (string) $s['partner_name'], 'date' => $date];
        if ($accept) {
            Audit::log('schedule.swap_accepted', $s['partner_name'] . ' accepted the swap on ' . $date, 'swap', $swapId);
            Notify::user((int) $s['requester_id'], 'swap_partner_accepted', $params, 'employee/schedule.php?tab=swaps');
            $who = ['a' => (string) $s['requester_name'], 'b' => (string) $s['partner_name'], 'date' => $date];
            if (self::deciderRole($s) === 'owner') {
                Notify::roles(['owner'], 'swap_waiting', $who, 'owner/approvals.php');
            } else {
                Notify::roles(['admin'], 'swap_waiting', $who, 'admin/schedule.php?tab=swaps');
            }
        } else {
            Audit::log('schedule.swap_declined', $s['partner_name'] . ' declined the swap on ' . $date, 'swap', $swapId);
            Notify::user((int) $s['requester_id'], 'swap_declined', $params, 'employee/schedule.php?tab=swaps');
        }
        return null;
    }

    /** The requester (any time while open) or the partner (after accepting) withdraws. */
    public static function cancel(array $user, int $swapId): ?string
    {
        $s = self::find($swapId);
        $uid = (int) $user['id'];
        if ($s === null || ($uid !== (int) $s['requester_id'] && $uid !== (int) $s['partner_id'])) {
            return 'common.err_not_found';
        }
        $isRequester = $uid === (int) $s['requester_id'];
        if (!in_array($s['status'], self::OPEN, true) || (!$isRequester && $s['status'] !== 'pending_admin')) {
            return 'swap.err_not_open';
        }
        $n = DB::exec("UPDATE shift_swaps SET status = 'cancelled' WHERE id = ? AND status IN ('pending_partner','pending_admin')", [$swapId]);
        if ($n === 0) {
            return 'swap.err_not_open';
        }
        $other = $isRequester ? (int) $s['partner_id'] : (int) $s['requester_id'];
        Audit::log('schedule.swap_cancelled', $user['full_name'] . ' cancelled the swap on ' . $s['swap_date'], 'swap', $swapId);
        Notify::user($other, 'swap_cancelled', ['name' => (string) $user['full_name'], 'date' => (string) $s['swap_date']], 'employee/schedule.php?tab=swaps');
        return null;
    }

    /** Admin (or Owner for swaps with an Admin) approves or rejects. */
    public static function decide(array $decider, int $swapId, bool $approve, string $note): ?string
    {
        $s = self::find($swapId);
        if ($s === null) {
            return 'common.err_not_found';
        }
        if ((int) $decider['id'] === (int) $s['requester_id'] || (int) $decider['id'] === (int) $s['partner_id']) {
            return 'common.err_own_request';
        }
        if (!self::canDecide($decider, $s)) {
            return 'common.err_forbidden';
        }
        if ($s['status'] !== 'pending_admin') {
            return 'swap.err_not_open';
        }
        $note = trim($note);
        $date = (string) $s['swap_date'];
        $deciderId = (int) $decider['id'];

        if (!$approve) {
            if (mb_strlen($note) < 3) {
                return 'form.reason_required';
            }
            $n = DB::exec(
                "UPDATE shift_swaps SET status = 'rejected', decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ? AND status = 'pending_admin'",
                [$deciderId, mb_substr($note, 0, 255), $swapId]
            );
            if ($n === 0) {
                return 'swap.err_not_open';
            }
            Audit::log('schedule.swap_rejected', 'Rejected the swap of ' . $s['requester_name'] . ' and ' . $s['partner_name'] . ' on ' . $date, 'swap', $swapId, 'ok', ['note' => $note]);
            foreach ([(int) $s['requester_id'], (int) $s['partner_id']] as $uid) {
                Notify::user($uid, 'swap_rejected', ['date' => $date, 'note' => $note], 'employee/schedule.php?tab=swaps');
            }
            return null;
        }

        $check = self::check((int) $s['requester_id'], (int) $s['partner_id'], $date, $swapId);
        if ($check['error'] !== null) {
            return $check['error'];
        }
        $a = $check['requester'];
        $b = $check['partner'];
        try {
            DB::tx(static function () use ($s, $swapId, $a, $b, $date, $deciderId, $note): void {
                $n = DB::exec(
                    "UPDATE shift_swaps SET status = 'approved', decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ? AND status = 'pending_admin'",
                    [$deciderId, $note !== '' ? mb_substr($note, 0, 255) : null, $swapId]
                );
                if ($n === 0) {
                    throw new RuntimeException('changed');
                }
                // Each person takes the other's plan of the day (a shift, or the day off)
                foreach ([[(int) $s['requester_id'], $b], [(int) $s['partner_id'], $a]] as [$uid, $plan]) {
                    DB::insert(
                        "INSERT INTO schedule_overrides (user_id, work_date, shift_id, station_id, kind, source_id, created_by) VALUES (?, ?, ?, ?, 'swap', ?, ?)",
                        [$uid, $date, $plan['scheduled'] ? (int) $plan['shift_id'] : null, $plan['scheduled'] && $plan['station_id'] !== null ? (int) $plan['station_id'] : null, $swapId, $deciderId]
                    );
                }
            });
        } catch (mysqli_sql_exception $e) {
            if ((int) $e->getCode() === 1062) {
                return 'swap.err_already_changed';
            }
            throw $e;
        } catch (RuntimeException $e) {
            if ($e->getMessage() === 'changed') {
                return 'swap.err_not_open';
            }
            throw $e;
        }
        self::recalcDay([(int) $s['requester_id'], (int) $s['partner_id']], $date);
        Audit::log('schedule.swap_approved', 'Approved the swap of ' . $s['requester_name'] . ' and ' . $s['partner_name'] . ' on ' . $date, 'swap', $swapId, 'ok', ['note' => $note]);
        foreach ([(int) $s['requester_id'], (int) $s['partner_id']] as $uid) {
            Notify::user($uid, 'swap_approved', ['date' => $date], 'employee/schedule.php');
        }
        return null;
    }

    /** Takes back an approved swap before its day starts (for example, someone got sick). */
    public static function revoke(array $decider, int $swapId, string $note): ?string
    {
        $s = self::find($swapId);
        if ($s === null) {
            return 'common.err_not_found';
        }
        if (!self::canDecide($decider, $s)) {
            return 'common.err_forbidden';
        }
        if ($s['status'] !== 'approved') {
            return 'swap.err_not_open';
        }
        $note = trim($note);
        if (mb_strlen($note) < 3) {
            return 'form.reason_required';
        }
        $date = (string) $s['swap_date'];
        $ids = [(int) $s['requester_id'], (int) $s['partner_id']];
        if ($date < today()) {
            return 'swap.err_started';
        }
        $book = Schedule::load($ids, $date, $date);
        foreach ($ids as $uid) {
            $day = $book->day($uid, $date);
            if ($day['scheduled'] && (string) $day['start'] <= now()) {
                return 'swap.err_started';
            }
        }
        if ((int) DB::value('SELECT COUNT(*) FROM attendance WHERE user_id IN (?, ?) AND work_date = ? AND (time_in IS NOT NULL OR time_out IS NOT NULL)', [$ids[0], $ids[1], $date]) > 0) {
            return 'swap.err_started';
        }
        DB::tx(static function () use ($swapId, $note): void {
            DB::exec("DELETE FROM schedule_overrides WHERE kind = 'swap' AND source_id = ?", [$swapId]);
            DB::exec(
                "UPDATE shift_swaps SET status = 'cancelled', decision_note = ? WHERE id = ? AND status = 'approved'",
                [mb_substr('Revoked: ' . $note, 0, 255), $swapId]
            );
        });
        self::recalcDay($ids, $date);
        Audit::warning('schedule.swap_revoked', 'Revoked the swap of ' . $s['requester_name'] . ' and ' . $s['partner_name'] . ' on ' . $date, 'swap', $swapId, ['note' => $note]);
        foreach ($ids as $uid) {
            Notify::user($uid, 'swap_revoked', ['date' => $date, 'note' => $note], 'employee/schedule.php');
        }
        return null;
    }

    /** Cron: requests not finished before their day are closed. */
    public static function expire(): int
    {
        $rows = DB::all("SELECT id, requester_id, partner_id, swap_date, status FROM shift_swaps WHERE status IN ('pending_partner','pending_admin') AND swap_date < CURDATE()");
        $count = 0;
        foreach ($rows as $r) {
            if (DB::exec("UPDATE shift_swaps SET status = 'expired' WHERE id = ? AND status IN ('pending_partner','pending_admin')", [(int) $r['id']]) === 0) {
                continue;
            }
            $count++;
            Audit::log('schedule.swap_expired', 'Swap request for ' . $r['swap_date'] . ' expired', 'swap', (int) $r['id']);
            Notify::user((int) $r['requester_id'], 'swap_expired', ['date' => (string) $r['swap_date']], 'employee/schedule.php?tab=swaps');
        }
        return $count;
    }

    private static function recalcDay(array $userIds, string $date): void
    {
        $in = DB::placeholders(count($userIds));
        foreach (DB::column("SELECT id FROM attendance WHERE user_id IN ($in) AND work_date = ?", array_merge($userIds, [$date])) as $attId) {
            Attendance::recalc((int) $attId);
        }
    }
}
