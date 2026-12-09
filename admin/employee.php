<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$user = require_role('admin', 'owner');
$id = is_post() ? input_int('id') : query_int('id');
$emp = Employees::find($id);
if ($emp === null || $emp['role'] === 'owner') {
    abort(404);
}
$canManage = Employees::canManage($user, $emp);
$canSuspend = Employees::canSuspend($user, $emp);
$canDeactivate = Employees::canDeactivate($user, $emp);
$isSelf = (int) $user['id'] === $id;
$tabs = ['overview', 'edit', 'schedule', 'attendance', 'leave', 'account', 'activity'];
$tab = in_array(query('tab'), $tabs, true) ? query('tab') : 'overview';
if ($tab === 'edit' && !$canManage) {
    $tab = 'overview';
}
$self = static fn (string $t, array $extra = []) => url('admin/employee.php', array_merge(['id' => $id, 'tab' => $t], $extra));
$errors = [];
$values = null;

if (is_post()) {
    $action = input('action');
    $err = null;
    $ok = null;
    switch ($action) {
        case 'update':
            $values = employee_form_input();
            $res = Employees::update($user, $id, $values, input('version'));
            if (!$res['errors']) {
                flash('success', t('employees.saved'));
                if ($res['conflict']) {
                    flash('warning', t('employees.conflict_warning'));
                }
                redirect($self('overview'));
            }
            $errors = $res['errors'];
            $tab = 'edit';
            break;
        case 'assign_shift':
            $to = input('effective_to');
            $err = Employees::assignShift($user, $id, input_int('shift_id'), is_array($_POST['rest_days'] ?? null) ? $_POST['rest_days'] : [], input('effective_from'), $to === '' ? null : $to);
            $ok = 'employees.shift_assigned';
            $tab = 'schedule';
            break;
        case 'resend':
            $err = Employees::resendInvite($user, $id);
            $ok = 'employees.invite_resent';
            $tab = 'account';
            break;
        case 'unlock':
            $err = Employees::unlock($user, $id);
            $ok = 'employees.unlocked';
            $tab = 'account';
            break;
        case 'suspend':
            $err = Employees::suspend($user, $id, input('reason'));
            $ok = 'employees.suspended';
            $tab = 'account';
            break;
        case 'unsuspend':
            $err = Employees::unsuspend($user, $id);
            $ok = 'employees.unsuspended';
            $tab = 'account';
            break;
        case 'deactivate':
            $err = Employees::deactivate($user, $id, input('reason'));
            $ok = 'employees.deactivated';
            $tab = 'account';
            break;
        case 'last_day':
            $err = Employees::setLastDay($user, $id, input('last_day'), input('note'));
            $ok = 'employees.last_day_saved';
            $tab = 'account';
            break;
        case 'cancel_offboarding':
            $err = Employees::cancelOffboarding($user, $id);
            $ok = 'employees.offboarding_cancelled';
            $tab = 'account';
            break;
        case 'items_returned':
            $err = Employees::itemsReturned($user, $id);
            $ok = 'employees.items_returned_saved';
            $tab = 'account';
            break;
        case 'adjust_leave':
            $amount = input_decimal('amount');
            if ($user['role'] !== 'admin' && $user['role'] !== 'owner') {
                $err = 'common.err_forbidden';
            } elseif ($amount === null) {
                $err = 'leave.err_adjust';
            } else {
                $err = Leave::adjust((int) $user['id'], $id, input_int('leave_type_id'), input_int('year', (int) date('Y')), $amount, input('note'));
            }
            $ok = 'leave.adjusted';
            $tab = 'leave';
            break;
        default:
            $err = 'common.err_forbidden';
    }
    if ($action !== 'update') {
        flash($err === null ? 'success' : 'error', t($err ?? $ok));
        redirect($self($tab));
    }
}

$emp = Employees::find($id);
$assignment = $emp['assignment'];
$isStaff = $emp['employee_code'] !== null;
$locked = $emp['locked_until'] !== null && strtotime((string) $emp['locked_until']) > time();
$stationNames = station_options(false);

$header = '<div class="btn-row">';
if ($canManage && $tab !== 'edit') {
    $header .= button_link($self('edit'), t('common.edit'), 'secondary', 'pen');
}
$header .= '</div>';

