<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Payroll periods (docs/system-flow.md 7.1, 12.3). Finance works on them, the Owner approves them.
$user = require_role('finance', 'owner');
Payroll::ensurePeriods(today());

$periods = DB::all(
    "SELECT p.*,
            (SELECT COUNT(*) FROM payroll_entries e WHERE e.period_id = p.id) AS people,
            (SELECT COALESCE(SUM(e.net_pay), 0) FROM payroll_entries e WHERE e.period_id = p.id) AS net
     FROM payroll_periods p
     ORDER BY p.period_start DESC, p.id DESC
     LIMIT 48"
);

page_start([
    'title' => t('nav.payroll'),
    'subtitle' => t('finance.periods_subtitle'),
    'active' => 'payroll',
    'user' => $user,
]);
?>
<section class="card">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('money-check-dollar') ?> <?= e(t('finance.periods_title')) ?></p>
      <p class="card-sub"><?= e(t('finance.periods_help')) ?></p>
    </div>
  </div>
<?php if ($periods === []): ?>
  <div class="card-body"><?= empty_state('money-check-dollar', t('finance.periods_none_title'), t('finance.periods_none_text')) ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col"><?= e(t('finance.col_period')) ?></th>
          <th scope="col"><?= e(t('finance.col_pay_date')) ?></th>
          <th scope="col"><?= e(t('common.status')) ?></th>
          <th scope="col" class="num"><?= e(t('finance.col_people')) ?></th>
          <th scope="col" class="num"><?= e(t('finance.col_net')) ?></th>
          <th scope="col"><?= e(t('finance.col_computed')) ?></th>
          <th scope="col"><span class="sr-only"><?= e(t('common.actions')) ?></span></th>
        </tr>
      </thead>
      <tbody>
<?php foreach ($periods as $p):
        $href = url('finance/period.php', ['id' => (int) $p['id']]);
?>
        <tr class="row-link" data-href="<?= e($href) ?>">
          <td><a class="list-title" href="<?= e($href) ?>"><?= e(Payroll::periodLabel($p)) ?></a></td>
          <td><?= e(fmt_date((string) $p['pay_date'])) ?></td>
          <td><?= status_badge('payroll', (string) $p['status']) ?></td>
          <td class="num"><?= (int) $p['people'] ?></td>
          <td class="num"><?= $p['status'] === 'open' ? '—' : e(money($p['net'])) ?></td>
          <td class="muted small"><?= $p['computed_at'] ? e(fmt_datetime((string) $p['computed_at'])) : '—' ?></td>
          <td class="num"><?= button_link($href, t('common.open'), 'secondary', 'arrow-right', 'btn-sm') ?></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
</section>
<?php page_end();
