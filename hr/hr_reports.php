<?php
// Start session and connect to database[cite: 5]
session_start();
require_once '../config/db.php';

// Security: If not logged in, kick back to login page[cite: 5]
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// --- BACKEND: FETCH HR USER DATA ---[cite: 5]
$stmt = $conn->prepare("SELECT username, role, profile_image FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$hr_data = $stmt->get_result()->fetch_assoc();

$display_name = $hr_data['username'] ?? 'HR Admin';
$display_role = $hr_data['role'] ?? 'HR Manager';

// Determine HR Profile Picture Path[cite: 5]
$hr_pfp_path = !empty($hr_data['profile_image'])
  ? "../assets/uploads/pfp/" . $hr_data['profile_image']
  : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . urlencode($display_name);

/**
 * --- DATA PREPARATION FOR DOWNLOADS ---[cite: 1, 7]
 * Fetching records from the database to be converted into CSV format.
 */
$attendance_data = $conn->query("SELECT * FROM attendance ORDER BY log_date DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
$payroll_data = $conn->query("SELECT * FROM payroll ORDER BY period_end DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
$leave_data = $conn->query("SELECT * FROM leave_requests ORDER BY created_at DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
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

  <!-- SIDEBAR[cite: 7] -->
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
      <a href="hr_leave_requests.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calendar-check w-5"></i> Leave Requests</a>
      <a href="hr_payroll.php" class="flex items-center gap-4 px-6 py-4 hover:bg-emerald-900/50 rounded-2xl mx-2 text-emerald-100/70 hover:text-yellow-400 transition-colors text-sm font-bold"><i class="fas fa-calculator w-5"></i> Payroll</a>
      <a href="hr_reports.php" class="bg-emerald-900/80 border border-emerald-500/30 shadow-lg flex items-center gap-4 px-6 py-4 rounded-2xl mx-2 font-black text-sm text-yellow-400"><i class="fas fa-chart-bar w-5"></i> Reports</a>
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

  <!-- MAIN CONTENT[cite: 7] -->
  <div class="lg:ml-72 min-h-screen flex flex-col">
    <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 shadow-sm px-8 py-5 flex items-center justify-between sticky top-0 z-40">
      <div class="flex items-center gap-4"></div>
      <div class="flex items-center gap-6">
        <div class="flex items-center gap-3 bg-emerald-50 px-4 py-2.5 rounded-full border border-emerald-200 shadow-sm">
          <div class="w-2 h-2 bg-emerald-500 rounded-full pulse-green"></div>
          <span class="text-[10px] font-black text-emerald-800 uppercase tracking-widest leading-none">System Synchronized</span>
        </div>
        <div class="w-10 h-10 bg-emerald-100 border border-emerald-200 rounded-xl flex items-center justify-center text-emerald-800 shadow-sm"><i class="fas fa-bell text-sm"></i></div>
      </div>
    </nav>

    <main class="p-8 flex-1">
      <header class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 fade-in-up">
        <div>
          <div class="inline-flex items-center gap-2 bg-emerald-100 border border-emerald-200 px-4 py-1.5 rounded-full mb-3">
            <span class="text-[9px] font-black uppercase tracking-[0.2em] text-emerald-800">HR Panel</span>
          </div>
          <h1 class="text-3xl md:text-4xl font-black text-slate-900 tracking-tighter leading-none">System Analytics & Reports</h1>
        </div>
      </header>

      <!-- REPORT CARDS[cite: 7] -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
          <div>
            <div class="w-14 h-14 bg-emerald-50 text-emerald-600 rounded-2xl flex items-center justify-center text-2xl mb-6 group-hover:scale-110 transition-transform"><i class="fas fa-clipboard-user"></i></div>
            <h3 class="font-black text-emerald-950 uppercase tracking-tighter text-lg mb-2">Monthly Attendance</h3>
            <p class="text-[10px] text-slate-400 font-bold uppercase mb-6 leading-relaxed">Summary of late arrivals, absences, and total hours worked.</p>
          </div>
          <button onclick="downloadReport('attendance')" class="w-full py-3 bg-slate-50 text-emerald-800 rounded-2xl font-black text-[9px] uppercase tracking-[0.2em] border border-slate-200 hover:border-emerald-300 hover:bg-emerald-50 transition-all">Generate PDF</button>
        </div>

        <div class="bg-emerald-950 p-8 rounded-[2.5rem] shadow-2xl border-4 border-emerald-900 flex flex-col justify-between text-white relative overflow-hidden group hover:-translate-y-1 transition-all duration-300 fade-in-up">
          <div class="absolute -inset-10 bg-yellow-400/10 blur-[50px] rounded-full z-0 pointer-events-none"></div>
          <i class="fas fa-file-invoice-dollar absolute -right-4 -bottom-4 text-white/5 text-8xl group-hover:scale-110 transition-transform duration-500 z-0 rotate-12"></i>
          <div class="relative z-10">
            <div class="w-14 h-14 bg-white/10 rounded-2xl flex items-center justify-center text-yellow-400 text-2xl mb-6 border border-white/5 group-hover:scale-110 transition-transform"><i class="fas fa-coins"></i></div>
            <h3 class="font-black uppercase tracking-tighter text-lg mb-2 text-[#fef3c7]">Payroll Disbursement</h3>
            <p class="text-[10px] text-emerald-400/80 font-bold uppercase mb-6 leading-relaxed">Breakdown of gross pay, net pay, and statutory deductions.</p>
          </div>
          <button onclick="downloadReport('payroll')" class="relative z-10 w-full py-3 bg-yellow-400 text-emerald-950 rounded-2xl font-black text-[9px] uppercase tracking-[0.2em] shadow-lg hover:bg-yellow-300 transition-all border border-yellow-200">Download Report</button>
        </div>

        <div class="bg-white p-8 rounded-[2.5rem] shadow-lg border border-slate-100 flex flex-col justify-between fade-in-up group hover:-translate-y-1 transition-all duration-300 hover:shadow-xl hover:border-emerald-200">
          <div>
            <div class="w-14 h-14 bg-emerald-50 text-emerald-600 rounded-2xl flex items-center justify-center text-2xl mb-6 group-hover:scale-110 transition-transform"><i class="fas fa-calendar-check"></i></div>
            <h3 class="font-black text-emerald-950 uppercase tracking-tighter text-lg mb-2">Leave Analytics</h3>
            <p class="text-[10px] text-slate-400 font-bold uppercase mb-6 leading-relaxed">Tracking leave trends, remaining balances, and approved absences.</p>
          </div>
          <button onclick="downloadReport('leave')" class="w-full py-3 bg-slate-50 text-emerald-800 rounded-2xl font-black text-[9px] uppercase tracking-[0.2em] border border-slate-200 hover:border-emerald-300 hover:bg-emerald-50 transition-all">Generate PDF</button>
        </div>
      </div>

      <!-- RECENT DOWNLOADS SECTION[cite: 7] -->
      <div class="bg-white rounded-[2.5rem] overflow-hidden shadow-xl border border-slate-100 fade-in-up">
        <div class="p-8 border-b border-slate-100 bg-emerald-50/50 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <h3 class="font-black text-2xl text-slate-900 tracking-tighter">Recent Downloads</h3>
        </div>
        <div class="overflow-auto max-h-[500px]">
          <table class="w-full text-left border-collapse relative">
            <thead class="sticky top-0 bg-white z-10 shadow-sm">
              <tr>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Report Name</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Type</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100">Date Generated</th>
                <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-right">Action</th>
              </tr>
            </thead>
            <tbody id="recent-downloads" class="divide-y divide-slate-100">
               <!-- Records will appear here ONLY after download[cite: 7] -->
               <tr>
                <td colspan="4" class="px-8 py-10 text-center text-slate-400 font-bold italic">No active downloads yet. Generate a report above.</td>
               </tr>
            </tbody>
          </table>
        </div>
      </div>
    </main>
  </div>

  <script>
    // Data passed from PHP for CSV generation[cite: 1, 7]
    const reports = {
      attendance: <?php echo json_encode($attendance_data); ?>,
      payroll: <?php echo json_encode($payroll_data); ?>,
      leave: <?php echo json_encode($leave_data); ?>
    };

    function downloadReport(type) {
      const data = reports[type];
      if (!data || data.length === 0) {
        alert("Walang sapat na data para sa report na ito.");
        return;
      }

      // Convert JSON to CSV format[cite: 7]
      const headers = Object.keys(data[0]).join(",");
      const rows = data.map(row => Object.values(row).join(",")).join("\n");
      const csvContent = "data:text/csv;charset=utf-8," + headers + "\n" + rows;

      // Trigger actual system download[cite: 7]
      const encodedUri = encodeURI(csvContent);
      const link = document.createElement("a");
      const filename = `${type}_report_${new Date().toISOString().slice(0,10)}.csv`;
      
      link.setAttribute("href", encodedUri);
      link.setAttribute("download", filename);
      document.body.appendChild(link);
      
      // CRITICAL: Record ONLY appears when download starts[cite: 7]
      link.click();
      document.body.removeChild(link);

      // Add record to the table after download is triggered[cite: 7]
      addRecentDownload(filename, type);
    }

    function addRecentDownload(name, type) {
      const table = document.getElementById('recent-downloads');
      
      // Remove placeholder row if it exists
      if (table.rows.length > 0 && table.rows[0].cells.length === 1) {
          table.innerHTML = "";
      }

      const row = `
        <tr class="hover:bg-slate-50 transition-colors group">
          <td class="px-8 py-6">
            <div class="flex items-center gap-4">
                <i class="fas fa-file-csv text-emerald-500 text-xl"></i>
                <p class="font-black text-slate-900 text-sm">${name}</p>
            </div>
          </td>
          <td class="px-8 py-6">
            <span class="px-3 py-1.5 bg-emerald-100 text-emerald-800 rounded-lg text-[9px] font-black uppercase tracking-widest border border-emerald-200">${type.toUpperCase()}</span>
          </td>
          <td class="px-8 py-6">
            <p class="font-black text-slate-900 text-sm">${new Date().toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' })}</p>
          </td>
          <td class="px-8 py-6 text-right">
            <button class="w-9 h-9 flex items-center justify-center rounded-xl bg-slate-50 border border-slate-200 text-slate-400 hover:bg-emerald-50 transition-all shadow-sm ml-auto"><i class="fas fa-download text-xs"></i></button>
          </td>
        </tr>`;
      table.insertAdjacentHTML('afterbegin', row);
    }

    document.addEventListener("DOMContentLoaded", function() {
      const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => { if (entry.isIntersecting) entry.target.classList.add('show'); });
      }, { threshold: 0.1 });
      document.querySelectorAll('.fade-in-up').forEach((el) => observer.observe(el));
    });
  </script>
</body>
</html>