<?php
/**
 * Loaded at the top of every page, API endpoint, cron job and tool.
 * Sets up environment, errors, database, session, security headers,
 * language and CSRF protection.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('STORAGE', APP_ROOT . DIRECTORY_SEPARATOR . 'storage');
define('IS_CLI', PHP_SAPI === 'cli');

require_once APP_ROOT . '/config/env.php';
require_once __DIR__ . '/helpers.php';

date_default_timezone_set('Asia/Manila');
mb_internal_encoding('UTF-8');

// ---------------------------------------------------------------------
// Errors: every warning becomes an exception, details go to the log file.
// ---------------------------------------------------------------------
define('APP_DEBUG', env('APP_DEBUG', '0') === '1');
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
    if (!(error_reporting() & $severity)) {
        return false; // silenced with @
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $e): void {
    $ref = strtoupper(bin2hex(random_bytes(4)));
    app_log('error', '[' . $ref . '] ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
    if (IS_CLI) {
        fwrite(STDERR, 'Error [' . $ref . ']: ' . $e->getMessage() . PHP_EOL);
        if (APP_DEBUG) {
            fwrite(STDERR, $e->getTraceAsString() . PHP_EOL);
        }
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    render_error_page(500, $ref, APP_DEBUG ? $e : null);
    exit;
});

// ---------------------------------------------------------------------
// Class autoloader for lib/
// ---------------------------------------------------------------------
spl_autoload_register(static function (string $class): void {
    $file = APP_ROOT . '/lib/' . str_replace(['\\', '..'], ['/', ''], $class) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

require_once APP_ROOT . '/lib/I18n.php';
require_once APP_ROOT . '/lib/Auth.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/forms.php';

// ---------------------------------------------------------------------
// Web requests: session, headers, CSRF, language
// ---------------------------------------------------------------------
if (!IS_CLI) {
    $https = is_https();

    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (!defined('NO_CSP')) {
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com; font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com; img-src 'self' data: blob:; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
    }
    if ($https) {
        header('Strict-Transport-Security: max-age=31536000');
    }

    if (!defined('NO_SESSION')) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', '28800');
        session_name('MUTYA_SID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => base_path() . '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !defined('NO_CSRF')) {
        Csrf::verifyRequest();
    }
}

I18n::boot();
