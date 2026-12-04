<?php
require_once __DIR__ . '/../app/bootstrap.php';

if (current_account() !== null) {
    redirect('alumni/index.php');
}

$email = strtolower(trim((string) ($_POST['email'] ?? query('email'))));
$errors = [];

if (is_post()) {
    verify_csrf();
    $password = (string) ($_POST['password'] ?? '');

    if (too_many_attempts('login_' . sha1($email . '|' . ($_SERVER['REMOTE_ADDR'] ?? '')), 8, 600)) {
        $errors['general'] = 'Too many login attempts. Please wait a few minutes and try again.';
    } elseif ($email === '' || $password === '') {
        $errors['general'] = 'Please enter your email address and password.';
    } else {
        $account = db_one('SELECT * FROM alumni_accounts WHERE email = ?', [$email]);
        if ($account !== null && password_verify($password, $account['password_hash'])) {
            clear_attempts('login_' . sha1($email . '|' . ($_SERVER['REMOTE_ADDR'] ?? '')));
            login_account($account);
            flash('success', 'Welcome back, ' . masked_email($account['email']) . '.');
            redirect('alumni/index.php');
        }
        record_attempt('login_' . sha1($email . '|' . ($_SERVER['REMOTE_ADDR'] ?? '')));
        $errors['general'] = 'Incorrect email or password. Please try again.';
    }
}

$pageTitle = 'Log In';
$activeNav = 'login';
require __DIR__ . '/../app/views/public-header.php';
?>

<div class="auth-wrap">
    <div class="container">
        <div class="auth-shell">
            <aside class="auth-aside">
                <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="">
                <span class="eyebrow" style="color: var(--gold-light);">Alumni portal</span>
                <h2>Welcome back to ACC.</h2>
                <p>Log in to review your records, keep your information current, and message the alumni office.</p>
                <ul>
                    <li>View every education level on file</li>
                    <li>Update personal and employment details</li>
                    <li>See the edit history of your records</li>
                    <li>Read and send messages</li>
                </ul>
            </aside>

            <div class="auth-form">
                <h1>Log in to your account</h1>
                <p class="auth-sub">Use the email address you registered with.</p>

                <?php if (isset($errors['general'])): ?>
                    <div class="alert alert-error mb-2"><span><?= e($errors['general']) ?></span></div>
                <?php endif; ?>

                <form method="post" action="<?= e(app_url('login.php')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <div class="field mb-2">
                        <label for="email">Email address</label>
                        <input class="input" type="email" id="email" name="email" value="<?= e($email) ?>" required autocomplete="email" autofocus>
                    </div>
                    <div class="field">
                        <label for="password">Password</label>
                        <div class="password-wrap">
                            <input class="input" type="password" id="password" name="password" required autocomplete="current-password">
                            <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Show password">Show</button>
                        </div>
                    </div>

                    <div class="auth-links" style="margin-top:.7rem;">
                        <a href="<?= e(app_url('forgot-password.php')) ?>">Forgot your password?</a>
                    </div>

                    <button class="btn btn-primary btn-block mt-2" type="submit">Log In</button>
                </form>

                <p class="auth-foot">No account yet? <a href="<?= e(app_url('register.php')) ?>">Register as alumni</a></p>
                <p class="auth-foot" style="margin-top:.5rem;">Already on the alumni master list? <a href="<?= e(app_url('claim.php')) ?>">Claim your profile</a></p>
                <p class="auth-foot" style="margin-top:.5rem;">School staff? <a href="<?= e(app_url('admin/login.php')) ?>">Administrator login</a></p>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
