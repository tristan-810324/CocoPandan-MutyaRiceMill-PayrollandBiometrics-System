<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];
$isStaff = Auth::isStaff($user);
$errors = [];
$pwErrors = [];

if (is_post()) {
    $action = input('action');
    if ($action === 'contact') {
        $phone = input('phone');
        $lang = I18n::pick(input('language'));
        if (!preg_match('/^[0-9+()\-\s]{7,20}$/', $phone)) {
            $errors['phone'] = t('employees.err_phone');
        } else {
            DB::exec('UPDATE users SET phone = ?, language = ? WHERE id = ?', [$phone, $lang, $uid]);
            $_SESSION['lang'] = $lang;
            if ($phone !== (string) $user['phone']) {
                Audit::log('account.phone_changed', 'Phone number changed', 'user', $uid);
            }
            flash('success', tl($lang, 'profile.saved'));
            redirect('profile.php');
        }
    } elseif ($action === 'photo') {
        $err = Employees::savePhoto($uid);
        flash($err === null ? 'success' : 'error', t($err === null ? 'profile.photo_saved' : $err));
        redirect('profile.php');
    } elseif ($action === 'remove_photo') {
        if (!empty($user['photo_path'])) {
            Upload::delete((string) $user['photo_path']);
            DB::exec('UPDATE users SET photo_path = NULL WHERE id = ?', [$uid]);
            Audit::log('account.photo', 'Profile photo removed', 'user', $uid);
        }
        flash('success', t('profile.photo_removed'));
        redirect('profile.php');
    } elseif ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if ($current === '' || $user['password_hash'] === null || !password_verify($current, (string) $user['password_hash'])) {
            $pwErrors['current_password'] = t('profile.err_current_password');
            Audit::log('account.password_change_failed', 'Wrong current password on the profile page', 'user', $uid, 'warning');
        } elseif (($problem = Auth::passwordProblem($new, (string) $user['email'])) !== null) {
            $pwErrors['new_password'] = t($problem);
        } elseif (password_verify($new, (string) $user['password_hash'])) {
            $pwErrors['new_password'] = t('auth.password_same');
        } elseif (!hash_equals($new, $confirm)) {
            $pwErrors['confirm_password'] = t('auth.password_mismatch');
        }
        if (!$pwErrors) {
            Auth::setPassword($uid, $new);
            Audit::log('account.password_changed', 'Password changed on the profile page', 'user', $uid);
            // Other sessions end; this one continues
            Auth::login(DB::one('SELECT * FROM users WHERE id = ?', [$uid]));
            Mailer::toUser($user, 'email.password_changed.subject', 'email.password_changed.heading', ['email.password_changed.line1', 'email.password_changed.line2'], ['time' => fmt_datetime(now())], null, null, 'recovery');
            flash('success', t('profile.password_changed'));
            redirect('profile.php');
        }
    }
}

$emp = $isStaff ? Employees::find($uid) : null;
$assignment = $emp['assignment'] ?? null;
$year = (int) date('Y');
$balances = $isStaff ? Leave::balances($uid, $year) : [];
$activity = DB::all(
    'SELECT * FROM activity_logs WHERE (actor_id = ? OR (subject_type = ? AND subject_id = ?)) ORDER BY id DESC LIMIT 12',
    [$uid, 'user', $uid]
);

page_start(['title' => t('profile.title'), 'subtitle' => t('profile.subtitle'), 'active' => 'profile', 'user' => $user]);
?>
<div class="grid-main">
  <div class="stack">
    <section class="card">
      <div class="card-body row wrap" style="gap:18px">
        <?= avatar($user, 'xl') ?>
        <div class="grow">
          <h2 style="font-size:21px"><?= e($user['full_name']) ?></h2>
          <p class="muted"><?= e(role_label($user['role'])) ?><?= $isStaff ? ' · ' . e($user['employee_code']) : '' ?><?= !empty($user['station_name']) ? ' · ' . e($user['station_name']) : '' ?></p>
          <div class="btn-row mt-3">
            <form method="post" action="<?= e(url('profile.php')) ?>" enctype="multipart/form-data" class="row wrap">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="photo">
              <label class="sr-only" for="f-photo"><?= e(t('profile.photo')) ?></label>
              <input id="f-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="input file-input" style="max-width:260px" required data-max-mb="5" data-too-big="<?= e(t('upload.too_big')) ?>">
              <button type="submit" class="btn btn-secondary btn-sm"><?= icon('camera') ?><span><?= e(t('profile.upload_photo')) ?></span></button>
            </form>
            <?php if (!empty($user['photo_path'])): ?>
              <?= action_form(url('profile.php'), ['action' => 'remove_photo'], t('profile.remove_photo'), 'ghost', t('profile.remove_photo_confirm'), 'trash-can') ?>
            <?php endif; ?>
          </div>
          <p class="field-help mt-2"><?= e(t('profile.photo_help')) ?></p>
        </div>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('address-card') ?> <?= e(t('profile.personal')) ?></h2></div>
      <form method="post" action="<?= e(url('profile.php')) ?>" class="card-body" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="contact">
        <div class="form-grid">
          <?= field_input('email_ro', t('profile.email'), (string) $user['email'], [], ['readonly' => true, 'type' => 'email'], t('profile.email_help')) ?>
          <?= field_input('phone', t('profile.phone'), old('phone', (string) $user['phone']), $errors, ['required' => true, 'type' => 'tel', 'autocomplete' => 'tel', 'maxlength' => '20']) ?>
          <?= field_select('language', t('profile.language'), ['en' => 'English', 'tl' => 'Tagalog'], old('language', (string) $user['language']), $errors, [], t('profile.language_help')) ?>
        </div>
        <div class="form-actions"><button type="submit" class="btn btn-primary"><?= icon('floppy-disk') ?><span><?= e(t('common.save_changes')) ?></span></button></div>
      </form>
    </section>

