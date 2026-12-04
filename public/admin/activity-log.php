<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$q = query('q');
$adminFilter = query_int('admin');

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(l.action LIKE ? OR CONCAT(a.first_name, " ", a.last_name) LIKE ? OR a.reference_no LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($adminFilter > 0) {
    $where[] = 'l.admin_id = ?';
    $params[] = $adminFilter;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$total = (int) db_value(
    'SELECT COUNT(*) FROM activity_logs l LEFT JOIN alumni a ON a.id = l.alumni_id' . $whereSql,
    $params,
    0
);
$pagination = paginate($total, 25, query_int('page', 1));

$logs = db_all(
    'SELECT l.*, ad.full_name AS admin_name, a.reference_no, a.first_name, a.last_name
     FROM activity_logs l
     LEFT JOIN admins ad ON ad.id = l.admin_id
     LEFT JOIN alumni a ON a.id = l.alumni_id' . $whereSql . '
     ORDER BY l.created_at DESC, l.id DESC
     LIMIT ' . (int) $pagination['per_page'] . ' OFFSET ' . (int) $pagination['offset'],
    $params
);

$admins = db_all('SELECT id, full_name FROM admins ORDER BY full_name ASC');

$pageTitle = 'Activity Log';
$activeNav = 'activity';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>Activity log</h2>
        <p>Actions taken by the alumni office, newest first.</p>
    </div>
</div>

<form class="filters" method="get" action="<?= e(app_url('admin/activity-log.php')) ?>">
    <div class="filter-grid filter-grid-compact">
        <div class="field filter-search">
            <label for="q">Search</label>
            <input class="input" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Action, alumni name or reference no.">
        </div>
        <div class="field">
            <label for="admin">Administrator</label>
            <select class="input" id="admin" name="admin" data-auto-submit>
                <option value="">All administrators</option>
                <?php foreach ($admins as $row): ?>
                    <option value="<?= (int) $row['id'] ?>" <?= selected($row['id'], $adminFilter ?: '') ?>><?= e($row['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field filter-actions">
            <button class="btn btn-primary" type="submit">Apply</button>
            <?php if ($q !== '' || $adminFilter > 0): ?>
                <a class="btn btn-ghost" href="<?= e(app_url('admin/activity-log.php')) ?>">Reset</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<div class="table-wrap">
    <table class="table table-stack table-activity">
        <thead>
            <tr>
                <th>Date and time</th>
                <th>Administrator</th>
                <th>Action</th>
                <th>Alumni record</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($logs): ?>
                <?php foreach ($logs as $entry): ?>
                    <tr>
                        <td style="white-space:nowrap;"><?= e(format_datetime($entry['created_at'])) ?></td>
                        <td><?= e($entry['admin_name'] ?? 'System') ?></td>
                        <td><?= e($entry['action']) ?></td>
                        <td>
                            <?php if ($entry['alumni_id'] && $entry['first_name']): ?>
                                <a href="<?= e(app_url('admin/alumni-view.php?id=' . (int) $entry['alumni_id'])) ?>">
                                    <?= e(trim(capitalize_name((string) $entry['first_name']) . ' ' . capitalize_name((string) $entry['last_name']))) ?>
                                </a>
                                <div class="person-sub"><?= e($entry['reference_no']) ?></div>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4">
                        <div class="table-empty">No activity matched.</div>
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

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
