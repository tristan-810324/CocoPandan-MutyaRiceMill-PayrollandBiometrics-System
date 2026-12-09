<?php
declare(strict_types=1);

// Audit log columns and the "who did it" labels (activity_logs.actor_type). Event names are in events.php.
return [
    'audit.when' => 'When',
    'audit.event' => 'Event',
    'audit.by' => 'By',
    'audit.result' => 'Result',
    'audit.actor_user' => 'User',
    'audit.actor_system' => 'System',
    'audit.actor_scheduler' => 'Scheduler (automatic)',
    'audit.actor_device' => 'Biometric device',
    'audit.subtitle_owner' => 'Every important change in the system. Warnings are highlighted.',
    'audit.subtitle_admin' => 'Attendance, leave, accounts, and devices.',
    'audit.subtitle_finance' => 'Payroll events and adjustments.',
    'audit.search_placeholder' => 'Search message or event',
    'audit.result_ok' => 'OK',
    'audit.result_warning' => 'Warning',
    'audit.result_failed' => 'Failed',
    'audit.none_title' => 'No events found',
    'audit.none_text' => 'Try a different search or result filter.',
    'audit.col_when' => 'When',
    'audit.col_who' => 'Who',
    'audit.col_event' => 'Event',
    'audit.col_message' => 'Details',
];
