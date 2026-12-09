<?php
// Test data for mutya_test only. Run: DB_NAME=mutya_test MAIL_DRIVER=log php seed_test.php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';
if (env('DB_NAME') !== 'mutya_test' || env('MAIL_DRIVER') !== 'log') {
    fwrite(STDERR, "Refusing: needs DB_NAME=mutya_test and MAIL_DRIVER=log\n");
    exit(1);
}

$pw = password_hash('Test-pass-123!', PASSWORD_DEFAULT);
function mk(string $name, string $email, string $role, ?int $station, string $code, string $pw, string $start = '2026-01-05'): int
{
    $id = DB::insert(
        "INSERT INTO users (email, password_hash, full_name, phone, role, status, language, email_verified_at, password_changed_at)
         VALUES (?, ?, ?, '09170000000', ?, 'active', 'en', NOW(), NOW())",
        [$email, $pw, $name, $role]
    );
    if ($role !== 'owner') {
        DB::insert(
            "INSERT INTO employees (user_id, employee_code, station_id, employment_type, start_date, daily_rate, device_user_id) VALUES (?, ?, ?, 'regular', ?, 610, ?)",
            [$id, $code, $station, $start, (string) $id]
        );
    }
    return $id;
}
function assign(int $uid, int $shift, string $rest, string $from = '2026-01-05'): void
{
    DB::insert('INSERT INTO shift_assignments (user_id, shift_id, rest_days, effective_from, created_by) VALUES (?, ?, ?, ?, 1)', [$uid, $shift, $rest, $from]);
}

$owner = mk('Olivia Owner', 'owner@test.local', 'owner', null, '', $pw);
$adminA = mk('Ana Admin', 'ana.admin@test.local', 'admin', 5, 'EMP-0001', $pw);
$adminB = mk('Ben Admin', 'ben.admin@test.local', 'admin', 5, 'EMP-0002', $pw);
$fin = mk('Fe Finance', 'fe.finance@test.local', 'finance', 5, 'EMP-0003', $pw);
$e1 = mk('Juan Dela Cruz', 'juan@test.local', 'employee', 2, 'EMP-0004', $pw);
$e2 = mk('Maria Santos', 'maria@test.local', 'employee', 2, 'EMP-0005', $pw);
$e3 = mk('Pedro Reyes', 'pedro@test.local', 'employee', 2, 'EMP-0006', $pw);
$e4 = mk('Rosa Lim', 'rosa@test.local', 'employee', 3, 'EMP-0007', $pw);
$e5 = mk('Carlo Bautista', 'carlo@test.local', 'employee', 3, 'EMP-0008', $pw);
$e6 = mk('Liza Ramos', 'liza@test.local', 'employee', 1, 'EMP-0009', $pw);
$e7 = mk('Nestor Cruz', 'nestor@test.local', 'employee', 2, 'EMP-0010', $pw);
$e8 = mk('Grace Tan', 'grace@test.local', 'employee', 2, 'EMP-0011', $pw);

assign($adminA, 1, '6,7');
assign($adminB, 1, '6,7');
assign($fin, 1, '6,7');
assign($e1, 1, '7');
assign($e2, 3, '6');
assign($e3, 2, '7');
assign($e4, 1, '7');
assign($e5, 1, '1');
assign($e6, 1, '7');
assign($e8, 1, '3');
// e7 has no shift (shows the "no shift" warning)
DB::exec("UPDATE settings SET setting_value = '4' WHERE setting_key = 'employee_code_next'");

$monday = date('Y-m-d', strtotime(today() . ' -' . ((int) date('N') - 1) . ' days'));
$vl = (int) DB::value("SELECT id FROM leave_types WHERE code = 'vacation'");
// Approved leave for Rosa on Wednesday, pending leave for Carlo on Thursday
DB::insert("INSERT INTO leave_requests (user_id, leave_type_id, start_date, end_date, days, reason, status, decided_by, decided_at) VALUES (?, ?, ?, ?, 1, 'Family event', 'approved', ?, NOW())", [$e4, $vl, add_days($monday, 2), add_days($monday, 2), $adminA]);
DB::insert("INSERT INTO leave_requests (user_id, leave_type_id, start_date, end_date, days, reason, status) VALUES (?, ?, ?, ?, 1, 'Check-up', 'waiting_admin')", [$e5, $vl, add_days($monday, 3), add_days($monday, 3)]);
Leave::accrue();

// Bridge test key and a test biometric device (the e2e suite punches through api/bridge.php)
Settings::set('bridge_key_hash', Crypto::hashToken('TEST-BRIDGE-KEY-0123456789abcdef'), null, false);
DB::insert("INSERT INTO devices (serial_no, name, station_id, is_active) VALUES ('ZK-TEST-1', 'Test device', 2, 1)");

echo json_encode(['owner' => $owner, 'adminA' => $adminA, 'adminB' => $adminB, 'finance' => $fin, 'e1' => $e1, 'e2' => $e2, 'e3' => $e3, 'e4' => $e4, 'e5' => $e5, 'e6' => $e6, 'e7' => $e7, 'e8' => $e8, 'monday' => $monday]) . PHP_EOL;
