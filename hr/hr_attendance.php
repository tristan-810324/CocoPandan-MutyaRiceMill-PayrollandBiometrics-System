<?php
// Start session and connect to database
session_start();
require_once '../config/db.php';

// Security: Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$current_user_id = $_SESSION['user_id'];
$selected_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
$today = date('Y-m-d');

// --- 1. EMERGENCY OVERRIDE LOGIC (Integrated from employee_timeinout.php) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['emergency_action'])) {
    $target_user_id = $_POST['target_user_id'];
    $action = $_POST['emergency_action'];

    if ($action === 'punch_in') {
        // Double check if already punched in to prevent duplicates
        $check = $conn->prepare("SELECT id FROM attendance WHERE user_id = ? AND log_date = ?");
        $check->bind_param("is", $target_user_id, $today);
        $check->execute();
        if ($check->get_result()->num_rows === 0) {
            $stmt = $conn->prepare("INSERT INTO attendance (user_id, log_date, time_in) VALUES (?, ?, NOW())");
            $stmt->bind_param("is", $target_user_id, $today);
            $stmt->execute();
        }
    } elseif ($action === 'punch_out') {
        // Update punch out only if they haven't punched out yet
        $stmt = $conn->prepare("UPDATE attendance SET time_out = NOW() WHERE user_id = ? AND log_date = ? AND time_out IS NULL");
        $stmt->bind_param("is", $target_user_id, $today);
        $stmt->execute();
    }
    // Redirect to refresh data
    header("Location: hr_attendance.php?date=" . $selected_date);
    exit();
}

// 2. Fetch HR User Details for Sidebar
$hr_stmt = $conn->prepare("SELECT username, role FROM users WHERE id = ?");
$hr_stmt->bind_param("i", $current_user_id);
$hr_stmt->execute();
$hr_data = $hr_stmt->get_result()->fetch_assoc();

// 3. Fetch Stat Card Data
$total_emp_query = mysqli_query($conn, "SELECT COUNT(*) as count FROM users WHERE role = 'employee'");
$total_employees = mysqli_fetch_assoc($total_emp_query)['count'] ?? 0;

$present_stmt = $conn->prepare("SELECT COUNT(*) as count FROM attendance WHERE log_date = ? AND time_in IS NOT NULL");
$present_stmt->bind_param("s", $selected_date);
$present_stmt->execute();
$present_today = $present_stmt->get_result()->fetch_assoc()['count'] ?? 0;

$late_stmt = $conn->prepare("SELECT COUNT(*) as count FROM attendance WHERE log_date = ? AND DATE_FORMAT(time_in, '%H:%i:%s') > '08:00:00'");
$late_stmt->bind_param("s", $selected_date);
$late_stmt->execute();
$late_today = $late_stmt->get_result()->fetch_assoc()['count'] ?? 0;

$leave_stmt = $conn->prepare("SELECT COUNT(*) as count FROM leave_requests WHERE status = 'approved' AND ? BETWEEN start_date AND end_date");
$leave_stmt->bind_param("s", $selected_date);
$leave_stmt->execute();
$on_leave = $leave_stmt->get_result()->fetch_assoc()['count'] ?? 0;

$absences = max(0, $total_employees - $present_today - $on_leave);

// 4. Fetch Daily Logs (Modified to include User ID for Action Buttons)
$logs_stmt = $conn->prepare("
    SELECT u.id as user_id, u.username, u.profile_image, u.role, a.time_in, a.time_out 
    FROM users u 
    LEFT JOIN attendance a ON u.id = a.user_id AND a.log_date = ? 
    WHERE u.role = 'employee' 
    ORDER BY a.time_in DESC
");
$logs_stmt->bind_param("s", $selected_date);
$logs_stmt->execute();
$daily_logs = $logs_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance • Mutya Rice Mill</title>
    <link rel="icon" type="image/png" href="../assets/uploads/pfp/Official%20Logo.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
        :root { --emerald-900: #166534; --emerald-800: #175529; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; -webkit-font-smoothing: antialiased; }
        .fade-in-up { opacity: 0; transform: translateY(30px); transition: opacity 0.8s ease-out, transform 0.8s ease-out; }
        .fade-in-up.show { opacity: 1; transform: translateY(0); }
        .pulse-green { animation: pulse-green 2s infinite; }
        @keyframes pulse-green { 0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); } 70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); } 100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); } }
    </style>
</head>

