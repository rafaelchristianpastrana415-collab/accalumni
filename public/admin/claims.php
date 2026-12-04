<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$status = query('status');
if (!in_array($status, ['pending', 'approved', 'rejected', 'used'], true)) {
    $status = '';
}
$q = query('q');
$sort = query('sort');
if (!in_array($sort, ['name', 'year_desc', 'year_asc'], true)) {
    $sort = '';
}

$where = [];
$params = [];
if ($status !== '') {
    $where[] = 'c.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(c.first_name LIKE ? OR c.last_name LIKE ? OR c.email LIKE ? OR c.student_id_hint LIKE ? OR CONCAT(c.first_name, " ", c.last_name) LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$total = (int) db_value('SELECT COUNT(*) FROM profile_claims c' . $whereSql, $params, 0);
$pagination = paginate($total, 20, query_int('page', 1));

$orderBy = match ($sort) {
    'name'      => 'c.last_name ASC, c.first_name ASC, c.id ASC',
    'year_desc' => 'c.year_graduated DESC, c.last_name ASC, c.first_name ASC, c.id ASC',
    'year_asc'  => 'c.year_graduated ASC, c.last_name ASC, c.first_name ASC, c.id ASC',
    default     => 'FIELD(c.status, "pending", "approved", "rejected", "used"), c.created_at DESC, c.id DESC',
};

$claims = db_all(
    'SELECT c.*, a.first_name AS match_first_name, a.last_name AS match_last_name,
            a.school_id AS match_school_id, a.education_level AS match_level,
            ad.full_name AS reviewer_name
     FROM profile_claims c
     LEFT JOIN alumni a ON a.id = c.matched_alumni_id
     LEFT JOIN admins ad ON ad.id = c.reviewed_by' . $whereSql . '
     ORDER BY ' . $orderBy . '
     LIMIT ' . (int) $pagination['per_page'] . ' OFFSET ' . (int) $pagination['offset'],
    $params
);

$counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'used' => 0];
foreach (db_all('SELECT status, COUNT(*) AS total FROM profile_claims GROUP BY status') as $row) {
    $counts[$row['status']] = (int) $row['total'];
}
$allCount = array_sum($counts);

$tabs = [
    ''         => ['label' => 'All requests', 'count' => $allCount],
    'pending'  => ['label' => 'Pending review', 'count' => $counts['pending']],
    'approved' => ['label' => 'Approved', 'count' => $counts['approved']],
    'rejected' => ['label' => 'Rejected', 'count' => $counts['rejected']],
    'used'     => ['label' => 'Completed', 'count' => $counts['used']],
];

$pageTitle = 'Registered for approval';
$activeNav = 'claims';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>Registered for approval</h2>
        <p>Alumni who asked to be registered on a record the school already keeps. Review the details and any document, then send a one-time access link.</p>
    </div>
</div>

<div style="display:flex; gap:.6rem; flex-wrap:wrap; margin-bottom:1.2rem;">
    <?php foreach ($tabs as $key => $tab): ?>
        <a class="btn btn-sm <?= $status === $key ? 'btn-primary' : 'btn-ghost' ?>"
           href="<?= e(app_url('admin/claims.php' . ($key !== '' ? '?status=' . $key : ''))) ?>">
            <?= e($tab['label']) ?> <span class="count-pill" style="margin-left:.35rem;"><?= number_format($tab['count']) ?></span>
        </a>
    <?php endforeach; ?>
</div>

