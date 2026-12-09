<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// My attendance (docs/system-flow.md 5.4, 12.1): every punch and the status of each day of a month,
// monthly totals, and a correction request for a forgotten punch. An Admin decides the request
// (the Owner decides the requests of Admins). Nobody can change a day in a final payroll period.
$user = require_login();
$userId = (int) $user['id'];
$today = today();

if (!Auth::isStaff($user)) {
    page_start(['title' => t('nav.my_attendance'), 'active' => 'my_attendance', 'user' => $user]);
    echo '<section class="card"><div class="card-body">' . empty_state('user-shield', t('home.not_staff_title'), t('home.not_staff_text')) . '</div></section>';
    page_end();
    return;
}

$tabs = ['days' => 'myatt.tab_days', 'fix' => 'myatt.tab_fix'];
$tab = query('tab');
if (!isset($tabs[$tab])) {
    $tab = 'days';
}
$monthParam = query('month');
$month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthParam) === 1 ? $monthParam : substr($today, 0, 7);
$from = $month . '-01';
$to = date('Y-m-t', strtotime($from));
$prevMonth = date('Y-m', strtotime('-1 month', strtotime($from)));
$nextMonth = date('Y-m', strtotime('+1 month', strtotime($from)));
$monthLabel = static fn (string $date): string => t('month.' . (int) date('n', strtotime($date))) . ' ' . date('Y', strtotime($date));
$tabLink = static fn (string $key, array $extra = []): string => url('employee/attendance.php', array_merge(['tab' => $key, 'month' => $month], $extra));

// Correction request (forgotten or missed punch)
$errors = [];
$values = ['work_date' => $today, 'punch_type' => '', 'punch_time' => '', 'reason' => ''];
if (is_post() && input('action') === 'correction') {
    $tab = 'fix';
    $values = [
        'work_date' => input('work_date'),
        'punch_type' => input('punch_type'),
        'punch_time' => input('punch_time'),
        'reason' => input('reason'),
    ];
    // The evidence is stored first. If the request is refused, the stored file is removed again.
    $upload = Upload::store('evidence', 'corrections', Upload::DOCUMENTS, Upload::MAX_DOCUMENT);
    if ($upload['error'] !== null) {
        $errors = ['evidence' => t($upload['error'])];
    } else {
        $result = Attendance::submitCorrection($userId, $values['work_date'], $values['punch_type'], $values['punch_time'], $values['reason'], $upload['path']);
        if ($result['ok']) {
            flash('success', t('myatt.sent_ok'));
            redirect('employee/attendance.php', ['tab' => 'fix']);
        }
        if ($upload['path'] !== null) {
            Upload::delete($upload['path']);
        }
        $errors = $result['errors'];
    }
}

// Days of the month
$book = Schedule::load([$userId], $from, $to);
$byDate = [];
foreach (DB::all('SELECT * FROM attendance WHERE user_id = ? AND work_date BETWEEN ? AND ?', [$userId, $from, $to]) as $r) {
    $byDate[(string) $r['work_date']] = $r;
}
$pendingDates = [];
foreach (DB::all(
    "SELECT DISTINCT work_date FROM attendance_corrections WHERE user_id = ? AND status = 'pending' AND work_date BETWEEN ? AND ?",
    [$userId, $from, $to]
) as $r) {
    $pendingDates[(string) $r['work_date']] = true;
}
$dayRows = [];
for ($d = $from; $d <= $to; $d = add_days($d, 1)) {
    $day = $book->day($userId, $d);
    $att = $byDate[$d] ?? null;
    if (!$day['employed']) {
        $status = null;
    } elseif ($att === null && $d < $today && $day['scheduled']) {
        $status = 'no_record';
    } else {
        $status = Attendance::dayStatus($att, $day);
    }
    $dayRows[] = ['date' => $d, 'day' => $day, 'att' => $att, 'status' => $status, 'pending' => isset($pendingDates[$d])];
}
$totals = Attendance::monthTotals($userId, $month);

$requests = DB::all('SELECT * FROM attendance_corrections WHERE user_id = ? ORDER BY id DESC LIMIT 30', [$userId]);

$punchLabel = static fn (string $type): string => t('punch.' . $type);

page_start([
    'title' => t('nav.my_attendance'),
    'subtitle' => t('myatt.subtitle'),
    'active' => 'my_attendance',
    'user' => $user,
]);
?>
<nav class="tabs" aria-label="<?= e(t('myatt.sections')) ?>">
<?php foreach ($tabs as $key => $label): ?>
  <a class="tab" href="<?= e($tabLink($key)) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e(t($label)) ?></a>
<?php endforeach; ?>
</nav>

