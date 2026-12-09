<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Leave queue (docs/system-flow.md 6.3, 6.4, 12.2).
// Urgency: red = starts within 2 days, yellow = waiting for a replacement, green = ready for decision.
// Admins see staff leave and their own; the Owner sees Admin leave and what waits for the Owner.
$user = require_role('admin', 'owner');

$tabs = [
    'open' => 'leave.tab_open',
    'replacement' => 'leave.tab_replacement',
    'approval' => 'leave.tab_approval',
    'decided' => 'leave.tab_decided',
];
$tab = query('tab');
if (!isset($tabs[$tab])) {
    $tab = 'open';
}
$q = trim(query('q'));

$counts = Leave::counts($user);
$countFor = [
    'open' => $counts['open_n'],
    'replacement' => $counts['replacement_n'],
    'approval' => $counts['approval_n'],
    'decided' => $counts['decided_n'],
];
$rows = Leave::queue($user, $tab);
if ($q !== '') {
    $needle = mb_strtolower($q);
    $rows = array_values(array_filter(
        $rows,
        static fn (array $r): bool => str_contains(mb_strtolower($r['full_name'] . ' ' . $r['employee_code']), $needle)
    ));
}

$tabLink = static fn (string $key): string => url('admin/leave.php', $key === 'open' ? [] : ['tab' => $key]);

/** Replacement summary for one request, as a badge. */
$coverBadge = static function (array $r): string {
    if ((int) $r['cover_total'] === 0) {
        return '<span class="muted small">' . e(t('leave.cover_none')) . '</span>';
    }
    if ((int) $r['cover_open'] > 0) {
        return badge(t('leave.cover_searching', ['n' => (int) $r['cover_open']]), 'info', 'user-group');
    }
    if ((int) $r['cover_gap'] > 0) {
        return badge(t('leave.cover_gap', ['n' => (int) $r['cover_gap']]), 'danger', 'triangle-exclamation');
    }
    if ((int) $r['cover_accepted_gap'] > 0) {
        return badge(t('leave.cover_accepted_gap', ['n' => (int) $r['cover_accepted_gap']]), 'warning', 'hand');
    }
    return badge(t('leave.cover_progress', ['done' => (int) $r['cover_done'], 'total' => (int) $r['cover_total']]), 'success', 'circle-check');
};

page_start(['title' => t('leave.title'), 'subtitle' => t('leave.subtitle'), 'active' => 'leave', 'user' => $user]);
?>
<div class="stats stats-compact mb-4">
  <div class="stat"><span class="stat-icon danger"><?= icon('triangle-exclamation') ?></span><div><p class="stat-label"><?= e(t('leave.stat_urgent')) ?></p><p class="stat-value"><?= $counts['urgent_n'] ?></p></div></div>
  <div class="stat"><span class="stat-icon warning"><?= icon('user-group') ?></span><div><p class="stat-label"><?= e(t('leave.stat_replacement')) ?></p><p class="stat-value"><?= $counts['replacement_n'] ?></p></div></div>
  <div class="stat"><span class="stat-icon info"><?= icon('circle-check') ?></span><div><p class="stat-label"><?= e(t('leave.stat_ready')) ?></p><p class="stat-value"><?= $counts['approval_n'] ?></p></div></div>
</div>

<nav class="tabs" aria-label="<?= e(t('leave.sections')) ?>">
<?php foreach ($tabs as $key => $label): ?>
  <a class="tab" href="<?= e($tabLink($key)) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e(t($label)) ?> <span class="count<?= $key === 'open' && $countFor[$key] > 0 ? ' hot' : '' ?>"><?= $countFor[$key] ?></span></a>
<?php endforeach; ?>
</nav>

<div class="row wrap between mb-4">
  <form method="get" action="<?= e(url('admin/leave.php')) ?>" class="row wrap" role="search">
    <?php if ($tab !== 'open'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
    <label class="sr-only" for="f-leave-q"><?= e(t('leave.search_label')) ?></label>
    <input class="input input-sm input-search" id="f-leave-q" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('leave.search_placeholder')) ?>">
    <button class="btn btn-secondary btn-sm" type="submit"><?= icon('magnifying-glass') ?><span><?= e(t('common.search')) ?></span></button>
  </form>
  <?php if ($tab !== 'decided'): ?>
  <div class="legend" aria-label="<?= e(t('leave.legend')) ?>">
    <span class="legend-item red"><?= e(t('leave.legend_red')) ?></span>
    <span class="legend-item yellow"><?= e(t('leave.legend_yellow')) ?></span>
    <span class="legend-item green"><?= e(t('leave.legend_green')) ?></span>
  </div>
  <?php endif; ?>
</div>

<section class="card">
<?php if (!$rows): ?>
  <?= empty_state('circle-check', $q !== '' ? t('common.no_match') : t('leave.none_title'), $q !== '' ? '' : t('leave.none_text')) ?>
<?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr>
      <th><?= e(t('leave.col_employee')) ?></th>
      <th><?= e(t('leave.col_leave')) ?></th>
      <th><?= e(t('leave.col_replacement')) ?></th>
      <th><?= e(t('leave.col_status')) ?></th>
      <th><?= e($tab === 'decided' ? t('leave.col_decided') : t('leave.col_filed')) ?></th>
      <th><span class="sr-only"><?= e(t('common.open')) ?></span></th>
    </tr></thead>
    <tbody>
<?php foreach ($rows as $r):
        $href = url('admin/leave-view.php', ['id' => (int) $r['id']]);
        $when = $tab === 'decided' ? ($r['decided_at'] ?? $r['cancelled_at'] ?? $r['updated_at']) : $r['created_at'];
        $urgent = $r['urgency'] !== null ? ' urgent-' . $r['urgency'] : ''; ?>
      <tr class="row-link" data-href="<?= e($href) ?>">
        <td class="<?= e(trim($urgent)) ?>">
          <div class="row">
            <?= avatar(['id' => (int) $r['user_id'], 'full_name' => (string) $r['full_name'], 'photo_path' => $r['photo_path']], 'sm') ?>
            <div>
              <a class="list-title" href="<?= e($href) ?>"><?= e($r['full_name']) ?></a>
              <p class="tiny muted"><?= e($r['employee_code']) ?><?= $r['station_name'] ? ' · ' . e($r['station_name']) : '' ?></p>
            </div>
          </div>
        </td>
        <td>
          <p class="list-title"><?= e(leave_type_name($r)) ?></p>
          <p class="small"><?= e(Leave::rangeText($r)) ?> <span class="muted">· <?= e(t('leave.days_count', ['days' => num((float) $r['days'])])) ?></span></p>
          <?php if ((int) $r['needs_owner'] === 1): ?><p class="tiny"><span class="chip accent"><?= icon('user-shield') ?> <?= e(t('leave.needs_owner_short')) ?></span></p><?php endif; ?>
        </td>
        <td><?= $coverBadge($r) ?></td>
        <td>
          <?= status_badge('leave', (string) $r['status']) ?>
          <?php if ((string) $r['status'] === 'waiting_owner' && $r['admin_recommendation']): ?>
          <p class="tiny muted mt-1"><?= e(t('leave.recommends_' . $r['admin_recommendation'])) ?></p>
          <?php endif; ?>
        </td>
        <td class="nowrap"><span title="<?= e(fmt_datetime($when !== null ? (string) $when : null)) ?>"><?= e(time_ago($when !== null ? (string) $when : null)) ?></span></td>
        <td class="actions"><?= button_link($href, t('leave.open'), 'secondary', 'arrow-right', 'btn-sm') ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>
</section>
<?php page_end();
