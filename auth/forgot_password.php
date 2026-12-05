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
    $email = mysqli_real_escape_string($conn, $_POST['email']);

    // I-check kung registered ang email
    $check = $conn->prepare("SELECT id, username FROM users WHERE email = ?");
    $check->bind_param("s", $email);
    $check->execute();
    $result = $check->get_result();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $otp = rand(100000, 999999);
        $otp_expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

        // I-update ang OTP sa record ng user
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
                // Updated Email aesthetics to match the new emerald green (#166534)
                $mail->Body = "
                    <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #166534; border-radius: 10px;'>
                        <h2 style='color: #166534;'>Mutya Rice Mill ®</h2>
                        <p>Hello <strong>{$user['username']}</strong>,</p>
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
                $error_message = "Mailer Error: {$mail->ErrorInfo}";
            }
        }
    } else {
        $error_message = "That email is not associated with any account.";
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | Mutya Rice Mill</title>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <!-- Replaced Boxicons with FontAwesome to match main page -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        emerald: {
                            50: '#ecfdf5',
                            100: '#d1fae5',
                            800: '#175529',
                            900: '#166534',
                            950: '#022c22',
                        }
                    },
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'sans-serif'],
                    },
                },
            },
        };
    </script>
    <style type="text/css">
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        input {
            transition: all 0.3s ease-in-out;
        }

        .text-gradient {
            background: linear-gradient(to right, #ffffff, #e5c131);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
    </style>
</head>

<body class="bg-[#F8FAFC] min-h-screen overflow-x-hidden text-slate-900 relative">

    <!-- Home Button matching the new glass/hover effects -->
    <a href="../Main Page.php" class="fixed top-6 right-6 z-50 flex items-center justify-center w-12 h-12 bg-white/80 backdrop-blur-md hover:bg-yellow-400 text-emerald-900 rounded-2xl transition-all duration-300 shadow-lg border border-slate-200 hover:border-yellow-400 group hover:-translate-y-1">
        <i class="fas fa-house text-lg group-hover:scale-110 transition-transform"></i>
    </a>

    <div class="flex flex-col md:flex-row min-h-screen w-full">

        <!-- Left Side Image/Branding to match main page Hero -->
        <div class="w-full md:w-5/12 lg:w-[55%] relative h-[35vh] md:h-screen overflow-hidden bg-emerald-950 flex flex-col justify-between p-8 md:p-12 lg:p-16">
            <!-- Background Image with Overlay -->
            <div class="absolute inset-0 z-0">
                <img src="../public/assets/img/iconmutya.jpg" alt="Rice Mill Background" class="w-full h-full object-cover opacity-20 mix-blend-overlay">
                <div class="absolute inset-0 bg-gradient-to-b from-emerald-950/40 via-emerald-950/70 to-emerald-950"></div>
            </div>

            <!-- Logo Section -->
            <div class="relative z-10 inline-flex items-center gap-4 bg-emerald-950/60 backdrop-blur-md p-2 pr-6 rounded-full border border-emerald-500/30 shadow-2xl w-max">

                <!-- Logo with subtle inner wrapper -->
                <div class="relative bg-white/5 p-1.5 rounded-full border border-white/10 shadow-inner">
                    <img src="../assets/uploads/pfp/Official Logo.png" alt="Mutya Rice Mill Logo" class="h-10 md:h-14 w-auto object-contain drop-shadow-lg relative z-10">
                </div>

                <!-- Typography -->
                <div class="flex flex-col justify-center">
                    <span class="text-white text-xl md:text-2xl font-black tracking-tight drop-shadow-md leading-none mb-1.5">Mutya Rice Mill</span>
                    <div class="flex items-center gap-2">
                        <!-- Tiny glowing accent dot -->
                        <span class="w-1.5 h-1.5 bg-yellow-400 rounded-full shadow-[0_0_8px_rgba(250,204,21,0.8)]"></span>
                        <span class="text-[9px] md:text-[10px] uppercase tracking-[0.25em] text-yellow-400 font-bold leading-none drop-shadow-sm">Premium Quality</span>
                    </div>
                </div>

            </div>

            <!-- Hero Text -->
            <div class="relative z-10 max-w-lg mb-4 md:mb-0">
                <div class="inline-flex items-center gap-2 bg-emerald-800/40 border border-emerald-500/20 px-4 py-2 rounded-full backdrop-blur-md mb-4 hidden md:inline-flex">
                    <span class="w-2 h-2 bg-yellow-400 rounded-full animate-pulse"></span>
                    <span class="text-[10px] font-black uppercase tracking-[0.2em] text-yellow-400">Secure Access</span>
                </div>
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold leading-tight tracking-tighter text-gradient pb-2">
                    Recover your<br>account access.
                </h1>
                <p class="text-emerald-100/70 mt-4 text-sm md:text-base font-light tracking-wide max-w-sm hidden sm:block leading-relaxed">
                    Don't worry, it happens. Enter your email and we'll help you get back on track safely and securely.
                </p>
            </div>

            <!-- Glow Effect -->
            <div class="absolute -bottom-20 -left-20 bg-yellow-400/20 w-64 h-64 blur-[100px] rounded-full z-0 pointer-events-none"></div>
        </div>

        <!-- Right Side Form -->
        <div class="w-full md:w-7/12 lg:w-[45%] p-6 sm:p-10 md:p-12 lg:p-16 xl:p-24 flex flex-col justify-center bg-[#F8FAFC]">
            <div class="max-w-sm mx-auto w-full relative z-10">

                <div class="mb-10 text-center md:text-left">
                    <h2 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter">Forgot Password</h2>
                    <p class="text-slate-500 mt-3 text-sm leading-relaxed">
                        Enter the email address associated with your account to reset your password.
                    </p>
                </div>

                <?php if ($error_message): ?>
                    <div class="mb-6 p-4 bg-red-50 border border-red-200 text-red-700 text-xs font-bold rounded-2xl flex items-center gap-3 shadow-sm">
                        <i class="fas fa-circle-exclamation text-lg"></i>
                        <?php echo $error_message; ?>
                    </div>
                <?php endif; ?>

                <form action="" method="POST" class="space-y-6">
                    <div class="space-y-2">
                        <label class="text-[10px] font-black text-emerald-900 uppercase tracking-[0.2em] ml-1">Email Address</label>
                        <div class="relative group">
                            <i class="fas fa-envelope absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-emerald-600 transition-colors text-base"></i>
                            <input type="email" name="email" required
                                placeholder="example@email.com"
                                class="w-full bg-white border border-slate-200 py-4 pl-11 pr-4 rounded-2xl outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10 text-sm font-medium shadow-sm">
                        </div>
                    </div>

                    <button type="submit"
                        class="w-full bg-yellow-400 hover:bg-yellow-300 text-emerald-950 py-4 rounded-2xl font-black text-xs md:text-sm uppercase tracking-widest transition-all shadow-xl hover:shadow-yellow-400/20 hover:-translate-y-1 flex items-center justify-center gap-3 mt-4">
                        Send Reset Link <i class="fas fa-paper-plane text-base"></i>
                    </button>
                </form>

                <div class="mt-8 text-center">
                    <p class="text-sm text-slate-500 font-medium">
                        Remembered your password?
                        <a href="login.php" class="text-emerald-700 font-black hover:text-emerald-900 transition-colors">Back to Login</a>
                    </p>
                </div>

                <div class="mt-16 pt-8 border-t border-slate-200 flex justify-between items-center">
                    <p class="text-[9px] text-slate-400 font-black uppercase tracking-[0.2em]">
                        © 2026 Mutya Rice Mill
                    </p>
                    <div class="flex gap-4 text-emerald-900/30">
                        <i class="fas fa-shield-halved text-lg" title="Secure"></i>
                        <i class="fas fa-check-circle text-lg" title="Verified"></i>
                    </div>
                </div>
            </div>
        </div>

    </div>

</body>

</html>