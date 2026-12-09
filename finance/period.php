<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// One payroll period (docs/system-flow.md 7.7, 12.3). Finance computes, checks the warnings, submits,
// and releases the payslips. The Owner approves (or returns) a submitted period and can reopen a
// released one with a reason. Both can read it. Rules for each step live in lib/Payroll.php.
$user = require_role('finance', 'owner');
$me = (int) $user['id'];
$isFinance = $user['role'] === 'finance';
$isOwner = $user['role'] === 'owner';
$periodId = query_int('id');
$period = $periodId > 0 ? Payroll::period($periodId) : null;
if ($period === null) {
    abort(404);
}

if (is_post()) {
    $action = input('action');
    $err = null;
    $okText = t('finance.saved');
    switch ($action) {
        case 'compute':
            if (!$isFinance) {
                abort(403);
            }
            $res = Payroll::compute($periodId, $me);
            $err = $res['ok'] ? null : (string) $res['error'];
            if ($res['ok']) {
                $okText = t('finance.computed_ok', ['count' => (int) $res['count']]);
            }
            break;
        case 'submit':
            if (!$isFinance) {
                abort(403);
            }
            $ack = [];
            foreach ((array) ($_POST['ack'] ?? []) as $code) {
                if (is_string($code) && in_array($code, Payroll::WARNING_CODES, true)) {
                    $ack[] = $code;
                }
            }
            $err = Payroll::submit($periodId, $user, $ack);
            $okText = t('finance.submitted_ok');
            break;
        case 'approve':
            if (!$isOwner) {
                abort(403);
            }
            $err = Payroll::approve($periodId, $user);
            $okText = t('finance.approved_ok');
            break;
        case 'return':
            if (!$isOwner) {
                abort(403);
            }
            $err = Payroll::returnToFinance($periodId, $user, input('note'));
            $okText = t('finance.returned_ok');
            break;
        case 'release':
            if (!$isFinance) {
                abort(403);
            }
            $err = Payroll::release($periodId, $user);
            $okText = t('finance.released_ok');
            break;
        case 'reopen':
            if (!$isOwner) {
                abort(403);
            }
            $err = Payroll::reopen($periodId, $user, input('reason'));
            $okText = t('finance.reopened_ok');
            break;
        default:
            $err = 'common.err_not_found';
    }
    flash($err === null ? 'success' : 'error', $err === null ? $okText : t($err));
    redirect('finance/period.php', ['id' => $periodId]);
}

$status = (string) $period['status'];
$label = Payroll::periodLabel($period);
$editable = in_array($status, Payroll::EDITABLE, true);

$entries = DB::all(
    "SELECT e.id, e.user_id, e.present_days, e.late_minutes, e.ot_minutes, e.ot_pay, e.holiday_pay, e.paid_leave_days,
            e.unpaid_leave_deduction, e.basic_pay, e.gross_pay, e.total_deductions, e.net_pay, e.warnings, e.is_final_pay,
            u.full_name, s.name AS station_name
     FROM payroll_entries e
     JOIN users u ON u.id = e.user_id
     LEFT JOIN employees emp ON emp.user_id = e.user_id
     LEFT JOIN stations s ON s.id = emp.station_id
     WHERE e.period_id = ?
     ORDER BY s.name, u.full_name",
    [$periodId]
);
$adjustments = [];
foreach (DB::all('SELECT user_id, direction, SUM(amount) AS total FROM payroll_items WHERE period_id = ? GROUP BY user_id, direction', [$periodId]) as $row) {
    $adjustments[(int) $row['user_id']][(string) $row['direction']] = (float) $row['total'];
}
$totals = $entries !== [] ? Payroll::totals($periodId) : null;
$warnings = Payroll::periodWarnings($periodId);
$timeline = DB::all(
    "SELECT a.created_at, a.event, a.message, a.result, u.full_name AS actor_name
     FROM activity_logs a LEFT JOIN users u ON u.id = a.actor_id
     WHERE a.subject_type = 'payroll_period' AND a.subject_id = ?
     ORDER BY a.id DESC LIMIT 15",
    [$periodId]
);

$stages = ['open' => 0, 'draft' => 1, 'submitted' => 2, 'finalized' => 3, 'released' => 4];
$stage = $stages[$status] ?? 0;
$stageTone = static fn (int $n): string => $n < $stage ? 'success' : ($n === $stage ? 'accent' : 'neutral');
$subtitle = t('finance.period_subtitle', ['pay' => fmt_date((string) $period['pay_date'])]);

