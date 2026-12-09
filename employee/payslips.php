<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// My payslips (docs/system-flow.md 7.11, 12.1): only released periods. A payslip appears here
// when the Owner releases the period, and the employee also gets an email with the PDF.
$user = require_login();
$userId = (int) $user['id'];

if (!Auth::isStaff($user)) {
    page_start(['title' => t('nav.my_payslips'), 'active' => 'my_payslips', 'user' => $user]);
    echo '<section class="card"><div class="card-body">' . empty_state('user-shield', t('home.not_staff_title'), t('home.not_staff_text')) . '</div></section>';
    page_end();
    return;
}

$slips = DB::all(
    "SELECT e.id, e.period_id, e.gross_pay, e.total_deductions, e.net_pay, e.is_final_pay,
            p.period_start, p.period_end, p.pay_date, p.released_at
     FROM payroll_entries e JOIN payroll_periods p ON p.id = e.period_id
     WHERE e.user_id = ? AND p.status = 'released'
     ORDER BY p.period_start DESC, p.id DESC LIMIT 60",
    [$userId]
);

page_start([
    'title' => t('nav.my_payslips'),
    'subtitle' => t('payslips.subtitle'),
    'active' => 'my_payslips',
    'user' => $user,
]);
?>
<?php if ($slips === []): ?>
<section class="card">
  <div class="card-body"><?= empty_state('file-invoice-dollar', t('payslips.none_title'), t('payslips.none_text')) ?></div>
</section>
<?php else: ?>
<section class="card">
  <ul class="list">
<?php foreach ($slips as $s):
        $period = ['period_start' => $s['period_start'], 'period_end' => $s['period_end']];
?>
    <li class="list-item">
      <span class="list-icon accent"><?= icon('file-invoice-dollar') ?></span>
      <div class="list-main">
        <div class="list-title"><?= e(Payroll::periodLabel($period)) ?><?= (int) $s['is_final_pay'] === 1 ? ' · ' . e(t('payslip.final_pay')) : '' ?></div>
        <div class="list-sub"><?= e(t('payslips.paid_on', ['date' => fmt_date((string) $s['pay_date'], 'M j, Y')])) ?></div>
        <div class="list-sub"><?= e(t('payslips.breakdown', ['gross' => money($s['gross_pay']), 'deductions' => money($s['total_deductions'])])) ?></div>
      </div>
      <div class="list-side">
        <p class="strong"><?= e(money($s['net_pay'])) ?></p>
        <p class="tiny muted"><?= e(t('payslip.net_pay')) ?></p>
        <div class="btn-row mt-2">
          <?= button_link(url('employee/payslip.php', ['period' => (int) $s['period_id']]), t('payslips.view'), 'secondary', 'eye', 'btn-sm') ?>
          <?= button_link(url('file.php', ['kind' => 'payslip', 'period' => (int) $s['period_id'], 'download' => 1]), t('payslips.pdf'), 'secondary', 'download', 'btn-sm') ?>
        </div>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php page_end();
