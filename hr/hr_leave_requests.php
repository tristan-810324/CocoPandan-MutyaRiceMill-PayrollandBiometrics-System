<?php
session_start();
require_once '../config/db.php';

// --- BACKEND: HANDLE APPROVAL/DENIAL & NOTIFICATIONS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['id'])) {
    $id = $_POST['id'];
    $action = $_POST['action'];
    $reason_for_decline = $_POST['decline_reason'] ?? '';
    
    // Database uses lowercase per mutya.sql[cite: 2]
    $status = ($action == 'approve') ? 'approved' : 'rejected';
    $display_status = ($action == 'approve') ? 'Approved' : 'Denied';
    
    $stmt = $conn->prepare("UPDATE leave_requests SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $status, $id);
    
    if ($stmt->execute()) {
        // Notify Employee[cite: 8]
        $info_stmt = $conn->prepare("SELECT user_id, leave_type FROM leave_requests WHERE id = ?");
        $info_stmt->bind_param("i", $id);
        $info_stmt->execute();
        $leave_info = $info_stmt->get_result()->fetch_assoc();

        if ($leave_info) {
            $emp_id = $leave_info['user_id'];
            $type = ucfirst($leave_info['leave_type']);
            
            // Construct message with the decline reason if applicable[cite: 8]
            $msg = "Your $type leave request has been $display_status.";
            if ($action == 'deny' && !empty($reason_for_decline)) {
                $msg .= " Reason: " . $reason_for_decline;
            }

            $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
            $notif_stmt->bind_param("is", $emp_id, $msg);
            $notif_stmt->execute();
        }

        $current_filter = $_GET['filter'] ?? 'All';
        header("Location: hr_leave_requests.php?filter=$current_filter");
        exit();
    }
}

// --- BACKEND: FETCH HR DATA ---
$hr_id = $_SESSION['user_id'] ?? 2; 
$hr_stmt = $conn->prepare("SELECT username, role FROM users WHERE id = ?");
$hr_stmt->bind_param("i", $hr_id);
$hr_stmt->execute();
$hr_data = $hr_stmt->get_result()->fetch_assoc();

// --- BACKEND: FETCH TABLE DATA ---
$filter = $_GET['filter'] ?? 'All';
$sql = "SELECT lr.*, u.username, u.profile_image 
        FROM leave_requests lr 
        JOIN users u ON lr.user_id = u.id";

if ($filter !== 'All') {
    $db_filter = ($filter == 'Denied') ? 'rejected' : strtolower($filter);
    $sql .= " WHERE lr.status = '$db_filter'";
}
$sql .= " ORDER BY lr.created_at DESC";
$requests = $conn->query($sql);

