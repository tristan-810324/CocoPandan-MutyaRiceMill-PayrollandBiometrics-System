<?php
// Start session to access user data
session_start();

/** * Use '../' to reach the 'config/' folder from 'employee/'
 */
require_once '../config/db.php';

// Security: Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Check if an ID is provided in the URL
if (!isset($_GET['id'])) {
    header("Location: employee_payslip.php");
    exit();
}

$pay_id = intval($_GET['id']);

// Fetch the specific payroll record, ensuring it belongs to the logged-in user
$stmt = $conn->prepare("SELECT * FROM payroll WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $pay_id, $user_id);
$stmt->execute();
$pay = $stmt->get_result()->fetch_assoc();

if (!$pay) {
    echo "Payslip record not found.";
    exit();
}

// Fetch user details for the header
$user_stmt = $conn->prepare("SELECT username, role FROM users WHERE id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payslip_<?php echo $pay_id; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            .no-print { display: none; }
            body { padding: 0; background: white; }
        }
    </style>
</head>
<body class="bg-slate-100 p-10">
    <div class="max-w-2xl mx-auto bg-white p-10 shadow-lg border border-slate-200">
        <div class="text-center border-b-2 border-emerald-900 pb-6 mb-6">
            <h1 class="text-2xl font-bold text-emerald-900 uppercase">Mutya Rice Mill</h1>
            <p class="text-slate-500 text-sm">Official Employee Payslip</p>
        </div>

        <div class="flex justify-between mb-8">
            <div>
                <p class="text-xs font-bold text-slate-400 uppercase">Employee Name</p>
                <p class="font-bold text-slate-800"><?php echo htmlspecialchars($user['username']); ?></p>
            </div>
            <div class="text-right">
                <p class="text-xs font-bold text-slate-400 uppercase">Pay Period</p>
                <p class="font-bold text-slate-800"><?php echo date('F d, Y', strtotime($pay['period_start'])) . " - " . date('d, Y', strtotime($pay['period_end'])); ?></p>
            </div>
        </div>

        <table class="w-full mb-8">
            <thead>
                <tr class="border-b border-slate-200 text-left">
                    <th class="py-2 text-xs font-bold text-slate-400 uppercase">Description</th>
                    <th class="py-2 text-xs font-bold text-slate-400 uppercase text-right">Amount</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <tr>
                    <td class="py-4 text-sm">Basic Salary (Based on Attendance)</td>
                    <td class="py-4 text-sm text-right">₱<?php echo number_format($pay['basic_pay'], 2); ?></td>
                </tr>
                <tr>
                    <td class="py-4 text-sm">Adjustments / Bonuses</td>
                    <td class="py-4 text-sm text-right text-emerald-600">+ ₱<?php echo number_format($pay['adjustments'], 2); ?></td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="border-t-2 border-slate-200">
                    <td class="py-4 font-bold text-slate-800">NET PAYABLE</td>
                    <td class="py-4 font-bold text-emerald-800 text-right text-xl">₱<?php echo number_format($pay['net_payable'], 2); ?></td>
                </tr>
            </tfoot>
        </table>

        <div class="text-center text-[10px] text-slate-400 uppercase tracking-widest">
            <p>Transaction ID: #<?php echo str_pad($pay['id'], 5, '0', STR_PAD_LEFT); ?></p>
            <p>Generated on: <?php echo date('Y-m-d H:i:s'); ?></p>
        </div>

        <div class="mt-10 no-print flex gap-4">
            <button onclick="window.print()" class="flex-1 bg-emerald-600 text-white font-bold py-3 rounded-lg">Print / Save as PDF</button>
            <a href="employee_payslip.php" class="flex-1 bg-slate-200 text-center text-slate-700 font-bold py-3 rounded-lg">Back</a>
        </div>
    </div>

    <script>
        // Auto-open print dialog
        window.onload = function() {
            // Optional: Uncomment the line below to open print automatically
            // window.print();
        }
    </script>
</body>
</html>