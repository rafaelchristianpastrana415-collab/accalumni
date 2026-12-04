<?php
require_once __DIR__ . '/../app/bootstrap.php';

if (current_account() !== null) {
    redirect('alumni/index.php');
}

$email = strtolower(trim((string) ($_POST['email'] ?? query('email'))));
$errors = [];
$devCode = DEV_SHOW_CODE ? ($_SESSION['dev_code'] ?? null) : null;

$verification = ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL))
    ? otp_latest($email, 'reset')
    : null;

if (is_post()) {
    verify_csrf();

    $code = post('code');
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');
    $throttleKey = 'reset_' . sha1($email);

    if (too_many_attempts($throttleKey, 12, 900)) {
        $errors['general'] = 'Too many attempts. Please wait 15 minutes and try again.';
    } elseif (($codeError = otp_check($verification, $code, 'reset', $throttleKey)) !== null) {
        $errors[$verification === null ? 'general' : 'code'] = $codeError;
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters.';
    } elseif (strlen($password) > 72) {
        $errors['password'] = 'Password must not be longer than 72 characters.';
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors['password'] = 'Password must contain at least one letter and one number.';
    } elseif ($confirm !== $password) {
        $errors['password_confirm'] = 'The two passwords do not match.';
    } else {
        $account = db_one('SELECT * FROM alumni_accounts WHERE email = ?', [$email]);
        if ($account === null) {
            $errors['general'] = 'The account for this email could not be found.';
        } else {
            db_run('UPDATE alumni_accounts SET password_hash = ? WHERE id = ?', [
                password_hash($password, PASSWORD_DEFAULT),
                (int) $account['id'],
            ]);
            db_run('DELETE FROM email_verifications WHERE email = ? AND purpose = ?', [$email, 'reset']);
            unset($_SESSION['dev_code']);
            clear_attempts('reset_' . sha1($email));
            flash('success', 'Your password has been changed. You can now log in with the new password.');
            redirect('login.php?email=' . urlencode($email));
        }
    }
}

$pageTitle = 'Reset Password';
$activeNav = 'login';
require __DIR__ . '/../app/views/public-header.php';
?>

<div class="auth-wrap">
    <div class="container">
        <div class="auth-shell">
            <aside class="auth-aside">
                <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="">
                <span class="eyebrow" style="color: var(--gold-light);">Account recovery</span>
                <h2>Choose a new password.</h2>
                <p>Enter the six-digit code sent to your email and set a new password for your alumni account.</p>
            </aside>

            <div class="auth-form">
                <h1>Reset your password</h1>
                <p class="auth-sub">
                    <?php if ($email !== ''): ?>
                        Reset code for <strong><?= e($email) ?></strong>
                    <?php else: ?>
                        Open this page from the “Forgot password” form.
                    <?php endif; ?>
                </p>

                <?php if (isset($errors['general'])): ?>
                    <div class="alert alert-error mb-2"><span><?= e($errors['general']) ?></span></div>
                <?php endif; ?>

                <?php if ($devCode): ?>
                    <div class="dev-code">
                        <strong>Local development:</strong> your reset code is
                        <span class="mono" style="font-weight:700; letter-spacing:2px;"><?= e($devCode) ?></span>.
                    </div>
                <?php endif; ?>

                <?php if ($email === '' || $verification === null): ?>
                    <div class="alert alert-warning mt-2">
                        <span>No active reset request was found. Please request a new code from the forgot password page.</span>
                    </div>
                    <a class="btn btn-primary btn-block mt-2" href="<?= e(app_url('forgot-password.php')) ?>">Request a reset code</a>
                <?php else: ?>
                    <form method="post" action="<?= e(app_url('reset-password.php?email=' . urlencode($email))) ?>" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="email" value="<?= e($email) ?>">

                        <div class="field mb-2">
                            <label for="code">Six-digit reset code</label>
                            <input class="input code-input <?= isset($errors['code']) ? 'has-error' : '' ?>" type="text" id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" autocomplete="one-time-code" required>
                            <?php if (isset($errors['code'])): ?><span class="error"><?= e($errors['code']) ?></span><?php endif; ?>
                        </div>

                        <div class="field mb-2">
                            <label for="password">New password</label>
                            <div class="password-wrap">
                                <input class="input <?= isset($errors['password']) ? 'has-error' : '' ?>" type="password" id="password" name="password" minlength="8" required autocomplete="new-password">
                                <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Show password">Show</button>
                            </div>
                            <span class="hint">At least 8 characters, with a letter and a number.</span>
                            <?php if (isset($errors['password'])): ?><span class="error"><?= e($errors['password']) ?></span><?php endif; ?>
                        </div>

                        <div class="field">
                            <label for="password_confirm">Confirm new password</label>
                            <div class="password-wrap">
                                <input class="input <?= isset($errors['password_confirm']) ? 'has-error' : '' ?>" type="password" id="password_confirm" name="password_confirm" minlength="8" required autocomplete="new-password">
                                <button type="button" class="password-toggle" data-toggle-password="password_confirm" aria-label="Show password">Show</button>
                            </div>
                            <?php if (isset($errors['password_confirm'])): ?><span class="error"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
                        </div>

                        <button class="btn btn-primary btn-block mt-2" type="submit">Save new password</button>
                    </form>
                <?php endif; ?>

                <div class="auth-links">
                    <a href="<?= e(app_url('forgot-password.php')) ?>">Request a new code</a>
                    <a href="<?= e(app_url('login.php')) ?>">Back to log in</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
