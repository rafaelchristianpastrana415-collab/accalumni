<?php
require_once __DIR__ . '/../app/bootstrap.php';

$page = max(1, query_int('page', 1));
$type = query('type');
$typeMap = [
    'achievement' => 'Alumni Achievement',
    'events'      => 'Event Notice',
    'general'     => 'General',
];
$where = ['is_published = 1'];
$params = [];
if (isset($typeMap[$type])) {
    $where[] = 'category = ?';
    $params[] = $typeMap[$type];
} else {
    $type = '';
}
$whereSql = ' WHERE ' . implode(' AND ', $where);
$total = (int) db_value('SELECT COUNT(*) FROM announcements' . $whereSql, $params, 0);
$pagination = paginate($total, 6, $page);
$announcements = db_all(
    'SELECT * FROM announcements' . $whereSql . ' ORDER BY created_at DESC LIMIT ' .
    (int) $pagination['per_page'] . ' OFFSET ' . (int) $pagination['offset'],
    $params
);

$pageTitle = 'Announcements';
$activeNav = 'announcements';
require __DIR__ . '/../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span><span>Announcements</span>
        </nav>
        <h1>Announcements</h1>
        <p>Official updates from the Aklan Catholic College alumni office.</p>
    </div>
</section>

<section class="page-section">
    <div class="container">
        <div class="page-toolbar">
            <span class="muted small"><?= e(number_format($total)) ?> published announcement<?= $total === 1 ? '' : 's' ?></span>
            <a class="btn btn-ghost btn-sm" href="<?= e(app_url('events.php')) ?>">Browse events</a>
        </div>

        <div class="tab-links mb-2">
            <a class="<?= $type === '' ? 'active' : '' ?>" href="<?= e(app_url('announcements.php')) ?>">All</a>
            <a class="<?= $type === 'achievement' ? 'active' : '' ?>" href="<?= e(app_url('announcements.php?type=achievement')) ?>">Alumni achievements</a>
            <a class="<?= $type === 'events' ? 'active' : '' ?>" href="<?= e(app_url('announcements.php?type=events')) ?>">Event notices</a>
            <a class="<?= $type === 'general' ? 'active' : '' ?>" href="<?= e(app_url('announcements.php?type=general')) ?>">General</a>
        </div>

        <?php if ($announcements): ?>
            <div class="announcement-list">
                <?php foreach ($announcements as $announcement): ?>
                    <?php require __DIR__ . '/../app/views/announcement-card.php'; ?>
                <?php endforeach; ?>
            </div>
            <div class="mt-3" style="display:flex; justify-content:center;">
                <?php require __DIR__ . '/../app/views/pagination.php'; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-mark">A</div>
                <h3>No announcements yet</h3>
                <p>Please check back soon. Official announcements from the alumni office will appear here.</p>
                <a class="btn btn-outline" href="<?= e(app_url('index.php')) ?>">Back to home</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
