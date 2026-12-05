<?php
session_start();
require_once '../config/db.php';

// Security: Redirect to login if session is not active[cite: 9]
if (!isset($_SESSION['user_id'])) {
  header("Location: ../auth/login.php");
  exit();
}

$user_id = $_SESSION['user_id'];

// --- PROFILE PICTURE UPLOAD HANDLER ---[cite: 9]
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pfp'])) {
  $target_dir = "../assets/uploads/pfp/";

  if (!file_exists($target_dir)) {
    mkdir($target_dir, 0777, true);
  }

  $file_extension = pathinfo($_FILES["pfp"]["name"], PATHINFO_EXTENSION);
  $new_filename = "user_" . $user_id . "_" . time() . "." . $file_extension;
  $target_file = $target_dir . $new_filename;

  $allowed_types = ['jpg', 'jpeg', 'png', 'svg'];
  if (in_array(strtolower($file_extension), $allowed_types)) {
    if (move_uploaded_file($_FILES["pfp"]["tmp_name"], $target_file)) {
      $stmt = $conn->prepare("UPDATE users SET profile_image = ? WHERE id = ?");
      $stmt->bind_param("si", $new_filename, $user_id);
      $stmt->execute();

      echo json_encode(['status' => 'success', 'path' => $new_filename]);
      exit; 
    }
  }
}