<?php if ($tab === 'days'): ?>
<div class="stats stats-compact mt-4 mb-4">
  <div class="stat"><span class="stat-icon success"><?= icon('calendar-check') ?></span><div><p class="stat-label"><?= e(t('attendance.days_present')) ?></p><p class="stat-value"><?= (int) $totals['days_present'] ?></p></div></div>
  <div class="stat"><span class="stat-icon warning"><?= icon('clock') ?></span><div><p class="stat-label"><?= e(t('attendance.late_count')) ?></p><p class="stat-value"><?= (int) $totals['late_count'] ?></p><p class="stat-meta"><?= e(minutes_label((int) $totals['late_minutes'])) ?></p></div></div>
  <div class="stat"><span class="stat-icon danger"><?= icon('user-xmark') ?></span><div><p class="stat-label"><?= e(t('attendance.absences')) ?></p><p class="stat-value"><?= (int) $totals['absences'] ?></p></div></div>
  <div class="stat"><span class="stat-icon info"><?= icon('business-time') ?></span><div><p class="stat-label"><?= e(t('myatt.stat_ot')) ?></p><p class="stat-value"><?= e(minutes_label((int) $totals['ot_minutes'])) ?></p></div></div>
  <div class="stat"><span class="stat-icon neutral"><?= icon('fingerprint') ?></span><div><p class="stat-label"><?= e(t('attendance.missing_punches')) ?></p><p class="stat-value"><?= (int) $totals['missing'] ?></p></div></div>
</div>

<div class="row wrap between mb-4">
  <div class="btn-row">
    <a class="btn btn-secondary btn-sm" href="<?= e($tabLink('days', ['month' => $prevMonth])) ?>"><?= icon('chevron-left') ?><span><?= e(t('myatt.prev_month')) ?></span></a>
    <a class="btn btn-secondary btn-sm" href="<?= e($tabLink('days', ['month' => substr($today, 0, 7)])) ?>"><span><?= e(t('myatt.this_month')) ?></span></a>
    <a class="btn btn-secondary btn-sm" href="<?= e($tabLink('days', ['month' => $nextMonth])) ?>"><span><?= e(t('myatt.next_month')) ?></span><?= icon('chevron-right') ?></a>
  </div>
  <p class="strong"><?= e($monthLabel($from)) ?></p>
</div>

<section class="card">
  <div class="card-head">
    <div>
      <h2 class="card-title"><?= e(t('myatt.days_title')) ?></h2>
      <p class="card-sub"><?= e(t('myatt.days_help')) ?></p>
    </div>
  </div>
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr>
      <th><?= e(t('attendance.date')) ?></th>
      <th><?= e(t('myatt.col_shift')) ?></th>
      <th><?= e(t('punch.time_in')) ?></th>
      <th><?= e(t('punch.lunch_out')) ?></th>
      <th><?= e(t('punch.lunch_in')) ?></th>
      <th><?= e(t('punch.time_out')) ?></th>
      <th><?= e(t('attendance.late_min')) ?></th>
      <th><?= e(t('myatt.col_ot')) ?></th>
      <th><?= e(t('attendance.status')) ?></th>
    </tr></thead>
    <tbody>
<?php foreach ($dayRows as $row):
        $d = (string) $row['date'];
        $day = $row['day'];
        $att = $row['att'];
        $muted = !$day['employed'] || $d > $today || ($day['scheduled'] === false && $att === null);
        $shiftName = $day['shift'] !== null
            ? (string) $day['shift']['name']
            : ($day['holiday'] !== null ? t('schedule.holiday') : ($day['is_rest_day'] ? t('schedule.rest_day') : t('schedule.off')));
        $cell = static fn (?string $v, string $d): string => $v === null ? '—' : fmt_time($v) . (substr($v, 0, 10) !== $d ? ' <span class="tiny muted">' . e(t('attendance.next_day')) . '</span>' : '');
?>
      <tr class="<?= $muted ? 'muted-row' : '' ?>">
        <td class="nowrap"><?= e(weekday_name((int) date('N', strtotime($d)))) ?> <?= e(fmt_date($d, 'M j')) ?></td>
        <td>
          <?= e($shiftName) ?>
          <?php if ($day['leave'] !== null): ?><p class="tiny"><span class="chip accent"><?= e(leave_type_name($day['leave'])) ?><?= $day['half_day'] !== 'none' ? ' · ' . e($day['half_day'] === 'am' ? t('schedule.half_leave_am') : t('schedule.half_leave_pm')) : '' ?></span></p><?php endif; ?>
        </td>
        <td class="nowrap"><?= $att !== null ? $cell($att['time_in'], $d) : '—' ?></td>
        <td class="nowrap"><?= $att !== null ? $cell($att['lunch_out'], $d) : '—' ?></td>
        <td class="nowrap"><?= $att !== null ? $cell($att['lunch_in'], $d) : '—' ?></td>
        <td class="nowrap"><?= $att !== null ? $cell($att['time_out'], $d) : '—' ?></td>
        <td><?= $att !== null && (int) $att['late_minutes'] > 0 ? (int) $att['late_minutes'] : '—' ?></td>
        <td><?= $att !== null && (int) $att['ot_minutes'] > 0 ? e(minutes_label((int) $att['ot_minutes'])) . ' ' . status_badge('ot', (string) $att['ot_status']) : '—' ?></td>
        <td>
