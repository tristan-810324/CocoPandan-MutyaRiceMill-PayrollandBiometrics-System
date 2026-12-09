<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$user = require_role('admin', 'owner');

if (is_post()) {
    $action = input('action');
    $id = input_int('id');
    if ($action === 'resend') {
        $err = Employees::resendInvite($user, $id);
        flash($err === null ? 'success' : 'error', t($err ?? 'employees.invite_resent'));
    }
    redirect_back('admin/employees.php');
}

// Filters
$q = mb_substr(query('q'), 0, 80);
$station = query_int('station');
$role = query('role');
$status = query('status');
$where = ["u.role IN ('admin','finance','employee')"];
$params = [];
if ($q !== '') {
    $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR e.employee_code LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    array_push($params, $like, $like, $like);
}
if ($station > 0) {
    $where[] = 'e.station_id = ?';
    $params[] = $station;
}
if (in_array($role, ['admin', 'finance', 'employee'], true)) {
    $where[] = 'u.role = ?';
    $params[] = $role;
}
if (in_array($status, ['invited', 'active', 'suspended', 'deactivated'], true)) {
    $where[] = 'u.status = ?';
    $params[] = $status;
} else {
    $status = '';
    $where[] = "u.status <> 'deactivated'";
}
$whereSql = implode(' AND ', $where);
$from = 'FROM users u LEFT JOIN employees e ON e.user_id = u.id LEFT JOIN stations s ON s.id = e.station_id WHERE ' . $whereSql;

if (query('export') === 'xlsx') {
    $rows = DB::all(
        "SELECT u.full_name, u.email, u.phone, u.role, u.status, e.employee_code, s.name AS station, e.employment_type, e.start_date, e.last_day,
                e.device_user_id, e.emergency_contact_name, e.emergency_contact_phone $from ORDER BY u.full_name",
        $params
    );
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            $r['employee_code'], $r['full_name'], $r['email'], $r['phone'], role_label($r['role']), t('status.account.' . $r['status']),
            $r['station'], $r['employment_type'] ? t('employees.type_' . $r['employment_type']) : '', $r['start_date'], $r['last_day'],
            $r['device_user_id'], $r['emergency_contact_name'], $r['emergency_contact_phone'],
        ];
    }
    Audit::log('report.exported', 'Employee list exported (' . count($out) . ' rows)', null, null, 'ok', ['report' => 'employees']);
    Xlsx::download('employees-' . today() . '.xlsx', t('nav.employees'), [
        ['label' => t('employees.code')], ['label' => t('employees.full_name')], ['label' => t('employees.email')], ['label' => t('employees.phone')],
        ['label' => t('employees.role')], ['label' => t('employees.status')], ['label' => t('employees.station')], ['label' => t('employees.employment_type')],
        ['label' => t('employees.start_date')], ['label' => t('employees.last_day')], ['label' => t('employees.device_user_id')],
        ['label' => t('employees.emergency_name')], ['label' => t('employees.emergency_phone')],
    ], $out);
}

$page = page_number();
$perPage = 25;
$total = (int) DB::value("SELECT COUNT(*) $from", $params);
$rows = DB::all(
    "SELECT u.id, u.full_name, u.email, u.role, u.status, u.photo_path, u.locked_until, e.employee_code, e.start_date, e.last_day, s.name AS station
     $from ORDER BY (u.status = 'invited') DESC, u.full_name LIMIT $perPage OFFSET " . (($page - 1) * $perPage),
    $params
);
$ids = array_map(static fn ($r) => (int) $r['id'], $rows);
$shifts = [];
if ($ids) {
    foreach (DB::all(
        'SELECT a.user_id, sh.name, sh.start_time, sh.end_time FROM shift_assignments a JOIN shifts sh ON sh.id = a.shift_id
         WHERE a.user_id IN (' . DB::placeholders(count($ids)) . ') AND a.effective_from <= ? AND (a.effective_to IS NULL OR a.effective_to >= ?)',
        array_merge($ids, [today(), today()])
    ) as $s) {
        $shifts[(int) $s['user_id']] = $s;
    }
}
$counts = [];
foreach (DB::all("SELECT status, COUNT(*) AS n FROM users WHERE role IN ('admin','finance','employee') GROUP BY status") as $c) {
    $counts[$c['status']] = (int) $c['n'];
}

$canCreate = $user['role'] === 'admin';
$actions = '';
if ($canCreate) {
    $actions .= button_link(url('admin/import.php'), t('employees.import'), 'secondary', 'file-import');
}
$actions .= button_link(current_url_with(['export' => 'xlsx', 'page' => null]), t('common.export_excel'), 'secondary', 'file-excel');
if ($canCreate) {
    $actions .= button_link(url('admin/employee-new.php'), t('employees.add'), 'primary', 'user-plus');
}

