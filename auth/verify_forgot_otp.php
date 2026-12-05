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
if (isset($_GET['resend']) && $_GET['resend'] == '1') {
    $new_otp = rand(100000, 999999);
    $new_expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

    $update = $conn->prepare("UPDATE users SET otp = ?, otp_expires_at = ? WHERE email = ?");
    $update->bind_param("sss", $new_otp, $new_expiry, $email);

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
            $mail->addAddress($email);

            $mail->isHTML(true);
            $mail->Subject = 'New Verification Code - Mutya Rice Mill';
            $mail->Body = "
                <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #064E3B; border-radius: 10px;'>
                    <h2 style='color: #064E3B;'>Mutya Rice Mill ®</h2>
                    <p>Your new verification code is:</p>
                    <div style='background: #F3F4F6; padding: 20px; text-align: center; border-radius: 8px;'>
                        <h1 style='letter-spacing: 8px; color: #064E3B; margin: 0;'>$new_otp</h1>
                    </div>
                    <p style='margin-top: 20px; font-size: 12px; color: #666;'>This code is valid for 10 minutes.</p>
                </div>";
            $mail->send();
            $success = "A new code has been sent to your email.";
        } catch (Exception $e) {
            $error = "Failed to resend code. Mailer Error: {$mail->ErrorInfo}";
        }
    }
}

// --- LOGIC PARA SA VERIFY OTP ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && !isset($_GET['resend'])) {
    $user_otp = implode('', $_POST['otp'] ?? []);

    $stmt = $conn->prepare("SELECT id, otp_expires_at FROM users WHERE email = ? AND otp = ?");
    $stmt->bind_param("ss", $email, $user_otp);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $now = date('Y-m-d H:i:s');

        if ($now <= $user['otp_expires_at']) {
            $_SESSION['otp_verified'] = true; 
            header("Location: new_password.php");
            exit();
        } else {
            $error = "The code has expired. Please request a new one.";
        }
    } else {
        $error = "Invalid verification code. Please try again.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Recovery | Mutya Rice Mill</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: { extend: { colors: { primary: "#064E3B", accent: "#FACC15" }, fontFamily: { sans: ['Plus Jakarta Sans', 'sans-serif'] } } }
        };
    </script>
</head>
<body class="bg-white min-h-screen antialiased text-slate-900">
    <div class="flex flex-col md:flex-row min-h-screen w-full">
        <div class="w-full md:w-5/12 lg:w-[55%] relative h-[30vh] md:h-screen overflow-hidden">
            <img src="../public/assets/img/iconmutya.jpg" class="absolute inset-0 w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-primary/90 via-primary/20 to-black/40 p-6 md:p-16 flex flex-col justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-accent rounded-lg flex items-center justify-center shadow-lg text-xl">🌾</div>
                    <span class="text-white font-extrabold tracking-widest uppercase">Mutya Rice Mill</span>
                </div>
                <h1 class="text-white text-3xl md:text-5xl font-extrabold leading-tight">Identity <br> <span class="text-accent italic">Verification.</span></h1>
            </div>
        </div>

        <div class="w-full md:w-7/12 lg:w-[45%] p-8 md:p-24 flex flex-col justify-center bg-white">
            <div class="max-w-sm mx-auto w-full">
                <div class="mb-8">
                    <h2 class="text-2xl font-extrabold text-slate-900">Enter Code</h2>
                    <p class="text-slate-500 text-sm mt-2">Sent to <span class="text-primary font-bold"><?php echo htmlspecialchars($_SESSION['reset_email']); ?></span></p>
                </div>

                <?php if ($error): ?>
                    <div class="mb-6 p-4 bg-red-50 border border-red-100 text-red-600 text-xs font-bold rounded-xl flex items-center gap-2">
                        <i class='bx bx-error-circle text-lg'></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="mb-6 p-4 bg-green-50 border border-green-100 text-green-600 text-xs font-bold rounded-xl flex items-center gap-2">
                        <i class='bx bx-check-circle text-lg'></i> <?php echo $success; ?>
                    </div>
                <?php endif; ?>

                <form action="" method="POST" class="space-y-6">
                    <div class="grid grid-cols-6 gap-2" id="otp-container">
                        <?php for($i=0; $i<6; $i++): ?>
                        <input type="text" name="otp[]" maxlength="1" required 
                               class="w-full h-12 md:h-14 text-center text-lg font-bold bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-primary transition-all">
                        <?php endfor; ?>
                    </div>
                    <button type="submit" class="w-full bg-primary hover:bg-[#053d2e] text-white py-4 rounded-xl font-bold shadow-lg flex items-center justify-center gap-2 transition-all">
                        Verify Code <i class='bx bx-check-shield text-xl'></i>
                    </button>
                </form>

                <div class="mt-8 text-center">
                    <p class="text-xs text-slate-500 font-medium">
                        Didn't get the code? 
                        <span id="timer-container" class="hidden">Wait <span id="timer">60</span>s to resend</span>
                        <a href="?resend=1" id="resend-link" class="text-primary font-bold hover:underline">Resend Code</a>
                    </p>
                    <div class="mt-4">
                        <a href="forgot_password.php" class="text-[10px] text-slate-400 font-bold uppercase tracking-widest hover:text-primary">Change Email</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // OTP input focus shifting
        const inputs = document.querySelectorAll('#otp-container input');
        inputs.forEach((input, index) => {
            input.addEventListener('input', (e) => {
                if (e.target.value.length === 1 && index < inputs.length - 1) inputs[index + 1].focus();
            });
            input.addEventListener('keydown', (e) => {
                if (e.key === "Backspace" && index > 0 && e.target.value === "") inputs[index - 1].focus();
            });
        });

        // Simple Countdown for Resend
        let timeLeft = 60;
        const resendLink = document.getElementById('resend-link');
        const timerContainer = document.getElementById('timer-container');
        const timerDisplay = document.getElementById('timer');

        // Check kung kakahit lang ng resend
        if (window.location.search.includes('resend=1')) {
            resendLink.classList.add('hidden');
            timerContainer.classList.remove('hidden');
            
            const countdown = setInterval(() => {
                timeLeft--;
                timerDisplay.innerText = timeLeft;
                if (timeLeft <= 0) {
                    clearInterval(countdown);
                    resendLink.classList.remove('hidden');
                    timerContainer.classList.add('hidden');
                }
            }, 1000);
        }
    </script>
</body>
</html>