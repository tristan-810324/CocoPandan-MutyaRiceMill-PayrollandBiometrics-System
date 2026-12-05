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

// Fetch current user data
$stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_data = $stmt->get_result()->fetch_assoc();

$display_name = $user_data['username'] ?? 'User';
$display_role = $user_data['role'] ?? 'Operator';

$pfp_path = !empty($user_data['profile_image'])
  ? "../assets/uploads/pfp/" . $user_data['profile_image']
  : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . $display_name;

// --- DYNAMIC PAYROLL DATA ---
$payroll_history_stmt = $conn->prepare("SELECT * FROM payroll WHERE user_id = ? AND status != 'Pending' ORDER BY period_start DESC");
$payroll_history_stmt->bind_param("i", $user_id);
$payroll_history_stmt->execute();
$payroll_records = $payroll_history_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$latest_pay_stmt = $conn->prepare("SELECT net_payable, period_start FROM payroll WHERE user_id = ? AND status = 'Finalized' ORDER BY period_end DESC LIMIT 1");
$latest_pay_stmt->bind_param("i", $user_id);
$latest_pay_stmt->execute();
$latest_pay_data = $latest_pay_stmt->get_result()->fetch_assoc();
$current_net = $latest_pay_data['net_payable'] ?? 0.00;
$current_month_text = isset($latest_pay_data['period_start']) ? date('F Y', strtotime($latest_pay_data['period_start'])) : date('F Y');

