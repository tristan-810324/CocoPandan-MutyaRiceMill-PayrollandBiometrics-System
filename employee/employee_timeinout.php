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
$today = date('Y-m-d');

// --- REMOVED MANUAL PUNCH LOGIC FOR SECURITY ---
// Employees can no longer trigger punch_in, lunch_out, lunch_in, or punch_out via this page.

// Fetch today's record to update the UI timestamps
$today_stmt = $conn->prepare("SELECT time_in, lunch_out, lunch_in, time_out FROM attendance WHERE user_id = ? AND log_date = ?");
$today_stmt->bind_param("is", $user_id, $today);
$today_stmt->execute();
$attendance_today = $today_stmt->get_result()->fetch_assoc();

$is_clocked_in = !empty($attendance_today['time_in']) && empty($attendance_today['time_out']);
$on_lunch = !empty($attendance_today['lunch_out']) && empty($attendance_today['lunch_in']);
$is_finished = !empty($attendance_today['time_out']);

// Fetch user profile data
$stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_data = $stmt->get_result()->fetch_assoc();
$display_name = $user_data['username'] ?? 'User';
$display_role = $user_data['role'] ?? 'Operator';
$pfp_path = !empty($user_data['profile_image']) ? "../assets/uploads/pfp/" . $user_data['profile_image'] : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . $display_name;

