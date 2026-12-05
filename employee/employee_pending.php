<?php
session_start();

require_once '../config/db.php'; 


if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$check_stmt = $conn->prepare("SELECT status FROM users WHERE id = ?");
$check_stmt->bind_param("i", $user_id);
$check_stmt->execute();
$user_status = $check_stmt->get_result()->fetch_assoc()['status'] ?? 'pending';

if ($user_status === 'approved') {
    header("Location: employee_dashboard.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pending Approval • Mutya Rice Mill</title>

    <link rel="icon" type="image/png" href="../assets/uploads/pfp/Official%20Logo.png">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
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

        .glass-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.7);
        }

        .floating {
            animation: floating 4s ease-in-out infinite;
        }

        @keyframes floating {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-15px); }
        }

        .bg-pattern {
            background-color: #f8fafc;
            background-image: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23166534' fill-opacity='0.03'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2v-4h4v-2h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2v-4h4v-2H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
    </style>
</head>

<body class="bg-pattern min-h-screen flex items-center justify-center p-4 relative overflow-hidden">

    <div class="absolute top-0 left-0 w-full h-full z-0 pointer-events-none">
        <div class="absolute top-[-10%] left-[-5%] w-[600px] h-[600px] bg-emerald-200/40 rounded-full blur-[120px]"></div>
        <div class="absolute bottom-[-10%] right-[-5%] w-[600px] h-[600px] bg-yellow-100/30 rounded-full blur-[120px]"></div>
    </div>

    <div class="max-w-2xl w-full relative z-10">
        
        <div class="glass-card p-12 md:p-16 rounded-[4rem] shadow-[0_40px_80px_-15px_rgba(0,0,0,0.08)] text-center">
            
            <div class="flex justify-center mb-12">
                <div class="relative">
                    <div class="absolute inset-0 bg-emerald-500/20 rounded-full blur-3xl"></div>
                    <div class="bg-white p-6 rounded-[3rem] shadow-2xl relative border border-emerald-50 floating">
                        <img src="../assets/uploads/pfp/Official Logo.png" alt="Mutya Logo" class="h-28 w-auto md:h-36">
                    </div>
                </div>
            </div>

            <h2 class="text-4xl md:text-5xl font-extrabold text-slate-900 tracking-tight mb-6">Registration Received</h2>
            
            <p class="text-slate-500 font-medium leading-relaxed mb-8 text-lg md:text-xl px-4">
                Welcome to the team, <span class="text-emerald-800 font-extrabold"><?php echo htmlspecialchars(explode(' ', $_SESSION['username'] ?? 'User')[0]); ?></span>! 
                Your account is currently being reviewed by our <span class="text-slate-800 font-bold underline decoration-emerald-300 decoration-4">HR Department</span> 
                to ensure your employee credentials are valid.
            </p>

            <div class="flex flex-col items-center gap-3 mb-12">
                <div class="flex items-center gap-3 text-emerald-900 bg-emerald-50 px-6 py-3 rounded-full border border-emerald-100">
                    <span class="relative flex h-3 w-3">
                      <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                      <span class="relative inline-flex rounded-full h-3 w-3 bg-emerald-600"></span>
                    </span>
                    <span class="text-sm font-black uppercase tracking-widest">Awaiting HR Approval</span>
                </div>
                <p class="text-slate-400 text-sm font-medium italic">We'll notify you once your account is ready.</p>
            </div>

            <div class="flex flex-col items-center gap-6">
                <a href="../auth/logout.php" class="group flex items-center gap-3 px-10 py-4 bg-slate-900 text-white rounded-2xl font-bold text-sm transition-all hover:bg-red-600 hover:shadow-lg hover:shadow-red-200 active:scale-95">
                    <i class="fas fa-sign-out-alt text-slate-400 group-hover:text-white transition-colors"></i>
                    Sign out of session
                </a>
            </div>
        </div>

        <div class="mt-12 text-center">
            <p class="text-[11px] text-slate-400 font-black uppercase tracking-[0.5em] opacity-60">
                Mutya Rice Mill Management System
            </p>
        </div>
    </div>

</body>
</html>