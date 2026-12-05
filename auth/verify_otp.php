<?php
session_start();
require_once("../config/db.php");

$error = "";

// Check kung may session ng email, kung wala, balik sa login
if (!isset($_SESSION['pending_email'])) {
    header("Location: login.php");
    exit();
}

// I-initialize ang attempts counter
if (!isset($_SESSION['otp_attempts'])) {
    $_SESSION['otp_attempts'] = 0;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Pagsamahin yung 6 individual inputs
    $user_otp = implode('', $_POST['otp'] ?? []);
    $email = $_SESSION['pending_email'];

    // 1. Check attempts limit (Security)
    if ($_SESSION['otp_attempts'] >= 3) {
        unset($_SESSION['pending_email']);
        unset($_SESSION['otp_attempts']);
        echo "<script>alert('Too many failed attempts. Please register or login again.'); window.location.href='login.php';</script>";
        exit();
    }

    // 2. Hanapin ang user at i-verify ang OTP
    $stmt = $conn->prepare("SELECT id, otp_expires_at FROM users WHERE email = ? AND otp = ? AND is_verified = 0");
    $stmt->bind_param("ss", $email, $user_otp);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $now = date('Y-m-d H:i:s');

        if ($now <= $user['otp_expires_at']) {
            // Success Verification
            $update = $conn->prepare("UPDATE users SET is_verified = 1, otp = NULL, otp_expires_at = NULL WHERE email = ?");
            $update->bind_param("s", $email);
            
            if ($update->execute()) {
                unset($_SESSION['pending_email']); 
                unset($_SESSION['otp_attempts']);
                echo "<script>alert('Account Verified Successfully!'); window.location.href='login.php';</script>";
                exit();
            }
        } else {
            $error = "The code has expired. Please request a new one.";
        }
    } else {
        $_SESSION['otp_attempts']++;
        $remaining = 4 - $_SESSION['otp_attempts'];
        $error = ($remaining > 0) ? "Invalid code. $remaining attempts left." : "Security limit reached.";
        
        if ($remaining <= 0) {
            unset($_SESSION['pending_email']);
            unset($_SESSION['otp_attempts']);
            echo "<script>alert('Security limit reached. Please try again.'); window.location.href='login.php';</script>";
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Access | Mutya Rice Mill</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: "#064E3B", 
                        accent: "#FACC15",
                    },
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'sans-serif'],
                    },
                },
            },
        };
    </script>
    <style type="text/css">
        .otp-input:focus { border-color: #064E3B; box-shadow: 0 0 0 4px rgba(6, 78, 59, 0.05); }
    </style>
</head>
<body class="bg-white min-h-screen overflow-x-hidden antialiased text-slate-900">

    <div class="flex flex-col md:flex-row min-h-screen w-full">
        
        <div class="w-full md:w-5/12 lg:w-[55%] relative h-[30vh] md:h-screen overflow-hidden">
            <img src="../public/assets/img/iconmutya.jpg" alt="Rice Mill" class="absolute inset-0 w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-primary/90 via-primary/20 to-black/40 p-6 md:p-12 lg:p-16 flex flex-col justify-between">
                <div class="flex items-center gap-2 md:gap-3">
                    <div class="w-8 h-8 md:w-10 md:h-10 bg-accent rounded-lg flex items-center justify-center text-lg md:text-xl shadow-lg">🌾</div>
                    <span class="text-white font-extrabold tracking-widest text-sm md:text-base uppercase">Mutya Rice Mill</span>
                </div>
                <div class="max-w-lg mb-4 md:mb-0">
                    <h1 class="text-white text-2xl md:text-4xl lg:text-5xl font-extrabold leading-tight tracking-tight">
                        Secure <br class="hidden md:block"> <span class="text-accent italic">Verification.</span>
                    </h1>
                </div>
            </div>
        </div>

        <div class="w-full md:w-7/12 lg:w-[45%] p-6 sm:p-10 md:p-12 lg:p-16 xl:p-24 flex flex-col justify-center bg-white">
            <div class="max-w-sm mx-auto w-full">
                
                <div class="mb-8 text-center md:text-left">
                    <div class="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-primary/5 text-primary mb-4">
                        <i class='bx bx-shield-quarter text-2xl'></i>
                    </div>
                    <h2 class="text-2xl md:text-3xl font-extrabold text-slate-900 tracking-tight">Check your email</h2>
                    <p class="text-slate-500 mt-2 text-xs md:text-sm leading-relaxed">
                        We've sent a 6-digit code to <span class="text-primary font-bold"><?php echo htmlspecialchars($_SESSION['pending_email']); ?></span>
                    </p>
                </div>

                <?php if ($error): ?>
                <div class="mb-6 p-3 bg-red-50 border border-red-200 text-red-600 text-xs font-bold rounded-xl flex items-center gap-2">
                    <i class='bx bx-error-circle text-lg'></i> <?php echo $error; ?>
                </div>
                <?php endif; ?>

                <form action="verify_otp.php" method="POST" class="space-y-6">
                    <div class="grid grid-cols-6 gap-2" id="otp-container">
                        <?php for($i=0; $i<6; $i++): ?>
                        <input type="text" name="otp[]" maxlength="1" required
                               class="otp-input w-full h-12 md:h-14 text-center text-lg font-bold bg-slate-50 border border-slate-200 rounded-xl outline-none transition-all">
                        <?php endfor; ?>
                    </div>

                    <button type="submit" 
                            class="w-full bg-primary hover:bg-[#053d2e] text-white py-3.5 md:py-4 rounded-xl font-bold text-sm transition-all shadow-lg shadow-primary/10 active:scale-[0.99] flex items-center justify-center gap-2">
                        Verify Code <i class='bx bx-check-shield text-xl'></i>
                    </button>
                </form>

                <div class="mt-8 text-center">
                    <p class="text-xs text-slate-500 font-medium">
                        Didn't get the code? 
                        <a href="register.php" class="text-primary font-bold hover:underline">Resend Code</a>
                    </p>
                </div>

                <div class="mt-12 pt-6 border-t border-slate-100 flex justify-between items-center">
                    <p class="text-[9px] text-slate-400 font-bold uppercase tracking-widest">
                        © 2026 Mutya Rice Mill
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script>
        const inputs = document.querySelectorAll('#otp-container input');
        inputs.forEach((input, index) => {
            input.addEventListener('input', (e) => {
                if (e.target.value.length === 1 && index < inputs.length - 1) {
                    inputs[index + 1].focus();
                }
            });
            input.addEventListener('keydown', (e) => {
                if (e.key === "Backspace" && index > 0 && e.target.value === "") {
                    inputs[index - 1].focus();
                }
            });
        });
    </script>
</body>
</html>