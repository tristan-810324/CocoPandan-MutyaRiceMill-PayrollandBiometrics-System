<?php
// Start session and connect to database
session_start();
require_once '../config/db.php';

// Security: If not logged in, kick back to login page
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
// Updated to May 2026 to match your current database attendance records
$active_month = "2026-05"; 

// --- 1. LOGIC: DOWNLOAD BANK FILE (CSV EXPORT) ---
if (isset($_GET['action']) && $_GET['action'] === 'download_bank_file') {
    $filename = "Mutya_Bank_Transfer_" . $active_month . ".csv";
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $output = fopen('php://output', 'w');
    fputcsv($output, array('Employee Name', 'Role', 'Hours Worked', 'Net Payable (PHP)'));

    $query = "SELECT u.username, u.role, 
              SUM(TIMESTAMPDIFF(MINUTE, a.time_in, a.time_out) / 60) as total_hours,
              (SUM(LEAST((TIMESTAMPDIFF(MINUTE, a.time_in, a.time_out) / 60) * (SELECT setting_value FROM system_settings WHERE setting_key = 'salary_daily_cap') / 8, (SELECT setting_value FROM system_settings WHERE setting_key = 'salary_daily_cap'))) + COALESCE(p.adjustments, 0)) as net_payable
              FROM users u
              LEFT JOIN attendance a ON u.id = a.user_id AND DATE_FORMAT(a.log_date, '%Y-%m') = '$active_month'
              LEFT JOIN payroll p ON u.id = p.user_id AND DATE_FORMAT(p.period_start, '%Y-%m') = '$active_month'
              WHERE u.role = 'employee' 
              GROUP BY u.id, u.username, u.role, p.adjustments";
    
    $export_results = mysqli_query($conn, $query);
    while ($row = mysqli_fetch_assoc($export_results)) {
        fputcsv($output, array($row['username'], $row['role'], number_format($row['total_hours'], 1), number_format($row['net_payable'], 2)));
    }
    fclose($output);
    exit();
}

// --- 2. LOGIC: MANUAL ADJUSTMENT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_adjustment'])) {
    $emp_id = intval($_POST['emp_id']);
    $adj_amount = floatval($_POST['adjustment_amount']);
    $period_date = $active_month . "-01";
    
    $check_stmt = $conn->prepare("SELECT id FROM payroll WHERE user_id = ? AND period_start = ?");
    $check_stmt->bind_param("is", $emp_id, $period_date);
    $check_stmt->execute();
    $existing = $check_stmt->get_result()->fetch_assoc();

    if ($existing) {
        $update_stmt = $conn->prepare("UPDATE payroll SET adjustments = ? WHERE id = ?");
        $update_stmt->bind_param("di", $adj_amount, $existing['id']);
        $update_stmt->execute();
    } else {
        $insert_stmt = $conn->prepare("INSERT INTO payroll (user_id, adjustments, status, period_start, period_end) VALUES (?, ?, 'Pending', ?, LAST_DAY(?))");
        $insert_stmt->bind_param("idss", $emp_id, $adj_amount, $period_date, $period_date);
        $insert_stmt->execute();
    }
    header("Location: hr_payroll.php");
    exit();
}

