<?php
declare(strict_types=1);

/**
 * Six-digit email OTP handling for registration, profile claiming and
 * password reset. Codes are stored as bcrypt hashes in email_verifications;
 * the plain code only exists in the email and (in development) the session.
 */

const OTP_TTL_MINUTES = 15;
const OTP_MAX_VERIFY_ATTEMPTS = 12;
const OTP_MAX_RESENDS = 5;
const OTP_RESEND_COOLDOWN_SECONDS = 60;

function otp_latest(string $email, string $purpose): ?array
{
    return db_one(
        'SELECT * FROM email_verifications WHERE email = ? AND purpose = ? ORDER BY id DESC LIMIT 1',
        [strtolower(trim($email)), $purpose]
    );
}

/** Creates a new pending code and returns the plain six-digit value. */
function otp_store(string $email, string $purpose, array $payload, ?string $picturePath = null): string
{
    $email = strtolower(trim($email));
    $code = random_code();

    db_run('DELETE FROM email_verifications WHERE email = ? AND purpose = ?', [$email, $purpose]);
    db_run(
        'INSERT INTO email_verifications (email, code_hash, form_data, picture_path, purpose, expires_at, created_at)
         VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . OTP_TTL_MINUTES . ' MINUTE), NOW())',
        [
            $email,
            password_hash($code, PASSWORD_DEFAULT),
            json_encode($payload, JSON_UNESCAPED_UNICODE),
            $picturePath,
            $purpose,
        ]
    );

    return $code;
}

/** Replaces an existing pending code and restarts the expiry window. */
function otp_refresh(array $verification): string
{
    $code = random_code();
    db_run(
        'UPDATE email_verifications
         SET code_hash = ?, expires_at = DATE_ADD(NOW(), INTERVAL ' . OTP_TTL_MINUTES . ' MINUTE), created_at = NOW()
         WHERE id = ?',
        [password_hash($code, PASSWORD_DEFAULT), (int) $verification['id']]
    );

    return $code;
}

/**
 * Returns a user-facing error, or null when the code is valid. A wrong code is
 * counted against the optional throttle key; the caller consumes the row after
 * success.
 */
function otp_check(?array $verification, string $code, string $purpose = 'registration', ?string $throttleKey = null): ?string
{
    $label = $purpose === 'reset' ? ' reset code' : ' code';

    if ($verification === null) {
        return $purpose === 'reset'
            ? 'There is no active password reset for this email. Please request a new code.'
            : 'There is no pending verification for this email. Please register again.';
    }
    if (strtotime($verification['expires_at']) < time()) {
        return 'This' . $label . ' has expired. Please request a new one.';
    }
    if (!preg_match('/^\d{6}$/', $code)) {
        return 'Please enter the six-digit code from your email.';
    }
    if (!password_verify($code, $verification['code_hash'])) {
        if ($throttleKey !== null) {
            record_attempt($throttleKey);
        }
        return 'The' . $label . ' is incorrect. Please check your email and try again.';
    }

    return null;
}

/**
 * Creates the account and claims/creates the first alumni record after a
 * registration code is confirmed. Returns the new account id.
 *
 * Throws RuntimeException for a recoverable conflict (for example an email
 * that was registered in another tab) and lets PDO/database errors bubble up.
 */
