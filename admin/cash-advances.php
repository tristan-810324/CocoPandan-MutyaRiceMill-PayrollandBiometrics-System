<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Cash advances (docs/system-flow.md 7.6, 12.2): Admin requests, the Owner approves, and the installments
// are deducted from the payroll periods automatically. Finance can view them. Rules: lib/Payroll.php.
$user = require_role('admin', 'owner', 'finance');
$me = (int) $user['id'];
$isAdmin = $user['role'] === 'admin';
$isOwner = $user['role'] === 'owner';
$formErrors = [];
$old = ['user_id' => '', 'amount' => '', 'installments' => '1', 'reason' => ''];

if (is_post()) {
    if (!$isAdmin && !$isOwner) {
        abort(403);
    }
    $action = input('action');
    if ($action === 'request' && $isAdmin) {
        $old = [
            'user_id' => input('user_id'),
            'amount' => input('amount'),
            'installments' => input('installments', '1'),
            'reason' => trim(input('reason')),
        ];
        $res = Payroll::requestAdvance($user, (int) $old['user_id'], input_decimal('amount'), (int) $old['installments'], $old['reason']);
        if ($res['ok']) {
            flash('success', t('cash.requested_ok'));
            redirect('admin/cash-advances.php');
        }
        $formErrors = $res['errors'];
    } elseif ($action === 'cancel' && $isAdmin) {
        $err = Payroll::cancelAdvance($user, input_int('id'));
        flash($err === null ? 'success' : 'error', $err === null ? t('cash.cancelled_ok') : t($err));
        redirect('admin/cash-advances.php');
    } elseif (($action === 'approve' || $action === 'reject') && $isOwner) {
        $err = Payroll::decideAdvance($user, input_int('id'), $action === 'approve', trim(input('note')));
        flash($err === null ? 'success' : 'error', $err === null ? t($action === 'approve' ? 'cash.approved_ok' : 'cash.rejected_ok') : t($err));
        redirect('admin/cash-advances.php');
    } else {
        abort(403);
    }
}

$where = $isAdmin ? 'WHERE ca.requested_by = ?' : '';
$params = $isAdmin ? [$me] : [];
$advances = DB::all(
    "SELECT ca.*, u.full_name, r.full_name AS requester_name, d.full_name AS decider_name
     FROM cash_advances ca
     JOIN users u ON u.id = ca.user_id
     LEFT JOIN users r ON r.id = ca.requested_by
     LEFT JOIN users d ON d.id = ca.decided_by
     $where
     ORDER BY FIELD(ca.status, 'pending', 'approved', 'paid', 'rejected', 'cancelled'), ca.created_at DESC
     LIMIT 200",
    $params
);
$people = $isAdmin
    ? DB::all("SELECT u.id, u.full_name, e.employee_code FROM users u JOIN employees e ON e.user_id = u.id
               WHERE u.status = 'active' AND u.role IN ('admin','finance','employee') AND u.id <> ? ORDER BY u.full_name", [$me])
    : [];
$personOptions = [];
foreach ($people as $p) {
    $personOptions[(string) $p['id']] = (string) $p['full_name'] . ' (' . (string) $p['employee_code'] . ')';
}

page_start([
    'title' => t('nav.cash_advances'),
    'subtitle' => $isAdmin ? t('cash.subtitle_admin') : t('cash.subtitle_owner'),
    'active' => 'cash_advances',
    'user' => $user,
]);
?>
<?php if ($isAdmin): ?>
<section class="card mb-4">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('hand-holding-dollar') ?> <?= e(t('cash.request_title')) ?></p>
      <p class="card-sub"><?= e(t('cash.request_help')) ?></p>
    </div>
  </div>
<?php if ($personOptions === []): ?>
  <div class="card-body"><?= empty_state('users', t('cash.no_people_title'), t('cash.no_people_text')) ?></div>
<?php else: ?>
  <form method="post" action="<?= e(url('admin/cash-advances.php')) ?>" class="card-body stack" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="request">
    <?= error_summary($formErrors) ?>
    <div class="grid-2">
      <?= field_select('user_id', t('cash.field_person'), $personOptions, (string) $old['user_id'], $formErrors, ['required' => true], '', t('common.choose')) ?>
      <?= field_input('amount', t('cash.field_amount'), (string) $old['amount'], $formErrors, ['required' => true, 'inputmode' => 'decimal'], t('cash.field_amount_help')) ?>
      <?= field_input('installments', t('cash.field_installments'), (string) $old['installments'], $formErrors, ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 2], t('cash.field_installments_help')) ?>
    </div>
    <?= field_textarea('reason', t('cash.field_reason'), (string) $old['reason'], $formErrors, ['required' => true, 'maxlength' => 255, 'rows' => 2]) ?>
    <div><button type="submit" class="btn btn-primary"><?= icon('paper-plane') ?><span><?= e(t('cash.request_button')) ?></span></button></div>
  </form>
