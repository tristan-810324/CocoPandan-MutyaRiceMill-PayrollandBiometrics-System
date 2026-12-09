<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Owner dashboard (docs/system-flow.md 12.4): headcount, attendance today, payroll cost,
// what is waiting for the Owner, and a 30-day attendance trend.
$user = require_role('owner');
$today = today();

$headcount = (int) DB::value("SELECT COUNT(*) FROM users WHERE status = 'active' AND role IN ('admin','finance','employee')");

$todayRows = (int) DB::value('SELECT COUNT(*) FROM attendance WHERE work_date = ? AND is_rest_day = 0', [$today]);
$todayIn = (int) DB::value('SELECT COUNT(*) FROM attendance WHERE work_date = ? AND is_rest_day = 0 AND time_in IS NOT NULL', [$today]);
$attendanceRate = $todayRows > 0 ? round($todayIn * 100 / $todayRows) : null;

$current = DB::one("SELECT * FROM payroll_periods WHERE status <> 'released' ORDER BY period_start ASC LIMIT 1");
$payrollNet = $current !== null ? (float) (Payroll::totals((int) $current['id'])['net'] ?? 0) : null;

$pending = [
    'payroll' => (int) DB::value("SELECT COUNT(*) FROM payroll_periods WHERE status = 'submitted'"),
    'leave' => (int) DB::value("SELECT COUNT(*) FROM leave_requests WHERE status = 'waiting_owner'"),
    'cash' => (int) DB::value("SELECT COUNT(*) FROM cash_advances WHERE status = 'pending'"),
    'holidays' => (int) DB::value("SELECT COUNT(*) FROM holidays WHERE status = 'pending'"),
    'overtime' => (int) DB::value("SELECT COUNT(*) FROM attendance WHERE ot_status = 'pending'"),
];
$pendingTotal = array_sum($pending);

// 30-day trend: days with at least one punch in, out of scheduled workdays.
$trend = [];
for ($i = 29; $i >= 0; $i--) {
    $day = add_days($today, -$i);
    $scheduled = (int) DB::value('SELECT COUNT(*) FROM attendance WHERE work_date = ? AND is_rest_day = 0', [$day]);
    $present = (int) DB::value('SELECT COUNT(*) FROM attendance WHERE work_date = ? AND is_rest_day = 0 AND time_in IS NOT NULL', [$day]);
    $trend[] = ['date' => $day, 'scheduled' => $scheduled, 'present' => $present];
}
$maxScheduled = max(1, max(array_column($trend, 'scheduled')));

page_start([
    'title' => t('nav.owner_dashboard'),
    'subtitle' => t('dash.owner_subtitle'),
    'active' => 'owner_home',
    'user' => $user,
]);
?>
<div class="stats mb-4">
  <div class="stat"><span class="stat-icon"><?= icon('users') ?></span><div><p class="stat-label"><?= e(t('dash.stat_headcount')) ?></p><p class="stat-value"><?= $headcount ?></p><p class="stat-meta"><?= e(t('dash.stat_headcount_help')) ?></p></div></div>
  <div class="stat"><span class="stat-icon success"><?= icon('user-check') ?></span><div><p class="stat-label"><?= e(t('dash.stat_attendance')) ?></p><p class="stat-value"><?= $attendanceRate !== null ? e((string) $attendanceRate) . '%' : '—' ?></p><p class="stat-meta"><?= e(t('dash.stat_attendance_help', ['in' => $todayIn, 'total' => $todayRows])) ?></p></div></div>
  <div class="stat"><span class="stat-icon accent"><?= icon('wallet') ?></span><div><p class="stat-label"><?= e(t('dash.stat_payroll')) ?></p><p class="stat-value"><?= $payrollNet !== null ? e(money($payrollNet)) : '—' ?></p><p class="stat-meta"><?= e(t('dash.stat_payroll_help')) ?></p></div></div>
  <div class="stat"><span class="stat-icon <?= $pendingTotal ? 'warning' : 'success' ?>"><?= icon('inbox') ?></span><div><p class="stat-label"><?= e(t('dash.stat_pending')) ?></p><p class="stat-value"><?= $pendingTotal ?></p><p class="stat-meta"><?= e(t('dash.stat_pending_help')) ?></p></div></div>
</div>

<div class="grid-main mb-4">
  <section class="card">
    <div class="card-head">
      <div>
        <p class="card-title"><?= icon('chart-column') ?> <?= e(t('dash.trend_title')) ?></p>
        <p class="card-sub"><?= e(t('dash.trend_sub')) ?></p>
      </div>
    </div>
    <div class="card-body">
      <div class="chart" role="img" aria-label="<?= e(t('dash.trend_title')) ?>" style="display:flex;align-items:flex-end;gap:4px;height:180px;">
<?php foreach ($trend as $t):
        $pct = $t['scheduled'] > 0 ? (int) round($t['present'] * 100 / $t['scheduled']) : 0;
        $h = (int) round($t['scheduled'] * 100 / $maxScheduled);
?>
        <div title="<?= e(fmt_date($t['date'])) ?>: <?= (int) $t['present'] ?>/<?= (int) $t['scheduled'] ?>" style="flex:1;height:<?= max(2, $h) ?>%;background:var(--accent-soft, #cfe9d9);border-radius:4px 4px 0 0;position:relative;">
          <div style="position:absolute;bottom:0;left:0;right:0;height:<?= $pct ?>%;background:var(--accent, #1f7a4d);border-radius:4px 4px 0 0;"></div>
        </div>
<?php endforeach; ?>
      </div>
      <div class="between tiny muted mt-2" style="gap:12px;"><span><?= e(fmt_date($trend[0]['date'])) ?></span><span><?= e(fmt_date($today)) ?></span></div>
      <div class="row small muted mt-2"><span>■ <?= e(t('dash.trend_present')) ?></span> <span>□ <?= e(t('dash.trend_scheduled')) ?></span></div>
    </div>
  </section>

  <section class="card">
    <div class="card-head">
      <div>
        <p class="card-title"><?= icon('inbox') ?> <?= e(t('dash.inbox_title')) ?></p>
        <p class="card-sub"><?= e(t('dash.inbox_sub')) ?></p>
      </div>
      <?= button_link(url('owner/approvals.php'), t('dash.open'), 'ghost', 'arrow-right') ?>
    </div>
    <ul class="list">
<?php foreach ($pending as $key => $n): ?>
      <li class="list-item">
        <div class="list-main"><p class="list-title"><?= e(t('dash.inbox_' . $key)) ?></p></div>
        <div class="list-side"><?= badge((string) $n, $n > 0 ? 'warning' : 'neutral') ?></div>
      </li>
<?php endforeach; ?>
    </ul>
  </section>
</div>
<?php page_end();
