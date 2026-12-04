<?php
require_once __DIR__ . '/../app/bootstrap.php';

$show = query('show', 'upcoming');
if (!in_array($show, ['upcoming', 'past', 'all'], true)) {
    $show = 'upcoming';
}

$conditions = ['is_published = 1'];
if ($show === 'upcoming') {
    $conditions[] = 'start_date >= CURDATE()';
    $order = 'start_date ASC, start_time ASC';
} elseif ($show === 'past') {
    $conditions[] = 'start_date < CURDATE()';
    $order = 'start_date DESC';
} else {
    $order = 'start_date DESC';
}
$where = implode(' AND ', $conditions);

$page = max(1, query_int('page', 1));
$total = (int) db_value("SELECT COUNT(*) FROM events WHERE {$where}", [], 0);
$pagination = paginate($total, 9, $page);
$events = db_all(
    "SELECT * FROM events WHERE {$where} ORDER BY {$order} LIMIT " .
    (int) $pagination['per_page'] . ' OFFSET ' . (int) $pagination['offset']
);

$pageTitle = 'Events';
$activeNav = 'events';
require __DIR__ . '/../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span><span>Events</span>
        </nav>
        <h1>Alumni and school events</h1>
        <p>Homecomings, career talks and other activities that bring the ACC community together.</p>
    </div>
</section>

<section class="page-section">
    <div class="container">
        <div class="page-toolbar">
            <div class="tab-links" role="navigation" aria-label="Event filter">
                <a class="<?= $show === 'upcoming' ? 'active' : '' ?>" href="<?= e(app_url('events.php?show=upcoming')) ?>">Upcoming</a>
                <a class="<?= $show === 'past' ? 'active' : '' ?>" href="<?= e(app_url('events.php?show=past')) ?>">Past</a>
                <a class="<?= $show === 'all' ? 'active' : '' ?>" href="<?= e(app_url('events.php?show=all')) ?>">All</a>
            </div>
            <span class="muted small"><?= e(number_format($total)) ?> event<?= $total === 1 ? '' : 's' ?></span>
        </div>

        <?php if ($events): ?>
            <div class="grid-3">
                <?php foreach ($events as $event): ?>
                    <?php require __DIR__ . '/../app/views/event-card.php'; ?>
                <?php endforeach; ?>
            </div>
            <div class="mt-3" style="display:flex; justify-content:center;">
                <?php require __DIR__ . '/../app/views/pagination.php'; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-mark">E</div>
                <h3>No <?= e($show === 'all' ? '' : $show) ?> events to show</h3>
                <p>The alumni office has not posted any matching events yet. Please check back soon.</p>
                <a class="btn btn-outline" href="<?= e(app_url('announcements.php')) ?>">Read announcements</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
