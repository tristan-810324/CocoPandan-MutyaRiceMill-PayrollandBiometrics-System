<?php
session_start();
require_once '../config/db.php';

// 1. FETCH HR DATA FIRST (Ensures we have the name before sending the message)
$hr_id = $_SESSION['user_id'] ?? 2; 
$hr_stmt = $conn->prepare("SELECT username, role FROM users WHERE id = ?");
$hr_stmt->bind_param("i", $hr_id);
$hr_stmt->execute();
$hr_data = $hr_stmt->get_result()->fetch_assoc();

// 2. HANDLE SEND MESSAGE
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_direct_message'])) {
    $emp_id = $_POST['employee_id'];
    $raw_message = trim($_POST['message']);

    if (!empty($raw_message)) {
        // Retrieve real name and position from the fetched $hr_data
        $sender_name = $hr_data['username'] ?? 'HR Admin';
        $sender_role = strtoupper($hr_data['role'] ?? 'HR');
        
        // Format exactly as requested: Erica Franco (HR): hi po hihi
        $formatted_message = $sender_name . " (" . $sender_role . "): " . $raw_message;

        $stmt = $conn->prepare("INSERT INTO notifications (user_id, message, is_read) VALUES (?, ?, 0)");
        $stmt->bind_param("is", $emp_id, $formatted_message);
        
        if ($stmt->execute()) {
            echo "<script>alert('Message sent successfully!'); window.location.href='hr_employees.php';</script>";
        } else {
            echo "<script>alert('Error sending message.');</script>";
        }
    }
    exit();
}

// --- BACKEND: HANDLE SEND MESSAGE ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_direct_message'])) {
    $emp_id = $_POST['employee_id'];
    $raw_message = trim($_POST['message']);

    if (!empty($raw_message)) {
        // Fetch Sender's details (Name and Position)
        // Note: $hr_data is defined later in your script, but because this is a POST 
        // request to the same file, we use the logic already in the file.
        $sender_name = $hr_data['username'] ?? 'HR Admin';
        $sender_role = strtoupper($hr_data['role'] ?? 'HR Manager');
        
        // Format the message to include the sender's identity
        $formatted_message = "FROM: " . $sender_name . " (" . $sender_role . ")\n" . $raw_message;

        // Inserts into notifications table as defined in pogi.sql
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, message, is_read) VALUES (?, ?, 0)");
        $stmt->bind_param("is", $emp_id, $formatted_message);
        
        if ($stmt->execute()) {
            echo "<script>alert('Message sent to employee successfully!'); window.location.href='hr_employees.php';</script>";
        } else {
            echo "<script>alert('Error sending message.');</script>";
        }
    }
    exit();
}

// --- BACKEND: HANDLE ADD NEW EMPLOYEE ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_employee'])) {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $role = 'employee';

    $checkEmail = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $checkEmail->bind_param("s", $email);
    $checkEmail->execute();
    $res = $checkEmail->get_result();
    
    if ($res->num_rows > 0) {
        echo "<script>alert('Error: Email already exists.');</script>";
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO users (username, email, password, role, is_verified, is_active) VALUES (?, ?, ?, ?, 1, 1)");
        $stmt->bind_param("ssss", $username, $email, $hashed_password, $role);
        
        if ($stmt->execute()) {
            echo "<script>alert('Employee added successfully!'); window.location.href='hr_employees.php';</script>";
            exit();
        }
    }
}

// --- BACKEND: HANDLE UPDATE EMPLOYEE ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_employee'])) {
    $id = $_POST['employee_id'];
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $status = $_POST['is_active'];

    $update_stmt = $conn->prepare("UPDATE users SET username = ?, email = ?, is_active = ? WHERE id = ? AND role = 'employee'");
    $update_stmt->bind_param("ssii", $username, $email, $status, $id);
    
    if ($update_stmt->execute()) {
        echo "<script>alert('Employee updated successfully!'); window.location.href='hr_employees.php';</script>";
        exit();
    }
}

