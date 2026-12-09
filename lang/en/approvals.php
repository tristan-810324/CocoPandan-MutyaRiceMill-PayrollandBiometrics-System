<?php
declare(strict_types=1);

// Owner approvals inbox (owner/approvals.php): payroll, leave over 3 days, cash advances, holidays, corrections, overtime, shift swaps.
return [
    'approvals.subtitle' => 'Everything that is waiting for your decision, in one place.',
    'approvals.payroll_title' => 'Payroll waiting for approval',
    'approvals.payroll_help' => '{people} people · net {net} · sent by {by} on {when}',
    'approvals.leave_title' => 'Leave over 3 days',
    'approvals.leave_help' => '{from} to {to} · {days} day(s)',
    'approvals.advances_title' => 'Cash advances',
    'approvals.advance_help' => '{installments} installment(s) of {each}',
    'approvals.holidays_title' => 'Holidays to approve',
    'approvals.corrections_title' => 'Attendance corrections (admin-approved, owner review)',
    'approvals.overtime_title' => 'Overtime to approve',
    'approvals.overtime_help' => '{in} to {out} · {minutes} overtime',
    'approvals.swaps_title' => 'Shift swaps waiting for admin',
    'approvals.requested_by' => 'Requested by {name}',
    'approvals.requested_time' => 'Requested {time}',
    'approvals.review' => 'Review',
    'approvals.view_evidence' => 'View attachment',
    'approvals.minutes_label' => 'Approved overtime (minutes)',
    'approvals.return_note' => 'Note (required when returning)',
    'approvals.reject_note' => 'Reason (optional)',
    'approvals.done' => 'Done.',
    'approvals.none_title' => 'Nothing to approve',
    'approvals.none_text' => 'You are all caught up.',
];
