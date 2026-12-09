<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Owner's approvals inbox (docs/system-flow.md 12.4): payroll, leave over 3 days, cash advances,
// holidays, and the items of Admins (corrections, overtime, shift swaps). The rules are in the lib/ classes,
// so the Owner cannot decide an item that is not theirs to decide.
$user = require_role('owner');
$me = (int) $user['id'];

if (is_post()) {
    $action = input('action');
    $id = input_int('id');
    $note = input('note');
    $err = null;
    switch ($action) {
        case 'payroll_approve':
            $err = Payroll::approve($id, $user);
            break;
        case 'payroll_return':
            $err = Payroll::returnToFinance($id, $user, $note);
            break;
        case 'advance_approve':
            $err = Payroll::decideAdvance($user, $id, true, $note);
            break;
        case 'advance_reject':
            $err = Payroll::decideAdvance($user, $id, false, $note);
            break;
        case 'holiday_approve':
            $err = Holidays::decide($user, $id, true);
            break;
        case 'holiday_reject':
            $err = Holidays::decide($user, $id, false);
            break;
        case 'correction_approve':
            $err = Attendance::decideCorrection($me, $id, true, $note);
            break;
        case 'correction_reject':
            $err = Attendance::decideCorrection($me, $id, false, $note);
            break;
        case 'ot_approve':
            $err = Attendance::decideOvertime($me, $id, true, input_int('minutes'), $note);
            break;
        case 'ot_reject':
            $err = Attendance::decideOvertime($me, $id, false, 0, $note);
            break;
        case 'swap_approve':
            $err = Swaps::decide($user, $id, true, $note);
            break;
        case 'swap_reject':
            $err = Swaps::decide($user, $id, false, $note);
            break;
        default:
            $err = 'common.err_not_found';
    }
    flash($err === null ? 'success' : 'error', $err === null ? t('approvals.done') : t($err));
    redirect('owner/approvals.php');
}

$payroll = DB::all(
    "SELECT p.*, u.full_name AS submitter FROM payroll_periods p LEFT JOIN users u ON u.id = p.submitted_by
     WHERE p.status = 'submitted' ORDER BY p.period_start"
);
$leave = DB::all(
    "SELECT lr.id, lr.start_date, lr.end_date, lr.days, lr.half_day, lt.name_en, lt.name_tl, u.full_name, u.role
     FROM leave_requests lr
     JOIN users u ON u.id = lr.user_id
     JOIN leave_types lt ON lt.id = lr.leave_type_id
     WHERE lr.status = 'waiting_owner' ORDER BY lr.start_date"
);
$advances = DB::all(
    "SELECT ca.*, u.full_name, r.full_name AS requester_name
     FROM cash_advances ca
     JOIN users u ON u.id = ca.user_id
     LEFT JOIN users r ON r.id = ca.requested_by
     WHERE ca.status = 'pending' ORDER BY ca.created_at"
);
$holidays = DB::all("SELECT h.*, u.full_name AS creator FROM holidays h LEFT JOIN users u ON u.id = h.created_by WHERE h.status = 'pending' ORDER BY h.holiday_date");
$corrections = DB::all(
    "SELECT c.*, u.full_name
     FROM attendance_corrections c JOIN users u ON u.id = c.user_id
     WHERE c.status = 'pending' AND u.role = 'admin' ORDER BY c.created_at"
);
$overtime = DB::all(
    "SELECT a.id, a.work_date, a.ot_minutes, a.time_in, a.time_out, u.full_name
     FROM attendance a JOIN users u ON u.id = a.user_id
     WHERE a.ot_status = 'pending' AND u.role = 'admin' ORDER BY a.work_date"
);
$swaps = DB::all(
    "SELECT s.*, ra.full_name AS requester_name, pb.full_name AS partner_name
     FROM shift_swaps s
     JOIN users ra ON ra.id = s.requester_id
     JOIN users pb ON pb.id = s.partner_id
     WHERE s.status = 'pending_admin' AND (ra.role = 'admin' OR pb.role = 'admin')
     ORDER BY s.swap_date"
);

$total = count($payroll) + count($leave) + count($advances) + count($holidays) + count($corrections) + count($overtime) + count($swaps);

page_start([
    'title' => t('nav.approvals'),
    'subtitle' => t('approvals.subtitle'),
    'active' => 'approvals',
    'user' => $user,
]);

/**
 * Approve and reject buttons that post one action with the item id. The note is optional in the form:
 * the rule function checks it (a rejection needs a reason), so approving never needs a note.
 */