<form class="filters" method="get" action="<?= e(app_url('admin/claims.php')) ?>">
    <?php if ($status !== ''): ?>
        <input type="hidden" name="status" value="<?= e($status) ?>">
    <?php endif; ?>
    <div class="filter-grid">
        <div class="field filter-search">
            <label for="q">Search</label>
            <input class="input" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, email or School ID">
        </div>
        <div class="field">
            <label for="sort">Sort by</label>
            <select class="input" id="sort" name="sort" onchange="this.form.submit()">
                <option value="" <?= selected('', $sort) ?>>Queue order (needs review first)</option>
                <option value="name" <?= selected('name', $sort) ?>>Name (A–Z)</option>
                <option value="year_desc" <?= selected('year_desc', $sort) ?>>Year graduated (newest first)</option>
                <option value="year_asc" <?= selected('year_asc', $sort) ?>>Year graduated (oldest first)</option>
            </select>
        </div>
        <div class="field filter-actions">
            <button class="btn btn-primary" type="submit">Search</button>
            <?php if ($q !== '' || $status !== '' || $sort !== ''): ?>
                <a class="btn btn-ghost" href="<?= e(app_url('admin/claims.php')) ?>">Reset</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<div class="table-wrap">
    <table class="table table-stack table-claims">
        <thead>
            <tr>
                <th>Applicant</th>
                <th>Details</th>
                <th>Document</th>
                <th>Possible record</th>
                <th>Status</th>
                <th>Submitted</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if ($claims): ?>
                <?php foreach ($claims as $claim): ?>
                    <tr>
                        <td>
                            <div class="person-cell">
                                <span class="avatar avatar-sm avatar-brand"><?= e(strtoupper(mb_substr($claim['first_name'], 0, 1) . mb_substr($claim['last_name'], 0, 1))) ?></span>
                                <div>
                                    <div class="person-name">
                                        <a href="<?= e(app_url('admin/claim-view.php?id=' . (int) $claim['id'])) ?>">
                                            <?= e(trim(capitalize_name((string) $claim['first_name']) . ' ' . capitalize_name((string) $claim['last_name']))) ?><?= $claim['suffix'] ? ', ' . e($claim['suffix']) : '' ?>
                                        </a>
                                    </div>
                                    <div class="person-sub"><?= e($claim['email']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="small"><?= e($claim['education_level'] ?: 'Level not provided') ?><?= $claim['course'] ? ' · ' . e($claim['course']) : ($claim['strand'] ? ' · ' . e($claim['strand']) : '') ?> · <?= (int) $claim['year_graduated'] ?></div>
                            <div class="person-sub">DOB <?= e(format_date($claim['date_of_birth'])) ?><?= $claim['student_id_hint'] ? ' · ID ' . e($claim['student_id_hint']) : '' ?></div>
                        </td>
                        <td>
                            <?php if (!empty($claim['document_path'])): ?>
                                <a class="btn btn-ghost btn-sm" href="<?= e(app_url('admin/claim-document.php?id=' . (int) $claim['id'])) ?>" target="_blank" rel="noopener">View file</a>
                            <?php else: ?>
                                <span class="small muted">None</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($claim['match_first_name'] !== null): ?>
                                <div class="small"><?= e($claim['match_first_name'] . ' ' . $claim['match_last_name']) ?></div>
                                <div class="person-sub"><?= e($claim['match_level']) ?><?= $claim['match_school_id'] ? ' · ' . e($claim['match_school_id']) : '' ?></div>
                            <?php else: ?>
                                <span class="small muted">Not linked</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="<?= e(claim_status_badge((string) $claim['status'])) ?>"><?= e(ucfirst((string) $claim['status'])) ?></span></td>
                        <td>
                            <div class="small"><?= e(format_datetime($claim['created_at'])) ?></div>
                            <?php if ($claim['reviewer_name']): ?><div class="person-sub">by <?= e($claim['reviewer_name']) ?></div><?php endif; ?>
                        </td>
                        <td>
                            <div class="table-actions">
                                <a class="btn btn-outline btn-sm" href="<?= e(app_url('admin/claim-view.php?id=' . (int) $claim['id'])) ?>">Review</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7">
                        <div class="table-empty">
                            <strong>No claim requests found.</strong><br>
                            <?= $status === 'pending' ? 'There is nothing waiting for review.' : 'Try a different filter or search term.' ?>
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

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