page_start([
    'title' => $emp['full_name'],
    'subtitle' => trim(($emp['employee_code'] ?? '') . ' · ' . role_label($emp['role']) . ($emp['station_name'] ? ' · ' . $emp['station_name'] : ''), ' ·'),
    'active' => in_array($emp['role'], ['admin', 'finance'], true) && $user['role'] === 'owner' ? 'team' : 'employees',
    'user' => $user,
    'back' => $user['role'] === 'owner' && $emp['role'] !== 'employee' ? [url('owner/team.php'), t('nav.team')] : [url('admin/employees.php'), t('employees.title')],
    'actions' => $header,
]);
?>
<section class="card mb-5">
  <div class="card-body row wrap" style="gap:18px">
    <?= avatar($emp, 'lg') ?>
    <div class="grow">
      <div class="row wrap">
        <?= status_badge('account', (string) $emp['status']) ?>
        <?php if ($locked): ?><?= badge(t('employees.locked'), 'danger', 'lock') ?><?php endif; ?>
        <?php if ($emp['last_day'] !== null): ?><?= badge(t('employees.last_day_on', ['date' => fmt_date((string) $emp['last_day'])]), 'warning', 'door-open') ?><?php endif; ?>
        <?php if ($isStaff): ?><?= badge(t('employees.type_' . $emp['employment_type']), 'neutral') ?><?php endif; ?>
      </div>
      <p class="muted small mt-2"><?= icon('envelope') ?> <?= e($emp['email']) ?> &nbsp; <?= icon('phone') ?> <?= e($emp['phone'] ?? '—') ?></p>
      <?php if ($assignment): ?><p class="muted small"><?= icon('clock') ?> <?= e(shift_text(['name' => $assignment['shift_name'], 'start_time' => $assignment['start_time'], 'end_time' => $assignment['end_time']])) ?> · <?= e(t('employees.rest')) ?>: <?= e(Schedule::restDaysLabel((string) $assignment['rest_days'])) ?></p><?php endif; ?>
    </div>
  </div>
</section>

<nav class="tabs" aria-label="<?= e(t('employees.sections')) ?>">
<?php foreach ($tabs as $t):
    if ($t === 'edit' && !$canManage) {
        continue;
    } ?>
  <a class="tab" href="<?= e($self($t)) ?>"<?= $tab === $t ? ' aria-current="page"' : '' ?>><?= e(t('employees.tab_' . $t)) ?></a>
<?php endforeach; ?>
</nav>

<?php if ($tab === 'overview'):
    $month = date('Y-m');
    $totals = $isStaff ? Attendance::monthTotals($id, $month) : [];
    $balances = $isStaff ? Leave::balances($id, (int) date('Y')) : [];
    $skills = array_map(static fn ($s) => $stationNames[$s] ?? '', $emp['skills']); ?>
<div class="grid-main">
  <section class="card">
    <div class="card-head"><h2 class="card-title"><?= icon('id-card') ?> <?= e(t('employees.details')) ?></h2></div>
    <div class="card-body">
      <dl class="kv">
        <dt><?= e(t('employees.code')) ?></dt><dd><?= e($emp['employee_code'] ?? '—') ?></dd>
        <dt><?= e(t('employees.role')) ?></dt><dd><?= e(role_label($emp['role'])) ?></dd>
        <dt><?= e(t('employees.station')) ?></dt><dd><?= e($emp['station_name'] ?? '—') ?></dd>
        <dt><?= e(t('employees.skills')) ?></dt><dd><?= e(implode(', ', array_filter($skills)) ?: '—') ?></dd>
        <dt><?= e(t('employees.start_date')) ?></dt><dd><?= e(fmt_date($emp['start_date'] ?? null)) ?></dd>
        <dt><?= e(t('employees.employment_type')) ?></dt><dd><?= $isStaff ? e(t('employees.type_' . $emp['employment_type'])) . ($emp['employment_type'] === 'probationary' && $emp['regularization_date'] ? ' · ' . e(t('employees.regular_from', ['date' => fmt_date((string) $emp['regularization_date'])])) : '') : '—' ?></dd>
        <dt><?= e(t('employees.device_user_id')) ?></dt><dd><?= e($emp['device_user_id'] ?? '—') ?></dd>
        <dt><?= e(t('employees.language')) ?></dt><dd><?= $emp['language'] === 'tl' ? 'Tagalog' : 'English' ?></dd>
        <dt><?= e(t('employees.birth_date')) ?></dt><dd><?= e(fmt_date($emp['birth_date'] ?? null)) ?></dd>
        <dt><?= e(t('employees.address')) ?></dt><dd><?= e($emp['address'] ?? '—') ?></dd>
        <dt><?= e(t('employees.emergency_contact')) ?></dt><dd><?= e(trim(($emp['emergency_contact_name'] ?? '') . ' · ' . ($emp['emergency_contact_phone'] ?? ''), ' ·') ?: '—') ?></dd>
        <dt><?= e(t('pay.sss_no')) ?></dt><dd><?= e(Employees::sensitive($emp, 'sss_no', $user)) ?></dd>
        <dt><?= e(t('pay.philhealth_no')) ?></dt><dd><?= e(Employees::sensitive($emp, 'philhealth_no', $user)) ?></dd>
        <dt><?= e(t('pay.pagibig_no')) ?></dt><dd><?= e(Employees::sensitive($emp, 'pagibig_no', $user)) ?></dd>
        <dt><?= e(t('pay.tin')) ?></dt><dd><?= e(Employees::sensitive($emp, 'tin', $user)) ?></dd>
        <dt><?= e(t('pay.bank')) ?></dt><dd><?= e(trim(($emp['bank_name'] ?? '') . ' ' . Employees::sensitive($emp, 'bank_account', $user))) ?></dd>
      </dl>
      <p class="field-help mt-3"><?= icon('shield-halved') ?> <?= e(t($user['role'] === 'owner' ? 'employees.ids_full_note' : 'employees.ids_masked_note')) ?></p>
    </div>
  </section>
  <aside class="stack">
