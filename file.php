<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// Serves stored files after a permission check. Files under storage/ are
// never reachable directly.
$kind = query('kind');

if ($kind === 'logo') {
    $logo = Settings::get('company_logo');
    if (str_starts_with($logo, 'branding/') && Upload::absolute($logo) !== null) {
        Upload::send($logo, 'logo.' . pathinfo($logo, PATHINFO_EXTENSION));
    }
    abort(404);
}

$user = require_login();
$uid = (int) $user['id'];
$role = (string) $user['role'];
$id = query_int('id');

switch ($kind) {
    case 'photo':
        $path = DB::value("SELECT photo_path FROM users WHERE id = ? AND status <> 'deactivated'", [$id]);
        if (!is_string($path) || $path === '') {
            abort(404);
        }
        Upload::send($path, 'photo-' . $id . '.' . pathinfo($path, PATHINFO_EXTENSION));
        break;

    case 'leave':
        $r = DB::one('SELECT user_id, attachment_path FROM leave_requests WHERE id = ?', [$id]);
        if ($r === null || $r['attachment_path'] === null) {
            abort(404);
        }
        if ((int) $r['user_id'] !== $uid && !in_array($role, ['owner', 'admin'], true)) {
            abort(403);
        }
        Upload::send((string) $r['attachment_path'], 'leave-' . $id . '.' . pathinfo((string) $r['attachment_path'], PATHINFO_EXTENSION));
        break;

    case 'evidence':
        $c = DB::one('SELECT user_id, evidence_path FROM attendance_corrections WHERE id = ?', [$id]);
        if ($c === null || $c['evidence_path'] === null) {
            abort(404);
        }
        if ((int) $c['user_id'] !== $uid && !in_array($role, ['owner', 'admin'], true)) {
            abort(403);
        }
        Upload::send((string) $c['evidence_path'], 'correction-' . $id . '.' . pathinfo((string) $c['evidence_path'], PATHINFO_EXTENSION));
        break;

    case 'payslip':
        $periodId = query_int('period');
        $for = query_int('user', $uid);
        $period = Payroll::period($periodId);
        if ($period === null) {
            abort(404);
        }
        $isPayrollViewer = in_array($role, ['owner', 'finance'], true);
        if ($for !== $uid && !$isPayrollViewer) {
            abort(403);
        }
        if ($for === $uid && !$isPayrollViewer && $period['status'] !== 'released') {
            abort(404);
        }
        $entry = DB::one('SELECT * FROM payroll_entries WHERE period_id = ? AND user_id = ?', [$periodId, $for]);
        if ($entry === null) {
            abort(404);
        }
        $name = 'payslip-' . $period['period_start'] . '.pdf';
        $download = query('download') === '1';
        if ($period['status'] === 'released') {
            $path = (string) ($entry['payslip_path'] ?? '');
            if ($path === '' || Upload::absolute($path) === null) {
                $path = Payslip::save($entry, $period);
                DB::exec('UPDATE payroll_entries SET payslip_path = ? WHERE id = ?', [$path, (int) $entry['id']]);
            }
            Upload::send($path, $name, !$download);
        }
        // Not released yet: a draft preview for Finance and Owner
        Payslip::pdf($entry, $period)->send('draft-' . $name, !$download);
        break;

    default:
        abort(404);
}
