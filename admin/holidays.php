<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Holidays (docs/system-flow.md 7.2, 12.2): Admin enters the list of the year, the Owner approves it.
// Only approved holidays change pay (lib/Schedule.php and lib/Payroll.php read them).
$user = require_role('admin', 'owner');
$isAdmin = $user['role'] === 'admin';
$isOwner = $user['role'] === 'owner';
$year = min(2100, max(2000, query_int('year', (int) date('Y'))));
$formErrors = [];
$old = ['holiday_date' => '', 'name' => '', 'type' => 'regular'];

if (is_post()) {
    $action = input('action');
    if ($action === 'add') {
        if (!$isAdmin) {
            abort(403);
        }
        $old = ['holiday_date' => input('holiday_date'), 'name' => trim(input('name')), 'type' => input('type')];
        $res = Holidays::create($user, $old['holiday_date'], $old['name'], $old['type']);
        if ($res['ok']) {
            flash('success', t('holidays.added_ok'));
            redirect('admin/holidays.php', ['year' => (int) substr($old['holiday_date'], 0, 4)]);
        }
        $formErrors = $res['errors'];
    } elseif ($action === 'remove') {
        $err = Holidays::remove($user, input_int('id'));
        flash($err === null ? 'success' : 'error', $err === null ? t('holidays.removed_ok') : t($err));
        redirect('admin/holidays.php', ['year' => $year]);
    } elseif ($action === 'approve' || $action === 'reject') {
        if (!$isOwner) {
            abort(403);
        }
        $err = Holidays::decide($user, input_int('id'), $action === 'approve');
        flash($err === null ? 'success' : 'error', $err === null ? t($action === 'approve' ? 'holidays.approved_ok' : 'holidays.rejected_ok') : t($err));
        redirect('admin/holidays.php', ['year' => $year]);
    } else {
        abort(404);
    }
}

$holidays = Holidays::forYear($year);
$pending = count(array_filter($holidays, static fn (array $h): bool => $h['status'] === 'pending'));
$rate = static fn (string $key): string => (string) (int) round(Settings::float($key) * 100) . '%';

page_start([
    'title' => t('nav.holidays'),
    'subtitle' => t('holidays.subtitle'),
    'active' => 'holidays',
    'user' => $user,
    'actions' => '<div class="btn-row">'
        . button_link(url('admin/holidays.php', ['year' => $year - 1]), (string) ($year - 1), 'secondary', 'chevron-left', 'btn-sm')
        . '<span class="badge badge-neutral">' . e((string) $year) . '</span>'
        . button_link(url('admin/holidays.php', ['year' => $year + 1]), (string) ($year + 1), 'secondary', 'chevron-right', 'btn-sm')
        . '</div>',
]);
?>
<?php if ($isAdmin): ?>
<section class="card mb-4">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('calendar-plus') ?> <?= e(t('holidays.add_title')) ?></p>
      <p class="card-sub"><?= e(t('holidays.add_help')) ?></p>
    </div>
  </div>
  <form method="post" action="<?= e(url('admin/holidays.php', ['year' => $year])) ?>" class="card-body stack" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <?= error_summary($formErrors) ?>
    <div class="grid-3">
      <?= field_input('holiday_date', t('common.date'), $old['holiday_date'], $formErrors, ['type' => 'date', 'required' => true]) ?>
      <?= field_input('name', t('holidays.field_name'), $old['name'], $formErrors, ['required' => true, 'maxlength' => 120, 'placeholder' => t('holidays.field_name_placeholder')]) ?>
      <?= field_select('type', t('holidays.field_type'), ['regular' => t('holidays.type_regular'), 'special' => t('holidays.type_special')], (string) $old['type'], $formErrors, ['required' => true]) ?>
    </div>
    <div><button type="submit" class="btn btn-primary"><?= icon('plus') ?><span><?= e(t('holidays.add_button')) ?></span></button></div>
  </form>
</section>
<?php endif; ?>

<?php if ($isOwner && $pending > 0): ?>
<?= alert('info', t('holidays.owner_pending_text', ['count' => $pending]), t('holidays.owner_pending_title')) ?>
<div class="mb-4"></div>
<?php endif; ?>

<section class="card">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('calendar-check') ?> <?= e(t('holidays.list_title', ['year' => $year])) ?></p>
      <p class="card-sub"><?= e(t('holidays.rates_help', ['regular' => $rate('regular_holiday_rate'), 'special' => $rate('special_holiday_rate')])) ?></p>
    </div>
  </div>
<?php if ($holidays === []): ?>
  <div class="card-body"><?= empty_state('calendar-check', t('holidays.none_title'), $isAdmin ? t('holidays.none_text') : t('holidays.none_owner_text')) ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col"><?= e(t('common.date')) ?></th>
          <th scope="col"><?= e(t('holidays.field_name')) ?></th>
          <th scope="col"><?= e(t('holidays.field_type')) ?></th>
          <th scope="col"><?= e(t('common.status')) ?></th>
          <th scope="col"><?= e(t('holidays.col_entered')) ?></th>
          <th scope="col"><span class="sr-only"><?= e(t('common.actions')) ?></span></th>
        </tr>
      </thead>
      <tbody>
<?php foreach ($holidays as $h): ?>
        <tr>
          <td class="small strong"><?= e(fmt_date((string) $h['holiday_date'], 'D, M j')) ?></td>
          <td><?= e((string) $h['name']) ?></td>
          <td><?= badge(t('holidays.type_' . $h['type']), $h['type'] === 'regular' ? 'accent' : 'info') ?></td>
          <td><?= status_badge('holiday', (string) $h['status']) ?></td>
          <td class="small muted"><?= e((string) ($h['created_name'] ?? '—')) ?><?= $h['decided_name'] ? '<br>' . e(t('holidays.decided_by', ['name' => (string) $h['decided_name']])) : '' ?></td>
          <td class="num">
            <div class="btn-row" style="justify-content:flex-end">
<?php if ($isOwner && $h['status'] === 'pending'): ?>
              <?= action_form(url('admin/holidays.php', ['year' => $year]), ['action' => 'approve', 'id' => (int) $h['id']], t('common.approve'), 'primary', null, 'circle-check', 'sm') ?>
              <?= action_form(url('admin/holidays.php', ['year' => $year]), ['action' => 'reject', 'id' => (int) $h['id']], t('common.reject'), 'secondary', null, 'circle-xmark', 'sm') ?>
<?php endif; ?>
<?php if (($isAdmin && $h['status'] !== 'approved') || $isOwner): ?>
              <?= action_form(url('admin/holidays.php', ['year' => $year]), ['action' => 'remove', 'id' => (int) $h['id']], t('common.remove'), 'secondary', t('holidays.remove_confirm'), 'trash-can', 'sm') ?>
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
