<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// One person's pay in one period (docs/system-flow.md 7.2 to 7.4): the breakdown, the warnings for
// this person, and the adjustments (allowances, bonuses, damage deductions) that Finance adds or removes
// while the period is still open or in draft. Every change is logged and recomputes this person's pay.
$user = require_role('finance', 'owner');
$entryId = query_int('id');
$entry = $entryId > 0 ? DB::one(
    "SELECT e.*, u.full_name, u.email, s.name AS station_name
     FROM payroll_entries e
     JOIN users u ON u.id = e.user_id
     LEFT JOIN employees emp ON emp.user_id = e.user_id
     LEFT JOIN stations s ON s.id = emp.station_id
     WHERE e.id = ?",
    [$entryId]
) : null;
if ($entry === null) {
    abort(404);
}
$periodId = (int) $entry['period_id'];
$uid = (int) $entry['user_id'];
$period = Payroll::period($periodId);
if ($period === null) {
    abort(404);
}
$isFinance = $user['role'] === 'finance';
$editable = $isFinance && in_array((string) $period['status'], Payroll::EDITABLE, true);

$formErrors = [];
$old = ['direction' => 'earning', 'category' => 'adjustment', 'description' => '', 'reason' => ''];
$oldAmount = '';

if (is_post()) {
    if (!$isFinance) {
        abort(403);
    }
    $action = input('action');
    if ($action === 'add') {
        $old = [
            'direction' => input('direction'),
            'category' => input('category'),
            'description' => input('description'),
            'reason' => input('reason'),
        ];
        $oldAmount = input('amount');
        $res = Payroll::addItem($user, $periodId, $uid, $old['direction'], $old['category'], $old['description'], input_decimal('amount'), $old['reason']);
        if ($res['ok']) {
            flash('success', t('finance.item_added'));
            redirect('finance/entry.php', ['id' => $entryId]);
        }
        $formErrors = $res['errors'];
    } elseif ($action === 'remove') {
        $itemId = input_int('item_id');
        $belongs = DB::one('SELECT id FROM payroll_items WHERE id = ? AND period_id = ? AND user_id = ?', [$itemId, $periodId, $uid]);
        if ($belongs === null) {
            abort(404);
        }
        $err = Payroll::removeItem($user, $itemId);
        flash($err === null ? 'success' : 'error', $err === null ? t('finance.item_removed') : t($err));
        redirect('finance/entry.php', ['id' => $entryId]);
    } else {
        abort(404);
    }
}

$lines = Payslip::lines($entry, I18n::lang());
$items = DB::all(
    'SELECT i.*, c.full_name AS creator_name FROM payroll_items i LEFT JOIN users c ON c.id = i.created_by
     WHERE i.period_id = ? AND i.user_id = ? ORDER BY i.id',
    [$periodId, $uid]
);
$warnings = Payroll::entryWarnings($entry);
$backHref = url('finance/period.php', ['id' => $periodId]);

page_start([
    'title' => (string) $entry['full_name'],
    'subtitle' => t('finance.entry_subtitle', ['period' => Payroll::periodLabel($period), 'station' => (string) ($entry['station_name'] ?? '—')]),
    'active' => 'payroll',
    'user' => $user,
    'back' => [$backHref, t('finance.back_to_period')],
]);
?>
<div class="row wrap mb-4">
  <?= status_badge('payroll', (string) $period['status']) ?>
  <?php if ((int) $entry['is_final_pay'] === 1): ?><span class="badge badge-accent"><?= e(t('payslip.final_pay')) ?></span><?php endif; ?>
  <span class="muted small"><?= e(t('finance.pay_date_label', ['date' => fmt_date((string) $period['pay_date'])])) ?></span>
</div>

<div class="grid-main">
  <div class="stack">
    <section class="card">
      <div class="card-head"><p class="card-title"><?= icon('file-invoice-dollar') ?> <?= e(t('finance.breakdown_title')) ?></p></div>
      <div class="card-body">
        <div class="grid-2">
          <div>
            <h2 class="small strong mb-2"><?= e(t('finance.earnings')) ?></h2>
            <table class="table">
              <tbody>
<?php foreach ($lines['earnings'] as [$label, $amount]): ?>
                <tr><td><?= e((string) $label) ?></td><td class="num"><?= e(money($amount)) ?></td></tr>
<?php endforeach; ?>
                <tr class="strong"><td><?= e(t('payslip.gross')) ?></td><td class="num"><?= e(money($lines['gross'])) ?></td></tr>
              </tbody>
            </table>
          </div>
          <div>
            <h2 class="small strong mb-2"><?= e(t('finance.deductions')) ?></h2>
            <table class="table">
              <tbody>
<?php if ($lines['deductions'] === []): ?>
                <tr><td class="muted"><?= e(t('payslip.no_deductions')) ?></td><td></td></tr>
<?php endif; ?>
<?php foreach ($lines['deductions'] as [$label, $amount]): ?>
                <tr><td><?= e((string) $label) ?></td><td class="num"><?= e(money($amount)) ?></td></tr>
