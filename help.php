<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// Help page (docs/system-flow.md 16.2): a short guide for each role, shown in the user's language.
$user = require_login();
$role = (string) $user['role'];

$guides = [
    'employee' => [
        ['help.emp_attendance_title', 'help.emp_attendance_text', 'employee/attendance.php'],
        ['help.emp_leave_title', 'help.emp_leave_text', 'employee/leave.php'],
        ['help.emp_schedule_title', 'help.emp_schedule_text', 'employee/schedule.php'],
        ['help.emp_payslip_title', 'help.emp_payslip_text', 'employee/payslips.php'],
        ['help.emp_profile_title', 'help.emp_profile_text', 'profile.php'],
    ],
    'admin' => [
        ['help.adm_employees_title', 'help.adm_employees_text', 'admin/employees.php'],
        ['help.adm_attendance_title', 'help.adm_attendance_text', 'admin/attendance.php'],
        ['help.adm_leave_title', 'help.adm_leave_text', 'admin/leave.php'],
        ['help.adm_devices_title', 'help.adm_devices_text', 'admin/devices.php'],
        ['help.adm_cash_title', 'help.adm_cash_text', 'admin/cash-advances.php'],
    ],
    'finance' => [
        ['help.fin_payroll_title', 'help.fin_payroll_text', 'finance/payroll.php'],
        ['help.fin_warnings_title', 'help.fin_warnings_text', 'finance/payroll.php'],
        ['help.fin_gov_title', 'help.fin_gov_text', 'finance/gov-forms.php'],
    ],
    'owner' => [
        ['help.own_approvals_title', 'help.own_approvals_text', 'owner/approvals.php'],
        ['help.own_payroll_title', 'help.own_payroll_text', 'finance/payroll.php'],
        ['help.own_audit_title', 'help.own_audit_text', 'audit.php'],
    ],
];
$items = $guides[$role] ?? $guides['employee'];

page_start([
    'title' => t('help.title'),
    'subtitle' => t('help.subtitle'),
    'active' => 'help',
    'user' => $user,
    'narrow' => true,
]);
?>
<div class="stack">
<?php foreach ($items as [$titleKey, $textKey, $link]): ?>
  <section class="card">
    <div class="card-body stack-sm">
      <h2 class="card-title"><?= e(t($titleKey)) ?></h2>
      <p class="muted"><?= e(t($textKey)) ?></p>
      <div><a class="btn btn-ghost" href="<?= e(url($link)) ?>"><?= e(t('help.open_page')) ?> <?= icon('arrow-right') ?></a></div>
    </div>
  </section>
<?php endforeach; ?>
  <section class="card">
    <div class="card-body stack-sm">
      <h2 class="card-title"><?= e(t('help.language_title')) ?></h2>
      <p class="muted"><?= e(t('help.language_text')) ?></p>
    </div>
  </section>
</div>
<?php page_end();
