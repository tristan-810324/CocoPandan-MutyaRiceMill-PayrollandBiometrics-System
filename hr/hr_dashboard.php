<?php
session_start();
require_once '../config/db.php';

// Security: If not logged in, kick back to login page
if (!isset($_SESSION['user_id'])) {
  header("Location: ../auth/login.php");
  exit();
}

$user_id = $_SESSION['user_id'];

// --- BACKEND: FETCH HR USER DATA ---
$stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$hr_data = $stmt->get_result()->fetch_assoc();

$display_name = $hr_data['username'] ?? 'HR Admin';
$display_role = $hr_data['role'] ?? 'HR Manager';

$hr_pfp_path = !empty($hr_data['profile_image'])
  ? "../assets/uploads/pfp/" . $hr_data['profile_image']
  : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . urlencode($display_name);

// --- BACKEND: STATS CALCULATION ---
$pending_stmt = $conn->query("SELECT COUNT(*) as total FROM leave_requests WHERE status = 'pending'");
$pending_count = $pending_stmt->fetch_assoc()['total'] ?? 0;

$total_users_stmt = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'employee' AND is_active = 1");
$total_employees = $total_users_stmt->fetch_assoc()['total'] ?? 0;

// FIXED: Dynamic Attendance Query
$today = date('Y-m-d');
$attendance_stmt = $conn->prepare("SELECT COUNT(DISTINCT user_id) as total FROM attendance WHERE log_date = ?");
$attendance_stmt->bind_param("s", $today);
$attendance_stmt->execute();
$present_count = $attendance_stmt->get_result()->fetch_assoc()['total'] ?? 0;

$attendance_percent = ($total_employees > 0) ? ($present_count / $total_employees) * 100 : 0;

$payroll_stmt = $conn->query("SELECT SUM(net_payable) as total FROM payroll WHERE status = 'Pending'");
$total_payroll = $payroll_stmt->fetch_assoc()['total'] ?? 0;
$payroll_display = ($total_payroll >= 1000000) ? '₱' . number_format($total_payroll / 1000000, 1) . 'M' : '₱' . number_format($total_payroll / 1000, 1) . 'K';

// --- BACKEND: RECENT REQUESTS ---
$requests_sql = "SELECT lr.*, u.username, u.profile_image FROM leave_requests lr 
                 JOIN users u ON lr.user_id = u.id 
                 ORDER BY lr.created_at DESC LIMIT 5";
$recent_requests = $conn->query($requests_sql);

?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>HR Dashboard • Mutya Rice Mill</title>
  <link rel="icon" type="image/png" href="../assets/uploads/pfp/Official%20Logo.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
    :root { --emerald-900: #166534; --emerald-800: #175529; }
    body { font-family: 'Plus Jakarta Sans', sans-serif; -webkit-font-smoothing: antialiased; }
    .fade-in-up { opacity: 0; transform: translateY(30px); transition: opacity 0.8s ease-out, transform 0.8s ease-out; }
    .fade-in-up.show { opacity: 1; transform: translateY(0); }
    .delay-100 { transition-delay: 100ms; }
    .delay-200 { transition-delay: 200ms; }
    .delay-300 { transition-delay: 300ms; }
    ::-webkit-scrollbar { width: 0px; background: transparent; }
    .pulse-green { animation: pulse-green 2s infinite; }
    @keyframes pulse-green { 0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); } 70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); } 100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); } }
  </style>
</head>

