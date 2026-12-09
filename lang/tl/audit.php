<?php
declare(strict_types=1);

// Mga column ng audit log at mga label ng "sino ang gumawa" (activity_logs.actor_type). Nasa events.php ang mga pangalan ng event.
return [
    'audit.when' => 'Kailan',
    'audit.event' => 'Pangyayari',
    'audit.by' => 'Ni',
    'audit.result' => 'Resulta',
    'audit.actor_user' => 'User',
    'audit.actor_system' => 'System',
    'audit.actor_scheduler' => 'Scheduler (awtomatiko)',
    'audit.actor_device' => 'Biometric device',
    'audit.subtitle_owner' => 'Bawat mahalagang pagbabago sa system. Naka-highlight ang mga babala.',
    'audit.subtitle_admin' => 'Attendance, leave, accounts, at devices.',
    'audit.subtitle_finance' => 'Mga payroll event at adjustment.',
    'audit.search_placeholder' => 'Hanapin ang mensahe o event',
    'audit.result_ok' => 'OK',
    'audit.result_warning' => 'Babala',
    'audit.result_failed' => 'Pumalya',
    'audit.none_title' => 'Walang nakitang event',
    'audit.none_text' => 'Subukan ang ibang paghahanap o filter.',
    'audit.col_when' => 'Kailan',
    'audit.col_who' => 'Sino',
    'audit.col_event' => 'Event',
    'audit.col_message' => 'Detalye',
];
