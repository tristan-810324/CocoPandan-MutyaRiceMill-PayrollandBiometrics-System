<?php
declare(strict_types=1);

/**
 * Accounts and employee records: create + invite, edit, shift assignment,
 * suspend / deactivate, offboarding and pay profile.
 *
 * Who may do what:
 * - Owner creates and manages Admin and Finance accounts.
 * - Admin creates and manages Employee accounts.
 * - Owner can suspend anyone and is the only one who can deactivate.
 * - Pay fields (daily rate, allowance, government IDs, bank) are edited by
 *   Finance and Owner. Nobody edits their own pay.
 */
final class Employees
{
    public const SENSITIVE = ['sss_no', 'philhealth_no', 'pagibig_no', 'tin', 'bank_account'];

    // -----------------------------------------------------------------
    // Permissions
    // -----------------------------------------------------------------
    public static function creatableRoles(array $actor): array
    {
        switch ($actor['role']) {
            case 'owner':
                return ['admin', 'finance'];
            case 'admin':
                return ['employee'];
            default:
                return [];
        }
    }

    /** Edit general fields, shift, offboarding, resend invite, unlock. */
    public static function canManage(array $actor, array $target): bool
    {
        if ((int) $actor['id'] === (int) $target['id'] || $target['role'] === 'owner') {
            return false;
        }
        if ($actor['role'] === 'owner') {
            return in_array($target['role'], ['admin', 'finance'], true);
        }
        return $actor['role'] === 'admin' && $target['role'] === 'employee';
    }

    public static function canSuspend(array $actor, array $target): bool
    {
        if ((int) $actor['id'] === (int) $target['id'] || $target['role'] === 'owner') {
            return false;
        }
        return $actor['role'] === 'owner' || ($actor['role'] === 'admin' && $target['role'] === 'employee');
    }

    public static function canDeactivate(array $actor, array $target): bool
    {
        return $actor['role'] === 'owner' && $target['role'] !== 'owner' && (int) $actor['id'] !== (int) $target['id'];
    }

    public static function canEditPay(array $actor, array $target): bool
    {
        if ((int) $actor['id'] === (int) $target['id'] || !in_array($target['role'], Auth::STAFF_ROLES, true)) {
            return false;
        }
        return in_array($actor['role'], ['owner', 'finance'], true);
    }

    /** Full government IDs and bank account: Owner and Finance only. */
    public static function canSeeFullIds(array $actor): bool
    {
        return in_array($actor['role'], ['owner', 'finance'], true);
    }

    // -----------------------------------------------------------------
    // Reading
    // -----------------------------------------------------------------
    public static function find(int $userId): ?array
    {
        $row = DB::one(
            'SELECT u.*, e.*, u.id AS id, u.created_at AS account_created_at, u.updated_at AS user_updated_at,
                    e.updated_at AS employee_updated_at, s.name AS station_name
             FROM users u
             LEFT JOIN employees e ON e.user_id = u.id
             LEFT JOIN stations s ON s.id = e.station_id
             WHERE u.id = ?',
            [$userId]
        );
        if ($row === null) {
            return null;
        }
        $row['skills'] = array_map('intval', DB::column('SELECT station_id FROM employee_skills WHERE user_id = ?', [$userId]));
        $row['assignment'] = self::currentAssignment($userId);
        return $row;
    }

    /** The shift assignment for today (or the next one when none applies yet). */
    public static function currentAssignment(int $userId, ?string $date = null): ?array
    {
        $date = $date ?? today();
        $row = DB::one(
            'SELECT a.*, sh.name AS shift_name, sh.start_time, sh.end_time FROM shift_assignments a JOIN shifts sh ON sh.id = a.shift_id
             WHERE a.user_id = ? AND a.effective_from <= ? AND (a.effective_to IS NULL OR a.effective_to >= ?)
             ORDER BY a.effective_from DESC LIMIT 1',
            [$userId, $date, $date]
        );
        if ($row !== null) {
            return $row;
        }
        return DB::one(
            'SELECT a.*, sh.name AS shift_name, sh.start_time, sh.end_time FROM shift_assignments a JOIN shifts sh ON sh.id = a.shift_id
             WHERE a.user_id = ? AND a.effective_from > ? ORDER BY a.effective_from LIMIT 1',
            [$userId, $date]
        );
    }

    public static function assignments(int $userId): array
    {
        return DB::all(
            'SELECT a.*, sh.name AS shift_name, sh.start_time, sh.end_time, u.full_name AS created_by_name
             FROM shift_assignments a JOIN shifts sh ON sh.id = a.shift_id LEFT JOIN users u ON u.id = a.created_by
             WHERE a.user_id = ? ORDER BY a.effective_from DESC',
            [$userId]
        );
    }

    /** Version stamp used to warn when someone else saved the record first. */
    public static function version(array $row): string
    {
        return substr(hash('sha256', ($row['user_updated_at'] ?? '') . '|' . ($row['employee_updated_at'] ?? '')), 0, 16);
    }

