<?php
session_start();
// Siguraduhin na tama ang path ng db.php mo
include(__DIR__ . '/../config/db.php');

// PHPMailer Integration
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../PHPMailer/src/Exception.php';
require __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../PHPMailer/src/SMTP.php';

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    // Role is employee by default
    $role = 'employee';
    
    // --- CORRECT LOGIC: Status is pending, but is_active is 1 so they can log in to see the pending page ---
    $status = 'pending';
    $is_active = 1; 

    // Validation
    if ($full_name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Please enter your full name and a valid email address.";
    } elseif ($password === '') {
        $error_message = "Please enter a password.";
    } elseif ($password !== $confirm) {
        $error_message = "Passwords do not match.";
    } else {
        // Check if email already exists
        $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $error_message = "Email address is already registered.";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $otp = (string) random_int(100000, 999999);
            $otp_expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

            // Insert to Database - IN-UPDATE: status at is_active logic
            // Itinakda ang is_active sa 1 para payagan ang login process pagkatapos ng OTP.
            $stmt = $conn->prepare("INSERT INTO users (username, email, password, role, status, otp, otp_expires_at, is_verified, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)");
            $stmt->bind_param("sssssssi", $full_name, $email, $hashed_password, $role, $status, $otp, $otp_expiry, $is_active);

            if ($stmt->execute()) {
                $_SESSION['pending_email'] = $email;
                $_SESSION['otp_attempts'] = 0;
                unset($_SESSION['otp_resend_after']);
                $mail = new PHPMailer(true);
                try {
                    // SERVER SETTINGS
                    $mail->isSMTP();
                    $mail->Host       = app_env('MAIL_HOST');
                    $mail->SMTPAuth   = true;
                    $mail->Username   = app_env('MAIL_USERNAME');
                    $mail->Password   = app_env('MAIL_PASSWORD_REGISTRATION');
                    $mail->SMTPSecure = app_env('MAIL_ENCRYPTION') === 'tls'
                        ? PHPMailer::ENCRYPTION_STARTTLS
                        : app_env('MAIL_ENCRYPTION');
                    $mail->Port       = (int) app_env('MAIL_PORT');

                    // RECIPIENTS
                    $mail->setFrom(app_env('MAIL_FROM_REGISTRATION'), app_env('MAIL_FROM_NAME'));
                    $mail->addAddress($email, $full_name);

                    // CONTENT
                    $mail->isHTML(true);
                    $mail->Subject = 'Verify Your Mutya Rice Mill Account';
                    $safe_full_name = htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8');
                    $mail->Body    = "
                        <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #166534; border-radius: 10px;'>
                            <h2 style='color: #166534;'>MUTYA RICE MILL ®</h2>
                            <p>Mabuhay <strong>$safe_full_name</strong>,</p>
                            <p>Gamitin ang code sa ibaba para ma-verify ang iyong account:</p>
                            <div style='background: #F8FAFC; padding: 20px; text-align: center; border-radius: 8px;'>
                                <h1 style='letter-spacing: 8px; color: #166534; margin: 0;'>$otp</h1>
                            </div>
                            <p style='margin-top: 20px; font-size: 12px; color: #666;'>Ang code na ito ay valid sa loob ng 10 minuto lamang. Pagkatapos ma-verify, maaari ka nang mag-login at maghintay para sa HR approval.</p>
                        </div>";

                    $mail->send();

                    header("Location: verify_otp.php");
                    exit();
                } catch (Exception $e) {
                    $_SESSION['otp_send_error'] = true;
                    header("Location: verify_otp.php");
                    exit();
                }
            } else {
                $error_message = "We couldn't create your account. Please try again.";
            }
        }
    }
}
require_once __DIR__ . '/auth-ui.php';
auth_page_start(
    'Create Account',
    'Employee registration',
    'Create your account',
    'Enter your details to start your employee account registration.',
    'fa-user-plus',
    'Sign in',
    'login.php'
);
?>

<?php if ($error_message !== ''): ?>
    <div class="auth-alert auth-alert-error" role="alert">
        <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
        <?php echo auth_ui_escape($error_message); ?>
    </div>
<?php endif; ?>

<form action="register.php" method="POST" class="auth-form">
    <div class="auth-field">
        <label for="full_name">Full name</label>
        <div class="auth-input-wrap">
            <i class="fas fa-id-card" aria-hidden="true"></i>
            <input id="full_name" class="auth-input" type="text" name="full_name" required autocomplete="name"
                value="<?php echo auth_ui_escape($full_name ?? ''); ?>" placeholder="Juan Dela Cruz">
        </div>
    </div>
    <div class="auth-field">
        <label for="email">Email address</label>
        <div class="auth-input-wrap">
            <i class="fas fa-envelope" aria-hidden="true"></i>
            <input id="email" class="auth-input" type="email" name="email" required autocomplete="email"
                value="<?php echo auth_ui_escape($email ?? ''); ?>" placeholder="example@mail.com">
        </div>
    </div>
    <div class="auth-field">
        <label for="password">Password</label>
        <div class="auth-input-wrap">
            <i class="fas fa-lock" aria-hidden="true"></i>
            <input id="password" class="auth-input" type="password" name="password" required autocomplete="new-password" placeholder="Enter a password">
        </div>
    </div>
    <div class="auth-field">
        <label for="confirm_password">Confirm password</label>
        <div class="auth-input-wrap">
            <i class="fas fa-shield-halved" aria-hidden="true"></i>
            <input id="confirm_password" class="auth-input" type="password" name="confirm_password" required autocomplete="new-password" placeholder="Confirm your password">
        </div>
    </div>
    <button class="auth-button" type="submit">Create account <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
</form>

<p class="auth-switch">Already have an account? <a href="login.php">Sign in</a></p>

<?php auth_page_end(); ?>