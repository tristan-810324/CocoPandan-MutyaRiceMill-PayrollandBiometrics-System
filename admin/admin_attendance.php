<?php
// Start session and connect to database
session_start();
require_once '../config/db.php';

// Security: Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$today = date('Y-m-d');
$selected_date = isset($_GET['date']) ? $_GET['date'] : $today;

// --- 1. FUNCTIONAL LOGIC: EXPORT CSV ---
if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    $filename = "Attendance_Logs_" . $selected_date . ".csv";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    fputcsv($output, array('Timestamp', 'Employee Name', 'Role', 'Status'));

    $export_query = "
        SELECT u.username, u.role, a.time_in, a.time_out 
        FROM attendance a 
        JOIN users u ON a.user_id = u.id 
        WHERE a.log_date = ? 
        ORDER BY a.time_in DESC";
    $stmt = $conn->prepare($export_query);
    $stmt->bind_param("s", $selected_date);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $is_out = ($row['time_out'] && strtotime($row['time_out']) > 0);
        $display_time = $is_out ? $row['time_out'] : $row['time_in'];
        $status = $is_out ? "Clock Out" : "Clock In";
        
        fputcsv($output, array(
            date('h:i:s A', strtotime($display_time)), 
            $row['username'], 
            $row['role'], 
            $status
        ));
    }
    fclose($output);
    exit();
}

// --- 2. DATA FETCHING FOR STATS ---[cite: 3]
$total_emp_query = mysqli_query($conn, "SELECT COUNT(*) as count FROM users WHERE role = 'employee'");
$total_employees = mysqli_fetch_assoc($total_emp_query)['count'] ?? 0;

$present_stmt = $conn->prepare("SELECT COUNT(DISTINCT user_id) as count FROM attendance WHERE log_date = ? AND time_in IS NOT NULL");
$present_stmt->bind_param("s", $today);
$present_stmt->execute();
$employees_present = $present_stmt->get_result()->fetch_assoc()['count'] ?? 0;

$scans_stmt = $conn->prepare("SELECT COUNT(*) as count FROM attendance WHERE log_date = ?");
$scans_stmt->bind_param("s", $today);
$scans_stmt->execute();
$total_scans = $scans_stmt->get_result()->fetch_assoc()['count'] ?? 0;

// --- 3. TABLE LOGIC ---[cite: 3]
$logs_query = "
    SELECT u.username, u.role, u.profile_image, a.time_in, a.time_out, a.log_date, a.id as log_id
    FROM attendance a 
    JOIN users u ON a.user_id = u.id 
    WHERE a.log_date = ? 
    ORDER BY a.time_in DESC";
$stmt = $conn->prepare($logs_query);
$stmt->bind_param("s", $selected_date);
$stmt->execute();
$logs_result = $stmt->get_result();

// Fetch Admin Details
$admin_stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$admin_stmt->bind_param("i", $_SESSION['user_id']);
$admin_stmt->execute();
$admin_data = $admin_stmt->get_result()->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="fil" class="scroll-smooth">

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
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-thumb { background: #166534; border-radius: 10px; }
        .pulse-green { animation: pulse-green 2s infinite; }
        @keyframes pulse-green { 0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); } 70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); } 100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); } }
    </style>
</head>

