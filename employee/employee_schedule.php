<?php
// Start session to access user data[cite: 3]
session_start();

/** * Use '../' to go up one folder level from 'employee/' 
 * to reach the 'config/' folder.[cite: 3]
 */
require_once '../config/db.php';

// Security: If not logged in, kick back to login page[cite: 3]
if (!isset($_SESSION['user_id'])) {
  header("Location: ../auth/login.php");
  exit();
}

// Fetch user data for the dashboard dynamically from database[cite: 3]
$user_id = $_SESSION['user_id'];

// --- VIEW TOGGLE LOGIC ---[cite: 3]
$view = isset($_GET['view']) && $_GET['view'] === 'weekly' ? 'weekly' : 'monthly';

// Query to include username, role, and profile_image column[cite: 3]
$stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_data = $stmt->get_result()->fetch_assoc();

// Dynamic variables based on logged-in user[cite: 3]
$display_name = $user_data['username'] ?? 'User';
$display_role = $user_data['role'] ?? 'Operator';

// Determine Profile Picture Path[cite: 3]
$pfp_path = !empty($user_data['profile_image'])
  ? "../assets/uploads/pfp/" . $user_data['profile_image']
  : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . $display_name;

// --- DYNAMIC NOTIFICATIONS ---[cite: 3]
$notif_stmt = $conn->prepare("SELECT message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$notif_stmt->bind_param("i", $user_id);
$notif_stmt->execute();
$notifications = $notif_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$unread_count_stmt = $conn->prepare("SELECT COUNT(*) as unread FROM notifications WHERE user_id = ? AND is_read = 0");
$unread_count_stmt->bind_param("i", $user_id);
$unread_count_stmt->execute();
$notif_count = $unread_count_stmt->get_result()->fetch_assoc()['unread'] ?? 0;

// --- DYNAMIC SCHEDULE DATA ---[cite: 1, 3]
if ($view === 'weekly') {
    // Current week (Sunday to Saturday)[cite: 1]
    $sched_stmt = $conn->prepare("SELECT * FROM schedules WHERE user_id = ? AND YEARWEEK(schedule_date, 0) = YEARWEEK(CURDATE(), 0) ORDER BY schedule_date ASC");
} else {
    // Current Month[cite: 1]
    $sched_stmt = $conn->prepare("SELECT * FROM schedules WHERE user_id = ? AND MONTH(schedule_date) = MONTH(CURDATE()) AND YEAR(schedule_date) = YEAR(CURDATE()) ORDER BY schedule_date ASC");
}

$sched_stmt->bind_param("i", $user_id);
$sched_stmt->execute();
$rosters = $sched_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Calculate Totals for Stat Cards[cite: 3]
$total_duty = 0;
$rest_days = 0;
foreach($rosters as $r) {
    if($r['status'] == 'On-Duty') $total_duty++;
    if($r['status'] == 'Off-Duty') $rest_days++;
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Schedule • Mutya Rice Mill</title>

  <link rel="icon" type="image/png" href="../assets/uploads/pfp/Official%20Logo.png">

  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');

    :root {
      --emerald-900: #166534;
      --emerald-800: #175529;
    }

    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
      -webkit-font-smoothing: antialiased;
      overflow-x: hidden;
    }

    .fade-in-up {
      opacity: 0;
      transform: translateY(30px);
      transition: opacity 0.8s ease-out, transform 0.8s ease-out;
    }

    .fade-in-up.show { opacity: 1; transform: translateY(0); }

    .delay-100 { transition-delay: 100ms; }
    .delay-200 { transition-delay: 200ms; }
    .delay-300 { transition-delay: 300ms; }

    ::-webkit-scrollbar { width: 6px; }
    ::-webkit-scrollbar-track { background: #f1f1f1; }
    ::-webkit-scrollbar-thumb { background: #166534; border-radius: 10px; }

    .rest-day-bg {
      background-color: #f8fafc;
      background-image: radial-gradient(#e2e8f0 1px, transparent 1px);
      background-size: 12px 12px;
    }

    .pulse-green { animation: pulse-green 2s infinite; }
    @keyframes pulse-green {
      0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
      70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); }
      100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
    }

    .bell-ring { animation: ring 4s .7s ease-in-out infinite; transform-origin: 50% 0%; }
    @keyframes ring {
      0%, 43%, 100% { transform: rotate(0); }
      1% { transform: rotate(30deg); }
      3% { transform: rotate(-28deg); }
      5% { transform: rotate(34deg); }
      7% { transform: rotate(-32deg); }
      9% { transform: rotate(30deg); }
    }

    #sidebar { transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), width 0.3s ease; }
    @media (max-width: 1023px) { #sidebar.closed { transform: translateX(-100%); } }
  </style>
</head>

<body class="bg-[#F8FAFC] text-slate-800 antialiased relative">

  <!-- MOBILE NAV[cite: 3] -->
  <div class="lg:hidden flex items-center justify-between p-4 bg-emerald-950 text-white sticky top-0 z-[60] shadow-lg border-b border-emerald-900/50">
    <div class="flex items-center gap-3">
      <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-2xl shadow-lg shadow-yellow-900/20 text-emerald-950">🌾</div>
      <h1 class="text-lg font-bold">Mutya</h1>
    </div>
    <div class="flex items-center gap-2 sm:gap-4">
      <button onclick="toggleNotifications(event)" class="relative w-10 h-10 flex items-center justify-center rounded-xl bg-white/10 hover:bg-white/20 transition-colors">
        <i class="fas fa-bell"></i>
        <?php if ($notif_count > 0): ?>
            <span id="mobileNotifBadge" class="absolute top-2.5 right-2.5 w-2 h-2 bg-red-500 rounded-full border-2 border-emerald-900"></span>
        <?php endif; ?>
      </button>
      <button onclick="toggleSidebar()" class="w-10 h-10 flex items-center justify-center rounded-xl bg-white/10 hover:bg-white/20 transition-colors">
        <i class="fas fa-bars"></i>
      </button>
    </div>
  </div>

  <!-- SIDEBAR[cite: 3] -->
  <aside id="sidebar" class="fixed inset-y-0 left-0 w-72 bg-emerald-950 text-white flex flex-col shadow-2xl z-50 border-r border-emerald-900/50 closed lg:flex lg:translate-x-0">
    <div class="px-6 py-10 flex flex-col items-center justify-center border-b border-emerald-800/50 text-center relative overflow-hidden">
      <div class="absolute inset-0 bg-yellow-400/5 blur-[50px] rounded-full z-0 pointer-events-none"></div>
      <img src="../assets/uploads/pfp/Official%20Logo.png" alt="Mutya Logo" class="w-32 h-32 object-contain drop-shadow-2xl relative z-10 hover:scale-105 transition-transform duration-500 mb-5">
      <div class="relative z-10">
        <span class="text-yellow-400 text-[9px] uppercase font-black tracking-[0.3em] bg-emerald-900/80 px-4 py-2 rounded-full border border-yellow-400/20 shadow-lg">Employee Portal</span>
      </div>
    </div>

    <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
      <div class="pb-2 px-6">
        <p class="text-[10px] uppercase tracking-[0.2em] text-emerald-400/50 font-black">Main Menu</p>
      </div>
      <a href="employee_dashboard.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-th-large w-5"></i> Dashboard</a>
      <a href="employee_timeinout.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-fingerprint w-5"></i> Clock In/Out</a>
      <a href="employee_attendance.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-check w-5"></i> My Attendance</a>
      <a href="employee_payslip.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-wallet w-5"></i> My Payslip</a>
      <a href="employee_requestleave.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-file-signature w-5"></i> Request Leave</a>
      <a href="employee_schedule.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-calendar-alt w-5"></i> My Schedule</a>

      <div class="pt-6 pb-2 px-6 border-t border-emerald-800/50 mt-4">
        <p class="text-[10px] uppercase tracking-[0.2em] text-emerald-400/50 font-black">Account</p>
      </div>
      <a href="employee_profile.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-user-gear w-5"></i> Profile Settings</a>
    </nav>

    <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
      <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md cursor-pointer hover:bg-emerald-900/60 transition-colors" onclick="window.location.href='employee_profile.php'">
        <div class="relative w-10 h-10 shrink-0">
          <img id="sidebarPfp" src="<?php echo htmlspecialchars($pfp_path); ?>" class="w-full h-full rounded-xl object-cover bg-emerald-800 shadow-inner">
        </div>
        <div class="flex-1 overflow-hidden">
          <p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($display_name); ?></p>
          <p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($display_role); ?></p>
        </div>
      </div>
      <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all flex items-center justify-center gap-2 border border-emerald-800/50 uppercase tracking-widest">
        <i class="fas fa-sign-out-alt"></i> <span>Log Out</span>
      </a>
    </div>
  </aside>

  <div id="sidebar-overlay" onclick="toggleSidebar()" class="fixed inset-0 bg-black/50 z-40 hidden lg:hidden backdrop-blur-sm transition-opacity"></div>

  <!-- MAIN CONTENT[cite: 3] -->
  <div class="lg:ml-72 min-h-screen flex flex-col">

    <!-- TOP NAVIGATION[cite: 3] -->
    <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
      <div class="flex items-center gap-4"></div>
      <div class="flex items-center gap-6">
        <div class="relative group">
          <button onclick="toggleNotifications(event)" class="w-10 h-10 bg-emerald-100 border border-emerald-200 rounded-xl flex items-center justify-center text-emerald-800 hover:bg-yellow-400 transition-colors cursor-pointer shadow-sm focus:outline-none relative">
            <i class="fas fa-bell text-sm bell-ring"></i>
            <?php if ($notif_count > 0): ?>
              <span id="notifBadge" class="absolute -top-1 -right-1 w-3 h-3 bg-red-500 border-2 border-white rounded-full"></span>
            <?php endif; ?>
          </button>

          <!-- DYNAMIC NOTIFICATION DROPDOWN WITH ENHANCED DESIGN -->
<div id="notifDropdown" class="hidden absolute right-0 mt-4 w-80 sm:w-96 bg-white rounded-[2rem] shadow-2xl border border-emerald-50 z-[100] overflow-hidden transform origin-top-right transition-all">
  <div class="p-5 border-b border-emerald-50 flex justify-between items-center bg-emerald-50/30">
    <h4 class="font-black text-emerald-900 text-[11px] uppercase tracking-widest">Recent Activity</h4>
    <span class="text-[9px] font-bold text-emerald-600 bg-white px-2.5 py-1 rounded-full border border-emerald-100 shadow-sm"><?php echo count($notifications); ?> Updates</span>
  </div>
  <div class="max-h-[400px] overflow-y-auto">
    <?php if (count($notifications) > 0): ?>
      <?php foreach ($notifications as $notif): ?>
        <div class="p-5 border-b border-slate-50 hover:bg-slate-50/50 transition-all cursor-default group/item">
          <div class="flex gap-4">
            <?php 
              $isDenied = stripos($notif['message'], 'Denied') !== false || stripos($notif['message'], 'Rejected') !== false;
              $statusColor = $isDenied ? 'red' : 'emerald';
              
              // Clean PHP logic: No citation brackets inside the code
              $icon = $isDenied ? 'fa-circle-xmark' : 'fa-envelope-open-text';
              
              $msgParts = explode('Reason:', $notif['message']);
              $mainMsg = trim($msgParts[0]);
              $reason = isset($msgParts[1]) ? trim($msgParts[1]) : null;
            ?>
            <div class="w-12 h-12 rounded-2xl bg-<?php echo $statusColor; ?>-50 flex items-center justify-center text-<?php echo $statusColor; ?>-500 shrink-0 shadow-sm border border-<?php echo $statusColor; ?>-100 group-hover/item:scale-110 transition-transform">
              <i class="fas <?php echo $icon; ?> text-lg"></i>
            </div>
            <div class="flex-1">
              <p class="text-[13px] font-bold text-slate-700 leading-snug mb-1">
                <?php echo htmlspecialchars($mainMsg); ?>
              </p>
              
              <?php if ($reason): ?>
                <div class="mt-2.5 p-3 bg-<?php echo $statusColor; ?>-50/50 border-l-4 border-<?php echo $statusColor; ?>-400 rounded-r-xl">
                  <p class="text-[9px] font-black text-<?php echo $statusColor; ?>-700 uppercase tracking-tighter mb-1">Reason Why.</p>
                  <p class="text-[11px] text-slate-600 italic font-semibold leading-relaxed">"<?php echo htmlspecialchars($reason); ?>"</p>
                </div>
              <?php endif; ?>

              <div class="flex items-center gap-2 mt-3 text-slate-400">
                <i class="far fa-clock text-[10px]"></i>
                <p class="text-[10px] font-black uppercase tracking-widest">
                  <?php echo date('M d • h:i A', strtotime($notif['created_at'])); ?>
                </p>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="p-10 text-center">
        <div class="w-16 h-16 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-4 text-slate-200">
           <i class="fas fa-bell-slash text-2xl"></i>
        </div>
        <p class="text-[10px] text-slate-400 font-black uppercase tracking-widest">No notifications yet</p>
      </div>
    <?php endif; ?>
  </div>
  <a href="#" class="block p-4 text-center text-[10px] font-black text-emerald-700 uppercase tracking-widest bg-emerald-50/50 hover:bg-emerald-100 transition-all border-t border-emerald-100/50">Mark all as read</a>
</div>
        </div>

        <div class="hidden sm:flex items-center gap-3 bg-emerald-50 px-4 py-2.5 rounded-full border border-emerald-200 shadow-sm">
          <div class="w-2 h-2 bg-emerald-500 rounded-full pulse-green"></div>
          <span class="text-[10px] font-black text-emerald-800 uppercase tracking-widest leading-none">System Synchronized</span>
        </div>
      </div>
    </nav>

    <main class="p-4 sm:p-8 flex-1">
      <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up">
        <div>
          <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3">
            <span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">Employee Workspace</span>
          </div>
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Work Schedule</h1>
        </div>

        <!-- TOGGLE BUTTONS - NOW FUNCTIONAL[cite: 3] -->
        <div class="flex items-center gap-3 bg-white p-2 rounded-2xl border border-slate-200 shadow-sm">
          <a href="employee_schedule.php?view=monthly" class="px-5 py-2.5 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all <?php echo ($view === 'monthly') ? 'bg-emerald-100 text-emerald-800 border border-emerald-200 shadow-sm' : 'text-slate-400 hover:text-emerald-700 hover:bg-slate-50'; ?>">Monthly</a>
          <a href="employee_schedule.php?view=weekly" class="px-5 py-2.5 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all <?php echo ($view === 'weekly') ? 'bg-emerald-100 text-emerald-800 border border-emerald-200 shadow-sm' : 'text-slate-400 hover:text-emerald-700 hover:bg-slate-50'; ?>">Weekly</a>
        </div>
      </header>

      <!-- STAT CARDS[cite: 3] -->
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
        <div class="bg-emerald-950 p-8 rounded-[2.5rem] shadow-2xl border-4 border-emerald-900 flex flex-col justify-between text-white relative overflow-hidden group hover:-translate-y-1 transition-all duration-300 fade-in-up delay-100">
          <div class="absolute -inset-10 bg-yellow-400/10 blur-[50px] rounded-full z-0 pointer-events-none"></div>
          <i class="fas fa-calendar-check absolute -right-4 -bottom-4 text-white/5 text-8xl group-hover:scale-110 transition-transform duration-500 z-0 rotate-12"></i>
          <div class="relative z-10 w-full mt-auto mb-auto">
            <p class="text-[9px] font-black text-emerald-400/80 uppercase tracking-[0.2em] mb-2">Total Duty (<?php echo ucfirst($view); ?>)</p>
            <p class="text-4xl font-extrabold text-[#fef3c7] tracking-tighter"><?php echo $total_duty; ?> <span class="text-xl text-emerald-400 font-bold tracking-tight">Days</span></p>
          </div>
        </div>

        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up delay-200 group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
          <div>
            <div class="w-14 h-14 bg-amber-50 text-amber-600 rounded-2xl flex items-center justify-center text-2xl mb-6 group-hover:scale-110 transition-transform">
              <i class="fas fa-coffee"></i>
            </div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Rest Days</p>
            <p class="text-3xl font-black text-slate-900 tracking-tight"><?php echo $rest_days; ?> <span class="text-lg text-slate-400">Days</span></p>
          </div>
        </div>

        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up delay-300 group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
          <div>
            <div class="w-14 h-14 bg-blue-50 text-blue-600 rounded-2xl flex items-center justify-center text-2xl mb-6 group-hover:scale-110 transition-transform">
              <i class="fas fa-moon"></i>
            </div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Night Diff</p>
            <p class="text-3xl font-black text-slate-900 tracking-tight">0 <span class="text-lg text-slate-400">hrs</span></p>
          </div>
        </div>

        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up delay-300 group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
          <div>
            <div class="w-14 h-14 bg-orange-50 text-orange-500 rounded-2xl flex items-center justify-center text-2xl mb-6 group-hover:scale-110 transition-transform">
              <i class="fas fa-bolt"></i>
            </div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">OT Hours</p>
            <p class="text-3xl font-black text-slate-900 tracking-tight">0 <span class="text-lg text-slate-400">hrs</span></p>
          </div>
        </div>
      </div>

      <!-- ROSTER TABLE[cite: 3] -->
      <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up delay-300">
        <div class="p-8 border-b border-slate-100 bg-emerald-50/50 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <h3 class="font-black text-2xl text-slate-900 tracking-tighter"><?php echo ($view === 'weekly') ? 'Weekly Roster' : date('F Y') . ' Roster'; ?></h3>
          <div class="text-right bg-white border border-slate-200 px-5 py-3 rounded-2xl shadow-sm">
            <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest block">Current Shift Status</span>
            <p class="text-xs font-black text-emerald-700 tracking-wider mt-0.5"><?php echo strtoupper($view); ?> ROSTER LOADED</p>
          </div>
        </div>

        <div class="overflow-auto max-h-[500px]">
          <table class="w-full text-left border-collapse relative">
            <thead class="sticky top-0 bg-white z-10 shadow-sm">
              <tr>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Day & Date</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Schedule</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Assignment</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Status</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (count($rosters) > 0): ?>
                <?php foreach ($rosters as $row): ?>
                  <tr class="<?php echo ($row['status'] == 'Off-Duty') ? 'rest-day-bg opacity-60' : 'hover:bg-slate-50'; ?> transition-colors group">
                    <td class="px-8 py-6">
                      <div class="flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl <?php echo ($row['status'] == 'Off-Duty') ? 'bg-slate-200 border-slate-300 text-slate-500' : 'bg-emerald-50 border-emerald-100 text-emerald-700'; ?> border flex flex-col items-center justify-center shadow-sm">
                          <span class="text-[9px] font-black uppercase leading-none mb-0.5 tracking-widest"><?php echo strtoupper(date('D', strtotime($row['schedule_date']))); ?></span>
                          <span class="text-sm font-black leading-none"><?php echo date('d', strtotime($row['schedule_date'])); ?></span>
                        </div>
                        <p class="font-black text-sm"><?php echo date('F d, Y', strtotime($row['schedule_date'])); ?></p>
                      </div>
                    </td>
                    <td class="px-8 py-6">
  <?php if($row['status'] != 'Off-Duty'): ?>
  <div class="flex items-center gap-3">
    <div class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse shadow-[0_0_8px_rgba(16,185,129,0.5)]"></div>
    <p class="text-sm font-black text-slate-800 tracking-tight">
      <?php 
        // Dynamically determine if it's Day or Night based on the start hour
        $startTime = date('H', strtotime(explode('-', $row['shift_time'])[0]));
        $prefix = ($startTime >= 18 || $startTime < 6) ? "Night Shift: " : "Day Shift: ";
        
        // If the database already contains the word "Shift", just echo the row
        if (stripos($row['shift_time'], 'Shift') !== false) {
            echo htmlspecialchars($row['shift_time']);
        } else {
            echo $prefix . htmlspecialchars($row['shift_time']);
        }
      ?>
    </p>
  </div>
  <?php else: ?>
    <p class="text-xs font-black text-slate-400 uppercase tracking-widest">-- No Schedule --</p>
  <?php endif; ?>
</td>
                    <td class="px-8 py-6">
                      <p class="text-sm font-bold <?php echo ($row['status'] == 'Off-Duty') ? 'text-slate-400' : 'text-slate-600'; ?>"><?php echo $row['station']; ?></p>
                    </td>
                    <td class="px-8 py-6 text-right">
                      <span class="px-3 py-1.5 <?php echo ($row['status'] == 'Off-Duty') ? 'bg-slate-200 text-slate-500 border-slate-300' : 'bg-emerald-100 text-emerald-800 border-emerald-200'; ?> rounded-lg text-[9px] font-black uppercase tracking-widest border">
                        <?php echo ($row['status'] == 'Off-Duty') ? 'Day Off' : $row['shift_type']; ?>
                      </span>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr><td colspan="4" class="px-8 py-10 text-center text-slate-400 font-bold">No schedules found.</td></tr>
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

    function toggleSidebar() {
      const sidebar = document.getElementById('sidebar');
      const overlay = document.getElementById('sidebar-overlay');
      sidebar.classList.toggle('closed'); overlay.classList.toggle('hidden');
    }

    function toggleNotifications(event) {
      event.stopPropagation();
      const dropdown = document.getElementById('notifDropdown');
      const badge = document.getElementById('notifBadge');
      dropdown.classList.toggle('hidden');
      if (!dropdown.classList.contains('hidden') && badge) {
        badge.classList.add('hidden');
      }
    }

    window.onclick = function(event) {
      const dropdown = document.getElementById('notifDropdown');
      if (!event.target.closest('.group') && dropdown && !dropdown.classList.contains('hidden')) {
        dropdown.classList.add('hidden');
      }
    }
  </script>
</body>
</html>