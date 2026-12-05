<?php
// 1. Start session and include database connection
session_start();
require_once('../config/db.php');

// Security: Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

// 2. BACKEND LOGIC: MASTER EXPORT (CSV)
if (isset($_GET['action']) && $_GET['action'] === 'export_all') {
    $filename = "Mutya_System_Report_" . date('Y-m-d') . ".csv";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    // Headers updated to match the database structure[cite: 1, 2]
    fputcsv($output, array('Log ID', 'User/Admin', 'Activity Message', 'Timestamp', 'Status'));

    // Join with users to see who triggered the notification[cite: 2]
    $export_query = "SELECT n.id, u.username, n.message, n.created_at 
                     FROM notifications n 
                     JOIN users u ON n.user_id = u.id 
                     ORDER BY n.created_at DESC";
    $export_res = mysqli_query($conn, $export_query);
    
    while ($row = mysqli_fetch_assoc($export_res)) {
        fputcsv($output, array($row['id'], $row['username'], $row['message'], $row['created_at'], 'SECURE'));
    }
    fclose($output);
    exit();
}

// 3. BACKEND LOGIC: LIVE FEED FILTERING[cite: 1]
$filter_module = $_GET['module'] ?? 'All';
$filter_admin = $_GET['admin'] ?? 'All';

$where_clauses = [];

// Filter by Module Keywords[cite: 1]
if ($filter_module !== 'All') {
    if ($filter_module === 'Payroll') $where_clauses[] = "n.message LIKE '%Payroll%'";
    if ($filter_module === 'Leave') $where_clauses[] = "(n.message LIKE '%Leave%' OR n.message LIKE '%Vacation%' OR n.message LIKE '%Sick%')";
    if ($filter_module === 'Employees') $where_clauses[] = "(n.message LIKE '%Account%' OR n.message LIKE '%Staff%' OR n.message LIKE '%user%')";
}

// Filter by Admin Username[cite: 2]
if ($filter_admin !== 'All') {
    $safe_admin = mysqli_real_escape_string($conn, $filter_admin);
    $where_clauses[] = "u.username = '$safe_admin'";
}

$query_str = "SELECT n.message, n.created_at, u.username 
              FROM notifications n 
              JOIN users u ON n.user_id = u.id";

if (!empty($where_clauses)) {
    $query_str .= " WHERE " . implode(' AND ', $where_clauses);
}

$query_str .= " ORDER BY n.created_at DESC LIMIT 15";
$audit_results = mysqli_query($conn, $query_str);