// --- BACKEND: HANDLE REMOVE/FIRE EMPLOYEE ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['remove_employee'])) {
    $id = $_POST['employee_id'];
    $removal_type = $_POST['removal_type']; 
    $reason = $_POST['termination_reason'] ?? '';

    if ($removal_type === 'fire') {
        $stmt = $conn->prepare("UPDATE users SET is_active = 0 WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            $msg = "Your employment has been terminated. Reason: " . $reason;
            $notif = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
            $notif->bind_param("is", $id, $msg);
            $notif->execute();
            echo "<script>alert('Employee account deactivated and notified.'); window.location.href='hr_employees.php';</script>";
        }
    } else {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'employee'");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            echo "<script>alert('Resignation processed. Employee removed.'); window.location.href='hr_employees.php';</script>";
        }
    }
    exit();
}

// --- BACKEND: FETCH DATA ---
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sql = "SELECT id, username, email, created_at, profile_image, is_active FROM users WHERE role = 'employee'";
if (!empty($search)) {
    $sql .= " AND (username LIKE ? OR email LIKE ? OR id LIKE ?)";
    $stmt_employees = $conn->prepare($sql);
    $search_param = "%$search%";
    $stmt_employees->bind_param("sss", $search_param, $search_param, $search_param);
} else { $stmt_employees = $conn->prepare($sql); }
$stmt_employees->execute();
$employees = $stmt_employees->get_result();

// Fetch HR Manager data
$hr_id = $_SESSION['user_id'] ?? 2; 
$hr_stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$hr_stmt->bind_param("i", $hr_id);
$hr_stmt->execute();
$hr_data = $hr_stmt->get_result()->fetch_assoc();

$hr_pfp = !empty($hr_data['profile_image']) 
    ? "../assets/uploads/pfp/" . $hr_data['profile_image'] 
    : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . ($hr_data['username'] ?? 'Admin');
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">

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
        .modal-overlay { background: rgba(0, 0, 0, 0.6); backdrop-filter: blur(4px); }
        .pulse-green { animation: pulse 2s infinite; }
        @keyframes pulse { 0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); } 70% { transform: scale(1); box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); } 100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); } }
    </style>
</head>

