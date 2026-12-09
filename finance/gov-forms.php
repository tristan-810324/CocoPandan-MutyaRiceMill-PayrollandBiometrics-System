<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Government forms and remittance lists (docs/system-flow.md 8). Every figure comes from RELEASED payrolls,
// so it matches the payslips. Each list is a data schedule with the columns of the form. Check the official
// layout that the agency asks for before you file (docs/system-flow.md 18, item 2).
$user = require_role('finance', 'owner');

$defs = [
    'sss' => ['scope' => 'month', 'sheet' => 'SSS R-3'],
    'philhealth' => ['scope' => 'month', 'sheet' => 'PhilHealth'],
    'pagibig' => ['scope' => 'month', 'sheet' => 'Pag-IBIG'],
    '1601c' => ['scope' => 'month', 'sheet' => 'BIR 1601-C'],
    'alphalist' => ['scope' => 'year', 'sheet' => 'Alphalist'],
    '2316' => ['scope' => 'year', 'sheet' => 'BIR 2316'],
];
$type = isset($defs[query('form')]) ? query('form') : 'sss';
$def = $defs[$type];
$year = min(2100, max(2000, query_int('year', (int) date('Y'))));
$month = min(12, max(1, query_int('month', (int) date('n'))));
$format = query('format');
$from = $def['scope'] === 'month' ? sprintf('%04d-%02d-01', $year, $month) : sprintf('%04d-01-01', $year);
$to = $def['scope'] === 'month' ? date('Y-m-t', strtotime($from)) : sprintf('%04d-12-31', $year);
$periodText = $def['scope'] === 'month' ? t('month.' . $month) . ' ' . $year : (string) $year;

$people = DB::all(
    "SELECT e.user_id, u.full_name, emp.employee_code, emp.sss_no_enc, emp.philhealth_no_enc, emp.pagibig_no_enc, emp.tin_enc,
            SUM(e.gross_pay) AS gross, SUM(e.taxable_income) AS taxable, SUM(e.withholding_tax) AS tax,
            SUM(e.thirteenth_month) AS thirteenth, SUM(e.sss_ee) AS sss_ee, SUM(e.sss_er) AS sss_er, SUM(e.sss_ec) AS sss_ec,
            SUM(e.philhealth_ee) AS ph_ee, SUM(e.philhealth_er) AS ph_er, SUM(e.pagibig_ee) AS pi_ee, SUM(e.pagibig_er) AS pi_er
     FROM payroll_entries e
     JOIN payroll_periods p ON p.id = e.period_id
     JOIN users u ON u.id = e.user_id
     LEFT JOIN employees emp ON emp.user_id = e.user_id
     WHERE p.status = 'released' AND p.period_end BETWEEN ? AND ?
     GROUP BY e.user_id, u.full_name, emp.employee_code, emp.sss_no_enc, emp.philhealth_no_enc, emp.pagibig_no_enc, emp.tin_enc
     ORDER BY u.full_name",
    [$from, $to]
);

// Full numbers: Owner and Finance only (this page is for them)
$secret = static function (?string $enc): string {
    $plain = Crypto::decrypt($enc);
    return $plain !== null && $plain !== '' ? $plain : '—';
};

