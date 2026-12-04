<?php
require_once __DIR__ . '/../../app/bootstrap.php';

function otp_resend_fail(string $message, int $status, array $extra = []): never
{
    json_response(array_merge(['ok' => false, 'message' => $message], $extra), $status);
}

if (!is_post()) {
    header('Allow: POST');
    otp_resend_fail('Use POST to request a new code.', 405);
}

if (!csrf_is_valid()) {
    otp_resend_fail('Your session has expired. Refresh the page and try again.', 419);
}

$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$purpose = post('purpose', 'registration');

if (!in_array($purpose, ['registration', 'reset'], true)) {
    otp_resend_fail('Unknown verification purpose.', 422);
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    otp_resend_fail('Please provide a valid email address.', 422, [
        'errors' => ['email' => 'Please enter a valid email address.'],
    ]);
}

$throttleKey = otp_resend_throttle_key($email);
if (too_many_attempts($throttleKey, OTP_MAX_RESENDS, 900)) {
    otp_resend_fail('Too many code requests. Please wait 15 minutes and try again.', 429, [
        'retry_after' => 900,
    ]);
}

$verification = otp_latest($email, $purpose);
$genericMessage = 'If a pending verification exists for this email, a new six-digit code has been sent. It expires in 15 minutes.';

if ($verification === null) {
    // Record the attempt anyway so the endpoint is throttled the same way for
    // unknown emails, and the response does not reveal whether one exists.
    record_attempt($throttleKey);
    json_response(['ok' => true, 'message' => $genericMessage]);
}

$elapsed = time() - (int) strtotime((string) $verification['created_at']);
if ($elapsed < OTP_RESEND_COOLDOWN_SECONDS) {
    otp_resend_fail(
        'Please wait ' . (OTP_RESEND_COOLDOWN_SECONDS - max(0, $elapsed)) . ' seconds before requesting another code.',
        429,
        ['retry_after' => OTP_RESEND_COOLDOWN_SECONDS - max(0, $elapsed)]
    );
}

$code = otp_refresh($verification);
$sent = send_verification_email($email, $code, '', $purpose);
record_attempt($throttleKey);

unset($_SESSION['dev_code']);
$payload = [
    'ok'      => true,
    'message' => $genericMessage,
];

if (DEV_SHOW_CODE) {
    $_SESSION['dev_code'] = $code;
    $payload['dev_code'] = $code;
}

if (!$sent) {
    $payload['warning'] = 'The email could not be sent. The code was written to the mail log instead.';
}

json_response($payload);