page_start([
    'title' => t('finance.period_title', ['period' => $label]),
    'subtitle' => $subtitle,
    'active' => $isOwner ? 'approvals' : 'payroll',
    'user' => $user,
    'back' => [url($isOwner ? 'owner/approvals.php' : 'finance/payroll.php'), t($isOwner ? 'finance.back_to_approvals' : 'finance.back_to_periods')],
]);
?>
<section class="card mb-4">
  <div class="card-body">
    <div class="row wrap between">
      <div class="row wrap">
        <?= status_badge('payroll', $status) ?>
        <span class="muted small"><?= e(t('finance.stage_help')) ?></span>
      </div>
      <div class="row wrap">
        <?= badge(t('payroll.stage_open'), $stageTone(0)) ?>
        <?= badge(t('payroll.stage_draft'), $stageTone(1)) ?>
        <?= badge(t('payroll.stage_submitted'), $stageTone(2)) ?>
        <?= badge(t('payroll.stage_finalized'), $stageTone(3)) ?>
        <?= badge(t('payroll.stage_released'), $stageTone(4)) ?>
      </div>
    </div>
<?php if ($period['returned_note'] && $status === 'draft'): ?>
    <div class="mt-3"><?= alert('warning', (string) $period['returned_note'], t('finance.returned_title')) ?></div>
<?php endif; ?>
<?php if ($period['reopen_reason'] && $status === 'draft'): ?>
    <div class="mt-3"><?= alert('info', (string) $period['reopen_reason'], t('finance.reopened_title')) ?></div>
<?php endif; ?>
  </div>
</section>

<?php if ($totals !== null): ?>
<div class="stats mb-4">
  <div class="stat"><span class="stat-icon"><?= icon('users') ?></span><div><p class="stat-label"><?= e(t('finance.stat_people')) ?></p><p class="stat-value"><?= (int) $totals['people'] ?></p></div></div>
  <div class="stat"><span class="stat-icon"><?= icon('peso-sign') ?></span><div><p class="stat-label"><?= e(t('finance.stat_gross')) ?></p><p class="stat-value"><?= e(money($totals['gross'])) ?></p></div></div>
  <div class="stat"><span class="stat-icon warning"><?= icon('file-invoice') ?></span><div><p class="stat-label"><?= e(t('finance.stat_deductions')) ?></p><p class="stat-value"><?= e(money($totals['deductions'])) ?></p></div></div>
  <div class="stat"><span class="stat-icon success"><?= icon('wallet') ?></span><div><p class="stat-label"><?= e(t('finance.stat_net')) ?></p><p class="stat-value"><?= e(money($totals['net'])) ?></p></div></div>
  <div class="stat"><span class="stat-icon info"><?= icon('landmark') ?></span><div><p class="stat-label"><?= e(t('finance.stat_employer')) ?></p><p class="stat-value"><?= e(money($totals['employer_share'])) ?></p><p class="stat-meta"><?= e(t('finance.stat_employer_help')) ?></p></div></div>
</div>
<?php endif; ?>

<div class="grid-main">
  <div class="stack">
<?php if ($editable && $isFinance): ?>
    <section class="card">
      <div class="card-head">
        <p class="card-title"><?= icon('clipboard-check') ?> <?= e(t('finance.checklist_title')) ?></p>
      </div>
      <div class="card-body">
<?php if ($entries === []): ?>
        <?= alert('info', t('finance.not_computed_text'), t('finance.not_computed_title')) ?>
<?php else: ?>
        <form method="post" action="<?= e(url('finance/period.php', ['id' => $periodId])) ?>" id="submit-form" class="stack-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="submit">
<?php if ($warnings === []): ?>
          <p class="muted"><?= e(t('finance.checklist_clear')) ?></p>
<?php else: ?>
          <p class="muted small"><?= e(t('finance.checklist_help')) ?></p>
<?php foreach ($warnings as $code => $count): ?>
          <label class="row">
            <input type="checkbox" name="ack[]" value="<?= e((string) $code) ?>" required>
            <span><?= e(t('payroll.warn_' . $code)) ?> <span class="muted small">(<?= (int) $count ?>)</span></span>
          </label>
<?php endforeach; ?>
<?php endif; ?>
        </form>
<?php endif; ?>
      </div>
      <div class="card-foot">
        <?= action_form(url('finance/period.php', ['id' => $periodId]), ['action' => 'compute'], $entries === [] ? t('finance.compute') : t('finance.recompute'), $entries === [] ? 'primary' : 'secondary', null, 'calculator', '') ?>
