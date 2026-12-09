<?php
declare(strict_types=1);

// Holiday calendar (admin/holidays.php, lib/Holidays.php). Admin enters, Owner approves. Only approved holidays affect pay.
return [
    'holidays.subtitle' => 'Ilagay ang listahan ng holiday sa taon. Ang aprubado lang ng Owner ang binibilang sa payroll.',
    'holidays.list_title' => 'Mga holiday sa {year}',
    'holidays.add_title' => 'Magdagdag ng holiday',
    'holidays.add_help' => 'Kailangan ng approval ng Owner bago ito makaapekto sa sahod.',
    'holidays.add_button' => 'Magdagdag ng holiday',
    'holidays.added_ok' => 'Naidagdag ang holiday. Naghihintay ng approval ng Owner.',
    'holidays.field_name' => 'Pangalan',
    'holidays.field_name_placeholder' => 'halimbawa, Araw ng Kalayaan',
    'holidays.field_type' => 'Uri',
    'holidays.type_' => '—',
    'holidays.type_regular' => 'Regular holiday',
    'holidays.type_special' => 'Special non-working day',
    'holidays.rates_help' => 'Rate ng sahod: regular holiday {regular}%, special holiday {special}% (nakatakda sa rates).',
    'holidays.col_entered' => 'Inilagay ni',
    'holidays.decided_by' => 'Nadesisyunan ni {name}',
    'holidays.none_title' => 'Walang holiday ngayong taon',
    'holidays.none_text' => 'Magdagdag ng mga holiday para sa taong ito.',
    'holidays.owner_pending_title' => 'Naghihintay ng approval mo',
    'holidays.owner_pending_text' => '{count} holiday ang kailangang aprubahan mo.',
    'holidays.none_owner_text' => 'Walang holiday na naghihintay ng approval.',
    'holidays.remove_confirm' => 'Tanggalin ang holiday na ito?',
    'holidays.removed_ok' => 'Natanggal ang holiday.',
    'holidays.err_exists' => 'May holiday na sa petsang ito.',
    'holidays.err_name' => 'Maglagay ng pangalan ng holiday.',
    'holidays.approved_ok' => 'Naaprubahan ang holiday.',
    'holidays.rejected_ok' => 'Hindi naaprubahan ang holiday.',
    'holidays.err_not_pending' => 'Na-desisyunan na ang holiday na ito.',
    'holidays.err_approved_owner' => 'Owner lang ang makakatanggal ng aprubadong holiday.',
];
