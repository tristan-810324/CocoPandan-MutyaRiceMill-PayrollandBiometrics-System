<?php
// Dev only: creates one ready-to-use account per role so every portal can be opened.
// Accounts are active and verified from the start (no invite, no OTP).
// Run from the command line: php tools/dev-accounts.php
// Never run this on a live server. Delete these accounts before go-live.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/bootstrap.php';

const DEV_PASSWORD = 'Dev-pass-123!';

$accounts = [
    ['owner@gmail.com',    'Dev Owner',    'owner',    null, 'Owner'],
    ['admin@gmail.com',    'Dev Admin',    'admin',    'Office', 'Admin'],
    ['finance@gmail.com',  'Dev Finance',  'finance',  'Office', 'Finance'],
    ['employee@gmail.com', 'Dev Employee', 'employee', 'Milling', 'Employee'],
];

$stationIds = [];
foreach (DB::all('SELECT id, name FROM stations') as $row) {
    $stationIds[$row['name']] = (int) $row['id'];
}
$shiftId = (int) DB::value("SELECT id FROM shifts WHERE name = 'Day shift'");
$hash = password_hash(DEV_PASSWORD, PASSWORD_DEFAULT);

foreach ($accounts as [$email, $name, $role, $station, $label]) {
    if (DB::value('SELECT id FROM users WHERE email = ?', [$email])) {
        echo "exists   {$label}: {$email}\n";
        continue;
    }

    $userId = DB::insert(
        "INSERT INTO users (email, password_hash, full_name, role, status, language, email_verified_at, password_changed_at)
         VALUES (?, ?, ?, ?, 'active', 'en', NOW(), NOW())",
        [$email, $hash, $name, $role]
    );

    if ($role !== 'owner') {
        $code = 'DEV-' . str_pad((string) $userId, 4, '0', STR_PAD_LEFT);
        DB::insert(
            "INSERT INTO employees (user_id, employee_code, station_id, employment_type, start_date, daily_rate, device_user_id)
             VALUES (?, ?, ?, 'regular', ?, 610, ?)",
            [$userId, $code, $stationIds[$station] ?? null, today(), (string) $userId]
        );
        if ($shiftId > 0) {
            DB::insert(
                'INSERT INTO shift_assignments (user_id, shift_id, rest_days, effective_from, created_by) VALUES (?, ?, ?, ?, ?)',
                [$userId, $shiftId, '6,7', today(), $userId]
            );
        }
    }

    echo "created  {$label}: {$email}\n";
}

echo "\nPassword for all dev accounts: " . DEV_PASSWORD . "\n";
echo "Delete these accounts before going live.\n";
