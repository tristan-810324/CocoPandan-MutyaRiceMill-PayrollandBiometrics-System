<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// Reports (docs/system-flow.md 9, 12.2-12.4): one page, pick the report, the range, and the format.
// Definitions and rules: lib/Reports.php. Each role sees only the reports allowed for it.
$user = require_role('owner', 'admin', 'finance');
$role = (string) $user['role'];

$available = array_filter(array_keys(Reports::LIST), static fn (string $k): bool => Reports::allowed($k, $role));
if ($available === []) {
    abort(403);
}

$key = query('report', (string) reset($available));
if (!Reports::allowed($key, $role)) {
    abort(403);
}
$range = Reports::LIST[$key]['range'];
$today = today();
$from = query('from', add_days($today, -30));
$to = query('to', $today);
$periodId = (int) query('period', '0');

// Clean the range by report type
if ($range === 'day') {
    $to = $from;
} elseif ($range === 'month') {
    $from = substr($from, 0, 7) . '-01';
    $to = date('Y-m-t', strtotime($from));
} elseif ($range === 'year') {
    $from = substr($from, 0, 4) . '-01-01';
    $to = substr($from, 0, 4) . '-12-31';
} elseif ($range === 'week') {
    $to = $today;
    $from = add_days($today, -6);
}
if (!valid_date($from) || !valid_date($to) || $from > $to) {
    $to = $today;
    $from = add_days($today, -30);
}

$periods = $key === 'payroll_register'
    ? DB::all("SELECT id, period_start, period_end, status FROM payroll_periods WHERE status <> 'open' ORDER BY period_start DESC LIMIT 36")
    : [];
if ($key === 'payroll_register' && $periodId === 0 && $periods !== []) {
    $periodId = (int) $periods[0]['id'];
}

$format = query('format', 'view');
if (in_array($format, ['pdf', 'xlsx'], true)) {
    $report = Reports::build($key, $from, $to, $periodId);
    $file = $key . '-' . $from . '-' . $to;
    Audit::log('report.exported', 'Report exported: ' . $key . ' (' . $format . ')', 'report', null, 'ok', ['report' => $key, 'from' => $from, 'to' => $to, 'format' => $format]);

    $fmt = static function (string $type, $value): string {
        return match ($type) {
            'money' => money((float) $value),
            'number' => num((float) $value, 2),
            'int' => (string) (int) $value,
            default => (string) $value,
        };
    };
    $cols = $report['columns'];
    $rows = array_map(static function (array $r) use ($cols, $fmt): array {
        $out = [];
        foreach ($cols as $i => [$label, $type]) {
            $out[] = $fmt($type, $r[$i] ?? '');
        }
        return $out;
    }, $report['rows']);
    $totals = [];
    foreach ($cols as $i => [$label, $type]) {
        $totals[] = isset($report['totals'][$i]) ? $fmt($type, $report['totals'][$i]) : '';
    }
    $totalsRow = $report['totals'] === [] ? [] : $totals;

    if ($format === 'pdf') {
        $pdfCols = array_map(static fn (array $c): array => ['label' => $c[0], 'width' => $c[2], 'align' => $c[3]], $cols);
        Pdf::table($report['title'], $report['subtitle'], $pdfCols, $rows, $totalsRow, count($cols) > 4)->send($file . '.pdf', false);
    }
    Xlsx::download($file . '.xlsx', substr($report['title'], 0, 31), array_map(static fn (array $c): array => ['label' => $c[0], 'type' => $c[1], 'width' => $c[2]], $cols), $report['rows'], $report['totals']);
}

$report = Reports::build($key, $from, $to, $periodId);
Audit::log('report.generated', 'Report viewed: ' . $key, 'report', null, 'ok', ['report' => $key]);

$reportLabel = static fn (string $k): string => t('reports.' . $k);
$exportUrl = static fn (string $f): string => url('reports.php', ['report' => $key, 'from' => $from, 'to' => $to, 'period' => $periodId, 'format' => $f]);