<body class="bg-[#F8FAFC] text-slate-800 antialiased relative">

    <aside class="fixed inset-y-0 left-0 w-72 bg-emerald-950 text-white hidden lg:flex flex-col shadow-2xl z-50 border-r border-emerald-900/50">
        <div class="px-6 py-10 flex flex-col items-center justify-center border-b border-emerald-800/50 text-center relative overflow-hidden">
            <div class="absolute inset-0 bg-yellow-400/5 blur-[50px] rounded-full z-0 pointer-events-none"></div>
            <img src="../assets/uploads/pfp/Official%20Logo.png" class="w-32 h-32 object-contain drop-shadow-2xl relative z-10 mb-5">
            <div class="relative z-10">
                <span class="text-yellow-400 text-[9px] uppercase font-black tracking-[0.3em] bg-emerald-900/80 px-4 py-2 rounded-full border border-yellow-400/20 shadow-lg">HR Portal</span>
            </div>
        </div>
        <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
            <div class="pb-2 px-6"><p class="text-[10px] uppercase tracking-[0.2em] text-emerald-400/50 font-black">Main Menu</p></div>
            <a href="hr_dashboard.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-tachometer-alt w-5"></i> Dashboard</a>
            <a href="hr_employees.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-users w-5"></i> Employees</a>
            <a href="hr_Approval.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-user-check w-5"></i> Account Approval</a>
            <a href="hr_attendance.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-fingerprint w-5"></i> Attendance</a>
            <a href="hr_leave_requests.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-check w-5"></i> Leave Requests</a>
            <a href="hr_payroll.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calculator w-5"></i> Payroll</a>
            <a href="hr_reports.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-chart-bar w-5"></i> Reports</a>
        </nav>
        <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
            <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md">
                <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-emerald-950 font-bold shadow-inner"><i class="fas fa-user-shield text-sm"></i></div>
                <div class="flex-1 overflow-hidden">
                    <p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($hr_data['username'] ?? 'HR Admin'); ?></p>
                    <p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($hr_data['role'] ?? 'Manager'); ?></p>
                </div>
            </div>
            <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all flex items-center justify-center gap-2 border border-emerald-800/50 uppercase tracking-widest"><i class="fas fa-sign-out-alt"></i> <span>Log Out</span></a>
        </div>
    </aside>

    <div class="lg:ml-72 min-h-screen flex flex-col">
        <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
            <div class="flex items-center gap-4">
                <div class="relative w-80 hidden md:block group">
                    <input type="text" placeholder="Search daily logs..." class="w-full bg-slate-50 border border-slate-200 focus:border-emerald-500 rounded-2xl py-3 px-5 pl-12 text-xs font-bold text-slate-700 focus:outline-none transition-all shadow-sm">
                    <i class="fas fa-search absolute left-5 top-3.5 text-slate-400 text-xs"></i>
                </div>
            </div>
            <div class="flex items-center gap-6">
                <div class="flex items-center gap-3 bg-white px-4 py-2.5 rounded-full border border-emerald-200 shadow-sm">
                    <div class="w-2 h-2 rounded-full bg-emerald-500 pulse-green"></div>
                    <span class="text-[10px] font-black text-emerald-900 uppercase tracking-widest leading-none">Biometric System Live</span>
                </div>
            </div>
        </nav>

        <main class="p-8 flex-1">
            <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up">
                <div>
                    <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3"><span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">HR Panel</span></div>
                    <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Biometric Attendance</h1>
                </div>
                <form action="" method="GET">
                    <input type="date" name="date" onchange="this.form.submit()" class="bg-white border border-slate-200 px-6 py-4 rounded-2xl font-black text-xs focus:border-emerald-500 shadow-sm text-slate-700 cursor-pointer" value="<?php echo $selected_date; ?>">
                </form>
            </header>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
                <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up delay-100 group hover:-translate-y-1 transition-all">
                    <div><div class="w-14 h-14 bg-emerald-50 text-emerald-600 rounded-2xl flex items-center justify-center text-2xl mb-6"><i class="fas fa-user-check"></i></div>
                    <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Present Today</p>
                    <p class="text-3xl font-black text-slate-900 tracking-tight"><?php echo $present_today; ?> <span class="text-lg text-slate-400">/ <?php echo $total_employees; ?></span></p></div>
                </div>
                <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up delay-200 group hover:-translate-y-1 transition-all">
                    <div><div class="w-14 h-14 bg-amber-50 text-amber-600 rounded-2xl flex items-center justify-center text-2xl mb-6"><i class="fas fa-clock"></i></div>
                    <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Late Arrivals</p>
                    <p class="text-3xl font-black text-slate-900 tracking-tight"><?php echo $late_today; ?> <span class="text-xs text-amber-600 font-black uppercase tracking-widest ml-1 bg-amber-100 px-2 py-1 rounded">Alert</span></p></div>
                </div>
                <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up delay-300 group hover:-translate-y-1 transition-all">
                    <div><div class="w-14 h-14 bg-red-50 text-red-500 rounded-2xl flex items-center justify-center text-2xl mb-6"><i class="fas fa-user-times"></i></div>
                    <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Absences</p>
                    <p class="text-3xl font-black text-slate-900 tracking-tight"><?php echo $absences; ?></p></div>
                </div>
                <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up delay-300 group hover:-translate-y-1 transition-all">
                    <div><div class="w-14 h-14 bg-blue-50 text-blue-600 rounded-2xl flex items-center justify-center text-2xl mb-6"><i class="fas fa-calendar-minus"></i></div>
                    <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">On Leave</p>
                    <p class="text-3xl font-black text-slate-900 tracking-tight"><?php echo $on_leave; ?></p></div>
                </div>
            </div>

            <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up delay-300">
                <div class="p-8 border-b border-slate-100 bg-emerald-50/50"><h3 class="font-black text-2xl text-slate-900 tracking-tighter">Daily Logs</h3></div>
                <div class="overflow-auto max-h-[500px]">
                    <table class="w-full text-left border-collapse relative">
                        <thead class="sticky top-0 bg-white z-10 shadow-sm">
                            <tr>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Employee</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Clock In</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Clock Out</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Emergency Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($daily_logs->num_rows > 0): ?>
                                <?php while($log = $daily_logs->fetch_assoc()): ?>
                                <tr class="hover:bg-slate-50 transition-colors group">
                                    <td class="px-8 py-6">
                                        <div class="flex items-center gap-4">
                                            <img src="<?php echo !empty($log['profile_image']) ? "../assets/uploads/pfp/".$log['profile_image'] : "https://api.dicebear.com/7.x/avataaars/svg?seed=".$log['username']; ?>" class="w-10 h-10 rounded-xl object-cover bg-emerald-50 border border-emerald-100">
                                            <div><p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($log['username']); ?></p>
                                            <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($log['role']); ?></p></div>
                                        </div>
                                    </td>
                                    <td class="px-8 py-6">
                                        <p class="text-sm font-black <?php echo ($log['time_in'] && date('H:i:s', strtotime($log['time_in'])) > '08:00:00') ? 'text-amber-600' : 'text-emerald-600'; ?> tracking-tight">
                                            <?php echo $log['time_in'] ? date('h:i:s A', strtotime($log['time_in'])) : '---'; ?>
                                        </p>
                                    </td>
                                    <td class="px-8 py-6">
                                        <p class="text-sm font-black <?php echo $log['time_out'] ? 'text-slate-900' : 'text-slate-300 italic'; ?>">
                                            <?php echo $log['time_out'] ? date('h:i:s A', strtotime($log['time_out'])) : ($log['time_in'] ? 'Active Shift' : '---'); ?>
                                        </p>
                                    </td>
                                    <td class="px-8 py-6 text-right">
                                        <div class="flex items-center justify-end gap-3">
                                            <?php if ($selected_date === $today): ?>
                                                <form method="POST" class="inline-flex gap-2">
                                                    <input type="hidden" name="target_user_id" value="<?php echo $log['user_id']; ?>">
                                                    <?php if (!$log['time_in']): ?>
                                                        <button type="submit" name="emergency_action" value="punch_in" 
                                                            class="bg-emerald-100 text-emerald-700 hover:bg-emerald-600 hover:text-white px-3 py-1.5 rounded-lg text-[9px] font-black uppercase tracking-widest transition-all border border-emerald-200">
                                                            <i class="fas fa-sign-in-alt mr-1"></i> Force In
                                                        </button>
                                                    <?php elseif ($log['time_in'] && !$log['time_out']): ?>
                                                        <button type="submit" name="emergency_action" value="punch_out" 
                                                            class="bg-red-50 text-red-600 hover:bg-red-600 hover:text-white px-3 py-1.5 rounded-lg text-[9px] font-black uppercase tracking-widest transition-all border border-red-100">
                                                            <i class="fas fa-sign-out-alt mr-1"></i> Force Out
                                                        </button>
                                                    <?php endif; ?>
                                                </form>
                                            <?php endif; ?>

                                            <div class="flex items-center gap-2">
                                                <?php if($log['time_in']): ?>
                                                    <i class="fas fa-fingerprint text-emerald-500"></i>
                                                    <span class="text-[9px] font-black text-emerald-700 bg-emerald-50 border border-emerald-100 px-2.5 py-1 rounded-md tracking-widest uppercase">MATCHED</span>
                                                <?php else: ?>
                                                    <span class="text-[9px] font-black text-slate-400 bg-slate-50 border border-slate-100 px-2.5 py-1 rounded-md tracking-widest uppercase">NO LOG</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="4" class="px-8 py-10 text-center text-slate-400 font-bold uppercase tracking-widest">No employee logs found for this date</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => { if (entry.isIntersecting) entry.target.classList.add('show'); });
            }, { threshold: 0.1 });
            document.querySelectorAll('.fade-in-up').forEach((el) => observer.observe(el));
        });
    </script>
</body>
</html>