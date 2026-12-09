<?php
declare(strict_types=1);

// Shift swaps between two people: messages for the request, the partner's answer, and the Admin's decision (lib/Swaps.php).
return [
    'swap.approved' => 'Swap approved.',
    'swap.rejected' => 'Swap rejected.',
    'swap.revoked' => 'Swap revoked.',
    'swap.err_date' => 'Pick a valid date.',
    'swap.err_date_range' => 'Pick a date from today up to the allowed number of days ahead.',
    'swap.err_self' => 'You cannot swap a shift with yourself.',
    'swap.err_partner' => 'That person cannot be your swap partner. They may be inactive or not found.',
    'swap.err_station' => 'Both people must be in the same station, or both must have no station.',
    'swap.err_no_schedule' => 'One of you has no shift assigned on that day.',
    'swap.err_already_changed' => 'That day has already been changed. Refresh the page and try again.',
    'swap.err_same_plan' => 'Both shifts are the same, so there is nothing to swap.',
    'swap.err_on_leave' => 'One of you is on approved leave that day.',
    'swap.err_covering' => 'One of you is already covering a leave that day.',
    'swap.err_pending_exists' => 'A swap is already waiting for one of you on that day.',
    'swap.err_started' => 'The shift has already started, so it can no longer be swapped.',
    'swap.err_rest' => 'This swap would leave too little rest between shifts.',
    'swap.err_reason_long' => 'The reason is too long. Keep it under 255 characters.',
    'swap.err_not_open' => 'This swap is no longer open for that action.',
];
