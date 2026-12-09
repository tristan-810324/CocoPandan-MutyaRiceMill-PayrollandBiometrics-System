<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Biometric devices (docs/system-flow.md 5.3, 12.2). The bridge at the mill sends heartbeats and punches,
// so "Test connection" checks the last heartbeat (the server never opens a connection to the device).
// Admin adds and manages devices. When a device is broken, Admin marks it down and can enter punches by hand.
$user = require_role('admin', 'owner');
$isAdmin = $user['role'] === 'admin';
$formErrors = [];
$old = ['serial' => '', 'name' => '', 'station_id' => '', 'ip' => '', 'port' => '4370'];

if (is_post()) {
    if (!$isAdmin) {
        abort(403);
    }
    $action = input('action');
    $id = input_int('id');
    if ($action === 'add') {
        $old = [
            'serial' => trim(input('serial')),
            'name' => trim(input('name')),
            'station_id' => input('station_id'),
            'ip' => trim(input('ip')),
            'port' => trim(input('port', '4370')),
        ];
        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $old['serial'])) {
            $formErrors['serial'] = t('devices.err_serial');
        } elseif (DB::value('SELECT id FROM devices WHERE serial_no = ?', [$old['serial']]) !== null) {
            $formErrors['serial'] = t('devices.err_serial_taken');
        }
        if (mb_strlen($old['name']) < 2 || mb_strlen($old['name']) > 80) {
            $formErrors['name'] = t('devices.err_name');
        }
        $stationId = ctype_digit($old['station_id']) && DB::value('SELECT id FROM stations WHERE id = ?', [(int) $old['station_id']]) !== null
            ? (int) $old['station_id'] : null;
        if ($old['station_id'] !== '' && $stationId === null) {
            $formErrors['station_id'] = t('form.invalid_choice');
        }
        $ip = $old['ip'] === '' ? null : $old['ip'];
        if ($ip !== null && filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $formErrors['ip'] = t('devices.err_ip');
        }
        $port = ctype_digit($old['port']) ? (int) $old['port'] : 0;
        if ($port < 1 || $port > 65535) {
            $formErrors['port'] = t('devices.err_port');
        }
        if ($formErrors === []) {
            $newId = DB::insert(
                'INSERT INTO devices (serial_no, name, station_id, ip_address, port, is_active) VALUES (?, ?, ?, ?, ?, 1)',
                [$old['serial'], mb_substr($old['name'], 0, 80), $stationId, $ip, $port]
            );
            Audit::log('device.added', 'Device "' . $old['name'] . '" (' . $old['serial'] . ') added', 'device', $newId);
            flash('success', t('devices.added_ok'));
            redirect('admin/devices.php');
        }
    } elseif ($action === 'toggle') {
        $dev = DB::one('SELECT * FROM devices WHERE id = ?', [$id]);
        if ($dev === null) {
            abort(404);
        }
        $active = (int) $dev['is_active'] === 1 ? 0 : 1;
        DB::exec('UPDATE devices SET is_active = ? WHERE id = ?', [$active, $id]);
        Audit::log('device.toggled', 'Device "' . $dev['name'] . '" ' . ($active ? 'turned on' : 'turned off'), 'device', $id, 'warning');
        flash('success', t($active ? 'devices.on_ok' : 'devices.off_ok'));
        redirect('admin/devices.php');
    } elseif ($action === 'mark_down') {
        $note = trim(input('note'));
        // Check the note before anything changes: a device is never marked down without a reason
        $err = mb_strlen($note) < 3 ? 'form.reason_required' : Devices::markDown((int) $user['id'], $id, $note);
        flash($err === null ? 'success' : 'error', $err === null ? t('devices.marked_down') : t($err));
        redirect('admin/devices.php');
    } elseif ($action === 'clear_down') {
        Devices::clearDown($id, false);
        flash('success', t('devices.cleared_ok'));
        redirect('admin/devices.php');
    } elseif ($action === 'test') {
        $dev = DB::one('SELECT * FROM devices WHERE id = ?', [$id]);
        if ($dev === null) {
            abort(404);
        }
        $status = Devices::status($dev);
        $seen = $dev['last_heartbeat_at'] !== null ? time_ago((string) $dev['last_heartbeat_at']) : t('common.never');
        $text = t('devices.test_' . $status, ['seen' => $seen]);
        flash($status === 'online' ? 'success' : ($status === 'never' ? 'info' : 'warning'), $text);
        redirect('admin/devices.php');
    } else {
        abort(404);
    }
}

$devices = DB::all(
    'SELECT d.*, s.name AS station_name FROM devices d LEFT JOIN stations s ON s.id = d.station_id ORDER BY d.is_active DESC, d.name'
);
$stations = station_options(true);
$weekFrom = date('Y-m-d H:i:s', strtotime('-7 days'));
$weekTo = now();

