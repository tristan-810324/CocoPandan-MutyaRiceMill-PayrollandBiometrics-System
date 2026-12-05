<?php
// Start session to access user data
session_start();

/** * Use '../' to go up one folder level from 'employee/' 
 * to reach the 'config/' folder.
 */
require_once '../config/db.php';

// Security: If not logged in, kick back to login page
if (!isset($_SESSION['user_id'])) {
  header("Location: ../auth/login.php");
  exit();
}

// Fetch user data for the dashboard dynamically from database
$user_id = $_SESSION['user_id'];

// --- DYNAMIC NOTIFICATIONS ---
$notif_stmt = $conn->prepare("SELECT message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$notif_stmt->bind_param("i", $user_id);
$notif_stmt->execute();
$notifications = $notif_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$unread_count_stmt = $conn->prepare("SELECT COUNT(*) as unread FROM notifications WHERE user_id = ? AND is_read = 0");
$unread_count_stmt->bind_param("i", $user_id);
$unread_count_stmt->execute();
$notif_count = $unread_count_stmt->get_result()->fetch_assoc()['unread'] ?? 0;

$stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_data = $stmt->get_result()->fetch_assoc();

$display_name = $user_data['username'] ?? 'User';
$display_role = $user_data['role'] ?? 'Operator';

$pfp_path = !empty($user_data['profile_image'])
  ? "../assets/uploads/pfp/" . $user_data['profile_image']
  : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . $display_name;

// --- BACKEND PROCESSING ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $leave_type = $_POST['leave_type'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $reason = $_POST['reason'];
    $attachment_name = null;

    // --- CONDITION: Ensure at least 1 day advance filing ---
    $today = date('Y-m-d');
    if ($start_date <= $today) {
        echo "<script>alert('Error: Leave requests must be filed at least 1 day in advance. Please select a future date.'); window.history.back();</script>";
        exit();
    }

    // Handle File Upload if exists
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == 0) {
        $target_dir = "../assets/uploads/leaves/";
        if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);
        
        $file_ext = pathinfo($_FILES["attachment"]["name"], PATHINFO_EXTENSION);
        $attachment_name = "leave_" . $user_id . "_" . time() . "." . $file_ext;
        move_uploaded_file($_FILES["attachment"]["tmp_name"], $target_dir . $attachment_name);
    }

    // Insert request into database
    $sql = "INSERT INTO leave_requests (user_id, leave_type, start_date, end_date, reason, attachment) VALUES (?, ?, ?, ?, ?, ?)";
    $stmt_insert = $conn->prepare($sql);
    $stmt_insert->bind_param("isssss", $user_id, $leave_type, $start_date, $end_date, $reason, $attachment_name);

    if ($stmt_insert->execute()) {
        echo "<script>alert('Leave request submitted successfully!'); window.location.href='employee_requestleave.php';</script>";
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Request Leave • Mutya Rice Mill</title>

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

    .bell-ring {
      animation: ring 4s .7s ease-in-out infinite;
      transform-origin: 50% 0%;
    }

    @keyframes ring {
      0%, 43%, 100% { transform: rotate(0); }
      1% { transform: rotate(30deg); }
      3% { transform: rotate(-28deg); }
      5% { transform: rotate(34deg); }
      7% { transform: rotate(-32deg); }
      9% { transform: rotate(30deg); }
    }

    #sidebar {
      transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), width 0.3s ease;
    }

    @media (max-width: 1023px) {
      #sidebar.closed { transform: translateX(-100%); }
    }
  </style>
</head>