<?php if ($entries !== []): ?>
        <button type="submit" form="submit-form" class="btn btn-primary"><?= icon('paper-plane') ?><span><?= e(t('finance.submit')) ?></span></button>
<?php endif; ?>
      </div>
    </section>
<?php elseif ($editable && $isOwner): ?>
    <section class="card">
      <div class="card-body"><?= alert('info', t('finance.owner_wait_compute'), t('finance.owner_wait_title')) ?></div>
    </section>
<?php endif; ?>

<?php if ($status === 'submitted'): ?>
    <section class="card">
      <div class="card-head"><p class="card-title"><?= icon('user-check') ?> <?= e(t('finance.approval_title')) ?></p></div>
      <div class="card-body">
<?php if ($isOwner): ?>
        <p class="muted mb-3"><?= e(t('finance.approval_help')) ?></p>
        <div class="row wrap">
          <?= action_form(url('finance/period.php', ['id' => $periodId]), ['action' => 'approve'], t('finance.approve'), 'primary', t('finance.approve_confirm'), 'circle-check', '') ?>
        </div>
        <form method="post" action="<?= e(url('finance/period.php', ['id' => $periodId])) ?>" class="stack-sm mt-4">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="return">
          <label class="label" for="return-note"><?= e(t('finance.return_label')) ?></label>
          <textarea id="return-note" name="note" class="input textarea" rows="2" required minlength="5" maxlength="500"></textarea>
          <p class="field-help"><?= e(t('finance.return_help')) ?></p>
          <div><button type="submit" class="btn btn-secondary"><?= icon('rotate-left') ?><span><?= e(t('finance.return')) ?></span></button></div>
        </form>
<?php else: ?>
        <?= alert('info', t('finance.submitted_wait'), t('finance.submitted_title')) ?>
<?php endif; ?>
      </div>
    </section>
<?php elseif ($status === 'finalized'): ?>
    <section class="card">
      <div class="card-head"><p class="card-title"><?= icon('paper-plane') ?> <?= e(t('finance.release_title')) ?></p></div>
      <div class="card-body">
<?php if ($isFinance && $totals !== null): ?>
        <p class="muted mb-3"><?= e(t('finance.release_help')) ?></p>
        <?= action_form(url('finance/period.php', ['id' => $periodId]), ['action' => 'release'], t('finance.release'), 'primary', t('finance.release_confirm', ['count' => (int) $totals['people'], 'total' => money($totals['net'])]), 'paper-plane', '') ?>
<?php else: ?>
        <?= alert('info', t('finance.approved_wait'), t('finance.approved_title')) ?>
<?php endif; ?>
      </div>
    </section>
<?php elseif ($status === 'released'): ?>
    <section class="card">
      <div class="card-body">
        <?= alert('success', t('finance.released_text', ['when' => fmt_datetime((string) $period['released_at'])]), t('finance.released_title')) ?>
<?php if ($isOwner): ?>
        <form method="post" action="<?= e(url('finance/period.php', ['id' => $periodId])) ?>" class="stack-sm mt-4" data-confirm="<?= e(t('finance.reopen_confirm')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="reopen">
          <label class="label" for="reopen-reason"><?= e(t('finance.reopen_label')) ?></label>
          <textarea id="reopen-reason" name="reason" class="input textarea" rows="2" required minlength="10" maxlength="500"></textarea>
          <p class="field-help"><?= e(t('finance.reopen_help')) ?></p>
          <div><button type="submit" class="btn btn-danger"><?= icon('lock-open') ?><span><?= e(t('finance.reopen')) ?></span></button></div>
        </form>
<?php endif; ?>
      </div>
    </section>
<?php endif; ?>

    <section class="card">
      <div class="card-head">
        <p class="card-title"><?= icon('table-list') ?> <?= e(t('finance.entries_title')) ?></p>
        <p class="card-sub"><?= e(t('finance.entries_help')) ?></p>
      </div>
<?php if ($entries === []): ?>
      <div class="card-body"><?= empty_state('table-list', t('finance.entries_none_title'), t('finance.entries_none_text')) ?></div>