function otp_activate_registration(array $verification, string $email): int
{
    $email = strtolower(trim($email));
    $payload = json_decode((string) ($verification['form_data'] ?? ''), true);

    if (!is_array($payload) || empty($payload['password_hash'])) {
        throw new RuntimeException('The saved registration data is incomplete. Please register again.');
    }
    if (db_value('SELECT COUNT(*) FROM alumni_accounts WHERE email = ?', [$email], 0) > 0) {
        db_run('DELETE FROM email_verifications WHERE email = ? AND purpose = ?', [$email, 'registration']);
        throw new RuntimeException('An account with this email already exists. Please log in.');
    }
    if (alias_account_email($email) !== null) {
        throw new RuntimeException('An account with this email already exists. Please log in or reset your password.');
    }

    $payload['email'] = $email;

    $claimId = (int) ($payload['claim_record_id'] ?? 0);
    $claimRecord = null;
    if ($claimId > 0) {
        $claimRecord = db_one('SELECT * FROM alumni WHERE id = ?', [$claimId]);
        if ($claimRecord === null) {
            throw new RuntimeException('The alumni record for this claim could not be found. Please request manual verification.');
        }
        if (strcasecmp((string) $claimRecord['email'], $email) !== 0) {
            throw new RuntimeException('The email on file for this record has changed. Please request manual verification.');
        }
        $conflict = db_one(
            'SELECT id FROM alumni WHERE email = ? AND education_level = ? AND id <> ? LIMIT 1',
            [$email, (string) $claimRecord['education_level'], $claimId]
        );
        if ($conflict !== null) {
            throw new RuntimeException('Another record already uses this email for the same education level. Please request manual verification.');
        }
    }

    $identityData = $claimRecord !== null
        ? [
            'first_name'    => (string) $claimRecord['first_name'],
            'last_name'     => (string) $claimRecord['last_name'],
            'date_of_birth' => (string) $claimRecord['date_of_birth'],
            'email'         => $email,
        ]
        : $payload;
    $identity = claimed_identity_conflict($identityData);
    if ($identity !== null && ($claimRecord !== null ? !empty($identity['has_account']) : true)) {
        throw new RuntimeException('An account for this alumnus already exists under another email address. Please log in or reset your password.');
    }

    db()->beginTransaction();
    try {
        db_run(
            'INSERT INTO alumni_accounts (email, password_hash, created_at) VALUES (?, ?, NOW())',
            [$email, $payload['password_hash']]
        );
        $accountId = (int) db()->lastInsertId();

        if ($claimRecord !== null) {
            $contact = trim((string) ($payload['contact_number'] ?? ''));
            if ($contact !== '' && $contact !== (string) ($claimRecord['contact_number'] ?? '')) {
                db_run('UPDATE alumni SET contact_number = ? WHERE id = ?', [$contact, $claimId]);
            }
            $recordId = $claimId;
        } else {
            $existing = db_one(
                'SELECT * FROM alumni WHERE email = ? AND education_level = ? ORDER BY id LIMIT 1',
                [$email, $payload['education_level']]
            );
            if ($existing !== null) {
                update_shared_personal($email, $existing, $payload, $accountId, 'Alumni');
                update_education_record($existing, $payload, $existing['profile_picture'], $accountId, 'Alumni');
                $recordId = (int) $existing['id'];
            } else {
                $recordId = insert_record($payload, 'Alumni');
            }
        }

        $picturePath = trim((string) ($verification['picture_path'] ?? ''));
        if ($picturePath !== '') {
            $filename = basename($picturePath);
            $source = STORAGE_PATH . '/tmp/' . $filename;
            $targetDir = UPLOAD_DIR . '/profile';
            if (is_file($source)) {
                if (!is_dir($targetDir)) {
                    @mkdir($targetDir, 0775, true);
                }
                if (@rename($source, $targetDir . '/' . $filename)) {
                    db_run('UPDATE alumni SET profile_picture = ? WHERE id = ?', ['uploads/profile/' . $filename, $recordId]);
                }
            }
        }

        db_run('DELETE FROM email_verifications WHERE email = ? AND purpose = ?', [$email, 'registration']);
        db()->commit();

        return $accountId;
    } catch (Throwable $exception) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $exception;
    }
}

function otp_verify_throttle_key(string $email): string
{
    return 'verify_' . sha1(strtolower(trim($email)));
}

function otp_resend_throttle_key(string $email): string
{
    return 'verify_resend_' . sha1(strtolower(trim($email)) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}
