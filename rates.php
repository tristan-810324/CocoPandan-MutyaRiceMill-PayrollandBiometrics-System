<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// Government rate tables (docs/system-flow.md 7.5): SSS, PhilHealth, Pag-IBIG, and BIR withholding brackets,
// each with an effective date. Owner edits them. Admin and Finance can view them.
// Rates are never hard-coded: payroll reads them through GovRates::current(agency, date).
$user = require_role('owner', 'admin', 'finance');
$isOwner = $user['role'] === 'owner';

if (is_post()) {
    if (!$isOwner) {
        abort(403);
    }
    if (input('action') === 'verify') {
        $id = input_int('id');
        $row = DB::one('SELECT id, agency, effective_from FROM gov_rates WHERE id = ?', [$id]);
        if ($row === null) {
            abort(404);
        }
        DB::exec('UPDATE gov_rates SET verified_at = NOW(), updated_by = ? WHERE id = ?', [(int) $user['id'], $id]);
        Settings::set('rates_verified_at', date('Y-m-d H:i:s'), (int) $user['id']);
        GovRates::forget();
        Audit::log('rates.verified', 'Rates verified: ' . strtoupper((string) $row['agency']) . ' from ' . fmt_date((string) $row['effective_from']), 'gov_rate', $id, 'ok');
        flash('success', t('rates.verified_ok'));
        redirect('rates.php');
    }
    abort(400);
}

$rows = DB::all('SELECT * FROM gov_rates ORDER BY FIELD(agency, "sss", "philhealth", "pagibig", "bir"), effective_from DESC');
$byAgency = [];
foreach ($rows as $r) {
    $byAgency[(string) $r['agency']][] = $r;
}
$verifiedAt = Settings::get('rates_verified_at', '');
$unverified = count(array_filter($rows, static fn(array $r): bool => $r['verified_at'] === null));

page_start([
    'title' => t('nav.rates'),
    'subtitle' => t('rates.subtitle'),
    'active' => 'rates',
    'user' => $user,
]);
?>
<?php if ($unverified > 0): ?>
<?= alert('warning', t('rates.unverified_text', ['count' => $unverified]), t('rates.unverified_title'), 'triangle-exclamation') ?>
<?php endif; ?>

<div class="stack">
<?php foreach (['sss', 'philhealth', 'pagibig', 'bir'] as $agency): ?>
  <section class="card">
    <div class="card-head">
      <div>
        <p class="card-title"><?= e(t('rates.agency_' . $agency)) ?></p>
        <p class="card-sub"><?= e(t('rates.agency_' . $agency . '_help')) ?></p>
      </div>
    </div>
<?php if (empty($byAgency[$agency])): ?>
    <div class="card-body"><?= empty_state('file-invoice-dollar', t('rates.none_title'), t('rates.none_text')) ?></div>
<?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th scope="col"><?= e(t('rates.col_effective')) ?></th>
            <th scope="col"><?= e(t('rates.col_notes')) ?></th>
            <th scope="col"><?= e(t('rates.col_verified')) ?></th>
            <?= $isOwner ? '<th scope="col"><span class="sr-only">' . e(t('common.actions')) . '</span></th>' : '' ?>
          </tr>
        </thead>
        <tbody>
<?php foreach ($byAgency[$agency] as $r): ?>
          <tr>
            <td class="nowrap"><?= e(fmt_date((string) $r['effective_from'])) ?></td>
            <td class="small"><?= e((string) ($r['notes'] ?? '')) ?: '—' ?>
              <details class="tiny muted"><summary><?= e(t('rates.show_values')) ?></summary><pre class="tiny" style="white-space:pre-wrap;"><?= e((string) json_encode(json_decode((string) $r['params'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre></details>
            </td>
            <td class="small"><?= $r['verified_at'] ? e(fmt_datetime((string) $r['verified_at'])) : badge(t('rates.not_verified'), 'warning') ?></td>
<?php if ($isOwner): ?>
            <td>
<?php if ($r['verified_at'] === null): ?>
              <?= action_form(url('rates.php'), ['action' => 'verify', 'id' => (int) $r['id']], t('rates.mark_verified'), 'ghost', t('rates.verify_confirm'), 'circle-check', '') ?>
<?php endif; ?>
            </td>
<?php endif; ?>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    </div>
<?php endif; ?>
  </section>
<?php endforeach; ?>

  <section class="card">
    <div class="card-body stack-sm">
      <p class="card-title"><?= e(t('rates.last_verified')) ?></p>
      <p class="muted"><?= $verifiedAt !== '' ? e(fmt_datetime($verifiedAt)) : e(t('rates.never_verified')) ?></p>
      <p class="small muted"><?= e(t('rates.official_note')) ?></p>
    </div>
  </section>
</div>
<?php page_end();
