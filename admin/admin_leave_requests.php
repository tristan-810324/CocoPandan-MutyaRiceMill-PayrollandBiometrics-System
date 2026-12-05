<?php
session_start();
require_once '../config/db.php';

// Security: Redirect to login if session is not active[cite: 11]
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// --- BACKEND: HANDLE ACTION (APPROVE/DENY) MIRRORING HR LOGIC ---[cite: 8]
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['id'])) {
    $request_id = $_POST['id'];
    $action = $_POST['action'];
    $reason_for_decline = $_POST['decline_reason'] ?? '';
    
    // Database uses lowercase per mutya.sql[cite: 2]
    $status = ($action == 'approve') ? 'approved' : 'rejected';
    $display_status = ($action == 'approve') ? 'Approved' : 'Denied';
    
    $update_stmt = $conn->prepare("UPDATE leave_requests SET status = ? WHERE id = ?");
    $update_stmt->bind_param("si", $status, $request_id);
    
    if ($update_stmt->execute()) {
        // Fetch info for notification[cite: 8]
        $info_stmt = $conn->prepare("SELECT user_id, leave_type FROM leave_requests WHERE id = ?");
        $info_stmt->bind_param("i", $request_id);
        $info_stmt->execute();
        $leave_info = $info_stmt->get_result()->fetch_assoc();

        if ($leave_info) {
            $emp_id = $leave_info['user_id'];
            $type = ucfirst($leave_info['leave_type']);
            
            // Construct notification message[cite: 8]
            $msg = "Your $type leave request has been $display_status by Admin.";
            if ($action == 'deny' && !empty($reason_for_decline)) {
                $msg .= " Reason: " . $reason_for_decline;
            }

            $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
            $notif_stmt->bind_param("is", $emp_id, $msg);
            $notif_stmt->execute();
        }
        
        header("Location: admin_leave_requests.php");
        exit();
    }
}

// --- BACKEND: FETCH ADMIN DATA ---[cite: 11]
$stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$admin_data = $stmt->get_result()->fetch_assoc();

$admin_pfp = !empty($admin_data['profile_image']) 
    ? "../assets/uploads/pfp/" . $admin_data['profile_image'] 
    : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . urlencode($admin_data['username'] ?? 'Admin');

// --- BACKEND: STATS CALCULATION ---[cite: 2, 11]
$pending_stmt = $conn->query("SELECT COUNT(*) as total FROM leave_requests WHERE status = 'pending'");
$pending_count = $pending_stmt->fetch_assoc()['total'] ?? 0;

$absent_stmt = $conn->query("SELECT COUNT(*) as total FROM leave_requests WHERE status = 'approved' AND CURDATE() BETWEEN start_date AND end_date");
$absences_today = $absent_stmt->fetch_assoc()['total'] ?? 0;

$total_employees_stmt = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'employee' AND is_active = 1");
$total_employees = $total_employees_stmt->fetch_assoc()['total'] ?? 1; 
$available_percent = round((($total_employees - $absences_today) / $total_employees) * 100);

// --- BACKEND: FETCH LEAVE REGISTRY ---[cite: 11]
$sql = "SELECT lr.*, u.username, u.profile_image, u.role as job_title 
        FROM leave_requests lr 
        JOIN users u ON lr.user_id = u.id 
        ORDER BY lr.created_at DESC";
$requests = $conn->query($sql);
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
        .pulse-green { animation: pulse-green 2s infinite; }
        @keyframes pulse-green { 0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); } 70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); } 100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); } }
    </style>
</head>