<?php if ($isStaff): ?>
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('calendar-check') ?> <?= e(t('employees.this_month')) ?></h2><a class="link-btn" href="<?= e($self('attendance')) ?>"><?= e(t('common.view_all')) ?></a></div>
      <div class="card-body">
        <dl class="kv">
          <dt><?= e(t('attendance.days_present')) ?></dt><dd><?= (int) $totals['days_present'] ?></dd>
          <dt><?= e(t('attendance.late_count')) ?></dt><dd><?= (int) $totals['late_count'] ?> (<?= e(minutes_label((int) $totals['late_minutes'])) ?>)</dd>
          <dt><?= e(t('attendance.absences')) ?></dt><dd><?= (int) $totals['absences'] ?></dd>
          <dt><?= e(t('attendance.missing_punches')) ?></dt><dd><?= (int) $totals['missing'] ?></dd>
          <dt><?= e(t('attendance.ot_approved')) ?></dt><dd><?= e(minutes_label((int) $totals['ot_minutes'])) ?></dd>
        </dl>
      </div>
    </section>
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('umbrella-beach') ?> <?= e(t('leave.credits_title', ['year' => date('Y')])) ?></h2></div>
      <div class="card-body"><?= leave_balance_list($balances, true) ?></div>
    </section>
<?php endif; ?>
  </aside>
</div>

<?php elseif ($tab === 'edit'):
    $v = $values ?? [
        'full_name' => $emp['full_name'], 'email' => $emp['email'], 'phone' => $emp['phone'], 'language' => $emp['language'], 'role' => $emp['role'],
        'station_id' => $emp['station_id'], 'start_date' => $emp['start_date'], 'employment_type' => $emp['employment_type'],
        'regularization_date' => $emp['regularization_date'], 'emergency_contact_name' => $emp['emergency_contact_name'],
        'emergency_contact_phone' => $emp['emergency_contact_phone'], 'device_user_id' => $emp['device_user_id'], 'birth_date' => $emp['birth_date'],
        'address' => $emp['address'], 'skills' => $emp['skills'],
    ];
    $roleOpts = $user['role'] === 'owner' ? ['admin', 'finance', 'employee'] : []; ?>
<form method="post" action="<?= e(url('admin/employee.php')) ?>" class="card" novalidate>
  <div class="card-body">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="version" value="<?= e($values !== null ? input('version') : Employees::version($emp)) ?>">
    <?= error_summary($errors) ?>
    <?php if ($emp['status'] === 'active'): ?><div class="mt-3"><?= alert('info', t('employees.email_change_note')) ?></div><?php endif; ?>
    <div class="mt-4"><?= employee_form_fields($v, $errors, ['creating' => false, 'roles' => $roleOpts, 'can_change_role' => $user['role'] === 'owner']) ?></div>
  </div>
  <div class="card-foot">
    <a class="btn btn-secondary" href="<?= e($self('overview')) ?>"><?= e(t('common.cancel')) ?></a>
    <button type="submit" class="btn btn-primary"><?= icon('floppy-disk') ?><span><?= e(t('common.save_changes')) ?></span></button>
  </div>
