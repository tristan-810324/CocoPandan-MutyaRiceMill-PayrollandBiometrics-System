<?php
declare(strict_types=1);

/**
 * Biometric devices: heartbeats from the bridge, "device down" reports
 * and alerts.
 */
final class Devices
{
    /** online | offline | down | never */
    public static function status(array $device): string
    {
        if ((int) $device['is_down'] === 1) {
            return 'down';
        }
        if ($device['last_heartbeat_at'] === null && $device['last_punch_at'] === null) {
            return 'never';
        }
        $limit = max(1, Settings::int('device_heartbeat_minutes')) * 60;
        if ($device['last_heartbeat_at'] !== null && strtotime((string) $device['last_heartbeat_at']) >= time() - $limit) {
            return 'online';
        }
        return 'offline';
    }

    /** Heartbeat reported by the bridge. Returns false for an unknown device. */
    public static function heartbeat(string $serial, ?string $lastSeen, int $failedReads = 0): bool
    {
        $device = DB::one('SELECT id FROM devices WHERE serial_no = ?', [mb_substr(trim($serial), 0, 60)]);
        if ($device === null) {
            return false;
        }
        $ts = $lastSeen !== null ? strtotime($lastSeen) : time();
        if ($ts === false || $ts > time() + 300) {
            $ts = time();
        }
        $seen = date('Y-m-d H:i:s', min($ts, time()));
        DB::exec(
            'UPDATE devices SET last_heartbeat_at = GREATEST(COALESCE(last_heartbeat_at, ?), ?) WHERE id = ?',
            [$seen, $seen, (int) $device['id']]
        );
        $slotTs = intdiv(strtotime($seen), 600) * 600;
        DB::exec(
            'INSERT INTO device_heartbeats (device_id, slot_start, failed_reads) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE failed_reads = LEAST(65535, failed_reads + VALUES(failed_reads))',
            [(int) $device['id'], date('Y-m-d H:i:s', $slotTs), max(0, min(1000, $failedReads))]
        );
        return true;
    }

    /** Admin presses "Device down". */
    public static function markDown(int $userId, int $deviceId, string $note): ?string
    {
        $device = DB::one('SELECT * FROM devices WHERE id = ?', [$deviceId]);
        if ($device === null) {
            return 'common.err_not_found';
        }
        if ((int) $device['is_down'] === 1) {
            return 'devices.err_already_down';
        }
        DB::exec('UPDATE devices SET is_down = 1, down_reported_at = NOW(), down_reported_by = ?, down_alert_sent_at = NULL WHERE id = ?', [$userId, $deviceId]);
        Audit::log('device.down', 'Device "' . $device['name'] . '" reported down', 'device', $deviceId, 'warning', ['note' => $note]);
        Notify::roles(['owner', 'admin'], 'device_down', ['device' => $device['name']], 'admin/devices.php', $userId);
        return null;
    }

    /** Clears a down report (automatically on a successful punch, or by the Admin). */
    public static function clearDown(int $deviceId, bool $automatic): void
    {
        $device = DB::one('SELECT * FROM devices WHERE id = ?', [$deviceId]);
        if ($device === null || (int) $device['is_down'] !== 1) {
            return;
        }
        DB::exec('UPDATE devices SET is_down = 0, down_alert_sent_at = NULL WHERE id = ?', [$deviceId]);
        Audit::log('device.recovered', 'Device "' . $device['name'] . '" works again' . ($automatic ? ' (successful punch)' : ''), 'device', $deviceId);
        Notify::roles(['owner', 'admin'], 'device_recovered', ['device' => $device['name']], 'admin/devices.php');
    }

    /** Cron: alert Owner and Admin when a device is down (or silent) for too long. */
    public static function alerts(): int
    {
        $hours = max(1, Settings::int('device_down_alert_hours'));
        $limit = date('Y-m-d H:i:s', time() - $hours * 3600);
        $rows = DB::all(
            'SELECT * FROM devices WHERE is_active = 1 AND down_alert_sent_at IS NULL
             AND ((is_down = 1 AND down_reported_at <= ?) OR (is_down = 0 AND last_heartbeat_at IS NOT NULL AND last_heartbeat_at <= ?))',
            [$limit, $limit]
        );
        foreach ($rows as $d) {
            DB::exec('UPDATE devices SET down_alert_sent_at = NOW() WHERE id = ?', [(int) $d['id']]);
            $key = (int) $d['is_down'] === 1 ? 'device_down_long' : 'device_silent_long';
            Audit::log('device.alert', 'Device "' . $d['name'] . '" needs attention for over ' . $hours . ' hours', 'device', (int) $d['id'], 'warning');
            Notify::roles(['owner', 'admin'], $key, ['device' => $d['name'], 'hours' => $hours], 'admin/devices.php');
            Notify::emailRoles(['owner', 'admin'], 'email.device_alert_subject', 'email.device_alert_heading', ['email.' . $key . '_line'], ['device' => $d['name'], 'hours' => $hours], 'admin/devices.php');
        }
        // Reset the alert of devices that send heartbeats again
        DB::exec(
            'UPDATE devices SET down_alert_sent_at = NULL WHERE is_down = 0 AND down_alert_sent_at IS NOT NULL AND last_heartbeat_at > down_alert_sent_at'
        );
        return count($rows);
    }

    /** Uptime percentage of a device between two times, from the 10-minute heartbeat slots. */
    public static function uptime(int $deviceId, string $from, string $to): ?float
    {
        $created = (string) DB::value('SELECT created_at FROM devices WHERE id = ?', [$deviceId]);
        $start = max($from, $created);
        $end = min($to, now());
        if ($end <= $start) {
            return null;
        }
        $slots = max(1, (int) floor((strtotime($end) - strtotime($start)) / 600));
        $seen = (int) DB::value('SELECT COUNT(*) FROM device_heartbeats WHERE device_id = ? AND slot_start BETWEEN ? AND ?', [$deviceId, $start, $end]);
        return round(min(100, $seen / $slots * 100), 1);
    }
}
