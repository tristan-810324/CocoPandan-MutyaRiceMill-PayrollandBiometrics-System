<?php
session_start();
require_once("../config/db.php");

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../PHPMailer/src/Exception.php';
require __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../PHPMailer/src/SMTP.php';

$error = $_SESSION['auth_error'] ?? '';
unset($_SESSION['auth_error']);
$success = "";
if (!empty($_SESSION['otp_send_error'])) {
    $error = "We couldn't send your verification code. You can request a new one below.";
    unset($_SESSION['otp_send_error']);
}

// Check kung may session ng email, kung wala, balik sa login
if (!isset($_SESSION['pending_email'])) {
    header("Location: login.php");
    exit();
}

// I-initialize ang attempts counter
if (!isset($_SESSION['otp_attempts'])) {
    $_SESSION['otp_attempts'] = 0;
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && ($_POST['action'] ?? '') === 'resend') {
    $resend_after = $_SESSION['otp_resend_after'] ?? 0;
    if ($resend_after > time()) {
        $error = "Please wait before requesting another code.";
    } else {
        $email = $_SESSION['pending_email'];
        $lookup = $conn->prepare("SELECT username FROM users WHERE email = ? AND is_verified = 0");
        $lookup->bind_param("s", $email);
        $lookup->execute();
        $user = $lookup->get_result()->fetch_assoc();

        if (!$user) {
            unset($_SESSION['pending_email'], $_SESSION['otp_attempts']);
            header("Location: register.php");
            exit();
        }

        $otp = (string) random_int(100000, 999999);
        $otp_expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));
        $update = $conn->prepare("UPDATE users SET otp = ?, otp_expires_at = ? WHERE email = ? AND is_verified = 0");
        $update->bind_param("sss", $otp, $otp_expiry, $email);

        if ($update->execute()) {
            $_SESSION['otp_resend_after'] = time() + 60;
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = app_env('MAIL_HOST');
                $mail->SMTPAuth = true;
                $mail->Username = app_env('MAIL_USERNAME');
                $mail->Password = app_env('MAIL_PASSWORD_REGISTRATION');
                $mail->SMTPSecure = app_env('MAIL_ENCRYPTION') === 'tls'
                    ? PHPMailer::ENCRYPTION_STARTTLS
                    : app_env('MAIL_ENCRYPTION');
                $mail->Port = (int) app_env('MAIL_PORT');
                $mail->setFrom(app_env('MAIL_FROM_REGISTRATION'), app_env('MAIL_FROM_NAME'));
                $mail->addAddress($email, $user['username']);
                $mail->isHTML(true);
                $mail->Subject = 'Your Mutya Rice Mill Verification Code';
                $mail->Body = '<p>Your new verification code is:</p><h1 style="letter-spacing:8px;color:#175529;">'
                    . $otp
                    . '</h1><p>This code is valid for 10 minutes.</p>';
                $mail->send();
                $success = "A new verification code has been sent to your email.";
            } catch (Exception $e) {
                $error = "Could not send your verification code. Please try again.";
            }
        } else {
            $error = "We couldn't create a new verification code. Please try again.";
        }
    }
} elseif ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Pagsamahin yung 6 individual inputs
    $otp_parts = $_POST['otp'] ?? [];
    $user_otp = '';
    if (is_array($otp_parts) && count($otp_parts) === 6) {
        foreach ($otp_parts as $digit) {
            if (!is_string($digit) || !preg_match('/^\d$/', $digit)) {
                $user_otp = '';
                break;
            }
            $user_otp .= $digit;
        }
    }
    $email = $_SESSION['pending_email'];

    // 1. Check attempts limit (Security)
    if ($_SESSION['otp_attempts'] >= 3) {
        unset($_SESSION['pending_email'], $_SESSION['otp_attempts'], $_SESSION['otp_resend_after']);
        $_SESSION['auth_error'] = "Too many failed verification attempts. Please try again.";
        header("Location: login.php");
        exit();
    }

    if (!preg_match('/^\d{6}$/', $user_otp)) {
        $error = "Enter the complete six-digit verification code.";
    } else {
        $stmt = $conn->prepare("SELECT id, otp_expires_at FROM users WHERE email = ? AND otp = ? AND is_verified = 0");
        $stmt->bind_param("ss", $email, $user_otp);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $now = date('Y-m-d H:i:s');

            if ($now <= $user['otp_expires_at']) {
                $update = $conn->prepare("UPDATE users SET is_verified = 1, otp = NULL, otp_expires_at = NULL WHERE email = ?");
                $update->bind_param("s", $email);

                if ($update->execute()) {
                    unset($_SESSION['pending_email'], $_SESSION['otp_attempts'], $_SESSION['otp_resend_after']);
                    session_regenerate_id(true);
                    $_SESSION['auth_success'] = "Your account is verified. You can now sign in.";
                    header("Location: login.php");
                    exit();
                }
                $error = "We couldn't verify your account. Please try again.";
            } else {
                $error = "The code has expired. Please request a new one.";
            }
        } else {
            $_SESSION['otp_attempts']++;
            $remaining = 3 - $_SESSION['otp_attempts'];
            $error = ($remaining > 0) ? "Invalid code. $remaining attempts left." : "Security limit reached.";

            if ($remaining <= 0) {
                unset($_SESSION['pending_email'], $_SESSION['otp_attempts'], $_SESSION['otp_resend_after']);
                $_SESSION['auth_error'] = "Too many failed verification attempts. Please try again.";
                header("Location: login.php");
                exit();
            }
        }
    }
}
require_once __DIR__ . '/auth-ui.php';
auth_page_start(
    'Verify Account',
    'Account verification',
    'Check your email',
    "We've sent a six-digit verification code to " . $_SESSION['pending_email'] . '.',
    'fa-shield-halved',
    'Sign in',
    'login.php'
);
$resend_wait = max(0, ($_SESSION['otp_resend_after'] ?? 0) - time());
?>

