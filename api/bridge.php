<?php
// Bridge endpoint (docs/system-flow.md 14): the small program at the mill sends punches and heartbeats here over HTTPS.
// It is not a browser page, so it skips the CSRF check and the session.
// Request: POST, JSON body, header "Authorization: Bearer <bridge key>".
//   {
//     "serial": "ZK-MILL-01",
//     "heartbeat": {"last_seen": "2026-12-09 07:00:00", "failed_reads": 0},
//     "punches": [{"pin": "4", "time": "2026-12-09 07:04:12", "verify": "fp"}]
//   }
// Response: JSON with one result per punch (applied, duplicate, already, unmatched, outside_employment, ignored, invalid).
declare(strict_types=1);

const NO_CSRF = true;
const NO_SESSION = true;

require __DIR__ . '/../includes/bootstrap.php';

header('Cache-Control: no-store');

/** Full date and time, for example 2026-12-09 07:04:00. */
function bridge_datetime(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $value)) {
        return false;
    }
    return strtotime($value) !== false;
}

function bridge_reply(int $code, array $body): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    bridge_reply(405, ['error' => 'method_not_allowed']);
}

// Key check: the key is stored only as a hash in settings (bridge_key_hash)
$header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
$key = preg_match('/^Bearer\s+(\S{20,200})$/', $header, $m) ? $m[1] : '';
$stored = Settings::get('bridge_key_hash', '');
if ($key === '' || $stored === '' || !hash_equals($stored, Crypto::hashToken($key))) {
    usleep(300000);
    Audit::log('device.bridge_rejected', 'Bridge request rejected: bad or missing key', 'device', null, 'warning', ['ip' => client_ip()]);
    bridge_reply(401, ['error' => 'unauthorized']);
}

$raw = file_get_contents('php://input', false, null, 0, 262144);
$payload = json_decode((string) $raw, true);
if (!is_array($payload)) {
    bridge_reply(400, ['error' => 'invalid_json']);
}

$serial = trim((string) ($payload['serial'] ?? ''));
if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $serial)) {
    bridge_reply(400, ['error' => 'invalid_serial']);
}
$device = DB::one('SELECT id, is_active FROM devices WHERE serial_no = ?', [$serial]);
if ($device === null || (int) $device['is_active'] !== 1) {
    Audit::log('device.bridge_rejected', 'Bridge request for an unknown or inactive device', 'device', null, 'warning', ['serial' => $serial]);
    bridge_reply(404, ['error' => 'unknown_device']);
}

// Heartbeat first, so the device is marked online even when there are no punches
$hb = is_array($payload['heartbeat'] ?? null) ? $payload['heartbeat'] : [];
$lastSeen = isset($hb['last_seen']) && bridge_datetime((string) $hb['last_seen']) ? (string) $hb['last_seen'] : null;
$failed = isset($hb['failed_reads']) && is_numeric($hb['failed_reads']) ? max(0, min(9999, (int) $hb['failed_reads'])) : 0;
Devices::heartbeat($serial, $lastSeen, $failed);

$punches = is_array($payload['punches'] ?? null) ? array_slice($payload['punches'], 0, 500) : [];
$results = [];
foreach ($punches as $p) {
    if (!is_array($p)) {
        $results[] = 'invalid';
        continue;
    }
    $pin = trim((string) ($p['pin'] ?? ''));
    $time = trim((string) ($p['time'] ?? ''));
    $verify = isset($p['verify']) ? substr((string) $p['verify'], 0, 20) : null;
    if ($pin === '' || strlen($pin) > 20 || !bridge_datetime($time)) {
        $results[] = 'invalid';
        continue;
    }
    $results[] = Attendance::ingest($serial, $pin, $time, $verify);
}

bridge_reply(200, [
    'ok' => true,
    'received' => count($punches),
    'results' => $results,
    'server_time' => now(),
]);