// Columns: [label, type (text|money), width, align]; row: value per column
$spec = match ($type) {
    'sss' => [
        'cols' => [[t('gov.col_sss_no'), 'text', 16, 'L'], [t('gov.col_name'), 'text', 30, 'L'], [t('gov.col_compensation'), 'money', 14, 'R'],
            [t('gov.col_ee'), 'money', 12, 'R'], [t('gov.col_er'), 'money', 12, 'R'], [t('gov.col_ec'), 'money', 10, 'R'], [t('gov.col_total'), 'money', 13, 'R']],
        'row' => static fn (array $p): array => [
            $secret($p['sss_no_enc']), (string) $p['full_name'], (float) $p['gross'],
            (float) $p['sss_ee'], (float) $p['sss_er'], (float) $p['sss_ec'],
            round((float) $p['sss_ee'] + (float) $p['sss_er'] + (float) $p['sss_ec'], 2),
        ],
    ],
    'philhealth' => [
        'cols' => [[t('gov.col_philhealth_no'), 'text', 18, 'L'], [t('gov.col_name'), 'text', 30, 'L'], [t('gov.col_compensation'), 'money', 14, 'R'],
            [t('gov.col_ee'), 'money', 12, 'R'], [t('gov.col_er'), 'money', 12, 'R'], [t('gov.col_total'), 'money', 13, 'R']],
        'row' => static fn (array $p): array => [
            $secret($p['philhealth_no_enc']), (string) $p['full_name'], (float) $p['gross'],
            (float) $p['ph_ee'], (float) $p['ph_er'], round((float) $p['ph_ee'] + (float) $p['ph_er'], 2),
        ],
    ],
    'pagibig' => [
        'cols' => [[t('gov.col_pagibig_no'), 'text', 18, 'L'], [t('gov.col_name'), 'text', 30, 'L'], [t('gov.col_compensation'), 'money', 14, 'R'],
            [t('gov.col_ee'), 'money', 12, 'R'], [t('gov.col_er'), 'money', 12, 'R'], [t('gov.col_total'), 'money', 13, 'R']],
        'row' => static fn (array $p): array => [
            $secret($p['pagibig_no_enc']), (string) $p['full_name'], (float) $p['gross'],
            (float) $p['pi_ee'], (float) $p['pi_er'], round((float) $p['pi_ee'] + (float) $p['pi_er'], 2),
        ],
    ],
    '1601c' => [
        'cols' => [[t('gov.col_tin'), 'text', 16, 'L'], [t('gov.col_name'), 'text', 30, 'L'], [t('gov.col_compensation'), 'money', 16, 'R'],
            [t('gov.col_taxable'), 'money', 16, 'R'], [t('gov.col_tax'), 'money', 14, 'R']],
        'row' => static fn (array $p): array => [
            $secret($p['tin_enc']), (string) $p['full_name'], (float) $p['gross'], (float) $p['taxable'], (float) $p['tax'],
        ],
    ],
    default => [
        'cols' => [[t('gov.col_code'), 'text', 10, 'L'], [t('gov.col_tin'), 'text', 15, 'L'], [t('gov.col_name'), 'text', 24, 'L'],
            [t('gov.col_compensation'), 'money', 13, 'R'], [t('gov.col_thirteenth'), 'money', 11, 'R'], [t('gov.col_taxable'), 'money', 13, 'R'],
            [t('gov.col_tax'), 'money', 12, 'R'], [t('gov.col_sss_ee'), 'money', 11, 'R'], [t('gov.col_ph_ee'), 'money', 11, 'R'], [t('gov.col_pi_ee'), 'money', 11, 'R']],
        'row' => static fn (array $p): array => [
            (string) ($p['employee_code'] ?? ''), $secret($p['tin_enc']), (string) $p['full_name'], (float) $p['gross'], (float) $p['thirteenth'],
            (float) $p['taxable'], (float) $p['tax'], (float) $p['sss_ee'], (float) $p['ph_ee'], (float) $p['pi_ee'],
        ],
    ],
};
$columns = $spec['cols'];
$rawRows = array_map($spec['row'], $people);
$rawTotals = [];
foreach ($columns as $i => [$label, $kind]) {
    $rawTotals[$i] = $i === 0 ? t('common.total') : ($kind === 'money' ? round(array_sum(array_column($rawRows, $i)), 2) : '');
}
$title = t('gov.' . $type . '_title');
$subtitle = $periodText;
$filename = $type . '-' . ($def['scope'] === 'month' ? sprintf('%04d-%02d', $year, $month) : (string) $year);