<?php if ($error !== ''): ?>
    <div class="auth-alert auth-alert-error" role="alert">
        <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
        <?php echo auth_ui_escape($error); ?>
    </div>
<?php endif; ?>

<?php if ($success !== ''): ?>
    <div class="auth-alert auth-alert-success" role="status">
        <i class="fas fa-circle-check" aria-hidden="true"></i>
        <?php echo auth_ui_escape($success); ?>
    </div>
<?php endif; ?>

<form action="verify_otp.php" method="POST" class="auth-form">
    <div class="auth-otp-grid" id="otp-container" aria-label="Six-digit verification code">
        <?php for ($i = 0; $i < 6; $i++): ?>
            <input class="auth-otp-input" type="text" name="otp[]" maxlength="1" inputmode="numeric" pattern="[0-9]" autocomplete="one-time-code" aria-label="Code digit <?php echo $i + 1; ?>" required>
        <?php endfor; ?>
    </div>
    <button class="auth-button" type="submit">Verify code <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
</form>

<div class="auth-switch">
    Didn't get the code?
    <span id="timer-container" <?php echo $resend_wait === 0 ? 'hidden' : ''; ?>> Wait <span id="timer"><?php echo $resend_wait; ?></span>s to resend</span>
    <form action="verify_otp.php" method="POST" class="auth-resend-form">
        <input type="hidden" name="action" value="resend">
        <button class="auth-link" type="submit" id="resend-link" <?php echo $resend_wait > 0 ? 'disabled' : ''; ?>>Resend code</button>
    </form>
    <p><a href="register.php">Back to registration</a></p>
</div>

<script>
    const inputs = document.querySelectorAll('#otp-container input');
    inputs.forEach((input, index) => {
        input.addEventListener('input', (event) => {
            event.target.value = event.target.value.replace(/\D/g, '').slice(0, 1);
            if (event.target.value && index < inputs.length - 1) inputs[index + 1].focus();
        });
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Backspace' && index > 0 && event.target.value === '') inputs[index - 1].focus();
        });
        input.addEventListener('paste', (event) => {
            const pasted = (event.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, inputs.length);
            if (!pasted) return;
            event.preventDefault();
            pasted.split('').forEach((digit, digitIndex) => {
                if (inputs[digitIndex]) inputs[digitIndex].value = digit;
            });
            inputs[Math.min(pasted.length, inputs.length) - 1].focus();
        });
    });

    const resendButton = document.getElementById('resend-link');
    const timerContainer = document.getElementById('timer-container');
    const timerDisplay = document.getElementById('timer');
    let timeLeft = Number(timerDisplay.textContent);
    if (timeLeft > 0) {
        timerContainer.hidden = false;
        const countdown = setInterval(() => {
            timeLeft -= 1;
            timerDisplay.textContent = timeLeft;
            if (timeLeft <= 0) {
                clearInterval(countdown);
                timerContainer.hidden = true;
                resendButton.disabled = false;
            }
        }, 1000);
    }
</script>

<?php auth_page_end(); ?>