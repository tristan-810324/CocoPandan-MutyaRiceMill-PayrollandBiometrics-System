<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Employee home (docs/system-flow.md 12.1): time in/out status now, next shift, this month's
// attendance, leave credits, next payday, announcements and requests waiting for me.
// Only reads data: the attendance row of a day is created by the first punch, not by a page view.
$user = require_login();
$userId = (int) $user['id'];
$today = today();
$now = now();

if (!Auth::isStaff($user)) {
    page_start(['title' => t('nav.home'), 'subtitle' => t('home.not_staff_title'), 'active' => 'my_home', 'user' => $user]);
    echo '<section class="card"><div class="card-body">' . empty_state('user-shield', t('home.not_staff_title'), t('home.not_staff_text')) . '</div></section>';
    page_end();
    return;
}

// Work day in progress. A night shift that started yesterday can still be open.
$openRow = DB::one(
    "SELECT * FROM attendance
     WHERE user_id = ? AND status = 'open' AND time_in IS NOT NULL AND time_out IS NULL AND work_date IN (?, ?)
     ORDER BY work_date DESC LIMIT 1",
    [$userId, add_days($today, -1), $today]
);
$att = $openRow ?? DB::one('SELECT * FROM attendance WHERE user_id = ? AND work_date = ?', [$userId, $today]);
$workDate = $openRow !== null ? (string) $openRow['work_date'] : $today;
$plan = Schedule::dayFor($userId, $workDate);
$punches = $att !== null ? Attendance::punches((int) $att['id']) : [];

// Status sentence: [translation key, params]
if ($openRow !== null) {
    $last = $punches !== [] ? $punches[array_key_last($punches)] : null;
    $onLunch = $last !== null && $last['punch_type'] === 'lunch_out';
    $status = $onLunch
        ? ['home.status_lunch', ['time' => fmt_time((string) $last['punch_time'])]]
        : ['home.status_in', ['time' => fmt_time((string) $openRow['time_in'])]];
    $statusTone = 'success';
} elseif ($att !== null && $att['time_out'] !== null) {
    $status = ['home.status_out', ['time' => fmt_time((string) $att['time_out'])]];
    $statusTone = 'neutral';
} elseif ($plan['on_leave_full']) {
    $status = ['home.status_leave', []];
    $statusTone = 'accent';
} elseif ($plan['holiday'] !== null) {
    $status = ['home.status_holiday', ['name' => (string) $plan['holiday']['name']]];
    $statusTone = 'accent';
} elseif (!$plan['scheduled']) {
    $status = ['home.status_rest', []];
    $statusTone = 'neutral';
} elseif ((string) $plan['start'] > $now) {
    $status = ['home.status_not_yet', ['time' => fmt_time((string) $plan['start'])]];
    $statusTone = 'info';
} else {
    $status = ['home.status_not_in', []];
    $statusTone = 'warning';
}

// Next shift: today if it has not started yet, otherwise the next scheduled day in two weeks
$book = Schedule::load([$userId], $today, add_days($today, 14));
$nextShift = null;
for ($i = 0; $i <= 14 && $nextShift === null; $i++) {
    $date = add_days($today, $i);
    $day = $book->day($userId, $date);
    if (!$day['scheduled'] || $day['on_leave_full']) {
        continue;
    }
    $startedToday = $i === 0 && (($att !== null && $att['time_in'] !== null) || (string) $day['start'] <= $now);
    if ($startedToday) {
        continue;
    }
    $nextShift = $day;
}
$nextStation = $nextShift !== null && $nextShift['station_id'] !== null
    ? (string) DB::value('SELECT name FROM stations WHERE id = ?', [(int) $nextShift['station_id']])
    : '';

$assignment = Employees::currentAssignment($userId, $today);
$restDays = $assignment !== null ? Schedule::restDaysLabel((string) $assignment['rest_days']) : t('schedule.no_rest_day');

$balances = Leave::balances($userId, (int) date('Y'));
$totals = Attendance::monthTotals($userId, substr($today, 0, 7));

