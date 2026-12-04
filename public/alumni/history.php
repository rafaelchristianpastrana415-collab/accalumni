<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$account = require_alumni();
$email = $account['email'];
$recordFilter = query_int('record', 0);

$records = db_all(
    "SELECT * FROM alumni WHERE email = ?
     ORDER BY FIELD(education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate'), year_graduated",
    [$email]
);
$recordMap = [];
foreach ($records as $record) {
    $recordMap[(int) $record['id']] = $record;
}

$where = 'h.email = ?';
$params = [$email];
if ($recordFilter > 0 && isset($recordMap[$recordFilter])) {
    $where .= ' AND h.record_id = ?';
    $params[] = $recordFilter;
} elseif ($recordFilter > 0) {
    $recordFilter = 0;
}

$page = max(1, query_int('page', 1));
$total = (int) db_value("SELECT COUNT(*) FROM edit_history h WHERE {$where}", $params, 0);
$pagination = paginate($total, 15, $page);
$history = db_all(
    "SELECT h.*, a.full_name AS admin_name
     FROM edit_history h
     LEFT JOIN admins a ON a.id = h.admin_id
     WHERE {$where}
     ORDER BY h.created_at DESC, h.id DESC
     LIMIT " . (int) $pagination['per_page'] . ' OFFSET ' . (int) $pagination['offset'],
    $params
);

$pageTitle = 'Edit History';
$activeNav = 'history';
require __DIR__ . '/../../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span>
            <a href="<?= e(app_url('alumni/index.php')) ?>">My Records</a><span>/</span>
            <span>Edit history</span>
        </nav>
        <h1>Edit history</h1>
        <p>Every change made to your records, with the old and new values and the date it happened.</p>
    </div>
</section>

<section class="page-section">
    <div class="container">
        <div class="page-toolbar">
            <form class="filters" method="get" action="<?= e(app_url('alumni/history.php')) ?>" style="margin:0; min-width:min(100%, 420px);">
                <div class="filter-grid" style="grid-template-columns: 1fr;">
                    <div class="field">
                        <label for="record">Filter by record</label>
                        <select class="input" id="record" name="record" data-auto-submit>
                            <option value="0">All records and personal information</option>
                            <?php foreach ($records as $record): ?>
                                <option value="<?= (int) $record['id'] ?>" <?= selected($record['id'], $recordFilter) ?>>
                                    <?= e($record['education_level']) ?> &middot; <?= e($record['school_id']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </form>
            <a class="btn btn-ghost btn-sm" href="<?= e(app_url('alumni/index.php')) ?>">Back to My Records</a>
        </div>

        <div class="card">
            <div class="card-head">
                <h2><?= e(number_format($total)) ?> change<?= $total === 1 ? '' : 's' ?> recorded</h2>
                <span class="small muted">Newest first</span>
            </div>
            <div class="card-body">
                <?php if ($history): ?>
                    <ul class="timeline">
                        <?php foreach ($history as $entry): ?>
                            <li class="timeline-item">
                                <div class="timeline-head">
                                    <strong><?= e($entry['field_label']) ?></strong>
                                    <time datetime="<?= e($entry['created_at']) ?>"><?= e(format_datetime($entry['created_at'])) ?></time>
                                </div>
                                <div class="timeline-values">
                                    <span class="old-value"><?= e($entry['old_value'] ?? '—') ?></span>
                                    <span class="arrow">&rarr;</span>
                                    <span class="new-value"><?= e($entry['new_value'] ?? '—') ?></span>
                                </div>
                                <div class="timeline-meta">
                                    Edited by <?= e($entry['edited_by']) ?><?php if (!empty($entry['admin_name'])): ?> (<?= e($entry['admin_name']) ?>)<?php endif; ?>
                                    <?php if ($entry['record_id'] !== null && isset($recordMap[(int) $entry['record_id']])): ?>
                                        &middot; <?= e($recordMap[(int) $entry['record_id']]['education_level']) ?> record
                                    <?php else: ?>
                                        &middot; Personal information
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <div class="empty-state" style="border:0; padding:2rem 1rem;">
                        <div class="empty-mark">H</div>
                        <h3>No changes recorded yet</h3>
                        <p>When you or the alumni office update a field, the change will be listed here.</p>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($pagination['pages'] > 1): ?>
                <div class="table-foot">
                    <span>Showing <?= (int) $pagination['from'] ?>–<?= (int) $pagination['to'] ?> of <?= (int) $pagination['total'] ?></span>
                    <?php require __DIR__ . '/../../app/views/pagination.php'; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../../app/views/public-footer.php'; ?>
