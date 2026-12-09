<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Invite link: the new user sets a password, then confirms the email with a code
$token = is_post() ? input('token') : query('token');
$invite = Auth::findInvite($token);

if (is_string($invite)) {
    $messages = [
        'invalid' => ['auth.invite_invalid_title', 'auth.invite_invalid_text'],
        'expired' => ['auth.invite_expired_title', 'auth.invite_expired_text'],
        'used' => ['auth.invite_used_title', 'auth.invite_used_text'],
        'already_active' => ['auth.invite_active_title', 'auth.invite_active_text'],
        'blocked' => ['auth.invite_blocked_title', 'auth.invite_blocked_text'],
    ];
    [$title, $text] = $messages[$invite] ?? $messages['invalid'];
    auth_start(t($title), t('auth.eyebrow_invite'), t($title), t($text), $invite === 'already_active' ? 'circle-check' : 'link-slash');
    ?>
        <a class="auth-button" href="<?= e(url('auth/login.php')) ?>"><span><?= e(t('auth.go_to_sign_in')) ?></span> <?= icon('arrow-right') ?></a>
<?php
    auth_end();
    exit;
}

$errors = [];
if (is_post()) {
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');
    $problem = Auth::passwordProblem($password, (string) $invite['email']);
    if ($problem !== null) {
        $errors['password'] = t($problem);
    } elseif (!hash_equals($password, $confirm)) {
        $errors['password_confirm'] = t('auth.password_mismatch');
    }
    if (!$errors) {
        $uid = (int) $invite['id'];
        Auth::setPassword($uid, $password);
        Auth::useToken((int) $invite['token_id']);
        Audit::log('account.password_set', 'Password set from the invite link', 'user', $uid, 'ok', [], $uid);
        session_regenerate_id(true);
        $_SESSION['pending_uid'] = $uid;
        $_SESSION['pending_purpose'] = 'activation_otp';
        $fresh = DB::one('SELECT * FROM users WHERE id = ?', [$uid]);
        Auth::sendCode($fresh, 'activation_otp');
        redirect('auth/verify.php');
    }
}

auth_start(t('auth.invite_title'), t('auth.eyebrow_invite'), t('auth.invite_heading', ['name' => $invite['full_name']]), t('auth.invite_desc'), 'key');
if ($errors) {
    echo auth_alert('error', t('form.fix_errors'));
}
?>
        <p class="auth-email-chip"><?= icon('envelope') ?> <?= e($invite['email']) ?></p>
        <form method="post" action="<?= e(url('auth/invite.php')) ?>" class="auth-form" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="token" value="<?= e($token) ?>">
          <input type="email" name="username" value="<?= e($invite['email']) ?>" autocomplete="username" hidden>
          <div>
            <?= auth_field('password', t('auth.new_password'), ['type' => 'password', 'icon' => 'lock', 'toggle' => true, 'error' => $errors['password'] ?? '', 'attrs' => ['required' => true, 'autocomplete' => 'new-password', 'minlength' => '8', 'maxlength' => '200', 'autofocus' => true, 'data-pw-checklist' => 'pw-rules']]) ?>
            <?= auth_password_rules('pw-rules') ?>
          </div>
          <?= auth_field('password_confirm', t('auth.confirm_password'), ['type' => 'password', 'icon' => 'lock', 'toggle' => true, 'error' => $errors['password_confirm'] ?? '', 'attrs' => ['required' => true, 'autocomplete' => 'new-password', 'maxlength' => '200']]) ?>
          <button type="submit" class="auth-button"><span><?= e(t('auth.set_password_continue')) ?></span> <?= icon('arrow-right') ?></button>
        </form>
        <p class="auth-note"><?= icon('circle-info') ?> <span><?= e(t('auth.invite_note')) ?></span></p>
<?php auth_end();