// Next payday: a period that is already on the calendar, otherwise the next 15th or 30th by rule
$payday = DB::one('SELECT pay_date FROM payroll_periods WHERE pay_date >= ? ORDER BY pay_date LIMIT 1', [$today]);
$nextPayDate = $payday !== null ? (string) $payday['pay_date'] : Payroll::nextPayDate($today);
$payday = $nextPayDate !== null ? ['pay_date' => $nextPayDate] : null;
$daysToPay = $payday !== null ? (int) round((strtotime((string) $payday['pay_date']) - strtotime($today)) / 86400) : null;
$lastSlip = DB::one(
    "SELECT e.id, e.net_pay, p.pay_date FROM payroll_entries e JOIN payroll_periods p ON p.id = e.period_id
     WHERE e.user_id = ? AND p.status = 'released' ORDER BY p.pay_date DESC, p.id DESC LIMIT 1",
    [$userId]
);

$covers = Leave::myCovers($userId, 30);
$openCovers = count(array_filter($covers, static fn (array $c): bool => (bool) $c['is_open']));
$swapsWaiting = (int) DB::value("SELECT COUNT(*) FROM shift_swaps WHERE partner_id = ? AND status = 'pending_partner'", [$userId]);

$announcements = DB::all(
    'SELECT a.id, a.title, a.body, a.created_at, u.full_name AS poster
     FROM announcements a LEFT JOIN users u ON u.id = a.posted_by
     WHERE a.is_active = 1 AND (a.expires_on IS NULL OR a.expires_on >= ?)
     ORDER BY a.created_at DESC, a.id DESC LIMIT 3',
    [$today]
);

$firstName = explode(' ', trim((string) $user['full_name']))[0];

page_start([
    'title' => t('home.greet', ['name' => $firstName]),
    'subtitle' => weekday_name((int) date('N')) . ', ' . fmt_date($today, 'M j, Y'),
    'active' => 'my_home',
    'user' => $user,
]);
?>
<?php if ($openCovers > 0): ?>
  <?= alert('warning', t('leave.cover_alert_text'), t('leave.cover_alert_title', ['n' => $openCovers]), 'user-clock') ?>
  <div class="btn-row mt-3 mb-4"><?= button_link(url('employee/leave.php', ['tab' => 'cover']), t('leave.cover_open_btn'), 'primary', 'arrow-right') ?></div>
<?php endif; ?>
<?php if ($swapsWaiting > 0): ?>
  <?= alert('info', t('home.swap_waiting_text'), t('home.swap_waiting_title', ['n' => $swapsWaiting]), 'right-left') ?>
  <div class="btn-row mt-3 mb-4"><?= button_link(url('employee/schedule.php', ['tab' => 'swaps']), t('home.swap_waiting_btn'), 'primary', 'arrow-right') ?></div>
<?php endif; ?>

<div class="stats stats-compact mb-4">
  <div class="stat"><span class="stat-icon success"><?= icon('calendar-check') ?></span><div><p class="stat-label"><?= e(t('home.stat_present')) ?></p><p class="stat-value"><?= (int) $totals['days_present'] ?></p></div></div>
  <div class="stat"><span class="stat-icon warning"><?= icon('clock') ?></span><div><p class="stat-label"><?= e(t('home.stat_late')) ?></p><p class="stat-value"><?= (int) $totals['late_count'] ?></p></div></div>
  <div class="stat"><span class="stat-icon danger"><?= icon('user-xmark') ?></span><div><p class="stat-label"><?= e(t('home.stat_absent')) ?></p><p class="stat-value"><?= (int) $totals['absences'] ?></p></div></div>
  <div class="stat"><span class="stat-icon info"><?= icon('business-time') ?></span><div><p class="stat-label"><?= e(t('home.stat_ot')) ?></p><p class="stat-value"><?= e(minutes_label((int) $totals['ot_minutes'])) ?></p></div></div>
</div>

<div class="grid-main">
  <div class="stack">
    <section class="hero-card" aria-labelledby="home-now">
      <p class="hero-chip"><?= icon('fingerprint') ?> <?= e(t('home.now_title')) ?></p>
      <h2 id="home-now"><?= e(t($status[0], $status[1])) ?></h2>
      <p class="hero-meta"><?= e($plan['shift'] !== null ? shift_text($plan['shift']) : t('schedule.no_shift')) ?></p>
      <p class="tiny"><span class="badge badge-<?= e($statusTone) ?>"><?= e(t('home.today_label')) ?></span></p>
    </section>

    <section class="card">
      <div class="card-head">
        <div>
          <h2 class="card-title"><?= e(t('home.punches_title')) ?></h2>
          <p class="card-sub"><?= e(t('home.punches_help')) ?></p>
        </div>
        <?= button_link(url('employee/attendance.php'), t('home.view_attendance'), 'secondary', 'arrow-right', 'btn-sm') ?>
      </div>
      <div class="card-body">