<?php if ($emp !== null): ?>
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('briefcase') ?> <?= e(t('profile.work')) ?></h2><span class="card-sub"><?= e(t('profile.work_help')) ?></span></div>
      <div class="card-body">
        <dl class="kv">
          <dt><?= e(t('employees.code')) ?></dt><dd><?= e($emp['employee_code']) ?></dd>
          <dt><?= e(t('employees.station')) ?></dt><dd><?= e($emp['station_name'] ?? '—') ?></dd>
          <dt><?= e(t('employees.shift')) ?></dt><dd><?= $assignment ? e(shift_text(['name' => $assignment['shift_name'], 'start_time' => $assignment['start_time'], 'end_time' => $assignment['end_time']])) : e(t('schedule.no_shift')) ?></dd>
          <dt><?= e(t('employees.rest_days')) ?></dt><dd><?= $assignment ? e(Schedule::restDaysLabel((string) $assignment['rest_days'])) : '—' ?></dd>
          <dt><?= e(t('employees.start_date')) ?></dt><dd><?= e(fmt_date((string) $emp['start_date'])) ?></dd>
          <dt><?= e(t('employees.employment_type')) ?></dt><dd><?= e(t('employees.type_' . $emp['employment_type'])) ?><?= $emp['employment_type'] === 'probationary' && $emp['regularization_date'] ? ' · ' . e(t('employees.regular_from', ['date' => fmt_date((string) $emp['regularization_date'])])) : '' ?></dd>
          <dt><?= e(t('employees.emergency_contact')) ?></dt><dd><?= e(trim(($emp['emergency_contact_name'] ?? '') . ' · ' . ($emp['emergency_contact_phone'] ?? ''), ' ·')) ?: '—' ?></dd>
          <dt><?= e(t('pay.sss_no')) ?></dt><dd><?= e(Employees::sensitive($emp, 'sss_no', $user)) ?></dd>
          <dt><?= e(t('pay.philhealth_no')) ?></dt><dd><?= e(Employees::sensitive($emp, 'philhealth_no', $user)) ?></dd>
          <dt><?= e(t('pay.pagibig_no')) ?></dt><dd><?= e(Employees::sensitive($emp, 'pagibig_no', $user)) ?></dd>
          <dt><?= e(t('pay.tin')) ?></dt><dd><?= e(Employees::sensitive($emp, 'tin', $user)) ?></dd>
        </dl>
      </div>
    </section>
<?php endif; ?>

    <section class="card" id="password">
      <div class="card-head"><h2 class="card-title"><?= icon('lock') ?> <?= e(t('profile.change_password')) ?></h2></div>
      <form method="post" action="<?= e(url('profile.php')) ?>#password" class="card-body" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <input type="email" name="username" value="<?= e($user['email']) ?>" autocomplete="username" hidden>
        <?= error_summary($pwErrors) ?>
        <div class="form-grid mt-3">
          <div class="span-2" style="max-width:420px"><?= field_input('current_password', t('profile.current_password'), '', $pwErrors, ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password', 'maxlength' => '200']) ?></div>
          <?= field_input('new_password', t('auth.new_password'), '', $pwErrors, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'minlength' => '8', 'maxlength' => '200', 'data-pw-checklist' => 'pw-rules']) ?>
          <?= field_input('confirm_password', t('auth.confirm_password'), '', $pwErrors, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'maxlength' => '200']) ?>
        </div>
        <ul class="check-list mt-3 small muted" id="pw-rules" aria-live="polite">
          <li data-rule="length"><i class="fa-regular fa-circle" aria-hidden="true"></i> <?= e(t('auth.rule_length')) ?></li>
          <li data-rule="letter"><i class="fa-regular fa-circle" aria-hidden="true"></i> <?= e(t('auth.rule_letter')) ?></li>
          <li data-rule="digit"><i class="fa-regular fa-circle" aria-hidden="true"></i> <?= e(t('auth.rule_digit')) ?></li>
        </ul>
        <div class="form-actions"><button type="submit" class="btn btn-primary"><?= icon('key') ?><span><?= e(t('profile.update_password')) ?></span></button></div>
      </form>
    </section>
  </div>

  <aside class="stack">
<?php if ($isStaff): ?>
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('umbrella-beach') ?> <?= e(t('leave.credits_title', ['year' => $year])) ?></h2></div>
      <div class="card-body"><?= leave_balance_list($balances, true) ?></div>
      <div class="card-foot"><?= button_link(url('employee/leave.php'), t('leave.request_leave'), 'secondary', 'plus', 'btn-sm') ?></div>
    </section>
<?php endif; ?>
    <section class="card">
      <div class="card-head"><h2 class="card-title"><?= icon('clock-rotate-left') ?> <?= e(t('profile.activity')) ?></h2></div>
      <div class="card-body">
<?php if (!$activity): ?>
        <p class="muted small"><?= e(t('profile.no_activity')) ?></p>
<?php else: ?>
        <ul class="timeline">
<?php foreach ($activity as $a): ?>
          <li class="<?= $a['result'] === 'warning' ? 'warn' : ($a['result'] === 'failed' ? 'bad' : '') ?>">
            <p class="timeline-title"><?= e(t_opt('event.' . $a['event'], (string) $a['message'])) ?></p>
            <p class="timeline-meta"><?= e(fmt_datetime((string) $a['created_at'])) ?></p>
          </li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
      </div>
    </section>
  </aside>
</div>
<?php page_end();
