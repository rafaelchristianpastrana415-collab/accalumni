<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

if (is_post()) {
    verify_csrf();
    $action = post('action');
    $id = post_int('id');
    $announcement = $id > 0 ? db_one('SELECT * FROM announcements WHERE id = ?', [$id]) : null;

    if ($announcement === null) {
        flash('error', 'That announcement could not be found.');
    } elseif ($action === 'toggle') {
        db_run('UPDATE announcements SET is_published = ? WHERE id = ?', [$announcement['is_published'] ? 0 : 1, $id]);
        log_activity((int) $admin['id'], ($announcement['is_published'] ? 'Unpublished' : 'Published') . ' announcement: ' . $announcement['title']);
        flash('success', $announcement['is_published'] ? 'The announcement is now a draft.' : 'The announcement was published.');
    }

    redirect('admin/announcements.php');
}

$q = query('q');
$status = query('status');
$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(a.title LIKE ? OR a.body LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($status === 'published') {
    $where[] = 'a.is_published = 1';
} elseif ($status === 'draft') {
    $where[] = 'a.is_published = 0';
} else {
    $status = '';
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$total = (int) db_value('SELECT COUNT(*) FROM announcements a' . $whereSql, $params, 0);
$pagination = paginate($total, 10, query_int('page', 1));

$announcements = db_all(
    'SELECT a.*, ad.full_name AS admin_name
     FROM announcements a
     LEFT JOIN admins ad ON ad.id = a.admin_id' . $whereSql . '
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT ' . (int) $pagination['per_page'] . ' OFFSET ' . (int) $pagination['offset'],
    $params
);

$pageTitle = 'Announcements';
$activeNav = 'announcements';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>Announcements</h2>
        <p><?= number_format($total) ?> announcement<?= $total === 1 ? '' : 's' ?>. Published items appear on the public site.</p>
    </div>
    <a class="btn btn-primary" href="<?= e(app_url('admin/announcement-form.php')) ?>">New announcement</a>
</div>

<form class="filters" method="get" action="<?= e(app_url('admin/announcements.php')) ?>">
    <div class="filter-grid filter-grid-compact">
        <div class="field filter-search">
            <label for="q">Search</label>
            <input class="input" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Title or content">
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select class="input" id="status" name="status" data-auto-submit>
                <option value="">All statuses</option>
                <option value="published" <?= selected('published', $status) ?>>Published</option>
                <option value="draft" <?= selected('draft', $status) ?>>Draft</option>
            </select>
        </div>
        <div class="field filter-actions">
            <button class="btn btn-primary" type="submit">Apply</button>
            <?php if ($q !== '' || $status !== ''): ?>
                <a class="btn btn-ghost" href="<?= e(app_url('admin/announcements.php')) ?>">Reset</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<div class="table-wrap">
    <table class="table table-stack table-announcements">
        <thead>
            <tr>
                <th>Title</th>
                <th>Status</th>
                <th>Posted by</th>
                <th>Date</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if ($announcements): ?>
                <?php foreach ($announcements as $announcement): ?>
                    <tr>
                        <td>
                            <div class="person-cell">
                                <span class="avatar avatar-sm avatar-brand">
                                    <?php if (!empty($announcement['image_path'])): ?>
                                        <img src="<?= e(asset_url($announcement['image_path'])) ?>" alt="">
                                    <?php else: ?>
                                        A
                                    <?php endif; ?>
                                </span>
                                <div>
                                    <div class="person-name"><a href="<?= e(app_url('admin/announcement-form.php?id=' . (int) $announcement['id'])) ?>"><?= e($announcement['title']) ?></a></div>
                                    <div class="person-sub">
                                        <span class="badge <?= $announcement['category'] === 'Alumni Achievement' ? 'badge-gold' : ($announcement['category'] === 'Event Notice' ? 'badge-brand' : 'badge-muted') ?>"><?= e($announcement['category']) ?></span>
                                        <?= e(truncate($announcement['body'], 80)) ?>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge <?= $announcement['is_published'] ? 'badge-green' : 'badge-muted' ?>">
                                <?= $announcement['is_published'] ? 'Published' : 'Draft' ?>
                            </span>
                        </td>
                        <td><?= e($announcement['admin_name'] ?? 'Former admin') ?></td>
                        <td><?= e(format_date($announcement['created_at'])) ?></td>
                        <td>
                            <div class="table-actions">
                                <button type="button" class="btn btn-ghost btn-sm" data-modal-view
                                    data-title="<?= e($announcement['title']) ?>"
                                    data-meta="<?= e(($announcement['is_published'] ? 'Published' : 'Draft') . ' · ' . format_date($announcement['created_at']) . ' · ' . ($announcement['admin_name'] ?? 'Former admin')) ?>"
                                    data-body="<?= str_replace("\n", '&#10;', e($announcement['body'])) ?>">View</button>
                                <a class="btn btn-outline btn-sm" href="<?= e(app_url('admin/announcement-form.php?id=' . (int) $announcement['id'])) ?>">Edit</a>
                                <form method="post" action="<?= e(app_url('admin/announcements.php')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $announcement['id'] ?>">
                                    <input type="hidden" name="action" value="toggle">
                                    <button class="btn btn-ghost btn-sm table-action-toggle" type="submit"><?= $announcement['is_published'] ? 'Unpublish' : 'Publish' ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5">
                        <div class="table-empty">
                            <strong>No announcements found.</strong><br>
                            <a href="<?= e(app_url('admin/announcement-form.php')) ?>">Write the first announcement</a>.
                        </div>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
    <div class="table-foot">
        <span>Showing <?= $pagination['from'] ?>–<?= $pagination['to'] ?> of <?= number_format($pagination['total']) ?></span>
    </div>
</div>

<?php require __DIR__ . '/../../app/views/pagination.php'; ?>

<?php require __DIR__ . '/../../app/views/view-modal.php'; ?>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