<?php if ($row['status'] === null): ?>
          —
<?php elseif ($row['status'] === 'no_record'): ?>
          <?= badge(t('myatt.no_record'), 'neutral') ?>
<?php else: ?>
          <?= status_badge('day', (string) $row['status']) ?>
<?php endif; ?>
<?php if ($row['pending']): ?>
          <p class="tiny mt-1"><?= status_badge('day', 'correction_pending') ?></p>
<?php endif; ?>
        </td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<?php else: ?>
<div class="grid-main">
  <section class="card">
    <div class="card-head">
      <div>
        <h2 class="card-title"><?= e(t('myatt.fix_title')) ?></h2>
        <p class="card-sub"><?= e(t('myatt.fix_help')) ?></p>
      </div>
    </div>
    <div class="card-body">
      <?= error_summary($errors) ?>
      <form method="post" action="<?= e($tabLink('fix')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="correction">
        <div class="form-grid">
          <?= field_input('work_date', t('attendance.date'), (string) $values['work_date'], $errors, ['type' => 'date', 'required' => true, 'max' => $today]) ?>
          <?= field_select('punch_type', t('attendance.punch_type'), ['time_in' => t('punch.time_in'), 'lunch_out' => t('punch.lunch_out'), 'lunch_in' => t('punch.lunch_in'), 'time_out' => t('punch.time_out')], (string) $values['punch_type'], $errors, ['required' => true], '', t('common.choose')) ?>
          <?= field_input('punch_time', t('attendance.punch_time'), (string) $values['punch_time'], $errors, ['type' => 'time', 'required' => true], t('attendance.punch_time_help')) ?>
        </div>
        <?= field_textarea('reason', t('attendance.reason'), (string) $values['reason'], $errors, ['required' => true, 'maxlength' => 500, 'rows' => 3], t('myatt.reason_help')) ?>
        <div class="field">
          <label class="label" for="f-evidence"><?= e(t('attendance.evidence')) ?></label>
          <input class="input" type="file" id="f-evidence" name="evidence" accept=".jpg,.jpeg,.png,.webp,.pdf"<?= isset($errors['evidence']) ? ' aria-invalid="true" aria-describedby="err-evidence"' : '' ?>>
          <p class="field-help"><?= e(t('myatt.evidence_help')) ?></p>
          <?= field_error($errors, 'evidence') ?>
        </div>
        <div class="btn-row">
          <button type="submit" class="btn btn-primary"><?= icon('paper-plane') ?><span><?= e(t('myatt.send_request')) ?></span></button>
        </div>
      </form>
    </div>
  </section>
  <aside class="stack">
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= e(t('myatt.fix_rules_title')) ?></h2></div>
      <div class="card-body stack-sm">
        <p class="small"><?= e(t('myatt.fix_rule_1', ['hours' => Settings::int('correction_window_hours')])) ?></p>
        <p class="small"><?= e(t('myatt.fix_rule_2')) ?></p>
        <p class="small"><?= e(t('myatt.fix_rule_3')) ?></p>
      </div>
    </section>
  </aside>
</div>

<section class="card mt-4">
  <div class="card-head">
    <div>
      <h2 class="card-title"><?= e(t('myatt.my_requests')) ?></h2>
      <p class="card-sub"><?= e(t('myatt.my_requests_help')) ?></p>
    </div>
  </div>
<?php if ($requests === []): ?>
  <div class="card-body"><?= empty_state('clipboard-check', t('myatt.no_requests'), t('myatt.no_requests_text')) ?></div>
<?php else: ?>
  <ul class="list">
<?php foreach ($requests as $r): ?>
    <li class="list-item">
      <span class="list-icon neutral"><?= icon('clipboard-check') ?></span>
      <div class="list-main">
        <div class="list-title"><?= e($punchLabel((string) $r['punch_type'])) ?> · <?= e(fmt_date((string) $r['work_date'], 'M j, Y')) ?></div>
        <div class="list-sub"><?= e(t('attendance.requested')) ?>: <?= e(fmt_datetime((string) $r['requested_time'])) ?> · <?= e(t('myatt.filed_when', ['when' => time_ago((string) $r['created_at'])])) ?></div>
        <div class="list-sub"><?= e((string) $r['reason']) ?></div>
<?php if ((string) $r['decision_note'] !== ''): ?>
        <div class="list-sub"><?= e(t('myatt.decision_note', ['note' => (string) $r['decision_note']])) ?></div>
<?php endif; ?>
<?php if ($r['evidence_path'] !== null): ?>
        <div class="list-sub"><a href="<?= e(url('file.php', ['kind' => 'evidence', 'id' => (int) $r['id']])) ?>" target="_blank" rel="noopener"><?= icon('paperclip') ?> <?= e(t('attendance.view_evidence')) ?></a></div>
<?php endif; ?>
      </div>
      <div class="list-side"><?= status_badge('request', (string) $r['status']) ?></div>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?php endif; ?>
<?php page_end();