<?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th scope="col"><?= e(t('finance.col_employee')) ?></th>
              <th scope="col"><?= e(t('finance.col_station')) ?></th>
              <th scope="col" class="num"><?= e(t('finance.col_days')) ?></th>
              <th scope="col" class="num"><?= e(t('finance.col_late')) ?></th>
              <th scope="col" class="num"><?= e(t('finance.col_overtime')) ?></th>
              <th scope="col" class="num"><?= e(t('finance.col_holiday')) ?></th>
              <th scope="col" class="num"><?= e(t('finance.col_adjust')) ?></th>
              <th scope="col" class="num"><?= e(t('finance.col_deductions')) ?></th>
              <th scope="col" class="num"><?= e(t('finance.col_net')) ?></th>
              <th scope="col"><span class="sr-only"><?= e(t('common.actions')) ?></span></th>
            </tr>
          </thead>
          <tbody>
<?php foreach ($entries as $en):
        $uid = (int) $en['user_id'];
        $adj = $adjustments[$uid] ?? [];
        $href = url('finance/entry.php', ['id' => (int) $en['id']]);
        $warnCount = count(Payroll::entryWarnings($en));
?>
            <tr class="row-link" data-href="<?= e($href) ?>">
              <td>
                <a class="list-title" href="<?= e($href) ?>"><?= e((string) $en['full_name']) ?></a>
<?php if ((int) $en['is_final_pay'] === 1): ?>
                <span class="badge badge-accent"><?= e(t('payslip.final_pay')) ?></span>
<?php endif; ?>
              </td>
              <td class="muted small"><?= e((string) ($en['station_name'] ?? '—')) ?></td>
              <td class="num"><?= e(num($en['present_days'], 1)) ?></td>
              <td class="num"><?= e(minutes_label((int) $en['late_minutes'])) ?></td>
              <td class="num"><?= e(money($en['ot_pay'])) ?><span class="tiny muted block"><?= e(minutes_label((int) $en['ot_minutes'])) ?></span></td>
              <td class="num"><?= e(money($en['holiday_pay'])) ?></td>
              <td class="num">
                <span class="<?= ($adj['earning'] ?? 0) > 0 ? 'text-success' : '' ?>">+<?= e(money($adj['earning'] ?? 0, false)) ?></span>
                / <span class="<?= ($adj['deduction'] ?? 0) > 0 ? 'text-danger' : '' ?>">−<?= e(money($adj['deduction'] ?? 0, false)) ?></span>
              </td>
              <td class="num"><?= e(money($en['total_deductions'])) ?></td>
              <td class="num">
                <span class="strong"><?= e(money($en['net_pay'])) ?></span>
<?php if ($warnCount > 0): ?>
                <span class="badge badge-warning" title="<?= e(t('finance.entry_warnings_count', ['count' => $warnCount])) ?>"><?= icon('triangle-exclamation') ?> <?= $warnCount ?></span>
<?php endif; ?>
              </td>
              <td class="num"><?= button_link($href, t('finance.open_entry'), 'secondary', 'arrow-right', 'btn-sm') ?></td>
            </tr>
<?php endforeach; ?>
          </tbody>
        </table>
      </div>
<?php endif; ?>
    </section>
  </div>

  <aside class="stack">
    <section class="card">
      <div class="card-head"><p class="card-title"><?= icon('triangle-exclamation') ?> <?= e(t('finance.warnings_title')) ?></p></div>
      <div class="card-body">
<?php if ($entries === []): ?>
        <p class="muted small"><?= e(t('finance.not_computed_title')) ?></p>
<?php elseif ($warnings === []): ?>
        <p class="muted"><?= e(t('finance.warnings_none')) ?></p>
<?php else: ?>
        <ul class="stack-sm">
<?php foreach ($warnings as $code => $count): ?>
          <li class="row between"><span><?= e(t('payroll.warn_' . $code)) ?></span><span class="badge badge-warning"><?= (int) $count ?></span></li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><p class="card-title"><?= icon('clock-rotate-left') ?> <?= e(t('finance.timeline_title')) ?></p></div>
<?php if ($timeline === []): ?>
      <div class="card-body"><p class="muted small"><?= e(t('finance.timeline_none')) ?></p></div>
<?php else: ?>
      <ul class="list">
<?php foreach ($timeline as $ev): ?>
        <li class="list-item">
          <div class="list-main">
            <div class="list-title"><?= e(t('event.' . $ev['event'])) ?></div>
            <div class="list-sub"><?= e((string) $ev['message']) ?></div>
            <div class="list-sub"><?= e(fmt_datetime((string) $ev['created_at'])) ?><?= $ev['actor_name'] ? ' · ' . e((string) $ev['actor_name']) : '' ?></div>
          </div>
          <?= status_badge('log', (string) $ev['result']) ?>
        </li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>
    </section>
  </aside>
</div>
<?php page_end();
