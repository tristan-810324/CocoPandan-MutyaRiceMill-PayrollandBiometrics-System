<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Team (docs/system-flow.md 2, 3.5): the Owner sees admin and finance accounts, and can suspend,
// reactivate, unlock, or deactivate them. Admins create accounts from the Employees page.
// The rules live in lib/Employees.php (canSuspend, canDeactivate, suspend, deactivate, unlock).
$user = require_role('owner');

if (is_post()) {
    $action = input('action');
    $id = input_int('id');
    $target = DB::one('SELECT * FROM users WHERE id = ?', [$id]);
    if ($target === null || $target['role'] === 'owner' || $target['role'] === 'employee') {
        abort(404);
    }
    $err = null;
    if ($action === 'suspend') {
        $err = Employees::suspend($user, $id, trim(input('reason')));
        $ok = 'team.suspended_ok';
    } elseif ($action === 'unsuspend') {
        $err = Employees::unsuspend($user, $id);
        $ok = 'team.reactivated_ok';
    } elseif ($action === 'deactivate') {
        $err = Employees::deactivate($user, $id, trim(input('reason')));
        $ok = 'team.deactivated_ok';
    } elseif ($action === 'unlock') {
        $err = Employees::unlock($user, $id);
        $ok = 'team.unlocked_ok';
    } else {
        abort(400);
    }
    flash($err === null ? 'success' : 'error', $err === null ? t($ok) : t($err));
    redirect('owner/team.php');
}

$members = DB::all(
    "SELECT u.id, u.full_name, u.email, u.role, u.status, u.last_login_at, u.locked_until, u.suspend_reason, e.employee_code
     FROM users u
     LEFT JOIN employees e ON e.user_id = u.id
     WHERE u.role IN ('admin','finance','owner')
     ORDER BY FIELD(u.role, 'owner','admin','finance'), u.full_name"
);

page_start([
    'title' => t('nav.team'),
    'subtitle' => t('team.subtitle'),
    'active' => 'team',
    'user' => $user,
]);
?>
<section class="card">
<?php if ($members === []): ?>
  <div class="card-body"><?= empty_state('users', t('team.none_title'), t('team.none_text')) ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col"><?= e(t('team.col_name')) ?></th>
          <th scope="col"><?= e(t('team.col_role')) ?></th>
          <th scope="col"><?= e(t('common.status')) ?></th>
          <th scope="col"><?= e(t('team.col_last_login')) ?></th>
          <th scope="col"><span class="sr-only"><?= e(t('common.actions')) ?></span></th>
        </tr>
      </thead>
      <tbody>
<?php foreach ($members as $m):
        $isSelf = (int) $m['id'] === (int) $user['id'];
        $locked = $m['locked_until'] !== null && strtotime((string) $m['locked_until']) > time();
?>
        <tr>
          <td>
            <div class="list-title"><?= e((string) $m['full_name']) ?><?= $isSelf ? ' <span class="tiny muted">(' . e(t('team.you')) . ')</span>' : '' ?></div>
            <div class="tiny muted"><?= e((string) $m['email']) ?></div>
          </td>
          <td><?= e(role_label((string) $m['role'])) ?></td>
          <td>
            <?= status_badge('account', (string) $m['status']) ?>
<?php if ($locked): ?>
            <div class="tiny text-danger"><?= e(t('team.locked_until', ['when' => fmt_datetime((string) $m['locked_until'])])) ?></div>
<?php endif; ?>
<?php if ($m['status'] === 'suspended' && $m['suspend_reason']): ?>
            <div class="tiny muted"><?= e((string) $m['suspend_reason']) ?></div>
<?php endif; ?>
          </td>
          <td class="small muted"><?= $m['last_login_at'] ? e(time_ago((string) $m['last_login_at'])) : e(t('team.never')) ?></td>
          <td class="nowrap">
<?php if (!$isSelf): ?>
            <div class="btn-row">
<?php if ($locked): ?>
              <?= action_form(url('owner/team.php'), ['action' => 'unlock', 'id' => (int) $m['id']], t('team.unlock'), 'ghost', '', 'unlock', '') ?>
<?php endif; ?>
<?php if ($m['status'] === 'suspended'): ?>
              <?= action_form(url('owner/team.php'), ['action' => 'unsuspend', 'id' => (int) $m['id']], t('team.reactivate'), 'ghost', '', 'play', '') ?>
<?php elseif ($m['status'] === 'active'): ?>
              <form method="post" action="<?= e(url('owner/team.php')) ?>" class="row" style="gap:6px;align-items:center;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="suspend">
                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                <label class="sr-only" for="sr-<?= (int) $m['id'] ?>"><?= e(t('team.reason')) ?></label>
                <input id="sr-<?= (int) $m['id'] ?>" class="input" name="reason" maxlength="255" required placeholder="<?= e(t('team.reason')) ?>" style="max-width:200px;">
                <button class="btn btn-ghost" type="submit"><?= e(t('team.suspend')) ?></button>
              </form>
<?php endif; ?>
<?php if ($m['status'] !== 'deactivated'): ?>
              <form method="post" action="<?= e(url('owner/team.php')) ?>" class="row" style="gap:6px;align-items:center;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="deactivate">
                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                <label class="sr-only" for="dr-<?= (int) $m['id'] ?>"><?= e(t('team.reason')) ?></label>
                <input id="dr-<?= (int) $m['id'] ?>" class="input" name="reason" maxlength="255" required placeholder="<?= e(t('team.reason')) ?>" style="max-width:200px;">
                <button class="btn btn-danger" type="submit" onclick="return confirm(<?= e(json_encode(t('team.deactivate_confirm'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)) ?>)"><?= e(t('team.deactivate')) ?></button>
              </form>
<?php endif; ?>
            </div>
<?php endif; ?>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
</section>
<p class="small muted mt-3"><?= e(t('team.create_note')) ?> <a href="<?= e(url('admin/employees.php')) ?>"><?= e(t('team.go_employees')) ?></a></p>
<?php page_end();
