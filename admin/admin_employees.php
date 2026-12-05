<?php
session_start();
// 1. Include the database connection
require_once('../config/db.php'); 

// 2. FETCH ADMIN DATA (Ensures sender identity is known)
$admin_id = $_SESSION['user_id'] ?? 1; 
$admin_stmt = $conn->prepare("SELECT username, role FROM users WHERE id = ?");
$admin_stmt->bind_param("i", $admin_id);
$admin_stmt->execute();
$admin_data = $admin_stmt->get_result()->fetch_assoc();

// 3. --- BACKEND HANDLERS ---

// HANDLE SEND MESSAGE
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_admin_message'])) {
    $emp_id = $_POST['employee_id'];
    $raw_message = trim($_POST['message']);

    if (!empty($raw_message)) {
        $sender_name = $admin_data['username'] ?? 'System Admin';
        $sender_role = strtoupper($admin_data['role'] ?? 'ADMIN');
        $formatted_message = $sender_name . " (" . $sender_role . "): " . $raw_message;

        $stmt = $conn->prepare("INSERT INTO notifications (user_id, message, is_read) VALUES (?, ?, 0)");
        $stmt->bind_param("is", $emp_id, $formatted_message);
        
        if ($stmt->execute()) {
            echo "<script>alert('Message sent successfully!'); window.location.href='admin_employees.php';</script>";
        }
    }
    exit();
}

// HANDLE UPDATE STAFF
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_staff'])) {
    $id = $_POST['employee_id'];
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $role = $_POST['role'];

    $update_stmt = $conn->prepare("UPDATE users SET username = ?, email = ?, role = ? WHERE id = ?");
    $update_stmt->bind_param("sssi", $username, $email, $role, $id);
    
    if ($update_stmt->execute()) {
        echo "<script>alert('Staff updated successfully!'); window.location.href='admin_employees.php';</script>";
    }
    exit();
}

// HANDLE SECURITY STATUS (Toggle Active/Inactive)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['toggle_status'])) {
    $id = $_POST['employee_id'];
    $new_status = $_POST['is_active'];

    $status_stmt = $conn->prepare("UPDATE users SET is_active = ? WHERE id = ?");
    $status_stmt->bind_param("ii", $new_status, $id);
    
    if ($status_stmt->execute()) {
        echo "<script>alert('Account status updated!'); window.location.href='admin_employees.php';</script>";
    }
    exit();
}

