<?php
declare(strict_types=1);

// Mga teksto ng email (lib/Mailer.php at ng mga tumatawag na nagpapadala ng mail: sign-in at reset code, invite, leave, payslip, device).
// Pinupunan ng tumatawag ang mga placeholder. Ang subject at heading ay plain text; ang mga line ay maaaring may placeholder.
return [
    'email.password_changed.subject' => 'Napalitan ang password mo',
    'email.password_changed.heading' => 'Napalitan ang password',
    'email.password_changed.line1' => 'Napalitan ang password mo noong {time}.',
    'email.password_changed.line2' => 'Kung hindi ikaw ito, makipag-ugnayan agad sa Owner.',

    'email.reset_otp.subject' => 'Code para i-reset ang password mo',
    'email.reset_otp.heading' => 'I-reset ang password mo',
    'email.reset_otp.line1' => 'Gamitin ang code na ito para i-reset ang password mo. Mag-e-expire ito sa loob ng {minutes} minuto.',
    'email.reset_otp.line2' => 'Kung hindi ikaw ang humiling nito, balewalain lang ang email na ito.',

    'email.otp.subject' => 'Code para sa pag-sign in mo',
    'email.otp.heading' => 'Kumpirmahing ikaw ito',
    'email.otp.line1' => 'Gamitin ang code na ito para matapos ang pag-sign in. Mag-e-expire ito sa loob ng {minutes} minuto.',
    'email.otp.line2' => 'Kung hindi ikaw ang nag-sign in, balewalain lang ang email na ito.',

    'email.device_alert_subject' => 'Kailangang tingnan ang device: {device}',
    'email.device_alert_heading' => 'May biometric device na kailangang tingnan',
    'email.device_down_long_line' => 'Naka-mark na sira ang {device} nang mahigit {hours} oras. Hindi naitatala ang mga punch.',
    'email.device_silent_long_line' => 'Walang heartbeat ang {device} nang mahigit {hours} oras.',

    'email.invite.subject' => 'Inimbitahan ka na i-set up ang account mo',
    'email.invite.heading' => 'I-set up ang account mo',
    'email.invite.line1' => 'Idinagdag ka bilang {role}.',
    'email.invite.line2' => 'I-click ang button sa ibaba para gawin ang password mo. Gagana ang link sa loob ng {hours} oras.',
    'email.invite.line3' => 'Mag-sign in gamit ang email address na ito: {email}',
    'email.invite.button' => 'I-set up ang account ko',

    'email.leave_decision_subject' => 'Update sa leave request mo',
    'email.leave_approved_heading' => 'Naaprubahan ang leave mo',
    'email.leave_rejected_heading' => 'Hindi naaprubahan ang leave mo',
    'email.leave_decision_line' => '{type} para sa {dates} ({days} na araw).',
    'email.leave_note_line' => 'Tala mula sa nag-aprub: {note}',
    'email.open_portal' => 'Buksan ang portal',

    'email.payslip_subject' => 'Handa na ang payslip mo para sa {period}',
    'email.payslip_heading' => 'Handa na ang payslip mo',
    'email.payslip_line' => 'Period: {period}. Petsa ng bayad: {pay_date}.',
    'email.payslip_net_line' => 'Take-home pay: PHP {net}',

    'email.footer' => '{company} · Awtomatikong mensahe ito. Huwag na itong sagutin.',
];
