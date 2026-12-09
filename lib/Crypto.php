<?php
declare(strict_types=1);

/**
 * AES-256-GCM encryption for sensitive numbers (SSS, TIN, bank account...).
 * The key is APP_KEY in .env (base64, 32 bytes). tools/create-owner.php
 * creates it when it is missing.
 */
final class Crypto
{
    private const PREFIX = 'v1:';

    private static function key(): string
    {
        $raw = (string) env('APP_KEY', '');
        if (str_starts_with($raw, 'base64:')) {
            $raw = substr($raw, 7);
        }
        $key = base64_decode($raw, true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('APP_KEY is missing or invalid in .env. Run tools/create-owner.php (or tools/generate-key.php) to create it.');
        }
        return $key;
    }

    public static function available(): bool
    {
        try {
            self::key();
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '') {
            return null;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed.');
        }
        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(?string $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }
        if (!str_starts_with($stored, self::PREFIX)) {
            return null;
        }
        $bin = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($bin === false || strlen($bin) < 29) {
            return null;
        }
        $iv = substr($bin, 0, 12);
        $tag = substr($bin, 12, 16);
        $cipher = substr($bin, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? null : $plain;
    }

    /** Keyed hash for OTP codes and tokens (never stored in plain text). */
    public static function hashToken(string $token): string
    {
        $secret = (string) env('APP_KEY', 'mutya-fallback-secret');
        return hash_hmac('sha256', $token, $secret);
    }

    public static function last4(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            $digits = preg_replace('/\s+/', '', $value) ?? '';
        }
        return $digits === '' ? null : substr($digits, -4);
    }

    public static function newKey(): string
    {
        return 'base64:' . base64_encode(random_bytes(32));
    }
}
