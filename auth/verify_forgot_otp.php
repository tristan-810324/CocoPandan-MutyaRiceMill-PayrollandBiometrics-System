<?php
session_start();
include(__DIR__ . '/../config/db.php');

// PHPMailer para sa Resend Logic
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../PHPMailer/src/Exception.php';
require __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../PHPMailer/src/SMTP.php';

$error = "";
$success = "";

// Check kung may session ng email
if (!isset($_SESSION['reset_email'])) {
    header("Location: forgot_password.php");
    exit();
}

$email = $_SESSION['reset_email'];

// --- LOGIC PARA SA RESEND OTP ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'resend') {
    $resend_after = $_SESSION['reset_otp_resend_after'] ?? 0;
    if ($resend_after > time()) {
        $error = "Please wait before requesting another code.";
    } else {
        $new_otp = (string) random_int(100000, 999999);
        $new_expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));
        $update = $conn->prepare("UPDATE users SET otp = ?, otp_expires_at = ? WHERE email = ?");
        $update->bind_param("sss", $new_otp, $new_expiry, $email);

        if ($update->execute()) {
            $_SESSION['reset_otp_resend_after'] = time() + 60;
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = app_env('MAIL_HOST');
                $mail->SMTPAuth = true;
                $mail->Username = app_env('MAIL_USERNAME');
                $mail->Password = app_env('MAIL_PASSWORD_RECOVERY');
                $mail->SMTPSecure = app_env('MAIL_ENCRYPTION') === 'tls'
                    ? PHPMailer::ENCRYPTION_STARTTLS
                    : app_env('MAIL_ENCRYPTION');
                $mail->Port = (int) app_env('MAIL_PORT');

                $mail->setFrom(app_env('MAIL_FROM_RECOVERY'), app_env('MAIL_FROM_NAME'));
                $mail->addAddress($email);
                $mail->isHTML(true);
                $mail->Subject = 'New Verification Code - Mutya Rice Mill';
                $mail->Body = "
                    <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #175529; border-radius: 10px;'>
                        <h2 style='color: #175529;'>Mutya Rice Mill</h2>
                        <p>Your new verification code is:</p>
                        <div style='background: #F3F4F6; padding: 20px; text-align: center; border-radius: 8px;'>
                            <h1 style='letter-spacing: 8px; color: #175529; margin: 0;'>$new_otp</h1>
                        </div>
                        <p style='margin-top: 20px; font-size: 12px; color: #666;'>This code is valid for 10 minutes.</p>
                    </div>";
                $mail->send();
                $success = "A new code has been sent to your email.";
            } catch (Exception $e) {
                $error = "Could not send your verification code. Please try again.";
            }
        } else {
            $error = "We couldn't create a new verification code. Please try again.";
        }
    }
}

// --- LOGIC PARA SA VERIFY OTP ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && ($_POST['action'] ?? '') !== 'resend') {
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

    if (!preg_match('/^\d{6}$/', $user_otp)) {
        $error = "Enter the complete six-digit verification code.";
    } else {
        $stmt = $conn->prepare("SELECT id, otp_expires_at FROM users WHERE email = ? AND otp = ?");
        $stmt->bind_param("ss", $email, $user_otp);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $now = date('Y-m-d H:i:s');

            if ($user['otp_expires_at'] && $now <= $user['otp_expires_at']) {
                session_regenerate_id(true);
                $_SESSION['otp_verified'] = true;
                header("Location: new_password.php");
                exit();
            }
            $error = "The code has expired. Please request a new one.";
        } else {
            $error = "Invalid verification code. Please try again.";
        }
    }
}
require_once __DIR__ . '/auth-ui.php';
auth_page_start(
    'Verify Recovery',
    'Password recovery',
    'Enter your reset code',
    'We sent a six-digit verification code to ' . $email . '.',
    'fa-shield-halved',
    'Sign in',
    'login.php'
);
$resend_wait = max(0, ($_SESSION['reset_otp_resend_after'] ?? 0) - time());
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

<form action="" method="POST" class="auth-form">
    <input type="hidden" name="action" value="verify">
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
    <form action="" method="POST" class="auth-resend-form">
        <input type="hidden" name="action" value="resend">
        <button class="auth-link" type="submit" id="resend-link" <?php echo $resend_wait > 0 ? 'disabled' : ''; ?>>Resend code</button>
    </form>
    <p><a href="forgot_password.php">Change email</a></p>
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

    const resendLink = document.getElementById('resend-link');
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
                resendLink.disabled = false;
            }
        }, 1000);
    }
</script>

<?php auth_page_end(); ?>