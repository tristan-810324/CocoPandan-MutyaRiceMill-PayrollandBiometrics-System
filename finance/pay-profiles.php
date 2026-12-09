<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Pay profiles (docs/system-flow.md 3.4, 12.3, 13): daily rate, allowance, bank and government numbers.
// Owner and Finance see the full numbers (stored encrypted); the numbers are never prefilled in the form.
$user = require_role('finance', 'owner');
$q = trim(query('q'));
$page = page_number();
$perPage = 25;
$where = "u.role IN ('admin','finance','employee') AND u.status <> 'deactivated'";
$params = [];
if ($q !== '') {
    $where .= ' AND (u.full_name LIKE ? OR e.employee_code LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$total = (int) DB::value("SELECT COUNT(*) FROM users u JOIN employees e ON e.user_id = u.id WHERE $where", $params);
$rows = DB::all(
    "SELECT u.id, u.full_name, u.role, e.employee_code, e.daily_rate, e.allowance_per_day, e.bank_name,
            e.sss_last4, e.philhealth_last4, e.pagibig_last4, e.tin_last4, e.bank_last4,
            e.sss_no_enc, e.philhealth_no_enc, e.pagibig_no_enc, e.tin_enc, e.bank_account_enc,
            s.name AS station_name
     FROM users u
     JOIN employees e ON e.user_id = u.id
     LEFT JOIN stations s ON s.id = e.station_id
     WHERE $where
     ORDER BY u.full_name
     LIMIT " . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
    $params
);

$idFields = [
    'sss_no' => ['label' => 'pay.sss_no', 'last' => 'sss_last4'],
    'philhealth_no' => ['label' => 'pay.philhealth_no', 'last' => 'philhealth_last4'],
    'pagibig_no' => ['label' => 'pay.pagibig_no', 'last' => 'pagibig_last4'],
    'tin' => ['label' => 'pay.tin', 'last' => 'tin_last4'],
    'bank_account' => ['label' => 'pay.bank', 'last' => 'bank_last4'],
];

// Edit one person (save with POST)
$formErrors = [];
$editId = query_int('user');
$target = null;
if (is_post()) {
    $editId = input_int('user_id');
    $target = Employees::find($editId);
    if ($target === null || $target['employee_code'] === null || !Employees::canEditPay($user, $target)) {
        abort(404);
    }
    $in = [
        'daily_rate' => input('daily_rate'),
        'allowance_per_day' => input('allowance_per_day', '0'),
        'bank_name' => input('bank_name'),
    ];
    foreach (array_keys($idFields) as $field) {
        $in[$field] = input($field);
        $in['clear_' . $field] = input('clear_' . $field) === '1' ? '1' : '';
    }
    $result = Employees::updatePay($user, $editId, $in);
    if ($result === []) {
        flash('success', t('finance.pay_saved'));
        redirect('finance/pay-profiles.php', array_filter(['q' => $q, 'page' => $page > 1 ? $page : null]));
    }
    $formErrors = $result;
    $oldValues = $in;
} elseif ($editId > 0) {
    $target = Employees::find($editId);
    if ($target === null || $target['employee_code'] === null || !Employees::canEditPay($user, $target)) {
        abort(404);
    }
}
$oldValues ??= $target !== null ? [
    'daily_rate' => (string) $target['daily_rate'],
    'allowance_per_day' => (string) $target['allowance_per_day'],
    'bank_name' => (string) ($target['bank_name'] ?? ''),
] : [];

page_start([
    'title' => t('nav.pay_profiles'),
    'subtitle' => t('finance.profiles_subtitle'),
    'active' => 'pay_profiles',
    'user' => $user,
]);
?>
<?php if ($target !== null): ?>
<section class="card mb-4">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('id-card') ?> <?= e(t('finance.profile_edit_title', ['name' => (string) $target['full_name']])) ?></p>
      <p class="card-sub"><?= e(t('finance.profile_edit_help')) ?></p>
    </div>
    <?= button_link(url('finance/pay-profiles.php', array_filter(['q' => $q, 'page' => $page > 1 ? $page : null])), t('common.close'), 'secondary', 'xmark', 'btn-sm') ?>
  </div>
  <form method="post" action="<?= e(url('finance/pay-profiles.php', array_filter(['q' => $q]))) ?>" class="card-body stack" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="user_id" value="<?= (int) $target['id'] ?>">
    <?= error_summary($formErrors) ?>
    <div class="grid-2">
      <?= field_input('daily_rate', t('finance.field_daily_rate'), (string) ($oldValues['daily_rate'] ?? ''), $formErrors, ['required' => true, 'inputmode' => 'decimal'], t('finance.field_daily_rate_help')) ?>
      <?= field_input('allowance_per_day', t('finance.field_allowance'), (string) ($oldValues['allowance_per_day'] ?? '0'), $formErrors, ['inputmode' => 'decimal'], t('finance.field_allowance_help')) ?>
    </div>
    <?= field_input('bank_name', t('finance.field_bank_name'), (string) ($oldValues['bank_name'] ?? ''), $formErrors, ['maxlength' => 80]) ?>
    <div class="grid-2">
<?php foreach ($idFields as $field => $def):
        $last = $target[$def['last']] ?? null;
        $placeholder = $last ? t('finance.masked_now', ['last4' => (string) $last]) : t('finance.not_set');
?>
      <div>
        <?= field_input($field, t((string) $def['label']), '', $formErrors, ['placeholder' => $placeholder, 'autocomplete' => 'off', 'inputmode' => 'numeric'], t('finance.id_help')) ?>
<?php if ($last): ?>
        <label class="row small mt-2"><input type="checkbox" name="clear_<?= e($field) ?>" value="1"> <span><?= e(t('finance.remove_number')) ?></span></label>
<?php endif; ?>
      </div>
<?php endforeach; ?>
    </div>
    <div class="row wrap">
      <button type="submit" class="btn btn-primary"><?= icon('floppy-disk') ?><span><?= e(t('common.save_changes')) ?></span></button>
    </div>
  </form>
</section>
<?php endif; ?>

<section class="card">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('id-card') ?> <?= e(t('finance.profiles_title')) ?></p>
      <p class="card-sub"><?= e(t('finance.profiles_count', ['count' => $total])) ?></p>
    </div>
    <form method="get" action="<?= e(url('finance/pay-profiles.php')) ?>" class="row wrap" role="search">
      <input type="search" name="q" class="input" value="<?= e($q) ?>" placeholder="<?= e(t('finance.search_placeholder')) ?>" aria-label="<?= e(t('common.search')) ?>">
      <button type="submit" class="btn btn-secondary btn-sm"><?= icon('magnifying-glass') ?><span><?= e(t('common.search')) ?></span></button>
    </form>
  </div>
<?php if ($rows === []): ?>
  <div class="card-body"><?= empty_state('id-card', t('finance.profiles_none_title'), $q !== '' ? t('common.no_match') : t('finance.profiles_none_text')) ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col"><?= e(t('finance.col_code')) ?></th>
          <th scope="col"><?= e(t('finance.col_employee')) ?></th>
          <th scope="col"><?= e(t('finance.col_station')) ?></th>
          <th scope="col" class="num"><?= e(t('finance.field_daily_rate')) ?></th>
          <th scope="col" class="num"><?= e(t('finance.field_allowance')) ?></th>
          <th scope="col"><?= e(t('pay.sss_no')) ?></th>
          <th scope="col"><?= e(t('pay.philhealth_no')) ?></th>
          <th scope="col"><?= e(t('pay.pagibig_no')) ?></th>
          <th scope="col"><?= e(t('pay.tin')) ?></th>
          <th scope="col"><span class="sr-only"><?= e(t('common.edit')) ?></span></th>
        </tr>
      </thead>
      <tbody>
<?php foreach ($rows as $r):
        $href = url('finance/pay-profiles.php', array_filter(['user' => (int) $r['id'], 'q' => $q, 'page' => $page > 1 ? $page : null]));
?>
        <tr>
          <td class="muted small"><?= e((string) $r['employee_code']) ?></td>
          <td><a class="list-title" href="<?= e($href) ?>"><?= e((string) $r['full_name']) ?></a></td>
          <td class="muted small"><?= e((string) ($r['station_name'] ?? '—')) ?></td>
          <td class="num"><?= e(money($r['daily_rate'])) ?></td>
          <td class="num"><?= e(money($r['allowance_per_day'])) ?></td>
          <td class="small"><?= e(Employees::sensitive($r, 'sss_no', $user)) ?></td>
          <td class="small"><?= e(Employees::sensitive($r, 'philhealth_no', $user)) ?></td>
          <td class="small"><?= e(Employees::sensitive($r, 'pagibig_no', $user)) ?></td>
          <td class="small"><?= e(Employees::sensitive($r, 'tin', $user)) ?></td>
          <td class="num"><?= button_link($href, t('common.edit'), 'secondary', 'pen', 'btn-sm') ?></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-body"><?= pagination($total, $perPage, $page) ?></div>
<?php endif; ?>
</section>
<?php page_end();
