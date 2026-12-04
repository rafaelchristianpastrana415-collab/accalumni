<?php
require_once __DIR__ . '/../../app/bootstrap.php';

function otp_fail(string $message, int $status, array $extra = []): never
{
    json_response(array_merge(['ok' => false, 'message' => $message], $extra), $status);
}

if (!is_post()) {
    header('Allow: POST');
    otp_fail('Use POST to verify a code.', 405);
}

if (!csrf_is_valid()) {
    otp_fail('Your session has expired. Refresh the page and try again.', 419);
}

if (current_account() !== null) {
    json_response([
        'ok'       => false,
        'message'  => 'You are already logged in.',
        'redirect' => app_url('alumni/index.php'),
    ], 409);
}

$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$code = trim((string) ($_POST['code'] ?? ''));

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    otp_fail('Please provide the email address you registered with.', 422, [
        'errors' => ['email' => 'Please enter a valid email address.'],
    ]);
}
if ($code === '') {
    otp_fail('Please enter the six-digit code from your email.', 422, [
        'errors' => ['code' => 'Please enter the six-digit code from your email.'],
    ]);
}

$throttleKey = otp_verify_throttle_key($email);
if (too_many_attempts($throttleKey, OTP_MAX_VERIFY_ATTEMPTS, 900)) {
    otp_fail('Too many attempts. Please wait 15 minutes and try again.', 429, [
        'retry_after' => 900,
    ]);
}

$verification = otp_latest($email, 'registration');
if ($verification === null) {
    otp_fail('There is no pending registration for this email. Please register again.', 410, [
        'errors' => ['code' => 'There is no pending registration for this email. Please register again.'],
    ]);
}

$error = otp_check($verification, $code, 'registration', $throttleKey);
if ($error !== null) {
    $expired = strtotime($verification['expires_at']) < time();
    otp_fail($error, $expired ? 410 : 422, [
        'expired' => $expired,
        'errors'  => ['code' => $error],
    ]);
}

try {
    $accountId = otp_activate_registration($verification, $email);
} catch (RuntimeException $exception) {
    otp_fail($exception->getMessage(), 409);
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        otp_fail('This record is already claimed by another account. If this is your record, log in or reset your password instead.', 409);
    }
    otp_fail(
        APP_DEBUG
            ? 'Your account could not be saved: ' . $exception->getMessage()
            : 'Your account could not be saved right now. Please try again.',
        500
    );
}

clear_attempts($throttleKey);
unset($_SESSION['dev_code']);

$account = db_one('SELECT * FROM alumni_accounts WHERE id = ?', [$accountId]);
if ($account === null) {
    otp_fail('Your account was created but could not be loaded. Please log in.', 500);
}
login_account($account);

json_response([
    'ok'       => true,
    'message'  => 'Your email is verified and your alumni record has been saved.',
    'redirect' => app_url('alumni/index.php'),
]);
