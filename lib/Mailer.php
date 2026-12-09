<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

/**
 * Sends email through the outbox table.
 * - Two senders, as configured in .env: "registration" (invites, OTP,
 *   notifications) and "recovery" (password reset).
 * - MAIL_DRIVER=log writes emails to storage/logs/mail.log instead of
 *   sending (useful for testing).
 * - Failed emails stay in the outbox and cron/run.php retries them.
 */
final class Mailer
{
    private const MAX_ATTEMPTS = 5;

    /**
     * Queues an email and tries to send it right away.
     * Returns true when it was sent (or logged with the log driver).
     */
    public static function send(
        string $sender,
        string $toEmail,
        string $toName,
        string $subject,
        string $html,
        string $text,
        ?string $attachmentPath = null,
        ?string $attachmentName = null
    ): bool {
        $sender = $sender === 'recovery' ? 'recovery' : 'registration';
        $id = DB::insert(
            'INSERT INTO email_outbox (sender, to_email, to_name, subject, body_html, body_text, attachment_path, attachment_name)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$sender, $toEmail, $toName, mb_substr($subject, 0, 200), $html, $text, $attachmentPath, $attachmentName]
        );
        return self::deliver($id);
    }

    /** Sends one outbox row. */
    public static function deliver(int $id): bool
    {
        $row = DB::one('SELECT * FROM email_outbox WHERE id = ?', [$id]);
        if (!$row || $row['status'] === 'sent') {
            return (bool) $row;
        }
        $error = null;
        try {
            if (strtolower((string) env('MAIL_DRIVER', 'smtp')) === 'log') {
                self::writeLog($row);
            } else {
                self::smtp($row);
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        if ($error === null) {
            DB::exec("UPDATE email_outbox SET status = 'sent', attempts = attempts + 1, sent_at = NOW(), last_error = NULL WHERE id = ?", [$id]);
            return true;
        }
        DB::exec(
            "UPDATE email_outbox SET status = 'failed', attempts = attempts + 1, last_error = ? WHERE id = ?",
            [mb_substr($error, 0, 500), $id]
        );
        app_log('mail', 'Email #' . $id . ' to ' . $row['to_email'] . ' failed: ' . $error);
        return false;
    }

    /** Retries failed/pending emails (called by cron). */
    public static function retryPending(): int
    {
        $ids = DB::column(
            "SELECT id FROM email_outbox WHERE status IN ('pending','failed') AND attempts < ? ORDER BY id LIMIT 50",
            [self::MAX_ATTEMPTS]
        );
        $sent = 0;
        foreach ($ids as $id) {
            if (self::deliver((int) $id)) {
                $sent++;
            }
        }
        return $sent;
    }

    private static function smtp(array $row): void
    {
        require_once APP_ROOT . '/PHPMailer/src/Exception.php';
        require_once APP_ROOT . '/PHPMailer/src/PHPMailer.php';
        require_once APP_ROOT . '/PHPMailer/src/SMTP.php';

        $isRecovery = $row['sender'] === 'recovery';
        $username = (string) env('MAIL_USERNAME', '');
        $password = (string) env($isRecovery ? 'MAIL_PASSWORD_RECOVERY' : 'MAIL_PASSWORD_REGISTRATION', '');
        $from = (string) env($isRecovery ? 'MAIL_FROM_RECOVERY' : 'MAIL_FROM_REGISTRATION', $username);
        if ($username === '' || $password === '' || $from === '') {
            throw new RuntimeException('Mail sender is not configured in .env (MAIL_USERNAME, MAIL_PASSWORD_*, MAIL_FROM_*).');
        }

        $mail = new PHPMailer(true);
        $mail->CharSet = 'UTF-8';
        $mail->isSMTP();
        $mail->Host = (string) env('MAIL_HOST', 'smtp.gmail.com');
        $mail->SMTPAuth = true;
        $mail->Username = $username;
        $mail->Password = $password;
        $encryption = strtolower((string) env('MAIL_ENCRYPTION', 'tls'));
        $mail->SMTPSecure = $encryption === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int) env('MAIL_PORT', '587');
        $mail->Timeout = 20;
        $mail->setFrom($from, (string) env('MAIL_FROM_NAME', Settings::get('company_name', 'Mutya Rice Mill')));
        $mail->addAddress($row['to_email'], (string) ($row['to_name'] ?? ''));
        $mail->isHTML(true);
        $mail->Subject = $row['subject'];
        $mail->Body = $row['body_html'];
        $mail->AltBody = $row['body_text'];
        if (!empty($row['attachment_path'])) {
            $path = STORAGE . '/' . ltrim((string) $row['attachment_path'], '/');
            if (is_file($path)) {
                $mail->addAttachment($path, (string) ($row['attachment_name'] ?: basename($path)));
            }
        }
        try {
            $mail->send();
        } catch (MailException $e) {
            throw new RuntimeException($mail->ErrorInfo ?: $e->getMessage(), 0, $e);
        }
    }

    private static function writeLog(array $row): void
    {
        $line = str_repeat('=', 70) . PHP_EOL
            . 'Date: ' . date('Y-m-d H:i:s') . PHP_EOL
            . 'Sender: ' . $row['sender'] . PHP_EOL
            . 'To: ' . $row['to_name'] . ' <' . $row['to_email'] . '>' . PHP_EOL
            . 'Subject: ' . $row['subject'] . PHP_EOL
            . ($row['attachment_path'] ? 'Attachment: ' . $row['attachment_path'] . PHP_EOL : '')
            . PHP_EOL . $row['body_text'] . PHP_EOL;
        $dir = STORAGE . '/logs';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/mail.log', $line, FILE_APPEND | LOCK_EX);
    }

    // -----------------------------------------------------------------
    // Templates
    // -----------------------------------------------------------------

    /**
     * Builds a branded email. $lines are paragraphs (plain text, escaped here).
     * Returns [html, text].
     */
    public static function template(string $lang, string $heading, array $lines, ?string $buttonLabel = null, ?string $buttonUrl = null, ?string $code = null): array
    {
        $company = Settings::get('company_name', 'Mutya Rice Mill');
        $html = '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f1f5f4;font-family:Segoe UI,Arial,sans-serif;color:#0f172a">';
        $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f4;padding:24px 0"><tr><td align="center">';
        $html .= '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0">';
        $html .= '<tr><td style="background:#064e3b;padding:20px 28px;color:#ffffff;font-size:18px;font-weight:700">' . e($company) . '</td></tr>';
        $html .= '<tr><td style="padding:28px">';
        $html .= '<h1 style="margin:0 0 16px;font-size:20px;color:#0f172a">' . e($heading) . '</h1>';
        $text = $heading . "\n\n";
        foreach ($lines as $line) {
            $html .= '<p style="margin:0 0 14px;font-size:15px;line-height:1.6;color:#334155">' . nl2br(e($line)) . '</p>';
            $text .= $line . "\n\n";
        }
        if ($code !== null) {
            $html .= '<p style="margin:8px 0 18px"><span style="display:inline-block;font-size:30px;letter-spacing:8px;font-weight:800;background:#ecfdf5;color:#065f46;padding:12px 20px;border-radius:12px">' . e($code) . '</span></p>';
            $text .= $code . "\n\n";
        }
        if ($buttonLabel !== null && $buttonUrl !== null) {
            $html .= '<p style="margin:8px 0 20px"><a href="' . e($buttonUrl) . '" style="display:inline-block;background:#065f46;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:10px">' . e($buttonLabel) . '</a></p>';
            $html .= '<p style="margin:0 0 14px;font-size:12px;color:#64748b;word-break:break-all">' . e($buttonUrl) . '</p>';
            $text .= $buttonLabel . ': ' . $buttonUrl . "\n\n";
        }
        $footer = tl($lang, 'email.footer', ['company' => $company]);
        $html .= '</td></tr><tr><td style="padding:16px 28px;background:#f8fafc;font-size:12px;color:#64748b">' . e($footer) . '</td></tr>';
        $html .= '</table></td></tr></table></body></html>';
        $text .= "--\n" . $footer;
        return [$html, $text];
    }

    /** Sends a translated email to a user (in that user's language). */
    public static function toUser(array $user, string $subjectKey, string $headingKey, array $lineKeys, array $params = [], ?string $buttonKey = null, ?string $buttonUrl = null, string $sender = 'registration', ?string $attachmentPath = null, ?string $attachmentName = null, ?string $code = null): bool
    {
        $lang = I18n::pick($user['language'] ?? null);
        $params = array_merge(['name' => $user['full_name'] ?? '', 'company' => Settings::get('company_name', 'Mutya Rice Mill')], $params);
        $lines = [];
        foreach ($lineKeys as $key) {
            $lines[] = tl($lang, $key, $params);
        }
        [$html, $text] = self::template(
            $lang,
            tl($lang, $headingKey, $params),
            $lines,
            $buttonKey ? tl($lang, $buttonKey, $params) : null,
            $buttonUrl,
            $code
        );
        return self::send($sender, (string) $user['email'], (string) ($user['full_name'] ?? ''), tl($lang, $subjectKey, $params), $html, $text, $attachmentPath, $attachmentName);
    }
}
