<?php
require_once __DIR__ . '/../app/bootstrap.php';

if (current_account() !== null) {
    redirect('alumni/index.php');
}

$email = strtolower(trim((string) ($_POST['email'] ?? query('email'))));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    flash('error', 'Please register first so we can send a verification code.');
    redirect('register.php');
}

$verification = otp_latest($email, 'registration');
$errors = [];
$devCode = DEV_SHOW_CODE ? ($_SESSION['dev_code'] ?? null) : null;

if (is_post()) {
    verify_csrf();
    $action = post('action', 'verify');
    $throttleKey = otp_verify_throttle_key($email);

    if (too_many_attempts($throttleKey, OTP_MAX_VERIFY_ATTEMPTS, 900)) {
        $errors['general'] = 'Too many attempts. Please wait 15 minutes before trying again.';
    } elseif ($action === 'resend') {
        if ($verification === null) {
            $errors['general'] = 'There is no pending registration for this email. Please register again.';
        } else {
            $code = otp_refresh($verification);
            $sent = send_verification_email($email, $code, '', 'registration');
            unset($_SESSION['dev_code']);
            if (DEV_SHOW_CODE) {
                $_SESSION['dev_code'] = $code;
                $devCode = $code;
            }
            record_attempt($throttleKey);
            flash($sent ? 'info' : 'warning', $sent
                ? 'A new six-digit code was sent to ' . $email . '.'
                : 'The email could not be sent. The new code was saved to the mail log.');
            redirect('verify.php?email=' . urlencode($email));
        }
    } else {
        $code = post('code');
        $error = otp_check($verification, $code, 'registration', $throttleKey);

        if ($error !== null) {
            $errors['code'] = $error;
        } else {
            try {
                $accountId = otp_activate_registration($verification, $email);
                $account = db_one('SELECT * FROM alumni_accounts WHERE id = ?', [$accountId]);
                if ($account === null) {
                    throw new RuntimeException('Your account was created but could not be loaded. Please log in.');
                }

                clear_attempts($throttleKey);
                unset($_SESSION['dev_code']);
                login_account($account);
                flash('success', 'Your email is verified and your alumni record has been saved. Welcome to the ACC alumni portal.');
                redirect('alumni/index.php');
            } catch (RuntimeException $exception) {
                $errors['general'] = $exception->getMessage();
            } catch (PDOException $exception) {
                $duplicate = $exception->getCode() === '23000';
                $errors['general'] = $duplicate
                    ? 'This record is already claimed by another account. If this is your record, log in or reset your password instead.'
                    : (APP_DEBUG
                        ? 'Your account could not be saved: ' . $exception->getMessage()
                        : 'Your account could not be saved right now. Please try again.');
            }
        }
    }

    if ($errors !== []) {
        $verification = otp_latest($email, 'registration');
    }
}

$pageTitle = 'Verify Email';
$activeNav = 'register';
require __DIR__ . '/../app/views/public-header.php';
?>

<div class="auth-wrap">
    <div class="container">
        <div class="auth-shell">
            <aside class="auth-aside">
                <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="">
                <span class="eyebrow" style="color: var(--gold-light);">One last step</span>
                <h2>Confirm that the email is yours.</h2>
                <p>We sent a six-digit code to your inbox. Enter it here to activate your alumni account and save your first record.</p>
                <ul>
                    <li>The code expires after 15 minutes</li>
                    <li>Check your spam folder if it does not arrive</li>
                    <li>You can request a new code below</li>
                </ul>
            </aside>

            <div class="auth-form">
                <h1>Verify your email</h1>
                <p class="auth-sub">We sent a six-digit code to <strong><?= e(masked_email($email)) ?></strong>.</p>

                <?php if (isset($errors['general'])): ?>
                    <div class="alert alert-error mb-2"><span><?= e($errors['general']) ?></span></div>
                <?php endif; ?>

                <?php if ($devCode): ?>
                    <div class="dev-code">
                        <strong>Local development:</strong> your current code is
                        <span class="mono" style="font-weight:700; letter-spacing:2px;"><?= e($devCode) ?></span>.
                        Codes are also written to <span class="mono">storage/logs/mail.log</span>.
                    </div>
                <?php endif; ?>

                <?php if ($verification === null): ?>
                    <div class="alert alert-warning mt-2">
                        <span>There is no pending registration for this email address. It may already be verified.</span>
                    </div>
                    <div class="auth-links">
                        <a href="<?= e(app_url('login.php?email=' . urlencode($email))) ?>">Go to log in</a>
                        <a href="<?= e(app_url('register.php')) ?>">Register again</a>
                    </div>
                <?php else: ?>
                    <form method="post" action="<?= e(app_url('verify.php?email=' . urlencode($email))) ?>" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="email" value="<?= e($email) ?>">
                        <input type="hidden" name="action" value="verify">

                        <div class="field">
                            <label for="code">Six-digit code</label>
                            <input class="input code-input <?= isset($errors['code']) ? 'has-error' : '' ?>"
                                   type="text" id="code" name="code" inputmode="numeric" pattern="[0-9]{6}"
                                   maxlength="6" placeholder="000000" autocomplete="one-time-code" required autofocus>
                            <?php if (isset($errors['code'])): ?><span class="error"><?= e($errors['code']) ?></span><?php endif; ?>
                            <span class="hint">Code sent to <?= e($email) ?> · Expires <?= e(format_datetime($verification['expires_at'])) ?></span>
                        </div>

                        <button class="btn btn-primary btn-block mt-2" type="submit">Verify and open my account</button>
                    </form>

                    <form method="post" action="<?= e(app_url('verify.php?email=' . urlencode($email))) ?>" class="mt-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="email" value="<?= e($email) ?>">
                        <input type="hidden" name="action" value="resend">
                        <button class="btn btn-ghost btn-sm btn-block" type="submit">Resend code</button>
                    </form>

                    <div class="auth-links">
                        <a href="<?= e(app_url('register.php')) ?>">Wrong email? Start over</a>
                        <a href="<?= e(app_url('login.php')) ?>">Back to log in</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