</form>

<?php elseif ($tab === 'schedule'):
    $history = Employees::assignments($id);
    $restNow = $assignment ? array_map('intval', array_filter(explode(',', (string) $assignment['rest_days']))) : [7]; ?>
<div class="grid-main">
  <section class="card">
    <div class="card-head"><h2 class="card-title"><?= icon('clock-rotate-left') ?> <?= e(t('employees.shift_history')) ?></h2></div>
<?php if (!$history): ?>
    <?= empty_state('calendar-xmark', t('schedule.no_shift'), t('employees.no_shift_text')) ?>
<?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('employees.shift')) ?></th><th><?= e(t('employees.rest_days')) ?></th><th><?= e(t('common.from')) ?></th><th><?= e(t('common.until')) ?></th><th class="hide-mobile"><?= e(t('common.set_by')) ?></th></tr></thead>
      <tbody>
<?php foreach ($history as $a):
        $current = $a['effective_from'] <= today() && ($a['effective_to'] === null || $a['effective_to'] >= today()); ?>
        <tr<?= $current ? ' class="highlight"' : '' ?>>
          <td><strong><?= e($a['shift_name']) ?></strong><br><small class="muted"><?= e(fmt_time((string) $a['start_time']) . ' – ' . fmt_time((string) $a['end_time'])) ?></small><?= $current ? ' ' . badge(t('common.current'), 'success') : '' ?></td>
          <td><?= e(Schedule::restDaysLabel((string) $a['rest_days'])) ?></td>
          <td class="nowrap"><?= e(fmt_date((string) $a['effective_from'])) ?></td>
          <td class="nowrap"><?= $a['effective_to'] ? e(fmt_date((string) $a['effective_to'])) : e(t('employees.until_further_notice')) ?></td>
          <td class="hide-mobile"><?= e($a['created_by_name'] ?? '—') ?></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table></div>
<?php endif; ?>
  </section>
<?php if ($canManage && $isStaff): ?>
  <form method="post" action="<?= e(url('admin/employee.php')) ?>" class="card" novalidate>
    <div class="card-head"><h2 class="card-title"><?= icon('calendar-plus') ?> <?= e(t('employees.assign_shift')) ?></h2></div>
    <div class="card-body stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="assign_shift">
      <input type="hidden" name="id" value="<?= $id ?>">
      <?= field_select('shift_id', t('employees.shift'), shift_options(), (string) ($assignment['shift_id'] ?? ''), [], ['required' => true], '', t('common.choose')) ?>
      <?= rest_day_checkboxes('rest_days', $restNow) ?>
      <?= field_input('effective_from', t('employees.effective_from'), add_days(today(), 1), [], ['type' => 'date', 'required' => true, 'min' => (string) $emp['start_date']]) ?>
      <?= field_input('effective_to', t('employees.effective_to'), '', [], ['type' => 'date', 'data-min-from' => 'f-effective_from'], t('employees.effective_to_help')) ?>
      <p class="field-help"><?= e(t('employees.assign_help')) ?></p>
    </div>
    <div class="card-foot"><button type="submit" class="btn btn-primary"><?= icon('check') ?><span><?= e(t('employees.save_shift')) ?></span></button></div>
  </form>
<?php endif; ?>
</div>

<?php elseif ($tab === 'attendance'):
    $from = add_days(today(), -30);
    $att = [];
    foreach (DB::all('SELECT * FROM attendance WHERE user_id = ? AND work_date BETWEEN ? AND ?', [$id, $from, today()]) as $a) {
        $att[(string) $a['work_date']] = $a;
    }
    $book = Schedule::load([$id], $from, today()); ?>
