<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];

/** Only links inside the app are followed. */
function notification_target(?string $link): ?string
{
    if ($link === null || $link === '' || !preg_match('~^[a-z0-9_/-]+\.php(\?[A-Za-z0-9_=&%.,-]*)?$~', $link)) {
        return null;
    }
    return $link;
}

if (is_post()) {
    $action = input('action');
    if ($action === 'read_all') {
        DB::exec('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$uid]);
        flash('success', t('notify.all_marked_read'));
    } elseif ($action === 'clear_read') {
        DB::exec('DELETE FROM notifications WHERE user_id = ? AND is_read = 1', [$uid]);
        flash('success', t('notify.cleared'));
    }
    redirect_back('notifications.php');
}

$open = query_int('open');
if ($open > 0) {
    $n = DB::one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [$open, $uid]);
    if ($n !== null) {
        DB::exec('UPDATE notifications SET is_read = 1 WHERE id = ?', [$open]);
        $target = notification_target($n['link']);
        if ($target !== null) {
            redirect($target);
        }
    }
    redirect('notifications.php');
}

$filter = query('show') === 'unread' ? 'unread' : 'all';
$page = page_number();
$perPage = 25;
$where = 'user_id = ?' . ($filter === 'unread' ? ' AND is_read = 0' : '');
$total = (int) DB::value('SELECT COUNT(*) FROM notifications WHERE ' . $where, [$uid]);
$rows = DB::all('SELECT * FROM notifications WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), [$uid]);
$unread = Notify::unreadCount($uid);

$actions = '';
if ($unread > 0) {
    $actions .= action_form(url('notifications.php'), ['action' => 'read_all'], t('notify.mark_all_read'), 'secondary', null, 'check-double', '');
}
if ($total > $unread) {
    $actions .= action_form(url('notifications.php'), ['action' => 'clear_read'], t('notify.clear_read'), 'ghost', t('notify.clear_read_confirm'), 'trash-can', '');
}

page_start(['title' => t('notify.title'), 'subtitle' => t('notify.subtitle'), 'active' => 'notifications', 'user' => $user, 'actions' => $actions, 'narrow' => true]);
?>
<nav class="tabs" aria-label="<?= e(t('notify.title')) ?>">
  <a class="tab" href="<?= e(url('notifications.php')) ?>"<?= $filter === 'all' ? ' aria-current="page"' : '' ?>><?= e(t('notify.all')) ?></a>
  <a class="tab" href="<?= e(url('notifications.php', ['show' => 'unread'])) ?>"<?= $filter === 'unread' ? ' aria-current="page"' : '' ?>><?= e(t('notify.unread')) ?> <span class="count<?= $unread > 0 ? ' hot' : '' ?>"><?= $unread ?></span></a>
</nav>
<div class="card">
<?php if (!$rows): ?>
  <?= empty_state('bell-slash', t($filter === 'unread' ? 'notify.none_unread' : 'notify.empty'), t('notify.empty_text')) ?>
<?php else: ?>
  <ul class="list">
<?php foreach ($rows as $n):
        $target = notification_target($n['link']); ?>
    <li>
      <a class="list-item" href="<?= e(url('notifications.php', ['open' => (int) $n['id']])) ?>">
        <span class="list-icon<?= (int) $n['is_read'] === 1 ? ' neutral' : '' ?>"><?= icon((int) $n['is_read'] === 1 ? 'envelope-open' : 'bell') ?></span>
        <span class="list-main">
          <span class="list-title"<?= (int) $n['is_read'] === 1 ? ' style="font-weight:600"' : '' ?>><?= e(Notify::text($n)) ?></span>
          <span class="list-sub"><?= e(time_ago((string) $n['created_at'])) ?> · <?= e(fmt_datetime((string) $n['created_at'])) ?></span>
        </span>
        <span class="list-side"><?php if ((int) $n['is_read'] === 0): ?><?= badge(t('notify.new'), 'success') ?><?php endif; ?><?php if ($target !== null): ?> <?= icon('chevron-right', 'subtle') ?><?php endif; ?></span>
      </a>
    </li>
<?php endforeach; ?>
  </ul>
  <?= pagination($total, $perPage, $page) ?>
<?php endif; ?>
</div>
<?php page_end();
