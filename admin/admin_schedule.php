<?php
session_start();
require_once '../config/db.php';

// Security Check: Ensure user is logged in[cite: 4]
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$admin_id = $_SESSION['user_id']; 

// --- BACKEND: FETCH ADMIN DATA ---[cite: 4]
$admin_stmt = $conn->prepare("SELECT username, role FROM users WHERE id = ?");
$admin_stmt->bind_param("i", $admin_id);
$admin_stmt->execute();
$admin_data = $admin_stmt->get_result()->fetch_assoc();

// --- BACKEND: UPDATE SCHEDULE LOGIC ---[cite: 4]
if (isset($_POST['update_schedule'])) {
    $schedule_id = $_POST['schedule_id'];
    $new_shift = mysqli_real_escape_string($conn, $_POST['shift_time']);
    $new_station = mysqli_real_escape_string($conn, $_POST['station']);
    $new_status = mysqli_real_escape_string($conn, $_POST['status']);

    $update_query = "UPDATE schedules SET shift_time = ?, station = ?, status = ? WHERE id = ?";
    $stmt = $conn->prepare($update_query);
    $stmt->bind_param("sssi", $new_shift, $new_station, $new_status, $schedule_id);
    
    if ($stmt->execute()) {
        $log_msg = "Admin updated schedule for ID #$schedule_id to $new_station.";
        $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
        $notif_stmt->bind_param("is", $admin_id, $log_msg);
        $notif_stmt->execute();
    }
    header("Location: admin_schedule.php");
    exit();
}

// --- BACKEND: AUTO-GENERATE ROSTER LOGIC (With Workstation Announcement) ---[cite: 4]
if (isset($_POST['auto_generate'])) {
    $emp_query = "SELECT id FROM users WHERE is_active = 1 AND role = 'employee' 
                  AND id NOT IN (SELECT user_id FROM schedules WHERE schedule_date = CURRENT_DATE())";
    $employees = $conn->query($emp_query)->fetch_all(MYSQLI_ASSOC);

    $stations = ['Milling Section', 'Packaging', 'Quality Control', 'Warehouse', 'Inventory'];
    $shift_times = ['08:00 AM - 05:00 PM', '08:00 PM - 05:00 AM'];

    if (!empty($employees)) {
        // Prepared statements for schedule and notification[cite: 4]
        $stmt = $conn->prepare("INSERT INTO schedules (user_id, schedule_date, shift_time, shift_type, station, status) VALUES (?, CURRENT_DATE(), ?, 'Standard', ?, 'On-Duty')");
        $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");

        foreach ($employees as $index => $emp) {
            $assigned_station = $stations[$index % count($stations)];
            $assigned_shift = $shift_times[$index % count($shift_times)];
            
            // Assign the schedule[cite: 4]
            $stmt->bind_param("iss", $emp['id'], $assigned_shift, $assigned_station);
            $stmt->execute();

            // NEW FUNCTION: Announce designated workstation to employee[cite: 4]
            $announcement = "Roster Update: You are assigned to the $assigned_station for today's shift ($assigned_shift).";
            $notif_stmt->bind_param("is", $emp['id'], $announcement);
            $notif_stmt->execute();
        }
    }
    header("Location: admin_schedule.php");
    exit();
}

// --- BACKEND: FETCH STATS ---[cite: 4]
$active_rotations = $conn->query("SELECT COUNT(DISTINCT shift_time) as total FROM schedules WHERE schedule_date = CURRENT_DATE()")->fetch_assoc()['total'] ?? 0;
$on_call_staff = $conn->query("SELECT COUNT(*) as total FROM schedules WHERE status = 'Standby' AND schedule_date = CURRENT_DATE()")->fetch_assoc()['total'] ?? 0;
$unassigned_slots = $conn->query("SELECT COUNT(*) as total FROM schedules WHERE user_id IS NULL AND schedule_date = CURRENT_DATE()")->fetch_assoc()['total'] ?? 0;

$total_emp_res = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'employee' AND is_active = 1");
$total_emp = $total_emp_res->fetch_assoc()['total'] ?? 1;
$active_today = $conn->query("SELECT COUNT(*) as total FROM schedules WHERE schedule_date = CURRENT_DATE() AND status = 'On-Duty'")->fetch_assoc()['total'] ?? 0;
$op_capacity = ($total_emp > 0) ? round(($active_today / $total_emp) * 100) : 0;