if ($format === 'pdf' || $format === 'xlsx') {
    if ($rawRows === []) {
        flash('warning', t('gov.none_released'));
        redirect('finance/gov-forms.php', ['form' => $type, 'year' => $year, 'month' => $month]);
    }
    Audit::log('report.exported', $title . ' (' . $subtitle . ') exported as ' . strtoupper($format), 'report', null, 'ok', ['form' => $type, 'format' => $format, 'from' => $from, 'to' => $to]);
    if ($format === 'pdf') {
        $pdfColumns = array_map(static fn (array $c): array => ['label' => $c[0], 'width' => $c[2], 'align' => $c[3]], $columns);
        $pdfRows = array_map(static fn (array $r): array => array_map(
            static fn ($v, $i) => $columns[$i][1] === 'money' ? num((float) $v) : (string) $v,
            $r,
            array_keys($r)
        ), $rawRows);
        $pdfTotals = array_map(static fn ($v, $i) => $columns[$i][1] === 'money' ? num((float) $v) : (string) $v, $rawTotals, array_keys($rawTotals));
        Pdf::table($title, $subtitle, $pdfColumns, $pdfRows, $pdfTotals, true)->send($filename . '.pdf', false);
    }
    Xlsx::download($filename . '.xlsx', $def['sheet'], array_map(static fn (array $c): array => ['label' => $c[0], 'type' => $c[1], 'width' => $c[2]], $columns), $rawRows, $rawTotals);
}

$exportQuery = ['form' => $type, 'year' => $year, 'month' => $month];
page_start([
    'title' => t('nav.gov_forms'),
    'subtitle' => t('gov.subtitle'),
    'active' => 'gov_forms',
    'user' => $user,
]);
?>
<section class="card mb-4">
  <div class="card-head">
    <form method="get" action="<?= e(url('finance/gov-forms.php')) ?>" class="row wrap" role="search">
      <?= field_select('form', t('gov.field_form'), array_combine(array_keys($defs), array_map(static fn (string $k): string => t('gov.' . $k . '_title'), array_keys($defs))), $type) ?>
      <?= field_select('month', t('gov.field_month'), array_combine(range(1, 12), array_map(static fn (int $m): string => t('month.' . $m), range(1, 12))), (string) $month) ?>
      <?= field_select('year', t('common.year'), array_combine(range((int) date('Y') - 3, (int) date('Y') + 1), range((int) date('Y') - 3, (int) date('Y') + 1)), (string) $year) ?>
      <button type="submit" class="btn btn-secondary btn-sm"><?= icon('rotate') ?><span><?= e(t('common.apply')) ?></span></button>
    </form>
    <div class="btn-row">
      <?= button_link(url('finance/gov-forms.php', $exportQuery + ['format' => 'pdf']), t('common.export_pdf'), 'secondary', 'file-pdf', 'btn-sm') ?>
      <?= button_link(url('finance/gov-forms.php', $exportQuery + ['format' => 'xlsx']), t('common.export_excel'), 'secondary', 'file-excel', 'btn-sm') ?>
    </div>
  </div>
  <div class="card-body">
    <p class="muted small"><?= e(t('gov.' . $type . '_help')) ?></p>
  </div>
</section>

<section class="card">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('landmark') ?> <?= e($title) ?></p>
      <p class="card-sub"><?= e($subtitle) ?></p>
    </div>
  </div>
<?php if ($rawRows === []): ?>
  <div class="card-body"><?= empty_state('landmark', t('gov.none_title'), t('gov.none_text')) ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
<?php foreach ($columns as [$label, $kind, , $align]): ?>
          <th scope="col" class="<?= $align === 'R' ? 'num' : '' ?>"><?= e((string) $label) ?></th>
<?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
<?php foreach ($rawRows as $row): ?>
        <tr>
<?php foreach ($row as $i => $value): ?>
          <td class="<?= $columns[$i][3] === 'R' ? 'num' : '' ?>"><?= $columns[$i][1] === 'money' ? e(num((float) $value)) : e((string) $value) ?></td>
<?php endforeach; ?>
        </tr>
<?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr class="strong">
<?php foreach ($rawTotals as $i => $value): ?>
          <td class="<?= $columns[$i][3] === 'R' ? 'num' : '' ?>"><?= $columns[$i][1] === 'money' ? e(num((float) $value)) : e((string) $value) ?></td>
<?php endforeach; ?>
        </tr>
      </tfoot>
    </table>
  </div>
<?php endif; ?>
</section>
<?php page_end();
