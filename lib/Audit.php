<?php
declare(strict_types=1);

/**
 * Activity / audit log. Every meaningful event is written here.
 * The same table feeds the audit log pages and each user's activity feed.
 */
final class Audit
{
    /** Who is acting when there is no signed-in user: system, scheduler or device. */
    private static string $context = 'system';

    /** Event prefixes each role may see in the audit log page. */
    public const ROLE_SCOPES = [
        'owner'   => null, // everything
        'admin'   => ['account', 'auth', 'attendance', 'device', 'leave', 'schedule', 'holiday', 'announcement', 'cash_advance'],
        'finance' => ['payroll', 'cash_advance', 'rates'],
    ];

    public static function setContext(string $context): void
    {
        self::$context = in_array($context, ['system', 'scheduler', 'device'], true) ? $context : 'system';
    }

    public static function log(
        string $event,
        string $message,
        ?string $subjectType = null,
        ?int $subjectId = null,
        string $result = 'ok',
        array $meta = [],
        ?int $actorId = null
    ): void {
        $actorType = self::$context;
        if ($actorId === null && class_exists('Auth', false) && Auth::check()) {
            $actorId = Auth::id();
        }
        if ($actorId !== null) {
            $actorType = 'user';
        }
        if (!in_array($result, ['ok', 'warning', 'failed'], true)) {
            $result = 'ok';
        }
        DB::insert(
            'INSERT INTO activity_logs (actor_type, actor_id, event, subject_type, subject_id, result, message, meta, ip)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $actorType,
                $actorId,
                substr($event, 0, 60),
                $subjectType,
                $subjectId,
                $result,
                mb_substr($message, 0, 500),
                $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                IS_CLI ? null : client_ip(),
            ]
        );
    }

    public static function warning(string $event, string $message, ?string $subjectType = null, ?int $subjectId = null, array $meta = []): void
    {
        self::log($event, $message, $subjectType, $subjectId, 'warning', $meta);
    }

    /** SQL condition limiting the events a role can see. Returns [sql, params]. */
    public static function scopeFor(string $role): array
    {
        $scope = self::ROLE_SCOPES[$role] ?? [];
        if ($scope === null) {
            return ['1 = 1', []];
        }
        if (!$scope) {
            return ['1 = 0', []];
        }
        $parts = [];
        $params = [];
        foreach ($scope as $prefix) {
            $parts[] = 'event LIKE ?';
            $params[] = $prefix . '.%';
        }
        return ['(' . implode(' OR ', $parts) . ')', $params];
    }
}