// --- 3. LOGIC: FINALIZE BATCH (DISTRIBUTION) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finalize_batch'])) {
    $period_start = $active_month . "-01";
    $period_end = date("Y-m-t", strtotime($period_start));

    $cap_q = mysqli_query($conn, "SELECT setting_value FROM system_settings WHERE setting_key = 'salary_daily_cap'");
    $cap_v = mysqli_fetch_assoc($cap_q)['setting_value'] ?? 500;
    $h_rate = $cap_v / 8;

    $calc_query = "SELECT u.id, 
        SUM(TIMESTAMPDIFF(MINUTE, a.time_in, a.time_out) / 60) as total_hours, 
        SUM(LEAST((TIMESTAMPDIFF(MINUTE, a.time_in, a.time_out) / 60) * $h_rate, $cap_v)) as base_pay,
        COALESCE(p.adjustments, 0) as manual_adj
        FROM users u 
        LEFT JOIN attendance a ON u.id = a.user_id AND DATE_FORMAT(a.log_date, '%Y-%m') = '$active_month' 
        LEFT JOIN payroll p ON u.id = p.user_id AND DATE_FORMAT(p.period_start, '%Y-%m') = '$active_month'
        WHERE u.role = 'employee' 
        GROUP BY u.id, p.adjustments";
    
    $employees_to_finalize = mysqli_query($conn, $calc_query);

    while ($emp = mysqli_fetch_assoc($employees_to_finalize)) {
        $emp_id = $emp['id'];
        $net_payable = (float)($emp['base_pay'] + $emp['manual_adj']);
        $basic_pay = (float)$emp['base_pay'];
        $adjustments = (float)$emp['manual_adj'];

        $stmt = $conn->prepare("INSERT INTO payroll (user_id, basic_pay, adjustments, net_payable, status, period_start, period_end) 
                                VALUES (?, ?, ?, ?, 'Finalized', ?, ?) 
                                ON DUPLICATE KEY UPDATE 
                                basic_pay = VALUES(basic_pay), adjustments = VALUES(adjustments), 
                                net_payable = VALUES(net_payable), status = 'Finalized'");
        $stmt->bind_param("idddss", $emp_id, $basic_pay, $adjustments, $net_payable, $period_start, $period_end);
        $stmt->execute();

        $notif_msg = "Your payslip for " . date('F Y', strtotime($period_start)) . " is now available.";
        $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, message, is_read) VALUES (?, ?, 0)");
        $notif_stmt->bind_param("is", $emp_id, $notif_msg);
        $notif_stmt->execute();
    }
    header("Location: hr_payroll.php");
    exit();
}
// --- LOGIC: UNDO BATCH (ROLLBACK) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['undo_batch'])) {
    $period_start = $active_month . "-01";

    // Delete the finalized payroll records for the current month
    // This allows the registry to show them as 'Pending' again
    $undo_stmt = $conn->prepare("DELETE FROM payroll WHERE period_start = ? AND status = 'Finalized'");
    $undo_stmt->bind_param("s", $period_start);
    
    if ($undo_stmt->execute()) {
        // Optional: Remove the notifications sent during finalization
        $notif_msg = "Your payslip for " . date('F Y', strtotime($period_start)) . " is now available.";
        $del_notif = $conn->prepare("DELETE FROM notifications WHERE message = ? AND is_read = 0");
        $del_notif->bind_param("s", $notif_msg);
        $del_notif->execute();
        
        $_SESSION['msg'] = "Payroll batch for $active_month has been rolled back.";
    }
    header("Location: hr_payroll.php");
    exit();
}

// --- 4. BACKEND: DATA FETCHING FOR UI ---
$stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$hr_data = $stmt->get_result()->fetch_assoc();
$display_name = $hr_data['username'] ?? 'HR Manager';
$display_role = $hr_data['role'] ?? 'HR Admin';

$cap_query = mysqli_query($conn, "SELECT setting_value FROM system_settings WHERE setting_key = 'salary_daily_cap'");
$daily_cap = mysqli_fetch_assoc($cap_query)['setting_value'] ?? 500;
$hourly_rate = $daily_cap / 8;

// Stats Calculation
$total_net_stmt = $conn->query("SELECT SUM(net_payable) as total FROM payroll WHERE status = 'Finalized' AND DATE_FORMAT(period_start, '%Y-%m') = '$active_month'");
$total_net = $total_net_stmt->fetch_assoc()['total'] ?? 0;

$stat_stmt = $conn->query("SELECT SUM(adjustments) as total FROM payroll WHERE adjustments < 0 AND DATE_FORMAT(period_start, '%Y-%m') = '$active_month'");
$total_statutory = abs($stat_stmt->fetch_assoc()['total'] ?? 0);