$pending_count = $conn->query("SELECT COUNT(*) as total FROM leave_requests WHERE status = 'pending'")->fetch_assoc()['total'] ?? 0;
$total_month = $conn->query("SELECT COUNT(*) as total FROM leave_requests WHERE MONTH(created_at) = MONTH(CURRENT_DATE())")->fetch_assoc()['total'] ?? 0;
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Leave Management • Mutya Rice Mill</title>
  <link rel="icon" type="image/png" href="../assets/uploads/pfp/Official%20Logo.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
    :root { --emerald-900: #166534; --emerald-800: #175529; }
    body { font-family: 'Plus Jakarta Sans', sans-serif; -webkit-font-smoothing: antialiased; }
    
    .fade-in-up { opacity: 0; transform: translateY(30px); transition: opacity 0.8s ease-out, transform 0.8s ease-out; }
    .fade-in-up.show { opacity: 1; transform: translateY(0); }
    
    ::-webkit-scrollbar { width: 0px; background: transparent; }
    ::-webkit-scrollbar-thumb { background: transparent; }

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
        <span class="text-yellow-400 text-[9px] uppercase font-black tracking-[0.3em] bg-emerald-900/80 px-4 py-2 rounded-full border border-yellow-400/20 shadow-lg">HR Portal</span>
      </div>
    </div>

    <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
      <div class="pb-2 px-6"><p class="text-[10px] uppercase tracking-[0.2em] text-emerald-400/50 font-black">Main Menu</p></div>
      <a href="hr_dashboard.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-tachometer-alt w-5"></i> Dashboard</a>
      <a href="hr_employees.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-users w-5"></i> Employees</a>
      <a href="hr_Approval.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-user-check w-5"></i> Account Approval</a>
      <a href="hr_attendance.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-fingerprint w-5"></i> Attendance</a>
      <a href="hr_leave_requests.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-calendar-check w-5 text-yellow-400"></i> Leave Requests</a>
      <a href="hr_payroll.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calculator w-5"></i> Payroll</a>
      <a href="hr_reports.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-chart-bar w-5"></i> Reports</a>
    </nav>

    <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
      <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md">
        <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-emerald-950 font-bold text-xl shadow-inner"><i class="fas fa-user-shield text-sm"></i></div>
        <div class="flex-1 overflow-hidden">
          <p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($hr_data['username'] ?? 'HR Admin'); ?></p>
          <p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($hr_data['role'] ?? 'HR Manager'); ?></p>
        </div>
      </div>
      <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all flex items-center justify-center gap-2 border border-emerald-800/50 uppercase tracking-widest">
        <i class="fas fa-sign-out-alt"></i> <span>Log Out</span>
      </a>
    </div>
  </aside>

  <!-- MAIN CONTENT -->
  <div class="lg:ml-72 min-h-screen flex flex-col">
    <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
      <div class="flex items-center gap-4">
        <div class="relative w-80 hidden md:block group">
          <input type="text" placeholder="Search leave records..." class="w-full bg-slate-50 border border-slate-200 focus:border-emerald-500 rounded-2xl py-3 px-5 pl-12 text-xs font-bold text-slate-700 focus:outline-none transition-all focus:bg-white shadow-sm hover:border-emerald-300">
          <i class="fas fa-search absolute left-5 top-3.5 text-slate-400 text-xs group-focus-within:text-emerald-500 transition-colors"></i>
        </div>
      </div>
      <div class="flex items-center gap-6">
        <div class="flex items-center gap-3 bg-emerald-50 px-4 py-2.5 rounded-full border border-emerald-200 shadow-sm">
          <div class="w-2 h-2 bg-emerald-500 rounded-full pulse-green"></div>
          <span class="text-[10px] font-black text-emerald-800 uppercase tracking-widest leading-none">System Synchronized</span>
        </div>
      </div>
    </nav>

    <main class="p-8 flex-1">
      <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up">
        <div>
          <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3">
            <span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">HR Panel</span>
          </div>
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Leave Requests</h1>
        </div>
        <div class="flex gap-3 h-full items-end">
          <div class="bg-white px-6 py-3.5 rounded-2xl shadow-sm border border-slate-200 flex flex-col justify-center items-end">
            <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Pending Requests</span>
            <p class="text-xl font-black text-amber-600 leading-none mt-1"><?php echo str_pad($pending_count, 2, '0', STR_PAD_LEFT); ?> <span class="text-sm text-amber-600/70">Applications</span></p>
          </div>
        </div>
      </header>

      <!-- FILTER BUTTONS -->
      <div class="flex gap-3 mb-8 overflow-x-auto pb-2 fade-in-up delay-100">
        <a href="?filter=All" class="px-6 py-3 <?php echo ($filter == 'All') ? 'bg-emerald-900 text-white' : 'bg-white text-slate-500 border-slate-200'; ?> border rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg hover:bg-emerald-950 transition-all">All Requests</a>
        <a href="?filter=Pending" class="px-6 py-3 <?php echo ($filter == 'Pending') ? 'bg-emerald-900 text-white' : 'bg-white text-slate-500 border-slate-200'; ?> border rounded-2xl font-black text-[10px] uppercase tracking-widest hover:bg-emerald-50 transition-all shadow-sm">Pending</a>
        <a href="?filter=Approved" class="px-6 py-3 <?php echo ($filter == 'Approved') ? 'bg-emerald-900 text-white' : 'bg-white text-slate-500 border-slate-200'; ?> border rounded-2xl font-black text-[10px] uppercase tracking-widest hover:bg-emerald-50 transition-all shadow-sm">Approved</a>
        <a href="?filter=Denied" class="px-6 py-3 <?php echo ($filter == 'Denied') ? 'bg-emerald-900 text-white' : 'bg-white text-slate-500 border-slate-200'; ?> border rounded-2xl font-black text-[10px] uppercase tracking-widest hover:bg-emerald-50 transition-all shadow-sm">Denied</a>
      </div>

      <!-- TABLE SECTION -->
      <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up delay-200">
        <div class="p-8 border-b border-slate-100 bg-emerald-50/50">
            <h3 class="font-black text-2xl text-slate-900 tracking-tighter">Application Registry</h3>
        </div>

        <div class="overflow-auto max-h-[600px]">
          <table class="w-full text-left border-collapse relative">
            <thead class="sticky top-0 bg-white z-10 shadow-sm">
              <tr>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Employee</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Leave Details</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Period</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Status</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if ($requests->num_rows > 0): ?>
                <?php while($row = $requests->fetch_assoc()): ?>
                  <tr class="hover:bg-slate-50 transition-colors group">
                    <td class="px-8 py-6">
                      <div class="flex items-center gap-4">
                        <?php $pfp = !empty($row['profile_image']) ? "../assets/uploads/pfp/".htmlspecialchars($row['profile_image']) : "https://api.dicebear.com/7.x/avataaars/svg?seed=".urlencode($row['username']); ?>
                        <img src="<?php echo $pfp; ?>" class="w-12 h-12 rounded-xl bg-slate-50 border border-slate-200 shadow-sm object-cover">
                        <div>
                          <p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($row['username']); ?></p>
                          <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5">Staff</p>
                        </div>
                      </div>
                    </td>
                    <td class="px-8 py-6">
                      <p class="text-sm font-black text-emerald-900"><?php echo htmlspecialchars($row['leave_type']); ?></p>
                      <p class="text-[10px] text-slate-500 font-bold mt-0.5 italic truncate max-w-[200px]">"<?php echo htmlspecialchars($row['reason']); ?>..."</p>
                    </td>
                    <td class="px-8 py-6">
                      <p class="font-black text-slate-900 text-sm"><?php echo date('M d', strtotime($row['start_date'])); ?> - <?php echo date('M d', strtotime($row['end_date'])); ?></p>
                      <p class="text-[9px] font-bold text-emerald-600 uppercase tracking-widest mt-0.5">Work Days</p>
                    </td>
                    <td class="px-8 py-6">
                      <?php 
                        $status_db = $row['status'];
                        $status_display = ($status_db == 'approved') ? 'Approved' : (($status_db == 'rejected') ? 'Denied' : 'Pending');
                        $color = ($status_db == 'approved') ? 'emerald' : (($status_db == 'rejected') ? 'red' : 'amber');
                      ?>
                      <span class="px-3 py-1.5 bg-<?php echo $color; ?>-100 text-<?php echo $color; ?>-800 rounded-lg text-[9px] font-black uppercase tracking-widest border border-<?php echo $color; ?>-200"><?php echo $status_display; ?></span>
                    </td>
                    <td class="px-8 py-6 text-right">
                      <div class="flex items-center justify-end gap-2">
                        <?php if ($status_db == 'pending'): ?>
                          <form method="POST" style="display:inline;">
                              <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                              <input type="hidden" name="action" value="approve">
                              <button type="submit" class="w-9 h-9 flex items-center justify-center rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-600 hover:bg-emerald-600 hover:text-white transition-all shadow-sm" title="Approve">
                                 <i class="fas fa-check text-xs"></i>
                              </button>
                          </form>
                          <button onclick="openDeclineModal(<?php echo $row['id']; ?>)" class="w-9 h-9 flex items-center justify-center rounded-xl bg-red-50 border border-red-100 text-red-600 hover:bg-red-600 hover:text-white transition-all shadow-sm" title="Deny">
                             <i class="fas fa-times text-xs"></i>
                          </button>
                        <?php endif; ?>

                        <button onclick="openModal('<?php echo addslashes($row['username']); ?>', '<?php echo ucfirst($row['leave_type']); ?>', '<?php echo addslashes($row['reason']); ?>', '<?php echo $row['start_date']; ?>', '<?php echo $row['end_date']; ?>', '<?php echo $row['attachment']; ?>')" 
                                class="w-9 h-9 flex items-center justify-center rounded-xl bg-slate-50 border border-slate-200 text-slate-400 hover:bg-slate-200 transition-all shadow-sm">
                           <i class="fas fa-eye text-xs"></i>
                        </button>
                      </div>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr><td colspan="5" class="px-8 py-10 text-center font-bold text-slate-400 italic">No leave records found.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </main>
  </div>

  <!-- DECLINE REASON MODAL -->
  <div id="declineModal" class="fixed inset-0 z-[110] hidden">
    <div class="absolute inset-0 bg-emerald-950/60 backdrop-blur-md" onclick="closeDeclineModal()"></div>
    <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-md p-4">
      <div class="bg-white rounded-[2.5rem] shadow-2xl border border-slate-100 overflow-hidden">
        <div class="p-8 border-b border-slate-100 bg-red-50/50 flex justify-between items-center">
            <h3 class="font-black text-xl text-red-900 tracking-tighter">Decline Request</h3>
            <button onclick="closeDeclineModal()" class="text-slate-400 hover:text-red-500 transition-colors"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" class="p-8 space-y-6">
            <input type="hidden" name="id" id="declineRequestId">
            <input type="hidden" name="action" value="deny">
            <div>
                <label class="text-[9px] font-black text-slate-400 uppercase tracking-widest ml-1">Reason for Denial</label>
                <textarea name="decline_reason" required placeholder="Tell the employee why this is declined..." 
                          class="w-full mt-2 bg-slate-50 border border-slate-200 focus:border-red-500 rounded-2xl py-4 px-5 text-xs font-bold text-slate-700 focus:outline-none transition-all h-32 resize-none shadow-inner"></textarea>
            </div>
            <div class="flex gap-3">
                <button type="button" onclick="closeDeclineModal()" class="flex-1 py-4 bg-slate-100 text-slate-500 rounded-2xl font-black text-[10px] uppercase tracking-widest hover:bg-slate-200 transition-all">Cancel</button>
                <button type="submit" class="flex-1 py-4 bg-red-600 text-white rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg shadow-red-200 hover:bg-red-700 transition-all">Confirm Denial</button>
            </div>
        </form>
      </div>
    </div>
  </div>

  <!-- DETAILS MODAL -->
  <div id="detailsModal" class="fixed inset-0 z-[100] hidden">
    <div class="absolute inset-0 bg-emerald-950/40 backdrop-blur-sm" onclick="closeModal()"></div>
    <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-lg p-4">
      <div class="bg-white rounded-[2.5rem] shadow-2xl border border-slate-100 overflow-hidden">
        <div class="p-8 border-b border-slate-100 bg-emerald-50/50 flex justify-between items-center">
            <h3 class="font-black text-xl text-slate-900 tracking-tighter">Request Details</h3>
            <button onclick="closeModal()" class="text-slate-400 hover:text-red-500 transition-colors"><i class="fas fa-times"></i></button>
        </div>
        <div class="p-10 space-y-8">
            <div class="grid grid-cols-2 gap-6">
                <div><span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Full Name</span><p id="modalName" class="font-black text-slate-900 mt-1"></p></div>
                <div><span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Leave Category</span><p id="modalType" class="font-black text-emerald-700 mt-1"></p></div>
            </div>
            <div><span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Requested Dates</span><p id="modalDates" class="font-black text-slate-900 mt-1"></p></div>
            <div><span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Reason Statement</span><p id="modalReason" class="text-xs text-slate-600 font-bold leading-relaxed mt-2 bg-slate-50 p-4 rounded-2xl border border-slate-100 italic"></p></div>
            <div id="modalAttachContainer" class="hidden">
                <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Document Evidence</span>
                <a id="modalDownload" href="#" target="_blank" class="flex items-center gap-3 mt-2 bg-emerald-50 text-emerald-700 px-5 py-3 rounded-2xl border border-emerald-100 hover:bg-emerald-100 transition-all text-[10px] font-black uppercase tracking-widest"><i class="fas fa-file-download"></i> View Full Attachment</a>
            </div>
        </div>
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

    function openDeclineModal(id) {
        document.getElementById('declineRequestId').value = id;
        document.getElementById('declineModal').classList.remove('hidden');
    }

    function closeDeclineModal() {
        document.getElementById('declineModal').classList.add('hidden');
    }

    function openModal(name, type, reason, start, end, attach) {
        document.getElementById('modalName').innerText = name;
        document.getElementById('modalType').innerText = type;
        document.getElementById('modalReason').innerText = reason;
        document.getElementById('modalDates').innerText = start + " — " + end;
        const attachBox = document.getElementById('modalAttachContainer');
        if(attach && attach !== 'null' && attach !== '') {
            attachBox.classList.remove('hidden');
            document.getElementById('modalDownload').href = "../assets/uploads/leaves/" + attach;
        } else { attachBox.classList.add('hidden'); }
        document.getElementById('detailsModal').classList.remove('hidden');
    }

    function closeModal() { document.getElementById('detailsModal').classList.add('hidden'); }
  </script>
</body>
</html>