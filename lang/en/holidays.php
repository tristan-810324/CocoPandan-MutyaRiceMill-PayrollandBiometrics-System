<?php
declare(strict_types=1);

// Holiday calendar (admin/holidays.php, lib/Holidays.php). Admin enters, Owner approves. Only approved holidays affect pay.
return [
    'holidays.subtitle' => 'Enter the yearly holiday list. Only holidays the Owner approves count in payroll.',
    'holidays.list_title' => 'Holidays in {year}',
    'holidays.add_title' => 'Add a holiday',
    'holidays.add_help' => 'Holidays need Owner approval before they affect pay.',
    'holidays.add_button' => 'Add holiday',
    'holidays.added_ok' => 'Holiday added. Waiting for the Owner to approve it.',
    'holidays.field_name' => 'Name',
    'holidays.field_name_placeholder' => 'for example, Independence Day',
    'holidays.field_type' => 'Type',
    'holidays.type_' => '—',
    'holidays.type_regular' => 'Regular holiday',
    'holidays.type_special' => 'Special non-working day',
    'holidays.rates_help' => 'Pay rates: regular holiday {regular}%, special holiday {special}% (set in rates).',
    'holidays.col_entered' => 'Entered by',
    'holidays.decided_by' => 'Decided by {name}',
    'holidays.none_title' => 'No holidays this year',
    'holidays.none_text' => 'Add the holidays for this year.',
    'holidays.owner_pending_title' => 'Waiting for your approval',
    'holidays.owner_pending_text' => '{count} holiday(s) need your approval.',
    'holidays.none_owner_text' => 'No holidays are waiting for approval.',
    'holidays.remove_confirm' => 'Remove this holiday?',
    'holidays.removed_ok' => 'Holiday removed.',
    'holidays.err_exists' => 'A holiday already exists on this date.',
    'holidays.err_name' => 'Enter a name for the holiday.',
    'holidays.approved_ok' => 'Holiday approved.',
    'holidays.rejected_ok' => 'Holiday rejected.',
    'holidays.err_not_pending' => 'This holiday was already decided.',
    'holidays.err_approved_owner' => 'Only the Owner can remove an approved holiday.',
];
