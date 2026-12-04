<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

if (is_post()) {
    verify_csrf();
    $id = post_int('id');
    $action = post('action');
    $feedback = $id > 0 ? db_one('SELECT * FROM feedback WHERE id = ?', [$id]) : null;

    if ($feedback === null) {
        flash('error', 'That feedback submission could not be found.');
    } elseif (!in_array($action, ['review', 'reopen'], true)) {
        flash('error', 'Please choose a valid review action.');
    } else {
        $status = $action === 'review' ? 'reviewed' : 'new';
        if ($feedback['status'] !== $status) {
            db_run(
                'UPDATE feedback SET status = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?',
                [
                    $status,
                    $status === 'reviewed' ? (int) $admin['id'] : null,
                    $status === 'reviewed' ? date('Y-m-d H:i:s') : null,
                    $id,
                ]
            );
            log_activity(
                (int) $admin['id'],
                ($status === 'reviewed' ? 'Reviewed' : 'Reopened') . ' feedback #' . $id . ' from ' . $feedback['name']
            );
            flash('success', $status === 'reviewed' ? 'Feedback marked as reviewed.' : 'Feedback reopened as new.');
        } else {
            flash('info', $status === 'reviewed' ? 'This feedback is already reviewed.' : 'This feedback is already new.');
        }
    }

    redirect('admin/feedback.php' . query_string(['page' => 1]));
}

$status = query('status');
if (!in_array($status, ['new', 'reviewed'], true)) {
    $status = '';
}

$where = $status !== '' ? ' WHERE f.status = ?' : '';
$params = $status !== '' ? [$status] : [];
$total = (int) db_value('SELECT COUNT(*) FROM feedback f' . $where, $params, 0);
$newCount = (int) db_value("SELECT COUNT(*) FROM feedback WHERE status = 'new'", [], 0);
$pagination = paginate($total, 10, query_int('page', 1));
$feedbackItems = db_all(
    'SELECT f.*, aa.email AS account_email, ad.full_name AS reviewer_name
     FROM feedback f
     LEFT JOIN alumni_accounts aa ON aa.id = f.account_id
     LEFT JOIN admins ad ON ad.id = f.reviewed_by' . $where . '
     ORDER BY f.created_at DESC, f.id DESC
     LIMIT ' . (int) $pagination['per_page'] . ' OFFSET ' . (int) $pagination['offset'],
    $params
);

$pageTitle = 'Feedback';
$activeNav = 'feedback';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>Feedback</h2>
        <p><?= number_format($total) ?> submission<?= $total === 1 ? '' : 's' ?> in this view &middot; <?= number_format($newCount) ?> awaiting review.</p>
    </div>
</div>

