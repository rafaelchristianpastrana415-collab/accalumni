<?php
require_once __DIR__ . '/../app/bootstrap.php';

$id = query_int('id', 0);
$announcement = $id > 0
    ? db_one('SELECT * FROM announcements WHERE id = ? AND is_published = 1', [$id])
    : null;

if ($announcement === null) {
    http_response_code(404);
    $pageTitle = 'Announcement not found';
    require __DIR__ . '/../app/views/public-header.php';
    ?>
    <section class="page-section">
        <div class="container">
            <div class="empty-state">
                <div class="empty-mark">404</div>
                <h3>Announcement not found</h3>
                <p>The announcement you are looking for may have been unpublished or removed.</p>
                <a class="btn btn-primary" href="<?= e(app_url('announcements.php')) ?>">View all announcements</a>
            </div>
        </div>
    </section>
    <?php
    require __DIR__ . '/../app/views/public-footer.php';
    exit;
}

$others = db_all(
    'SELECT * FROM announcements WHERE is_published = 1 AND id <> ? ORDER BY created_at DESC LIMIT 4',
    [$id]
);
$nextEvent = db_one(
    'SELECT * FROM events WHERE is_published = 1 AND start_date >= CURDATE() ORDER BY start_date ASC LIMIT 1'
);

$pageTitle = $announcement['title'];
$activeNav = 'announcements';
require __DIR__ . '/../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span>
            <a href="<?= e(app_url('announcements.php')) ?>">Announcements</a><span>/</span>
            <span>Detail</span>
        </nav>
        <h1><?= e($announcement['title']) ?></h1>
        <p>Posted <?= e(format_date($announcement['created_at'])) ?> by the ACC alumni office</p>
    </div>
</section>

<section class="page-section">
    <div class="container detail-layout">
        <article class="article-card">
            <?php if (!empty($announcement['image_path'])): ?>
                <figure class="article-figure">
                    <img src="<?= e(asset_url($announcement['image_path'])) ?>" alt="">
                </figure>
            <?php endif; ?>
            <div class="article-body">
                <?php if (($announcement['category'] ?? 'General') !== 'General'): ?>
                    <span class="badge announcement-category <?= $announcement['category'] === 'Alumni Achievement' ? 'badge-gold' : 'badge-brand' ?>"><?= e($announcement['category']) ?></span>
                <?php endif; ?>
                <?= nl2p($announcement['body']) ?>
            </div>
            <div class="card-foot" style="border-radius:0;">
                <a class="btn btn-ghost btn-sm" href="<?= e(app_url('announcements.php')) ?>">&larr; All announcements</a>
            </div>
        </article>

        <aside class="article-side">
            <div class="side-card">
                <h3>Other announcements</h3>
                <?php if ($others): ?>
                    <div class="mini-list">
                        <?php foreach ($others as $other): ?>
                            <div class="mini-row">
                                <div class="mini-body">
                                    <strong><a href="<?= e(app_url('announcement.php?id=' . (int) $other['id'])) ?>"><?= e($other['title']) ?></a></strong>
                                    <small><?= e(format_date($other['created_at'])) ?></small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p>No other announcements at the moment.</p>
                <?php endif; ?>
            </div>

            <?php if ($nextEvent): ?>
                <div class="side-card">
                    <span class="badge badge-gold">Upcoming</span>
                    <h3 class="mt-1"><?= e($nextEvent['title']) ?></h3>
                    <p><?= e(format_date($nextEvent['start_date'])) ?><?php if (!empty($nextEvent['start_time'])): ?> · <?= e(format_time($nextEvent['start_time'])) ?><?php endif; ?></p>
                    <a class="btn btn-outline btn-sm mt-2" href="<?= e(app_url('event.php?id=' . (int) $nextEvent['id'])) ?>">Event details</a>
                </div>
            <?php endif; ?>

            <div class="side-card" style="background: var(--gold-soft); border-color: #ead9ad;">
                <h3>Keep your record updated</h3>
                <p>Log in to review your personal information, education records and employment details.</p>
                <a class="btn btn-primary btn-sm mt-2" href="<?= e(app_url(current_account() ? 'alumni/index.php' : 'login.php')) ?>">
                    <?= current_account() ? 'Open My Records' : 'Log in' ?>
                </a>
            </div>
        </aside>
    </div>
</section>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
