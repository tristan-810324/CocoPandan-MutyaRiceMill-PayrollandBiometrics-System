<?php
session_start();
include(__DIR__ . '/../config/db.php');

// PHPMailer Integration
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../PHPMailer/src/Exception.php';
require __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../PHPMailer/src/SMTP.php';

$error_message = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Please enter a valid email address.";
    } else {
        $check = $conn->prepare("SELECT id, username FROM users WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $otp = (string) random_int(100000, 999999);
            $otp_expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

            $update = $conn->prepare("UPDATE users SET otp = ?, otp_expires_at = ? WHERE email = ?");
            $update->bind_param("sss", $otp, $otp_expiry, $email);

            if ($update->execute()) {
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
                    $mail->addAddress($email, $user['username']);

                    $mail->isHTML(true);
                    $mail->Subject = 'Reset Your Password - Mutya Rice Mill';
                    $safe_username = htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8');
                    $mail->Body = "
                        <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #166534; border-radius: 10px;'>
                            <h2 style='color: #166534;'>Mutya Rice Mill</h2>
                            <p>Hello <strong>{$safe_username}</strong>,</p>
                            <p>You requested a password reset. Use the code below to proceed with your identity verification:</p>
                            <div style='background: #F8FAFC; padding: 20px; text-align: center; border-radius: 8px;'>
                                <h1 style='letter-spacing: 8px; color: #166534; margin: 0;'>$otp</h1>
                            </div>
                            <p style='margin-top: 20px; font-size: 12px; color: #666;'>This code is valid for 10 minutes only. If you didn't request this, please secure your account immediately.</p>
                        </div>";

                    $mail->send();

                    $_SESSION['reset_email'] = $email;
                    header("Location: verify_forgot_otp.php");
                    exit();
                } catch (Exception $e) {
                    $error_message = "Could not send the reset code. Please try again.";
                }
            } else {
                $error_message = "We couldn't create a reset code. Please try again.";
            }
        } else {
            $error_message = "That email is not associated with any account.";
        }
    }
}
require_once __DIR__ . '/auth-ui.php';
auth_page_start(
    'Forgot Password',
    'Account recovery',
    'Forgot your password?',
    'Enter the email address associated with your account to reset your password.',
    'fa-key',
    'Sign in',
    'login.php'
);
?>

<?php if ($error_message): ?>
    <div class="auth-alert auth-alert-error" role="alert">
        <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
        <?php echo auth_ui_escape($error_message); ?>
    </div>
<?php endif; ?>

<form action="" method="POST" class="auth-form">
    <div class="auth-field">
        <label for="email">Email address</label>
        <div class="auth-input-wrap">
            <i class="fas fa-envelope" aria-hidden="true"></i>
            <input id="email" class="auth-input" type="email" name="email" required autocomplete="email"
                value="<?php echo auth_ui_escape($email ?? ''); ?>" placeholder="example@email.com">
        </div>
    </div>
    <button class="auth-button" type="submit">Send reset code <i class="fas fa-paper-plane" aria-hidden="true"></i></button>
</form>

<p class="auth-switch">Remembered your password? <a href="login.php">Back to sign in</a></p>

<?php auth_page_end(); ?>