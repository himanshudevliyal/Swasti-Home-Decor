<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Sends a plain-text notification to the business inbox.
 * Returns 'sent', 'failed' or 'not_configured'. Never throws: an enquiry is already saved by then.
 */
function notify_admin(string $subject, array $fields, string $replyTo = ''): string
{
    if (env('SMTP_HOST') === '' || env('MAIL_TO') === '' || env('MAIL_FROM') === '') return 'not_configured';
    try {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host = env('SMTP_HOST');
        $m->Port = (int) env('SMTP_PORT', '587');
        $m->Timeout = 10;
        $user = env('SMTP_USER');
        $m->SMTPAuth = $user !== '';
        if ($m->SMTPAuth) {
            $m->Username = $user;
            $m->Password = env('SMTP_PASS');
        }
        $enc = strtolower(env('SMTP_ENCRYPTION', 'tls'));
        if ($enc === 'ssl') $m->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        elseif ($enc === 'tls') $m->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        else { $m->SMTPSecure = ''; $m->SMTPAutoTLS = false; }
        $m->CharSet = 'UTF-8';
        $m->setFrom(env('MAIL_FROM'), env('MAIL_FROM_NAME', 'Website'));
        $m->addAddress(env('MAIL_TO'));
        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $m->addReplyTo($replyTo);
        $m->Subject = str_replace(["\r", "\n"], ' ', $subject);
        $body = '';
        foreach ($fields as $label => $value) {
            if ((string) $value !== '') $body .= $label . ': ' . $value . "\n";
        }
        $m->Body = $body;
        $m->send();
        return 'sent';
    } catch (Throwable $e) {
        error_log('Mail failed: ' . $e->getMessage());
        return 'failed';
    }
}
