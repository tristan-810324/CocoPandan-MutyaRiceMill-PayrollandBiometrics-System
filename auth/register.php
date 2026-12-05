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
    $full_name = mysqli_real_escape_string($conn, $_POST['full_name']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];

    // Role is employee by default
    $role = 'employee';
    
    // --- CORRECT LOGIC: Status is pending, but is_active is 1 so they can log in to see the pending page ---
    $status = 'pending';
    $is_active = 1; 

    // Validation
    if ($password !== $confirm) {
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
            $otp = rand(100000, 999999);
            $otp_expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

            // Insert to Database - IN-UPDATE: status at is_active logic
            // Itinakda ang is_active sa 1 para payagan ang login process pagkatapos ng OTP.
            $stmt = $conn->prepare("INSERT INTO users (username, email, password, role, status, otp, otp_expires_at, is_verified, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)");
            $stmt->bind_param("sssssssi", $full_name, $email, $hashed_password, $role, $status, $otp, $otp_expiry, $is_active);

            if ($stmt->execute()) {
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
                    $mail->Body    = "
                        <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #166534; border-radius: 10px;'>
                            <h2 style='color: #166534;'>MUTYA RICE MILL ®</h2>
                            <p>Mabuhay <strong>$full_name</strong>,</p>
                            <p>Gamitin ang code sa ibaba para ma-verify ang iyong account:</p>
                            <div style='background: #F8FAFC; padding: 20px; text-align: center; border-radius: 8px;'>
                                <h1 style='letter-spacing: 8px; color: #166534; margin: 0;'>$otp</h1>
                            </div>
                            <p style='margin-top: 20px; font-size: 12px; color: #666;'>Ang code na ito ay valid sa loob ng 10 minuto lamang. Pagkatapos ma-verify, maaari ka nang mag-login at maghintay para sa HR approval.</p>
                        </div>";

                    $mail->send();

                    $_SESSION['pending_email'] = $email;
                    header("Location: verify_otp.php");
                    exit();
                } catch (Exception $e) {
                    $error_message = "Mailer Error: " . $mail->ErrorInfo;
                }
            } else {
                $error_message = "Database Error: " . $conn->error;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | Mutya Rice Mill</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        emerald: { 50: '#ecfdf5', 100: '#d1fae5', 800: '#175529', 900: '#166534', 950: '#022c22', }
                    },
                    fontFamily: { sans: ['Plus Jakarta Sans', 'sans-serif'], },
                },
            },
        };
    </script>
    <style type="text/css">
        body { font-family: 'Plus Jakarta Sans', sans-serif; -webkit-font-smoothing: antialiased; }
        input { transition: all 0.3s ease-in-out; }
        .text-gradient { background: linear-gradient(to right, #ffffff, #e5c131); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f1f1; }
        ::-webkit-scrollbar-thumb { background: #166534; border-radius: 10px; }
        @media (min-width: 768px) { body, html { overflow: hidden; height: 100vh; } }
    </style>
</head>
<body class="bg-[#F8FAFC] min-h-screen overflow-x-hidden text-slate-900 relative">
    <a href="../Main Page.php" class="fixed top-6 right-6 z-50 flex items-center justify-center w-12 h-12 bg-white/80 backdrop-blur-md hover:bg-yellow-400 text-emerald-900 rounded-2xl transition-all duration-300 shadow-lg border border-slate-200 hover:border-yellow-400 group hover:-translate-y-1">
        <i class="fas fa-house text-lg group-hover:scale-110 transition-transform"></i>
    </a>
    <div class="flex flex-col md:flex-row h-screen w-full">
        <div class="w-full md:w-5/12 lg:w-[55%] relative h-[25vh] md:h-full overflow-hidden bg-emerald-950 flex flex-col justify-between p-6 md:p-12 lg:p-16">
            <div class="absolute inset-0 z-0">
                <img src="../public/assets/img/iconmutya.jpg" alt="Rice Mill Background" class="w-full h-full object-cover opacity-20 mix-blend-overlay">
                <div class="absolute inset-0 bg-gradient-to-b from-emerald-950/40 via-emerald-950/70 to-emerald-950"></div>
            </div>
            <div class="relative z-10 inline-flex items-center gap-4 bg-emerald-950/60 backdrop-blur-md p-2 pr-6 rounded-full border border-emerald-500/30 shadow-2xl w-max hidden md:inline-flex">
                <div class="relative bg-white/5 p-1.5 rounded-full border border-white/10 shadow-inner">
                    <img src="../assets/uploads/pfp/Official Logo.png" alt="Mutya Rice Mill Logo" class="h-10 md:h-14 w-auto object-contain drop-shadow-lg relative z-10">
                </div>
                <div class="flex flex-col justify-center">
                    <span class="text-white text-xl md:text-2xl font-black tracking-tight drop-shadow-md leading-none mb-1.5">Mutya Rice Mill</span>
                    <div class="flex items-center gap-2">
                        <span class="w-1.5 h-1.5 bg-yellow-400 rounded-full shadow-[0_0_8px_rgba(250,204,21,0.8)]"></span>
                        <span class="text-[9px] md:text-[10px] uppercase tracking-[0.25em] text-yellow-400 font-bold leading-none drop-shadow-sm">Premium Quality</span>
                    </div>
                </div>
            </div>
            <div class="relative z-10 flex items-center gap-3 md:hidden">
                <img src="../assets/uploads/pfp/Official Logo.png" alt="Mutya Rice Mill Logo" class="h-10 w-auto object-contain">
                <div class="flex flex-col leading-none">
                    <span class="text-white text-lg font-extrabold tracking-tight">Mutya Rice Mill</span>
                </div>
            </div>
            <div class="relative z-10 max-w-lg mb-2 md:mb-0">
                <div class="inline-flex items-center gap-2 bg-emerald-800/40 border border-emerald-500/20 px-4 py-2 rounded-full backdrop-blur-md mb-4 hidden md:inline-flex">
                    <span class="w-2 h-2 bg-yellow-400 rounded-full animate-pulse"></span>
                    <span class="text-[10px] font-black uppercase tracking-[0.2em] text-yellow-400">Employee Portal</span>
                </div>
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold leading-tight tracking-tighter text-gradient pb-1">Join our <br class="hidden md:block">growing team.</h1>
            </div>
            <div class="absolute -bottom-20 -left-20 bg-yellow-400/20 w-64 h-64 blur-[100px] rounded-full z-0 pointer-events-none hidden md:block"></div>
        </div>
        <div class="w-full md:w-7/12 lg:w-[45%] p-6 sm:p-8 md:p-10 lg:p-16 xl:p-24 flex flex-col justify-center bg-[#F8FAFC] overflow-y-auto">
            <div class="max-w-sm mx-auto w-full relative z-10 py-6 md:py-0">
                <div class="mb-8 text-center md:text-left">
                    <h2 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter">Create Account</h2>
                    <p class="text-slate-500 mt-2 text-sm leading-relaxed">Join us today! Please fill in the details below.</p>
                </div>
                <?php if (!empty($error_message)): ?>
                    <div class="mb-6 p-4 bg-red-50 border border-red-200 text-red-700 text-xs font-bold rounded-2xl flex items-center gap-3 shadow-sm">
                        <i class="fas fa-circle-exclamation text-lg"></i> <?php echo $error_message; ?>
                    </div>
                <?php endif; ?>
                <form action="register.php" method="POST" class="space-y-4 md:space-y-5">
                    <div class="space-y-2">
                        <label class="text-[10px] font-black text-emerald-900 uppercase tracking-[0.2em] ml-1">Full Name</label>
                        <div class="relative group">
                            <i class="fas fa-id-card absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-emerald-600 transition-colors text-base"></i>
                            <input type="text" name="full_name" required placeholder="Juan Dela Cruz" class="w-full bg-white border border-slate-200 py-3.5 pl-11 pr-4 rounded-2xl outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10 text-sm font-medium shadow-sm">
                        </div>
                    </div>
                    <div class="space-y-2">
                        <label class="text-[10px] font-black text-emerald-900 uppercase tracking-[0.2em] ml-1">Email Address</label>
                        <div class="relative group">
                            <i class="fas fa-envelope absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-emerald-600 transition-colors text-base"></i>
                            <input type="email" name="email" required placeholder="example@mail.com" class="w-full bg-white border border-slate-200 py-3.5 pl-11 pr-4 rounded-2xl outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10 text-sm font-medium shadow-sm">
                        </div>
                    </div>
                    <div class="space-y-2">
                        <label class="text-[10px] font-black text-emerald-900 uppercase tracking-[0.2em] ml-1">Password</label>
                        <div class="relative group">
                            <i class="fas fa-lock absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-emerald-600 transition-colors text-base"></i>
                            <input type="password" name="password" required placeholder="••••••••" class="w-full bg-white border border-slate-200 py-3.5 pl-11 pr-4 rounded-2xl outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10 text-sm shadow-sm">
                        </div>
                    </div>
                    <div class="space-y-2">
                        <label class="text-[10px] font-black text-emerald-900 uppercase tracking-[0.2em] ml-1">Confirm Password</label>
                        <div class="relative group">
                            <i class="fas fa-shield-halved absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-emerald-600 transition-colors text-base"></i>
                            <input type="password" name="confirm_password" required placeholder="••••••••" class="w-full bg-white border border-slate-200 py-3.5 pl-11 pr-4 rounded-2xl outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10 text-sm shadow-sm">
                        </div>
                    </div>
                    <button type="submit" class="w-full bg-yellow-400 hover:bg-yellow-300 text-emerald-950 py-4 rounded-2xl font-black text-xs md:text-sm uppercase tracking-widest transition-all shadow-xl hover:shadow-yellow-400/20 hover:-translate-y-1 flex items-center justify-center gap-3 mt-4">Register Now <i class="fas fa-user-plus text-base"></i></button>
                </form>
                <div class="mt-8 text-center">
                    <p class="text-sm text-slate-500 font-medium">Already have an account? <a href="login.php" class="text-emerald-700 font-black hover:text-emerald-900 transition-colors">Sign In</a></p>
                </div>
                <div class="mt-12 pt-6 border-t border-slate-200 flex justify-between items-center">
                    <p class="text-[9px] text-slate-400 font-black uppercase tracking-[0.2em]">© 2026 Mutya Rice Mill</p>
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