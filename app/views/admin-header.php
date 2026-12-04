<?php
$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? '';
$admin = current_admin();
$flashes = consume_flashes();
$adminUnread = (int) db_value(
    "SELECT COUNT(*) FROM messages WHERE sender = 'Alumni' AND is_read = 0",
    [],
    0
);
$pendingClaims = (int) db_value("SELECT COUNT(*) FROM profile_claims WHERE status = 'pending'", [], 0);
$newFeedback = (int) db_value("SELECT COUNT(*) FROM feedback WHERE status = 'new'", [], 0);
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($pageTitle) ?> · ACC Alumni Admin</title>
    <link rel="icon" type="image/jpeg" href="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Urbanist:ital,wght@0,300..900;1,300..900&display=swap">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
</head>
<body class="admin-body">
<a class="skip-link" href="#main">Skip to main content</a>
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminNav" data-sidebar aria-label="Admin navigation">
        <a class="admin-brand" href="<?= e(app_url('admin/index.php')) ?>">
            <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="" width="40" height="44">
            <span>
                <strong>ACC Alumni</strong>
                <small>Admin Panel</small>
            </span>
        </a>

        <nav class="admin-nav" aria-label="Admin sections">
            <span class="admin-nav-label">Overview</span>
            <a class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="<?= e(app_url('admin/index.php')) ?>">
                <span class="nav-dot"></span> Dashboard
            </a>
            <span class="admin-nav-label">Records</span>
            <a class="<?= $activeNav === 'alumni' ? 'active' : '' ?>" href="<?= e(app_url('admin/alumni.php')) ?>">
                <span class="nav-dot"></span> Alumni
            </a>
            <a class="<?= $activeNav === 'claims' ? 'active' : '' ?>" href="<?= e(app_url('admin/claims.php')) ?>">
                <span class="nav-dot"></span> Registered for approval
                <?php if ($pendingClaims > 0): ?><span class="count-pill"><?= $pendingClaims ?></span><?php endif; ?>
            </a>
            <a class="<?= $activeNav === 'reports' ? 'active' : '' ?>" href="<?= e(app_url('admin/reports.php')) ?>">
                <span class="nav-dot"></span> Reports
            </a>
            <span class="admin-nav-label">Communication</span>
            <a class="<?= $activeNav === 'messages' ? 'active' : '' ?>" href="<?= e(app_url('admin/messages.php')) ?>">
                <span class="nav-dot"></span> Messages
                <?php if ($adminUnread > 0): ?><span class="count-pill"><?= $adminUnread ?></span><?php endif; ?>
            </a>
            <a class="<?= $activeNav === 'announcements' ? 'active' : '' ?>" href="<?= e(app_url('admin/announcements.php')) ?>">
                <span class="nav-dot"></span> Announcements
            </a>
            <a class="<?= $activeNav === 'events' ? 'active' : '' ?>" href="<?= e(app_url('admin/events.php')) ?>">
                <span class="nav-dot"></span> Events
            </a>
            <a class="<?= $activeNav === 'feedback' ? 'active' : '' ?>" href="<?= e(app_url('admin/feedback.php')) ?>">
                <span class="nav-dot"></span> Feedback
                <?php if ($newFeedback > 0): ?><span class="count-pill"><?= $newFeedback ?></span><?php endif; ?>
            </a>
            <span class="admin-nav-label">System</span>
            <a class="<?= $activeNav === 'admins' ? 'active' : '' ?>" href="<?= e(app_url('admin/admins.php')) ?>">
                <span class="nav-dot"></span> Administrators
            </a>
            <a class="<?= $activeNav === 'activity' ? 'active' : '' ?>" href="<?= e(app_url('admin/activity-log.php')) ?>">
                <span class="nav-dot"></span> Activity Log
            </a>
        </nav>

        <div class="admin-sidebar-foot">
            <a href="<?= e(app_url('admin/profile.php')) ?>">My profile</a>
            <a href="<?= e(app_url('index.php')) ?>">View public site</a>
            <a href="<?= e(app_url('admin/logout.php')) ?>" data-confirm="Are you sure you want to log out?">Log out</a>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <button class="nav-toggle admin-nav-toggle" type="button" aria-expanded="false" aria-controls="adminNav" data-sidebar-toggle>
                <span></span><span></span><span></span>
                <span class="sr-only">Toggle menu</span>
            </button>
            <div class="admin-topbar-title">
                <h1><?= e($pageTitle) ?></h1>
            </div>
            <div class="admin-user">
                <span class="admin-user-name"><?= e($admin['full_name'] ?? 'Administrator') ?></span>
                <a class="admin-user-avatar" href="<?= e(app_url('admin/profile.php')) ?>" title="My profile" aria-label="My profile">
                    <span class="avatar avatar-sm avatar-brand">
                        <?php if (!empty($admin['avatar_path'])): ?>
                            <img src="<?= e(asset_url($admin['avatar_path'])) ?>" alt="">
                        <?php else: ?>
                            <?= e(strtoupper(mb_substr($admin['full_name'] ?? 'A', 0, 1))) ?>
                        <?php endif; ?>
                    </span>
                </a>
            </div>
        </header>

        <?php if ($flashes): ?>
            <div class="admin-content flash-stack">
                <?php foreach ($flashes as $flash): ?>
                    <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                        <span><?= e($flash['message']) ?></span>
                        <button type="button" class="alert-close" aria-label="Dismiss" data-dismiss>&times;</button>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <main id="main" class="admin-content">