<body class="bg-[#F8FAFC] text-slate-800 antialiased relative">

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
      <a href="employee_requestleave.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-file-signature w-5"></i> Request Leave</a>
      <a href="employee_schedule.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-alt w-5"></i> My Schedule</a>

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

  <div class="lg:ml-72 min-h-screen flex flex-col">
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
                        $icon = $isDenied ? 'fa-circle-xmark' : 'fa-envelope-open-text';
                        $msgParts = explode('Reason:', $notif['message']);
                        $mainMsg = trim($msgParts[0]);
                        $reason = isset($msgParts[1]) ? trim($msgParts[1]) : null;
                      ?>
                      <div class="w-12 h-12 rounded-2xl bg-<?php echo $statusColor; ?>-50 flex items-center justify-center text-<?php echo $statusColor; ?>-500 shrink-0 shadow-sm border border-<?php echo $statusColor; ?>-100 group-hover/item:scale-110 transition-transform">
                        <i class="fas <?php echo $icon; ?> text-lg"></i>
                      </div>
                      <div class="flex-1">
                        <p class="text-[13px] font-bold text-slate-700 leading-snug mb-1"><?php echo htmlspecialchars($mainMsg); ?></p>
                        <?php if ($reason): ?>
                          <div class="mt-2.5 p-3 bg-<?php echo $statusColor; ?>-50/50 border-l-4 border-<?php echo $statusColor; ?>-400 rounded-r-xl">
                            <p class="text-[9px] font-black text-<?php echo $statusColor; ?>-700 uppercase tracking-tighter mb-1">Reason Why.</p>
                            <p class="text-[11px] text-slate-600 italic font-semibold leading-relaxed">"<?php echo htmlspecialchars($reason); ?>"</p>
                          </div>
                        <?php endif; ?>
                        <div class="flex items-center gap-2 mt-3 text-slate-400">
                          <i class="far fa-clock text-[10px]"></i>
                          <p class="text-[10px] font-black uppercase tracking-widest"><?php echo date('M d • h:i A', strtotime($notif['created_at'])); ?></p>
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
          </div>
        </div>

        <div class="bg-white px-4 py-2 rounded-2xl border border-emerald-100 shadow-sm flex items-center gap-2">
          <i class="far fa-clock text-emerald-500 text-xs animate-pulse"></i>
          <span id="liveClock" class="font-black text-emerald-900 tabular-nums text-xs">00:00:00 AM</span>
        </div>
      </div>
    </nav>

    <main class="p-4 sm:p-8 flex-1">
      <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up">
        <div>
          <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3">
            <span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">Employee Workspace</span>
          </div>
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Request Leave</h1>
        </div>
      </header>

      <div class="grid grid-cols-1 xl:grid-cols-3 gap-8">
        <div class="xl:col-span-2">
          <div class="bg-white rounded-[2.5rem] p-8 sm:p-12 shadow-xl border border-slate-100 fade-in-up delay-100">
            <form action="employee_requestleave.php" method="POST" enctype="multipart/form-data" class="space-y-8">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                <div>
                  <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Type of Leave</label>
                  <div class="relative">
                    <select name="leave_type" required class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-3.5 rounded-2xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-500 appearance-none cursor-pointer">
                      <option value="" disabled selected>Select type...</option>
                      <option value="sick">Sick Leave</option>
                      <option value="vacation">Vacation Leave</option>
                      <option value="emergency">Emergency Leave</option>
                      <option value="maternity">Maternity/Paternity</option>
                    </select>
                    <i class="fas fa-chevron-down absolute right-5 top-1/2 translate-y-1 text-slate-400 text-xs pointer-events-none"></i>
                  </div>
                </div>

                <div>
                  <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Attachment (Optional)</label>
                  <input type="file" name="attachment" class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-3 rounded-2xl text-xs font-bold text-slate-500 file:mr-4 file:py-1 file:px-3 file:rounded-full file:border-0 file:text-[10px] file:font-black file:uppercase file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 focus:outline-none transition-colors shadow-sm hover:border-emerald-300 cursor-pointer">
                </div>

                <div>
                  <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Start Date</label>
                  <input type="date" name="start_date" required min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-3.5 rounded-2xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-500">
                </div>

                <div>
                  <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">End Date</label>
                  <input type="date" name="end_date" required class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-3.5 rounded-2xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-500">
                </div>
              </div>

              <div>
                <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Reason for Leave</label>
                <textarea name="reason" rows="5" required class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-3.5 rounded-2xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-500 resize-none" placeholder="Briefly describe the reason for your request..."></textarea>
              </div>

              <div class="flex flex-col sm:flex-row items-center gap-4 pt-4 border-t border-slate-100">
                <button type="submit" class="w-full sm:w-auto px-10 py-4 bg-emerald-900 text-white rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg hover:bg-emerald-950 active:scale-95 transition-all flex items-center justify-center gap-3">
                  <i class="fas fa-paper-plane text-xs"></i> Submit Request
                </button>
                <button type="reset" class="w-full sm:w-auto px-8 py-4 bg-slate-100 text-slate-500 rounded-2xl font-black text-[10px] uppercase tracking-widest hover:bg-slate-200 transition-all shadow-sm">Clear Form</button>
              </div>
            </form>
          </div>
        </div>

        <div class="space-y-6">
          <div class="bg-emerald-950 p-8 rounded-[2.5rem] shadow-2xl border-4 border-emerald-900 text-white relative fade-in-up delay-200">
            <h3 class="text-[10px] font-black text-emerald-400/80 uppercase tracking-[0.2em] mb-8">Leave Balance</h3>
            <div class="space-y-6">
              <div class="flex justify-between items-center border-b border-emerald-800/50 pb-4">
                <span class="text-xs font-bold text-slate-300">Sick Leave</span>
                <span class="text-xl font-black tracking-tight text-[#fef3c7]">5 Days</span>
              </div>
              <div class="flex justify-between items-center border-b border-emerald-800/50 pb-4">
                <span class="text-xs font-bold text-slate-300">Vacation Leave</span>
                <span class="text-xl font-black tracking-tight text-[#fef3c7]">12 Days</span>
              </div>
              <div class="flex justify-between items-center">
                <span class="text-xs font-bold text-slate-300">Emergency Leave</span>
                <span class="text-xl font-black tracking-tight text-[#fef3c7]">3 Days</span>
              </div>
            </div>
          </div>

          <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up delay-300 hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
            <div class="flex items-center gap-4 mb-5">
              <div class="w-10 h-10 bg-yellow-50 rounded-xl flex items-center justify-center text-yellow-600 shadow-sm border border-yellow-100">
                <i class="fas fa-lightbulb"></i>
              </div>
              <h3 class="font-black text-slate-900 text-sm tracking-tight uppercase">Filing Reminder</h3>
            </div>
            <p class="text-xs text-slate-500 leading-relaxed font-bold">
              All leave requests must be filed <span class="text-emerald-700 font-black">at least 1 day prior</span> to the start date. 
            </p>
          </div>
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
      sidebar.classList.toggle('closed');
      overlay.classList.toggle('hidden');
    }

    function toggleNotifications(event) {
      event.stopPropagation();
      const dropdown = document.getElementById('notifDropdown');
      const badge = document.getElementById('notifBadge');
      const mobileBadge = document.getElementById('mobileNotifBadge');
      dropdown.classList.toggle('hidden');
      if (!dropdown.classList.contains('hidden')) {
        if (badge) badge.classList.add('hidden');
        if (mobileBadge) mobileBadge.classList.add('hidden');
      }
    }

    window.onclick = function(event) {
      if (!event.target.closest('.group')) {
        const dropdown = document.getElementById('notifDropdown');
        if (dropdown) dropdown.classList.add('hidden');
      }
    }

    function updateClock() {
      const now = new Date();
      document.getElementById('liveClock').textContent = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
    }
    setInterval(updateClock, 1000);
    updateClock();
  </script>
</body>
</html>