// 4. Handle Search Logic
$searchTerm = isset($_GET['search']) ? $_GET['search'] : '';
if (!empty($searchTerm)) {
    $searchQuery = "%$searchTerm%";
    $query = "SELECT * FROM users WHERE username LIKE ? OR id LIKE ? ORDER BY created_at DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $searchQuery, $searchQuery);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $query = "SELECT * FROM users ORDER BY created_at DESC";
    $result = $conn->query($query);
}
?>
<!DOCTYPE html>
<html lang="fil" class="scroll-smooth">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Management • Mutya Rice Mill</title>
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

    <!-- ALL MODALS ARE CENTERED USING flex items-center justify-center -->

    <!-- MESSAGE MODAL -->
    <div id="messageModal" class="fixed inset-0 z-[130] hidden items-center justify-center p-4 bg-emerald-950/60 backdrop-blur-sm">
        <div class="bg-white w-full max-w-md rounded-[2.5rem] p-10 shadow-2xl border border-emerald-100">
            <div class="flex justify-between items-center mb-8">
                <h2 class="text-2xl font-black text-slate-900 tracking-tighter">Direct Message</h2>
                <button type="button" onclick="toggleMessageModal()" class="text-slate-400 hover:text-red-500 transition-colors"><i class="fas fa-times"></i></button>
            </div>
            <form action="admin_employees.php" method="POST" class="space-y-5">
                <input type="hidden" name="employee_id" id="msg_emp_id">
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest" id="msg_recipient_name">To: Employee</p>
                <textarea name="message" required placeholder="Type message..." class="w-full bg-slate-50 border border-slate-200 px-5 py-4 rounded-2xl text-xs font-bold outline-none focus:border-emerald-500 h-32 resize-none"></textarea>
                <button type="submit" name="send_admin_message" class="w-full bg-emerald-900 text-white py-5 rounded-2xl font-black text-[10px] uppercase hover:bg-emerald-950 shadow-lg mt-4 flex items-center justify-center gap-2">
                    <i class="fas fa-paper-plane"></i> Send Admin Notice
                </button>
            </form>
        </div>
    </div>

    <!-- EDIT STAFF PROFILE MODAL (Centered like screenshot) -->
    <div id="editStaffModal" class="fixed inset-0 z-[140] hidden items-center justify-center p-4 bg-emerald-950/60 backdrop-blur-sm">
        <div class="bg-white w-full max-w-md rounded-[2.5rem] p-10 shadow-2xl border border-emerald-100 relative">
            <div class="flex justify-between items-center mb-8">
                <h2 class="text-2xl font-black text-slate-900 tracking-tighter">Edit Staff Profile</h2>
                <button type="button" onclick="toggleModal('editStaffModal')" class="text-slate-400 hover:text-red-500 transition-colors"><i class="fas fa-times"></i></button>
            </div>
            <form action="admin_employees.php" method="POST" class="space-y-5">
                <input type="hidden" name="employee_id" id="edit_emp_id">
                <div>
                    <input type="text" name="username" id="edit_username" required placeholder="Full Name" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-4 px-6 text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-500 transition-all shadow-sm">
                </div>
                <div>
                    <input type="email" name="email" id="edit_email" required placeholder="Email Address" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-4 px-6 text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-500 transition-all shadow-sm">
                </div>
                <div>
                    <select name="role" id="edit_role" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-4 px-6 text-xs font-bold text-slate-700 focus:outline-none focus:border-emerald-500 transition-all shadow-sm cursor-pointer">
                        <option value="employee">Employee</option>
                        <option value="hr">HR Personnel</option>
                        <option value="admin">Administrator</option>
                    </select>
                </div>
                <div class="pt-2">
                    <button type="submit" name="update_staff" class="w-full bg-[#064e3b] text-white py-4 rounded-xl text-[10px] font-black uppercase tracking-widest shadow-lg hover:bg-emerald-950 transition-all">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ACCOUNT SECURITY MODAL (Centered like screenshot) -->
    <div id="statusModal" class="fixed inset-0 z-[140] hidden items-center justify-center p-4 bg-emerald-950/60 backdrop-blur-sm">
        <div class="bg-white w-full max-w-md rounded-[2.5rem] p-10 shadow-2xl border border-red-100 text-center">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-shield-halved text-2xl"></i>
            </div>
            <h2 class="text-xl font-black text-slate-900 mb-6">Account Security</h2>
            <form action="admin_employees.php" method="POST" class="space-y-3">
                <input type="hidden" name="employee_id" id="status_emp_id">
                <select name="is_active" id="status_select" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-4 px-6 text-xs font-bold text-slate-700 outline-none mb-4 shadow-sm cursor-pointer">
                    <option value="1">Active (Allow Access)</option>
                    <option value="0">Inactive (Revoke Access)</option>
                </select>
                <button type="submit" name="toggle_status" class="w-full bg-red-600 text-white py-4 rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-red-700 shadow-lg">Confirm Status</button>
                <button type="button" onclick="toggleModal('statusModal')" class="w-full py-4 text-slate-400 text-[10px] font-black uppercase tracking-widest transition-colors hover:text-slate-600">Cancel</button>
            </form>
        </div>
    </div>

    <!-- ADD STAFF MODAL (Centered) -->
    <div id="addStaffModal" class="fixed inset-0 z-[100] hidden items-center justify-center p-4 bg-emerald-950/60 backdrop-blur-sm">
        <div class="bg-white w-full max-w-lg overflow-hidden text-left bg-white shadow-2xl rounded-[2.5rem] border border-emerald-100">
            <div class="bg-emerald-50 px-8 py-6 border-b border-emerald-100 flex justify-between items-center">
                <h3 class="text-xl font-black text-emerald-900 tracking-tighter">Register New Staff</h3>
                <button type="button" onclick="toggleModal('addStaffModal')" class="text-emerald-900 hover:text-red-500 transition-colors"><i class="fas fa-times"></i></button>
            </div>
            <form action="process_add_staff.php" method="POST" class="p-8 space-y-5">
                <div class="grid grid-cols-2 gap-4">
                    <input type="text" name="username" required placeholder="Full Username" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-3.5 px-5 text-xs font-bold text-slate-700 focus:outline-none transition-all shadow-sm">
                    <input type="email" name="email" required placeholder="Email Address" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-3.5 px-5 text-xs font-bold text-slate-700 focus:outline-none transition-all shadow-sm">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <input type="text" name="phone" placeholder="Phone Number" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-3.5 px-5 text-xs font-bold text-slate-700 focus:outline-none transition-all shadow-sm">
                    <select name="role" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-3.5 px-5 text-xs font-bold text-slate-700 focus:outline-none cursor-pointer shadow-sm">
                        <option value="employee">Employee / Staff</option>
                        <option value="hr">HR Personnel</option>
                        <option value="admin">Administrator</option>
                    </select>
                </div>
                <input type="password" name="password" required placeholder="Account Password" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-3.5 px-5 text-xs font-bold text-slate-700 focus:outline-none transition-all shadow-sm">
                <div class="pt-4 flex gap-3">
                    <button type="button" onclick="toggleModal('addStaffModal')" class="flex-1 py-4 text-[10px] font-black text-slate-400 uppercase tracking-widest hover:bg-slate-50 rounded-xl border border-transparent transition-all">Cancel</button>
                    <button type="submit" class="flex-1 bg-emerald-900 text-white py-4 rounded-xl text-[10px] font-black uppercase hover:bg-emerald-800 transition-all shadow-lg tracking-widest">Save Member</button>
                </div>
            </form>
        </div>
    </div>

    <!-- SIDEBAR -->
    <aside class="fixed inset-y-0 left-0 w-72 bg-emerald-950 text-white hidden lg:flex flex-col shadow-2xl z-50 border-r border-emerald-900/50">
        <div class="px-6 py-10 flex flex-col items-center justify-center border-b border-emerald-800/50 text-center relative overflow-hidden">
            <img src="../assets/uploads/pfp/Official%20Logo.png" class="w-32 h-32 object-contain drop-shadow-2xl mb-5">
            <span class="text-yellow-400 text-[9px] uppercase font-black tracking-[0.3em] bg-emerald-900/80 px-4 py-2 rounded-full border border-yellow-400/20 shadow-lg">Admin Portal</span>
        </div>

        <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
            <div class="pb-2 px-6"><p class="text-[10px] uppercase tracking-[0.2em] text-emerald-400/50 font-black">Main Menu</p></div>
            <a href="admin_dashboard.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-th-large w-5"></i> Dashboard</a>
            <a href="admin_employees.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-users w-5"></i> Employees</a>
            <a href="admin_attendance.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-fingerprint w-5"></i> Attendance</a>
            <a href="admin_payroll.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calculator w-5"></i> Payroll</a>
            <a href="admin_reports.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-chart-bar w-5"></i> Reports</a>
            <a href="admin_schedule.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-alt w-5"></i> Shift Schedule</a>
            <a href="admin_leave_requests.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-door-open w-5"></i> Leave Requests</a>
        </nav>

        <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
            <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md">
                <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-emerald-950 font-bold shadow-inner"><i class="fas fa-user-shield text-sm"></i></div>
                <div class="flex-1 overflow-hidden">
                    <p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($admin_data['username'] ?? 'Alex Polintan'); ?></p>
                    <p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($admin_data['role'] ?? 'Administrator'); ?></p>
                </div>
            </div>
            <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all flex items-center justify-center gap-2 border border-emerald-800/50 uppercase tracking-widest"><i class="fas fa-sign-out-alt"></i> Log Out</a>
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <div class="lg:ml-72 min-h-screen flex flex-col">
        <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
            <div class="relative w-80 group">
                <input type="text" id="employeeSearch" value="<?php echo htmlspecialchars($searchTerm); ?>" oninput="handleSearch()" placeholder="Search employees by name or ID..." class="w-full bg-slate-50 border border-slate-200 focus:border-emerald-500 rounded-2xl py-3 px-12 text-xs font-bold text-slate-700 focus:outline-none transition-all focus:bg-white shadow-sm">
                <i class="fas fa-search absolute left-5 top-3.5 text-slate-400 text-xs transition-colors"></i>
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
                    <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3"><span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">Admin Panel</span></div>
                    <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Employee Management</h1>
                </div>
                <button onclick="toggleModal('addStaffModal')" class="bg-yellow-400 text-emerald-950 px-6 py-3.5 rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg hover:bg-yellow-300 transition-all border border-yellow-200">
                    <i class="fas fa-user-plus text-sm"></i> Add New Staff
                </button>
            </header>

            <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up delay-100">
                <div class="p-8 border-b border-slate-100 bg-emerald-50/50">
                    <h3 class="font-black text-2xl text-slate-900 tracking-tighter">Staff Directory</h3>
                </div>

                <div class="overflow-auto max-h-[600px]">
                    <table class="w-full text-left border-collapse relative">
                        <thead class="sticky top-0 bg-white z-10 shadow-sm">
                            <tr>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Full Name & ID</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Position & Role</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">System Access</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Account Status</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($result && $result->num_rows > 0): ?>
                                <?php while($row = $result->fetch_assoc()): ?>
                                <tr class="hover:bg-slate-50 transition-colors group">
                                    <td class="px-8 py-6">
                                        <div class="flex items-center gap-4">
                                            <img src="../assets/uploads/pfp/<?php echo !empty($row['profile_image']) ? $row['profile_image'] : 'default_pfp.svg'; ?>" class="w-12 h-12 rounded-xl bg-emerald-50 border border-emerald-100 shadow-sm object-cover">
                                            <div>
                                                <p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($row['username']); ?></p>
                                                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5">ID: #MUT-2026-<?php echo str_pad($row['id'], 3, '0', STR_PAD_LEFT); ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-8 py-6">
                                        <p class="text-xs font-black text-emerald-900 uppercase"><?php echo htmlspecialchars($row['role']); ?></p>
                                        <p class="text-[10px] text-slate-500 font-bold uppercase tracking-widest mt-0.5">General Staff</p>
                                    </td>
                                    <td class="px-8 py-6">
                                        <span class="px-3 py-1.5 bg-emerald-100 text-emerald-800 rounded-lg text-[9px] font-black uppercase tracking-widest border border-emerald-200"><?php echo $row['role'] == 'admin' ? 'Full Admin' : 'Portal Access'; ?></span>
                                    </td>
                                    <td class="px-8 py-6">
                                        <div class="flex items-center gap-2">
                                            <div class="w-2 h-2 rounded-full <?php echo $row['is_active'] ? 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.5)]' : 'bg-red-500'; ?>"></div>
                                            <span class="text-[10px] font-black text-emerald-700 uppercase tracking-widest"><?php echo $row['is_active'] ? 'Active' : 'Inactive'; ?></span>
                                        </div>
                                    </td>
                                    <td class="px-8 py-6 text-right">
                                        <div class="flex items-center justify-end gap-2">
                                            <button onclick="openMessageModal(<?php echo $row['id']; ?>, '<?php echo addslashes($row['username']); ?>')" class="w-9 h-9 flex items-center justify-center rounded-xl bg-purple-50 border border-purple-200 text-purple-600 hover:bg-purple-600 hover:text-white transition-all shadow-sm" title="Send Message">
                                                <i class="fas fa-envelope text-xs"></i>
                                            </button>
                                            <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($row)); ?>)" class="w-9 h-9 flex items-center justify-center rounded-xl bg-slate-50 border border-slate-200 text-slate-400 hover:bg-emerald-50 hover:text-emerald-600 transition-all shadow-sm" title="Edit Profile">
                                                <i class="fas fa-user-edit text-xs"></i>
                                            </button>
                                            <button onclick="openStatusModal(<?php echo $row['id']; ?>, <?php echo $row['is_active']; ?>)" class="w-9 h-9 flex items-center justify-center rounded-xl bg-slate-50 border border-slate-200 text-slate-400 hover:bg-red-50 hover:text-red-500 transition-all shadow-sm" title="Account Security">
                                                <i class="fas fa-shield-halved text-xs"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="p-10 text-center font-bold text-slate-400 italic">No records found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script>
        function toggleModal(id) { 
            const modal = document.getElementById(id);
            modal.classList.toggle('hidden');
            if (!modal.classList.contains('hidden')) {
                modal.classList.add('flex');
            } else {
                modal.classList.remove('flex');
            }
        }
        
        function toggleMessageModal() {
            const modal = document.getElementById('messageModal');
            modal.classList.toggle('hidden');
            modal.classList.toggle('flex');
        }
        
        function openMessageModal(id, name) {
            document.getElementById('msg_emp_id').value = id;
            document.getElementById('msg_recipient_name').textContent = "To: " + name;
            toggleMessageModal();
        }
        
        function openEditModal(row) {
            document.getElementById('edit_emp_id').value = row.id;
            document.getElementById('edit_username').value = row.username;
            document.getElementById('edit_email').value = row.email;
            document.getElementById('edit_role').value = row.role;
            toggleModal('editStaffModal');
        }
        
        function openStatusModal(id, status) {
            document.getElementById('status_emp_id').value = id;
            document.getElementById('status_select').value = status;
            toggleModal('statusModal');
        }

        let debounceTimer;
        function handleSearch() {
            const val = document.getElementById('employeeSearch').value;
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                window.location.href = `admin_employees.php?search=${encodeURIComponent(val)}`;
            }, 500);
        }

        document.addEventListener("DOMContentLoaded", () => {
            document.querySelectorAll('.fade-in-up').forEach(el => el.classList.add('show'));
        });
    </script>
</body>
</html>