<section class="card">
  <div class="card-head"><h2 class="card-title"><?= icon('fingerprint') ?> <?= e(t('employees.last_30_days')) ?></h2><a class="btn btn-secondary btn-sm" href="<?= e(url('admin/attendance.php', ['user' => $id, 'from' => $from, 'to' => today()])) ?>"><?= icon('arrow-up-right-from-square') ?><span><?= e(t('employees.open_in_attendance')) ?></span></a></div>
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr><th><?= e(t('common.date')) ?></th><th><?= e(t('common.status')) ?></th><th><?= e(t('punch.time_in')) ?></th><th><?= e(t('punch.time_out')) ?></th><th class="num"><?= e(t('attendance.late')) ?></th><th class="num"><?= e(t('attendance.ot')) ?></th></tr></thead>
    <tbody>
<?php foreach (array_reverse(date_range($from, today())) as $d):
        $a = $att[$d] ?? null;
        $day = $book->day($id, $d);
        if (!$day['employed']) {
            continue;
        } ?>
      <tr>
        <td class="nowrap"><?= e(weekday_name((int) date('N', strtotime($d)))) ?> <?= e(fmt_date($d, 'M j')) ?></td>
        <td><?= status_badge('day', Attendance::dayStatus($a, $day)) ?><?= $a && (int) $a['has_admin_assisted'] === 1 ? ' ' . badge(t('status.day.admin_assisted'), 'warning', 'user-shield') : '' ?></td>
        <td class="tabular"><?= e(fmt_time($a['time_in'] ?? null)) ?></td>
        <td class="tabular"><?= e(fmt_time($a['time_out'] ?? null)) ?></td>
        <td class="num"><?= $a && (int) $a['late_minutes'] > 0 ? e(minutes_label((int) $a['late_minutes'])) : '—' ?></td>
        <td class="num"><?= $a && (int) $a['ot_minutes'] > 0 ? e(minutes_label((int) $a['ot_minutes'])) . ' ' . status_badge('ot', (string) $a['ot_status']) : '—' ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<?php elseif ($tab === 'leave'):
    $year = query_int('year', (int) date('Y'));
    $balances = Leave::balances($id, $year);
    $requests = DB::all('SELECT r.*, t.name_en, t.name_tl FROM leave_requests r JOIN leave_types t ON t.id = r.leave_type_id WHERE r.user_id = ? ORDER BY r.start_date DESC LIMIT 30', [$id]);
    $ledger = DB::all('SELECT l.*, t.name_en, t.name_tl, u.full_name AS by_name FROM leave_ledger l JOIN leave_types t ON t.id = l.leave_type_id LEFT JOIN users u ON u.id = l.created_by WHERE l.user_id = ? AND l.year = ? ORDER BY l.id DESC LIMIT 40', [$id, $year]);
    $typeOptions = [];
    foreach (Leave::types() as $tid => $ty) {
        if ((int) $ty['is_paid'] === 1) {
            $typeOptions[$tid] = Leave::typeName($ty);
        }
    } ?>
<div class="grid-main">
  <div class="stack">
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('list-check') ?> <?= e(t('leave.requests')) ?></h2></div>
<?php if (!$requests): ?>
      <?= empty_state('umbrella-beach', t('leave.none_title'), t('employees.no_leave_text')) ?>
<?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th><?= e(t('leave.type')) ?></th><th><?= e(t('leave.dates')) ?></th><th class="num"><?= e(t('leave.days')) ?></th><th><?= e(t('common.status')) ?></th></tr></thead>
        <tbody>
<?php foreach ($requests as $r): ?>
          <tr class="row-link" data-href="<?= e(url('admin/leave-view.php', ['id' => (int) $r['id']])) ?>">
            <td><a href="<?= e(url('admin/leave-view.php', ['id' => (int) $r['id']])) ?>"><?= e(leave_type_name($r)) ?></a></td>
            <td class="nowrap"><?= e(Leave::rangeText($r)) ?></td>
            <td class="num"><?= e(num((float) $r['days'])) ?></td>
            <td><?= status_badge('leave', (string) $r['status']) ?></td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table></div>
<?php endif; ?>
    </section>
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('book') ?> <?= e(t('leave.ledger', ['year' => $year])) ?></h2></div>
<?php if (!$ledger): ?>
      <div class="card-body"><p class="muted small"><?= e(t('leave.no_credits_yet')) ?></p></div>
<?php else: ?>
      <div class="table-wrap"><table class="table table-compact">
        <thead><tr><th><?= e(t('common.date')) ?></th><th><?= e(t('leave.type')) ?></th><th><?= e(t('leave.entry')) ?></th><th class="num"><?= e(t('leave.days')) ?></th></tr></thead>
        <tbody>
