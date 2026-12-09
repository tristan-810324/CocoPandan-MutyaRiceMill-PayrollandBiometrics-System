<?php
/**
 * Small global helpers used by every page.
 */
declare(strict_types=1);

// ---------------------------------------------------------------------
// Environment and logging
// ---------------------------------------------------------------------
function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    if ($value === false) {
        return $default;
    }
    $value = trim($value);
    if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
        $value = substr($value, 1, -1);
    }
    return $value === '' ? $default : $value;
}

function app_log(string $channel, string $message): void
{
    $dir = STORAGE . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $line = '[' . date('Y-m-d H:i:s') . '] ' . strtoupper($channel) . ': ' . $message . PHP_EOL;
    @file_put_contents($dir . '/app-' . date('Y-m') . '.log', $line, FILE_APPEND | LOCK_EX);
}

function render_error_page(int $code, string $ref = '', ?Throwable $e = null): void
{
    $titles = [
        403 => ['Access denied', 'You do not have permission to open this page.'],
        404 => ['Page not found', 'The page you are looking for does not exist or was moved.'],
        419 => ['Page expired', 'Your form expired for security reasons. Go back, refresh the page and try again.'],
        500 => ['Something went wrong', 'An unexpected error happened. Please try again. If it keeps happening, give this code to the Admin.'],
    ];
    [$title, $text] = $titles[$code] ?? $titles[500];
    if (class_exists('I18n', false) && I18n::ready()) {
        $title = t('error.' . $code . '.title');
        $text = t('error.' . $code . '.text');
    }
    $home = function_exists('base_path') ? base_path() . '/' : '/';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . '</title>';
    echo '<style>body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#f4f7f5;color:#0f172a;display:grid;place-items:center;min-height:100vh;padding:24px}';
    echo '.box{max-width:460px;background:#fff;border:1px solid #e2e8f0;border-radius:20px;padding:32px;box-shadow:0 20px 50px -30px rgba(2,44,34,.35)}';
    echo 'h1{margin:0 0 8px;font-size:22px}p{margin:0 0 16px;color:#475569;line-height:1.6}code{background:#f1f5f9;padding:2px 6px;border-radius:6px}';
    echo 'a{display:inline-block;background:#065f46;color:#fff;text-decoration:none;padding:10px 16px;border-radius:10px;font-weight:600}pre{white-space:pre-wrap;font-size:12px;background:#0f172a;color:#e2e8f0;padding:12px;border-radius:10px;overflow:auto;max-height:320px}</style></head><body><div class="box">';
    echo '<p style="font-weight:700;color:#047857;margin-bottom:6px">' . $code . '</p><h1>' . e($title) . '</h1><p>' . e($text) . '</p>';
    if ($ref !== '') {
        echo '<p>Ref: <code>' . e($ref) . '</code></p>';
    }
    if ($e !== null) {
        echo '<pre>' . e(get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() . "\n\n" . $e->getTraceAsString()) . '</pre>';
    }
    echo '<a href="' . e($home) . '">Home</a></div></body></html>';
}

function abort(int $code): void
{
    if (!headers_sent()) {
        http_response_code($code);
    }
    render_error_page($code);
    exit;
}

// ---------------------------------------------------------------------
// URLs
// ---------------------------------------------------------------------
function is_https(): bool
{
    if (IS_CLI) {
        return str_starts_with((string) env('APP_URL', ''), 'https://');
    }
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/**
 * URL path of the project root, without a trailing slash ('' when the
 * project is the web root). Works for Apache sub-folders and php -S.
 */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    if (IS_CLI) {
        $url = (string) env('APP_URL', 'http://localhost/PhpProjects/mutyahaha');
        $base = rtrim((string) parse_url($url, PHP_URL_PATH), '/');
        return $base;
    }
    $scriptFile = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: '';
    $root = realpath(APP_ROOT) ?: APP_ROOT;
    $scriptUrl = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($scriptFile !== '' && stripos($scriptFile, $root) === 0) {
        $relative = str_replace('\\', '/', substr($scriptFile, strlen($root)));
        if ($relative !== '' && substr($scriptUrl, -strlen($relative)) === $relative) {
            $base = rtrim(substr($scriptUrl, 0, strlen($scriptUrl) - strlen($relative)), '/');
            return $base;
        }
    }
    $base = '';
    return $base;
}

/** Absolute URL of the app (used in emails). */
function app_url(string $path = '', array $query = []): string
{
    $configured = env('APP_URL');
    if ($configured !== null) {
        $origin = rtrim($configured, '/');
    } elseif (!IS_CLI && !empty($_SERVER['HTTP_HOST'])) {
        $origin = (is_https() ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . base_path();
    } else {
        $origin = 'http://localhost/PhpProjects/mutyahaha';
    }
    $url = $origin . '/' . ltrim($path, '/');
    if ($query) {
        $url .= '?' . http_build_query($query);
    }
    return $url;
}

function url(string $path = '', array $query = []): string
{
    $url = base_path() . '/' . ltrim($path, '/');
    if ($query) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }
    return $url;
}

function asset(string $path): string
{
    $file = APP_ROOT . '/' . ltrim($path, '/');
    $version = is_file($file) ? (string) filemtime($file) : '1';
    return url($path, ['v' => $version]);
}

function redirect(string $path, array $query = []): void
{
    $target = preg_match('~^https?://~', $path) ? $path : url($path, $query);
    header('Location: ' . $target, true, 303);
    exit;
}