$bonus_stmt = $conn->query("SELECT SUM(adjustments) as total FROM payroll WHERE adjustments > 0 AND DATE_FORMAT(period_start, '%Y-%m') = '$active_month'");
$total_bonuses = $bonus_stmt->fetch_assoc()['total'] ?? 0;

// Current Working Registry
// Current Working Registry - Fixed to prevent duplicates
$registry_query = "SELECT 
    u.id, 
    u.username, 
    u.role as user_role, 
    u.profile_image, 
    COALESCE(p.adjustments, 0) as manual_adjustment,
    COALESCE(p.status, 'Pending') as payroll_status,
    (SELECT SUM(TIMESTAMPDIFF(MINUTE, a.time_in, a.time_out) / 60) 
     FROM attendance a 
     WHERE a.user_id = u.id AND DATE_FORMAT(a.log_date, '%Y-%m') = '$active_month') as total_hours, 
    (SELECT SUM(LEAST((TIMESTAMPDIFF(MINUTE, a.time_in, a.time_out) / 60) * $hourly_rate, $daily_cap)) 
     FROM attendance a 
     WHERE a.user_id = u.id AND DATE_FORMAT(a.log_date, '%Y-%m') = '$active_month') as base_pay 
    FROM users u 
    LEFT JOIN (
        /* Only get the most 'advanced' status for the month to prevent double rows */
        SELECT p1.* FROM payroll p1
        WHERE p1.id = (
            SELECT p2.id FROM payroll p2 
            WHERE p2.user_id = p1.user_id 
            AND DATE_FORMAT(p2.period_start, '%Y-%m') = '$active_month'
            ORDER BY FIELD(p2.status, 'Finalized', 'Verified', 'Pending') ASC, p2.id DESC
            LIMIT 1
        )
    ) p ON u.id = p.user_id
    WHERE u.role = 'employee' 
    GROUP BY u.id, u.username, u.role, u.profile_image, p.adjustments, p.status
    ORDER BY u.username ASC";
$payroll_registry = $conn->query($registry_query);

// Disbursement History
$history_sql = "SELECT p.*, u.username, u.role as user_role, u.profile_image 
                FROM payroll p 
                JOIN users u ON p.user_id = u.id 
                WHERE p.status = 'Finalized'
                ORDER BY p.period_start DESC, u.username ASC";
$payroll_history = $conn->query($history_sql);
?>
<!DOCTYPE html>
<html lang="fil" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>HR Payroll Control • Mutya Rice Mill</title>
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
      <a href="hr_dashboard.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-tachometer-alt w-5"></i> Dashboard</a>
      <a href="hr_employees.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-users w-5"></i> Employees</a>
      <a href="hr_Approval.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-user-check w-5"></i> Account Approval</a>
      <a href="hr_attendance.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-fingerprint w-5"></i> Attendance</a>
      <a href="hr_leave_requests.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-check w-5"></i> Leave Requests</a>
      <a href="hr_payroll.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-calculator w-5"></i> Payroll</a>
      <a href="hr_reports.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-chart-bar w-5"></i> Reports</a>
    </nav>
    <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
      <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md">
        <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-emerald-950 font-bold shadow-inner"><i class="fas fa-user-shield text-sm"></i></div>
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
      <div class="flex items-center gap-4"><div class="relative w-80 hidden md:block group"><input type="text" placeholder="Search staff..." class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-3 px-5 pl-12 text-xs font-bold focus:outline-none"><i class="fas fa-search absolute left-5 top-3.5 text-slate-400 text-xs group-focus-within:text-emerald-500"></i></div></div>
      <div class="flex items-center gap-6">
        <div class="flex items-center gap-3 bg-emerald-50 px-4 py-2.5 rounded-full border border-emerald-200"><div class="w-2 h-2 bg-emerald-500 rounded-full pulse-green"></div><span class="text-[10px] font-black text-emerald-800 uppercase tracking-widest leading-none">System Synchronized</span></div>
      </div>
    </nav>

    <main class="p-8 flex-1">
      <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up">
        <div>
          <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3"><span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">HR Panel</span></div>
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Payroll Control</h1>
        </div>
        <div class="flex gap-3 h-full items-end">
  <?php if ($total_net > 0): ?>
  <form method="POST" onsubmit="return confirm('WARNING: This will delete all finalized slips for <?php echo $active_month; ?> and revert them to pending. Proceed?');">
    <button type="submit" name="undo_batch" class="bg-white text-red-600 px-6 py-4 rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-md hover:bg-red-50 transition-all flex items-center gap-2 border border-red-200">
      <i class="fas fa-undo-alt text-sm"></i> Undo Batch
    </button>
  </form>
  <?php endif; ?>

  <form method="POST" onsubmit="return confirm('Confirm Payroll Finalization?\n\nThis will calculate net pay for all employees and send notifications for the period of <?php echo $active_month; ?>.');">
    <button type="submit" name="finalize_batch" class="bg-emerald-900 text-white px-6 py-4 rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg hover:bg-emerald-950 transition-all flex items-center gap-2 border border-emerald-800">
      <i class="fas fa-file-invoice-dollar text-sm"></i> Run New Payroll
    </button>
  </form>
