<?php
declare(strict_types=1);

// Palitan ng shift ng dalawang tao: mga mensahe para sa request, sagot ng kapalitan, at desisyon ng Admin (lib/Swaps.php).
return [
    'swap.approved' => 'Naaprubahan ang swap.',
    'swap.rejected' => 'Na-reject ang swap.',
    'swap.revoked' => 'Binawi ang swap.',
    'swap.err_date' => 'Pumili ng tamang petsa.',
    'swap.err_date_range' => 'Pumili ng petsa mula ngayon hanggang sa pinapayagang bilang ng araw sa hinaharap.',
    'swap.err_self' => 'Hindi maaaring i-swap ang shift sa sarili mo.',
    'swap.err_partner' => 'Hindi maaaring maging kapalitan ang taong ito. Maaaring hindi aktibo o hindi nahanap.',
    'swap.err_station' => 'Dapat nasa iisang station ang dalawa, o pareho silang walang station.',
    'swap.err_no_schedule' => 'Walang shift na nakatalaga sa isa sa inyo sa araw na iyon.',
    'swap.err_already_changed' => 'Nabago na ang araw na iyon. I-refresh ang pahina at subukan ulit.',
    'swap.err_same_plan' => 'Pareho ang shift ng dalawa, kaya walang dapat i-swap.',
    'swap.err_on_leave' => 'May naaprubahang leave ang isa sa inyo sa araw na iyon.',
    'swap.err_covering' => 'May sinasaklawan nang leave ang isa sa inyo sa araw na iyon.',
    'swap.err_pending_exists' => 'May naghihintay nang swap para sa isa sa inyo sa araw na iyon.',
    'swap.err_started' => 'Nagsimula na ang shift, kaya hindi na ito maaaring i-swap.',
    'swap.err_rest' => 'Masyadong kaunti ang pahinga sa pagitan ng shift kung ituloy ang swap na ito.',
    'swap.err_reason_long' => 'Masyadong mahaba ang dahilan. Gawing wala pang 255 karakter.',
    'swap.err_not_open' => 'Hindi na bukas ang swap na ito para sa aksyong iyon.',
];