$decide = static function (int $id, string $approveAction, string $rejectAction, bool $unused = false, string $noteLabel = ''): string {
    $html = '<form method="post" action="' . e(url('owner/approvals.php')) . '" class="stack-sm">' . csrf_field()
        . '<input type="hidden" name="id" value="' . $id . '">';
    if ($noteLabel !== '') {
        $html .= '<label class="label" for="note-' . $id . '-' . e($rejectAction) . '">' . e($noteLabel) . '</label>'
            . '<textarea id="note-' . $id . '-' . e($rejectAction) . '" name="note" class="input textarea" rows="2" maxlength="500"></textarea>';
    }
    $html .= '<div class="btn-row">'
        . '<button type="submit" name="action" value="' . e($approveAction) . '" class="btn btn-primary btn-sm">' . icon('circle-check') . '<span>' . e(t('common.approve')) . '</span></button>'
        . '<button type="submit" name="action" value="' . e($rejectAction) . '" class="btn btn-secondary btn-sm">' . icon('circle-xmark') . '<span>' . e(t('common.reject')) . '</span></button>'
        . '</div></form>';
    return $html;
};
?>
<?php if ($total === 0): ?>
<section class="card">
  <div class="card-body"><?= empty_state('inbox', t('approvals.none_title'), t('approvals.none_text')) ?></div>
</section>
<?php endif; ?>

<?php if ($payroll !== []): ?>
<section class="card mb-4">
  <div class="card-head"><p class="card-title"><?= icon('money-check-dollar') ?> <?= e(t('approvals.payroll_title')) ?> <span class="badge badge-info"><?= count($payroll) ?></span></p></div>
  <ul class="list">
<?php foreach ($payroll as $p):
        $totals = Payroll::totals((int) $p['id']);
?>
    <li class="list-item">
      <div class="list-main">
        <a class="list-title" href="<?= e(url('finance/period.php', ['id' => (int) $p['id']])) ?>"><?= e(Payroll::periodLabel($p)) ?></a>
        <div class="list-sub"><?= e(t('approvals.payroll_help', ['people' => $totals['people'], 'net' => money($totals['net']), 'by' => (string) ($p['submitter'] ?? '—'), 'when' => fmt_datetime((string) $p['submitted_at'])])) ?></div>
      </div>
      <div class="list-side" style="min-width:min(100%,300px)">
        <?= $decide((int) $p['id'], 'payroll_approve', 'payroll_return', true, t('approvals.return_note')) ?>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($leave !== []): ?>
<section class="card mb-4">
  <div class="card-head"><p class="card-title"><?= icon('umbrella-beach') ?> <?= e(t('approvals.leave_title')) ?> <span class="badge badge-info"><?= count($leave) ?></span></p></div>
  <ul class="list">
<?php foreach ($leave as $l): ?>
    <li class="list-item">
      <div class="list-main">
        <a class="list-title" href="<?= e(url('admin/leave-view.php', ['id' => (int) $l['id']])) ?>"><?= e((string) $l['full_name']) ?> · <?= e(leave_type_name($l)) ?></a>
        <div class="list-sub"><?= e(t('approvals.leave_help', ['from' => fmt_date((string) $l['start_date']), 'to' => fmt_date((string) $l['end_date']), 'days' => num((float) $l['days'], 1)])) ?></div>
      </div>
      <?= button_link(url('admin/leave-view.php', ['id' => (int) $l['id']]), t('approvals.review'), 'secondary', 'arrow-right', 'btn-sm') ?>
    </li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($advances !== []): ?>
<section class="card mb-4">
  <div class="card-head"><p class="card-title"><?= icon('hand-holding-dollar') ?> <?= e(t('approvals.advances_title')) ?> <span class="badge badge-info"><?= count($advances) ?></span></p></div>
  <ul class="list">
<?php foreach ($advances as $a): ?>
    <li class="list-item">
      <div class="list-main">
        <div class="list-title"><?= e((string) $a['full_name']) ?> · <?= e(money($a['amount'])) ?></div>
        <div class="list-sub"><?= e(t('approvals.advance_help', ['installments' => (int) $a['installments'], 'each' => money($a['installment_amount'])])) ?></div>
        <div class="list-sub"><?= e((string) $a['reason']) ?> · <?= e(t('approvals.requested_by', ['name' => (string) ($a['requester_name'] ?? '—')])) ?></div>
      </div>
      <div class="list-side" style="min-width:min(100%,300px)">
        <?= $decide((int) $a['id'], 'advance_approve', 'advance_reject', true, t('approvals.reject_note')) ?>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($holidays !== []): ?>
<section class="card mb-4">
  <div class="card-head"><p class="card-title"><?= icon('calendar-check') ?> <?= e(t('approvals.holidays_title')) ?> <span class="badge badge-info"><?= count($holidays) ?></span></p></div>
  <ul class="list">