    /** A sensitive value for display: full for Owner/Finance, last 4 digits for others. */
    public static function sensitive(array $row, string $field, array $viewer): string
    {
        $lastCols = ['sss_no' => 'sss_last4', 'philhealth_no' => 'philhealth_last4', 'pagibig_no' => 'pagibig_last4', 'tin' => 'tin_last4', 'bank_account' => 'bank_last4'];
        $last4 = $row[$lastCols[$field] ?? ''] ?? null;
        if ($last4 === null || $last4 === '') {
            return '—';
        }
        if (self::canSeeFullIds($viewer)) {
            $enc = $row[$field . '_enc'] ?? null;
            $plain = Crypto::decrypt(is_string($enc) ? $enc : null);
            if ($plain !== null && $plain !== '') {
                return $plain;
            }
        }
        return mask_last4((string) $last4);
    }

    // -----------------------------------------------------------------
    // Employee code
    // -----------------------------------------------------------------
    /** Next free employee code (call inside a transaction). */
    public static function nextCode(): string
    {
        $prefix = Settings::get('employee_code_prefix', 'MRM-');
        $current = DB::value("SELECT setting_value FROM settings WHERE setting_key = 'employee_code_next' FOR UPDATE");
        $n = max(1, (int) ($current ?? 1));
        for ($guard = 0; $guard < 10000; $guard++, $n++) {
            $code = $prefix . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
            if (DB::value('SELECT 1 FROM employees WHERE employee_code = ?', [$code]) === null) {
                break;
            }
        }
        DB::exec(
            "INSERT INTO settings (setting_key, setting_value) VALUES ('employee_code_next', ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
            [(string) ($n + 1)]
        );
        Settings::forget();
        return $code;
    }

