<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Forgot password, step 1: the email. The answer is the same whether or not
// the email is registered, so the page cannot be used to find accounts.
$error = '';
$email = '';
if (is_post()) {
    $email = mb_strtolower(input('email'));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        $error = t('auth.email_invalid');
    } else {
        $user = DB::one("SELECT * FROM users WHERE email = ? AND status = 'active' AND password_hash IS NOT NULL", [$email]);
        $uid = $user !== null ? (int) $user['id'] : 0;
        if ($user !== null && Auth::otpCooldown($uid, 'reset_otp') === 0) {
            Auth::sendCode($user, 'reset_otp');
        }
        session_regenerate_id(true);
        $_SESSION['reset'] = ['email' => $email, 'uid' => $uid, 'tries' => 0, 'at' => time()];
        redirect('auth/reset.php');
    }
}

auth_start(t('auth.forgot_title'), t('auth.eyebrow_recovery'), t('auth.forgot_heading'), t('auth.forgot_desc'), 'key');
if ($error !== '') {
    echo auth_alert('error', $error);
}
?>
        <form method="post" action="<?= e(url('auth/forgot.php')) ?>" class="auth-form" novalidate>
          <?= csrf_field() ?>
          <?= auth_field('email', t('auth.email'), ['type' => 'email', 'icon' => 'envelope', 'value' => $email, 'error' => $error, 'attrs' => ['required' => true, 'autocomplete' => 'email', 'placeholder' => t('auth.email_placeholder'), 'autofocus' => true, 'inputmode' => 'email', 'maxlength' => '190']]) ?>
          <button type="submit" class="auth-button"><span><?= e(t('auth.send_code')) ?></span> <?= icon('paper-plane') ?></button>
        </form>
        <p class="auth-switch"><?= e(t('auth.remembered')) ?> <a href="<?= e(url('auth/login.php')) ?>"><?= e(t('auth.back_to_sign_in')) ?></a></p>
<?php auth_end();
