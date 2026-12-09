<?php
declare(strict_types=1);

/**
 * In-app notifications (bell icon). Text is stored as a translation key
 * and parameters, so each user reads it in the language they picked.
 */
final class Notify
{
    public static function user(int $userId, string $key, array $params = [], ?string $link = null): void
    {
        DB::insert(
            'INSERT INTO notifications (user_id, message_key, params, link) VALUES (?, ?, ?, ?)',
            [$userId, $key, $params ? json_encode($params, JSON_UNESCAPED_UNICODE) : null, $link]
        );
    }

    /** Notifies every active user with one of the roles. Skips $exceptUserId. */
    public static function roles(array $roles, string $key, array $params = [], ?string $link = null, ?int $exceptUserId = null): void
    {
        if (!$roles) {
            return;
        }
        $ids = DB::column(
            "SELECT id FROM users WHERE status = 'active' AND role IN (" . DB::placeholders(count($roles)) . ')',
            $roles
        );
        foreach ($ids as $id) {
            if ($exceptUserId !== null && (int) $id === $exceptUserId) {
                continue;
            }
            self::user((int) $id, $key, $params, $link);
        }
    }

    public static function unreadCount(int $userId): int
    {
        return (int) DB::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]);
    }

    public static function latest(int $userId, int $limit = 8): array
    {
        return DB::all(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)),
            [$userId]
        );
    }

    /** Renders the text of a notification row in the current language. */
    public static function text(array $row): string
    {
        $params = [];
        if (!empty($row['params'])) {
            $decoded = json_decode((string) $row['params'], true);
            if (is_array($decoded)) {
                $params = $decoded;
            }
        }
        return t('notify.' . $row['message_key'], self::params($params));
    }

    /**
     * Prepares parameters for display in the current language:
     * - "x_t" => translation key  becomes "x" => translated text
     * - "x_en" / "x_tl" pairs    become "x" => text in the current language
     * - dates (YYYY-MM-DD)        are shown in a friendly format
     */
    public static function params(array $params): array
    {
        $lang = I18n::lang();
        foreach ($params as $k => $v) {
            $k = (string) $k;
            if (substr($k, -2) === '_t' && is_string($v)) {
                $params[substr($k, 0, -2)] = t($v);
            } elseif (substr($k, -3) === '_en' && array_key_exists(substr($k, 0, -3) . '_tl', $params)) {
                $base = substr($k, 0, -3);
                $params[$base] = $lang === 'tl' && (string) $params[$base . '_tl'] !== '' ? $params[$base . '_tl'] : $v;
            } elseif (is_string($v) && valid_date($v)) {
                $params[$k] = fmt_date($v);
            }
        }
        return $params;
    }

    /** Emails of all active users with a role (for critical alerts). */
    public static function emailRoles(array $roles, string $subjectKey, string $headingKey, array $lineKeys, array $params = [], ?string $link = null): void
    {
        if (!$roles) {
            return;
        }
        $users = DB::all(
            "SELECT id, email, full_name, language FROM users WHERE status = 'active' AND role IN (" . DB::placeholders(count($roles)) . ')',
            $roles
        );
        foreach ($users as $user) {
            Mailer::toUser($user, $subjectKey, $headingKey, $lineKeys, $params, $link ? 'email.open_portal' : null, $link ? app_url($link) : null);
        }
    }
}