// --- BACKEND: FETCH ROSTER ---[cite: 4]
$roster_query = "SELECT s.*, u.username, u.role as job_title, u.profile_image 
                FROM schedules s 
                JOIN users u ON s.user_id = u.id 
                WHERE s.schedule_date = CURRENT_DATE() 
                ORDER BY s.shift_time ASC";
$roster_res = $conn->query($roster_query);
?>
<!DOCTYPE html>
<html lang="fil" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shift Schedule • Mutya Rice Mill</title>
    <link rel="icon" type="image/png" href="../assets/uploads/pfp/Official%20Logo.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
        :root { --emerald-900: #166534; --emerald-800: #175529; }
        body { font-family: 'Plus Jakarta Sans', sans-serif; -webkit-font-smoothing: antialiased; }
        .fade-in-up { opacity: 0; transform: translateY(30px); transition: all 0.8s ease-out; }
        .fade-in-up.show { opacity: 1; transform: translateY(0); }
    </style>
</head>
<body class="bg-[#F8FAFC] text-slate-800 antialiased relative">

    <aside class="fixed inset-y-0 left-0 w-72 bg-emerald-950 text-white hidden lg:flex flex-col shadow-2xl z-50 border-r border-emerald-900/50">
        <div class="px-6 py-10 flex flex-col items-center justify-center border-b border-emerald-800/50 text-center relative">
            <img src="../assets/uploads/pfp/Official%20Logo.png" class="w-32 h-32 object-contain mb-5">
            <span class="text-yellow-400 text-[9px] uppercase font-black tracking-[0.3em] bg-emerald-900/80 px-4 py-2 rounded-full border border-yellow-400/20 shadow-lg">Admin Portal</span>
        </div>
        <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
            <div class="pb-2 px-6"><p class="text-[10px] uppercase tracking-[0.2em] text-emerald-400/50 font-black">Main Menu</p></div>
            <a href="admin_dashboard.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-th-large w-5"></i> Dashboard</a>
            <a href="admin_employees.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-users w-5"></i> Employees</a>
            <a href="admin_attendance.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-fingerprint w-5"></i> Attendance</a>
            <a href="admin_payroll.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calculator w-5"></i> Payroll</a>
            <a href="admin_reports.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-chart-bar w-5"></i> Reports</a>
            <a href="admin_schedule.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-calendar-alt w-5"></i> Shift Schedule</a>
            <a href="admin_leave_requests.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-door-open w-5"></i> Leave Requests</a>
        </nav>
        <div class="p-6 mt-auto border-t border-emerald-800/50 bg-emerald-900/20">
            <div class="flex items-center gap-3 px-4 py-3 bg-emerald-900/40 border border-emerald-500/20 rounded-2xl mb-4 backdrop-blur-md">
                <div class="w-10 h-10 bg-yellow-400 rounded-xl flex items-center justify-center text-emerald-950 font-bold text-xl"><i class="fas fa-user-shield text-sm"></i></div>
                <div class="flex-1 overflow-hidden">
                    <p class="font-black text-xs text-white truncate"><?php echo htmlspecialchars($admin_data['username']); ?></p>
                    <p class="text-[9px] text-yellow-400 font-bold uppercase tracking-widest"><?php echo htmlspecialchars($admin_data['role']); ?></p>
                </div>
            </div>
            <a href="../auth/logout.php" class="w-full py-3 text-[10px] font-black text-emerald-200 hover:text-white hover:bg-red-500/20 rounded-xl transition-all border border-emerald-800/50 uppercase tracking-widest text-center block"><i class="fas fa-sign-out-alt"></i> <span>Log Out</span></a>
        </div>
    </aside>

    <div class="lg:ml-72 min-h-screen flex flex-col">
        <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
            <div class="flex items-center gap-4">
                <div class="relative w-80 hidden md:block group">
                    <input type="text" placeholder="Search schedules..." class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-3 px-5 pl-12 text-xs font-bold text-slate-700 focus:outline-none focus:bg-white shadow-sm transition-all">
                    <i class="fas fa-search absolute left-5 top-3.5 text-slate-400 text-xs"></i>
                </div>
            </div>
            <div class="flex items-center gap-3 bg-emerald-50 px-4 py-2.5 rounded-full border border-emerald-200 shadow-sm">
                <div class="w-2 h-2 bg-emerald-500 rounded-full animate-pulse"></div>
                <span class="text-[10px] font-black text-emerald-800 uppercase tracking-widest leading-none">System Synchronized</span>
            </div>
        </nav>

        <main class="p-8 flex-1">
            <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up show">
                <div>
                    <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3"><span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">Admin Panel</span></div>
                    <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">Shift Schedule</h1>
                </div>
                <form method="POST">
                    <button name="auto_generate" class="bg-yellow-400 text-emerald-950 px-6 py-4 rounded-2xl font-black text-[10px] uppercase tracking-widest shadow-lg hover:bg-yellow-300 border border-yellow-200 transition-all hover:-translate-y-1">
                        <i class="fas fa-magic text-sm mr-2"></i> Auto-Generate Roster
                    </button>
                </form>
            </header>

            <!-- STATS GRID -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10 fade-in-up show">
                <!-- Shifts Today -->
                <div class="bg-white p-8 rounded-[2rem] shadow-xl border border-slate-100 flex flex-col justify-between hover:scale-[1.02] transition-transform">
                    <div class="w-12 h-12 bg-emerald-50 rounded-2xl flex items-center justify-center text-emerald-600 mb-6"><i class="fas fa-clock text-xl"></i></div>
                    <div>
                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">Active Shifts Today</p>
                        <h4 class="text-3xl font-black text-slate-900 tracking-tighter"><?php echo $active_rotations; ?> Rotations</h4>
                    </div>
                </div>
                <!-- On-Call Staff -->
                <div class="bg-white p-8 rounded-[2rem] shadow-xl border border-slate-100 flex flex-col justify-between hover:scale-[1.02] transition-transform">
                    <div class="w-12 h-12 bg-amber-50 rounded-2xl flex items-center justify-center text-amber-600 mb-6"><i class="fas fa-user-clock text-xl"></i></div>
                    <div>
                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">On-Call Staff</p>
                        <h4 class="text-3xl font-black text-slate-900 tracking-tighter"><?php echo $on_call_staff; ?> Personnel</h4>
                    </div>
                </div>
                <!-- Unassigned Slots -->
                <div class="bg-white p-8 rounded-[2rem] shadow-xl border border-slate-100 flex flex-col justify-between hover:scale-[1.02] transition-transform">
                    <div class="w-12 h-12 bg-red-50 rounded-2xl flex items-center justify-center text-red-600 mb-6"><i class="fas fa-exclamation-triangle text-xl"></i></div>
                    <div>
                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">Unassigned Slots</p>
                        <h4 class="text-3xl font-black text-slate-900 tracking-tighter"><?php echo $unassigned_slots; ?> Alerts</h4>
                    </div>
                </div>
                <!-- Operational Capacity -->
                <div class="bg-emerald-950 p-8 rounded-[2rem] shadow-2xl flex flex-col justify-between relative overflow-hidden group hover:scale-[1.02] transition-transform">
                    <div class="relative z-10">
                        <p class="text-[10px] font-black text-emerald-400/60 uppercase tracking-widest mb-1">Operational Capacity</p>
                        <h4 class="text-6xl font-black text-yellow-400 tracking-tighter"><?php echo $op_capacity; ?>%</h4>
                    </div>
                    <div class="absolute -right-4 -bottom-4 opacity-10 group-hover:scale-110 transition-transform"><i class="fas fa-chart-line text-[120px] text-white"></i></div>
                </div>
            </div>

            <!-- MAIN ROSTER TABLE -->
            <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up show">
                <div class="p-8 border-b border-slate-100 bg-emerald-50/50 flex items-center justify-between">
                    <h3 class="font-black text-2xl text-slate-900 tracking-tighter">Operations Roster</h3>
                    <span class="text-xs font-black text-slate-700 uppercase tracking-widest"><?php echo date('F d, Y'); ?></span>
                </div>
                <div class="overflow-auto max-h-[500px]">
                    <table class="w-full text-left">
                        <thead class="bg-white sticky top-0 z-10 shadow-sm border-b border-slate-100">
                            <tr>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest">Employee</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest">Shift Schedule</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest">Work Station</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest">Status</th>
                                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if ($roster_res && $roster_res->num_rows > 0): ?>
                                <?php while($row = $roster_res->fetch_assoc()): ?>
                                    <tr class="hover:bg-slate-50 transition-colors group">
                                        <td class="px-8 py-6">
                                            <div class="flex items-center gap-4">
                                                <div class="w-12 h-12 rounded-2xl overflow-hidden border-2 border-emerald-100 shadow-sm">
                                                    <img src="../assets/uploads/pfp/<?php echo htmlspecialchars($row['profile_image']); ?>" 
                                                         alt="Profile" 
                                                         class="w-full h-full object-cover"
                                                         onerror="this.src='../assets/uploads/pfp/default_pfp.svg'">
                                                </div>
                                                <div>
                                                    <p class="font-black text-slate-900 text-sm"><?php echo htmlspecialchars($row['username']); ?></p>
                                                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($row['job_title']); ?></p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-8 py-6 text-sm font-black text-emerald-900 tracking-tight italic"><?php echo htmlspecialchars($row['shift_time']); ?></td>
                                        <td class="px-8 py-6"><span class="px-3 py-1.5 bg-amber-50 text-amber-800 rounded-lg text-[9px] font-black uppercase tracking-widest border border-amber-100"><?php echo htmlspecialchars($row['station']); ?></span></td>
                                        <td class="px-8 py-6"><span class="text-[10px] font-black uppercase tracking-widest <?php echo ($row['status'] == 'On-Duty') ? 'text-emerald-600' : 'text-slate-400'; ?>"><?php echo htmlspecialchars($row['status']); ?></span></td>
                                        <td class="px-8 py-6 text-right">
                                            <button onclick='openEditModal(<?php echo json_encode($row); ?>)' class="w-10 h-10 rounded-xl bg-slate-50 border border-slate-200 text-slate-400 hover:bg-emerald-50 hover:text-emerald-600 transition-all shadow-sm"><i class="fas fa-edit text-xs"></i></button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="px-8 py-10 text-center font-bold text-slate-400 italic">No schedules for today.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Edit Modal -->
    <div id="editModal" class="fixed inset-0 bg-emerald-950/40 backdrop-blur-sm hidden items-center justify-center z-[60] p-4">
        <div class="bg-white w-full max-w-md rounded-[2.5rem] shadow-2xl overflow-hidden">
            <form method="POST" class="p-10">
                <input type="hidden" name="schedule_id" id="modal_id">
                <h3 class="text-2xl font-black text-slate-900 mb-8 tracking-tighter">Update Shift</h3>
                <div class="space-y-6">
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Shift Time</label>
                        <select name="shift_time" id="modal_shift" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-4 px-5 text-xs font-bold focus:outline-none">
                            <option value="08:00 AM - 05:00 PM">08:00 AM - 05:00 PM (Day)</option>
                            <option value="08:00 PM - 05:00 AM">08:00 PM - 05:00 AM (Night)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Work Station</label>
                        <input type="text" name="station" id="modal_station" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-4 px-5 text-xs font-bold focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Shift Status</label>
                        <select name="status" id="modal_status" class="w-full bg-slate-50 border border-slate-200 rounded-2xl py-4 px-5 text-xs font-bold focus:outline-none">
                            <option value="On-Duty">On-Duty</option>
                            <option value="Standby">Standby</option>
                            <option value="Off-Duty">Off-Duty</option>
                        </select>
                    </div>
                </div>
                <div class="flex gap-3 mt-10">
                    <button type="button" onclick="closeModal()" class="flex-1 py-4 rounded-2xl text-[10px] font-black uppercase tracking-widest text-slate-400 hover:bg-slate-50 transition-colors">Cancel</button>
                    <button type="submit" name="update_schedule" class="flex-1 bg-emerald-600 text-white py-4 rounded-2xl text-[10px] font-black uppercase tracking-widest shadow-lg shadow-emerald-200 hover:bg-emerald-700 transition-colors">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openEditModal(data) {
            document.getElementById('editModal').classList.remove('hidden');
            document.getElementById('editModal').classList.add('flex');
            document.getElementById('modal_id').value = data.id;
            document.getElementById('modal_shift').value = data.shift_time;
            document.getElementById('modal_station').value = data.station;
            document.getElementById('modal_status').value = data.status;
        }
        function closeModal() {
            document.getElementById('editModal').classList.add('hidden');
            document.getElementById('editModal').classList.remove('flex');
        }
        window.addEventListener('load', () => {
            document.querySelectorAll('.fade-in-up').forEach((el) => el.classList.add('show'));
        });
    </script>
</body>
</html>