<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Admin dashboard (docs/system-flow.md 12.2): what needs action today, device status, and quick links.
$user = require_role('admin', 'owner');
$today = today();

$activeStaff = (int) DB::value("SELECT COUNT(*) FROM users WHERE status = 'active' AND role IN ('admin','finance','employee')");
$leaveWaiting = (int) DB::value("SELECT COUNT(*) FROM leave_requests WHERE status = 'waiting_admin'");
$exceptions = (int) DB::value("SELECT COUNT(*) FROM attendance WHERE work_date >= ? AND status = 'missing_punch'", [add_days($today, -7)]);
$pendingCash = (int) DB::value("SELECT COUNT(*) FROM cash_advances WHERE status = 'pending'");
$pendingOt = (int) DB::value("SELECT COUNT(*) FROM attendance WHERE ot_status = 'pending'");
$devicesDown = DB::all(
    "SELECT id, name, serial_no, down_reported_at FROM devices WHERE is_active = 1 AND is_down = 1 ORDER BY down_reported_at"
);
$devices = DB::all('SELECT * FROM devices WHERE is_active = 1 ORDER BY name');
$onlineCount = 0;
foreach ($devices as $d) {
    if (Devices::status($d) === 'online') {
        $onlineCount++;
    }
}
$recentLeave = DB::all(
    "SELECT lr.id, lr.start_date, lr.end_date, lr.days, u.full_name
     FROM leave_requests lr JOIN users u ON u.id = lr.user_id
     WHERE lr.status = 'waiting_admin'
     ORDER BY lr.start_date ASC LIMIT 6"
);

page_start([
    'title' => t('nav.admin_dashboard'),
    'subtitle' => t('dash.admin_subtitle'),
    'active' => 'admin_home',
    'user' => $user,
]);
?>
<div class="stats mb-4">
  <div class="stat"><span class="stat-icon"><?= icon('users') ?></span><div><p class="stat-label"><?= e(t('dash.stat_staff')) ?></p><p class="stat-value"><?= $activeStaff ?></p><p class="stat-meta"><?= e(t('dash.stat_staff_help')) ?></p></div></div>
  <div class="stat"><span class="stat-icon warning"><?= icon('calendar-day') ?></span><div><p class="stat-label"><?= e(t('dash.stat_leave')) ?></p><p class="stat-value"><?= $leaveWaiting ?></p><p class="stat-meta"><?= e(t('dash.stat_leave_help')) ?></p></div></div>
  <div class="stat"><span class="stat-icon warning"><?= icon('clipboard-check') ?></span><div><p class="stat-label"><?= e(t('dash.stat_exceptions')) ?></p><p class="stat-value"><?= $exceptions ?></p><p class="stat-meta"><?= e(t('dash.stat_exceptions_help')) ?></p></div></div>
  <div class="stat"><span class="stat-icon <?= $devicesDown ? 'danger' : 'success' ?>"><?= icon('fingerprint') ?></span><div><p class="stat-label"><?= e(t('dash.stat_devices')) ?></p><p class="stat-value"><?= $onlineCount ?>/<?= count($devices) ?></p><p class="stat-meta"><?= e(t('dash.stat_devices_help')) ?></p></div></div>
</div>

<div class="grid-2 mb-4">
  <section class="card">
    <div class="card-head">
      <div>
        <p class="card-title"><?= icon('list-check') ?> <?= e(t('dash.leave_title')) ?></p>
        <p class="card-sub"><?= e(t('dash.leave_sub')) ?></p>
      </div>
      <?= button_link(url('admin/leave.php'), t('dash.open'), 'ghost', 'arrow-right') ?>
    </div>
<?php if ($recentLeave === []): ?>
    <div class="card-body"><?= empty_state('circle-check', t('dash.leave_none_title'), t('dash.leave_none_text')) ?></div>
<?php else: ?>
    <ul class="list">
<?php foreach ($recentLeave as $l): ?>
      <li class="list-item">
        <div class="list-main">
          <p class="list-title"><?= e((string) $l['full_name']) ?></p>
          <p class="list-sub"><?= e(fmt_date((string) $l['start_date'])) ?> – <?= e(fmt_date((string) $l['end_date'])) ?> · <?= e(num((float) $l['days'], 1)) ?></p>
        </div>
        <div class="list-side"><a class="btn btn-ghost" href="<?= e(url('admin/leave-view.php', ['id' => (int) $l['id']])) ?>"><?= e(t('dash.review')) ?></a></div>
      </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head">
      <div>
        <p class="card-title"><?= icon('fingerprint') ?> <?= e(t('dash.devices_title')) ?></p>
        <p class="card-sub"><?= e(t('dash.devices_sub')) ?></p>
      </div>
      <?= button_link(url('admin/devices.php'), t('dash.open'), 'ghost', 'arrow-right') ?>
    </div>
<?php if ($devicesDown !== []): ?>
    <div class="card-body stack-sm">
<?php foreach ($devicesDown as $d): ?>
      <?= alert('danger', t('dash.device_down_text', ['name' => (string) $d['name'], 'since' => fmt_datetime((string) $d['down_reported_at'])])) ?>
<?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="card-body"><?= empty_state('circle-check', t('dash.devices_ok_title'), t('dash.devices_ok_text')) ?></div>
<?php endif; ?>
  </section>
</div>

<section class="card">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('bolt') ?> <?= e(t('dash.quick_title')) ?></p>
    </div>
  </div>
  <div class="card-body grid-4">
    <a class="row-link list-item" href="<?= e(url('admin/employee-new.php')) ?>"><span class="list-title"><?= e(t('dash.q_new_employee')) ?></span></a>
    <a class="row-link list-item" href="<?= e(url('admin/attendance.php')) ?>"><span class="list-title"><?= e(t('dash.q_attendance')) ?></span> <span class="list-sub"><?= e(t('dash.q_attendance_help', ['n' => $pendingOt])) ?></span></a>
    <a class="row-link list-item" href="<?= e(url('admin/schedule.php')) ?>"><span class="list-title"><?= e(t('dash.q_schedule')) ?></span></a>
    <a class="row-link list-item" href="<?= e(url('admin/cash-advances.php')) ?>"><span class="list-title"><?= e(t('dash.q_cash')) ?></span> <span class="list-sub"><?= e(t('dash.q_cash_help', ['n' => $pendingCash])) ?></span></a>
  </div>
</section>
<?php page_end();
