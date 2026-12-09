<?php
declare(strict_types=1);

/**
 * Sign-in, session, invites, OTP codes and role checks.
 */
final class Auth
{
    public const ROLES = ['owner', 'admin', 'finance', 'employee'];
    /** Roles that are on payroll and use the employee pages. */
    public const STAFF_ROLES = ['admin', 'finance', 'employee'];

    private static ?array $user = null;
    private static bool $loaded = false;

    // -----------------------------------------------------------------
    // Session
    // -----------------------------------------------------------------
    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        if (IS_CLI || session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['uid'])) {
            return null;
        }
        $row = self::loadUser((int) $_SESSION['uid']);
        if ($row === null || $row['status'] !== 'active' || ($_SESSION['pwv'] ?? '') !== self::passwordVersion($row)) {
            self::clearSession();
            return null;
        }
        self::$user = $row;
        return self::$user;
    }

    public static function loadUser(int $id): ?array
    {
        return DB::one(
            'SELECT u.*, e.employee_code, e.station_id, e.employment_type, e.start_date, e.last_day,
                    e.daily_rate, s.name AS station_name
             FROM users u
             LEFT JOIN employees e ON e.user_id = u.id
             LEFT JOIN stations s ON s.id = e.station_id
             WHERE u.id = ?',
            [$id]
        );
    }

    /** Changes when the password changes, so old sessions end. */
    private static function passwordVersion(array $user): string
    {
        return substr(hash('sha256', (string) ($user['password_hash'] ?? '') . '|' . (string) ($user['password_changed_at'] ?? '')), 0, 16);
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        $_SESSION['pwv'] = self::passwordVersion($user);
        $_SESSION['last_seen'] = time();
        $_SESSION['lang'] = $user['language'];
        unset($_SESSION['pending_uid'], $_SESSION['pending_purpose']);
        DB::exec('UPDATE users SET last_login_at = NOW(), failed_logins = 0, locked_until = NULL WHERE id = ?', [(int) $user['id']]);
        self::$loaded = false;
        self::$user = null;
        I18n::setLang((string) $user['language']);
        Audit::log('auth.login', 'Signed in', 'user', (int) $user['id'], 'ok', [], (int) $user['id']);
    }

    public static function logout(): void
    {
        $id = self::id();
        if ($id !== null) {
            Audit::log('auth.logout', 'Signed out', 'user', $id, 'ok', [], $id);
        }
        self::clearSession();
    }

    private static function clearSession(): void
    {
        $lang = $_SESSION['lang'] ?? null;
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        if ($lang) {
            $_SESSION['lang'] = $lang;
        }
        self::$user = null;
        self::$loaded = true;
    }

    /**
     * Idle timeout. Call on every portal page.
     * Returns 'ok', 'none' (not signed in) or 'idle' (signed out after inactivity).
     */
    public static function touch(): string
    {
        if (IS_CLI || session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['uid'])) {
            return 'none';
        }
        $limit = max(5, Settings::int('session_minutes')) * 60;
        $last = (int) ($_SESSION['last_seen'] ?? 0);
        if ($last > 0 && time() - $last > $limit) {
            $id = (int) $_SESSION['uid'];
            Audit::log('auth.idle_logout', 'Signed out after inactivity', 'user', $id, 'ok', [], $id);
            self::clearSession();
            return 'idle';
        }
        $_SESSION['last_seen'] = time();
        return 'ok';
    }

    public static function homeFor(string $role): string
    {
        switch ($role) {
            case 'owner':
                return 'owner/index.php';
            case 'admin':
                return 'admin/index.php';
            case 'finance':
                return 'finance/index.php';
            default:
                return 'employee/index.php';
        }
    }

    public static function isStaff(?array $user = null): bool
    {
        $user = $user ?? self::user();
        return $user !== null && in_array($user['role'], self::STAFF_ROLES, true) && !empty($user['employee_code']);
    }

    // -----------------------------------------------------------------
    // Sign-in
    // -----------------------------------------------------------------
    /**
     * Checks email + password.
     * Returns ['status' => ok|otp|invalid|locked|blocked|no_password|rate_limited, 'user' => ?array, 'minutes' => ?int]
     */
    public static function attempt(string $email, string $password): array
    {
        $ip = client_ip();
        $windowStart = date('Y-m-d H:i:s', time() - 15 * 60);
        $recent = (int) DB::value('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND succeeded = 0 AND attempted_at >= ?', [$ip, $windowStart]);
        if ($recent >= max(5, Settings::int('ip_rate_limit'))) {
            Audit::warning('auth.rate_limited', 'Too many sign-in attempts from one address', null, null, ['ip' => $ip]);
            return ['status' => 'rate_limited', 'user' => null, 'minutes' => 15];
        }

        $email = mb_strtolower(trim($email));
        $user = DB::one('SELECT * FROM users WHERE email = ?', [$email]);

        $record = static function (bool $ok) use ($ip, $email): void {
            DB::insert('INSERT INTO login_attempts (ip, email, succeeded) VALUES (?, ?, ?)', [$ip, $email, $ok ? 1 : 0]);
        };

        if ($user === null) {
            // Same amount of work as a real check, so timing does not reveal which emails exist
            password_hash($password, PASSWORD_DEFAULT);
            $record(false);
            return ['status' => 'invalid', 'user' => null, 'minutes' => null];
        }

        if ($user['locked_until'] !== null && strtotime((string) $user['locked_until']) > time()) {
            $record(false);
            $minutes = (int) ceil((strtotime((string) $user['locked_until']) - time()) / 60);
            return ['status' => 'locked', 'user' => $user, 'minutes' => max(1, $minutes)];
        }

        if (in_array($user['status'], ['suspended', 'deactivated'], true)) {
            // Only reveal the status when the password is right
            if ($user['password_hash'] && password_verify($password, (string) $user['password_hash'])) {
                $record(false);
                return ['status' => 'blocked', 'user' => $user, 'minutes' => null];
            }
            $record(false);
            return ['status' => 'invalid', 'user' => null, 'minutes' => null];
        }

        if ($user['password_hash'] === null || $user['password_hash'] === '') {
            $record(false);
            return ['status' => 'no_password', 'user' => $user, 'minutes' => null];
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $record(false);
            $failed = (int) $user['failed_logins'] + 1;
            $limit = max(1, Settings::int('lockout_attempts'));
            if ($failed >= $limit) {
                $minutes = max(1, Settings::int('lockout_minutes'));
                DB::exec('UPDATE users SET failed_logins = 0, locked_until = ? WHERE id = ?', [date('Y-m-d H:i:s', time() + $minutes * 60), (int) $user['id']]);
                Audit::log('auth.locked', 'Account locked after ' . $limit . ' wrong passwords', 'user', (int) $user['id'], 'warning', ['minutes' => $minutes], null);
                return ['status' => 'locked', 'user' => $user, 'minutes' => $minutes];
            }
            DB::exec('UPDATE users SET failed_logins = ? WHERE id = ?', [$failed, (int) $user['id']]);
            Audit::log('auth.login_failed', 'Wrong password', 'user', (int) $user['id'], 'warning', ['attempt' => $failed], null);
            return ['status' => 'invalid', 'user' => null, 'minutes' => null];
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            DB::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
            $user = DB::one('SELECT * FROM users WHERE id = ?', [(int) $user['id']]);
        }

        $record(true);
        DB::exec('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?', [(int) $user['id']]);

        if ($user['status'] === 'invited' || $user['email_verified_at'] === null) {
            return ['status' => 'otp', 'user' => $user, 'minutes' => null];
        }
        return ['status' => 'ok', 'user' => $user, 'minutes' => null];
    }

    public static function unlock(int $userId): void
    {
        DB::exec('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$userId]);
        Audit::log('account.unlocked', 'Account unlocked', 'user', $userId);
    }

    /** Returns an error translation key or null when the password is acceptable. */
    public static function passwordProblem(string $password, string $email = ''): ?string
    {
        if (mb_strlen($password) < 8) {
            return 'auth.password_short';
        }
        if (mb_strlen($password) > 200) {
            return 'auth.password_long';
        }
        $lower = mb_strtolower($password);
        $weak = ['password', 'password1', '12345678', '123456789', '1234567890', 'qwertyui', 'qwerty123', 'mutya123', 'iloveyou', '11111111', 'abcdefgh', 'admin123'];
        if (in_array($lower, $weak, true) || ($email !== '' && $lower === mb_strtolower($email))) {
            return 'auth.password_weak';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'auth.password_mix';
        }
        return null;
    }

    public static function setPassword(int $userId, string $password): void
    {
        DB::exec(
            'UPDATE users SET password_hash = ?, password_changed_at = NOW(), failed_logins = 0, locked_until = NULL WHERE id = ?',
            [password_hash($password, PASSWORD_DEFAULT), $userId]
        );
    }

    // -----------------------------------------------------------------
    // Tokens: invite links and OTP codes
    // -----------------------------------------------------------------
    /** Creates an invite link token (previous ones stop working). */
    public static function createInvite(int $userId): string
    {
        $token = random_token(32);
        $hours = max(1, Settings::int('invite_expiry_hours'));
        DB::exec("UPDATE auth_tokens SET used_at = NOW() WHERE user_id = ? AND purpose = 'invite' AND used_at IS NULL", [$userId]);
        DB::insert(
            "INSERT INTO auth_tokens (user_id, purpose, token_hash, expires_at) VALUES (?, 'invite', ?, ?)",
            [$userId, Crypto::hashToken($token), date('Y-m-d H:i:s', time() + $hours * 3600)]
        );
        DB::exec('UPDATE users SET invited_at = NOW() WHERE id = ?', [$userId]);
        return $token;
    }

    /** Finds a valid invite. Returns ['user' => ..., 'token_id' => ...] or a reason string. */
    public static function findInvite(string $token)
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return 'invalid';
        }
        $row = DB::one(
            "SELECT t.id AS token_id, t.expires_at, t.used_at, u.*
             FROM auth_tokens t JOIN users u ON u.id = t.user_id
             WHERE t.purpose = 'invite' AND t.token_hash = ? ORDER BY t.id DESC LIMIT 1",
            [Crypto::hashToken($token)]
        );
        if ($row === null) {
            return 'invalid';
        }
        if ($row['used_at'] !== null) {
            return $row['status'] === 'active' ? 'already_active' : 'used';
        }
        if (strtotime((string) $row['expires_at']) < time()) {
            return 'expired';
        }
        if ($row['status'] !== 'invited') {
            return $row['status'] === 'active' ? 'already_active' : 'blocked';
        }
        return $row;
    }

    public static function useToken(int $tokenId): void
    {
        DB::exec('UPDATE auth_tokens SET used_at = NOW() WHERE id = ?', [$tokenId]);
    }

    /** Seconds left before another OTP can be sent (0 = can send now). */
    public static function otpCooldown(int $userId, string $purpose): int
    {
        $last = DB::value(
            'SELECT created_at FROM auth_tokens WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1',
            [$userId, $purpose]
        );
        if ($last === null) {
            return 0;
        }
        $wait = max(0, Settings::int('otp_resend_seconds')) - (time() - strtotime((string) $last));
        return max(0, $wait);
    }

    /** Creates a new 6-digit code (older codes stop working). Returns the code. */
    public static function issueOtp(int $userId, string $purpose): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $minutes = max(1, Settings::int('otp_minutes'));
        DB::exec('UPDATE auth_tokens SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL', [$userId, $purpose]);
        DB::insert(
            'INSERT INTO auth_tokens (user_id, purpose, token_hash, expires_at) VALUES (?, ?, ?, ?)',
            [$userId, $purpose, Crypto::hashToken($userId . ':' . $code), date('Y-m-d H:i:s', time() + $minutes * 60)]
        );
        return $code;
    }

    /**
     * Checks a code. Returns ok | wrong | expired | too_many | none, and
     * 'left' = attempts left after a wrong code.
     */
    public static function verifyOtp(int $userId, string $purpose, string $code): array
    {
        $row = DB::one(
            'SELECT * FROM auth_tokens WHERE user_id = ? AND purpose = ? AND used_at IS NULL ORDER BY id DESC LIMIT 1',
            [$userId, $purpose]
        );
        if ($row === null) {
            return ['status' => 'none', 'left' => 0];
        }
        $max = max(1, Settings::int('otp_max_attempts'));
        if (strtotime((string) $row['expires_at']) < time()) {
            return ['status' => 'expired', 'left' => 0];
        }
        if ((int) $row['attempts'] >= $max) {
            return ['status' => 'too_many', 'left' => 0];
        }
        $code = preg_replace('/\D+/', '', $code) ?? '';
        if (strlen($code) === 6 && hash_equals((string) $row['token_hash'], Crypto::hashToken($userId . ':' . $code))) {
            self::useToken((int) $row['id']);
            return ['status' => 'ok', 'left' => $max];
        }
        $attempts = (int) $row['attempts'] + 1;
        DB::exec('UPDATE auth_tokens SET attempts = ? WHERE id = ?', [$attempts, (int) $row['id']]);
        if ($attempts >= $max) {
            self::useToken((int) $row['id']);
            Audit::log('auth.otp_blocked', 'Too many wrong codes', 'user', $userId, 'warning', ['purpose' => $purpose], null);
            return ['status' => 'too_many', 'left' => 0];
        }
        return ['status' => 'wrong', 'left' => $max - $attempts];
    }

    /**
     * Creates a 6-digit code and emails it.
     * $purpose: activation_otp (first sign-in) or reset_otp (forgot password).
     */
    public static function sendCode(array $user, string $purpose): bool
    {
        $purpose = $purpose === 'reset_otp' ? 'reset_otp' : 'activation_otp';
        $code = self::issueOtp((int) $user['id'], $purpose);
        $prefix = $purpose === 'reset_otp' ? 'email.reset_otp.' : 'email.otp.';
        $sent = Mailer::toUser(
            $user,
            $prefix . 'subject',
            $prefix . 'heading',
            [$prefix . 'line1', $prefix . 'line2'],
            ['minutes' => max(1, Settings::int('otp_minutes'))],
            null,
            null,
            $purpose === 'reset_otp' ? 'recovery' : 'registration',
            null,
            null,
            $code
        );
        Audit::log(
            $purpose === 'reset_otp' ? 'auth.reset_code_sent' : 'account.otp_sent',
            $purpose === 'reset_otp' ? 'Password reset code sent' : 'Sign-in code sent',
            'user',
            (int) $user['id'],
            $sent ? 'ok' : 'warning',
            $sent ? [] : ['email' => 'not delivered'],
            (int) $user['id']
        );
        return $sent;
    }

    /** Short-lived token that lets the user set a new password after the reset OTP. */
    public static function createResetSession(int $userId): string
    {
        $token = random_token(24);
        DB::exec("UPDATE auth_tokens SET used_at = NOW() WHERE user_id = ? AND purpose = 'reset_session' AND used_at IS NULL", [$userId]);
        DB::insert(
            "INSERT INTO auth_tokens (user_id, purpose, token_hash, expires_at) VALUES (?, 'reset_session', ?, ?)",
            [$userId, Crypto::hashToken($token), date('Y-m-d H:i:s', time() + 15 * 60)]
        );
        return $token;
    }

    public static function findResetSession(int $userId, string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        return DB::one(
            "SELECT * FROM auth_tokens WHERE user_id = ? AND purpose = 'reset_session' AND token_hash = ? AND used_at IS NULL AND expires_at > NOW()",
            [$userId, Crypto::hashToken($token)]
        );
    }
}

// ---------------------------------------------------------------------
// Page guards
// ---------------------------------------------------------------------

/** Requires a signed-in user and returns it. */
function require_login(): array
{
    $state = Auth::touch();
    $user = $state === 'ok' ? Auth::user() : null;
    if ($user === null) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !empty($_SERVER['REQUEST_URI'])) {
            $_SESSION['intended'] = (string) $_SERVER['REQUEST_URI'];
        }
        redirect('auth/login.php', $state === 'idle' ? ['idle' => 1] : []);
    }
    I18n::setLang((string) $user['language']);
    return $user;
}

/** Requires one of the roles. */
function require_role(string ...$roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        abort(403);
    }
    return $user;
}

/** Requires a person who is on payroll (Admin, Finance or Employee with an employee profile). */
function require_staff(): array
{
    $user = require_login();
    if (!Auth::isStaff($user)) {
        abort(403);
    }
    return $user;
}