<body class="bg-[#F8FAFC] text-slate-800 antialiased relative">

  <aside class="fixed inset-y-0 left-0 w-72 bg-emerald-950 text-white hidden lg:flex flex-col shadow-2xl z-50 border-r border-emerald-900/50">
    <div class="px-6 py-10 flex flex-col items-center justify-center border-b border-emerald-800/50 text-center relative overflow-hidden">
      <div class="absolute inset-0 bg-yellow-400/5 blur-[50px] rounded-full z-0 pointer-events-none"></div>
      <img src="../assets/uploads/pfp/Official%20Logo.png" alt="Mutya Logo" class="w-32 h-32 object-contain drop-shadow-2xl relative z-10 hover:scale-105 transition-transform duration-500 mb-5">
      <div class="relative z-10">
        <span class="text-yellow-400 text-[9px] uppercase font-black tracking-[0.3em] bg-emerald-900/80 px-4 py-2 rounded-full border border-yellow-400/20 shadow-lg">HR Portal</span>
      </div>
    </div>

    <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
      <div class="pb-2 px-6"><p class="text-[10px] uppercase tracking-[0.2em] text-emerald-400/50 font-black">Main Menu</p></div>
      <a href="hr_dashboard.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-tachometer-alt w-5"></i> Dashboard</a>
      <a href="hr_employees.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-users w-5"></i> Employees</a>
      <a href="hr_Approval.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-user-check w-5"></i> Account Approval</a>
      <a href="hr_attendance.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-fingerprint w-5"></i> Attendance</a>
      <a href="hr_leave_requests.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-check w-5"></i> Leave Requests</a>
      <a href="hr_payroll.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calculator w-5"></i> Payroll</a>
      <a href="hr_reports.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-chart-bar w-5"></i> Reports</a>
    </nav>

    <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
      <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md">
        <div class="w-10 h-10 shrink-0">
          <img src="<?php echo $hr_pfp_path; ?>" class="w-full h-full rounded-xl object-cover bg-emerald-800 shadow-inner">
        </div>
        <div class="flex-1 overflow-hidden">
          <p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($display_name); ?></p>
          <p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($display_role); ?></p>
        </div>
      </div>
      <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all flex items-center justify-center gap-2 border border-emerald-800/50 uppercase tracking-widest"><i class="fas fa-sign-out-alt"></i> <span>Log Out</span></a>
    </div>
  </aside>

  <div class="lg:ml-72 min-h-screen flex flex-col">
    <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
      <div class="flex items-center gap-4">
        <div class="relative w-80 hidden md:block group">
          <input type="text" placeholder="Search HR records..." class="w-full bg-slate-50 border border-slate-200 focus:border-emerald-500 rounded-2xl py-3 px-5 pl-12 text-xs font-bold text-slate-700 focus:outline-none transition-all focus:bg-white shadow-sm hover:border-emerald-300">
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
      <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up">
        <div>
          <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3">
            <span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">HR Panel</span>
          </div>
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Good morning, Ma'am <?php echo explode(' ', $display_name)[0]; ?>!</h1>
          <p class="text-slate-500 mt-3 font-medium text-sm italic">Summary for <span class="text-emerald-700 font-bold"><?php echo date('F d, Y'); ?></span></p>
        </div>
        <div class="bg-white px-5 py-3.5 rounded-2xl shadow-sm border border-slate-200 flex flex-col items-end">
          <div class="flex items-center gap-2">
            <i class="far fa-clock text-emerald-600 animate-pulse text-sm"></i>
            <span id="live-time" class="font-black text-emerald-900 tabular-nums text-base">00:00:00 AM</span>
          </div>
          <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest mt-0.5">System Live Time</span>
        </div>
      </header>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex items-center gap-6 fade-in-up delay-100 group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
          <div class="w-16 h-16 bg-amber-50 text-amber-600 rounded-3xl flex items-center justify-center text-2xl group-hover:scale-110 transition-transform"><i class="fas fa-hourglass-half"></i></div>
          <div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Pending Leave Requests</p>
            <p class="text-3xl font-black text-slate-900 tracking-tight"><?php echo $pending_count; ?></p>
            <p class="text-[10px] text-amber-600 font-bold uppercase tracking-widest mt-1">Needs Immediate Review</p>
          </div>
        </div>

        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-center fade-in-up delay-200 group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
          <div class="flex justify-between items-start mb-4">
            <div>
              <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Present Today</p>
              <p class="text-3xl font-black text-emerald-700 tracking-tight"><?php echo $present_count; ?> <span class="text-lg text-slate-400">/ <?php echo $total_employees; ?></span></p>
            </div>
            <div class="w-14 h-14 bg-emerald-50 text-emerald-600 rounded-3xl flex items-center justify-center text-xl group-hover:scale-110 transition-transform"><i class="fas fa-user-check"></i></div>
          </div>
          <div class="w-full bg-slate-100 h-2 rounded-full overflow-hidden mt-1"><div class="bg-emerald-500 h-full" style="width: <?php echo $attendance_percent; ?>%"></div></div>
        </div>

        <div class="bg-emerald-950 p-8 rounded-[2.5rem] shadow-2xl border-4 border-emerald-900 flex items-center gap-6 text-white relative overflow-hidden group hover:-translate-y-1 transition-all duration-300 fade-in-up delay-300">
          <div class="absolute -inset-10 bg-yellow-400/10 blur-[50px] rounded-full z-0 pointer-events-none"></div>
          <i class="fas fa-peso-sign absolute -right-4 -bottom-4 text-white/5 text-8xl group-hover:scale-110 transition-transform duration-500 z-0 rotate-12"></i>
          <div class="relative z-10 w-full">
            <p class="text-[10px] font-black text-emerald-400/80 uppercase tracking-[0.2em] mb-2">Payroll Ready</p>
            <p class="text-4xl md:text-5xl font-extrabold text-[#fef3c7] tracking-tighter italic"><?php echo $payroll_display; ?></p>
            <div class="flex items-center gap-2 mt-3"><span class="w-1.5 h-1.5 bg-yellow-400 rounded-full animate-pulse"></span><p class="text-[9px] text-yellow-400 font-black uppercase tracking-widest"><?php echo date('F'); ?> Cycle Pending</p></div>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up delay-300">
        <div class="p-8 border-b border-slate-100 bg-emerald-50/50 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <h3 class="font-black text-2xl text-slate-900 tracking-tighter">Recent Leave Requests</h3>
          <button onclick="window.location.href='hr_leave_requests.php'" class="bg-white border border-slate-200 px-5 py-3 rounded-2xl text-[10px] font-black text-slate-600 hover:border-emerald-300 hover:text-emerald-700 transition-colors shadow-sm uppercase tracking-widest">View All</button>
        </div>
        <div class="overflow-auto max-h-[500px]">
          <table class="w-full text-left border-collapse relative">
            <thead class="sticky top-0 bg-white z-10 shadow-sm">
              <tr>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Employee</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Type</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Status</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if ($recent_requests->num_rows > 0): ?>
                <?php while($row = $recent_requests->fetch_assoc()): ?>
                  <tr class="hover:bg-slate-50 transition-colors group">
                    <td class="px-8 py-6">
                      <div class="flex items-center gap-4">
                        <?php 
                          $pfp = !empty($row['profile_image']) 
                            ? "../assets/uploads/pfp/" . htmlspecialchars($row['profile_image']) 
                            : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . urlencode($row['username']);
                        ?>
                        <img src="<?php echo $pfp; ?>" class="w-10 h-10 rounded-xl bg-slate-50 border border-slate-200 shadow-sm object-cover">
                        <p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($row['username']); ?></p>
                      </div>
                    </td>
                    <td class="px-8 py-6"><p class="text-sm font-bold text-slate-600 italic"><?php echo ucfirst($row['leave_type']); ?></p></td>
                    <td class="px-8 py-6">
                      <?php 
                        $status = $row['status'];
                        $color = ($status == 'approved') ? 'emerald' : (($status == 'rejected') ? 'red' : 'amber');
                      ?>
                      <span class="px-3 py-1.5 bg-<?php echo $color; ?>-100 text-<?php echo $color; ?>-800 rounded-lg text-[9px] font-black uppercase tracking-widest border border-<?php echo $color; ?>-200"><?php echo ucfirst($status); ?></span>
                    </td>
                    <td class="px-8 py-6 text-right">
                      <button onclick="window.location.href='hr_leave_requests.php'" class="w-9 h-9 flex items-center justify-center rounded-xl bg-slate-50 border border-slate-200 text-slate-400 hover:bg-emerald-50 hover:text-emerald-600 transition-all shadow-sm"><i class="fas fa-search text-xs"></i></button>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr><td colspan="4" class="px-8 py-10 text-center text-slate-400 font-bold">No requests found.</td></tr>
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

    function updateClock() {
      const now = new Date();
      const timeStr = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
      document.getElementById('live-time').textContent = timeStr;
    }
    setInterval(updateClock, 1000);
    updateClock();
  </script>
</body>
</html>