<?php foreach ($ledger as $l): ?>
          <tr>
            <td class="nowrap"><?= e(fmt_date((string) $l['created_at'])) ?></td>
            <td><?= e(leave_type_name($l)) ?></td>
            <td><?= e(t('leave.kind_' . $l['kind'])) ?><?= $l['note'] ? '<br><small class="muted">' . e($l['note']) . ($l['by_name'] ? ' · ' . e($l['by_name']) : '') . '</small>' : '' ?></td>
            <td class="num<?= (float) $l['amount'] < 0 ? ' text-danger' : '' ?>"><?= e(((float) $l['amount'] > 0 ? '+' : '') . num((float) $l['amount'])) ?></td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table></div>
<?php endif; ?>
    </section>
  </div>
  <aside class="stack">
    <section class="card">
      <div class="card-head">
        <h2 class="card-title"><?= icon('umbrella-beach') ?> <?= e(t('leave.credits_title', ['year' => $year])) ?></h2>
        <form method="get" class="row"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tab" value="leave">
          <label class="sr-only" for="f-year"><?= e(t('common.year')) ?></label>
          <select id="f-year" name="year" class="input select input-sm" data-autosubmit><?php for ($y = (int) date('Y') + 1; $y >= (int) date('Y') - 4; $y--): ?><option value="<?= $y ?>"<?= $y === $year ? ' selected' : '' ?>><?= $y ?></option><?php endfor; ?></select>
        </form>
      </div>
      <div class="card-body"><?= leave_balance_list($balances) ?></div>
    </section>
<?php if (!$isSelf && $isStaff): ?>
    <form method="post" action="<?= e(url('admin/employee.php')) ?>" class="card" novalidate>
      <div class="card-head"><h2 class="card-title"><?= icon('scale-balanced') ?> <?= e(t('leave.adjust_title')) ?></h2></div>
      <div class="card-body stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="adjust_leave">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="year" value="<?= $year ?>">
        <?= field_select('leave_type_id', t('leave.type'), $typeOptions, '', [], ['required' => true], '', t('common.choose')) ?>
        <?= field_input('amount', t('leave.adjust_amount'), '', [], ['required' => true, 'inputmode' => 'decimal', 'placeholder' => '1 / -0.5'], t('leave.adjust_amount_help')) ?>
        <?= field_textarea('note', t('common.reason'), '', [], ['required' => true, 'maxlength' => '255', 'rows' => '2']) ?>
      </div>
      <div class="card-foot"><button type="submit" class="btn btn-secondary"><?= icon('check') ?><span><?= e(t('leave.adjust_save')) ?></span></button></div>
    </form>
<?php endif; ?>
  </aside>
</div>

<?php elseif ($tab === 'account'):
    $finalEntry = $emp['last_day'] !== null ? DB::one(
        'SELECT e.net_pay, p.status, p.period_start, p.period_end, p.id AS period_id FROM payroll_entries e JOIN payroll_periods p ON p.id = e.period_id WHERE e.user_id = ? AND e.is_final_pay = 1 ORDER BY p.period_start DESC LIMIT 1',
        [$id]
    ) : null; ?>
<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2 class="card-title"><?= icon('user-gear') ?> <?= e(t('employees.account')) ?></h2></div>
    <div class="card-body">
      <dl class="kv">
        <dt><?= e(t('employees.status')) ?></dt><dd><?= status_badge('account', (string) $emp['status']) ?></dd>
        <dt><?= e(t('employees.last_login')) ?></dt><dd><?= e($emp['last_login_at'] ? fmt_datetime((string) $emp['last_login_at']) : t('common.never')) ?></dd>
        <dt><?= e(t('employees.invited_at')) ?></dt><dd><?= e(fmt_datetime($emp['invited_at'] ?? null)) ?></dd>
        <dt><?= e(t('employees.created_at')) ?></dt><dd><?= e(fmt_datetime((string) $emp['account_created_at'])) ?></dd>
        <?php if ($emp['status'] === 'suspended'): ?><dt><?= e(t('employees.suspend_reason')) ?></dt><dd><?= e($emp['suspend_reason'] ?? '—') ?></dd><?php endif; ?>
        <?php if ($locked): ?><dt><?= e(t('employees.locked')) ?></dt><dd><?= e(t('employees.locked_until', ['time' => fmt_time((string) $emp['locked_until'])])) ?></dd><?php endif; ?>
      </dl>
    </div>
    <div class="card-foot" style="justify-content:flex-start">
      <?php if ($emp['status'] === 'invited' && $canManage): ?><?= action_form(url('admin/employee.php'), ['action' => 'resend', 'id' => $id], t('employees.resend_invite'), 'secondary', null, 'paper-plane', '') ?><?php endif; ?>
      <?php if ($locked && $canSuspend): ?><?= action_form(url('admin/employee.php'), ['action' => 'unlock', 'id' => $id], t('employees.unlock'), 'secondary', null, 'lock-open', '') ?><?php endif; ?>
      <?php if ($emp['status'] === 'suspended' && $canSuspend): ?><?= action_form(url('admin/employee.php'), ['action' => 'unsuspend', 'id' => $id], t('employees.unsuspend'), 'secondary', t('employees.unsuspend_confirm'), 'user-check', '') ?><?php endif; ?>
    </div>
  </section>