<?php endforeach; ?>
                <tr class="strong"><td><?= e(t('payslip.total_deductions')) ?></td><td class="num"><?= e(money($lines['total_deductions'])) ?></td></tr>
              </tbody>
            </table>
          </div>
        </div>
        <div class="row between wrap mt-4 payslip-net">
          <span class="strong"><?= e(t('payslip.net_pay')) ?></span>
          <span class="stat-value"><?= e(money($lines['net'])) ?></span>
        </div>
      </div>
    </section>

    <section class="card">
      <div class="card-head">
        <p class="card-title"><?= icon('scale-balanced') ?> <?= e(t('finance.adjust_title')) ?></p>
        <p class="card-sub"><?= e(t('finance.adjust_help')) ?></p>
      </div>
<?php if ($items === []): ?>
      <div class="card-body"><p class="muted small"><?= e(t('finance.adjust_none')) ?></p></div>
<?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th scope="col"><?= e(t('finance.col_description')) ?></th>
              <th scope="col"><?= e(t('finance.col_category')) ?></th>
              <th scope="col"><?= e(t('finance.col_reason')) ?></th>
              <th scope="col" class="num"><?= e(t('common.amount')) ?></th>
              <th scope="col"><?= e(t('finance.col_by')) ?></th>
              <th scope="col"><span class="sr-only"><?= e(t('common.actions')) ?></span></th>
            </tr>
          </thead>
          <tbody>
<?php foreach ($items as $it): ?>
            <tr>
              <td><?= badge(t('finance.dir_' . $it['direction']), $it['direction'] === 'earning' ? 'success' : 'warning') ?> <?= e((string) $it['description']) ?></td>
              <td class="muted small"><?= e(t('finance.cat_' . $it['category'])) ?></td>
              <td class="small"><?= e((string) $it['reason']) ?></td>
              <td class="num"><?= e(money($it['amount'])) ?></td>
              <td class="muted small"><?= e((string) ($it['creator_name'] ?? '—')) ?><br><?= e(fmt_datetime((string) $it['created_at'])) ?></td>
              <td class="num">
<?php if ($editable): ?>
                <?= action_form(url('finance/entry.php', ['id' => $entryId]), ['action' => 'remove', 'item_id' => (int) $it['id']], t('common.remove'), 'danger', t('finance.remove_confirm'), 'trash-can') ?>
<?php endif; ?>
              </td>
            </tr>
<?php endforeach; ?>
          </tbody>
        </table>
      </div>
<?php endif; ?>
    </section>

<?php if ($editable): ?>
    <section class="card">
      <div class="card-head"><p class="card-title"><?= icon('plus') ?> <?= e(t('finance.add_title')) ?></p></div>
      <form method="post" action="<?= e(url('finance/entry.php', ['id' => $entryId])) ?>" class="card-body stack" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <?= error_summary($formErrors) ?>
        <div class="grid-2">
          <?= field_select('direction', t('finance.field_direction'), ['earning' => t('finance.dir_earning'), 'deduction' => t('finance.dir_deduction')], (string) $old['direction'], $formErrors, ['required' => true]) ?>
          <?= field_select('category', t('finance.field_category'), [
                'allowance' => t('finance.cat_allowance'),
                'bonus' => t('finance.cat_bonus'),
                'adjustment' => t('finance.cat_adjustment'),
                'damage' => t('finance.cat_damage'),
                'other' => t('finance.cat_other'),
              ], (string) $old['category'], $formErrors, ['required' => true]) ?>
        </div>
        <?= field_input('description', t('finance.field_description'), (string) $old['description'], $formErrors, ['required' => true, 'maxlength' => 120], t('finance.field_description_help')) ?>
        <?= field_input('amount', t('common.amount'), $oldAmount, $formErrors, ['required' => true, 'inputmode' => 'decimal', 'placeholder' => '0.00'], t('finance.field_amount_help')) ?>
        <?= field_textarea('reason', t('common.reason'), (string) $old['reason'], $formErrors, ['required' => true, 'maxlength' => 255, 'rows' => 2], t('finance.field_reason_help')) ?>
        <div><button type="submit" class="btn btn-primary"><?= icon('plus') ?><span><?= e(t('finance.add_button')) ?></span></button></div>
      </form>
    </section>
<?php endif; ?>
  </div>

  <aside class="stack">
    <section class="card">
      <div class="card-head"><p class="card-title"><?= icon('chart-column') ?> <?= e(t('finance.summary_title')) ?></p></div>
      <div class="card-body">
        <dl class="kv">
<?php foreach ($lines['summary'] as [$label, $value]): ?>
          <dt><?= e((string) $label) ?></dt><dd><?= e((string) $value) ?></dd>
<?php endforeach; ?>
        </dl>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><p class="card-title"><?= icon('triangle-exclamation') ?> <?= e(t('finance.warnings_title')) ?></p></div>
      <div class="card-body">
<?php if ($warnings === []): ?>
        <p class="muted"><?= e(t('finance.warnings_none')) ?></p>
<?php else: ?>
        <ul class="stack-sm">
<?php foreach ($warnings as $w): ?>
          <li class="row between"><span><?= e(t('payroll.warn_' . $w['code'])) ?></span><span class="badge badge-warning"><?= e((string) $w['count']) ?></span></li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
      </div>
    </section>
  </aside>
</div>
<?php page_end();
