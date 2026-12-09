<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Live preview for the leave form (employee/leave.php). Read only: nothing is saved.
// It runs the same checks as Leave::submit() and returns the lines the person sees before filing.
$user = require_login();
if (!Auth::isStaff($user)) {
    json_out(['ok' => false, 'errors' => ['leave_type_id' => t('leave.not_staff')], 'lines' => [], 'dates' => []], 403);
}

$start = query('start_date');
if ($start === '') {
    json_out(['ok' => false, 'errors' => ['start_date' => t('form.invalid_date')], 'lines' => [], 'dates' => []], 422);
}
$end = query('end_date') !== '' ? query('end_date') : $start;
$half = query('half_day', 'none');
if (!in_array($half, ['none', 'am', 'pm'], true)) {
    $half = 'none';
}

$check = Leave::check((int) $user['id'], query_int('leave_type_id'), $start, $end, $half);
if ($check['errors']) {
    json_out(['ok' => false, 'errors' => $check['errors'], 'lines' => [], 'dates' => []]);
}

$type = $check['type'];
$lines = [
    ['tone' => 'info', 'text' => t('leave.preview_days', ['days' => num((float) $check['days'])])],
];
if ($check['balance'] !== null) {
    $after = (float) $check['balance']['after'];
    $lines[] = ['tone' => $after < 0 ? 'danger' : 'success', 'text' => t('leave.preview_balance', ['after' => num($after)])];
} elseif ((int) $type['is_paid'] === 0) {
    $lines[] = ['tone' => 'info', 'text' => t('leave.preview_unpaid')];
}
if ((int) $type['needs_replacement'] === 1) {
    $lines[] = $half === 'none'
        ? ['tone' => 'info', 'text' => t('leave.preview_replacement', ['n' => count($check['dates'])])]
        : ['tone' => 'info', 'text' => t('leave.preview_half_no_replacement')];
}
// Who decides (docs/system-flow.md 6.3): Admin leave goes to the Owner; longer staff leave goes Admin then Owner.
if ($user['role'] === 'admin') {
    $lines[] = ['tone' => 'info', 'text' => t('leave.preview_by_owner')];
} elseif ($check['needs_owner']) {
    $lines[] = ['tone' => 'info', 'text' => t('leave.preview_by_admin_owner')];
} else {
    $lines[] = ['tone' => 'info', 'text' => t('leave.preview_by_admin')];
}
if ($check['attachment_required']) {
    $lines[] = ['tone' => 'warning', 'text' => t('leave.preview_attachment', ['days' => num((float) $type['attachment_after_days'])])];
}

$dates = array_map(
    static fn (string $d): string => weekday_name((int) date('N', strtotime($d))) . ' ' . fmt_date($d, 'M j'),
    $check['dates']
);
json_out(['ok' => true, 'errors' => [], 'lines' => $lines, 'dates' => $dates]);