    // -----------------------------------------------------------------
    // Validation shared by create, update and import
    // -----------------------------------------------------------------
    public static function stations(bool $activeOnly = true): array
    {
        return DB::all('SELECT * FROM stations' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY name');
    }

    /** Parses rest days from a list of ISO day numbers (checkboxes). */
    public static function restDays($value): ?string
    {
        $days = [];
        foreach ((array) $value as $d) {
            if (is_string($d) || is_int($d)) {
                $d = (int) $d;
                if ($d >= 1 && $d <= 7) {
                    $days[$d] = $d;
                }
            }
        }
        if (count($days) > 6) {
            return null;
        }
        ksort($days);
        return implode(',', $days);
    }

    /**
     * Validates the general fields. $in keys: full_name, email, phone, language,
     * station_id, employment_type, start_date, emergency_contact_name,
     * emergency_contact_phone, device_user_id, birth_date, address, skills (array).
     * Returns [errors, clean].
     */
    private static function validate(array $in, ?int $userId, bool $creating): array
    {
        $errors = [];
        $c = [];
        $c['full_name'] = preg_replace('/\s+/', ' ', trim((string) ($in['full_name'] ?? ''))) ?? '';
        if (mb_strlen($c['full_name']) < 2 || mb_strlen($c['full_name']) > 120) {
            $errors['full_name'] = t('employees.err_name');
        }
        $c['email'] = mb_strtolower(trim((string) ($in['email'] ?? '')));
        if ($c['email'] === '' || mb_strlen($c['email']) > 190 || !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = t('employees.err_email');
        } elseif (DB::value('SELECT id FROM users WHERE email = ?' . ($userId ? ' AND id <> ?' : ''), $userId ? [$c['email'], $userId] : [$c['email']]) !== null) {
            $errors['email'] = t('employees.err_email_taken');
        }
        $c['phone'] = trim((string) ($in['phone'] ?? ''));
        if (!preg_match('/^[0-9+()\-\s]{7,20}$/', $c['phone'])) {
            $errors['phone'] = t('employees.err_phone');
        }
        $c['language'] = I18n::pick($in['language'] ?? 'en');
        $c['station_id'] = (int) ($in['station_id'] ?? 0);
        if ($c['station_id'] <= 0 || DB::value('SELECT id FROM stations WHERE id = ? AND is_active = 1', [$c['station_id']]) === null) {
            $errors['station_id'] = t('employees.err_station');
        }
        $c['employment_type'] = ($in['employment_type'] ?? '') === 'regular' ? 'regular' : 'probationary';
        $c['start_date'] = trim((string) ($in['start_date'] ?? ''));
        if (!valid_date($c['start_date'])) {
            $errors['start_date'] = t('employees.err_start_date');
        } elseif ($creating && ($c['start_date'] > add_days(today(), 366) || $c['start_date'] < '2000-01-01')) {
            $errors['start_date'] = t('employees.err_start_date');
        }
        $c['regularization_date'] = null;
        if ($c['employment_type'] === 'probationary' && valid_date($c['start_date'])) {
            $reg = trim((string) ($in['regularization_date'] ?? ''));
            if ($reg !== '' && valid_date($reg) && $reg > $c['start_date']) {
                $c['regularization_date'] = $reg;
            } else {
                $months = max(1, Settings::int('probation_months'));
                $c['regularization_date'] = date('Y-m-d', strtotime($c['start_date'] . ' +' . $months . ' months'));
            }
        }
        $c['emergency_contact_name'] = trim((string) ($in['emergency_contact_name'] ?? ''));
        if (mb_strlen($c['emergency_contact_name']) < 2 || mb_strlen($c['emergency_contact_name']) > 120) {
            $errors['emergency_contact_name'] = t('employees.err_emergency_name');
        }
        $c['emergency_contact_phone'] = trim((string) ($in['emergency_contact_phone'] ?? ''));
        if (!preg_match('/^[0-9+()\-\s]{7,20}$/', $c['emergency_contact_phone'])) {
            $errors['emergency_contact_phone'] = t('employees.err_phone');
        }
        $device = trim((string) ($in['device_user_id'] ?? ''));
        $c['device_user_id'] = $device === '' ? null : $device;
        if ($c['device_user_id'] !== null) {
            if (!preg_match('/^[0-9]{1,20}$/', $c['device_user_id'])) {
                $errors['device_user_id'] = t('employees.err_device_id');
            } elseif (DB::value('SELECT user_id FROM employees WHERE device_user_id = ?' . ($userId ? ' AND user_id <> ?' : ''), $userId ? [$c['device_user_id'], $userId] : [$c['device_user_id']]) !== null) {
                $errors['device_user_id'] = t('employees.err_device_id_taken');
            }
        }
        $birth = trim((string) ($in['birth_date'] ?? ''));
        $c['birth_date'] = null;
        if ($birth !== '') {
            if (!valid_date($birth) || $birth > add_days(today(), -365 * 15) || $birth < '1930-01-01') {
                $errors['birth_date'] = t('employees.err_birth_date');
            } else {
                $c['birth_date'] = $birth;
            }
        }
        $c['address'] = mb_substr(trim((string) ($in['address'] ?? '')), 0, 255);
        $c['address'] = $c['address'] === '' ? null : $c['address'];
        $skills = [];
        foreach ((array) ($in['skills'] ?? []) as $s) {
            if ((is_string($s) || is_int($s)) && (int) $s > 0) {
                $skills[(int) $s] = (int) $s;
            }
        }
        if ($skills) {
            $valid = array_map('intval', DB::column('SELECT id FROM stations WHERE id IN (' . DB::placeholders(count($skills)) . ')', array_values($skills)));
            $skills = array_intersect_key($skills, array_flip($valid));
        }
        if ($c['station_id'] > 0) {
            $skills[$c['station_id']] = $c['station_id'];
        }
        $c['skills'] = array_values($skills);
        return [$errors, $c];
    }

    // -----------------------------------------------------------------
    // Create + invite
    // -----------------------------------------------------------------
    /**
     * Creates an account with its employee record and first shift, then
     * emails the invite. $in also has role, shift_id and rest_days (array).
     * Returns ['errors' => [...], 'id' => ?int, 'code' => ?string, 'emailed' => bool].
     */
    public static function create(array $actor, array $in, bool $dryRun = false): array
    {
        [$errors, $c] = self::validate($in, null, true);
        $role = (string) ($in['role'] ?? '');
        if (!in_array($role, self::creatableRoles($actor), true)) {
            $errors['role'] = t('employees.err_role');
        }
        $shiftId = (int) ($in['shift_id'] ?? 0);
        if ($shiftId <= 0 || DB::value('SELECT id FROM shifts WHERE id = ? AND is_active = 1', [$shiftId]) === null) {
            $errors['shift_id'] = t('employees.err_shift');
        }
        $rest = self::restDays($in['rest_days'] ?? []);
        if ($rest === null) {
            $errors['rest_days'] = t('employees.err_rest_days');
        }
        if ($errors || $dryRun) {
            return ['errors' => $errors, 'id' => null, 'code' => null, 'emailed' => false, 'clean' => $c];
        }

        $actorId = (int) $actor['id'];
        try {
            [$id, $code] = DB::tx(static function () use ($c, $role, $shiftId, $rest, $actorId): array {
                $code = self::nextCode();
                $id = DB::insert(
                    "INSERT INTO users (email, full_name, phone, role, status, language, created_by) VALUES (?, ?, ?, ?, 'invited', ?, ?)",
                    [$c['email'], $c['full_name'], $c['phone'], $role, $c['language'], $actorId]
                );
                DB::insert(
                    'INSERT INTO employees (user_id, employee_code, station_id, employment_type, start_date, regularization_date,
                        emergency_contact_name, emergency_contact_phone, device_user_id, birth_date, address)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $code, $c['station_id'], $c['employment_type'], $c['start_date'], $c['regularization_date'],
                        $c['emergency_contact_name'], $c['emergency_contact_phone'], $c['device_user_id'], $c['birth_date'], $c['address']]
                );
                DB::insert(
                    'INSERT INTO shift_assignments (user_id, shift_id, rest_days, effective_from, created_by) VALUES (?, ?, ?, ?, ?)',
                    [$id, $shiftId, (string) $rest, $c['start_date'], $actorId]
                );
                foreach ($c['skills'] as $stationId) {
                    DB::exec('INSERT IGNORE INTO employee_skills (user_id, station_id) VALUES (?, ?)', [$id, $stationId]);
                }
                return [$id, $code];
            });
        } catch (mysqli_sql_exception $e) {
            if ((int) $e->getCode() === 1062) {
                return ['errors' => ['email' => t('employees.err_email_taken')], 'id' => null, 'code' => null, 'emailed' => false, 'clean' => $c];
            }
            throw $e;
        }