// --- NOTIFICATIONS ---
$notif_stmt = $conn->prepare("SELECT message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$notif_stmt->bind_param("i", $user_id);
$notif_stmt->execute();
$notifications = $notif_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$unread_count_stmt = $conn->prepare("SELECT COUNT(*) as unread FROM notifications WHERE user_id = ? AND is_read = 0");
$unread_count_stmt->bind_param("i", $user_id);
$unread_count_stmt->execute();
$notif_count = $unread_count_stmt->get_result()->fetch_assoc()['unread'] ?? 0;
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Biometric Monitoring • Mutya Rice Mill</title>
  <link rel="icon" type="image/png" href="../assets/uploads/pfp/Official%20Logo.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
    :root { --emerald-900: #166534; --emerald-800: #175529; }
    body { font-family: 'Plus Jakarta Sans', sans-serif; -webkit-font-smoothing: antialiased; overflow-x: hidden; }
    .fade-in-up { opacity: 0; transform: translateY(30px); transition: opacity 0.8s ease-out, transform 0.8s ease-out; }
    .fade-in-up.show { opacity: 1; transform: translateY(0); }
    ::-webkit-scrollbar { width: 6px; }
    ::-webkit-scrollbar-thumb { background: #166534; border-radius: 10px; }
    .status-pulse { animation: pulse-ring 2s cubic-bezier(0.4, 0, 0.6, 1) infinite; }
    @keyframes pulse-ring { 0%, 100% { opacity: 1; } 50% { opacity: .5; } }
    #sidebar { transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), width 0.3s ease; }
    @media (max-width: 1023px) { #sidebar.closed { transform: translateX(-100%); } }
  </style>
</head>

<body class="bg-[#F8FAFC] text-slate-800 antialiased relative">

  <div class="lg:hidden flex items-center justify-between p-4 bg-emerald-950 text-white sticky top-0 z-[60] shadow-lg border-b border-emerald-900/50">
    <div class="flex items-center gap-3">
      <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-2xl shadow-lg text-emerald-950">🌾</div>
      <h1 class="text-lg font-bold">Mutya</h1>
    </div>
    <div class="flex items-center gap-2">
      <button onclick="toggleNotifications(event)" class="relative w-10 h-10 flex items-center justify-center rounded-xl bg-white/10">
        <i class="fas fa-bell"></i>
        <?php if ($notif_count > 0): ?><span class="absolute top-2.5 right-2.5 w-2 h-2 bg-red-500 rounded-full border-2 border-emerald-900"></span><?php endif; ?>
      </button>
      <button onclick="toggleSidebar()" class="w-10 h-10 flex items-center justify-center rounded-xl bg-white/10"><i class="fas fa-bars"></i></button>
    </div>
  </div>

  <aside id="sidebar" class="fixed inset-y-0 left-0 w-72 bg-emerald-950 text-white flex flex-col shadow-2xl z-50 border-r border-emerald-900/50 closed lg:flex lg:translate-x-0">
    <div class="px-6 py-10 flex flex-col items-center justify-center border-b border-emerald-800/50 text-center">
      <img src="../assets/uploads/pfp/Official%20Logo.png" alt="Mutya Logo" class="w-32 h-32 object-contain mb-5">
      <span class="text-yellow-400 text-[9px] uppercase font-black tracking-[0.3em] bg-emerald-900/80 px-4 py-2 rounded-full border border-yellow-400/20">Employee Portal</span>
    </div>

    <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
      <div class="pb-2 px-6"><p class="text-[10px] uppercase tracking-[0.2em] text-emerald-400/50 font-black">Main Menu</p></div>
      <a href="employee_dashboard.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-th-large w-5"></i> Dashboard</a>
      <a href="employee_timeinout.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-fingerprint w-5"></i> Biometric Status</a>
      <a href="employee_attendance.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-check w-5"></i> My Attendance</a>
      <a href="employee_payslip.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-wallet w-5"></i> My Payslip</a>
      <a href="employee_requestleave.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-file-signature w-5"></i> Request Leave</a>
      <a href="employee_schedule.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-alt w-5"></i> My Schedule</a>
      <div class="pt-6 pb-2 px-6 border-t border-emerald-800/50 mt-4"><p class="text-[10px] uppercase tracking-[0.2em] text-emerald-400/50 font-black">Account</p></div>
      <a href="employee_profile.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-user-gear w-5"></i> Profile Settings</a>
    </nav>

    <div class="p-6 mt-auto border-t border-emerald-800/50">
      <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 cursor-pointer" onclick="window.location.href='employee_profile.php'">
        <img src="<?php echo htmlspecialchars($pfp_path); ?>" class="w-10 h-10 rounded-xl object-cover">
        <div class="flex-1 overflow-hidden"><p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($display_name); ?></p><p class="text-[9px] text-yellow-400 font-bold uppercase"><?php echo htmlspecialchars($display_role); ?></p></div>
      </div>
      <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all flex items-center justify-center gap-2 border border-emerald-800/50 uppercase tracking-widest">
        <i class="fas fa-sign-out-alt"></i> <span>Log Out</span>
      </a>
    </div>
  </aside>

  <div id="sidebar-overlay" onclick="toggleSidebar()" class="fixed inset-0 bg-black/50 z-40 hidden lg:hidden backdrop-blur-sm"></div>

  <div class="lg:ml-72 min-h-screen flex flex-col">
    <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
      <div class="flex items-center gap-4"></div>
      <div class="flex items-center gap-6">
        <div class="relative group">
          <button onclick="toggleNotifications(event)" class="w-10 h-10 bg-emerald-100 border border-emerald-200 rounded-xl flex items-center justify-center text-emerald-800 hover:bg-yellow-400 transition-colors relative shadow-sm">
            <i class="fas fa-bell text-sm"></i>
            <?php if ($notif_count > 0): ?><span class="absolute -top-1 -right-1 w-3 h-3 bg-red-500 border-2 border-white rounded-full"></span><?php endif; ?>
          </button>
          
          <div id="notifDropdown" class="hidden absolute right-0 mt-4 w-80 bg-white rounded-[2rem] shadow-2xl border border-emerald-50 z-[100] overflow-hidden">
            <div class="p-5 border-b border-emerald-50 bg-emerald-50/30 flex justify-between items-center"><h4 class="font-black text-emerald-900 text-[11px] uppercase tracking-widest">Recent Activity</h4></div>
            <div class="max-h-[400px] overflow-y-auto">
              <?php if (count($notifications) > 0): foreach ($notifications as $notif): ?>
                <div class="p-5 border-b border-slate-50 hover:bg-slate-50/50 transition-all">
                  <p class="text-[13px] font-bold text-slate-700 leading-snug"><?php echo htmlspecialchars($notif['message']); ?></p>
                  <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mt-2"><?php echo date('M d • h:i A', strtotime($notif['created_at'])); ?></p>
                </div>
              <?php endforeach; else: ?>
                <div class="p-10 text-center"><p class="text-[10px] text-slate-400 font-black uppercase tracking-widest">No notifications yet</p></div>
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
            <span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">Biometric Live Feed</span>
          </div>
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter">Monitoring Status</h1>
        </div>
      </header>

      <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
        <div class="lg:col-span-8">
          <div class="bg-emerald-950 rounded-[2.5rem] p-8 sm:p-12 text-white relative overflow-hidden shadow-2xl border-4 border-emerald-900 fade-in-up delay-100">
            <div class="relative z-10 flex flex-col md:flex-row items-center gap-10">
              <div class="relative">
                <div class="w-32 h-32 sm:w-40 sm:h-40 bg-white/5 rounded-[2rem] flex items-center justify-center border border-white/10 shadow-lg backdrop-blur-md">
                  <i class="fas fa-fingerprint text-5xl sm:text-6xl <?php echo $is_clocked_in ? 'text-emerald-400 status-pulse' : 'text-yellow-400'; ?> <?php echo $on_lunch ? 'text-blue-400' : ''; ?>"></i>
                </div>
                <?php if ($is_clocked_in): ?><div class="absolute -bottom-2 -right-2 w-10 h-10 bg-emerald-500 rounded-xl border border-emerald-400 flex items-center justify-center"><i class="fas fa-check text-xs"></i></div><?php endif; ?>
              </div>

              <div class="text-center md:text-left flex-1">
                <span class="px-4 py-1.5 bg-white/10 text-white/80 border border-white/10 rounded-xl text-[10px] font-black uppercase tracking-widest shadow-sm">
                  <?php echo $on_lunch ? 'Lunch Break' : ($is_clocked_in ? 'Shift in Progress' : ($is_finished ? 'Shift Completed' : 'Offline / Waiting')); ?>
                </span>
                <h2 class="text-3xl sm:text-4xl font-extrabold mt-4 tracking-tighter text-[#fef3c7] italic">
                  <?php echo $on_lunch ? 'On Break' : ($is_clocked_in ? 'Currently Clocked In' : ($is_finished ? 'Shift Ended' : 'No Active Logs Found')); ?>
                </h2>
                
                <div class="grid grid-cols-2 gap-6 mt-8 text-left">
                  <div>
                    <p class="text-[9px] font-black text-emerald-400/80 uppercase tracking-[0.2em]">Punch In Time</p>
                    <p class="text-xl sm:text-2xl font-bold mt-1 tracking-tight"><?php echo !empty($attendance_today['time_in']) ? date('h:i:s A', strtotime($attendance_today['time_in'])) : '--:--:-- --'; ?></p>
                  </div>
                  <div>
                    <p class="text-[9px] font-black text-emerald-400/80 uppercase tracking-[0.2em]">Punch Out Time</p>
                    <p class="text-xl sm:text-2xl font-bold mt-1 tracking-tight"><?php echo !empty($attendance_today['time_out']) ? date('h:i:s A', strtotime($attendance_today['time_out'])) : ($is_clocked_in ? 'Active' : '--:--:-- --'); ?></p>
                  </div>
                </div>

                <div class="mt-8 flex items-center gap-3 bg-white/5 border border-white/10 p-4 rounded-2xl backdrop-blur-md">
                    <i class="fas fa-circle-info text-yellow-400 text-sm"></i>
                    <p class="text-[10px] font-bold text-white/60 leading-relaxed">Status is updated in real-time via biometric terminals. Please contact HR for manual adjustments.</p>
                </div>
              </div>
            </div>
          </div>

          <div class="mt-8 bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up delay-200">
            <div class="px-8 py-6 border-b border-slate-100 bg-emerald-50/50 flex items-center justify-between"><h3 class="font-black text-slate-900 tracking-tighter text-xl">Verification History</h3></div>
            <div class="overflow-x-auto">
              <table class="w-full text-left border-collapse">
                <tbody class="divide-y divide-slate-100">
                  <?php if ($attendance_today): ?>
                  <tr class="hover:bg-slate-50 transition-colors">
                    <td class="px-8 py-5">
                      <div class="flex items-center gap-4">
                        <div class="w-12 h-12 bg-emerald-50 rounded-xl flex items-center justify-center text-emerald-600 border border-emerald-100"><i class="fas fa-check-double text-lg"></i></div>
                        <div>
                          <p class="font-black text-slate-900 text-sm">Authorized Punch Detected</p>
                          <p class="text-[9px] text-slate-400 font-bold uppercase tracking-widest mt-0.5">Biometric ID: 00<?php echo $user_id; ?></p>
                        </div>
                      </div>
                    </td>
                    <td class="px-8 py-5 text-right">
                      <p class="text-slate-900 font-black tracking-tight text-sm">Today, <?php echo !empty($attendance_today['time_in']) ? date('h:i A', strtotime($attendance_today['time_in'])) : '---'; ?></p>
                    </td>
                  </tr>
                  <?php else: ?>
                    <tr><td class="px-8 py-10 text-center text-[10px] font-black text-slate-400 uppercase tracking-widest">No biometric activity logged for today</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="lg:col-span-4 space-y-6">
          <div class="bg-white rounded-[2.5rem] p-8 shadow-xl border border-slate-100 fade-in-up delay-300">
            <h3 class="text-slate-400 font-black text-[10px] uppercase tracking-[0.2em] mb-6">Device Guidelines</h3>
            <div class="space-y-6">
              <div class="flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-orange-50 text-orange-600 flex-shrink-0 flex items-center justify-center"><i class="fas fa-hand-sparkles text-sm"></i></div>
                <p class="text-xs font-bold text-slate-600 leading-relaxed pt-1">Ensure your finger is clean and dry before scanning.</p>
              </div>
              <div class="flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-red-50 text-red-600 flex-shrink-0 flex items-center justify-center"><i class="fas fa-shield-halved text-sm"></i></div>
                <p class="text-xs font-bold text-slate-600 leading-relaxed pt-1">Proxy punching is strictly prohibited.</p>
              </div>
            </div>
          </div>
          <div class="bg-white rounded-[2.5rem] p-8 shadow-xl border border-slate-100 border-t-4 border-t-emerald-500 fade-in-up delay-300">
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-2">Assigned Shift</p>
            <p class="text-2xl font-black text-emerald-900 leading-tight tracking-tighter italic">08:00 AM - 05:00 PM</p>
            <div class="mt-6 flex items-center justify-between"><span class="text-[10px] font-bold text-emerald-600 uppercase tracking-widest bg-emerald-50 border border-emerald-100 px-3 py-1.5 rounded-xl shadow-sm">8 Hours Total</span><i class="fas fa-mug-hot text-slate-300 text-lg"></i></div>
          </div>
        </div>
      </div>
    </main>
  </div>

  <script>
    function toggleSidebar() { document.getElementById('sidebar').classList.toggle('closed'); document.getElementById('sidebar-overlay').classList.toggle('hidden'); }
    function toggleNotifications(event) { event.stopPropagation(); document.getElementById('notifDropdown').classList.toggle('hidden'); }
    window.onclick = function(event) { if (!event.target.closest('.group') && !document.getElementById('notifDropdown').classList.contains('hidden')) { document.getElementById('notifDropdown').classList.add('hidden'); } }
    function updateClock() { const now = new Date(); document.getElementById('liveClock').textContent = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true }); }
    setInterval(updateClock, 1000); updateClock();
    document.addEventListener("DOMContentLoaded", function() { const observer = new IntersectionObserver((entries) => { entries.forEach((entry) => { if (entry.isIntersecting) entry.target.classList.add('show'); }); }, { threshold: 0.1 }); document.querySelectorAll('.fade-in-up').forEach((el) => observer.observe(el)); });
  </script>
</body>
</html>