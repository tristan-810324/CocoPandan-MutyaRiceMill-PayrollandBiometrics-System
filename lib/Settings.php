<?php
declare(strict_types=1);

/**
 * Key/value settings stored in the `settings` table.
 * Values are cached for the request.
 */
final class Settings
{
    private static ?array $cache = null;

    /** Defaults used when a key is missing from the table. */
    private const DEFAULTS = [
        'company_name' => 'Mutya Rice Mill',
        'company_address' => '',
        'company_phone' => '',
        'company_email' => '',
        'company_tin' => '',
        'company_rdo' => '',
        'company_sss_no' => '',
        'company_philhealth_no' => '',
        'company_pagibig_no' => '',
        'company_logo' => 'public/assets/img/logo.png',
        'grace_minutes' => '5',
        'ot_threshold_minutes' => '15',
        'missing_close_hours' => '2',
        'correction_window_hours' => '24',
        'device_heartbeat_minutes' => '2',
        'device_idle_minutes' => '30',
        'device_down_alert_hours' => '24',
        'duplicate_punch_minutes' => '2',
        'tardy_limit' => '3',
        'leave_owner_threshold_days' => '3',
        'replacement_reply_hours' => '12',
        'invite_expiry_hours' => '24',
        'otp_minutes' => '10',
        'otp_max_attempts' => '5',
        'otp_resend_seconds' => '60',
        'lockout_attempts' => '5',
        'lockout_minutes' => '15',
        'ip_rate_limit' => '30',
        'session_minutes' => '30',
        'probation_months' => '6',
        'salary_daily_cap' => '1000',
        'hours_per_day' => '8',
        'ot_rate' => '1.25',
        'ot_premium_rest_holiday' => '1.30',
        'night_diff_rate' => '0.10',
        'night_start' => '22:00',
        'night_end' => '06:00',
        'rest_day_rate' => '1.30',
        'special_holiday_rate' => '1.30',
        'regular_holiday_rate' => '2.00',
        'special_rest_rate' => '1.50',
        'regular_rest_rate' => '2.60',
        'holiday_unworked_rule' => 'prior_day',
        'high_net_ratio' => '1.5',
        'daily_report_time' => '06:00',
        'employee_code_prefix' => 'MRM-',
        'employee_code_next' => '1',
        'log_retention_days' => '1095',
        'backup_keep_days' => '30',
        'bridge_key_hash' => '',
        'rates_verified_at' => '',
    ];

    public static function all(): array
    {
        if (self::$cache === null) {
            $rows = DB::all('SELECT setting_key, setting_value FROM settings');
            $values = self::DEFAULTS;
            foreach ($rows as $row) {
                $values[$row['setting_key']] = (string) $row['setting_value'];
            }
            self::$cache = $values;
        }
        return self::$cache;
    }

    public static function get(string $key, string $default = ''): string
    {
        $all = self::all();
        return array_key_exists($key, $all) ? (string) $all[$key] : $default;
    }

    public static function int(string $key): int
    {
        return (int) self::get($key, '0');
    }

    public static function float(string $key): float
    {
        return (float) self::get($key, '0');
    }

    /** Saves a value. Logs the change with the old and new value. */
    public static function set(string $key, string $value, ?int $userId = null, bool $log = true): void
    {
        $old = self::get($key, '');
        DB::exec(
            'INSERT INTO settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)',
            [$key, $value, $userId]
        );
        self::$cache = null;
        if ($log && $old !== $value) {
            $secret = in_array($key, ['bridge_key_hash'], true);
            Audit::log('settings.changed', 'Setting "' . $key . '" changed', 'setting', null, 'ok', [
                'key' => $key,
                'old' => $secret ? '(hidden)' : $old,
                'new' => $secret ? '(hidden)' : $value,
            ]);
        }
    }

    public static function forget(): void
    {
        self::$cache = null;
    }
}
