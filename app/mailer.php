<?php
declare(strict_types=1);

function mail_is_configured(): bool
{
    return MAIL_HOST !== '' && MAIL_USERNAME !== '';
}

function write_mail_log(string $to, string $subject, string $body, string $status): void
{
    $directory = STORAGE_PATH . '/logs';
    if (!is_dir($directory)) {
        @mkdir($directory, 0775, true);
    }
    $entry = sprintf(
        "[%s] %s | To: %s | Subject: %s\n%s\n%s\n",
        date('Y-m-d H:i:s'),
        $status,
        $to,
        $subject,
        str_repeat('-', 60),
        $body
    );
    @file_put_contents($directory . '/mail.log', $entry, FILE_APPEND | LOCK_EX);
}

function send_email(string $to, string $subject, string $htmlBody, string $plainBody = ''): bool
{
    $plain = $plainBody !== '' ? $plainBody : trim(strip_tags($htmlBody));

    if (mail_is_configured() && class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = MAIL_HOST;
            $mail->Port = MAIL_PORT;
            $mail->SMTPAuth = true;
            $mail->Username = MAIL_USERNAME;
            $mail->Password = MAIL_PASSWORD;
            if (MAIL_ENCRYPTION !== '') {
                $mail->SMTPSecure = MAIL_ENCRYPTION;
            }
            $mail->CharSet = 'UTF-8';
            // Gmail only accepts a From address it owns; fall back to the SMTP
            // login when MAIL_FROM_ADDRESS is left blank.
            $mail->setFrom(MAIL_FROM_ADDRESS !== '' ? MAIL_FROM_ADDRESS : MAIL_USERNAME, MAIL_FROM_NAME);
            $mail->addAddress($to);
            $mail->isHTML(true);
            $mail->Timeout = 20;
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $plain;
            $mail->send();
            write_mail_log($to, $subject, $plain, 'SENT');
            return true;
        } catch (\Throwable $exception) {
            write_mail_log($to, $subject, $plain . "\n\nSMTP error: " . $exception->getMessage(), 'FAILED');
            return false;
        }
    }

    write_mail_log($to, $subject, $plain, 'NOT-SENT (SMTP not configured)');
    return false;
}

function verification_email_html(string $name, string $code, string $purpose): string
{
    $intro = $purpose === 'reset'
        ? 'We received a request to reset the password of your ACC Alumni account.'
        : 'Thank you for registering with the ACC Alumni Management System.';
    $name = e($name !== '' ? $name : 'Alumnus/Alumna');

    return '<!doctype html><html><body style="margin:0;padding:24px;background:#f5f1e8;font-family:Arial,Helvetica,sans-serif;color:#2d2d2d;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e6ddc9;">'
        . '<tr><td style="background:#146c43;padding:24px 28px;color:#ffffff;">'
        . '<div style="font-size:12px;letter-spacing:2px;color:#e7c873;text-transform:uppercase;">Aklan Catholic College</div>'
        . '<div style="font-size:20px;font-weight:bold;margin-top:6px;">Alumni Management System</div>'
        . '</td></tr>'
        . '<tr><td style="padding:28px;">'
        . '<p style="margin:0 0 14px;font-size:15px;">Dear ' . $name . ',</p>'
        . '<p style="margin:0 0 18px;font-size:15px;line-height:1.6;">' . $intro . '</p>'
        . '<p style="margin:0 0 10px;font-size:15px;">Your six-digit verification code is:</p>'
        . '<div style="font-size:34px;font-weight:bold;letter-spacing:10px;color:#0a3f27;background:#faf5e9;border:1px dashed #c9a24a;border-radius:8px;padding:18px;text-align:center;">' . e($code) . '</div>'
        . '<p style="margin:18px 0 0;font-size:13px;color:#666;line-height:1.6;">This code expires in 15 minutes. If you did not request this code, you may safely ignore this email.</p>'
        . '</td></tr>'
        . '<tr><td style="background:#faf7f0;padding:16px 28px;font-size:12px;color:#7a7a7a;">'
        . 'Office of Student Affairs · Aklan Catholic College · GM Reyes Street, Kalibo, Aklan'
        . '</td></tr></table></body></html>';
}

function claim_access_email_html(string $name, string $link): string
{
    $name = e($name !== '' ? $name : 'Alumnus/Alumna');

    return '<!doctype html><html><body style="margin:0;padding:24px;background:#f5f1e8;font-family:Arial,Helvetica,sans-serif;color:#2d2d2d;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e6ddc9;">'
        . '<tr><td style="background:#146c43;padding:24px 28px;color:#ffffff;">'
        . '<div style="font-size:12px;letter-spacing:2px;color:#e7c873;text-transform:uppercase;">Aklan Catholic College</div>'
        . '<div style="font-size:20px;font-weight:bold;margin-top:6px;">Alumni Management System</div>'
        . '</td></tr>'
        . '<tr><td style="padding:28px;">'
        . '<p style="margin:0 0 14px;font-size:15px;">Dear ' . $name . ',</p>'
        . '<p style="margin:0 0 18px;font-size:15px;line-height:1.6;">Your request to claim your alumni profile has been approved by the Office of Student Affairs. '
        . 'Use the secure link below to set your password and activate your account.</p>'
        . '<p style="margin:26px 0;text-align:center;">'
        . '<a href="' . e($link) . '" style="display:inline-block;background:#146c43;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;padding:14px 26px;border-radius:8px;">Set my password</a>'
        . '</p>'
        . '<p style="margin:0 0 10px;font-size:13px;color:#666;line-height:1.6;">This link can be used once and expires in 7 days. '
        . 'If it expires, request a new link from the alumni office.</p>'
        . '<p style="margin:10px 0 0;font-size:12px;color:#888;word-break:break-all;">' . e($link) . '</p>'
        . '</td></tr>'
        . '<tr><td style="background:#faf7f0;padding:16px 28px;font-size:12px;color:#7a7a7a;">'
        . 'Office of Student Affairs · Aklan Catholic College · GM Reyes Street, Kalibo, Aklan'
        . '</td></tr></table></body></html>';
}

function send_claim_access_email(string $email, string $name, string $link): bool
{
    $html = claim_access_email_html($name, $link);
    $text = "Aklan Catholic College Alumni Management System\n\n"
        . "Dear " . ($name !== '' ? $name : 'Alumnus/Alumna') . ",\n\n"
        . "Your profile claim has been approved. Open this link to set your password and activate your account:\n"
        . $link . "\n\n"
        . "The link can be used once and expires in 7 days.";

    return send_email($email, 'ACC Alumni - Claim your alumni profile', $html, $text);
}

function send_verification_email(string $email, string $code, string $name, string $purpose): bool
{
    $subject = $purpose === 'reset'
        ? 'ACC Alumni - Password reset code'
        : 'ACC Alumni - Email verification code';
    $html = verification_email_html($name, $code, $purpose);
    $text = "Aklan Catholic College Alumni Management System\n\n"
        . ($purpose === 'reset'
            ? "We received a request to reset your password.\n"
            : "Thank you for registering.\n")
        . "Your six-digit verification code is: {$code}\n\n"
        . "This code expires in 15 minutes.";

    return send_email($email, $subject, $html, $text);
}