<form class="filters" method="get" action="<?= e(app_url('admin/feedback.php')) ?>">
    <div class="filter-grid filter-grid-compact">
        <div class="field">
            <label for="status">Review status</label>
            <select class="input" id="status" name="status" data-auto-submit>
                <option value="">All feedback</option>
                <option value="new" <?= selected('new', $status) ?>>New</option>
                <option value="reviewed" <?= selected('reviewed', $status) ?>>Reviewed</option>
            </select>
        </div>
        <div class="field filter-actions">
            <button class="btn btn-primary" type="submit">Apply</button>
            <?php if ($status !== ''): ?>
                <a class="btn btn-ghost" href="<?= e(app_url('admin/feedback.php')) ?>">Reset</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<div class="feedback-list">
    <?php if ($feedbackItems): ?>
        <?php foreach ($feedbackItems as $feedback): ?>
            <article class="feedback-item">
                <div class="feedback-item-head">
                    <div>
                        <h3><?= e($feedback['name']) ?></h3>
                        <div class="feedback-item-meta">
                            <span class="badge badge-muted"><?= e($feedback['category']) ?></span>
                            <span><?= e(format_datetime($feedback['created_at'])) ?></span>
                        </div>
                    </div>
                    <span class="badge <?= $feedback['status'] === 'reviewed' ? 'badge-green' : 'badge-gold' ?>">
                        <?= $feedback['status'] === 'reviewed' ? 'Reviewed' : 'New' ?>
                    </span>
                </div>

                <div class="feedback-contact">
                    <div>
                        <span>Email</span>
                        <a href="mailto:<?= e($feedback['email']) ?>"><?= e($feedback['email']) ?></a>
                    </div>
                    <div>
                        <span>Submitted through</span>
                        <strong><?= $feedback['account_id'] !== null ? 'Alumni account' : 'Public form' ?></strong>
                    </div>
                    <?php if ($feedback['account_id'] !== null): ?>
                        <div>
                            <span>Account</span>
                            <?php if (!empty($feedback['account_email'])): ?>
                                <a href="<?= e(app_url('admin/messages.php?account_id=' . (int) $feedback['account_id'])) ?>">Open conversation</a>
                            <?php else: ?>
                                <strong>Linked account</strong>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($feedback['status'] === 'reviewed'): ?>
                        <div>
                            <span>Reviewed</span>
                            <strong><?= e($feedback['reviewer_name'] ?? 'Former administrator') ?> &middot; <?= e(format_datetime($feedback['reviewed_at'])) ?></strong>
                        </div>
                    <?php endif; ?>
                </div>

                <details class="feedback-disclosure">
                    <summary>
                        <span class="feedback-preview"><?= e($feedback['message']) ?></span>
                        <span class="feedback-toggle feedback-toggle-open">Read full feedback</span>
                        <span class="feedback-toggle feedback-toggle-close">Show less</span>
                    </summary>
                    <div class="feedback-message feedback-message-full"><?= e($feedback['message']) ?></div>
                </details>

                <div class="feedback-item-actions">
                    <span class="small muted">Feedback #<?= (int) $feedback['id'] ?></span>
                    <form method="post" action="<?= e(app_url('admin/feedback.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $feedback['id'] ?>">
                        <input type="hidden" name="action" value="<?= $feedback['status'] === 'reviewed' ? 'reopen' : 'review' ?>">
                        <button class="btn <?= $feedback['status'] === 'reviewed' ? 'btn-ghost' : 'btn-primary' ?> btn-sm" type="submit">
                            <?= $feedback['status'] === 'reviewed' ? 'Reopen' : 'Mark as reviewed' ?>
                        </button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="empty-state">
            <div class="empty-mark">&#10003;</div>
            <h3>No feedback found</h3>
            <p><?= $status === 'new' ? 'There are no new feedback submissions.' : ($status === 'reviewed' ? 'No feedback has been reviewed yet.' : 'Feedback submitted through the public form will appear here.') ?></p>
            <?php if ($status !== ''): ?><a class="btn btn-ghost" href="<?= e(app_url('admin/feedback.php')) ?>">View all feedback</a><?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="table-foot">
    <span>Showing <?= $pagination['from'] ?>–<?= $pagination['to'] ?> of <?= number_format($pagination['total']) ?></span>
</div>

<?php if ($pagination['pages'] > 1): ?>
    <nav class="pagination" aria-label="Feedback pagination">
        <a class="<?= $pagination['page'] <= 1 ? 'disabled' : '' ?>"
           href="<?= e(app_url('admin/feedback.php' . query_string(['page' => max(1, $pagination['page'] - 1)]))) ?>"
           aria-label="Previous page">&lsaquo;</a>
        <?php foreach (pagination_window((int) $pagination['page'], (int) $pagination['pages']) as $number): ?>
            <?php if ($number === null): ?>
                <span class="disabled">&hellip;</span>
            <?php elseif ($number === (int) $pagination['page']): ?>
                <span class="current" aria-current="page"><?= $number ?></span>
            <?php else: ?>
                <a href="<?= e(app_url('admin/feedback.php' . query_string(['page' => $number]))) ?>"><?= $number ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
        <a class="<?= $pagination['page'] >= $pagination['pages'] ? 'disabled' : '' ?>"
           href="<?= e(app_url('admin/feedback.php' . query_string(['page' => min($pagination['pages'], $pagination['page'] + 1)]))) ?>"
           aria-label="Next page">&rsaquo;</a>
    </nav>
<?php endif; ?>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