<?php if ($punches === []): ?>
        <p class="muted small"><?= e(t('home.no_punches')) ?></p>
<?php else: ?>
        <ul class="list">
<?php foreach ($punches as $p): ?>
          <li class="list-item">
            <span class="list-icon neutral"><?= icon('fingerprint') ?></span>
            <div class="list-main">
              <div class="list-title"><?= e($p['punch_type'] === 'extra' ? t('attendance.extra_punch') : t('punch.' . $p['punch_type'])) ?></div>
              <div class="list-sub"><?= e(fmt_time((string) $p['punch_time'])) ?></div>
            </div>
          </li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('home.next_shift_title')) ?></h2></div>
      <div class="card-body">
<?php if ($nextShift === null): ?>
        <p class="muted small"><?= e(t('home.next_shift_none')) ?></p>
<?php else: ?>
        <p class="list-title"><?= e(weekday_name((int) date('N', strtotime((string) $nextShift['date']))) . ', ' . fmt_date((string) $nextShift['date'], 'M j, Y')) ?></p>
        <p class="small"><?= e(shift_text($nextShift['shift'])) ?></p>
        <?php if ($nextStation !== ''): ?><p class="small muted"><?= e(t('home.at_station', ['station' => $nextStation])) ?></p><?php endif; ?>
<?php endif; ?>
        <p class="tiny muted mt-2"><?= e(t('home.rest_days', ['days' => $restDays])) ?></p>
      </div>
    </section>
  </div>

  <aside class="stack">
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('leave.credits_title')) ?></h2></div>
      <div class="card-body"><?= leave_balance_list($balances, true) ?></div>
    </section>

    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('home.payday_title')) ?></h2></div>
      <div class="card-body">
<?php if ($payday === null): ?>
        <p class="muted small"><?= e(t('home.payday_none')) ?></p>
<?php else: ?>
        <p class="list-title"><?= e(fmt_date((string) $payday['pay_date'], 'M j, Y')) ?></p>
        <p class="small muted"><?= e(t('home.payday_days', ['n' => max(0, (int) $daysToPay)])) ?></p>
<?php endif; ?>
<?php if ($lastSlip !== null): ?>
        <p class="small mt-3"><?= e(t('home.last_slip', ['net' => money($lastSlip['net_pay']), 'date' => fmt_date((string) $lastSlip['pay_date'], 'M j, Y')])) ?></p>
        <div class="btn-row mt-2"><?= button_link(url('employee/payslip.php', ['id' => (int) $lastSlip['id']]), t('home.view_payslip'), 'secondary', 'file-invoice-dollar', 'btn-sm') ?></div>
<?php endif; ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('home.announce_title')) ?></h2></div>
      <div class="card-body">
<?php if ($announcements === []): ?>
        <p class="muted small"><?= e(t('home.announce_none')) ?></p>
<?php else: ?>
        <div class="stack-sm">
<?php foreach ($announcements as $a): ?>
          <article>
            <p class="list-title"><?= e((string) $a['title']) ?></p>
            <p class="small pre-line"><?= e((string) $a['body']) ?></p>
            <p class="tiny muted"><?= e(t('home.announce_by', ['name' => (string) ($a['poster'] ?? ''), 'when' => time_ago((string) $a['created_at'])])) ?></p>
          </article>
<?php endforeach; ?>
        </div>
<?php endif; ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('home.quick_title')) ?></h2></div>
      <div class="card-body">
        <div class="btn-row">
          <?= button_link(url('employee/leave.php'), t('home.q_leave'), 'secondary', 'umbrella-beach', 'btn-sm') ?>
          <?= button_link(url('employee/attendance.php', ['tab' => 'fix']), t('home.q_fix'), 'secondary', 'fingerprint', 'btn-sm') ?>
          <?= button_link(url('employee/schedule.php', ['tab' => 'swaps']), t('home.q_swap'), 'secondary', 'right-left', 'btn-sm') ?>
          <?= button_link(url('employee/payslips.php'), t('home.q_payslips'), 'secondary', 'file-invoice-dollar', 'btn-sm') ?>
        </div>
      </div>
    </section>
  </aside>
</div>
<?php page_end();
