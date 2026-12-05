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
$today = date('Y-m-d');
$active_month = date('Y-m');

// 1. Fetch Admin User Details for Sidebar and Header
$admin_stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$admin_stmt->bind_param("i", $current_user_id);
$admin_stmt->execute();
$admin_data = $admin_stmt->get_result()->fetch_assoc();
$display_name = $admin_data['username'] ?? 'Alex Polintan';
$display_role = $admin_data['role'] ?? 'Administrator';
$header_name = explode(' ', $display_name)[0];

// 2. Fetch Stat Card Data
$total_emp_query = mysqli_query($conn, "SELECT COUNT(*) as count FROM users WHERE role = 'employee'");
$total_employees = mysqli_fetch_assoc($total_emp_query)['count'] ?? 0;

$present_stmt = $conn->prepare("SELECT COUNT(*) as count FROM attendance WHERE log_date = ? AND time_in IS NOT NULL");
$present_stmt->bind_param("s", $today);
$present_stmt->execute();
$present_today = $present_stmt->get_result()->fetch_assoc()['count'] ?? 0;

// Monthly Payroll Calculation
$cap_query = mysqli_query($conn, "SELECT setting_value FROM system_settings WHERE setting_key = 'salary_daily_cap'");
$daily_cap = mysqli_fetch_assoc($cap_query)['setting_value'] ?? 500;
$hourly_rate = $daily_cap / 8;

$payroll_total_query = "
    SELECT SUM(daily_pay) as total 
    FROM (
        SELECT LEAST((TIMESTAMPDIFF(MINUTE, time_in, time_out) / 60) * $hourly_rate, $daily_cap) as daily_pay
        FROM attendance 
        WHERE DATE_FORMAT(log_date, '%Y-%m') = '$active_month' 
        AND time_out IS NOT NULL
    ) as calculations";
$payroll_res = mysqli_query($conn, $payroll_total_query);
$monthly_payroll = mysqli_fetch_assoc($payroll_res)['total'] ?? 0;

// 3. Fetch Live Attendance Feed
$live_logs_query = "
    SELECT u.username, a.time_in 
    FROM attendance a 
    JOIN users u ON a.user_id = u.id 
    WHERE a.log_date = '$today' 
    ORDER BY a.time_in DESC LIMIT 2";
