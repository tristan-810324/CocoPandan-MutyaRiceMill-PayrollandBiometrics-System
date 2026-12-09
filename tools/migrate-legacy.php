<?php
// Migrates the old system's users and attendance into the new schema (docs/system-flow.md 16.1).
//   Users: legacy "hr" becomes "admin". Everyone else keeps their role. Passwords are NOT copied:
//          each migrated user is set to "invited" and gets an invite link through the invite flow.
//   Attendance: one row per user per day, with each punch kept as a "legacy" punch.
// Payroll and schedules are not migrated (the spec does not require them).
//
// Command line only. Dry run by default; add --apply to write.
//   php tools/migrate-legacy.php                 (dry run, reads the legacy database)
//   php tools/migrate-legacy.php --apply         (writes to the database set in .env)
// The legacy database name comes from LEGACY_DB_NAME (default: mutya1). It is only read, never changed.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/bootstrap.php';

$apply = in_array('--apply', $argv, true);
$legacyName = (string) (getenv('LEGACY_DB_NAME') ?: 'mutya1');
$targetName = (string) env('DB_NAME');
if ($legacyName === $targetName) {
    fwrite(STDERR, "Legacy and target database are the same. Set LEGACY_DB_NAME to the old database.\n");
    exit(1);
}

$legacy = @new mysqli((string) env('DB_HOST', '127.0.0.1'), (string) env('DB_USER', 'root'), (string) env('DB_PASSWORD', ''), $legacyName);
if ($legacy->connect_errno) {
    fwrite(STDERR, "Cannot open the legacy database \"$legacyName\".\n");
    exit(1);
}
$legacy->set_charset('utf8mb4');

/** Reads a legacy table, or returns an empty list when the table does not exist. */
$legacyRows = static function (string $sql) use ($legacy): array {
    $res = @$legacy->query($sql);
    return $res === false ? [] : $res->fetch_all(MYSQLI_ASSOC);
};

$users = $legacyRows('SELECT * FROM users ORDER BY id');
$attendance = $legacyRows('SELECT * FROM attendance ORDER BY id');
echo "Legacy users: " . count($users) . ", legacy attendance rows: " . count($attendance) . "\n";
echo $apply ? "MODE: apply (writing to $targetName)\n" : "MODE: dry run (nothing is written). Add --apply to write.\n";

$roleMap = ['hr' => 'admin', 'admin' => 'admin', 'finance' => 'finance', 'owner' => 'owner', 'employee' => 'employee'];
$report = ['users_new' => 0, 'users_skipped' => 0, 'attendance_new' => 0, 'attendance_skipped' => 0, 'invites' => []];
$userMap = []; // legacy id => new id

$nextCode = (int) DB::value("SELECT COALESCE(MAX(CAST(SUBSTRING(employee_code, 5) AS UNSIGNED)), 0) FROM employees WHERE employee_code LIKE 'MRM-%'");

$run = static function () use ($users, $attendance, $roleMap, &$report, &$userMap, &$nextCode, $apply): void {
    foreach ($users as $u) {
        $email = mb_strtolower(trim((string) ($u['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $report['users_skipped']++;
            continue;
        }
        $existing = DB::value('SELECT id FROM users WHERE email = ?', [$email]);
        if ($existing !== null) {
            $userMap[(int) $u['id']] = (int) $existing;
            $report['users_skipped']++;
            continue;
        }
        $role = $roleMap[strtolower((string) ($u['role'] ?? 'employee'))] ?? 'employee';
        $name = trim((string) ($u['full_name'] ?? $u['username'] ?? $email));
        $name = $name === '' ? $email : mb_substr($name, 0, 120);
        $report['users_new']++;
        if (!$apply) {
            $userMap[(int) $u['id']] = -1;
            continue;
        }
        $newId = DB::insert(
            "INSERT INTO users (email, full_name, phone, role, status, language, invited_at) VALUES (?, ?, ?, ?, 'invited', 'en', NOW())",
            [$email, $name, mb_substr((string) ($u['phone'] ?? ''), 0, 30) ?: null, $role]
        );
        $userMap[(int) $u['id']] = $newId;
        if ($role !== 'owner') {
            $nextCode++;
            DB::insert(
                "INSERT INTO employees (user_id, employee_code, employment_type, start_date, daily_rate, device_user_id)
                 VALUES (?, ?, 'probationary', ?, 0, ?)",
                [$newId, 'MRM-' . str_pad((string) $nextCode, 4, '0', STR_PAD_LEFT), substr((string) ($u['created_at'] ?? today()), 0, 10), (string) $newId]
            );
        }
        $token = Auth::createInvite($newId);
        $report['invites'][] = $email . ' ' . app_url('auth/invite.php', ['token' => $token]);
    }

    foreach ($attendance as $a) {
        $legacyUser = (int) ($a['user_id'] ?? 0);
        $newUser = $userMap[$legacyUser] ?? 0;
        $day = (string) ($a['log_date'] ?? '');
        if ($newUser === 0 || !valid_date($day)) {
            $report['attendance_skipped']++;
            continue;
        }
        if ($apply && DB::value('SELECT id FROM attendance WHERE user_id = ? AND work_date = ?', [$newUser, $day]) !== null) {
            $report['attendance_skipped']++;
            continue;
        }
        $report['attendance_new']++;
        if (!$apply) {
            continue;
        }
        $fullTime = static fn (?string $v, string $day): ?string => ($v === null || $v === '') ? null : (str_contains($v, ' ') ? $v : $day . ' ' . $v);
        $punches = [
            'time_in' => $a['time_in'] ?? null,
            'lunch_out' => $a['lunch_out'] ?? null,
            'lunch_in' => $a['lunch_in'] ?? null,
            'time_out' => $a['time_out'] ?? null,
        ];
        $complete = $punches['time_in'] !== null && $punches['time_out'] !== null;
        $attId = DB::insert(
            "INSERT INTO attendance (user_id, work_date, time_in, lunch_out, lunch_in, time_out, status) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $newUser, $day,
                $fullTime($punches['time_in'], $day),
                $fullTime($punches['lunch_out'], $day),
                $fullTime($punches['lunch_in'], $day),
                $fullTime($punches['time_out'], $day),
                $complete ? 'complete' : 'missing_punch',
            ]
        );
        foreach ($punches as $type => $clock) {
            if ($clock === null || $clock === '') {
                continue;
            }
            DB::insert(
                "INSERT INTO attendance_punches (attendance_id, punch_type, punch_time, source, entered_by, reason) VALUES (?, ?, ?, 'legacy', NULL, 'Migrated from the old system')",
                [$attId, $type, $fullTime((string) $clock, $day)]
            );
        }
    }
};

if ($apply) {
    DB::tx($run);
} else {
    $run();
}

echo "Users: {$report['users_new']} to migrate, {$report['users_skipped']} skipped (already present or invalid).\n";
echo "Attendance: {$report['attendance_new']} to migrate, {$report['attendance_skipped']} skipped.\n";

if ($apply && $report['invites'] !== []) {
    $dir = __DIR__ . '/../storage/migration';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $file = $dir . '/invites-' . date('Ymd-His') . '.txt';
    file_put_contents($file, implode("\n", $report['invites']) . "\n");
    echo "Invite links for migrated users were saved to: $file\n";
    echo "Share each link with its user, then delete that file.\n";
}
if (!$apply) {
    echo "Dry run only. Run again with --apply to write.\n";
}
