<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Announcements (docs/system-flow.md 12.2, 12.4): Owner and Admin post to all staff. Staff read them on their home page.
$user = require_role('owner', 'admin');
$me = (int) $user['id'];
$formErrors = [];
$old = ['title' => '', 'body' => '', 'expires_on' => ''];

if (is_post()) {
    $action = input('action');
    if ($action === 'post') {
        $old = [
            'title' => trim(input('title')),
            'body' => trim((string) ($_POST['body'] ?? '')),
            'expires_on' => trim(input('expires_on')),
        ];
        if ($old['title'] === '' || mb_strlen($old['title']) > 150) {
            $formErrors['title'] = t('announce.err_title');
        }
        if ($old['body'] === '' || mb_strlen($old['body']) > 5000) {
            $formErrors['body'] = t('announce.err_body');
        }
        if ($old['expires_on'] !== '' && (!valid_date($old['expires_on']) || $old['expires_on'] < today())) {
            $formErrors['expires_on'] = t('announce.err_expiry');
        }
        if ($formErrors === []) {
            $id = DB::insert(
                'INSERT INTO announcements (title, body, posted_by, expires_on, is_active) VALUES (?, ?, ?, ?, 1)',
                [$old['title'], $old['body'], $me, $old['expires_on'] !== '' ? $old['expires_on'] : null]
            );
            Audit::log('announcement.posted', 'Announcement posted: ' . $old['title'], 'announcement', $id, 'ok');
            Notify::roles(['admin', 'finance', 'employee'], 'announcement_posted', ['title' => $old['title']], 'employee/index.php', $me);
            flash('success', t('announce.posted_ok'));
            redirect('admin/announcements.php');
        }
    } elseif ($action === 'toggle') {
        $id = input_int('id');
        $row = DB::one('SELECT id, title, is_active FROM announcements WHERE id = ?', [$id]);
        if ($row === null) {
            abort(404);
        }
        $active = (int) $row['is_active'] === 1 ? 0 : 1;
        DB::exec('UPDATE announcements SET is_active = ? WHERE id = ?', [$active, $id]);
        Audit::log($active ? 'announcement.shown' : 'announcement.hidden', ucfirst($active ? 'shown' : 'hidden') . ': ' . $row['title'], 'announcement', $id, 'ok');
        flash('success', t($active ? 'announce.shown_ok' : 'announce.hidden_ok'));
        redirect('admin/announcements.php');
    } else {
        abort(400);
    }
}

$rows = DB::all(
    "SELECT a.*, u.full_name AS poster
     FROM announcements a LEFT JOIN users u ON u.id = a.posted_by
     ORDER BY a.created_at DESC LIMIT 100"
);

page_start([
    'title' => t('nav.announcements'),
    'subtitle' => t('announce.subtitle'),
    'active' => 'announcements',
    'user' => $user,
]);
?>
<section class="card mb-4">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('bullhorn') ?> <?= e(t('announce.new_title')) ?></p>
      <p class="card-sub"><?= e(t('announce.new_help')) ?></p>
    </div>
  </div>
  <form method="post" action="<?= e(url('admin/announcements.php')) ?>" class="card-body stack" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="post">
    <?= error_summary(array_values($formErrors)) ?>
    <?= field_input('title', t('announce.field_title'), $old['title'], $formErrors, ['required' => true, 'maxlength' => 150]) ?>
    <?= field_textarea('body', t('announce.field_body'), $old['body'], $formErrors, ['required' => true, 'maxlength' => 5000, 'rows' => 4]) ?>
    <?= field_input('expires_on', t('announce.field_expiry'), $old['expires_on'], $formErrors, ['type' => 'date'], t('announce.field_expiry_help')) ?>
    <div><button type="submit" class="btn btn-primary"><?= icon('paper-plane') ?><span><?= e(t('announce.post_button')) ?></span></button></div>
  </form>
</section>

<section class="card">
  <div class="card-head">
    <div>
      <p class="card-title"><?= icon('list') ?> <?= e(t('announce.list_title')) ?></p>
    </div>
  </div>
<?php if ($rows === []): ?>
  <div class="card-body"><?= empty_state('bullhorn', t('announce.none_title'), t('announce.none_text')) ?></div>
<?php else: ?>
  <ul class="list">
<?php foreach ($rows as $a): ?>
    <li class="list-item">
      <div class="list-main">
        <p class="list-title"><?= e((string) $a['title']) ?> <?= badge((int) $a['is_active'] === 1 ? t('announce.status_shown') : t('announce.status_hidden'), (int) $a['is_active'] === 1 ? 'success' : 'neutral') ?></p>
        <p class="list-sub"><?= e((string) $a['body']) ?></p>
        <p class="tiny muted"><?= e(t('announce.posted_by', ['name' => (string) ($a['poster'] ?? '—'), 'when' => fmt_datetime((string) $a['created_at'])])) ?><?= $a['expires_on'] ? ' · ' . e(t('announce.expires', ['date' => fmt_date((string) $a['expires_on'])])) : '' ?></p>
      </div>
      <div class="list-side">
        <form method="post" action="<?= e(url('admin/announcements.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="toggle">
          <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
          <button class="btn btn-ghost" type="submit"><?= e((int) $a['is_active'] === 1 ? t('announce.hide') : t('announce.show')) ?></button>
        </form>
      </div>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?php page_end();