$live_logs = mysqli_query($conn, $live_logs_query);
?>
<!DOCTYPE html>
<html lang="fil" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard • Mutya Rice Mill</title>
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

  <!-- FULL SIDEBAR RESTORED[cite: 4] -->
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
      <a href="admin_dashboard.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-th-large w-5"></i> Dashboard</a>
      <a href="admin_employees.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-users w-5"></i> Employees</a>
      <a href="admin_attendance.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-fingerprint w-5"></i> Attendance</a>
      <a href="admin_payroll.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calculator w-5"></i> Payroll</a>
      <a href="admin_reports.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-chart-bar w-5"></i> Reports</a>
      <a href="admin_schedule.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-alt w-5"></i> Shift Schedule</a>
      <a href="admin_leave_requests.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-door-open w-5"></i> Leave Requests</a>
    </nav>

    <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
      <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md">
        <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-emerald-950 font-bold text-xl shadow-inner"><i class="fas fa-user-shield text-sm"></i></div>
        <div class="flex-1 overflow-hidden">
          <p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($display_name); ?></p>
          <p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($display_role); ?></p>
        </div>
      </div>
      <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all border border-emerald-800/50 uppercase tracking-widest text-center block"><i class="fas fa-sign-out-alt"></i> Log Out</a>
    </div>
  </aside>

  <div class="lg:ml-72 min-h-screen flex flex-col">
    <!-- TOP NAV RESTORED[cite: 4] -->
    <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
      <div class="flex items-center gap-4">
        <div class="relative w-80 hidden md:block group">
          <input type="text" placeholder="Search employees, reports..." class="w-full bg-slate-50 border border-slate-200 focus:border-emerald-500 rounded-2xl py-3 px-5 pl-12 text-xs font-bold text-slate-700 focus:outline-none transition-all focus:bg-white shadow-sm hover:border-emerald-300">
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
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Good Morning, Sir <?php echo htmlspecialchars($header_name); ?>! 👋</h1>
        </div>
        <div class="bg-white border border-slate-200 px-6 py-3.5 rounded-2xl font-black text-[10px] text-emerald-700 flex items-center gap-2 shadow-sm">
          <i class="far fa-clock text-sm animate-pulse"></i> <span id="live-time">00:00:00 AM</span>
        </div>
      </header>

      <!-- DYNAMIC STAT CARDS[cite: 4] -->
      <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-10">
        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex items-center gap-6 fade-in-up delay-100 group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
          <div class="w-16 h-16 bg-emerald-50 text-emerald-600 rounded-3xl flex items-center justify-center text-2xl group-hover:scale-110 transition-transform"><i class="fas fa-users"></i></div>
          <div><p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Total Employees</p><p class="text-xl font-black text-slate-900 tracking-tight"><?php echo $total_employees; ?></p><p class="text-[10px] text-emerald-600 font-bold uppercase tracking-widest mt-1">+2 Joined</p></div>
        </div>

        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex items-center gap-6 fade-in-up delay-100 group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
          <div class="w-16 h-16 bg-emerald-50 text-emerald-600 rounded-3xl flex items-center justify-center text-2xl group-hover:scale-110 transition-transform"><i class="fas fa-calendar-check"></i></div>
          <div><p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Present Today</p><p class="text-xl font-black text-slate-900 tracking-tight"><?php echo $present_today; ?> <span class="text-sm text-slate-400 font-bold">/ <?php echo $total_employees; ?></span></p><p class="text-[10px] text-emerald-600 font-bold uppercase tracking-widest mt-1">On Shift</p></div>
        </div>

        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex items-center gap-6 fade-in-up delay-200 group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
          <div class="w-16 h-16 bg-emerald-50 text-emerald-600 rounded-3xl flex items-center justify-center text-2xl group-hover:scale-110 transition-transform"><i class="fas fa-bolt"></i></div>
          <div><p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Efficiency Rate</p><p class="text-xl font-black text-slate-900 tracking-tight">8.7 <span class="text-sm text-slate-400 font-bold">/ 10</span></p><p class="text-[10px] text-emerald-600 font-bold uppercase tracking-widest mt-1">High Quality</p></div>
        </div>

        <div class="bg-emerald-950 p-8 rounded-[2.5rem] shadow-2xl border-4 border-emerald-900 flex items-center gap-6 text-white relative overflow-hidden group hover:-translate-y-1 transition-all duration-300 fade-in-up delay-300">
          <div class="absolute -inset-10 bg-yellow-400/10 blur-[50px] rounded-full z-0 pointer-events-none"></div>
          <i class="fas fa-peso-sign absolute -right-4 -bottom-4 text-white/5 text-8xl group-hover:scale-110 transition-transform duration-500 z-0"></i>
          <div class="relative z-10 w-full"><p class="text-[10px] font-black text-emerald-400/80 uppercase tracking-[0.2em] mb-2">Monthly Payroll</p><p class="text-4xl md:text-3xl font-extrabold text-[#fef3c7] tracking-tighter">₱<?php echo number_format($monthly_payroll / 1000000, 1); ?>M</p><div class="flex items-center gap-2 mt-3"><span class="w-1.5 h-1.5 bg-yellow-400 rounded-full animate-pulse"></span><p class="text-[9px] text-yellow-400 font-black uppercase tracking-widest">Ready to process</p></div></div>
        </div>
      </div>

      <div class="grid lg:grid-cols-12 gap-8">
        <!-- Fast Access[cite: 4] -->
        <div class="lg:col-span-7 fade-in-up delay-300">
          <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100">
            <div class="p-8 border-b border-slate-100 bg-emerald-50/50 flex flex-col justify-between gap-4"><div><h3 class="font-black text-2xl text-slate-900 tracking-tighter">Fast Access</h3><p class="text-xs text-slate-500 font-medium mt-1">Quick actions and system controls.</p></div></div>
            <div class="p-8 bg-white grid grid-cols-2 md:grid-cols-4 gap-4">
              <button onclick="location.href='admin_attendance.php'" class="h-32 bg-emerald-50 hover:bg-emerald-100 border border-emerald-100 rounded-[1.5rem] flex flex-col items-center justify-center gap-3 text-emerald-800 font-black text-[10px] uppercase tracking-widest transition-all shadow-sm active:scale-95 group"><i class="fas fa-fingerprint text-3xl group-hover:scale-110 transition-transform"></i>Biometric</button>
              <button onclick="location.href='admin_employees.php'" class="h-32 bg-white border border-slate-200 hover:border-emerald-300 hover:bg-slate-50 rounded-[1.5rem] flex flex-col items-center justify-center gap-3 text-slate-600 hover:text-emerald-700 font-black text-[10px] uppercase tracking-widest transition-all group"><i class="fas fa-user-plus text-3xl group-hover:scale-110 transition-transform"></i>Hire</button>
              <button onclick="location.href='admin_payroll.php'" class="h-32 bg-white border border-slate-200 hover:border-emerald-300 hover:bg-slate-50 rounded-[1.5rem] flex flex-col items-center justify-center gap-3 text-slate-600 hover:text-emerald-700 font-black text-[10px] uppercase tracking-widest transition-all group"><i class="fas fa-calculator text-3xl group-hover:scale-110 transition-transform"></i>Payroll</button>
              <button onclick="location.href='admin_reports.php'" class="h-32 bg-white border border-slate-200 hover:border-emerald-300 hover:bg-slate-50 rounded-[1.5rem] flex flex-col items-center justify-center gap-3 text-slate-600 hover:text-emerald-700 font-black text-[10px] uppercase tracking-widest transition-all group"><i class="fas fa-file-invoice text-3xl group-hover:scale-110 transition-transform"></i>Report</button>
            </div>
          </div>
        </div>

        <!-- Live Attendance[cite: 4] -->
        <div class="lg:col-span-5 fade-in-up delay-300">
          <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100">
            <div class="p-8 border-b border-slate-100 bg-emerald-50/50 flex flex-col justify-between gap-4"><div><h3 class="font-black text-2xl text-slate-900 tracking-tighter">Live Attendance</h3></div></div>
            <div class="p-8">
              <table class="w-full text-left border-collapse relative"><tbody class="divide-y divide-slate-100">
              <?php while($log = mysqli_fetch_assoc($live_logs)): 
                $initials = strtoupper(substr($log['username'], 0, 1) . (strpos($log['username'], ' ') ? substr(explode(' ', $log['username'])[1], 0, 1) : ''));
                $is_late = date('H:i:s', strtotime($log['time_in'])) > '08:00:00';
              ?>
                <tr class="hover:bg-slate-50 transition-colors group"><td class="py-4"><div class="flex items-center gap-4"><div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-100 flex items-center justify-center text-emerald-700 font-black text-xs shadow-sm"><?php echo $initials; ?></div><div><p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($log['username']); ?></p><p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo date('h:i A', strtotime($log['time_in'])); ?></p></div></div></td><td class="py-4 text-right"><span class="px-3 py-1.5 <?php echo $is_late ? 'bg-amber-100 text-amber-800 border-amber-200' : 'bg-emerald-100 text-emerald-800 border-emerald-200'; ?> rounded-lg text-[9px] font-black uppercase tracking-widest border"><?php echo $is_late ? 'Late' : 'On Time'; ?></span></td></tr>
              <?php endwhile; ?>
              </tbody></table>
              <button onclick="location.href='admin_attendance.php'" class="w-full mt-6 py-4 text-[10px] font-black text-slate-600 bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-2xl uppercase tracking-[0.2em] transition-all">View All Activity</button>
            </div>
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
    function updateClock() {
      const now = new Date();
      document.getElementById('live-time').textContent = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
    }
    setInterval(updateClock, 1000); updateClock();
  </script>
</body>

</html>