<body class="bg-[#F8FAFC] text-slate-800 antialiased relative">

    <!-- SIDEBAR[cite: 11] -->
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
            <a href="admin_reports.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-chart-bar w-5"></i> Reports</a>
            <a href="admin_schedule.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-alt w-5"></i> Shift Schedule</a>
            <a href="admin_leave_requests.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-door-open w-5"></i> Leave Requests</a>
        </nav>
        <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
            <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md">
                <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-emerald-950 font-bold text-xl shadow-inner overflow-hidden"><img src="<?php echo $admin_pfp; ?>" class="w-full h-full object-cover"></div>
                <div class="flex-1 overflow-hidden">
                    <p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($admin_data['username'] ?? 'Admin'); ?></p>
                    <p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($admin_data['role'] ?? 'Administrator'); ?></p>
                </div>
            </div>
            <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all flex items-center justify-center gap-2 border border-emerald-800/50 uppercase tracking-widest"><i class="fas fa-sign-out-alt"></i> <span>Log Out</span></a>
        </div>
    </aside>

    <!-- MAIN CONTENT[cite: 11] -->
    <div class="lg:ml-72 min-h-screen flex flex-col">
        <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
            <div class="flex items-center gap-4">
                <div class="relative w-80 hidden md:block group">
                    <input type="text" placeholder="Search leave records..." class="w-full bg-slate-50 border border-slate-200 focus:border-emerald-500 rounded-2xl py-3 px-5 pl-12 text-xs font-bold text-slate-700 focus:outline-none transition-all focus:bg-white shadow-sm hover:border-emerald-300">
                    <i class="fas fa-search absolute left-5 top-3.5 text-slate-400 text-xs group-focus-within:text-emerald-500 transition-colors"></i>
                </div>
            </div>
            <div class="flex items-center gap-6">
                <div class="flex items-center gap-3 bg-white px-4 py-2.5 rounded-full border border-emerald-200 shadow-sm">
                    <i class="fas fa-calendar-check text-emerald-500 text-xs"></i>
                    <span class="text-[10px] font-black text-emerald-800 uppercase tracking-widest leading-none"><?php echo str_pad($pending_count, 2, '0', STR_PAD_LEFT); ?> Pending Approvals</span>
                </div>
                <div class="w-10 h-10 bg-emerald-100 border border-emerald-200 rounded-xl flex items-center justify-center text-emerald-800 hover:bg-yellow-400 transition-colors cursor-pointer shadow-sm"><i class="fas fa-bell text-sm"></i></div>
            </div>
        </nav>

        <main class="p-8 flex-1">
            <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up show">
                <div>
                    <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3"><span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">Admin Panel</span></div>
                    <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Leave Requests</h1>
                </div>
            </header>

            <!-- STAT CARDS -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
                <div class="bg-emerald-950 p-8 rounded-[2.5rem] shadow-2xl border-4 border-emerald-900 flex flex-col justify-center text-white relative overflow-hidden group hover:-translate-y-1 transition-all duration-300 fade-in-up delay-100 show">
                    <div class="absolute -inset-10 bg-yellow-400/10 blur-[50px] rounded-full z-0 pointer-events-none"></div>
                    <i class="fas fa-users absolute -right-4 -bottom-4 text-white/5 text-8xl group-hover:scale-110 transition-transform duration-500 z-0"></i>
                    <div class="relative z-10 w-full">
                        <p class="text-[10px] font-black text-emerald-400/80 uppercase tracking-[0.2em] mb-2">Workforce Availability</p>
                        <p class="text-4xl md:text-5xl font-extrabold text-[#fef3c7] tracking-tighter"><?php echo $available_percent; ?>% <span class="text-2xl text-emerald-400 font-bold tracking-tight">Available</span></p>
                        <div class="flex items-center gap-2 mt-3"><span class="w-1.5 h-1.5 bg-yellow-400 rounded-full animate-pulse"></span><p class="text-[9px] text-yellow-400 font-black uppercase tracking-widest">Live Capacity Metrics</p></div>
                    </div>
                </div>

                <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex items-center gap-6 fade-in-up delay-200 group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200 show">
                    <div class="w-16 h-16 bg-amber-50 text-amber-600 rounded-3xl flex items-center justify-center text-2xl group-hover:scale-110 transition-transform"><i class="fas fa-hourglass-half"></i></div>
                    <div><p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Pending Action</p><p class="text-xl font-black text-slate-900 tracking-tight"><?php echo str_pad($pending_count, 2, '0', STR_PAD_LEFT); ?> Applications</p></div>
                </div>

                <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex items-center gap-6 fade-in-up delay-300 group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200 show">
                    <div class="w-16 h-16 bg-blue-50 text-blue-600 rounded-3xl flex items-center justify-center text-2xl group-hover:scale-110 transition-transform"><i class="fas fa-bed"></i></div>
                    <div><p class="text-[9px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Absences Today</p><p class="text-xl font-black text-slate-900 tracking-tight"><?php echo str_pad($absences_today, 2, '0', STR_PAD_LEFT); ?> Personnel</p></div>
                </div>
            </div>

            <!-- TABLE SECTION -->
            <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up delay-300 show">
                <div class="p-8 border-b border-slate-100 bg-emerald-50/50"><h3 class="font-black text-2xl text-slate-900 tracking-tighter">Leave Registry</h3></div>
                <div class="overflow-auto max-h-[500px]">
                    <table class="w-full text-left border-collapse relative">
                        <thead class="sticky top-0 bg-white z-10 shadow-sm">
                            <tr>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Employee</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Leave Type</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Inclusive Dates</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Admin Status</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($requests->num_rows > 0): ?>
                                <?php while($row = $requests->fetch_assoc()): ?>
                                    <tr class="hover:bg-slate-50 transition-colors group">
                                        <td class="px-8 py-6">
                                            <div class="flex items-center gap-4">
                                                <?php $pfp = !empty($row['profile_image']) ? "../assets/uploads/pfp/".$row['profile_image'] : "https://api.dicebear.com/7.x/avataaars/svg?seed=".urlencode($row['username']); ?>
                                                <img src="<?php echo $pfp; ?>" class="w-10 h-10 rounded-xl object-cover bg-slate-50 border border-slate-200 shadow-sm">
                                                <div><p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($row['username']); ?></p><p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($row['job_title']); ?></p></div>
                                            </div>
                                        </td>
                                        <td class="px-8 py-6"><p class="text-xs font-black text-emerald-900"><?php echo ucfirst($row['leave_type']); ?></p><p class="text-[10px] text-slate-500 font-bold mt-0.5">Filed: <?php echo date('M d', strtotime($row['created_at'])); ?></p></td>
                                        <td class="px-8 py-6"><p class="font-black text-slate-900 text-sm"><?php echo date('M d', strtotime($row['start_date'])); ?> - <?php echo date('M d', strtotime($row['end_date'])); ?></p></td>
                                        <td class="px-8 py-6">
                                            <?php 
                                                $status = $row['status'];
                                                $badge_color = ($status == 'approved') ? 'emerald' : (($status == 'rejected') ? 'red' : 'amber');
                                                $display_status = ($status == 'approved') ? 'Admin Approved' : (($status == 'rejected') ? 'Denied' : 'Pending Review');
                                            ?>
                                            <span class="px-3 py-1.5 bg-<?php echo $badge_color; ?>-100 text-<?php echo $badge_color; ?>-800 rounded-lg text-[9px] font-black uppercase tracking-widest border border-<?php echo $badge_color; ?>-200"><?php echo $display_status; ?></span>
                                        </td>
                                        <td class="px-8 py-6 text-right">
                                            <div class="flex items-center justify-end gap-2">
                                                <?php if($status == 'pending'): ?>
                                                    <form method="POST" style="display:inline;"><input type="hidden" name="id" value="<?php echo $row['id']; ?>"><input type="hidden" name="action" value="approve"><button type="submit" class="w-9 h-9 flex items-center justify-center rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-600 hover:bg-emerald-600 hover:text-white transition-all shadow-sm"><i class="fas fa-check text-xs"></i></button></form>
                                                    <button onclick="openDeclineModal(<?php echo $row['id']; ?>)" class="w-9 h-9 flex items-center justify-center rounded-xl bg-red-50 border border-red-100 text-red-600 hover:bg-red-600 hover:text-white transition-all shadow-sm"><i class="fas fa-times text-xs"></i></button>
                                                <?php endif; ?>
                                                <button onclick="openModal('<?php echo addslashes($row['username']); ?>', '<?php echo ucfirst($row['leave_type']); ?>', '<?php echo addslashes($row['reason']); ?>', '<?php echo $row['start_date']; ?>', '<?php echo $row['end_date']; ?>', '<?php echo $row['attachment']; ?>')" class="w-9 h-9 flex items-center justify-center rounded-xl bg-slate-50 border border-slate-200 text-slate-400 hover:bg-slate-200 hover:text-slate-700 transition-all shadow-sm"><i class="fas fa-eye text-xs"></i></button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- DECLINE REASON MODAL[cite: 8] -->
    <div id="declineModal" class="fixed inset-0 z-[110] hidden">
        <div class="absolute inset-0 bg-emerald-950/60 backdrop-blur-md" onclick="closeDeclineModal()"></div>
        <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-md p-4">
            <div class="bg-white rounded-[2.5rem] shadow-2xl border border-slate-100 overflow-hidden">
                <div class="p-8 border-b border-slate-100 bg-red-50/50 flex justify-between items-center"><h3 class="font-black text-xl text-red-900 tracking-tighter">Admin Decision</h3><button onclick="closeDeclineModal()" class="text-slate-400 hover:text-red-500"><i class="fas fa-times"></i></button></div>
                <form method="POST" class="p-8 space-y-6">
                    <input type="hidden" name="id" id="declineRequestId"><input type="hidden" name="action" value="deny">
                    <div><label class="text-[9px] font-black text-slate-400 uppercase tracking-widest ml-1">Reason for Denial</label><textarea name="decline_reason" required placeholder="Provide feedback to the employee..." class="w-full mt-2 bg-slate-50 border border-slate-200 focus:border-red-500 rounded-2xl py-4 px-5 text-xs font-bold text-slate-700 focus:outline-none transition-all h-32 resize-none shadow-inner"></textarea></div>
                    <div class="flex gap-3"><button type="button" onclick="closeDeclineModal()" class="flex-1 py-4 bg-slate-100 text-slate-500 rounded-2xl font-black text-[10px] uppercase tracking-widest hover:bg-slate-200">Cancel</button><button type="submit" class="flex-1 py-4 bg-red-600 text-white rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg hover:bg-red-700">Confirm Deny</button></div>
                </form>
            </div>
        </div>
    </div>

    <!-- DETAILS MODAL -->
    <div id="detailsModal" class="fixed inset-0 z-[100] hidden">
        <div class="absolute inset-0 bg-emerald-950/40 backdrop-blur-sm" onclick="closeModal()"></div>
        <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-lg p-4">
            <div class="bg-white rounded-[2.5rem] shadow-2xl border border-slate-100 overflow-hidden">
                <div class="p-8 border-b border-slate-100 bg-emerald-50/50 flex justify-between items-center"><h3 class="font-black text-xl text-slate-900 tracking-tighter">Application Details</h3><button onclick="closeModal()" class="text-slate-400 hover:text-red-500"><i class="fas fa-times"></i></button></div>
                <div class="p-10 space-y-8">
                    <div class="grid grid-cols-2 gap-6">
                        <div><span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Full Name</span><p id="modalName" class="font-black text-slate-900 mt-1"></p></div>
                        <div><span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Leave Category</span><p id="modalType" class="font-black text-emerald-700 mt-1"></p></div>
                    </div>
                    <div><span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Requested Dates</span><p id="modalDates" class="font-black text-slate-900 mt-1"></p></div>
                    <div><span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Reason Statement</span><p id="modalReason" class="text-xs text-slate-600 font-bold leading-relaxed mt-2 bg-slate-50 p-4 rounded-2xl border border-slate-100 italic"></p></div>
                    <div id="modalAttachContainer" class="hidden"><span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Document Evidence</span><a id="modalDownload" href="#" target="_blank" class="flex items-center gap-3 mt-2 bg-emerald-50 text-emerald-700 px-5 py-3 rounded-2xl border border-emerald-100 hover:bg-emerald-100 transition-all text-[10px] font-black uppercase tracking-widest"><i class="fas fa-file-download"></i> View Attachment</a></div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => { if (entry.isIntersecting) entry.target.classList.add('show'); });
            }, { threshold: 0.1 });
            document.querySelectorAll('.fade-in-up').forEach((el) => observer.observe(el));
        });

        function openDeclineModal(id) {
            document.getElementById('declineRequestId').value = id;
            document.getElementById('declineModal').classList.remove('hidden');
        }

        function closeDeclineModal() { document.getElementById('declineModal').classList.add('hidden'); }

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