<body class="bg-[#F8FAFC] text-slate-800 antialiased relative">

    <!-- FULL SIDEBAR RESTORED[cite: 3] -->
    <aside class="fixed inset-y-0 left-0 w-72 bg-emerald-950 text-white hidden lg:flex flex-col shadow-2xl z-50 border-r border-emerald-900/50">
        <div class="px-6 py-10 flex flex-col items-center justify-center border-b border-emerald-800/50 text-center relative overflow-hidden">
            <div class="absolute inset-0 bg-yellow-400/5 blur-[50px] rounded-full z-0 pointer-events-none"></div>
            <img src="../assets/uploads/pfp/Official%20Logo.png" alt="Mutya Logo" class="w-32 h-32 object-contain drop-shadow-2xl relative z-10 hover:scale-105 transition-transform duration-500 mb-5">
            <div class="relative z-10">
                <span class="text-yellow-400 text-[9px] uppercase font-black tracking-[0.3em] bg-emerald-900/80 px-4 py-2 rounded-full border border-yellow-400/20 shadow-lg">Admin Portal</span>
            </div>
        </div>

        <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
            <div class="pb-2 px-6"><p class="text-[10px] uppercase tracking-[0.2em] text-emerald-400/50 font-black">Main Menu</p></div>
            <a href="admin_dashboard.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-th-large w-5"></i> Dashboard</a>
            <a href="admin_employees.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-users w-5"></i> Employees</a>
            <a href="admin_attendance.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-fingerprint w-5"></i> Attendance</a>
            <a href="admin_payroll.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calculator w-5"></i> Payroll</a>
            <a href="admin_reports.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-chart-bar w-5"></i> Reports</a>
            <a href="admin_schedule.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-alt w-5"></i> Shift Schedule</a>
            <a href="admin_leave_requests.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-door-open w-5"></i> Leave Requests</a>
        </nav>

        <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
            <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md">
                <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-emerald-950 font-bold text-xl shadow-inner"><i class="fas fa-user-shield text-sm"></i></div>
                <div class="flex-1 overflow-hidden">
                    <p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($admin_data['username'] ?? 'Alex Polintan'); ?></p>
                    <p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest">Administrator</p>
                </div>
            </div>
            <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all border border-emerald-800/50 uppercase tracking-widest text-center block"><i class="fas fa-sign-out-alt"></i> <span>Log Out</span></a>
        </div>
    </aside>

    <div class="lg:ml-72 min-h-screen flex flex-col">
        <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
            <div class="flex items-center gap-4">
                <div class="relative w-80 hidden md:block group">
                    <input type="text" placeholder="Search daily logs..." class="w-full bg-slate-50 border border-slate-200 focus:border-emerald-500 rounded-2xl py-3 px-5 pl-12 text-xs font-bold text-slate-700 focus:outline-none transition-all focus:bg-white shadow-sm hover:border-emerald-300">
                    <i class="fas fa-search absolute left-5 top-3.5 text-slate-400 text-xs group-focus-within:text-emerald-500 transition-colors"></i>
                </div>
            </div>
            <div class="flex items-center gap-6">
                <div class="flex items-center gap-3 bg-emerald-50 px-4 py-2.5 rounded-full border border-emerald-200 shadow-sm">
                    <div class="w-2 h-2 bg-emerald-500 rounded-full pulse-green"></div>
                    <span class="text-[10px] font-black text-emerald-800 uppercase tracking-widest leading-none">System Synchronized</span>
                </div>
                <div class="w-10 h-10 bg-emerald-100 border border-emerald-200 rounded-xl flex items-center justify-center text-emerald-800 hover:bg-yellow-400 transition-colors cursor-pointer shadow-sm"><i class="fas fa-bell text-sm"></i></div>
            </div>
        </nav>

        <main class="p-8 flex-1">
            <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up show">
                <div>
                    <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3"><span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">Admin Panel</span></div>
                    <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Biometric Attendance</h1>
                </div>
                <div class="flex gap-3">
                    <a href="admin_attendance.php?action=export_csv&date=<?php echo $selected_date; ?>" class="bg-white border border-slate-200 px-6 py-3.5 rounded-2xl font-black text-[10px] uppercase tracking-widest text-slate-600 hover:bg-slate-50 hover:text-emerald-700 transition-all flex items-center gap-2 shadow-sm hover:-translate-y-0.5"><i class="fas fa-download text-sm"></i> Export CSV</a>
                    <button onclick="window.location.reload()" class="bg-yellow-400 text-emerald-950 px-6 py-3.5 rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg hover:bg-yellow-300 transition-all flex items-center gap-2 hover:-translate-y-0.5 border border-yellow-200 h-full"><i class="fas fa-sync-alt text-sm"></i> Force Sync</button>
                </div>
            </header>

            <!-- STAT CARDS RESTORED[cite: 3] -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
                <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex items-center gap-6 fade-in-up delay-100 show group transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
                    <div class="w-16 h-16 bg-emerald-50 text-emerald-600 rounded-3xl flex items-center justify-center text-2xl group-hover:scale-110 transition-transform"><i class="fas fa-user-check"></i></div>
                    <div>
                        <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Today's Headcount</p>
                        <p class="text-xl font-black text-slate-900 tracking-tight"><?php echo $employees_present; ?> <span class="text-sm text-slate-400 font-bold">/ <?php echo $total_employees; ?></span></p>
                        <p class="text-[10px] text-emerald-600 font-bold uppercase tracking-widest mt-1">Employees Present</p>
                    </div>
                </div>

                <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex items-center gap-6 fade-in-up delay-200 show group transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
                    <div class="w-16 h-16 bg-emerald-50 text-emerald-600 rounded-3xl flex items-center justify-center text-2xl group-hover:scale-110 transition-transform"><i class="fas fa-microchip"></i></div>
                    <div>
                        <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Device Status</p>
                        <p class="text-xl font-black text-slate-900 tracking-tight">Online & Ready</p>
                        <p class="text-[10px] text-emerald-600 font-bold uppercase tracking-widest mt-1">Mill Main Entrance</p>
                    </div>
                </div>

                <div class="bg-emerald-950 p-8 rounded-[2.5rem] shadow-2xl border-4 border-emerald-900 flex items-center gap-6 text-white relative overflow-hidden group fade-in-up delay-300 show">
                    <div class="absolute -inset-10 bg-yellow-400/10 blur-[50px] rounded-full z-0 pointer-events-none"></div>
                    <i class="fas fa-fingerprint absolute -right-4 -bottom-4 text-white/5 text-8xl group-hover:scale-110 transition-transform duration-500 z-0"></i>
                    <div class="relative z-10 w-full">
                        <p class="text-[10px] font-black text-emerald-400/80 uppercase tracking-[0.2em] mb-2">Total Scans Today</p>
                        <p class="text-4xl md:text-5xl font-extrabold text-[#fef3c7] tracking-tighter"><?php echo $total_scans; ?> <span class="text-2xl text-emerald-400 font-bold tracking-tight">Logs</span></p>
                        <div class="flex items-center gap-2 mt-3"><span class="w-1.5 h-1.5 bg-yellow-400 rounded-full animate-pulse"></span><p class="text-[9px] text-yellow-400 font-black uppercase tracking-widest">Updated Just Now</p></div>
                    </div>
                </div>
            </div>

            <!-- DYNAMIC TABLE SECTION RESTORED[cite: 3] -->
            <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up delay-300 show">
                <div class="p-8 border-b border-slate-100 bg-emerald-50/50 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div><h3 class="font-black text-2xl text-slate-900 tracking-tighter">Live Log Ins</h3></div>
                    <div class="flex flex-wrap items-center gap-3">
                        <form method="GET" class="flex gap-3">
                            <select name="mode" class="bg-white border border-slate-200 px-4 py-3 rounded-2xl text-xs font-bold text-slate-600 focus:outline-none shadow-sm cursor-pointer hover:border-emerald-300 transition-colors">
                                <option value="all">All Modes</option>
                                <option value="in">Clock In</option>
                                <option value="out">Clock Out</option>
                            </select>
                            <input type="date" name="date" onchange="this.form.submit()" class="bg-white border border-slate-200 px-5 py-3 rounded-2xl text-xs font-black text-slate-700 focus:outline-none shadow-sm cursor-pointer" value="<?php echo $selected_date; ?>">
                        </form>
                    </div>
                </div>

                <div class="overflow-auto max-h-[500px]">
                    <table class="w-full text-left border-collapse relative">
                        <thead class="sticky top-0 bg-white z-10 shadow-sm">
                            <tr>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Timestamp</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Employee</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Device ID</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Mode</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Verification</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($logs_result->num_rows > 0): ?>
                                <?php while($row = mysqli_fetch_assoc($logs_result)): 
                                    $is_out = ($row['time_out'] && strtotime($row['time_out']) > 0);
                                    $display_time = $is_out ? $row['time_out'] : $row['time_in'];
                                    $mode_label = $is_out ? "Clock Out" : "Clock In";
                                    $mode_color = $is_out ? "bg-amber-100 text-amber-800 border-amber-200" : "bg-emerald-100 text-emerald-800 border-emerald-200";
                                    $initials = strtoupper(substr($row['username'], 0, 1) . (strpos($row['username'], ' ') ? substr(explode(' ', $row['username'])[1], 0, 1) : ''));
                                    $pfp_path = !empty($row['profile_image']) ? "../assets/uploads/pfp/" . $row['profile_image'] : null;
                                ?>
                                <tr class="hover:bg-slate-50 transition-colors group">
                                    <td class="px-8 py-6">
                                        <p class="text-sm font-black text-emerald-900 tracking-tight"><?php echo date('h:i:s A', strtotime($display_time)); ?></p>
                                        <p class="text-[10px] text-slate-400 font-bold mt-0.5"><?php echo date('F d, Y', strtotime($row['log_date'])); ?></p>
                                    </td>
                                    <td class="px-8 py-6">
                                        <div class="flex items-center gap-4">
                                            <?php if ($pfp_path): ?>
                                                <img src="<?php echo htmlspecialchars($pfp_path); ?>" class="w-10 h-10 rounded-xl object-cover border border-emerald-100 shadow-sm">
                                            <?php else: ?>
                                                <div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-100 flex items-center justify-center text-emerald-700 font-black text-xs shadow-sm"><?php echo $initials; ?></div>
                                            <?php endif; ?>
                                            <div><p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($row['username']); ?></p><p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($row['role']); ?></p></div>
                                        </div>
                                    </td>
                                    <td class="px-8 py-6"><span class="text-[10px] font-black text-slate-500 tracking-widest bg-slate-100 px-3 py-1.5 rounded-lg border border-slate-200">MUTYA-BIO-01</span></td>
                                    <td class="px-8 py-6"><span class="px-3 py-1.5 <?php echo $mode_color; ?> rounded-lg text-[9px] font-black uppercase tracking-widest border"><?php echo $mode_label; ?></span></td>
                                    <td class="px-8 py-6 text-right"><div class="flex items-center justify-end gap-2"><i class="fas fa-fingerprint text-emerald-500"></i><span class="text-[9px] font-black text-emerald-700 bg-emerald-50 border border-emerald-100 px-2.5 py-1 rounded-md tracking-widest uppercase">Matched</span></div></td>
                                    <td class="px-8 py-6 text-center"><button class="w-8 h-8 rounded-lg text-slate-400 hover:bg-slate-100 transition-colors"><i class="fas fa-ellipsis-v"></i></button></td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="6" class="px-8 py-10 text-center text-slate-400 font-bold italic uppercase tracking-widest text-[10px]">No records found for this date.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="px-8 py-6 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-4 border-t border-slate-100">
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Biometric Logs</p>
                    <div class="flex gap-2">
                        <button class="w-10 h-10 flex items-center justify-center rounded-xl bg-white border border-slate-200 text-slate-400 hover:text-emerald-700 transition-all shadow-sm"><i class="fas fa-chevron-left text-xs"></i></button>
                        <button class="w-10 h-10 flex items-center justify-center rounded-xl bg-emerald-900 text-white font-black text-xs shadow-lg shadow-emerald-900/20">1</button>
                        <button class="w-10 h-10 flex items-center justify-center rounded-xl bg-white border border-slate-200 text-slate-400 hover:text-emerald-700 transition-all shadow-sm"><i class="fas fa-chevron-right text-xs"></i></button>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => { if (entry.isIntersecting) entry.target.classList.add('show'); });
            }, { threshold: 0.1 });
            document.querySelectorAll('.fade-in-up').forEach((el) => observer.observe(el));
        });
    </script>
</body>
</html>