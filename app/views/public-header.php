<?php
$pageTitle = $pageTitle ?? APP_NAME;
$activeNav = $activeNav ?? '';
$account = current_account();
$admin = current_admin();
$flashes = consume_flashes();
$unreadMessages = 0;
if ($account !== null) {
    $unreadMessages = (int) db_value(
        "SELECT COUNT(*) FROM messages WHERE account_id = ? AND sender = 'Admin' AND is_read = 0",
        [(int) $account['id']],
        0
    );
}
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Official alumni records portal of Aklan Catholic College - register, update your records, and stay connected.">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> · ACC Alumni</title>
    <link rel="icon" type="image/jpeg" href="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Urbanist:ital,wght@0,300..900;1,300..900&display=swap">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
</head>
<body>
<a class="skip-link" href="#main">Skip to main content</a>

<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(app_url('index.php')) ?>">
            <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="" width="46" height="51">
            <span class="brand-text">
                <strong>Aklan Catholic College</strong>
                <small>Alumni Management System</small>
            </span>
        </a>

        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="mainNav" data-nav-toggle>
            <span></span><span></span><span></span>
            <span class="sr-only">Toggle navigation</span>
        </button>

        <nav class="main-nav" id="mainNav" data-nav>
            <a class="<?= $activeNav === 'home' ? 'active' : '' ?>" href="<?= e(app_url('index.php')) ?>">Home</a>
            <a class="<?= $activeNav === 'about' ? 'active' : '' ?>" href="<?= e(app_url('about.php')) ?>">About ACC</a>
            <a class="<?= $activeNav === 'announcements' ? 'active' : '' ?>" href="<?= e(app_url('announcements.php')) ?>">Announcements</a>
            <a class="<?= $activeNav === 'events' ? 'active' : '' ?>" href="<?= e(app_url('events.php')) ?>">Events</a>
            <?php if ($account !== null): ?>
                <span class="nav-divider" aria-hidden="true"></span>
                <a class="<?= $activeNav === 'records' ? 'active' : '' ?>" href="<?= e(app_url('alumni/index.php')) ?>">My Records</a>
                <a class="<?= $activeNav === 'messages' ? 'active' : '' ?>" href="<?= e(app_url('alumni/messages.php')) ?>">
                    Messages<?php if ($unreadMessages > 0): ?><span class="count-pill"><?= $unreadMessages ?></span><?php endif; ?>
                </a>
                <a href="<?= e(app_url('logout.php')) ?>" data-confirm="Are you sure you want to log out?">Log Out</a>
            <?php else: ?>
                <span class="nav-divider" aria-hidden="true"></span>
                <a class="<?= $activeNav === 'claim' ? 'active' : '' ?>" href="<?= e(app_url('claim.php')) ?>">Claim Profile</a>
                <?php if ($admin !== null): ?>
                    <a href="<?= e(app_url('admin/index.php')) ?>">Admin</a>
                <?php else: ?>
                    <a class="<?= $activeNav === 'login' ? 'active' : '' ?>" href="<?= e(app_url('login.php')) ?>">Log In</a>
                <?php endif; ?>
                <a class="<?= $activeNav === 'register' ? 'active' : '' ?>" href="<?= e(app_url('register.php')) ?>">Register</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<?php if ($flashes): ?>
    <div class="container flash-stack">
        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                <span><?= e($flash['message']) ?></span>
                <button type="button" class="alert-close" aria-label="Dismiss" data-dismiss>&times;</button>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<main id="main">
