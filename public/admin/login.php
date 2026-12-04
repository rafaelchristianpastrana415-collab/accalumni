<?php
require_once __DIR__ . '/../../app/bootstrap.php';

if (current_admin() !== null) {
    redirect('admin/index.php');
}

$username = trim((string) ($_POST['username'] ?? ''));
$errors = [];

if (is_post()) {
    verify_csrf();
    $password = (string) ($_POST['password'] ?? '');
    $throttleKey = 'admin_login_' . sha1(($username !== '' ? $username : 'unknown') . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));

    if (too_many_attempts($throttleKey, 6, 600)) {
        $errors['general'] = 'Too many login attempts. Please wait a few minutes and try again.';
    } elseif ($username === '' || $password === '') {
        $errors['general'] = 'Please enter your username and password.';
    } else {
        $admin = db_one('SELECT * FROM admins WHERE username = ?', [$username]);
        if ($admin !== null && (int) $admin['is_active'] === 1 && password_verify($password, $admin['password_hash'])) {
            clear_attempts($throttleKey);
            login_admin($admin);
            flash('success', 'Welcome back, ' . $admin['full_name'] . '.');
            redirect('admin/index.php');
        }
        record_attempt($throttleKey);
        $errors['general'] = 'Incorrect username or password.';
    }
}

$flashes = consume_flashes();
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Administrator Login · ACC Alumni</title>
    <link rel="icon" type="image/jpeg" href="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Urbanist:ital,wght@0,300..900;1,300..900&display=swap">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
</head>
<body class="admin-body">
<div class="auth-wrap">
    <div class="container">
        <div class="auth-shell">
            <aside class="auth-aside">
                <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="">
                <span class="eyebrow" style="color: var(--gold-light);">Administrator</span>
                <h2>ACC Alumni Office</h2>
                <p>Manage alumni records, reply to messages, and publish announcements and events for Aklan Catholic College.</p>
                <ul>
                    <li>Search and maintain alumni records</li>
                    <li>Reply to alumni messages</li>
                    <li>Post announcements and events</li>
                    <li>Generate reports and review activity</li>
                </ul>
            </aside>

            <div class="auth-form">
                <h1>Administrator login</h1>
                <p class="auth-sub">Sign in with your alumni office account.</p>

                <?php foreach ($flashes as $flash): ?>
                    <div class="alert alert-<?= e($flash['type']) ?> mb-2">
                        <span><?= e($flash['message']) ?></span>
                    </div>
                <?php endforeach; ?>

                <?php if (isset($errors['general'])): ?>
                    <div class="alert alert-error mb-2"><span><?= e($errors['general']) ?></span></div>
                <?php endif; ?>

                <form method="post" action="<?= e(app_url('admin/login.php')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <div class="field mb-2">
                        <label for="username">Username</label>
                        <input class="input" type="text" id="username" name="username" value="<?= e($username) ?>" required autocomplete="username" autofocus>
                    </div>
                    <div class="field">
                        <label for="password">Password</label>
                        <div class="password-wrap">
                            <input class="input" type="password" id="password" name="password" required autocomplete="current-password">
                            <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Show password">Show</button>
                        </div>
                    </div>

                    <button class="btn btn-primary btn-block mt-2" type="submit">Log In</button>
                </form>

                <p class="auth-foot"><a href="<?= e(app_url('index.php')) ?>">&larr; Back to the alumni site</a></p>
            </div>
        </div>
    </div>
</div>
<script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
</body>
</html>
