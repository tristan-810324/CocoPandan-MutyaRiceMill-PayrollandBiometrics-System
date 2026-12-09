<?php
session_start();
include(__DIR__ . '/../config/db.php');

// Security check: Dapat galing sa OTP verification
if (!isset($_SESSION['otp_verified']) || !isset($_SESSION['reset_email'])) {
    header("Location: forgot_password.php");
    exit();
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($password !== $confirm) {
        $error = "Passwords do not match!";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } else {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $email = $_SESSION['reset_email'];

        // Update password at i-clear ang OTP fields
        $update = $conn->prepare("UPDATE users SET password = ?, otp = NULL, otp_expires_at = NULL WHERE email = ?");
        $update->bind_param("ss", $hashed, $email);
        
        if ($update->execute() && $update->affected_rows === 1) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['auth_success'] = "Your password was updated. Sign in with your new password.";
            header("Location: login.php");
            exit();
        } else {
            $error = "Something went wrong. Please try again.";
        }
    }
}
require_once __DIR__ . '/auth-ui.php';
auth_page_start(
    'New Password',
    'Account recovery',
    'Create a new password',
    'Enter and confirm your new password to regain access.',
    'fa-lock'
);
?>

<?php if ($error !== ''): ?>
    <div class="auth-alert auth-alert-error" role="alert">
        <i class="fas fa-circle-exclamation" aria-hidden="true"></i>
        <?php echo auth_ui_escape($error); ?>
    </div>
<?php endif; ?>

<form action="" method="POST" class="auth-form">
    <div class="auth-field">
        <label for="password">New password</label>
        <div class="auth-input-wrap">
            <i class="fas fa-lock" aria-hidden="true"></i>
            <input id="password" class="auth-input" type="password" name="password" required autocomplete="new-password" placeholder="Enter your new password">
        </div>
    </div>
    <div class="auth-field">
        <label for="confirm_password">Confirm new password</label>
        <div class="auth-input-wrap">
            <i class="fas fa-shield-halved" aria-hidden="true"></i>
            <input id="confirm_password" class="auth-input" type="password" name="confirm_password" required autocomplete="new-password" placeholder="Confirm your new password">
        </div>
    </div>
    <button class="auth-button" type="submit">Update password <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
</form>

<?php auth_page_end(); ?>