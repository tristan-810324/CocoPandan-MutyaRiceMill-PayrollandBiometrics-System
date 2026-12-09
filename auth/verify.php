<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// First sign-in: confirm the email with a 6-digit code
$uid = (int) ($_SESSION['pending_uid'] ?? 0);
if ($uid <= 0 || ($_SESSION['pending_purpose'] ?? '') !== 'activation_otp') {
    redirect('auth/login.php');
}
$user = DB::one('SELECT * FROM users WHERE id = ?', [$uid]);
if ($user === null || !in_array($user['status'], ['invited', 'active'], true) || $user['password_hash'] === null) {
    unset($_SESSION['pending_uid'], $_SESSION['pending_purpose']);
    flash('error', t('auth.blocked'));
    redirect('auth/login.php');
}

$error = '';
if (is_post()) {
    $action = input('action');
    if ($action === 'switch') {
        unset($_SESSION['pending_uid'], $_SESSION['pending_purpose']);
        redirect('auth/login.php');
    }
    if ($action === 'resend') {
        $wait = Auth::otpCooldown($uid, 'activation_otp');
        if ($wait > 0) {
            flash('error', t('auth.resend_wait', ['seconds' => $wait]));
        } else {
            Auth::sendCode($user, 'activation_otp');
            flash('success', t('auth.code_resent'));
        }
        redirect('auth/verify.php');
    }

    $check = Auth::verifyOtp($uid, 'activation_otp', input('code'));
    switch ($check['status']) {
        case 'ok':
            $wasInvited = $user['status'] === 'invited';
            DB::exec("UPDATE users SET status = 'active', email_verified_at = NOW() WHERE id = ? AND status IN ('invited','active')", [$uid]);
            Audit::log($wasInvited ? 'account.activated' : 'account.email_verified', $wasInvited ? 'Account activated' : 'Email verified', 'user', $uid, 'ok', [], $uid);
            if ($wasInvited && $user['created_by'] !== null) {
                Notify::user((int) $user['created_by'], 'account_activated', ['name' => $user['full_name']], 'admin/employee.php?id=' . $uid);
            }
            $fresh = DB::one('SELECT * FROM users WHERE id = ?', [$uid]);
            Auth::login($fresh);
            flash('success', t($wasInvited ? 'auth.welcome_activated' : 'auth.email_verified', ['name' => $fresh['full_name']]));
            redirect(Auth::homeFor((string) $fresh['role']));
            // no break
        case 'wrong':
            $error = t('auth.code_wrong', ['left' => (int) $check['left']]);
            break;
        case 'expired':
            $error = t('auth.code_expired');
            break;
        case 'too_many':
            $error = t('auth.code_too_many');
            break;
        default:
            $error = t('auth.code_none');
    }
}

$wait = Auth::otpCooldown($uid, 'activation_otp');
auth_start(t('auth.verify_title'), t('auth.eyebrow_first_login'), t('auth.verify_heading'), t('auth.verify_desc', ['minutes' => max(1, Settings::int('otp_minutes'))]), 'envelope-circle-check');
if ($error !== '') {
    echo auth_alert('error', $error);
}
?>
        <p class="auth-email-chip"><?= icon('envelope') ?> <?= e($user['email']) ?></p>
        <form method="post" action="<?= e(url('auth/verify.php')) ?>" class="auth-form" novalidate>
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
          <form method="post" action="<?= e(url('auth/verify.php')) ?>" class="auth-resend-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="resend">
            <button type="submit" class="auth-link" id="resend-btn"><?= e(t('auth.resend_code')) ?></button>
            <?php if ($wait > 0): ?><span data-countdown="<?= (int) $wait ?>" data-countdown-target="resend-btn"> (<span data-countdown-text><?= (int) $wait ?></span>s)</span><?php endif; ?>
          </form>
          <form method="post" action="<?= e(url('auth/verify.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="switch">
            <button type="submit" class="auth-link"><?= e(t('auth.use_other_account')) ?></button>
          </form>
        </div>
<?php auth_end();