$total_earnings_stmt = $conn->prepare("SELECT SUM(net_payable) as total FROM payroll WHERE user_id = ? AND status IN ('Verified', 'Finalized')");
$total_earnings_stmt->bind_param("i", $user_id);
$total_earnings_stmt->execute();
$total_earnings = $total_earnings_stmt->get_result()->fetch_assoc()['total'] ?? 0.00;
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Payslip • Mutya Rice Mill</title>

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

    ::-webkit-scrollbar { width: 0px; background: transparent; }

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

    .pulse-green { animation: pulse-green 2s infinite; }

    @keyframes pulse-green {
      0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
      70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); }
      100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
    }

    #sidebar {
      transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), width 0.3s ease;
    }

    @media (max-width: 1023px) {
      #sidebar.closed { transform: translateX(-100%); }
    }

    .receipt-modal {
        backdrop-filter: blur(8px);
        background-color: rgba(15, 23, 42, 0.6);
    }
    .receipt-paper {
        background-image: radial-gradient(#e2e8f0 1px, transparent 1px);
        background-size: 20px 20px;
    }
  </style>
</head>

<body class="bg-[#F8FAFC] text-slate-800 antialiased relative">

  <div class="lg:hidden flex items-center justify-between p-4 bg-emerald-950 text-white sticky top-0 z-[60] shadow-lg border-b border-emerald-900/50">
    <div class="flex items-center gap-3">
      <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-2xl text-emerald-950">🌾</div>
      <h1 class="text-lg font-bold">Mutya</h1>
    </div>
    <div class="flex items-center gap-2">
      <button onclick="toggleNotifications(event)" class="relative w-10 h-10 flex items-center justify-center rounded-xl bg-white/10">
        <i class="fas fa-bell"></i>
        <?php if ($notif_count > 0): ?>
          <span class="absolute top-2.5 right-2.5 w-2 h-2 bg-red-500 rounded-full border-2 border-emerald-900"></span>
        <?php endif; ?>
      </button>
      <button onclick="toggleSidebar()" class="w-10 h-10 flex items-center justify-center rounded-xl bg-white/10">
        <i class="fas fa-bars"></i>
      </button>
    </div>
  </div>

  <aside id="sidebar" class="fixed inset-y-0 left-0 w-72 bg-emerald-950 text-white flex flex-col shadow-2xl z-50 border-r border-emerald-900/50 closed lg:flex lg:translate-x-0">
    <div class="px-6 py-10 flex flex-col items-center justify-center border-b border-emerald-800/50 text-center relative overflow-hidden">
      <img src="../assets/uploads/pfp/Official%20Logo.png" alt="Mutya Logo" class="w-32 h-32 object-contain mb-5">
      <div class="relative z-10">
        <span class="text-yellow-400 text-[9px] uppercase font-black tracking-[0.3em] bg-emerald-900/80 px-4 py-2 rounded-full border border-yellow-400/20 shadow-lg">Employee Portal</span>
      </div>
    </div>

    <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
      <a href="employee_dashboard.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-th-large w-5"></i> Dashboard</a>
      <a href="employee_timeinout.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-fingerprint w-5"></i> Clock In/Out</a>
      <a href="employee_attendance.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-check w-5"></i> My Attendance</a>
      <a href="employee_payslip.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-wallet w-5"></i> My Payslip</a>
      <a href="employee_requestleave.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-file-signature w-5"></i> Request Leave</a>
      <a href="employee_schedule.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-alt w-5"></i> My Schedule</a>
    </nav>

    <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
      <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md cursor-pointer" onclick="window.location.href='employee_profile.php'">
        <img src="<?php echo htmlspecialchars($pfp_path); ?>" class="w-10 h-10 rounded-xl object-cover">
        <div class="flex-1 overflow-hidden"><p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($display_name); ?></p><p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($display_role); ?></p></div>
      </div>
      <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white border border-emerald-800/50 uppercase tracking-widest flex items-center justify-center gap-2 rounded-xl">
        <i class="fas fa-sign-out-alt"></i> <span>Log Out</span>
      </a>
    </div>
  </aside>

  <div id="sidebar-overlay" onclick="toggleSidebar()" class="fixed inset-0 bg-black/50 z-40 hidden lg:hidden backdrop-blur-sm transition-opacity"></div>

  <div class="lg:ml-72 min-h-screen flex flex-col">
    <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
      <div class="flex items-center gap-4"></div>
      <div class="flex items-center gap-6">
        <div class="hidden sm:flex items-center gap-3 bg-emerald-50 px-4 py-2.5 rounded-full border border-emerald-200 shadow-sm">
          <div class="w-2 h-2 bg-emerald-500 rounded-full pulse-green"></div>
          <span class="text-[10px] font-black text-emerald-800 uppercase tracking-widest">System Synchronized</span>
        </div>

        <div class="relative group">
          <button id="notifBtn" onclick="toggleNotifications(event)" class="w-10 h-10 bg-emerald-100 border border-emerald-200 rounded-xl flex items-center justify-center text-emerald-800 relative">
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

        <div class="bg-white px-4 py-2 rounded-2xl border border-emerald-100 flex items-center gap-2">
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
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Payroll History</h1>
        </div>
      </header>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up group hover:-translate-y-1 transition-all">
          <div>
            <div class="w-14 h-14 bg-emerald-950 text-yellow-400 rounded-2xl flex items-center justify-center text-2xl mb-6">
              <i class="fas fa-wallet"></i>
            </div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Current Monthly Net</p>
            <p class="text-3xl font-black text-slate-900 tracking-tight">
              ₱<?php echo number_format($current_net, 0); ?><span class="text-lg text-slate-400">.00</span>
            </p>
            <p class="text-[9px] text-emerald-600 font-black uppercase tracking-widest mt-2"><?php echo $current_month_text; ?></p>
          </div>
        </div>

        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up group hover:-translate-y-1 transition-all">
          <div>
            <div class="w-14 h-14 bg-emerald-50 text-emerald-600 rounded-2xl flex items-center justify-center text-2xl mb-6">
              <i class="fas fa-chart-line"></i>
            </div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Total Earnings (Verified)</p>
            <p class="text-3xl font-black text-slate-900 tracking-tight">
              ₱<?php echo number_format($total_earnings, 0); ?><span class="text-lg text-slate-400">.00</span>
            </p>
          </div>
        </div>

        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up group hover:-translate-y-1 transition-all">
          <div>
            <div class="w-14 h-14 bg-red-50 text-red-500 rounded-2xl flex items-center justify-center text-2xl mb-6">
              <i class="fas fa-file-invoice"></i>
            </div>
            <p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Standard Deductions</p>
            <p class="text-3xl font-black text-red-500 tracking-tight">₱1,240<span class="text-lg text-red-400">.00</span></p>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up">
        <div class="p-8 border-b border-slate-100 bg-emerald-50/50"><h3 class="font-black text-2xl text-slate-900 tracking-tighter">Recent Payslips</h3></div>
        <div class="overflow-auto max-h-[500px]">
          <table class="w-full text-left border-collapse relative">
            <thead class="sticky top-0 bg-white z-10 shadow-sm">
              <tr>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Pay Period</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Basic Pay</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Adjustments</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Net Pay</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-center">Status</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (count($payroll_records) > 0): ?>
                <?php foreach ($payroll_records as $pay): ?>
                  <tr class="hover:bg-slate-50 transition-colors group">
                    <td class="px-8 py-6">
                      <p class="font-black text-slate-900 text-sm"><?php echo date('M Y', strtotime($pay['period_start'])); ?></p>
                      <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5">
                        <?php echo date('M d', strtotime($pay['period_start'])) . ' - ' . date('M d', strtotime($pay['period_end'])); ?>
                      </p>
                    </td>
                    <td class="px-8 py-6 text-sm font-bold text-slate-600">₱<?php echo number_format($pay['basic_pay'], 2); ?></td>
                    <td class="px-8 py-6 text-sm font-bold text-slate-600">₱<?php echo number_format($pay['adjustments'], 2); ?></td>
                    <td class="px-8 py-6 text-sm font-black text-emerald-700">₱<?php echo number_format($pay['net_payable'], 2); ?></td>
                    <td class="px-8 py-6 text-center">
                      <span class="px-3 py-1.5 <?php echo $pay['status'] === 'Finalized' ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800'; ?> rounded-lg text-[9px] font-black uppercase border">
                        <?php echo $pay['status']; ?>
                      </span>
                    </td>
                    <td class="px-8 py-6 text-right">
                      <div class="flex items-center justify-end">
                        <button onclick='openReceipt(<?php echo json_encode($pay); ?>)' 
                                class="group/btn flex items-center gap-2 px-4 py-2 bg-emerald-50 text-emerald-700 border border-emerald-100 rounded-xl hover:bg-emerald-600 hover:text-white transition-all duration-300 shadow-sm active:scale-95">
                          <i class="fas fa-eye text-xs group-hover/btn:scale-110 transition-transform"></i>
                          <span class="text-[10px] font-black uppercase tracking-widest">View Receipt</span>
                        </button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr><td colspan="6" class="px-8 py-10 text-center text-slate-400 font-black uppercase">No records found.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </main>
  </div>

  <div id="receiptModal" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4 receipt-modal overflow-y-auto">
      <div class="bg-white w-full max-w-lg rounded-[2.5rem] shadow-2xl overflow-hidden relative fade-in-up show">
          <div class="bg-emerald-950 p-8 text-center">
              <img src="../assets/uploads/pfp/Official%20Logo.png" class="w-20 h-20 mx-auto mb-4 relative z-10">
              <h2 class="text-yellow-400 font-black uppercase tracking-[0.3em] text-[10px]">Official Salary Receipt</h2>
              <p class="text-white font-bold text-lg">Mutya Rice Mill</p>
          </div>
          <div class="p-8 receipt-paper">
              <div class="flex justify-between items-start mb-8 pb-6 border-b border-dashed border-slate-300">
                  <div><p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1">Employee</p><p class="font-black text-slate-900"><?php echo htmlspecialchars($display_name); ?></p></div>
                  <div class="text-right"><p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1">Pay Period</p><p id="receiptDate" class="font-black text-slate-900">--</p></div>
              </div>
              <div class="space-y-4 mb-8">
                  <div class="flex justify-between text-sm"><span class="font-bold text-slate-500">Monthly Basic Salary</span><span id="receiptBasic" class="font-black text-slate-800">₱0.00</span></div>
                  <div class="flex justify-between text-sm"><span class="font-bold text-slate-500">Adjustments / Bonuses</span><span id="receiptAdj" class="font-black text-emerald-600">+ ₱0.00</span></div>
                  <div class="flex justify-between text-sm pt-4 border-t border-slate-100"><span class="font-bold text-slate-500 text-xs uppercase tracking-widest">Gross Total</span><span id="receiptGross" class="font-black text-slate-900">₱0.00</span></div>
              </div>
              <div class="bg-emerald-50 border-2 border-emerald-100 rounded-3xl p-6 text-center mb-6">
                  <p class="text-[9px] font-black text-emerald-600 uppercase tracking-widest mb-2">Net Amount Paid</p>
                  <p id="receiptNet" class="text-4xl font-black text-emerald-900 tracking-tighter">₱0.00</p>
              </div>
              <div class="text-center"><p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest">Transaction ID: <span id="receiptID" class="text-slate-600">#0000</span></p></div>
          </div>
          <div class="p-6 bg-slate-50 flex gap-3">
              <button onclick="closeReceipt()" class="flex-1 py-4 rounded-2xl bg-slate-200 text-slate-700 font-black text-[10px] uppercase tracking-widest hover:bg-slate-300 transition-all">Close</button>
              <button onclick="window.print()" class="flex-1 py-4 rounded-2xl bg-emerald-600 text-white font-black text-[10px] uppercase tracking-widest shadow-lg">Print Copy</button>
          </div>
      </div>
  </div>

  <script>
    document.addEventListener("DOMContentLoaded", function() {
      const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => { if (entry.isIntersecting) entry.target.classList.add('show'); });
      }, { threshold: 0.1 });
      document.querySelectorAll('.fade-in-up').forEach((el) => observer.observe(el));
    });

    function toggleSidebar() { document.getElementById('sidebar').classList.toggle('closed'); }

    function toggleNotifications(event) {
      event.stopPropagation();
      const dropdown = document.getElementById('notifDropdown');
      const badge = document.getElementById('notifBadge');
      
      dropdown.classList.toggle('hidden');
      
      // Optional: Hide badge when opened
      if (!dropdown.classList.contains('hidden')) {
        if (badge) badge.classList.add('hidden');
      }
    }

    // Close notifications if clicking anywhere else
    window.onclick = function(event) {
      const dropdown = document.getElementById('notifDropdown');
      if (!event.target.closest('.group') && dropdown) {
        dropdown.classList.add('hidden');
      }
    }

    function updateClock() {
      const now = new Date();
      const clockEl = document.getElementById('liveClock');
      if (clockEl) clockEl.textContent = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
    }
    setInterval(updateClock, 1000);
    updateClock();

    function openReceipt(data) {
        const modal = document.getElementById('receiptModal');
        const dateStr = new Date(data.period_start).toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
        const formatter = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });

        document.getElementById('receiptDate').innerText = dateStr;
        document.getElementById('receiptBasic').innerText = formatter.format(data.basic_pay);
        document.getElementById('receiptAdj').innerText = "+ " + formatter.format(data.adjustments);
        document.getElementById('receiptNet').innerText = formatter.format(data.net_payable);
        document.getElementById('receiptGross').innerText = formatter.format(parseFloat(data.basic_pay) + parseFloat(data.adjustments));
        document.getElementById('receiptID').innerText = "#" + data.id.toString().padStart(4, '0');

        modal.classList.remove('hidden');
    }

    function closeReceipt() { document.getElementById('receiptModal').classList.add('hidden'); }
  </script>
</body>
</html>