<?php if ($canSuspend && in_array($emp['status'], ['invited', 'active'], true)): ?>
  <form method="post" action="<?= e(url('admin/employee.php')) ?>" class="card" data-confirm="<?= e(t('employees.suspend_confirm', ['name' => $emp['full_name']])) ?>" novalidate>
    <div class="card-head"><h2 class="card-title"><?= icon('user-lock') ?> <?= e(t('employees.suspend')) ?></h2></div>
    <div class="card-body stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="suspend"><input type="hidden" name="id" value="<?= $id ?>">
      <p class="muted small"><?= e(t('employees.suspend_help')) ?></p>
      <?= field_textarea('reason', t('common.reason'), '', [], ['required' => true, 'maxlength' => '255', 'rows' => '2']) ?>
    </div>
    <div class="card-foot"><button type="submit" class="btn btn-warning"><?= icon('user-lock') ?><span><?= e(t('employees.suspend')) ?></span></button></div>
  </form>
<?php endif; ?>

<?php if ($isStaff && ($canManage || $emp['last_day'] !== null)): ?>
  <section class="card">
    <div class="card-head"><h2 class="card-title"><?= icon('door-open') ?> <?= e(t('employees.offboarding')) ?></h2></div>
<?php if ($emp['last_day'] === null): ?>
<?php if ($canManage): ?>
    <form method="post" action="<?= e(url('admin/employee.php')) ?>" novalidate data-confirm="<?= e(t('employees.last_day_confirm')) ?>">
      <div class="card-body stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="last_day"><input type="hidden" name="id" value="<?= $id ?>">
        <p class="muted small"><?= e(t('employees.offboarding_help')) ?></p>
        <?= field_input('last_day', t('employees.last_day'), '', [], ['type' => 'date', 'required' => true, 'min' => (string) $emp['start_date']]) ?>
        <?= field_textarea('note', t('employees.offboarding_note'), '', [], ['required' => true, 'maxlength' => '255', 'rows' => '2', 'placeholder' => t('employees.offboarding_note_ph')]) ?>
      </div>
      <div class="card-foot"><button type="submit" class="btn btn-danger-soft"><?= icon('door-open') ?><span><?= e(t('employees.start_offboarding')) ?></span></button></div>
    </form>
<?php endif; ?>
<?php else: ?>
    <div class="card-body">
      <p class="mb-3"><strong><?= e(t('employees.last_day')) ?>:</strong> <?= e(fmt_date((string) $emp['last_day'])) ?><?= $emp['offboarding_note'] ? ' · <span class="muted">' . e($emp['offboarding_note']) . '</span>' : '' ?></p>
      <ul class="check-list">
        <li class="check"><?= icon($emp['items_returned_at'] ? 'circle-check' : 'circle', $emp['items_returned_at'] ? 'text-success' : 'subtle') ?><span><?= e(t('employees.check_items')) ?><small><?= $emp['items_returned_at'] ? e(t('employees.done_on', ['date' => fmt_date((string) $emp['items_returned_at'])])) : e(t('employees.not_yet')) ?></small></span></li>
        <li class="check"><?= icon($finalEntry && $finalEntry['status'] === 'released' ? 'circle-check' : 'circle', $finalEntry && $finalEntry['status'] === 'released' ? 'text-success' : 'subtle') ?><span><?= e(t('employees.check_final_pay')) ?><small><?= $finalEntry ? e(t('employees.final_pay_status', ['status' => t('status.payroll.' . $finalEntry['status']), 'amount' => money($finalEntry['net_pay'])])) : e(t('employees.final_pay_pending')) ?></small></span></li>
        <li class="check"><?= icon($finalEntry && $finalEntry['status'] === 'released' ? 'circle-check' : 'circle', $finalEntry && $finalEntry['status'] === 'released' ? 'text-success' : 'subtle') ?><span><?= e(t('employees.check_leave_cash')) ?><small><?= e(t('employees.leave_cash_help')) ?></small></span></li>
        <li class="check"><?= icon(in_array($emp['status'], ['suspended', 'deactivated'], true) ? 'circle-check' : 'circle', in_array($emp['status'], ['suspended', 'deactivated'], true) ? 'text-success' : 'subtle') ?><span><?= e(t('employees.check_access')) ?><small><?= e(t('employees.access_help')) ?></small></span></li>
      </ul>
    </div>
