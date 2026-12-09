<?php
declare(strict_types=1);

/**
 * Holiday calendar (docs/system-flow.md 7.2, 12.2). Admin enters the holidays of the year,
 * the Owner approves them. Only approved holidays change pay (Schedule::holiday).
 */
final class Holidays
{
    public const TYPES = ['regular', 'special'];

    /** Holidays of a calendar year, with who entered and decided them. */
    public static function forYear(int $year): array
    {
        return DB::all(
            "SELECT h.*, c.full_name AS created_name, d.full_name AS decided_name
             FROM holidays h
             LEFT JOIN users c ON c.id = h.created_by
             LEFT JOIN users d ON d.id = h.decided_by
             WHERE h.holiday_date BETWEEN ? AND ?
             ORDER BY h.holiday_date",
            [sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]
        );
    }

    /** Admin enters a holiday (status pending). Returns ['ok', 'errors', 'id']. */
    public static function create(array $actor, string $date, string $name, string $type): array
    {
        if ($actor['role'] !== 'admin') {
            return ['ok' => false, 'errors' => ['_' => t('common.err_forbidden')], 'id' => 0];
        }
        $errors = [];
        $year = (int) date('Y');
        if (!valid_date($date) || (int) substr($date, 0, 4) < $year - 1 || (int) substr($date, 0, 4) > $year + 2) {
            $errors['holiday_date'] = t('form.invalid_date');
        }
        $name = trim($name);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors['name'] = t('holidays.err_name');
        }
        if (!in_array($type, self::TYPES, true)) {
            $errors['type'] = t('form.invalid_choice');
        }
        if (!$errors && DB::value('SELECT id FROM holidays WHERE holiday_date = ?', [$date]) !== null) {
            $errors['holiday_date'] = t('holidays.err_exists');
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'id' => 0];
        }
        $id = DB::insert(
            "INSERT INTO holidays (holiday_date, name, type, status, created_by) VALUES (?, ?, ?, 'pending', ?)",
            [$date, mb_substr($name, 0, 120), $type, (int) $actor['id']]
        );
        Audit::log('holiday.created', 'Holiday ' . $name . ' (' . fmt_date($date) . ') entered for approval', 'holiday', $id, 'ok', ['type' => $type]);
        Notify::roles(['owner'], 'holiday_pending', ['who' => (string) $actor['full_name'], 'holiday' => $name, 'date' => fmt_date($date)], 'admin/holidays.php?year=' . substr($date, 0, 4));
        return ['ok' => true, 'errors' => [], 'id' => $id];
    }

    /** Owner approves or rejects a pending holiday. Returns an error key or null. */
    public static function decide(array $owner, int $id, bool $approve): ?string
    {
        if ($owner['role'] !== 'owner') {
            return 'common.err_forbidden';
        }
        $h = DB::one('SELECT * FROM holidays WHERE id = ?', [$id]);
        if ($h === null) {
            return 'common.err_not_found';
        }
        if ($h['status'] !== 'pending') {
            return 'holidays.err_not_pending';
        }
        $status = $approve ? 'approved' : 'rejected';
        DB::exec("UPDATE holidays SET status = ?, decided_by = ?, decided_at = NOW() WHERE id = ? AND status = 'pending'", [$status, (int) $owner['id'], $id]);
        Audit::log('holiday.' . $status, ucfirst($status) . ' holiday ' . $h['name'] . ' (' . fmt_date((string) $h['holiday_date']) . ')', 'holiday', $id, 'ok');
        Notify::roles(['admin'], $approve ? 'holiday_approved' : 'holiday_rejected', ['holiday' => (string) $h['name'], 'date' => fmt_date((string) $h['holiday_date'])], 'admin/holidays.php?year=' . substr((string) $h['holiday_date'], 0, 4));
        return null;
    }

    /**
     * Removes a holiday. Admin can remove pending and rejected ones; the Owner can remove any.
     * Approved holidays are part of the pay rules, so removing one is logged.
     */
    public static function remove(array $actor, int $id): ?string
    {
        if (!in_array($actor['role'], ['admin', 'owner'], true)) {
            return 'common.err_forbidden';
        }
        $h = DB::one('SELECT * FROM holidays WHERE id = ?', [$id]);
        if ($h === null) {
            return 'common.err_not_found';
        }
        if ($actor['role'] === 'admin' && $h['status'] === 'approved') {
            return 'holidays.err_approved_owner';
        }
        DB::exec('DELETE FROM holidays WHERE id = ?', [$id]);
        Audit::log('holiday.removed', 'Holiday ' . $h['name'] . ' (' . fmt_date((string) $h['holiday_date']) . ') removed', 'holiday', $id, $h['status'] === 'approved' ? 'warning' : 'ok', ['status' => $h['status']]);
        return null;
    }
}
