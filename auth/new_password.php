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
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];

    if ($password !== $confirm) {
        $error = "Passwords do not match!";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } else {
        $hashed = password_hash($password, PASSWORD_BCRYPT);
        $email = $_SESSION['reset_email'];

        // Update password at i-clear ang OTP fields
        $update = $conn->prepare("UPDATE users SET password = ?, otp = NULL, otp_expires_at = NULL WHERE email = ?");
        $update->bind_param("ss", $hashed, $email);
        
        if ($update->execute()) {
            session_destroy(); // Clear lahat ng reset sessions
            echo "<script>alert('Password updated successfully!'); window.location.href='login.php';</script>";
            exit();
        } else {
            $error = "Something went wrong. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Password | Mutya Rice Mill</title>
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
            <div class="absolute inset-0 bg-gradient-to-t from-primary/90 via-primary/20 to-black/60 p-6 md:p-16 flex flex-col justify-between text-white">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-accent rounded-lg flex items-center justify-center shadow-lg text-primary text-xl">🌾</div>
                    <span class="font-extrabold tracking-widest uppercase">Mutya Rice Mill</span>
                </div>
                <h1 class="text-3xl md:text-5xl font-extrabold leading-tight">Create New <br> <span class="text-accent italic">Password.</span></h1>
            </div>
        </div>

        <div class="w-full md:w-7/12 lg:w-[45%] p-8 md:p-24 flex flex-col justify-center bg-white">
            <div class="max-w-sm mx-auto w-full">
                <div class="mb-8">
                    <h2 class="text-2xl font-extrabold text-slate-900">Secure Your Account</h2>
                    <p class="text-slate-500 text-sm mt-2">Enter your new password below to regain access.</p>
                </div>

                <?php if ($error): ?>
                    <div class="mb-6 p-4 bg-red-50 text-red-600 text-xs font-bold rounded-xl border border-red-100">
                        <i class='bx bx-error-circle'></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>

                <form action="" method="POST" class="space-y-5">
                    <div>
                        <label class="text-[10px] font-black text-primary uppercase tracking-widest ml-1">New Password</label>
                        <input type="password" name="password" required 
                               class="w-full bg-slate-50 border border-slate-200 py-4 px-5 rounded-xl outline-none focus:border-primary transition-all">
                    </div>
                    <div>
                        <label class="text-[10px] font-black text-primary uppercase tracking-widest ml-1">Confirm New Password</label>
                        <input type="password" name="confirm_password" required 
                               class="w-full bg-slate-50 border border-slate-200 py-4 px-5 rounded-xl outline-none focus:border-primary transition-all">
                    </div>
                    <button type="submit" class="w-full bg-primary hover:bg-[#053d2e] text-white py-4 rounded-xl font-bold shadow-lg mt-4 transition-all flex items-center justify-center gap-2">
                        Reset Password <i class='bx bx-lock-open-alt text-xl'></i>
                    </button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>