page_start([
    'title' => t('nav.devices'),
    'subtitle' => t('devices.subtitle'),
    'active' => 'devices',
    'user' => $user,
]);
?>
<?php if ($isAdmin): ?>
<section class="card mb-4">
  <div class="card-head"><p class="card-title"><?= icon('microchip') ?> <?= e(t('devices.add')) ?></p></div>
  <form method="post" action="<?= e(url('admin/devices.php')) ?>" class="card-body stack" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <?= error_summary($formErrors) ?>
    <div class="grid-3">
      <?= field_input('serial', t('devices.field_serial'), $old['serial'], $formErrors, ['required' => true, 'maxlength' => 60, 'autocomplete' => 'off'], t('devices.field_serial_help')) ?>
      <?= field_input('name', t('devices.field_name'), $old['name'], $formErrors, ['required' => true, 'maxlength' => 80]) ?>
      <?= field_select('station_id', t('common.station'), $stations, $old['station_id'], $formErrors, [], '', t('devices.no_station')) ?>
      <?= field_input('ip', t('devices.field_ip'), $old['ip'], $formErrors, ['inputmode' => 'numeric', 'maxlength' => 45], t('devices.field_ip_help')) ?>
      <?= field_input('port', t('devices.field_port'), $old['port'], $formErrors, ['inputmode' => 'numeric', 'maxlength' => 5]) ?>
    </div>
    <div><button type="submit" class="btn btn-primary"><?= icon('plus') ?><span><?= e(t('devices.add_button')) ?></span></button></div>
  </form>
</section>
<?php endif; ?>

<section class="card">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('microchip') ?> <?= e(t('devices.list_title')) ?></p>
      <p class="card-sub"><?= e(t('devices.list_help', ['minutes' => Settings::int('device_heartbeat_minutes')])) ?></p>
    </div>
  </div>
<?php if ($devices === []): ?>
  <div class="card-body"><?= empty_state('microchip', t('devices.none_title'), t('devices.none_text')) ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col"><?= e(t('devices.col_device')) ?></th>
          <th scope="col"><?= e(t('common.status')) ?></th>
          <th scope="col"><?= e(t('devices.last_heartbeat')) ?></th>
          <th scope="col"><?= e(t('devices.last_punch')) ?></th>
          <th scope="col" class="num"><?= e(t('devices.uptime_week')) ?></th>
          <th scope="col"><span class="sr-only"><?= e(t('common.actions')) ?></span></th>
        </tr>
      </thead>
      <tbody>
<?php foreach ($devices as $d):
        $status = Devices::status($d);
        $uptime = Devices::uptime((int) $d['id'], $weekFrom, $weekTo);
?>
        <tr>
          <td>
            <div class="list-title"><?= e((string) $d['name']) ?><?= (int) $d['is_active'] === 0 ? ' ' . badge(t('common.inactive'), 'neutral') : '' ?></div>
            <div class="tiny muted"><?= e((string) $d['serial_no']) ?> · <?= e((string) ($d['station_name'] ?? '—')) ?><?= $d['ip_address'] ? ' · ' . e((string) $d['ip_address']) . ':' . (int) $d['port'] : '' ?></div>
<?php if ((int) $d['is_down'] === 1): ?>
            <div class="tiny text-danger"><?= e(t('devices.down_since', ['when' => fmt_datetime((string) $d['down_reported_at'])])) ?></div>
<?php endif; ?>
          </td>
          <td><?= status_badge('device', $status) ?></td>
          <td class="small"><?= $d['last_heartbeat_at'] ? e(time_ago((string) $d['last_heartbeat_at'])) : e(t('common.never')) ?></td>
          <td class="small"><?= $d['last_punch_at'] ? e(fmt_datetime((string) $d['last_punch_at'])) : e(t('devices.never')) ?></td>
          <td class="num"><?= $uptime === null ? '—' : e(num($uptime, 1)) . '%' ?></td>
          <td class="num">
            <div class="btn-row" style="justify-content:flex-end">
<?php if ($isAdmin): ?>
              <?= action_form(url('admin/devices.php'), ['action' => 'test', 'id' => (int) $d['id']], t('devices.test'), 'secondary', null, 'plug', 'sm') ?>
<?php if ((int) $d['is_down'] === 1): ?>
              <?= action_form(url('admin/devices.php'), ['action' => 'clear_down', 'id' => (int) $d['id']], t('devices.clear_down'), 'secondary', t('devices.clear_down_confirm'), 'circle-check', 'sm') ?>
<?php else: ?>
              <details class="dropdown">
                <summary class="btn btn-secondary btn-sm"><?= icon('triangle-exclamation') ?><span><?= e(t('devices.mark_down')) ?></span></summary>
                <form method="post" action="<?= e(url('admin/devices.php')) ?>" class="dropdown-menu stack-sm" style="min-width:260px">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="mark_down">
                  <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                  <p class="tiny muted"><?= e(t('devices.mark_down_help')) ?></p>
                  <label class="label" for="down-<?= (int) $d['id'] ?>"><?= e(t('devices.down_note')) ?></label>
                  <textarea id="down-<?= (int) $d['id'] ?>" name="note" class="input textarea" rows="2" required minlength="3" maxlength="255"></textarea>
                  <button type="submit" class="btn btn-danger btn-sm"><?= e(t('devices.mark_down')) ?></button>
                </form>
              </details>
<?php endif; ?>
              <?= action_form(url('admin/devices.php'), ['action' => 'toggle', 'id' => (int) $d['id']], (int) $d['is_active'] === 1 ? t('common.disable') : t('common.enable'), 'secondary', null, null, 'sm') ?>
<?php endif; ?>
            </div>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
</section>
<?php page_end();
