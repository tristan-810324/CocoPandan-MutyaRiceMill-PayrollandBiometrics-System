<?php
session_start();
require_once("../config/db.php");

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if (empty($identifier) || empty($password)) {
        $error = "Please fill in all fields.";
    } else {
        // Query logic: We check for the user first without the 'is_active' filter 
        // to give better feedback if the account is just disabled.
        $stmt = $conn->prepare("SELECT id, username, email, password, role, is_verified, status, is_active FROM users WHERE email = ? OR username = ? LIMIT 1");
        $stmt->bind_param("ss", $identifier, $identifier);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            // Check if account is active first
            if ($user['is_active'] == 0) {
                $error = "This account has been deactivated. Please contact the administrator.";
            } else {
                $is_password_correct = false;

                // 1. Check via Bcrypt Hash
                if (password_verify($password, $user['password'])) {
                    $is_password_correct = true;
                } 
                // Upgrade legacy plaintext passwords when a user successfully logs in.
                elseif (hash_equals((string) $user['password'], $password)) {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $upgrade = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $upgrade->bind_param("si", $hashed_password, $user['id']);
                    if ($upgrade->execute()) {
                        $is_password_correct = true;
                    } else {
                        $error = "Could not securely update your password. Please try again.";
                    }
                }

                if ($is_password_correct) {
                    if ($user['is_verified'] == 0) {
                        $_SESSION['pending_email'] = $user['email'];
                        echo "<script>alert('Account not verified. Please enter the OTP.'); window.location.href='verify_otp.php';</script>";
                        exit;
                    }

                    session_regenerate_id(true);
                    $_SESSION['user_id']   = $user['id'];
                    $_SESSION['username']  = $user['username'];
                    $_SESSION['role']      = $user['role'];
                    $_SESSION['email']     = $user['email'];

                    $role = strtolower($user['role']);
                    
                    if ($role === 'admin') {
                        header("Location: ../admin/admin_dashboard.php");
                    } elseif ($role === 'hr') {
                        header("Location: ../hr/hr_dashboard.php");
                    } elseif ($role === 'employee') {
                        if ($user['status'] === 'approved') {
                            header("Location: ../employee/employee_dashboard.php");
                        } else {
                            header("Location: ../employee/employee_pending.php");
                        }
                    } else {
                        $error = "User role not recognized.";
                    }
                    exit;
                } else {
                    $error = "Incorrect password.";
                }
            }
        } else {
            $error = "Account not found. Please check your username/email.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Mutya Rice Mill</title>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;600;700;800&display=swap" rel="stylesheet">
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

    <a href="../Main Page.php" class="fixed top-6 right-6 z-50 flex items-center justify-center w-12 h-12 bg-white/80 backdrop-blur-md hover:bg-yellow-400 text-emerald-900 rounded-2xl transition-all duration-300 shadow-lg border border-slate-200 hover:border-yellow-400 group hover:-translate-y-1">
        <i class="fas fa-house text-lg group-hover:scale-110 transition-transform"></i>
    </a>

    <div class="flex flex-col md:flex-row min-h-screen w-full">

        <div class="w-full md:w-5/12 lg:w-[55%] relative h-[35vh] md:h-screen overflow-hidden bg-emerald-950 flex flex-col justify-between p-8 md:p-12 lg:p-16">
            <div class="absolute inset-0 z-0">
                <img src="../public/assets/img/iconmutya.jpg" alt="Rice Mill Background" class="w-full h-full object-cover opacity-20 mix-blend-overlay">
                <div class="absolute inset-0 bg-gradient-to-b from-emerald-950/40 via-emerald-950/70 to-emerald-950"></div>
            </div>

            <div class="relative z-10 inline-flex items-center gap-4 bg-emerald-950/60 backdrop-blur-md p-2 pr-6 rounded-full border border-emerald-500/30 shadow-2xl w-max">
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

            <div class="relative z-10 max-w-lg mb-4 md:mb-0">
                <div class="inline-flex items-center gap-2 bg-emerald-800/40 border border-emerald-500/20 px-4 py-2 rounded-full backdrop-blur-md mb-4 hidden md:inline-flex">
                    <span class="w-2 h-2 bg-yellow-400 rounded-full animate-pulse"></span>
                    <span class="text-[10px] font-black uppercase tracking-[0.2em] text-yellow-400">Employee Portal</span>
                </div>
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold leading-tight tracking-tighter text-gradient pb-2">
                    Quality grain<br>since 1995.
                </h1>
                <p class="text-emerald-100/70 mt-4 text-sm md:text-base font-light tracking-wide max-w-sm hidden sm:block leading-relaxed">
                    Serving Filipino families with the finest rice harvests from our local fields in Nueva Ecija.
                </p>
            </div>

            <div class="absolute -bottom-20 -left-20 bg-yellow-400/20 w-64 h-64 blur-[100px] rounded-full z-0 pointer-events-none"></div>
        </div>

        <div class="w-full md:w-7/12 lg:w-[45%] p-6 sm:p-10 md:p-12 lg:p-16 xl:p-24 flex flex-col justify-center bg-[#F8FAFC]">
            <div class="max-w-sm mx-auto w-full relative z-10">

                <div class="mb-10 text-center md:text-left">
                    <h2 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter">Sign in</h2>
                    <p class="text-slate-500 mt-3 text-sm leading-relaxed">
                        Please enter your credentials to access your account.
                    </p>
                </div>

                <?php if ($error): ?>
                    <div class="mb-6 p-4 bg-red-50 border border-red-200 text-red-700 text-xs font-bold rounded-2xl flex items-center gap-3 shadow-sm">
                        <i class="fas fa-circle-exclamation text-lg"></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>

                <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST" class="space-y-6">
                    <div class="space-y-2">
                        <label class="text-[10px] font-black text-emerald-900 uppercase tracking-[0.2em] ml-1">Email / Username</label>
                        <div class="relative group">
                            <i class="fas fa-user absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-emerald-600 transition-colors text-base"></i>
                            <input type="text" name="identifier" required
                                placeholder="Enter your account"
                                class="w-full bg-white border border-slate-200 py-4 pl-11 pr-4 rounded-2xl outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10 text-sm font-medium shadow-sm">
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex justify-between items-center px-1">
                            <label class="text-[10px] font-black text-emerald-900 uppercase tracking-[0.2em]">Security Key</label>
                            <a href="forgot_password.php" class="text-[10px] font-black text-emerald-700 hover:text-emerald-900 hover:underline transition-colors">Forgot?</a>
                        </div>
                        <div class="relative group">
                            <i class="fas fa-lock absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-emerald-600 transition-colors text-base"></i>
                            <input type="password" name="password" required
                                placeholder="••••••••"
                                class="w-full bg-white border border-slate-200 py-4 pl-11 pr-4 rounded-2xl outline-none focus:border-emerald-600 focus:ring-4 focus:ring-emerald-600/10 text-sm font-medium shadow-sm">
                        </div>
                    </div>

                    <button type="submit"
                        class="w-full bg-yellow-400 hover:bg-yellow-300 text-emerald-950 py-4 rounded-2xl font-black text-xs md:text-sm uppercase tracking-widest transition-all shadow-xl hover:shadow-yellow-400/20 hover:-translate-y-1 flex items-center justify-center gap-3 mt-4">
                        Sign In <i class="fas fa-arrow-right text-base"></i>
                    </button>
                </form>

                <div class="mt-8 text-center">
                    <p class="text-sm text-slate-500 font-medium">
                        Don't have an account?
                        <a href="register.php" class="text-emerald-700 font-black hover:text-emerald-900 transition-colors">Create Account</a>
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