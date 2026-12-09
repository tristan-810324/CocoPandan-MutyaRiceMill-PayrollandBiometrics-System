<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// Audit log (docs/system-flow.md 11, 12.2, 12.4). Each role sees only its scope (Audit::scopeFor).
// Owner sees everything. Admin sees attendance, leave, accounts, and devices. Finance sees payroll.
// Employees see their own activity in the profile page, not here.
$user = require_role('owner', 'admin', 'finance');
$role = (string) $user['role'];

[$scopeSql, $scopeParams] = Audit::scopeFor($role);

$q = trim(query('q'));
$result = query('result');
$page = max(1, (int) query('page', '1'));
$perPage = 25;

$where = [$scopeSql];
$params = $scopeParams;
if ($q !== '') {
    $where[] = '(message LIKE ? OR event LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if (in_array($result, ['ok', 'warning', 'failed'], true)) {
    $where[] = 'result = ?';
    $params[] = $result;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$total = (int) DB::value("SELECT COUNT(*) FROM activity_logs $whereSql", $params);
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$rows = DB::all(
    "SELECT l.*, u.full_name AS actor_name
     FROM activity_logs l
     LEFT JOIN users u ON u.id = l.actor_id
     $whereSql
     ORDER BY l.created_at DESC, l.id DESC
     LIMIT $perPage OFFSET " . (($page - 1) * $perPage),
    $params
);

// CSV export of the same filter (all pages, capped for safety)
if (query('export') === 'csv') {
    $all = DB::all(
        "SELECT l.created_at, l.actor_type, u.full_name AS actor_name, l.event, l.result, l.message
         FROM activity_logs l LEFT JOIN users u ON u.id = l.actor_id
         $whereSql ORDER BY l.created_at DESC, l.id DESC LIMIT 20000",
        $params
    );
    Audit::log('report.exported', 'Audit log exported as CSV', null, null, 'ok', ['rows' => count($all)]);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="audit-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'wb');
    fputcsv($out, ['created_at', 'actor_type', 'actor', 'event', 'result', 'message']);
    foreach ($all as $r) {
        // Guard against spreadsheet formula injection
        $msg = (string) $r['message'];
        if ($msg !== '' && in_array($msg[0], ['=', '+', '-', '@'], true)) {
            $msg = "'" . $msg;
        }
        fputcsv($out, [(string) $r['created_at'], (string) $r['actor_type'], (string) ($r['actor_name'] ?? ''), (string) $r['event'], (string) $r['result'], $msg]);
    }
    fclose($out);
    exit;
}

page_start([
    'title' => t('nav.audit'),
    'subtitle' => t('audit.subtitle_' . $role),
    'active' => 'audit',
    'user' => $user,
    'actions' => button_link(url('audit.php', ['export' => 'csv', 'q' => $q, 'result' => $result]), t('common.export_csv'), 'ghost', 'download'),
]);
?>
<section class="card">
  <form method="get" action="<?= e(url('audit.php')) ?>" class="card-body row" role="search">
    <div class="grow">
      <label class="sr-only" for="q"><?= e(t('common.search')) ?></label>
      <input id="q" class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('audit.search_placeholder')) ?>">
    </div>
    <div>
      <label class="sr-only" for="result"><?= e(t('common.status')) ?></label>
      <select id="result" class="input select" name="result">
        <option value=""><?= e(t('common.all')) ?></option>
<?php foreach (['ok' => t('audit.result_ok'), 'warning' => t('audit.result_warning'), 'failed' => t('audit.result_failed')] as $v => $label): ?>
        <option value="<?= e($v) ?>"<?= $result === $v ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn-ghost" type="submit"><?= e(t('common.apply')) ?></button>
  </form>

<?php if ($rows === []): ?>
  <div class="card-body"><?= empty_state('clipboard-list', t('audit.none_title'), t('audit.none_text')) ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col"><?= e(t('audit.col_when')) ?></th>
          <th scope="col"><?= e(t('audit.col_who')) ?></th>
          <th scope="col"><?= e(t('audit.col_event')) ?></th>
          <th scope="col"><?= e(t('common.status')) ?></th>
          <th scope="col"><?= e(t('audit.col_message')) ?></th>
        </tr>
      </thead>
      <tbody>
<?php foreach ($rows as $r): ?>
        <tr<?= $r['result'] === 'failed' ? ' class="row-danger"' : '' ?>>
          <td class="small muted nowrap"><?= e(fmt_datetime((string) $r['created_at'])) ?></td>
          <td class="small"><?= e((string) ($r['actor_name'] ?? '')) ?: e(t('audit.actor_' . $r['actor_type'])) ?></td>
          <td class="small"><?= e(I18n::has('event.' . $r['event']) ? t('event.' . $r['event']) : (string) $r['event']) ?></td>
          <td><?= status_badge('log', (string) $r['result']) ?></td>
          <td class="small"><?= e((string) $r['message']) ?></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination($total, $perPage, $page) ?>
<?php endif; ?>
</section>
<?php page_end();
