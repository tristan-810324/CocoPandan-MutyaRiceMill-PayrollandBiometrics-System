<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Admin adds Employees; the Owner adds Admin and Finance accounts.
$user = require_role('admin', 'owner');
$roles = Employees::creatableRoles($user);
if (!$roles) {
    abort(403);
}
$back = $user['role'] === 'owner' ? ['owner/team.php', t('nav.team')] : ['admin/employees.php', t('employees.title')];

$errors = [];
$values = ['role' => in_array(query('role'), $roles, true) ? query('role') : $roles[0], 'rest_days' => [7], 'start_date' => today(), 'language' => 'tl', 'employment_type' => 'probationary'];
if (is_post()) {
    $values = employee_form_input();
    $result = Employees::create($user, $values);
    if (!$result['errors']) {
        flash($result['emailed'] ? 'success' : 'warning', t($result['emailed'] ? 'employees.created_invited' : 'employees.created_email_failed', ['name' => $values['full_name'], 'code' => $result['code'], 'email' => $result['clean']['email']]));
        redirect('admin/employee.php', ['id' => $result['id']]);
    }
    $errors = $result['errors'];
}

if (!station_options() || !shift_options()) {
    page_start(['title' => t('employees.add'), 'active' => $user['role'] === 'owner' ? 'team' : 'employees', 'user' => $user, 'back' => [url($back[0]), $back[1]], 'narrow' => true]);
    echo '<div class="card">' . empty_state('sitemap', t('employees.setup_first_title'), t('employees.setup_first_text'), button_link(url('admin/setup.php'), t('nav.setup'), 'primary', 'sitemap')) . '</div>';
    page_end();
    exit;
}

page_start([
    'title' => t($user['role'] === 'owner' ? 'employees.add_team' : 'employees.add'),
    'subtitle' => t('employees.add_subtitle'),
    'active' => $user['role'] === 'owner' ? 'team' : 'employees',
    'user' => $user,
    'back' => [url($back[0]), $back[1]],
    'narrow' => true,
]);
?>
<form method="post" action="<?= e(url('admin/employee-new.php')) ?>" class="card" novalidate>
  <div class="card-body">
    <?= csrf_field() ?>
    <?= error_summary($errors) ?>
    <?= alert('info', t('employees.invite_explainer', ['hours' => Settings::int('invite_expiry_hours')]), null, 'envelope-open-text') ?>
    <div class="mt-4"><?= employee_form_fields($values, $errors, ['creating' => true, 'roles' => $roles]) ?></div>
  </div>
  <div class="card-foot">
    <a class="btn btn-secondary" href="<?= e(url($back[0])) ?>"><?= e(t('common.cancel')) ?></a>
    <button type="submit" class="btn btn-primary"><?= icon('paper-plane') ?><span><?= e(t('employees.create_and_invite')) ?></span></button>
  </div>
</form>
<?php page_end();
