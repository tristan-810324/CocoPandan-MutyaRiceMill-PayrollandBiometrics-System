<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Finance dashboard (docs/system-flow.md 12.3): the period to work on, the warnings to clear,
// the next pay date and the latest periods.
$user = require_role('finance', 'owner');
Payroll::ensurePeriods(today());

$current = DB::one("SELECT * FROM payroll_periods WHERE status <> 'released' ORDER BY period_start ASC LIMIT 1")
    ?? DB::one('SELECT * FROM payroll_periods ORDER BY period_start DESC LIMIT 1');
$currentId = $current !== null ? (int) $current['id'] : 0;
$currentWarnings = $currentId > 0 ? Payroll::periodWarnings($currentId) : [];
$warningPeople = array_sum($currentWarnings);
$currentTotals = $currentId > 0 && (int) DB::value('SELECT COUNT(*) FROM payroll_entries WHERE period_id = ?', [$currentId]) > 0
    ? Payroll::totals($currentId)
    : null;
$nextPay = Payroll::nextPayDate(today());
$releasedThisYear = (int) DB::value("SELECT COUNT(*) FROM payroll_periods WHERE status = 'released' AND YEAR(period_end) = ?", [(int) date('Y')]);
$advancesOpen = (int) DB::value("SELECT COUNT(*) FROM cash_advances WHERE status = 'approved'");
$recent = DB::all('SELECT * FROM payroll_periods ORDER BY period_start DESC, id DESC LIMIT 6');

page_start([
    'title' => t('nav.dashboard'),
    'subtitle' => t('finance.dash_subtitle'),
    'active' => 'dashboard',
    'user' => $user,
]);
?>
<div class="stats mb-4">
  <div class="stat"><span class="stat-icon warning"><?= icon('triangle-exclamation') ?></span><div><p class="stat-label"><?= e(t('finance.stat_warnings')) ?></p><p class="stat-value"><?= (int) $warningPeople ?></p><p class="stat-meta"><?= e(t('finance.stat_warnings_help', ['kinds' => count($currentWarnings)])) ?></p></div></div>
  <div class="stat"><span class="stat-icon"><?= icon('wallet') ?></span><div><p class="stat-label"><?= e(t('finance.stat_net')) ?></p><p class="stat-value"><?= $currentTotals !== null ? e(money($currentTotals['net'])) : '—' ?></p><p class="stat-meta"><?= e(t('finance.stat_this_period')) ?></p></div></div>
  <div class="stat"><span class="stat-icon info"><?= icon('calendar-check') ?></span><div><p class="stat-label"><?= e(t('finance.stat_next_pay')) ?></p><p class="stat-value"><?= $nextPay ? e(fmt_date($nextPay)) : '—' ?></p><p class="stat-meta"><?= e(t('finance.stat_pay_rule')) ?></p></div></div>
  <div class="stat"><span class="stat-icon accent"><?= icon('paper-plane') ?></span><div><p class="stat-label"><?= e(t('finance.stat_released_year')) ?></p><p class="stat-value"><?= $releasedThisYear ?></p></div></div>
  <div class="stat"><span class="stat-icon"><?= icon('hand-holding-dollar') ?></span><div><p class="stat-label"><?= e(t('finance.stat_advances')) ?></p><p class="stat-value"><?= $advancesOpen ?></p></div></div>
</div>

<div class="grid-main">
  <section class="card">
    <div class="card-head">
      <div>
        <p class="card-title"><?= icon('money-check-dollar') ?> <?= e(t('finance.current_title')) ?></p>
        <p class="card-sub"><?= e(t('finance.current_help')) ?></p>
      </div>
<?php if ($current !== null): ?>
      <?= button_link(url('finance/period.php', ['id' => $currentId]), t('finance.open_period'), 'primary', 'arrow-right', 'btn-sm') ?>
<?php endif; ?>
    </div>
<?php if ($current === null): ?>
    <div class="card-body"><?= empty_state('money-check-dollar', t('finance.periods_none_title'), t('finance.periods_none_text')) ?></div>
<?php else: ?>
    <div class="card-body stack">
      <div class="row wrap">
        <p class="strong"><?= e(Payroll::periodLabel($current)) ?></p>
        <?= status_badge('payroll', (string) $current['status']) ?>
        <span class="muted small"><?= e(t('finance.pay_date_label', ['date' => fmt_date((string) $current['pay_date'])])) ?></span>
      </div>
<?php if ($currentWarnings === []): ?>
      <p class="muted"><?= e(t('finance.warnings_none')) ?></p>
<?php else: ?>
      <div>
        <p class="small strong mb-2"><?= e(t('finance.warnings_to_clear')) ?></p>
        <ul class="stack-sm">
<?php foreach ($currentWarnings as $code => $count): ?>
          <li class="row between"><span><?= e(t('payroll.warn_' . $code)) ?></span><span class="badge badge-warning"><?= (int) $count ?></span></li>
<?php endforeach; ?>
        </ul>
      </div>
<?php endif; ?>
    </div>
<?php endif; ?>
  </section>

  <aside class="stack">
    <section class="card">
      <div class="card-head"><p class="card-title"><?= icon('clock-rotate-left') ?> <?= e(t('finance.recent_title')) ?></p></div>
<?php if ($recent === []): ?>
      <div class="card-body"><p class="muted small"><?= e(t('finance.periods_none_text')) ?></p></div>
<?php else: ?>
      <ul class="list">
<?php foreach ($recent as $p): ?>
        <li class="list-item">
          <div class="list-main">
            <a class="list-title" href="<?= e(url('finance/period.php', ['id' => (int) $p['id']])) ?>"><?= e(Payroll::periodLabel($p)) ?></a>
            <div class="list-sub"><?= e(t('finance.pay_date_label', ['date' => fmt_date((string) $p['pay_date'])])) ?></div>
          </div>
          <?= status_badge('payroll', (string) $p['status']) ?>
        </li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>
    </section>

    <section class="card">
      <div class="card-head"><p class="card-title"><?= icon('bolt') ?> <?= e(t('finance.quick_title')) ?></p></div>
      <div class="card-body stack-sm">
        <?= button_link(url('finance/payroll.php'), t('finance.quick_periods'), 'secondary', 'money-check-dollar') ?>
        <?= button_link(url('finance/pay-profiles.php'), t('finance.quick_profiles'), 'secondary', 'id-card') ?>
        <?= button_link(url('finance/gov-forms.php'), t('finance.quick_gov'), 'secondary', 'landmark') ?>
        <?= button_link(url('admin/cash-advances.php'), t('finance.quick_advances'), 'secondary', 'hand-holding-dollar') ?>
        <?= button_link(url('rates.php'), t('finance.quick_rates'), 'secondary', 'scale-balanced') ?>
      </div>
    </section>
  </aside>
</div>
<?php page_end();