page_start([
    'title' => t('nav.reports'),
    'subtitle' => t('reports.subtitle'),
    'active' => 'reports',
    'user' => $user,
]);
?>
<section class="card mb-4">
  <form method="get" action="<?= e(url('reports.php')) ?>" class="card-body grid-4" novalidate>
    <div>
      <label class="field-label" for="report"><?= e(t('reports.field_report')) ?></label>
      <select id="report" name="report" class="input select">
<?php foreach ($available as $k): ?>
        <option value="<?= e($k) ?>"<?= $k === $key ? ' selected' : '' ?>><?= e($reportLabel($k)) ?></option>
<?php endforeach; ?>
      </select>
    </div>
<?php if ($range === 'period'): ?>
    <div>
      <label class="field-label" for="period"><?= e(t('reports.field_period')) ?></label>
      <select id="period" name="period" class="input select">
<?php foreach ($periods as $p): ?>
        <option value="<?= (int) $p['id'] ?>"<?= (int) $p['id'] === $periodId ? ' selected' : '' ?>><?= e(fmt_date((string) $p['period_start'])) ?> – <?= e(fmt_date((string) $p['period_end'])) ?></option>
<?php endforeach; ?>
      </select>
    </div>
<?php else: ?>
    <div>
      <label class="field-label" for="from"><?= e(t('reports.field_from')) ?></label>
      <input id="from" class="input" type="date" name="from" value="<?= e($from) ?>">
    </div>
<?php if ($range !== 'day'): ?>
    <div>
      <label class="field-label" for="to"><?= e(t('reports.field_to')) ?></label>
      <input id="to" class="input" type="date" name="to" value="<?= e($to) ?>">
    </div>
<?php endif; ?>
<?php endif; ?>
    <div class="row" style="align-items:flex-end;">
      <button class="btn btn-primary" type="submit"><?= e(t('common.apply')) ?></button>
    </div>
  </form>
</section>

<section class="card">
  <div class="card-head">
    <div>
      <p class="card-title"><?= e($report['title']) ?></p>
      <p class="card-sub"><?= e($report['subtitle']) ?></p>
    </div>
    <div class="btn-row">
      <a class="btn btn-ghost" href="<?= e($exportUrl('pdf')) ?>"><?= icon('file-pdf') ?> <?= e(t('common.export_pdf')) ?></a>
      <a class="btn btn-ghost" href="<?= e($exportUrl('xlsx')) ?>"><?= icon('file-excel') ?> <?= e(t('common.export_excel')) ?></a>
    </div>
  </div>
<?php if ($report['rows'] === []): ?>
  <div class="card-body"><?= empty_state('chart-column', t('reports.none_title'), t('reports.none_text')) ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
<?php foreach ($report['columns'] as [$label, $type, $width, $align]): ?>
          <th scope="col"<?= $align === 'R' ? ' class="num"' : '' ?>><?= e((string) $label) ?></th>
<?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
<?php foreach ($report['rows'] as $r): ?>
        <tr>
<?php foreach ($report['columns'] as $i => [$label, $type, $width, $align]):
            $v = $r[$i] ?? '';
            $text = match ($type) {
                'money' => money((float) $v),
                'number' => num((float) $v, 2),
                'int' => (string) (int) $v,
                default => (string) $v,
            };
?>
          <td<?= $align === 'R' ? ' class="num"' : '' ?>><?= e($text) ?></td>
<?php endforeach; ?>
        </tr>
<?php endforeach; ?>
      </tbody>
<?php if ($report['totals'] !== []): ?>
      <tfoot>
        <tr>
<?php foreach ($report['columns'] as $i => [$label, $type, $width, $align]):
            $v = $report['totals'][$i] ?? '';
            $text = $v === '' ? '' : match ($type) {
                'money' => money((float) $v),
                'number' => num((float) $v, 2),
                'int' => (string) (int) $v,
                default => (string) $v,
            };
?>
          <th scope="row"<?= $align === 'R' ? ' class="num"' : '' ?>><?= e($text) ?></th>
<?php endforeach; ?>
        </tr>
      </tfoot>
<?php endif; ?>
    </table>
  </div>
<?php endif; ?>
</section>
<?php page_end();
