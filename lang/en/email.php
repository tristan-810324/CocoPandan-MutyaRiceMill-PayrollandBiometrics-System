<?php
declare(strict_types=1);

// Email texts (lib/Mailer.php and the callers that send mail: sign-in and reset codes, invites, leave, payslips, devices).
// Placeholders are filled by the caller. Subjects and headings are plain text, lines may contain placeholders.
return [
    'email.password_changed.subject' => 'Your password was changed',
    'email.password_changed.heading' => 'Password changed',
    'email.password_changed.line1' => 'Your password was changed on {time}.',
    'email.password_changed.line2' => 'If this was not you, contact the Owner right away.',

    'email.reset_otp.subject' => 'Your password reset code',
    'email.reset_otp.heading' => 'Reset your password',
    'email.reset_otp.line1' => 'Use this code to reset your password. It expires in {minutes} minute(s).',
    'email.reset_otp.line2' => 'If you did not ask for this, you can ignore this email.',

    'email.otp.subject' => 'Your sign-in code',
    'email.otp.heading' => 'Confirm it is you',
    'email.otp.line1' => 'Use this code to finish signing in. It expires in {minutes} minute(s).',
    'email.otp.line2' => 'If you did not try to sign in, you can ignore this email.',

    'email.device_alert_subject' => 'Device needs attention: {device}',
    'email.device_alert_heading' => 'A biometric device needs attention',
    'email.device_down_long_line' => '{device} has been marked down for over {hours} hour(s). Punches are not being recorded.',
    'email.device_silent_long_line' => '{device} has not sent a heartbeat for over {hours} hour(s).',

    'email.invite.subject' => 'You are invited to set up your account',
    'email.invite.heading' => 'Set up your account',
    'email.invite.line1' => 'You were added as {role}.',
    'email.invite.line2' => 'Click the button below to create your password. The link works for {hours} hour(s).',
    'email.invite.line3' => 'Sign in with this email address: {email}',
    'email.invite.button' => 'Set up my account',

    'email.leave_decision_subject' => 'Update on your leave request',
    'email.leave_approved_heading' => 'Your leave was approved',
    'email.leave_rejected_heading' => 'Your leave was not approved',
    'email.leave_decision_line' => '{type} for {dates} ({days} day(s)).',
    'email.leave_note_line' => 'Note from the approver: {note}',
    'email.open_portal' => 'Open the portal',

    'email.payslip_subject' => 'Your payslip for {period} is ready',
    'email.payslip_heading' => 'Your payslip is ready',
    'email.payslip_line' => 'Pay period: {period}. Pay date: {pay_date}.',
    'email.payslip_net_line' => 'Net pay: PHP {net}',

    'email.footer' => '{company} · This is an automatic message. Please do not reply.',
];