        Audit::log('account.created', 'Created ' . $role . ' account for ' . $c['full_name'] . ' (' . $code . ')', 'user', $id, 'ok', ['role' => $role, 'code' => $code]);
        Leave::accrue($id);
        $emailed = self::sendInvite($id);
        return ['errors' => [], 'id' => $id, 'code' => $code, 'emailed' => $emailed, 'clean' => $c];
    }

    /** Creates a new invite link and emails it. */
    public static function sendInvite(int $userId): bool
    {
        $user = DB::one('SELECT * FROM users WHERE id = ?', [$userId]);
        if ($user === null || $user['status'] !== 'invited') {
            return false;
        }
        $token = Auth::createInvite($userId);
        $lang = I18n::pick($user['language']);
        $sent = Mailer::toUser(
            $user,
            'email.invite.subject',
            'email.invite.heading',
            ['email.invite.line1', 'email.invite.line2', 'email.invite.line3'],
            ['role' => tl($lang, 'role.' . $user['role']), 'hours' => max(1, Settings::int('invite_expiry_hours')), 'email' => $user['email']],
            'email.invite.button',
            app_url('auth/invite.php', ['token' => $token])
        );
        Audit::log('account.invite_sent', 'Invite sent to ' . $user['email'], 'user', $userId, $sent ? 'ok' : 'warning', $sent ? [] : ['email' => 'not delivered']);
        return $sent;
    }

    public static function resendInvite(array $actor, int $userId): ?string
    {
        $target = self::find($userId);
        if ($target === null) {
            return 'common.err_not_found';
        }
        if (!self::canManage($actor, $target)) {
            return 'common.err_forbidden';
        }
        if ($target['status'] !== 'invited') {
            return 'employees.err_not_invited';
        }
        return self::sendInvite($userId) ? null : 'employees.err_email_failed';
    }

    // -----------------------------------------------------------------
    // Edit
    // -----------------------------------------------------------------
    /**
     * Saves general fields. Returns ['errors' => [...], 'conflict' => bool].
     * When someone else saved first, the save still goes through (last save
     * wins) and 'conflict' is true so the page can warn.
     */
    public static function update(array $actor, int $userId, array $in, string $version): array
    {
        $target = self::find($userId);
        if ($target === null) {
            return ['errors' => ['_' => t('common.err_not_found')], 'conflict' => false];
        }
        if (!self::canManage($actor, $target)) {
            return ['errors' => ['_' => t('common.err_forbidden')], 'conflict' => false];
        }
        [$errors, $c] = self::validate($in, $userId, false);
        if ($target['start_date'] !== null && $c['start_date'] !== (string) $target['start_date']) {
            // Start date only moves while nothing is locked or recorded before the new date
            $earliest = min($c['start_date'], (string) $target['start_date']);
            if (Attendance::locked($earliest)) {
                $errors['start_date'] = t('employees.err_start_locked');
            }
        }
        $role = (string) $target['role'];
        if ($actor['role'] === 'owner' && isset($in['role']) && in_array($in['role'], ['admin', 'finance', 'employee'], true)) {
            $role = (string) $in['role'];
        }
        if ($errors) {
            return ['errors' => $errors, 'conflict' => false];
        }
        $conflict = !hash_equals(self::version($target), $version);
        $emailChanged = $c['email'] !== $target['email'];

        DB::tx(static function () use ($userId, $c, $role, $emailChanged, $target): void {
            DB::exec(
                'UPDATE users SET full_name = ?, email = ?, phone = ?, language = ?, role = ?' . ($emailChanged && $target['status'] === 'active' ? ', email_verified_at = NULL' : '') . ' WHERE id = ?',
                [$c['full_name'], $c['email'], $c['phone'], $c['language'], $role, $userId]
            );
            DB::exec(
                'UPDATE employees SET station_id = ?, employment_type = ?, start_date = ?, regularization_date = ?, emergency_contact_name = ?,
                    emergency_contact_phone = ?, device_user_id = ?, birth_date = ?, address = ? WHERE user_id = ?',
                [$c['station_id'], $c['employment_type'], $c['start_date'], $c['regularization_date'], $c['emergency_contact_name'],
                    $c['emergency_contact_phone'], $c['device_user_id'], $c['birth_date'], $c['address'], $userId]
            );
            DB::exec('DELETE FROM employee_skills WHERE user_id = ?', [$userId]);
            foreach ($c['skills'] as $stationId) {
                DB::exec('INSERT IGNORE INTO employee_skills (user_id, station_id) VALUES (?, ?)', [$userId, $stationId]);
            }
        });

        $changes = [];
        foreach (['full_name', 'email', 'phone', 'language', 'station_id', 'employment_type', 'start_date', 'device_user_id'] as $f) {
            if ((string) ($target[$f] ?? '') !== (string) ($c[$f] ?? '')) {
                $changes[$f] = ['from' => $target[$f], 'to' => $c[$f]];
            }
        }
        if ($role !== $target['role']) {
            $changes['role'] = ['from' => $target['role'], 'to' => $role];
        }
        Audit::log('account.updated', 'Updated the record of ' . $c['full_name'], 'user', $userId, 'ok', ['changes' => $changes, 'conflict' => $conflict]);
        if ($emailChanged && $target['status'] === 'invited') {
            self::sendInvite($userId);
        }
        if (isset($changes['start_date'])) {
            Leave::accrue($userId);
        }
        return ['errors' => [], 'conflict' => $conflict];
    }

    // -----------------------------------------------------------------
    // Shift assignment
    // -----------------------------------------------------------------
    /**
     * Assigns a shift from $from (until $to, or until further notice).
     * Existing assignments are cut around the new range.
     */
    public static function assignShift(array $actor, int $userId, int $shiftId, $restDays, string $from, ?string $to): ?string
    {
        $target = self::find($userId);
        if ($target === null || $target['employee_code'] === null) {
            return 'common.err_not_found';
        }
        if (!self::canManage($actor, $target)) {
            return 'common.err_forbidden';
        }
        if (DB::value('SELECT id FROM shifts WHERE id = ? AND is_active = 1', [$shiftId]) === null) {
            return 'employees.err_shift';
        }
        $rest = self::restDays($restDays);
        if ($rest === null) {
            return 'employees.err_rest_days';
        }
        if (!valid_date($from) || ($to !== null && (!valid_date($to) || $to < $from))) {
            return 'employees.err_dates';
        }
        if ($from < (string) $target['start_date']) {
            return 'employees.err_before_start';
        }
        if ($target['last_day'] !== null && $from > (string) $target['last_day']) {
            return 'employees.err_after_last_day';
        }
        if (Attendance::locked($from)) {
            return 'attendance.err_locked';
        }
        $actorId = (int) $actor['id'];
        DB::tx(static function () use ($userId, $shiftId, $rest, $from, $to, $actorId): void {
            $rows = DB::all('SELECT * FROM shift_assignments WHERE user_id = ? ORDER BY effective_from FOR UPDATE', [$userId]);
            foreach ($rows as $a) {
                $aFrom = (string) $a['effective_from'];
                $aTo = $a['effective_to'] !== null ? (string) $a['effective_to'] : null;
                $id = (int) $a['id'];
                // No overlap with [from, to]
                if (($aTo !== null && $aTo < $from) || ($to !== null && $aFrom > $to)) {
                    continue;
                }
                if ($aFrom < $from) {
                    // Starts before: keep the head, and the tail after $to when it goes beyond
                    DB::exec('UPDATE shift_assignments SET effective_to = ? WHERE id = ?', [add_days($from, -1), $id]);
                    if ($to !== null && ($aTo === null || $aTo > $to)) {
                        DB::insert(
                            'INSERT INTO shift_assignments (user_id, shift_id, rest_days, effective_from, effective_to, created_by) VALUES (?, ?, ?, ?, ?, ?)',
                            [$userId, (int) $a['shift_id'], (string) $a['rest_days'], add_days($to, 1), $aTo, $a['created_by'] !== null ? (int) $a['created_by'] : null]
                        );
                    }
                } elseif ($to !== null && ($aTo === null || $aTo > $to)) {
                    // Starts inside the new range and goes beyond it: keep the tail
                    DB::exec('UPDATE shift_assignments SET effective_from = ? WHERE id = ?', [add_days($to, 1), $id]);
                } else {
                    // Fully inside the new range
                    DB::exec('DELETE FROM shift_assignments WHERE id = ?', [$id]);
                }
            }
            DB::insert(
                'INSERT INTO shift_assignments (user_id, shift_id, rest_days, effective_from, effective_to, created_by) VALUES (?, ?, ?, ?, ?, ?)',
                [$userId, $shiftId, $rest, $from, $to, $actorId]
            );
        });
        Schedule::forgetCache();
        // Recalculate days already recorded in the changed range
        $until = $to !== null && $to < today() ? $to : today();
        foreach (DB::column('SELECT id FROM attendance WHERE user_id = ? AND work_date BETWEEN ? AND ?', [$userId, $from, $until]) as $attId) {
            Attendance::recalc((int) $attId);
        }
        $shift = Schedule::shift($shiftId);
        Audit::log('schedule.assigned', 'Assigned ' . ($shift['name'] ?? 'shift') . ' to ' . $target['full_name'] . ' from ' . $from . ($to ? ' to ' . $to : ''), 'user', $userId, 'ok', ['shift_id' => $shiftId, 'rest_days' => $rest, 'from' => $from, 'to' => $to]);
        Notify::user($userId, 'schedule_changed', ['date' => $from], 'employee/schedule.php');
        return null;
    }

    // -----------------------------------------------------------------
    // Account status
    // -----------------------------------------------------------------
    public static function suspend(array $actor, int $userId, string $reason): ?string
    {
        $target = self::find($userId);
        if ($target === null) {
            return 'common.err_not_found';
        }
        if (!self::canSuspend($actor, $target)) {
            return 'common.err_forbidden';
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            return 'common.err_reason';
        }
        $n = DB::exec(
            "UPDATE users SET status = 'suspended', suspended_at = NOW(), suspended_by = ?, suspend_reason = ? WHERE id = ? AND status IN ('invited','active')",
            [(int) $actor['id'], mb_substr($reason, 0, 255), $userId]
        );
        if ($n === 0) {
            return 'employees.err_status';
        }
        DB::exec("UPDATE auth_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL", [$userId]);
        Audit::log('account.suspended', 'Suspended ' . $target['full_name'] . ': ' . $reason, 'user', $userId, 'warning', ['reason' => $reason]);
        return null;
    }

    public static function unsuspend(array $actor, int $userId): ?string
    {
        $target = self::find($userId);
        if ($target === null) {
            return 'common.err_not_found';
        }
        if (!self::canSuspend($actor, $target)) {
            return 'common.err_forbidden';
        }
        if ($target['status'] !== 'suspended') {
            return 'employees.err_status';
        }
        if ($target['last_day'] !== null && (string) $target['last_day'] < today()) {
            return 'employees.err_offboarded';
        }
        $status = ($target['password_hash'] !== null && $target['email_verified_at'] !== null) ? 'active' : 'invited';
        DB::exec(
            'UPDATE users SET status = ?, suspended_at = NULL, suspended_by = NULL, suspend_reason = NULL, failed_logins = 0, locked_until = NULL WHERE id = ?',
            [$status, $userId]
        );
        Audit::log('account.unsuspended', 'Restored access of ' . $target['full_name'], 'user', $userId);
        if ($status === 'invited') {
            self::sendInvite($userId);
        }
        return null;
    }

    public static function deactivate(array $actor, int $userId, string $reason): ?string
    {
        $target = self::find($userId);
        if ($target === null) {
            return 'common.err_not_found';
        }
        if (!self::canDeactivate($actor, $target)) {
            return 'common.err_forbidden';
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            return 'common.err_reason';
        }
        if ($target['status'] === 'deactivated') {
            return 'employees.err_status';
        }
        // Make sure the person gets a final pay for days already worked
        if ($target['employee_code'] !== null && $target['last_day'] === null && (string) $target['start_date'] <= today()) {
            DB::exec('UPDATE employees SET last_day = ?, offboarding_note = ? WHERE user_id = ?', [today(), mb_substr('Deactivated: ' . $reason, 0, 255), $userId]);
        }
        DB::exec(
            "UPDATE users SET status = 'deactivated', deactivated_at = NOW(), deactivated_by = ? WHERE id = ?",
            [(int) $actor['id'], $userId]
        );
        DB::exec("UPDATE auth_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL", [$userId]);
        self::closeOpenItems($userId, today());
        Audit::log('account.deactivated', 'Deactivated ' . $target['full_name'] . ': ' . $reason, 'user', $userId, 'warning', ['reason' => $reason]);
        return null;
    }

    public static function unlock(array $actor, int $userId): ?string
    {
        $target = self::find($userId);
        if ($target === null) {
            return 'common.err_not_found';
        }
        if (!self::canSuspend($actor, $target)) {
            return 'common.err_forbidden';
        }
        Auth::unlock($userId);
        return null;
    }

    /** Cancels requests that can no longer happen after an exit date. */
    private static function closeOpenItems(int $userId, string $lastDay): void
    {
        $requests = DB::all(
            "SELECT id, status, start_date FROM leave_requests WHERE user_id = ? AND (status IN ('waiting_replacement','waiting_admin','waiting_owner') OR (status = 'approved' AND start_date > ?))",
            [$userId, $lastDay]
        );
        foreach ($requests as $r) {
            if ($r['status'] === 'approved' || (string) $r['start_date'] > $lastDay) {
                Leave::cancel($userId, (int) $r['id']);
            }
        }
        DB::exec("UPDATE leave_cover_requests SET status = 'withdrawn', responded_at = NOW() WHERE candidate_id = ? AND status = 'pending'", [$userId]);
        DB::exec("UPDATE shift_swaps SET status = 'cancelled' WHERE (requester_id = ? OR partner_id = ?) AND swap_date > ? AND status IN ('pending_partner','pending_admin')", [$userId, $userId, $lastDay]);
    }

    // -----------------------------------------------------------------
    // Offboarding
    // -----------------------------------------------------------------
    public static function setLastDay(array $actor, int $userId, string $lastDay, string $note): ?string
    {
        $target = self::find($userId);
        if ($target === null || $target['employee_code'] === null) {
            return 'common.err_not_found';
        }
        if (!self::canManage($actor, $target)) {
            return 'common.err_forbidden';
        }
        if (!valid_date($lastDay) || $lastDay < (string) $target['start_date']) {
            return 'employees.err_last_day';
        }
        if (Attendance::locked($lastDay)) {
            return 'attendance.err_locked';
        }
        $note = trim($note);
        if (mb_strlen($note) < 3) {
            return 'common.err_reason';
        }
        DB::exec('UPDATE employees SET last_day = ?, offboarding_note = ? WHERE user_id = ?', [$lastDay, mb_substr($note, 0, 255), $userId]);
        DB::exec('UPDATE shift_assignments SET effective_to = ? WHERE user_id = ? AND (effective_to IS NULL OR effective_to > ?) AND effective_from <= ?', [$lastDay, $userId, $lastDay, $lastDay]);
        DB::exec('DELETE FROM shift_assignments WHERE user_id = ? AND effective_from > ?', [$userId, $lastDay]);
        Schedule::forgetCache();
        self::closeOpenItems($userId, $lastDay);
        Audit::log('account.offboarding', 'Last working day of ' . $target['full_name'] . ' set to ' . $lastDay, 'user', $userId, 'ok', ['last_day' => $lastDay, 'note' => $note]);
        Notify::roles(['finance'], 'final_pay_needed', ['name' => $target['full_name'], 'date' => $lastDay], 'finance/payroll.php');
        return null;
    }

    public static function cancelOffboarding(array $actor, int $userId): ?string
    {
        $target = self::find($userId);
        if ($target === null || $target['last_day'] === null) {
            return 'common.err_not_found';
        }
        if (!self::canManage($actor, $target)) {
            return 'common.err_forbidden';
        }
        if ((string) $target['last_day'] < today() || $target['status'] === 'deactivated' || Attendance::locked((string) $target['last_day'])) {
            return 'employees.err_offboarded';
        }
        DB::exec('UPDATE employees SET last_day = NULL, offboarding_note = NULL, items_returned_at = NULL, items_returned_by = NULL WHERE user_id = ?', [$userId]);
        $last = DB::one('SELECT id FROM shift_assignments WHERE user_id = ? ORDER BY effective_from DESC LIMIT 1', [$userId]);
        if ($last !== null) {
            DB::exec('UPDATE shift_assignments SET effective_to = NULL WHERE id = ?', [(int) $last['id']]);
        }
        Schedule::forgetCache();
        Audit::log('account.offboarding_cancelled', 'Offboarding of ' . $target['full_name'] . ' cancelled', 'user', $userId);
        return null;
    }

    public static function itemsReturned(array $actor, int $userId): ?string
    {
        $target = self::find($userId);
        if ($target === null || $target['last_day'] === null) {
            return 'common.err_not_found';
        }
        if (!self::canManage($actor, $target)) {
            return 'common.err_forbidden';
        }
        DB::exec('UPDATE employees SET items_returned_at = NOW(), items_returned_by = ? WHERE user_id = ?', [(int) $actor['id'], $userId]);
        Audit::log('account.items_returned', 'Company items returned by ' . $target['full_name'], 'user', $userId);
        return null;
    }

    /** Daily job: suspends people whose last day has passed; marks probation as done. */
    public static function dailyStatusSweep(): int
    {
        $count = 0;
        $rows = DB::all(
            "SELECT u.id, u.full_name FROM users u JOIN employees e ON e.user_id = u.id
             WHERE e.last_day IS NOT NULL AND e.last_day < ? AND u.status IN ('invited','active')",
            [today()]
        );
        foreach ($rows as $r) {
            DB::exec("UPDATE users SET status = 'suspended', suspended_at = NOW(), suspend_reason = 'Last working day passed' WHERE id = ?", [(int) $r['id']]);
            DB::exec("UPDATE auth_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL", [(int) $r['id']]);
            Audit::log('account.suspended', 'Suspended ' . $r['full_name'] . ' after the last working day', 'user', (int) $r['id']);
            $count++;
        }
        $regular = DB::all(
            "SELECT e.user_id, u.full_name FROM employees e JOIN users u ON u.id = e.user_id
             WHERE e.employment_type = 'probationary' AND e.regularization_date IS NOT NULL AND e.regularization_date <= ? AND u.status = 'active'",
            [today()]
        );
        foreach ($regular as $r) {
            DB::exec("UPDATE employees SET employment_type = 'regular' WHERE user_id = ?", [(int) $r['user_id']]);
            Audit::log('account.regularized', $r['full_name'] . ' is now a regular employee', 'user', (int) $r['user_id']);
            Notify::user((int) $r['user_id'], 'regularized', []);
        }
        return $count;
    }

    // -----------------------------------------------------------------
    // Pay profile (Finance / Owner)
    // -----------------------------------------------------------------
    /**
     * $in: daily_rate, allowance_per_day, bank_name, and the sensitive
     * fields (blank = keep, "clear_<field>" = remove).
     */
    public static function updatePay(array $actor, int $userId, array $in): array
    {
        $target = self::find($userId);
        if ($target === null || $target['employee_code'] === null) {
            return ['_' => t('common.err_not_found')];
        }
        if (!self::canEditPay($actor, $target)) {
            return ['_' => t('common.err_forbidden')];
        }
        $errors = [];
        $cap = Settings::float('salary_daily_cap');
        $rate = self::decimal($in['daily_rate'] ?? '');
        if ($rate === null || $rate <= 0) {
            $errors['daily_rate'] = t('pay.err_rate');
        } elseif ($cap > 0 && $rate > $cap) {
            $errors['daily_rate'] = t('pay.err_rate_cap', ['cap' => money($cap)]);
        }
        $allowance = self::decimal($in['allowance_per_day'] ?? '0');
        if ($allowance === null || $allowance < 0 || $allowance > 100000) {
            $errors['allowance_per_day'] = t('pay.err_allowance');
        }
        $bankName = mb_substr(trim((string) ($in['bank_name'] ?? '')), 0, 80);
        $rules = [
            'sss_no' => [10, 10],
            'philhealth_no' => [12, 12],
            'pagibig_no' => [12, 12],
            'tin' => [9, 12],
            'bank_account' => [6, 20],
        ];
        $set = [];
        $logFields = [];
        $lastCols = ['sss_no' => 'sss_last4', 'philhealth_no' => 'philhealth_last4', 'pagibig_no' => 'pagibig_last4', 'tin' => 'tin_last4', 'bank_account' => 'bank_last4'];
        foreach ($rules as $field => [$min, $max]) {
            $encCol = $field . '_enc';
            $lastCol = $lastCols[$field];
            if (!empty($in['clear_' . $field])) {
                $set[$encCol] = null;
                $set[$lastCol] = null;
                $logFields[] = $field . ' (removed)';
                continue;
            }
            $raw = preg_replace('/[\s-]+/', '', (string) ($in[$field] ?? '')) ?? '';
            if ($raw === '') {
                continue;
            }
            if (!preg_match('/^\d{' . $min . ',' . $max . '}$/', $raw)) {
                $errors[$field] = t('pay.err_' . $field, ['min' => $min, 'max' => $max]);
                continue;
            }
            if (!Crypto::available()) {
                $errors[$field] = t('pay.err_no_key');
                continue;
            }
            $set[$encCol] = Crypto::encrypt($raw);
            $set[$lastCol] = substr($raw, -4);
            $logFields[] = $field;
        }
        if ($errors) {
            return $errors;
        }
        $set['daily_rate'] = round((float) $rate, 2);
        $set['allowance_per_day'] = round((float) $allowance, 2);
        $set['bank_name'] = $bankName === '' ? null : $bankName;
        $cols = [];
        $params = [];
        foreach ($set as $col => $value) {
            $cols[] = $col . ' = ?';
            $params[] = $value;
        }
        $params[] = $userId;
        DB::exec('UPDATE employees SET ' . implode(', ', $cols) . ' WHERE user_id = ?', $params);
        $meta = ['ids_changed' => $logFields];
        if ((float) $target['daily_rate'] !== (float) $set['daily_rate']) {
            $meta['daily_rate'] = ['from' => (float) $target['daily_rate'], 'to' => (float) $set['daily_rate']];
        }
        if ((float) $target['allowance_per_day'] !== (float) $set['allowance_per_day']) {
            $meta['allowance_per_day'] = ['from' => (float) $target['allowance_per_day'], 'to' => (float) $set['allowance_per_day']];
        }
        Audit::log('payroll.pay_profile', 'Pay profile of ' . $target['full_name'] . ' updated', 'user', $userId, 'ok', $meta);
        return [];
    }

    private static function decimal($value): ?float
    {
        $raw = str_replace([',', '₱', ' '], '', trim((string) $value));
        if ($raw === '' || !preg_match('/^\d+(\.\d{1,2})?$/', $raw)) {
            return null;
        }
        return (float) $raw;
    }

    // -----------------------------------------------------------------
    // Profile photo (own)
    // -----------------------------------------------------------------
    public static function savePhoto(int $userId, string $field = 'photo'): ?string
    {
        $up = Upload::store($field, 'photos', Upload::IMAGES, Upload::MAX_IMAGE);
        if ($up['error'] !== null) {
            return $up['error'];
        }
        if ($up['path'] === null) {
            return 'upload.required';
        }
        $old = DB::value('SELECT photo_path FROM users WHERE id = ?', [$userId]);
        DB::exec('UPDATE users SET photo_path = ? WHERE id = ?', [$up['path'], $userId]);
        if (is_string($old) && $old !== '') {
            Upload::delete($old);
        }
        Audit::log('account.photo', 'Profile photo changed', 'user', $userId);
        return null;
    }
}