// --- DYNAMIC NOTIFICATIONS (Updated to use notifications table and modern design) ---[cite: 3, 9]
// Fetch the 5 most recent notifications for the logged-in user[cite: 3]
$notif_stmt = $conn->prepare("SELECT message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$notif_stmt->bind_param("i", $user_id);
$notif_stmt->execute();
$notifications = $notif_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Count unread notifications[cite: 3]
$unread_count_stmt = $conn->prepare("SELECT COUNT(*) as unread FROM notifications WHERE user_id = ? AND is_read = 0");
$unread_count_stmt->bind_param("i", $user_id);
$unread_count_stmt->execute();
$notif_count = $unread_count_stmt->get_result()->fetch_assoc()['unread'] ?? 0;

// Fetch current user data from database[cite: 9]
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Dynamic variables based on logged-in user[cite: 9]
$display_name = $user['username'] ?? 'User';
$display_role = $user['role'] ?? 'Employee';

// Determine Profile Picture Path[cite: 9]
$pfp_path = !empty($user['profile_image'])
  ? "../assets/uploads/pfp/" . $user['profile_image']
  : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . $display_name;
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Profile Settings • Mutya Rice Mill</title>

  <link rel="icon" type=" image/png" href="../assets/uploads/pfp/Official%20Logo.png">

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

  <!-- MOBILE NAV[cite: 9] -->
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

  <!-- SIDEBAR[cite: 9] -->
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
      <a href="employee_schedule.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-alt w-5"></i> My Schedule</a>

      <div class="pt-6 pb-2 px-6 border-t border-emerald-800/50 mt-4">
        <p class="text-[10px] uppercase tracking-[0.2em] text-emerald-400/50 font-black">Account</p>
      </div>
      <a href="employee_profile.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-user-gear w-5"></i> Profile Settings</a>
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

  <!-- MAIN CONTENT[cite: 9] -->
  <div class="lg:ml-72 min-h-screen flex flex-col">
    <!-- TOP NAVIGATION[cite: 9] -->
    <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
      <div class="flex items-center gap-4"></div>
      <div class="flex items-center gap-6">
        <div class="hidden sm:flex items-center gap-3 bg-emerald-50 px-4 py-2.5 rounded-full border border-emerald-200 shadow-sm">
          <div class="w-2 h-2 bg-emerald-500 rounded-full pulse-green"></div>
          <span class="text-[10px] font-black text-emerald-800 uppercase tracking-widest leading-none">System Synchronized</span>
        </div>

        <!-- Notifications with Enhanced Design[cite: 3, 9] -->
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
      </div>
    </nav>

    <main class="p-4 sm:p-8 flex-1">
      <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up">
        <div>
          <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3">
            <span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">Employee Workspace</span>
          </div>
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Account Settings</h1>
        </div>
      </header>

      <div class="max-w-4xl space-y-8">
        <div class="bg-white rounded-[2.5rem] p-8 shadow-lg border border-slate-100 fade-in-up delay-100 relative overflow-hidden group">
          <div class="absolute -top-10 -right-10 opacity-[0.03] transition-all duration-700 scale-150 pointer-events-none">
            <i class="fas fa-user-circle text-[12rem] text-emerald-900"></i>
          </div>
          <div class="flex flex-col md:flex-row items-center gap-8 relative z-10">
            <div class="relative cursor-pointer group/avatar" onclick="document.getElementById('pfpUpload').click()">
              <img id="pfpLarge" src="<?php echo $pfp_path; ?>" class="w-32 h-32 rounded-[2rem] object-cover bg-emerald-50 border border-slate-200 shadow-md group-hover/avatar:shadow-xl transition-all">
              <div class="absolute inset-0 bg-emerald-950/60 rounded-[2rem] flex items-center justify-center opacity-0 group-hover/avatar:opacity-100 transition-opacity backdrop-blur-[2px]">
                <i class="fas fa-camera text-white text-2xl drop-shadow-md"></i>
              </div>
              <input type="file" class="hidden" id="pfpUpload" accept="image/*" onchange="uploadProfilePicture(this)">
            </div>
            <div class="text-center md:text-left">
              <h2 class="text-3xl font-black text-slate-900 tracking-tight"><?php echo htmlspecialchars($display_name); ?></h2>
              <p class="text-emerald-600 font-bold uppercase tracking-widest text-xs mt-1"><?php echo htmlspecialchars($display_role); ?></p>
              <div class="mt-5 flex flex-wrap justify-center md:justify-start gap-3">
                <span class="px-4 py-2 bg-emerald-50 text-emerald-700 border border-emerald-100 rounded-xl text-[10px] font-black uppercase tracking-widest">Employee ID: #<?php echo htmlspecialchars($user['id']); ?></span>
                <span class="px-4 py-2 bg-blue-50 text-blue-700 border border-blue-100 rounded-xl text-[10px] font-black uppercase tracking-widest">Active Status</span>
              </div>
            </div>
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
          <div class="bg-white rounded-[2.5rem] p-8 shadow-lg border border-slate-100 fade-in-up delay-200">
            <h3 class="text-lg font-black text-slate-900 mb-6 flex items-center gap-3 tracking-tighter">
              <div class="w-10 h-10 bg-emerald-50 text-emerald-600 rounded-xl flex items-center justify-center"><i class="fas fa-id-card text-sm"></i></div> Personal Information
            </h3>
            <form class="space-y-5" method="POST">
              <div>
                <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Username</label>
                <input type="text" name="username" value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>" class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-3.5 rounded-2xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-500 transition-colors">
              </div>
              <div>
                <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Email Address</label>
                <input type="email" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-3.5 rounded-2xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-500 transition-colors">
              </div>
              <button type="submit" name="update_profile" class="w-full py-4 bg-emerald-900 border border-emerald-800 text-white rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg hover:bg-emerald-950 transition-all mt-2">Save Profile Changes</button>
            </form>
          </div>

          <div class="bg-white rounded-[2.5rem] p-8 shadow-lg border border-slate-100 fade-in-up delay-300">
            <h3 class="text-lg font-black text-slate-900 mb-6 flex items-center gap-3 tracking-tighter">
              <div class="w-10 h-10 bg-yellow-50 text-yellow-600 rounded-xl flex items-center justify-center"><i class="fas fa-shield-halved text-sm"></i></div> Security & Password
            </h3>
            <form class="space-y-5" method="POST">
              <div>
                <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">New Password</label>
                <input type="password" name="new_password" placeholder="••••••••" class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-3.5 rounded-2xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-500 transition-colors">
              </div>
              <div>
                <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Confirm New Password</label>
                <input type="password" name="confirm_password" placeholder="••••••••" class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-3.5 rounded-2xl text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-500 transition-colors">
              </div>
              <button type="submit" name="update_password" class="w-full py-4 bg-yellow-400 border border-yellow-200 text-emerald-950 rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg hover:bg-yellow-300 transition-all mt-2">Update Password</button>
            </form>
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
      sidebar.classList.toggle('hidden');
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
      const dropdown = document.getElementById('notifDropdown');
      if (!event.target.closest('.group') && dropdown && !dropdown.classList.contains('hidden')) {
        dropdown.classList.add('hidden');
      }
    }

    function uploadProfilePicture(input) {
      if (input.files && input.files[0]) {
        const formData = new FormData();
        formData.append('pfp', input.files[0]);
        const reader = new FileReader();
        reader.onload = e => {
          document.getElementById('pfpLarge').src = e.target.result;
          if (document.getElementById('sidebarPfp')) document.getElementById('sidebarPfp').src = e.target.result;
        };
        reader.readAsDataURL(input.files[0]);
        fetch('employee_profile.php', { method: 'POST', body: formData })
          .then(response => response.json())
          .then(data => { if (data.status === 'success') console.log('Updated!'); })
          .catch(error => console.error('Error:', error));
      }
    }
  </script>
</body>
</html>