<?php if ($canManage): ?>
    <div class="card-foot" style="justify-content:flex-start">
      <?php if (!$emp['items_returned_at']): ?><?= action_form(url('admin/employee.php'), ['action' => 'items_returned', 'id' => $id], t('employees.mark_items_returned'), 'secondary', null, 'box', '') ?><?php endif; ?>
      <?php if ((string) $emp['last_day'] >= today() && $emp['status'] !== 'deactivated'): ?><?= action_form(url('admin/employee.php'), ['action' => 'cancel_offboarding', 'id' => $id], t('employees.cancel_offboarding'), 'ghost', t('employees.cancel_offboarding_confirm'), 'rotate-left', '') ?><?php endif; ?>
    </div>
<?php endif; ?>
<?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($canDeactivate && $emp['status'] !== 'deactivated'): ?>
  <form method="post" action="<?= e(url('admin/employee.php')) ?>" class="card" data-confirm="<?= e(t('employees.deactivate_confirm', ['name' => $emp['full_name']])) ?>" data-confirm-tone="danger" novalidate>
    <div class="card-head"><h2 class="card-title"><?= icon('user-slash') ?> <?= e(t('employees.deactivate')) ?></h2></div>
    <div class="card-body stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="deactivate"><input type="hidden" name="id" value="<?= $id ?>">
      <?= alert('danger', t('employees.deactivate_help')) ?>
      <?= field_textarea('reason', t('common.reason'), '', [], ['required' => true, 'maxlength' => '255', 'rows' => '2']) ?>
    </div>
    <div class="card-foot"><button type="submit" class="btn btn-danger"><?= icon('user-slash') ?><span><?= e(t('employees.deactivate')) ?></span></button></div>
  </form>
<?php endif; ?>
</div>

<?php else:
    $logs = DB::all('SELECT l.*, u.full_name AS actor_name FROM activity_logs l LEFT JOIN users u ON u.id = l.actor_id WHERE (l.subject_type = ? AND l.subject_id = ?) OR l.actor_id = ? ORDER BY l.id DESC LIMIT 50', ['user', $id, $id]); ?>
<section class="card">
  <div class="card-head"><h2 class="card-title"><?= icon('clock-rotate-left') ?> <?= e(t('employees.tab_activity')) ?></h2></div>
<?php if (!$logs): ?>
  <?= empty_state('clock-rotate-left', t('profile.no_activity')) ?>
<?php else: ?>
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr><th><?= e(t('audit.when')) ?></th><th><?= e(t('audit.event')) ?></th><th><?= e(t('audit.by')) ?></th><th><?= e(t('audit.result')) ?></th></tr></thead>
    <tbody>
<?php foreach ($logs as $l): ?>
      <tr<?= $l['result'] === 'warning' ? ' class="highlight"' : ($l['result'] === 'failed' ? ' class="danger-row"' : '') ?>>
        <td class="nowrap"><?= e(fmt_datetime((string) $l['created_at'])) ?></td>
        <td><strong><?= e(t_opt('event.' . $l['event'], (string) $l['event'])) ?></strong><br><small class="muted"><?= e($l['message']) ?></small></td>
        <td><?= e($l['actor_name'] ?? t('audit.actor_' . $l['actor_type'])) ?></td>
        <td><?= status_badge('log', (string) $l['result']) ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>
</section>
<?php endif; ?>
<?php page_end();
