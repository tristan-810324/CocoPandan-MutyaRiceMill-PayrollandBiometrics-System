<?php
session_start();
require_once '../config/db.php';

// Security: If not logged in, kick back to login page
if (!isset($_SESSION['user_id'])) {
  header("Location: ../auth/login.php");
  exit();
}

/** * --- INTEGRATED APPROVAL LOGIC ---
 * Ang bahaging ito ang pumalit sa process_approval.php para mas mabilis ang system.
 */
if (isset($_GET['action']) && isset($_GET['id'])) {
    $target_id = intval($_GET['id']);
    $action = $_GET['action'];

    if ($action === 'approve') {
        /** * Gawing 'approved' ang status at '1' ang is_active para makapasok na ang user.
         * Ito ang magpapapasok sa kanila mula employee_pending patungong dashboard.
         */
        $stmt = $conn->prepare("UPDATE users SET status = 'approved', is_active = 1 WHERE id = ?");
        $stmt->bind_param("i", $target_id);
        $stmt->execute();
    } elseif ($action === 'decline') {
        // Burahin ang pending registration request kung hindi ito aprubado.
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND status = 'pending'");
        $stmt->bind_param("i", $target_id);
        $stmt->execute();
    }
    
    // Refresh the page to show updated list
    header("Location: hr_Approval.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// --- BACKEND: FETCH HR USER DATA (Consistency with Dashboard) ---
$stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$hr_data = $stmt->get_result()->fetch_assoc();

$display_name = $hr_data['username'] ?? 'HR Admin';
$display_role = $hr_data['role'] ?? 'HR Manager';

$hr_pfp_path = !empty($hr_data['profile_image'])
  ? "../assets/uploads/pfp/" . $hr_data['profile_image']
  : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . urlencode($display_name);

/** * --- BACKEND: FETCH PENDING ACCOUNTS ---
 * Kukunin natin lahat ng users na employee pero pending pa ang approval.
 */
$pending_users_sql = "SELECT id, username, email, created_at, profile_image FROM users WHERE role = 'employee' AND status = 'pending' ORDER BY created_at DESC";
$pending_users = $conn->query($pending_users_sql);

// Bilang ng mga naghihintay ng approval para sa stats card
$pending_count = $pending_users->num_rows;

?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Account Approval • Mutya Rice Mill</title>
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
      <a href="hr_dashboard.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-tachometer-alt w-5"></i> Dashboard</a>
      <a href="hr_employees.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-users w-5"></i> Employees</a>
      <a href="hr_Approval.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-user-check w-5"></i> Account Approval</a>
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
          <input type="text" placeholder="Search pending accounts..." class="w-full bg-slate-50 border border-slate-200 focus:border-emerald-500 rounded-2xl py-3 px-5 pl-12 text-xs font-bold text-slate-700 focus:outline-none transition-all focus:bg-white shadow-sm hover:border-emerald-300">
          <i class="fas fa-search absolute left-5 top-3.5 text-slate-400 text-xs group-focus-within:text-emerald-500 transition-colors"></i>
        </div>
      </div>
      <div class="flex items-center gap-6">
        <div class="flex items-center gap-3 bg-emerald-50 px-4 py-2.5 rounded-full border border-emerald-200 shadow-sm">
          <div class="w-2 h-2 bg-emerald-500 rounded-full pulse-green"></div>
          <span class="text-[10px] font-black text-emerald-800 uppercase tracking-widest leading-none">Security Center Active</span>
        </div>
      </div>
    </nav>

    <main class="p-8 flex-1">
      <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up">
        <div>
          <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3">
            <span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">Authorization Portal</span>
          </div>
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Account Approval</h1>
          <p class="text-slate-500 mt-3 font-medium text-sm italic">Authorize <span class="text-emerald-700 font-bold">New Employee Access</span> to the system</p>
        </div>
      </header>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex items-center gap-6 fade-in-up delay-100 group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
          <div class="w-16 h-16 bg-amber-50 text-amber-600 rounded-3xl flex items-center justify-center text-2xl group-hover:scale-110 transition-transform"><i class="fas fa-user-plus"></i></div>
          <div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Queue Overview</p>
            <p class="text-3xl font-black text-slate-900 tracking-tight"><?php echo $pending_count; ?></p>
            <p class="text-[10px] text-amber-600 font-bold uppercase tracking-widest mt-1">Pending Review</p>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up delay-300">
        <div class="p-8 border-b border-slate-100 bg-emerald-50/50">
          <h3 class="font-black text-2xl text-slate-900 tracking-tighter">New Registration Requests</h3>
        </div>
        <div class="overflow-auto max-h-[600px]">
          <table class="w-full text-left border-collapse relative">
            <thead class="sticky top-0 bg-white z-10 shadow-sm">
              <tr>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Employee Profile</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Email Address</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Request Date</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Verification Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if ($pending_users->num_rows > 0): ?>
                <?php while($row = $pending_users->fetch_assoc()): ?>
                  <tr class="hover:bg-slate-50 transition-colors group">
                    <td class="px-8 py-6">
                      <div class="flex items-center gap-4">
                        <?php 
                          $pfp = !empty($row['profile_image']) 
                            ? "../assets/uploads/pfp/" . htmlspecialchars($row['profile_image']) 
                            : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . urlencode($row['username']);
                        ?>
                        <img src="<?php echo $pfp; ?>" class="w-12 h-12 rounded-xl bg-slate-50 border border-slate-200 shadow-sm object-cover">
                        <div>
                            <p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($row['username']); ?></p>
                            <p class="text-[10px] text-emerald-600 font-bold uppercase tracking-wider italic">Role: Employee</p>
                        </div>
                      </div>
                    </td>
                    <td class="px-8 py-6 text-sm font-medium text-slate-600"><?php echo htmlspecialchars($row['email']); ?></td>
                    <td class="px-8 py-6 text-sm font-bold text-slate-400 italic"><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                    <td class="px-8 py-6 text-right">
                      <div class="flex justify-end gap-2">
                        <button onclick="approveAccount(<?php echo $row['id']; ?>)" class="px-4 py-2 bg-emerald-100 text-emerald-700 rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-emerald-600 hover:text-white transition-all shadow-sm border border-emerald-200">
                            <i class="fas fa-check mr-1"></i> Approve Account
                        </button>
                        <button onclick="declineAccount(<?php echo $row['id']; ?>)" class="px-4 py-2 bg-red-50 text-red-600 rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-red-600 hover:text-white transition-all shadow-sm border border-red-100">
                            <i class="fas fa-times mr-1"></i> Decline
                        </button>
                      </div>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="4" class="px-8 py-24 text-center">
                    <div class="flex flex-col items-center">
                        <div class="w-20 h-20 bg-slate-50 rounded-full flex items-center justify-center mb-4 text-slate-200">
                           <i class="fas fa-user-shield text-4xl"></i>
                        </div>
                        <p class="text-slate-400 font-bold text-sm tracking-tight">No employee registration requests found in the queue.</p>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </main>
  </div>

  <script>
    // Fade-in animation
    document.addEventListener("DOMContentLoaded", function() {
      const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => { if (entry.isIntersecting) entry.target.classList.add('show'); });
      }, { threshold: 0.1 });
      document.querySelectorAll('.fade-in-up').forEach((el) => observer.observe(el));
    });

    // Action Handlers pointing to this same file
    function approveAccount(userId) {
        if(confirm("Confirm account authorization for this employee?")) {
            window.location.href = `hr_Approval.php?action=approve&id=${userId}`;
        }
    }

    function declineAccount(userId) {
        if(confirm("Permanently reject and delete this registration request?")) {
            window.location.href = `hr_Approval.php?action=decline&id=${userId}`;
        }
    }
  </script>
</body>
</html>