page_start(['title' => t('employees.title'), 'subtitle' => t('employees.subtitle'), 'active' => 'employees', 'user' => $user, 'actions' => $actions]);
?>
<div class="stats mb-5">
  <div class="stat"><span class="stat-icon"><?= icon('user-check') ?></span><div><p class="stat-label"><?= e(t('status.account.active')) ?></p><p class="stat-value"><?= (int) ($counts['active'] ?? 0) ?></p></div></div>
  <div class="stat"><span class="stat-icon info"><?= icon('envelope') ?></span><div><p class="stat-label"><?= e(t('status.account.invited')) ?></p><p class="stat-value"><?= (int) ($counts['invited'] ?? 0) ?></p><p class="stat-meta"><?= e(t('employees.invited_meta')) ?></p></div></div>
  <div class="stat"><span class="stat-icon warning"><?= icon('user-lock') ?></span><div><p class="stat-label"><?= e(t('status.account.suspended')) ?></p><p class="stat-value"><?= (int) ($counts['suspended'] ?? 0) ?></p></div></div>
</div>

<form method="get" class="filters" role="search">
  <div class="field grow">
    <label class="label" for="f-q"><?= e(t('common.search')) ?></label>
    <div class="search-input"><?= icon('magnifying-glass') ?><input id="f-q" class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('employees.search_placeholder')) ?>"></div>
  </div>
  <?= field_select('station', t('employees.station'), station_options(false), (string) ($station ?: ''), [], ['data-autosubmit' => true], '', t('common.all')) ?>
  <?= field_select('role', t('employees.role'), ['employee' => role_label('employee'), 'admin' => role_label('admin'), 'finance' => role_label('finance')], $role, [], ['data-autosubmit' => true], '', t('common.all')) ?>
  <?= field_select('status', t('employees.status'), ['active' => t('status.account.active'), 'invited' => t('status.account.invited'), 'suspended' => t('status.account.suspended'), 'deactivated' => t('status.account.deactivated')], $status, [], ['data-autosubmit' => true], '', t('employees.status_current')) ?>
  <button type="submit" class="btn btn-secondary"><?= icon('filter') ?><span><?= e(t('common.apply')) ?></span></button>
  <?php if ($q !== '' || $station || $role !== '' || $status !== ''): ?><a class="btn btn-ghost" href="<?= e(url('admin/employees.php')) ?>"><?= e(t('common.clear')) ?></a><?php endif; ?>
</form>

<div class="card">
<?php if (!$rows): ?>
  <?= empty_state('users', t('employees.none_title'), $q !== '' || $station || $role !== '' || $status !== '' ? t('common.no_match') : t('employees.none_text'), $canCreate ? button_link(url('admin/employee-new.php'), t('employees.add'), 'primary', 'user-plus') : '') ?>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr>
        <th scope="col"><?= e(t('employees.person')) ?></th>
        <th scope="col"><?= e(t('employees.role')) ?></th>
        <th scope="col" class="hide-mobile"><?= e(t('employees.station')) ?></th>
        <th scope="col" class="hide-mobile"><?= e(t('employees.shift')) ?></th>
        <th scope="col"><?= e(t('employees.status')) ?></th>
        <th scope="col" class="actions"><span class="sr-only"><?= e(t('common.actions')) ?></span></th>
      </tr></thead>
      <tbody>
<?php foreach ($rows as $r):
        $link = url('admin/employee.php', ['id' => (int) $r['id']]);
        $sh = $shifts[(int) $r['id']] ?? null;
        $locked = $r['locked_until'] !== null && strtotime((string) $r['locked_until']) > time(); ?>
        <tr class="row-link" data-href="<?= e($link) ?>">
          <td><div class="cell-user"><?= avatar($r, 'md') ?><div><a href="<?= e($link) ?>"><strong><?= e($r['full_name']) ?></strong></a><small><?= e($r['employee_code'] ?? '—') ?> · <?= e($r['email']) ?></small></div></div></td>
          <td><?= e(role_label($r['role'])) ?></td>
          <td class="hide-mobile"><?= e($r['station'] ?? '—') ?></td>
          <td class="hide-mobile"><?= $sh ? e($sh['name']) . '<br><small class="muted">' . e(fmt_time((string) $sh['start_time']) . ' – ' . fmt_time((string) $sh['end_time'])) . '</small>' : '<span class="muted">' . e(t('schedule.no_shift')) . '</span>' ?></td>
          <td>
            <?= status_badge('account', (string) $r['status']) ?>
            <?php if ($locked): ?> <?= badge(t('employees.locked'), 'danger', 'lock') ?><?php endif; ?>
            <?php if ($r['last_day'] !== null && $r['status'] !== 'deactivated'): ?><br><small class="muted"><?= e(t('employees.last_day_on', ['date' => fmt_date((string) $r['last_day'])])) ?></small><?php endif; ?>
          </td>
          <td class="actions">
            <?php if ($r['status'] === 'invited' && Employees::canManage($user, $r)): ?>
              <?= action_form(url('admin/employees.php'), ['action' => 'resend', 'id' => (int) $r['id']], t('employees.resend_invite'), 'secondary', null, 'paper-plane') ?>
            <?php endif; ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($link) ?>"><?= e(t('common.open')) ?> <?= icon('chevron-right') ?></a>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination($total, $perPage, $page) ?>
<?php endif; ?>
</div>
<?php page_end();