// 4. DATA FETCHING: STAT SUMMARIES[cite: 1, 2]
$total_actions = mysqli_query($conn, "SELECT COUNT(*) as total FROM notifications")->fetch_assoc()['total'] ?? 0;
$payroll_logs = mysqli_query($conn, "SELECT COUNT(*) as total FROM notifications WHERE message LIKE '%Payroll%'")->fetch_assoc()['total'] ?? 0;
$pending_leave = mysqli_query($conn, "SELECT COUNT(*) as total FROM leave_requests WHERE status = 'pending'")->fetch_assoc()['total'] ?? 0;
?>
<!DOCTYPE html>
<html lang="fil" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>System Reports • Mutya Rice Mill</title>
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

  <!-- SIDEBAR -->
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
      <a href="admin_attendance.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-fingerprint w-5"></i> Attendance</a>
      <a href="admin_payroll.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calculator w-5"></i> Payroll</a>
      <a href="admin_reports.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-chart-bar w-5"></i> Reports</a>
      <a href="admin_schedule.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-alt w-5"></i> Shift Schedule</a>
      <a href="admin_leave_requests.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-door-open w-5"></i> Leave Requests</a>
    </nav>

    <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
      <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md">
        <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-emerald-950 font-bold text-xl shadow-inner"><i class="fas fa-user-shield text-sm"></i></div>
        <div class="flex-1 overflow-hidden">
          <p class="font-black text-xs text-white truncate">Alex Polintan</p>
          <p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest">Administrator</p>
        </div>
      </div>
      <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all flex items-center justify-center gap-2 border border-emerald-800/50 uppercase tracking-widest"><i class="fas fa-sign-out-alt"></i> <span>Log Out</span></a>
    </div>
  </aside>

  <!-- MAIN CONTENT -->
  <div class="lg:ml-72 min-h-screen flex flex-col">
    <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
      <div class="flex items-center gap-4">
        <div class="relative w-80 hidden md:block group">
          <input type="text" placeholder="Search system reports..." class="w-full bg-slate-50 border border-slate-200 focus:border-emerald-500 rounded-2xl py-3 px-5 pl-12 text-xs font-bold text-slate-700 focus:outline-none transition-all focus:bg-white shadow-sm hover:border-emerald-300">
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
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Reports</h1>
        </div>
        <div class="flex gap-3">
          <a href="admin_reports.php?action=export_all" class="bg-yellow-400 text-emerald-950 px-6 py-3.5 rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg hover:bg-yellow-300 transition-all flex items-center gap-2 hover:-translate-y-0.5 border border-yellow-200">
            <i class="fas fa-print text-sm"></i> Master Export
          </a>
        </div>
      </header>

      <!-- STAT CARDS[cite: 1, 2] -->
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
        <!-- Operations Card -->
        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between group">
          <div>
            <div class="w-14 h-14 bg-emerald-50 text-emerald-600 rounded-2xl flex items-center justify-center text-2xl mb-6"><i class="fas fa-chart-line"></i></div>
            <h3 class="font-black text-emerald-950 uppercase tracking-tighter text-lg mb-2"><?php echo $total_actions; ?> Actions</h3>
          </div>
          <button class="w-full py-3 bg-slate-50 text-emerald-800 rounded-2xl font-black text-[9px] uppercase tracking-[0.2em] border border-slate-200">View Analytics</button>
        </div>

        <!-- Financial Audit Card (Highlighted Green) -->
        <div class="bg-emerald-950 p-8 rounded-[2.5rem] shadow-2xl border-4 border-emerald-900 flex flex-col justify-between text-white relative overflow-hidden group">
          <div class="absolute -inset-10 bg-yellow-400/10 blur-[50px] rounded-full z-0 pointer-events-none"></div>
          <div class="relative z-10">
            <div class="w-14 h-14 bg-white/10 rounded-2xl flex items-center justify-center text-yellow-400 text-2xl mb-6 border border-white/5"><i class="fas fa-shield-halved"></i></div>
            <h3 class="font-black uppercase tracking-tighter text-lg mb-2 text-[#fef3c7]"><?php echo $payroll_logs; ?> Payroll Logs</h3>
          </div>
          <button class="relative z-10 w-full py-3 bg-yellow-400 text-emerald-950 rounded-2xl font-black text-[9px] uppercase tracking-[0.2em] shadow-lg border border-yellow-200">Export Audit</button>
        </div>

        <!-- Access Logs Card -->
        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between group">
          <div>
            <div class="w-14 h-14 bg-emerald-50 text-emerald-600 rounded-2xl flex items-center justify-center text-2xl mb-6"><i class="fas fa-user-lock"></i></div>
            <h3 class="font-black text-emerald-950 uppercase tracking-tighter text-lg mb-2">Access Logs</h3>
          </div>
          <button class="w-full py-3 bg-slate-50 text-emerald-800 rounded-2xl font-black text-[9px] uppercase tracking-[0.2em] border border-slate-200">Review Logs</button>
        </div>

        <!-- Pending Leave Card -->
        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between group">
          <div>
            <div class="w-14 h-14 bg-emerald-50 text-emerald-600 rounded-2xl flex items-center justify-center text-2xl mb-6"><i class="fas fa-calendar-check"></i></div>
            <h3 class="font-black text-emerald-950 uppercase tracking-tighter text-lg mb-2"><?php echo $pending_leave; ?> Pending</h3>
          </div>
          <button class="w-full py-3 bg-slate-50 text-emerald-800 rounded-2xl font-black text-[9px] uppercase tracking-[0.2em] border border-slate-200">Full Analysis</button>
        </div>
      </div>

      <!-- AUDIT TRAIL TABLE[cite: 1, 2] -->
      <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up show">
        <form method="GET" class="p-8 border-b border-slate-100 bg-emerald-50/50 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <h3 class="font-black text-2xl text-slate-900 tracking-tighter">Audit Trail</h3>
          <div class="flex flex-wrap items-center gap-3">
            <select name="module" onchange="this.form.submit()" class="bg-white border border-slate-200 px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-widest text-emerald-700 outline-none shadow-sm cursor-pointer transition-all hover:border-emerald-300">
                <option value="All" <?php if($filter_module == 'All') echo 'selected'; ?>>All Modules</option>
                <option value="Payroll" <?php if($filter_module == 'Payroll') echo 'selected'; ?>>Payroll</option>
                <option value="Employees" <?php if($filter_module == 'Employees') echo 'selected'; ?>>Employees</option>
                <option value="Leave" <?php if($filter_module == 'Leave') echo 'selected'; ?>>Leave</option>
            </select>
            <select name="admin" onchange="this.form.submit()" class="bg-white border border-slate-200 px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-widest text-emerald-700 outline-none shadow-sm cursor-pointer transition-all hover:border-emerald-300">
                <option value="All" <?php if($filter_admin == 'All') echo 'selected'; ?>>All Users</option>
                <option value="Alex Polintan" <?php if($filter_admin == 'Alex Polintan') echo 'selected'; ?>>Alex Polintan</option>
                <option value="Erica Franco" <?php if($filter_admin == 'Erica Franco') echo 'selected'; ?>>Erica Franco</option>
                <option value="Symond Castillo" <?php if($filter_admin == 'Symond Castillo') echo 'selected'; ?>>Symond Castillo</option>
            </select>
            <span class="bg-emerald-900 text-white px-5 py-2.5 rounded-xl text-[10px] font-black uppercase tracking-widest shadow-lg">Live Feed</span>
          </div>
        </form>

        <div class="overflow-auto max-h-[500px]">
          <table class="w-full text-left border-collapse relative">
            <thead class="sticky top-0 bg-white z-10 shadow-sm">
              <tr>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">User & Action</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-center">Module</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Timestamp</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Status</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (mysqli_num_rows($audit_results) > 0): ?>
                <?php while($log = mysqli_fetch_assoc($audit_results)): 
                    $modLabel = 'System';
                    $modColor = 'bg-yellow-100 text-yellow-800 border-yellow-200';
                    if(stripos($log['message'], 'Payroll') !== false) { $modLabel = 'Payroll'; }
                    elseif(stripos($log['message'], 'Leave') !== false || stripos($log['message'], 'Sick') !== false) { $modLabel = 'Leave'; $modColor = 'bg-orange-100 text-orange-800 border-orange-200'; }
                    elseif(stripos($log['message'], 'Account') !== false || stripos($log['message'], 'Staff') !== false || stripos($log['message'], 'user') !== false) { $modLabel = 'Employees'; $modColor = 'bg-blue-100 text-blue-800 border-blue-200'; }
                ?>
                <tr class="hover:bg-slate-50 transition-colors group italic">
                  <td class="px-8 py-6">
                    <div class="flex items-center gap-4">
                      <div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-100 flex items-center justify-center text-emerald-700 font-black text-xs shadow-sm"><i class="fas fa-check-circle"></i></div>
                      <div>
                        <p class="text-[10px] font-bold text-emerald-600 uppercase tracking-widest mb-0.5"><?php echo htmlspecialchars($log['username']); ?></p>
                        <p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($log['message']); ?></p>
                      </div>
                    </div>
                  </td>
                  <td class="px-8 py-6 text-center">
                    <span class="px-3 py-1.5 <?php echo $modColor; ?> rounded-lg text-[9px] font-black uppercase tracking-widest border"><?php echo $modLabel; ?></span>
                  </td>
                  <td class="px-8 py-6">
                    <p class="font-black text-slate-900 text-sm"><?php echo date('M d, Y', strtotime($log['created_at'])); ?></p>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5"><?php echo date('h:i A', strtotime($log['created_at'])); ?></p>
                  </td>
                  <td class="px-8 py-6 text-right">
                    <span class="text-[9px] font-black text-emerald-700 bg-emerald-50 border border-emerald-100 px-3 py-1.5 rounded-md tracking-widest uppercase">SECURE</span>
                  </td>
                </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr><td colspan="4" class="p-10 text-center text-slate-400 font-bold uppercase tracking-widest italic">No activities found matching filters.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </main>
  </div>

  <script>
    document.addEventListener("DOMContentLoaded", () => {
      document.querySelectorAll('.fade-in-up').forEach((el) => el.classList.add('show'));
    });
  </script>
</body>
</html>