<?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('list-check') ?> <?= e($isAdmin ? t('cash.mine_title') : t('cash.all_title')) ?></p>
      <p class="card-sub"><?= e(t('cash.list_help')) ?></p>
    </div>
  </div>
<?php if ($advances === []): ?>
  <div class="card-body"><?= empty_state('hand-holding-dollar', t('cash.none_title'), t('cash.none_text')) ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col"><?= e(t('cash.col_person')) ?></th>
          <th scope="col" class="num"><?= e(t('cash.col_amount')) ?></th>
          <th scope="col" class="num"><?= e(t('cash.col_installment')) ?></th>
          <th scope="col" class="num"><?= e(t('cash.col_balance')) ?></th>
          <th scope="col"><?= e(t('common.status')) ?></th>
          <th scope="col"><?= e(t('cash.col_requested')) ?></th>
          <th scope="col"><span class="sr-only"><?= e(t('common.actions')) ?></span></th>
        </tr>
      </thead>
      <tbody>
<?php foreach ($advances as $a):
        $balance = in_array((string) $a['status'], ['approved', 'paid'], true) ? Payroll::advanceBalance($a) : 0.0;
?>
        <tr>
          <td>
            <div class="list-title"><?= e((string) $a['full_name']) ?></div>
            <div class="tiny muted"><?= e((string) $a['reason']) ?></div>
<?php if ($a['decision_note']): ?>
            <div class="tiny muted"><?= e(t('cash.note_label')) ?>: <?= e((string) $a['decision_note']) ?></div>
<?php endif; ?>
          </td>
          <td class="num"><?= e(money($a['amount'])) ?></td>
          <td class="num"><?= e(money($a['installment_amount'])) ?><div class="tiny muted"><?= e(t('cash.of_installments', ['n' => (int) $a['installments']])) ?></div></td>
          <td class="num"><?= $a['status'] === 'approved' || $a['status'] === 'paid' ? e(money($balance)) : '—' ?></td>
          <td><?= status_badge('request', (string) $a['status']) ?></td>
          <td class="small muted"><?= e(fmt_date((string) $a['created_at'])) ?><?= $a['requester_name'] ? '<br>' . e((string) $a['requester_name']) : '' ?></td>
          <td class="num">
<?php if ($isAdmin && $a['status'] === 'pending' && (int) $a['requested_by'] === $me): ?>
            <?= action_form(url('admin/cash-advances.php'), ['action' => 'cancel', 'id' => (int) $a['id']], t('common.cancel'), 'secondary', t('cash.cancel_confirm'), 'xmark', 'sm') ?>
<?php elseif ($isOwner && $a['status'] === 'pending'): ?>
            <form method="post" action="<?= e(url('admin/cash-advances.php')) ?>" class="stack-sm" style="min-width:240px">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
              <textarea name="note" class="input textarea" rows="2" maxlength="255" aria-label="<?= e(t('cash.note_label')) ?>" placeholder="<?= e(t('cash.note_placeholder')) ?>"></textarea>
              <div class="btn-row" style="justify-content:flex-end">
                <button type="submit" name="action" value="approve" class="btn btn-primary btn-sm"><?= icon('circle-check') ?><span><?= e(t('common.approve')) ?></span></button>
                <button type="submit" name="action" value="reject" class="btn btn-secondary btn-sm"><?= icon('circle-xmark') ?><span><?= e(t('common.reject')) ?></span></button>
              </div>
            </form>
<?php endif; ?>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
</section>
<?php page_end();
