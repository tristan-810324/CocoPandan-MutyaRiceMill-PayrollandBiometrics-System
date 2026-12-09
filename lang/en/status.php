<?php
declare(strict_types=1);

// Status badge labels (includes/ui.php status_badge). Key: status.<kind>.<status>.
return [
    'status.account.invited' => 'Invited',
    'status.account.active' => 'Active',
    'status.account.suspended' => 'Suspended',
    'status.account.deactivated' => 'Deactivated',

    'status.leave.waiting_replacement' => 'Waiting for replacement',
    'status.leave.waiting_admin' => 'Waiting for Admin',
    'status.leave.waiting_owner' => 'Waiting for Owner',
    'status.leave.approved' => 'Approved',
    'status.leave.rejected' => 'Rejected',
    'status.leave.cancelled' => 'Cancelled',

    'status.payroll.open' => 'Open',
    'status.payroll.draft' => 'Draft',
    'status.payroll.submitted' => 'Submitted',
    'status.payroll.finalized' => 'Finalized',
    'status.payroll.released' => 'Released',

    'status.request.pending' => 'Pending',
    'status.request.approved' => 'Approved',
    'status.request.rejected' => 'Rejected',
    'status.request.cancelled' => 'Cancelled',
    'status.request.paid' => 'Paid',
    'status.request.declined' => 'Declined',
    'status.request.accepted' => 'Accepted',
    'status.request.expired' => 'Expired',
    'status.request.withdrawn' => 'Withdrawn',
    'status.request.pending_partner' => 'Waiting for partner',
    'status.request.pending_admin' => 'Waiting for Admin',

    'status.holiday.pending' => 'Pending',
    'status.holiday.approved' => 'Approved',
    'status.holiday.rejected' => 'Rejected',

    'status.day.on_time' => 'On time',
    'status.day.late' => 'Late',
    'status.day.missing_punch' => 'Missing punch',
    'status.day.absent' => 'Absent',
    'status.day.open' => 'Open',
    'status.day.complete' => 'Complete',
    'status.day.on_leave' => 'On leave',
    'status.day.rest_day' => 'Rest day',
    'status.day.holiday' => 'Holiday',
    'status.day.correction_pending' => 'Correction pending',
    'status.day.admin_assisted' => 'Admin assisted',
    'status.day.scheduled' => 'Scheduled',
    'status.day.needs_review' => 'Needs review',

    'status.device.online' => 'Online',
    'status.device.offline' => 'Offline',
    'status.device.down' => 'Down',
    'status.device.never' => 'Never connected',

    'status.coverage.searching' => 'Searching',
    'status.coverage.requested' => 'Asked',
    'status.coverage.accepted' => 'Accepted',
    'status.coverage.none_found' => 'No replacement',
    'status.coverage.not_needed' => 'Not needed',
    'status.coverage.gap_accepted' => 'Gap accepted',
    'status.coverage.assigned' => 'Assigned',
    'status.coverage.released' => 'Released',

    'status.ot.none' => 'None',
    'status.ot.pending' => 'Pending',
    'status.ot.approved' => 'Approved',
    'status.ot.rejected' => 'Rejected',

    'status.log.ok' => 'OK',
    'status.log.warning' => 'Warning',
    'status.log.failed' => 'Failed',
];
