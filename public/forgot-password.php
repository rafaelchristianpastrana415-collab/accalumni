<?php
require_once __DIR__ . '/../app/bootstrap.php';

$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$errors = [];
$submitted = false;

if (is_post()) {
    verify_csrf();
    $submitted = true;

    if (too_many_attempts('reset_request_' . sha1(($email ?: 'unknown') . '|' . ($_SERVER['REMOTE_ADDR'] ?? '')), 5, 900)) {
        $errors['general'] = 'Too many reset requests. Please wait 15 minutes and try again.';
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    } else {
        $account = db_one('SELECT * FROM alumni_accounts WHERE email = ?', [$email]);
        if ($account !== null) {
            $code = otp_store($email, 'reset', ['account_id' => (int) $account['id']]);
            $sent = send_verification_email($email, $code, '', 'reset');
            unset($_SESSION['dev_code']);
            if (DEV_SHOW_CODE) {
                $_SESSION['dev_code'] = $code;
            }
            record_attempt('reset_request_' . sha1(($email ?: 'unknown') . '|' . ($_SERVER['REMOTE_ADDR'] ?? '')));
            if (!$sent) {
                flash('warning', 'The email could not be sent. The code was saved to the mail log.');
            }
        }
        redirect('reset-password.php?email=' . urlencode($email));
    }
}

$pageTitle = 'Forgot Password';
$activeNav = 'login';
require __DIR__ . '/../app/views/public-header.php';
?>

<div class="auth-wrap">
    <div class="container">
        <div class="auth-shell">
            <aside class="auth-aside">
                <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="">
                <span class="eyebrow" style="color: var(--gold-light);">Account recovery</span>
                <h2>Let us send you a new code.</h2>
                <p>Enter the email address on your alumni account. If it is registered, a six-digit reset code will be sent to that inbox.</p>
                <ul>
                    <li>The code expires after 15 minutes</li>
                    <li>Your password stays unchanged until the code is confirmed</li>
                    <li>Contact the alumni office if you no longer use that email</li>
                </ul>
            </aside>

            <div class="auth-form">
                <h1>Forgot your password?</h1>
                <p class="auth-sub">We will send a reset code if the email is registered.</p>

                <?php if (isset($errors['general'])): ?>
                    <div class="alert alert-error mb-2"><span><?= e($errors['general']) ?></span></div>
                <?php endif; ?>

                <form method="post" action="<?= e(app_url('forgot-password.php')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <div class="field">
                        <label for="email">Email address</label>
                        <input class="input <?= isset($errors['email']) ? 'has-error' : '' ?>" type="email" id="email" name="email" value="<?= e($email) ?>" required autocomplete="email" autofocus>
                        <?php if (isset($errors['email'])): ?><span class="error"><?= e($errors['email']) ?></span><?php endif; ?>
                    </div>
                    <button class="btn btn-primary btn-block mt-2" type="submit">Send reset code</button>
                </form>

                <div class="auth-links">
                    <a href="<?= e(app_url('login.php')) ?>">Back to log in</a>
                    <a href="<?= e(app_url('register.php')) ?>">Register instead</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