</div>
      </header>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
        <div class="bg-emerald-950 p-8 rounded-[2.5rem] shadow-2xl border-4 border-emerald-900 flex flex-col justify-between text-white relative overflow-hidden fade-in-up">
          <div class="relative z-10"><p class="text-[10px] font-black text-emerald-400/80 uppercase tracking-[0.2em] mb-2">Total Net Disbursement</p><p class="text-4xl md:text-5xl font-extrabold text-[#fef3c7] tracking-tighter italic">₱<?php echo number_format($total_net, 2); ?></p></div>
        </div>
        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up delay-200">
          <div><div class="w-14 h-14 bg-amber-50 text-amber-600 rounded-2xl flex items-center justify-center text-2xl mb-6"><i class="fas fa-building-columns"></i></div><p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Statutory Contributions</p><p class="text-3xl font-black text-slate-900 tracking-tight">₱<?php echo number_format($total_statutory, 2); ?></p></div>
        </div>
        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up delay-300">
          <div><div class="w-14 h-14 bg-blue-50 text-blue-600 rounded-2xl flex items-center justify-center text-2xl mb-6"><i class="fas fa-clock-rotate-left"></i></div><p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Overtime & Bonuses</p><p class="text-3xl font-black text-slate-900 tracking-tight">₱<?php echo number_format($total_bonuses, 2); ?></p></div>
        </div>
      </div>

      <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up">
        <div class="p-8 border-b border-slate-100 bg-emerald-50/50 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <h3 class="font-black text-2xl text-slate-900 tracking-tighter">Enterprise Salary Registry</h3>
          <a href="hr_payroll.php?action=download_bank_file" class="bg-white border border-slate-200 px-5 py-3 rounded-2xl text-[10px] font-black text-slate-600 hover:border-emerald-300 uppercase tracking-widest">Export CSV</a>
        </div>
        <div class="overflow-auto max-h-[500px]">
          <table class="w-full text-left border-collapse relative">
            <thead class="sticky top-0 bg-white z-10 shadow-sm">
              <tr>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Employee Profile</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Base Pay / Hours</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Net Payable</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Adjust & Status</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php while($row = $payroll_registry->fetch_assoc()): 
                $net_pay = $row['base_pay'] + $row['manual_adjustment'];
                $pfp_path = !empty($row['profile_image']) ? "../assets/uploads/pfp/" . $row['profile_image'] : "../assets/uploads/pfp/default.png";
              ?>
              <tr class="hover:bg-slate-50 transition-colors">
                <td class="px-8 py-6"><div class="flex items-center gap-4"><img src="<?php echo htmlspecialchars($pfp_path); ?>" class="w-10 h-10 rounded-xl object-cover border border-emerald-100"><div><p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($row['username']); ?></p><p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($row['user_role']); ?></p></div></div></td>
                <td class="px-8 py-6"><p class="text-sm font-bold text-slate-600">₱<?php echo number_format($row['base_pay'], 2); ?></p><p class="text-[9px] font-bold text-slate-400 uppercase"><?php echo number_format($row['total_hours'], 1); ?> hrs worked</p></td>
                <td class="px-8 py-6"><p class="font-black text-emerald-800 text-sm">₱<?php echo number_format($net_pay, 2); ?></p>
                  <?php if($row['manual_adjustment'] != 0): ?><p class="text-[9px] font-bold <?php echo $row['manual_adjustment'] > 0 ? 'text-emerald-600' : 'text-red-600'; ?> uppercase">Adj: <?php echo ($row['manual_adjustment'] > 0 ? '+' : '') . number_format($row['manual_adjustment'], 2); ?></p><?php endif; ?>
                </td>
                <td class="px-8 py-6 text-right"><div class="flex items-center justify-end gap-3">
                  <form method="POST" class="flex items-center gap-1"><input type="hidden" name="emp_id" value="<?php echo $row['id']; ?>"><input type="number" name="adjustment_amount" step="0.01" placeholder="± Amt" class="w-24 px-2 py-1.5 text-[10px] font-bold border border-slate-200 rounded-lg" value="<?php echo $row['manual_adjustment'] != 0 ? $row['manual_adjustment'] : ''; ?>"><button type="submit" name="save_adjustment" class="p-1.5 bg-slate-100 text-slate-600 rounded-lg hover:bg-emerald-600 hover:text-white transition-all"><i class="fas fa-save text-[10px]"></i></button></form>
                  <?php $sc = ($row['payroll_status'] == 'Finalized') ? 'emerald' : (($row['payroll_status'] == 'Verified') ? 'blue' : 'amber'); ?>
                  <span class="px-3 py-1.5 bg-<?php echo $sc; ?>-100 text-<?php echo $sc; ?>-800 rounded-lg text-[9px] font-black uppercase tracking-widest border border-<?php echo $sc; ?>-200"><?php echo $row['payroll_status']; ?></span>
                </div></td>
              </tr><?php endwhile; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="mt-12 bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up">
        <div class="p-8 border-b border-slate-100 bg-slate-50/50">
          <h3 class="font-black text-2xl text-slate-900 tracking-tighter">Disbursement History</h3>
          <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-1">Archive of all finalized payouts</p>
        </div>
        <div class="overflow-auto max-h-[500px]"><table class="w-full text-left border-collapse relative">
          <thead class="sticky top-0 bg-white z-10 shadow-sm"><tr><th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Period</th><th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Employee</th><th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Net Paid</th><th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Reference</th></tr></thead>
          <tbody class="divide-y divide-slate-100"><?php if ($payroll_history->num_rows > 0): while($h = $payroll_history->fetch_assoc()): ?>
            <tr class="hover:bg-slate-50"><td class="px-8 py-6"><div class="flex items-center gap-2"><i class="fas fa-calendar-alt text-emerald-600 text-xs"></i><p class="text-sm font-bold text-slate-700"><?php echo date('M Y', strtotime($h['period_start'])); ?></p></div></td>
            <td class="px-8 py-6"><div class="flex items-center gap-4"><img src="../assets/uploads/pfp/<?php echo htmlspecialchars($h['profile_image']); ?>" class="w-10 h-10 rounded-xl object-cover"><div><p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($h['username']); ?></p><p class="text-[9px] text-slate-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($h['user_role']); ?></p></div></div></td>
            <td class="px-8 py-6"><p class="font-black text-emerald-800 text-sm">₱<?php echo number_format($h['net_payable'], 2); ?></p></td>
            <td class="px-8 py-6 text-right"><span class="px-3 py-1.5 bg-emerald-100 text-emerald-800 rounded-lg text-[9px] font-black uppercase tracking-widest border border-emerald-200"><i class="fas fa-check-circle mr-1"></i> Paid</span></td>
            </tr><?php endwhile; else: ?><tr><td colspan="4" class="px-8 py-10 text-center text-slate-400 font-bold">No history available.</td></tr><?php endif; ?>
          </tbody></table></div>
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