<?php
declare(strict_types=1);

/**
 * English / Tagalog translations.
 * Dictionaries live in lang/en/*.php and lang/tl/*.php (flat key => text).
 * The language comes from the signed-in user, or a cookie before sign-in.
 */
final class I18n
{
    public const LANGS = ['en', 'tl'];

    private static string $lang = 'en';
    private static array $dict = [];
    private static bool $ready = false;

    public static function boot(): void
    {
        $lang = 'en';
        if (!IS_CLI) {
            $cookie = $_COOKIE['mutya_lang'] ?? '';
            if (is_string($cookie) && in_array($cookie, self::LANGS, true)) {
                $lang = $cookie;
            }
            if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['lang']) && in_array($_SESSION['lang'], self::LANGS, true)) {
                $lang = $_SESSION['lang'];
            }
        }
        self::setLang($lang);
        self::$ready = true;
    }

    public static function ready(): bool
    {
        return self::$ready;
    }

    public static function setLang(string $lang): void
    {
        self::$lang = in_array($lang, self::LANGS, true) ? $lang : 'en';
    }

    public static function lang(): string
    {
        return self::$lang;
    }

    /** A supported language code ('en' when the value is missing or unknown). */
    public static function pick($lang): string
    {
        return (is_string($lang) && in_array($lang, self::LANGS, true)) ? $lang : 'en';
    }

    /** Loads (and caches) every dictionary file of a language. */
    public static function dictionary(string $lang): array
    {
        if (!isset(self::$dict[$lang])) {
            $merged = [];
            $dir = APP_ROOT . '/lang/' . $lang;
            if (is_dir($dir)) {
                $files = glob($dir . '/*.php') ?: [];
                sort($files);
                foreach ($files as $file) {
                    $part = require $file;
                    if (is_array($part)) {
                        $merged = array_merge($merged, $part);
                    }
                }
            }
            self::$dict[$lang] = $merged;
        }
        return self::$dict[$lang];
    }

    /** Translate in a given language (used for emails and PDFs of other users). */
    public static function translate(string $key, array $params = [], ?string $lang = null): string
    {
        $lang = $lang ?? self::$lang;
        $dict = self::dictionary($lang);
        $text = $dict[$key] ?? null;
        if ($text === null && $lang !== 'en') {
            $text = self::dictionary('en')[$key] ?? null;
        }
        if ($text === null) {
            app_log('i18n', 'Missing translation key: ' . $key);
            $text = $key;
        }
        if ($params) {
            $replace = [];
            foreach ($params as $name => $value) {
                $replace['{' . $name . '}'] = (string) $value;
            }
            $text = strtr($text, $replace);
        }
        return $text;
    }

    public static function has(string $key): bool
    {
        return isset(self::dictionary('en')[$key]);
    }
}

/** Translate a key into the current language. */
function t(string $key, array $params = []): string
{
    return I18n::translate($key, $params);
}

/** Translate when the key exists, otherwise use the given text (no warning logged). */
function t_opt(string $key, string $fallback, array $params = []): string
{
    return I18n::has($key) ? I18n::translate($key, $params) : $fallback;
}

/** Translate into a specific language. */
function tl(string $lang, string $key, array $params = []): string
{
    return I18n::translate($key, $params, $lang);
}
