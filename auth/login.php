<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Already signed in: go home
if (Auth::touch() === 'ok' && ($current = Auth::user()) !== null) {
    redirect(Auth::homeFor($current['role']));
}

$error = '';
$email = '';
if (is_post()) {
    $email = mb_strtolower(input('email'));
    $password = (string) ($_POST['password'] ?? '');
    if ($email === '' || $password === '') {
        $error = t('auth.fill_both');
    } else {
        $result = Auth::attempt($email, $password);
        switch ($result['status']) {
            case 'ok':
                $intended = safe_return_path($_SESSION['intended'] ?? null);
                unset($_SESSION['intended']);
                Auth::login($result['user']);
                if ($intended !== null) {
                    header('Location: ' . $intended, true, 303);
                    exit;
                }
                redirect(Auth::homeFor((string) $result['user']['role']));
                // no break (redirect exits)
            case 'otp':
                $u = $result['user'];
                session_regenerate_id(true);
                $_SESSION['pending_uid'] = (int) $u['id'];
                $_SESSION['pending_purpose'] = 'activation_otp';
                if (Auth::otpCooldown((int) $u['id'], 'activation_otp') === 0) {
                    Auth::sendCode($u, 'activation_otp');
                }
                redirect('auth/verify.php');
                // no break
            case 'locked':
                $error = t('auth.locked', ['minutes' => (int) $result['minutes']]);
                break;
            case 'blocked':
                $error = t('auth.blocked');
                break;
            case 'no_password':
                $error = t('auth.no_password');
                break;
            case 'rate_limited':
                $error = t('auth.rate_limited');
                break;
            default:
                $error = t('auth.invalid');
        }
    }
}

auth_start(t('auth.sign_in'), t('auth.eyebrow_portal'), t('auth.welcome_back'), t('auth.login_desc'), 'right-to-bracket');
if (query('idle') === '1') {
    echo auth_alert('info', t('auth.idle_signed_out'));
}
if (query('out') === '1') {
    echo auth_alert('success', t('auth.signed_out'));
}
if (query('reset') === '1') {
    echo auth_alert('success', t('auth.password_changed_login'));
}
if ($error !== '') {
    echo auth_alert('error', $error);
}
?>
        <form method="post" action="<?= e(url('auth/login.php')) ?>" class="auth-form" novalidate>
          <?= csrf_field() ?>
          <?= auth_field('email', t('auth.email'), ['type' => 'email', 'icon' => 'envelope', 'value' => $email, 'attrs' => ['required' => true, 'autocomplete' => 'username', 'placeholder' => t('auth.email_placeholder'), 'autofocus' => $email === '', 'inputmode' => 'email', 'maxlength' => '190']]) ?>
          <?= auth_field('password', t('auth.password'), ['type' => 'password', 'icon' => 'lock', 'toggle' => true, 'side' => '<a href="' . e(url('auth/forgot.php')) . '" class="auth-link">' . e(t('auth.forgot_link')) . '</a>', 'attrs' => ['required' => true, 'autocomplete' => 'current-password', 'placeholder' => t('auth.password_placeholder'), 'autofocus' => $email !== '', 'maxlength' => '200']]) ?>
          <button type="submit" class="auth-button"><span><?= e(t('auth.sign_in')) ?></span> <?= icon('arrow-right') ?></button>
        </form>
        <p class="auth-note"><?= icon('circle-info') ?> <span><?= e(t('auth.login_note')) ?></span></p>
<?php auth_end();
