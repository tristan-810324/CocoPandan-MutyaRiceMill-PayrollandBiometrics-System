<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Forgot password, steps 2 and 3: the code from the email, then the new password
$state = $_SESSION['reset'] ?? null;
if (!is_array($state) || empty($state['email']) || (time() - (int) ($state['at'] ?? 0)) > 3600) {
    unset($_SESSION['reset']);
    redirect('auth/forgot.php');
}
$uid = (int) $state['uid'];
$token = (string) ($state['token'] ?? '');
$step = $token !== '' ? 'password' : 'code';
$maxTries = max(1, Settings::int('otp_max_attempts'));

$error = '';
$errors = [];
if (is_post()) {
    $action = input('action');
    if ($action === 'restart') {
        unset($_SESSION['reset']);
        redirect('auth/forgot.php');
    }

    if ($action === 'resend' && $step === 'code') {
        if ($uid > 0) {
            $wait = Auth::otpCooldown($uid, 'reset_otp');
            if ($wait > 0) {
                flash('error', t('auth.resend_wait', ['seconds' => $wait]));
                redirect('auth/reset.php');
            }
            $user = DB::one("SELECT * FROM users WHERE id = ? AND status = 'active'", [$uid]);
            if ($user !== null) {
                Auth::sendCode($user, 'reset_otp');
            }
        }
        $_SESSION['reset']['tries'] = 0;
        flash('success', t('auth.code_resent'));
        redirect('auth/reset.php');
    }

    if ($action === 'verify' && $step === 'code') {
        if ($uid === 0) {
            // Unknown email: behave like a wrong code
            $tries = (int) ($state['tries'] ?? 0) + 1;
            $_SESSION['reset']['tries'] = $tries;
            $error = $tries >= $maxTries ? t('auth.code_too_many') : t('auth.code_wrong', ['left' => $maxTries - $tries]);
        } else {
            $check = Auth::verifyOtp($uid, 'reset_otp', input('code'));
            if ($check['status'] === 'ok') {
                $_SESSION['reset']['token'] = Auth::createResetSession($uid);
                redirect('auth/reset.php');
            }
            $error = $check['status'] === 'wrong' ? t('auth.code_wrong', ['left' => (int) $check['left']])
                : ($check['status'] === 'expired' ? t('auth.code_expired')
                : ($check['status'] === 'too_many' ? t('auth.code_too_many') : t('auth.code_none')));
        }
    }

    if ($action === 'password' && $step === 'password') {
        $session = Auth::findResetSession($uid, $token);
        $user = DB::one("SELECT * FROM users WHERE id = ? AND status = 'active'", [$uid]);
        if ($session === null || $user === null) {
            unset($_SESSION['reset']);
            flash('error', t('auth.reset_expired'));
            redirect('auth/forgot.php');
        }
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $problem = Auth::passwordProblem($password, (string) $user['email']);
        if ($problem !== null) {
            $errors['password'] = t($problem);
        } elseif ($user['password_hash'] !== null && password_verify($password, (string) $user['password_hash'])) {
            $errors['password'] = t('auth.password_same');
        } elseif (!hash_equals($password, $confirm)) {
            $errors['password_confirm'] = t('auth.password_mismatch');
        }
        if (!$errors) {
            Auth::setPassword($uid, $password);
            Auth::useToken((int) $session['id']);
            unset($_SESSION['reset']);
            Audit::log('auth.password_reset', 'Password changed with a reset code', 'user', $uid, 'ok', [], $uid);
            Mailer::toUser($user, 'email.password_changed.subject', 'email.password_changed.heading', ['email.password_changed.line1', 'email.password_changed.line2'], ['time' => fmt_datetime(now())], null, null, 'recovery');
            redirect('auth/login.php', ['reset' => 1]);
        }
    }
}

if ($step === 'code') {
    $wait = $uid > 0 ? Auth::otpCooldown($uid, 'reset_otp') : max(0, Settings::int('otp_resend_seconds') - (time() - (int) $state['at']));
    auth_start(t('auth.reset_code_title'), t('auth.eyebrow_recovery'), t('auth.reset_code_heading'), t('auth.reset_code_desc', ['minutes' => max(1, Settings::int('otp_minutes'))]), 'envelope-open-text');
    if ($error !== '') {
        echo auth_alert('error', $error);
    }
    ?>
        <p class="auth-email-chip"><?= icon('envelope') ?> <?= e($state['email']) ?></p>
        <form method="post" action="<?= e(url('auth/reset.php')) ?>" class="auth-form" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="verify">
          <div class="auth-field">
            <label for="f-code"><?= e(t('auth.code_label')) ?></label>
            <input id="f-code" name="code" class="auth-otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required autofocus data-otp<?= $error !== '' ? ' aria-invalid="true"' : '' ?>>
            <p class="auth-help"><?= e(t('auth.code_help')) ?></p>
          </div>
          <button type="submit" class="auth-button"><span><?= e(t('auth.verify_button')) ?></span> <?= icon('arrow-right') ?></button>
        </form>
        <div class="auth-row">
          <form method="post" action="<?= e(url('auth/reset.php')) ?>" class="auth-resend-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="resend">
            <button type="submit" class="auth-link" id="resend-btn"><?= e(t('auth.resend_code')) ?></button>
            <?php if ($wait > 0): ?><span data-countdown="<?= (int) $wait ?>" data-countdown-target="resend-btn"> (<span data-countdown-text><?= (int) $wait ?></span>s)</span><?php endif; ?>
          </form>
          <form method="post" action="<?= e(url('auth/reset.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="restart">
            <button type="submit" class="auth-link"><?= e(t('auth.use_other_email')) ?></button>
          </form>
        </div>
<?php
    auth_end();
    exit;
}

auth_start(t('auth.new_password_title'), t('auth.eyebrow_recovery'), t('auth.new_password_heading'), t('auth.new_password_desc'), 'lock');
if ($errors) {
    echo auth_alert('error', t('form.fix_errors'));
}
?>
        <form method="post" action="<?= e(url('auth/reset.php')) ?>" class="auth-form" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="password">
          <input type="email" name="username" value="<?= e($state['email']) ?>" autocomplete="username" hidden>
          <div>
            <?= auth_field('password', t('auth.new_password'), ['type' => 'password', 'icon' => 'lock', 'toggle' => true, 'error' => $errors['password'] ?? '', 'attrs' => ['required' => true, 'autocomplete' => 'new-password', 'minlength' => '8', 'maxlength' => '200', 'autofocus' => true, 'data-pw-checklist' => 'pw-rules']]) ?>
            <?= auth_password_rules('pw-rules') ?>
          </div>
          <?= auth_field('password_confirm', t('auth.confirm_password'), ['type' => 'password', 'icon' => 'lock', 'toggle' => true, 'error' => $errors['password_confirm'] ?? '', 'attrs' => ['required' => true, 'autocomplete' => 'new-password', 'maxlength' => '200']]) ?>
          <button type="submit" class="auth-button"><span><?= e(t('auth.save_password')) ?></span> <?= icon('check') ?></button>
        </form>
<?php auth_end();
