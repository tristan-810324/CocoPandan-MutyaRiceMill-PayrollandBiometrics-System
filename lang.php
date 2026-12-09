<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// EN / TL toggle. Saved on the account when signed in, otherwise in a cookie.
if (!is_post()) {
    redirect('index.php');
}
$lang = I18n::pick(input('lang'));
$_SESSION['lang'] = $lang;
setcookie('mutya_lang', $lang, [
    'expires' => time() + 365 * 86400,
    'path' => base_path() . '/',
    'secure' => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
$user = Auth::user();
if ($user !== null && $user['language'] !== $lang) {
    DB::exec('UPDATE users SET language = ? WHERE id = ?', [$lang, (int) $user['id']]);
}
$back = safe_return_path(input('return'));
if ($back === null) {
    // Sign-in pages are allowed as a return target too
    $raw = input('return');
    $base = base_path() . '/auth/';
    $path = (string) parse_url($raw, PHP_URL_PATH);
    if ($path !== '' && str_starts_with($path, $base) && !str_contains($path, '..') && !preg_match('~^[a-z]+:~i', $raw) && !str_starts_with($raw, '//')) {
        $query = (string) parse_url($raw, PHP_URL_QUERY);
        $back = $path . ($query !== '' ? '?' . $query : '');
    }
}
if ($back !== null) {
    header('Location: ' . $back, true, 303);
    exit;
}
redirect($user !== null ? Auth::homeFor($user['role']) : 'auth/login.php');
