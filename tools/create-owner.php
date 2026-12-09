<?php
// Creates the one Owner account for a new install and prints the invite link.
// Run from the command line only:
//   php tools/create-owner.php owner@example.com "Full Name"
// The owner sets a password through the invite link, then confirms the email with a one-time code.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/bootstrap.php';

$email = mb_strtolower(trim((string) ($argv[1] ?? '')));
$name = trim((string) ($argv[2] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
    fwrite(STDERR, "Usage: php tools/create-owner.php owner@example.com \"Full Name\"\n");
    exit(1);
}
if ($name === '' || mb_strlen($name) > 120) {
    fwrite(STDERR, "Enter the full name (1 to 120 characters).\n");
    exit(1);
}

// Only one Owner account is allowed (docs/system-flow.md, section 14)
if ((int) DB::value("SELECT COUNT(*) FROM users WHERE role = 'owner'") > 0) {
    fwrite(STDERR, "An Owner account already exists. Refusing to create another one.\n");
    exit(1);
}
if (DB::value('SELECT id FROM users WHERE email = ?', [$email]) !== null) {
    fwrite(STDERR, "That email is already used by another account.\n");
    exit(1);
}

$userId = DB::insert(
    "INSERT INTO users (email, full_name, role, status, language, invited_at)
     VALUES (?, ?, 'owner', 'invited', 'en', NOW())",
    [$email, $name]
);
$token = Auth::createInvite($userId);
Audit::log('account.created', 'Owner account created from the command line', 'user', $userId, 'ok', ['role' => 'owner']);

echo "Owner account created: {$email}\n";
echo "Open this link (valid for " . Settings::int('invite_expiry_hours') . " hours) to set the password:\n";
echo app_url('auth/invite.php', ['token' => $token]) . "\n";
