<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// One payslip of mine (docs/system-flow.md 7.11): the breakdown of earnings and deductions,
// shown in my language, with the PDF to open or download. Only released periods are visible.
$user = require_login();
$userId = (int) $user['id'];
$periodId = query_int('period');

$entry = DB::one(
    "SELECT e.*, p.period_start, p.period_end, p.pay_date, p.released_at, p.status AS period_status
     FROM payroll_entries e JOIN payroll_periods p ON p.id = e.period_id
     WHERE e.period_id = ? AND e.user_id = ? AND p.status = 'released'",
    [$periodId, $userId]
);
if ($entry === null) {
    abort(404);
}
$lines = Payslip::lines($entry, I18n::lang());
$company = Settings::get('company_name', 'Mutya Rice Mill');
$period = ['period_start' => $entry['period_start'], 'period_end' => $entry['period_end']];
$pdfOpen = url('file.php', ['kind' => 'payslip', 'period' => $periodId]);
$pdfSave = url('file.php', ['kind' => 'payslip', 'period' => $periodId, 'download' => 1]);
$station = (string) DB::value(
    'SELECT COALESCE(s.name, \'\') FROM employees e LEFT JOIN stations s ON s.id = e.station_id WHERE e.user_id = ?',
    [$userId]
);

page_start([
    'title' => t('payslip.title'),
    'subtitle' => Payroll::periodLabel($period),
    'back' => [url('employee/payslips.php'), t('payslips.back')],
    'active' => 'my_payslips',
    'user' => $user,
    'narrow' => true,
    'actions' => button_link($pdfOpen, t('payslips.open_pdf'), 'secondary', 'file-pdf', 'btn-sm')
        . ' ' . button_link($pdfSave, t('payslips.pdf'), 'primary', 'download', 'btn-sm'),
]);
?>
<section class="card">
  <div class="card-body">
    <p class="small muted"><?= e($company) ?></p>
    <dl class="kv mt-2">
      <dt><?= e(t('payslip.period')) ?></dt><dd><?= e(Payroll::periodLabel($period)) ?></dd>
      <dt><?= e(t('payslip.pay_date')) ?></dt><dd><?= e(fmt_date((string) $entry['pay_date'], 'M j, Y')) ?></dd>
      <dt><?= e(t('payslip.code')) ?></dt><dd><?= e((string) ($user['employee_code'] ?? '')) ?></dd>
      <dt><?= e(t('payslip.station')) ?></dt><dd><?= e($station) ?></dd>
      <dt><?= e(t('payslip.daily_rate')) ?></dt><dd><?= e(money($entry['daily_rate'])) ?></dd>
<?php if ((int) $entry['is_final_pay'] === 1): ?>
      <dt><?= e(t('payslip.final_pay')) ?></dt><dd><?= icon('flag-checkered') ?> <?= e(t('payslips.final_note')) ?></dd>
<?php endif; ?>
    </dl>
  </div>
</section>

<div class="grid-2 mt-4">
  <section class="card">
    <div class="card-head"><h2 class="card-title"><?= e(t('payslip.earnings')) ?></h2></div>
    <div class="table-wrap"><table class="table table-compact">
      <tbody>
<?php foreach ($lines['earnings'] as [$label, $amount]): ?>
        <tr><td><?= e((string) $label) ?></td><td class="text-right tabular<?= $amount < 0 ? ' text-danger' : '' ?>"><?= e(money($amount)) ?></td></tr>
<?php endforeach; ?>
        <tr class="total"><th><?= e(t('payslip.gross')) ?></th><th class="text-right tabular"><?= e(money($lines['gross'])) ?></th></tr>
      </tbody>
    </table></div>
  </section>
  <section class="card">
    <div class="card-head"><h2 class="card-title"><?= e(t('payslip.deductions')) ?></h2></div>
<?php if ($lines['deductions'] === []): ?>
    <div class="card-body"><p class="muted small"><?= e(t('payslips.no_deductions')) ?></p></div>
<?php else: ?>
    <div class="table-wrap"><table class="table table-compact">
      <tbody>
<?php foreach ($lines['deductions'] as [$label, $amount]): ?>
        <tr><td><?= e((string) $label) ?></td><td class="text-right tabular"><?= e(money($amount)) ?></td></tr>
<?php endforeach; ?>
        <tr class="total"><th><?= e(t('payslip.total_deductions')) ?></th><th class="text-right tabular"><?= e(money($lines['total_deductions'])) ?></th></tr>
      </tbody>
    </table></div>
<?php endif; ?>
  </section>
</div>

<section class="card mt-4">
  <div class="card-body">
    <div class="row wrap between">
      <div>
        <p class="small muted"><?= e(t('payslip.net_pay')) ?></p>
        <p class="big-number"><?= e(money($lines['net'])) ?></p>
      </div>
      <div class="stack-sm">
<?php foreach ($lines['summary'] as [$label, $value]): ?>
        <p class="small"><span class="muted"><?= e((string) $label) ?>:</span> <strong><?= e((string) $value) ?></strong></p>
<?php endforeach; ?>
      </div>
    </div>
    <p class="tiny muted mt-4"><?= e(t('payslip.footer')) ?></p>
  </div>
</section>
<?php page_end();