/** Redirect back to the page the request came from (same site only). */
function redirect_back(string $fallback): void
{
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($ref !== '' && $host !== '' && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
        header('Location: ' . $ref, true, 303);
        exit;
    }
    redirect($fallback);
}

function current_path(): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    return (string) parse_url($uri, PHP_URL_PATH);
}

function current_url_with(array $changes): string
{
    $query = $_GET;
    foreach ($changes as $k => $v) {
        if ($v === null) {
            unset($query[$k]);
        } else {
            $query[$k] = $v;
        }
    }
    $path = current_path();
    return $path . ($query ? '?' . http_build_query($query) : '');
}

// ---------------------------------------------------------------------
// Output and input
// ---------------------------------------------------------------------
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_post(): bool
{
    return !IS_CLI && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Trimmed string from POST. */
function input(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/** Trimmed string from the query string. */
function query(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function query_int(string $key, int $default = 0): int
{
    $value = $_GET[$key] ?? null;
    return (is_string($value) && preg_match('/^\d{1,10}$/', $value)) ? (int) $value : $default;
}

function input_int(string $key, int $default = 0): int
{
    $value = $_POST[$key] ?? null;
    return (is_string($value) && preg_match('/^-?\d{1,10}$/', trim($value))) ? (int) trim($value) : $default;
}

/** Array of ints from POST (checkbox lists). */
function input_ints(string $key): array
{
    $values = $_POST[$key] ?? [];
    if (!is_array($values)) {
        return [];
    }
    $out = [];
    foreach ($values as $v) {
        if (is_string($v) && preg_match('/^\d{1,10}$/', $v)) {
            $out[] = (int) $v;
        }
    }
    return array_values(array_unique($out));
}

/** Decimal number from POST, or null when empty/invalid. */
function input_decimal(string $key): ?float
{
    $raw = str_replace([',', '₱', ' '], '', input($key));
    if ($raw === '' || !preg_match('/^-?\d+(\.\d{1,2})?$/', $raw)) {
        return null;
    }
    return (float) $raw;
}

/** Keep submitted values so forms can be re-filled after a validation error. */
function old(string $key, $default = ''): string
{
    if (isset($_POST[$key]) && is_string($_POST[$key])) {
        return $_POST[$key];
    }
    return (string) ($default ?? '');
}

// ---------------------------------------------------------------------
// Flash messages
// ---------------------------------------------------------------------
function flash(string $type, string $message): void
{
    if (IS_CLI || session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return [];
    }
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $messages;
}

// ---------------------------------------------------------------------
// Dates, numbers
// ---------------------------------------------------------------------
function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function valid_date(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $value));
    return checkdate($m, $d, $y) && $y >= 2000 && $y <= 2100;
}

function valid_time(string $value): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value);
}

function add_days(string $date, int $days): string
{
    return date('Y-m-d', strtotime($date . ' ' . ($days >= 0 ? '+' : '') . $days . ' days'));
}

function add_minutes(string $datetime, int $minutes): string
{
    return date('Y-m-d H:i:s', strtotime($datetime) + $minutes * 60);
}

function minutes_between(string $from, string $to): int
{
    return (int) floor((strtotime($to) - strtotime($from)) / 60);
}

/** Inclusive list of dates. */
function date_range(string $from, string $to): array
{
    $out = [];
    $current = $from;
    $guard = 0;
    while ($current <= $to && $guard < 1000) {
        $out[] = $current;
        $current = add_days($current, 1);
        $guard++;
    }
    return $out;
}

function fmt_date(?string $value, string $format = 'M j, Y'): string
{
    if ($value === null || $value === '' || str_starts_with($value, '0000')) {
        return '—';
    }
    return date($format, strtotime($value));
}

function fmt_time(?string $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    return date('g:i A', strtotime($value));
}

function fmt_datetime(?string $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    return date('M j, Y g:i A', strtotime($value));
}

function money($amount, bool $symbol = true): string
{
    $value = round((float) $amount, 2);
    $text = number_format(abs($value), 2);
    $sign = $value < 0 ? '−' : '';
    return $sign . ($symbol ? '₱' : '') . $text;
}

function num($value, int $decimals = 2): string
{
    $v = round((float) $value, $decimals);
    $text = number_format($v, $decimals);
    if ($decimals > 0 && str_contains($text, '.')) {
        $text = rtrim(rtrim($text, '0'), '.');
    }
    return $text;
}

function minutes_label(int $minutes): string
{
    if ($minutes <= 0) {
        return '0m';
    }
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    if ($h === 0) {
        return $m . 'm';
    }
    return $h . 'h' . ($m > 0 ? ' ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . 'm' : '');
}

function time_ago(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return t('common.never');
    }
    $diff = time() - strtotime($datetime);
    if ($diff < 60) {
        return t('time.just_now');
    }
    if ($diff < 3600) {
        return t('time.minutes_ago', ['n' => (int) floor($diff / 60)]);
    }
    if ($diff < 86400) {
        return t('time.hours_ago', ['n' => (int) floor($diff / 3600)]);
    }
    if ($diff < 86400 * 7) {
        return t('time.days_ago', ['n' => (int) floor($diff / 86400)]);
    }
    return fmt_date($datetime);
}

function round_money(float $value): float
{
    return round($value + 0.0, 2);
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = $parts[0] ?? '';
    $last = count($parts) > 1 ? $parts[count($parts) - 1] : '';
    return mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}

function json_out($data, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function client_ip(): string
{
    return IS_CLI ? 'cli' : substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

function random_token(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

function mask_last4(?string $last4): string
{
    return ($last4 === null || $last4 === '') ? '—' : '•••• ' . $last4;
}