<body class="bg-[#F8FAFC] text-slate-800 antialiased relative">

    <!-- ATTENDANCE LOG MODAL -->
    <div id="logModal" class="fixed inset-0 z-[120] hidden items-center justify-center p-4 modal-overlay">
        <div class="bg-white w-full max-w-4xl rounded-[2.5rem] p-10 shadow-2xl border border-emerald-100 max-h-[85vh] overflow-hidden flex flex-col">
            <div class="flex justify-between items-center mb-8 shrink-0">
                <div>
                    <h2 class="text-2xl font-black text-slate-900 tracking-tighter" id="log_emp_name">Employee Log</h2>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Attendance & Leave History</p>
                </div>
                <button type="button" onclick="toggleLogModal()" class="text-slate-400 hover:text-red-500 transition-colors"><i class="fas fa-times"></i></button>
            </div>
            
            <div class="flex-1 overflow-y-auto pr-2 space-y-8">
                <section>
                    <h3 class="text-xs font-black text-emerald-800 uppercase tracking-[0.2em] mb-4 flex items-center gap-2"><i class="fas fa-clock"></i> Attendance Records</h3>
                    <div class="bg-slate-50 rounded-2xl border border-slate-200 overflow-hidden">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-100 border-b border-slate-200">
                                <tr>
                                    <th class="px-5 py-3 font-black text-slate-500 uppercase">Date</th>
                                    <th class="px-5 py-3 font-black text-slate-500 uppercase">Time In</th>
                                    <th class="px-5 py-3 font-black text-slate-500 uppercase">Time Out</th>
                                    <th class="px-5 py-3 font-black text-slate-500 uppercase text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody id="att_log_body" class="divide-y divide-slate-200"></tbody>
                        </table>
                    </div>
                </section>

                <section>
                    <h3 class="text-xs font-black text-amber-800 uppercase tracking-[0.2em] mb-4 flex items-center gap-2"><i class="fas fa-calendar-alt"></i> Leave History</h3>
                    <div class="bg-slate-50 rounded-2xl border border-slate-200 overflow-hidden">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-100 border-b border-slate-200">
                                <tr>
                                    <th class="px-5 py-3 font-black text-slate-500 uppercase">Leave Type</th>
                                    <th class="px-5 py-3 font-black text-slate-500 uppercase">Duration</th>
                                    <th class="px-5 py-3 font-black text-slate-500 uppercase text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody id="leave_log_body" class="divide-y divide-slate-200"></tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <!-- MESSAGE EMPLOYEE MODAL -->
    <div id="messageModal" class="fixed inset-0 z-[130] hidden items-center justify-center p-4 modal-overlay">
        <div class="bg-white w-full max-w-md rounded-[2.5rem] p-10 shadow-2xl border border-emerald-100">
            <div class="flex justify-between items-center mb-8">
                <div>
                    <h2 class="text-2xl font-black text-slate-900 tracking-tighter">Direct Message</h2>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest" id="msg_recipient_name">To: Employee</p>
                </div>
                <button type="button" onclick="toggleMessageModal()" class="text-slate-400 hover:text-red-500 transition-colors"><i class="fas fa-times"></i></button>
            </div>
            <form action="hr_employees.php" method="POST" class="space-y-5">
                <input type="hidden" name="employee_id" id="msg_emp_id">
                <div>
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Message Content</label>
                    <textarea name="message" required placeholder="Type your message here..." 
                        class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-4 rounded-2xl text-xs font-bold outline-none focus:border-emerald-500 h-32 resize-none"></textarea>
                </div>
                <button type="submit" name="send_direct_message" class="w-full bg-emerald-900 text-white py-5 rounded-2xl font-black text-[10px] uppercase tracking-widest hover:bg-emerald-950 transition-all shadow-lg mt-4 flex items-center justify-center gap-2">
                    <i class="fas fa-paper-plane"></i> Send Notification
                </button>
            </form>
        </div>
    </div>

    <!-- ADD EMPLOYEE MODAL -->
    <div id="addModal" class="fixed inset-0 z-[100] hidden items-center justify-center p-4 modal-overlay">
        <div class="bg-white w-full max-w-md rounded-[2.5rem] p-10 shadow-2xl border border-emerald-100">
            <div class="flex justify-between items-center mb-8">
                <h2 class="text-2xl font-black text-slate-900 tracking-tighter">New Employee</h2>
                <button type="button" onclick="toggleModal()" class="text-slate-400 hover:text-red-500 transition-colors"><i class="fas fa-times"></i></button>
            </div>
            <form action="hr_employees.php" method="POST" class="space-y-5">
                <div>
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Full Name</label>
                    <input type="text" name="username" required class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-4 rounded-2xl text-xs font-bold outline-none focus:border-emerald-500">
                </div>
                <div>
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Email</label>
                    <input type="email" name="email" required class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-4 rounded-2xl text-xs font-bold outline-none focus:border-emerald-500">
                </div>
                <div>
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Temporary Password</label>
                    <input type="password" name="password" required class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-4 rounded-2xl text-xs font-bold outline-none focus:border-emerald-500">
                </div>
                <button type="submit" name="add_employee" class="w-full bg-emerald-900 text-white py-5 rounded-2xl font-black text-[10px] uppercase tracking-widest hover:bg-emerald-950 transition-all shadow-lg mt-4">Create Account</button>
            </form>
        </div>
    </div>

    <!-- EDIT EMPLOYEE MODAL -->
    <div id="editModal" class="fixed inset-0 z-[100] hidden items-center justify-center p-4 modal-overlay">
        <div class="bg-white w-full max-w-md rounded-[2.5rem] p-10 shadow-2xl border border-emerald-100">
            <div class="flex justify-between items-center mb-8">
                <h2 class="text-2xl font-black text-slate-900 tracking-tighter">Edit Employee</h2>
                <button type="button" onclick="toggleEditModal()" class="text-slate-400 hover:text-red-500 transition-colors"><i class="fas fa-times"></i></button>
            </div>
            <form action="hr_employees.php" method="POST" class="space-y-5">
                <input type="hidden" name="employee_id" id="edit_id">
                <div>
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Full Name</label>
                    <input type="text" name="username" id="edit_username" required class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-4 rounded-2xl text-xs font-bold outline-none focus:border-emerald-500">
                </div>
                <div>
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Email</label>
                    <input type="email" name="email" id="edit_email" required class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-4 rounded-2xl text-xs font-bold outline-none focus:border-emerald-500">
                </div>
                <div>
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Status</label>
                    <select name="is_active" id="edit_status" class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-4 rounded-2xl text-xs font-bold outline-none focus:border-emerald-500">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
                <button type="submit" name="update_employee" class="w-full bg-emerald-900 text-white py-5 rounded-2xl font-black text-[10px] uppercase tracking-widest hover:bg-emerald-950 transition-all shadow-lg mt-4">Save Changes</button>
            </form>
        </div>
    </div>

    <!-- REMOVE/FIRE MODAL -->
    <div id="removeModal" class="fixed inset-0 z-[110] hidden items-center justify-center p-4 modal-overlay">
        <div class="bg-white w-full max-w-md rounded-[2.5rem] p-10 shadow-2xl border border-red-100">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-2xl font-black text-slate-900 tracking-tighter">Remove Employee</h2>
                <button type="button" onclick="toggleRemoveModal()" class="text-slate-400 hover:text-red-500"><i class="fas fa-times"></i></button>
            </div>
            <form action="hr_employees.php" method="POST" class="space-y-6">
                <input type="hidden" name="employee_id" id="remove_id">
                <div>
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Removal Type</label>
                    <select name="removal_type" id="removal_type" onchange="toggleFireReason()" class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-4 rounded-2xl text-xs font-bold outline-none focus:border-red-500">
                        <option value="resign">Resignation (Permanent Delete)</option>
                        <option value="fire">Termination (Deactivate Account)</option>
                    </select>
                </div>
                <div id="fireReasonContainer" class="hidden">
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Termination Reason</label>
                    <textarea name="termination_reason" placeholder="Explain why..." class="w-full mt-2 bg-slate-50 border border-slate-200 px-5 py-4 rounded-2xl text-xs font-bold outline-none focus:border-red-500 h-24 resize-none"></textarea>
                </div>
                <button type="submit" name="remove_employee" class="w-full bg-red-600 text-white py-5 rounded-2xl font-black text-[10px] uppercase tracking-widest hover:bg-red-700 transition-all shadow-lg">Confirm Removal</button>
            </form>
        </div>
    </div>

    <!-- SIDEBAR -->
    <aside class="fixed inset-y-0 left-0 w-72 bg-emerald-950 text-white hidden lg:flex flex-col shadow-2xl z-50 border-r border-emerald-900/50">
        <div class="px-6 py-10 flex flex-col items-center justify-center border-b border-emerald-800/50 text-center relative">
            <img src="../assets/uploads/pfp/Official%20Logo.png" class="w-32 h-32 object-contain mb-5">
            <span class="text-yellow-400 text-[9px] uppercase font-black tracking-[0.3em] bg-emerald-900/80 px-4 py-2 rounded-full border border-yellow-400/20 shadow-lg">HR Portal</span>
        </div>
        <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
            <a href="hr_dashboard.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-tachometer-alt w-5"></i> Dashboard</a>
            <a href="hr_employees.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-users w-5"></i> Employees</a>
            <a href="hr_Approval.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-user-check w-5"></i> Account Approval</a>
            <a href="hr_attendance.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-fingerprint w-5"></i> Attendance</a>
            <a href="hr_leave_requests.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-check w-5"></i> Leave Requests</a>
            <a href="hr_payroll.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calculator w-5"></i> Payroll</a>
            <a href="hr_reports.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-chart-bar w-5"></i> Reports</a>

        </nav>
        <div class="p-6 mt-auto bg-emerald-900/20 border-t border-emerald-800/50">
            <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md">
                <img src="<?php echo $hr_pfp; ?>" class="w-10 h-10 rounded-xl object-cover bg-emerald-800 shadow-inner">
                <div class="flex-1 overflow-hidden">
                    <p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($hr_data['username'] ?? 'Admin'); ?></p>
                    <p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($hr_data['role'] ?? 'HR Manager'); ?></p>
                </div>
            </div>
            <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all flex items-center justify-center gap-2 border border-emerald-800/50 uppercase tracking-widest"><i class="fas fa-sign-out-alt"></i> Log Out</a>
        </div>
    </aside>

    <div class="lg:ml-72 min-h-screen flex flex-col">
        <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
            <form action="hr_employees.php" method="GET" class="relative w-80 group">
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search name or email..." class="w-full bg-slate-50 border border-slate-200 focus:border-emerald-500 rounded-2xl py-3 px-12 text-xs font-bold outline-none transition-all focus:bg-white shadow-sm hover:border-emerald-300">
                <i class="fas fa-search absolute left-5 top-3.5 text-slate-400 text-xs group-focus-within:text-emerald-500"></i>
            </form>
            <div class="flex items-center gap-3 bg-emerald-50 px-4 py-2.5 rounded-full border border-emerald-200">
                <div class="w-2 h-2 bg-emerald-500 rounded-full pulse-green"></div>
                <span class="text-[10px] font-black text-emerald-800 uppercase tracking-widest leading-none">Live System</span>
            </div>
        </nav>

        <main class="p-8 flex-1">
            <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up">
                <div>
                    <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3">
                        <span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">HR Workspace</span>
                    </div>
                    <h1 class="text-4xl font-black text-slate-900 tracking-tighter leading-none">Employee Dashboard</h1>
                </div>
                <button onclick="toggleModal()" class="bg-emerald-900 text-white px-6 py-4 rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg hover:bg-emerald-950 transition-all border border-emerald-800 flex items-center gap-2">
                    <i class="fas fa-user-plus text-sm"></i> Add New Employee
                </button>
            </header>

            <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up show">
                <div class="overflow-auto max-h-[600px]">
                    <table class="w-full text-left border-collapse">
                        <thead class="sticky top-0 bg-white z-10 shadow-sm border-b border-slate-100">
                            <tr>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest">Employee Details</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest">Hire Date</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($employees->num_rows > 0): ?>
                                <?php while($row = $employees->fetch_assoc()): ?>
                                    <tr class="hover:bg-slate-50 transition-colors group">
                                        <td class="px-8 py-6">
                                            <div class="flex items-center gap-4">
                                                <?php $pfp = !empty($row['profile_image']) ? "../assets/uploads/pfp/".htmlspecialchars($row['profile_image']) : "https://api.dicebear.com/7.x/avataaars/svg?seed=".urlencode($row['username']); ?>
                                                <img src="<?php echo $pfp; ?>" class="w-12 h-12 rounded-xl border border-emerald-100 object-cover shadow-sm">
                                                <div>
                                                    <p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($row['username']); ?></p>
                                                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($row['email']); ?></p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-8 py-6"><p class="text-sm font-bold text-slate-600 italic"><?php echo date('M d, Y', strtotime($row['created_at'])); ?></p></td>
                                        <td class="px-8 py-6 text-right">
                                            <div class="flex justify-end gap-2">
                                                <!-- MESSAGE BUTTON -->
                                                <button onclick="openMessageModal(<?php echo $row['id']; ?>, '<?php echo addslashes($row['username']); ?>')" class="w-9 h-9 bg-purple-50 text-purple-600 rounded-xl hover:bg-purple-600 hover:text-white transition-all shadow-sm" title="Send Message">
                                                    <i class="fas fa-envelope text-xs"></i>
                                                </button>
                                                <!-- ATTENDANCE LOG BUTTON -->
                                                <button onclick="viewEmployeeLogs(<?php echo $row['id']; ?>, '<?php echo addslashes($row['username']); ?>')" class="w-9 h-9 bg-emerald-50 text-emerald-600 rounded-xl hover:bg-emerald-600 hover:text-white transition-all shadow-sm" title="View History"><i class="fas fa-list-check text-xs"></i></button>
                                                <!-- EDIT BUTTON -->
                                                <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($row)); ?>)" class="w-9 h-9 bg-blue-50 text-blue-600 rounded-xl hover:bg-blue-600 hover:text-white transition-all shadow-sm" title="Edit"><i class="fas fa-edit text-xs"></i></button>
                                                <!-- REMOVE BUTTON -->
                                                <button onclick="openRemoveModal(<?php echo $row['id']; ?>)" class="w-9 h-9 bg-red-50 text-red-600 rounded-xl hover:bg-red-600 hover:text-white transition-all shadow-sm" title="Remove"><i class="fas fa-trash-alt text-xs"></i></button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="3" class="px-8 py-10 text-center font-bold text-slate-400 italic">No employees found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script>
        // MESSAGE MODAL LOGIC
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

        // LOG MODAL LOGIC
        function toggleLogModal() {
            const modal = document.getElementById('logModal');
            modal.classList.toggle('hidden');
            modal.classList.toggle('flex');
        }

        async function viewEmployeeLogs(id, name) {
            document.getElementById('log_emp_name').textContent = name + "'s History";
            const attBody = document.getElementById('att_log_body');
            const leaveBody = document.getElementById('leave_log_body');
            
            attBody.innerHTML = '<tr><td colspan="4" class="p-5 text-center text-slate-400">Loading...</td></tr>';
            leaveBody.innerHTML = '<tr><td colspan="3" class="p-5 text-center text-slate-400">Loading...</td></tr>';
            
            toggleLogModal();

            try {
                const response = await fetch(`hr_employees.php?fetch_log=${id}`);
                const data = await response.json();

                attBody.innerHTML = data.attendance.length ? data.attendance.map(a => `
                    <tr class="hover:bg-white transition-colors">
                        <td class="px-5 py-4 font-bold text-slate-700">${new Date(a.log_date).toLocaleDateString()}</td>
                        <td class="px-5 py-4 text-slate-500">${a.time_in ? new Date(a.time_in).toLocaleTimeString([], {hour:'2-digit', minute:'2-digit'}) : '--'}</td>
                        <td class="px-5 py-4 text-slate-500">${a.time_out ? new Date(a.time_out).toLocaleTimeString([], {hour:'2-digit', minute:'2-digit'}) : '--'}</td>
                        <td class="px-5 py-4 text-right"><span class="px-2 py-1 rounded-lg text-[9px] font-black uppercase ${a.status==='Late'?'bg-orange-100 text-orange-700':'bg-emerald-100 text-emerald-700'}">${a.status}</span></td>
                    </tr>
                `).join('') : '<tr><td colspan="4" class="p-5 text-center text-slate-400">No records</td></tr>';

                leaveBody.innerHTML = data.leaves.length ? data.leaves.map(l => `
                    <tr class="hover:bg-white transition-colors">
                        <td class="px-5 py-4 font-bold text-slate-700 uppercase tracking-tighter italic">${l.leave_type}</td>
                        <td class="px-5 py-4 text-slate-500">${new Date(l.start_date).toLocaleDateString()} - ${new Date(l.end_date).toLocaleDateString()}</td>
                        <td class="px-5 py-4 text-right"><span class="px-2 py-1 rounded-lg text-[9px] font-black uppercase ${l.status==='approved'?'bg-emerald-100 text-emerald-700':(l.status==='pending'?'bg-amber-100 text-amber-700':'bg-red-100 text-red-700')}">${l.status}</span></td>
                    </tr>
                `).join('') : '<tr><td colspan="3" class="p-5 text-center text-slate-400">No records</td></tr>';
            } catch (err) { attBody.innerHTML = '<tr><td colspan="4" class="p-5 text-center text-red-500">Error loading data</td></tr>'; }
        }

        // STANDARD MODAL LOGIC
        function toggleModal() { const m = document.getElementById('addModal'); m.classList.toggle('hidden'); m.classList.toggle('flex'); }
        function toggleEditModal() { const m = document.getElementById('editModal'); m.classList.toggle('hidden'); m.classList.toggle('flex'); }
        function openEditModal(emp) {
            document.getElementById('edit_id').value = emp.id;
            document.getElementById('edit_username').value = emp.username;
            document.getElementById('edit_email').value = emp.email;
            document.getElementById('edit_status').value = emp.is_active;
            toggleEditModal();
        }
        function toggleRemoveModal() { const m = document.getElementById('removeModal'); m.classList.toggle('hidden'); m.classList.toggle('flex'); }
        function openRemoveModal(id) { document.getElementById('remove_id').value = id; toggleRemoveModal(); }
        function toggleFireReason() {
            const type = document.getElementById('removal_type').value;
            const container = document.getElementById('fireReasonContainer');
            if(type === 'fire') container.classList.remove('hidden');
            else container.classList.add('hidden');
        }

        document.addEventListener("DOMContentLoaded", () => {
            document.querySelectorAll('.fade-in-up').forEach(el => el.classList.add('show'));
        });
    </script>
</body>
</html>