<?php foreach ($holidays as $h): ?>
    <li class="list-item">
      <div class="list-main">
        <div class="list-title"><?= e((string) $h['name']) ?> · <?= e(fmt_date((string) $h['holiday_date'], 'M j, Y')) ?></div>
        <div class="list-sub"><?= e(t('holidays.type_' . $h['type'])) ?> · <?= e(t('approvals.requested_by', ['name' => (string) ($h['creator'] ?? '—')])) ?></div>
      </div>
      <div class="list-side">
        <?= $decide((int) $h['id'], 'holiday_approve', 'holiday_reject') ?>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($corrections !== []): ?>
<section class="card mb-4">
  <div class="card-head"><p class="card-title"><?= icon('pen-to-square') ?> <?= e(t('approvals.corrections_title')) ?> <span class="badge badge-info"><?= count($corrections) ?></span></p></div>
  <ul class="list">
<?php foreach ($corrections as $c): ?>
    <li class="list-item">
      <div class="list-main">
        <div class="list-title"><?= e((string) $c['full_name']) ?> · <?= e(fmt_date((string) $c['work_date'])) ?> · <?= e(t('punch.' . $c['punch_type'])) ?></div>
        <div class="list-sub"><?= e(t('approvals.requested_time', ['time' => fmt_datetime((string) $c['requested_time'])])) ?></div>
        <div class="list-sub"><?= e((string) $c['reason']) ?></div>
<?php if ($c['evidence_path']): ?>
        <a class="small" href="<?= e(url('file.php', ['kind' => 'evidence', 'id' => (int) $c['id']])) ?>"><?= icon('paperclip') ?> <?= e(t('approvals.view_evidence')) ?></a>
<?php endif; ?>
      </div>
      <div class="list-side" style="min-width:min(100%,300px)">
        <?= $decide((int) $c['id'], 'correction_approve', 'correction_reject', false, t('approvals.reject_note')) ?>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($overtime !== []): ?>
<section class="card mb-4">
  <div class="card-head"><p class="card-title"><?= icon('clock') ?> <?= e(t('approvals.overtime_title')) ?> <span class="badge badge-info"><?= count($overtime) ?></span></p></div>
  <ul class="list">
<?php foreach ($overtime as $o): ?>
    <li class="list-item">
      <div class="list-main">
        <div class="list-title"><?= e((string) $o['full_name']) ?> · <?= e(fmt_date((string) $o['work_date'])) ?></div>
        <div class="list-sub"><?= e(t('approvals.overtime_help', ['in' => fmt_time((string) $o['time_in']), 'out' => fmt_time((string) $o['time_out']), 'minutes' => minutes_label((int) $o['ot_minutes'])])) ?></div>
      </div>
      <form method="post" action="<?= e(url('owner/approvals.php')) ?>" class="list-side stack-sm">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
        <label class="small" for="minutes-<?= (int) $o['id'] ?>"><?= e(t('approvals.minutes_label')) ?></label>
        <input id="minutes-<?= (int) $o['id'] ?>" name="minutes" type="number" min="0" max="<?= (int) $o['ot_minutes'] ?>" value="<?= (int) $o['ot_minutes'] ?>" class="input" style="max-width:120px">
        <div class="btn-row">
          <button type="submit" name="action" value="ot_approve" class="btn btn-primary btn-sm"><?= icon('circle-check') ?><span><?= e(t('common.approve')) ?></span></button>
          <button type="submit" name="action" value="ot_reject" class="btn btn-secondary btn-sm"><?= icon('circle-xmark') ?><span><?= e(t('common.reject')) ?></span></button>
        </div>
      </form>
    </li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($swaps !== []): ?>
<section class="card mb-4">
  <div class="card-head"><p class="card-title"><?= icon('right-left') ?> <?= e(t('approvals.swaps_title')) ?> <span class="badge badge-info"><?= count($swaps) ?></span></p></div>
  <ul class="list">
<?php foreach ($swaps as $s): ?>
    <li class="list-item">
      <div class="list-main">
        <div class="list-title"><?= e((string) $s['requester_name']) ?> ⇄ <?= e((string) $s['partner_name']) ?></div>
        <div class="list-sub"><?= e(fmt_date((string) $s['swap_date'])) ?><?= $s['reason'] ? ' · ' . e((string) $s['reason']) : '' ?></div>
      </div>
      <div class="list-side" style="min-width:min(100%,300px)">
        <?= $decide((int) $s['id'], 'swap_approve', 'swap_reject', false, t('approvals.reject_note')) ?>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php page_end();
