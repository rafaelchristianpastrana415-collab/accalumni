<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$id = query_int('id');
$record = $id > 0 ? db_one('SELECT * FROM alumni WHERE id = ?', [$id]) : null;

if ($record === null) {
    http_response_code(404);
    $pageTitle = 'Record not found';
    $activeNav = 'alumni';
    require __DIR__ . '/../../app/views/admin-header.php';
    ?>
    <div class="empty-state">
        <div class="empty-mark">404</div>
        <h3>Alumni record not found</h3>
        <p>The record may have been removed or the link is incomplete.</p>
        <a class="btn btn-primary" href="<?= e(app_url('admin/alumni.php')) ?>">Back to alumni records</a>
    </div>
    <?php
    require __DIR__ . '/../../app/views/admin-footer.php';
    exit;
}

$email = (string) ($record['email'] ?? '');
$account = $email !== '' ? db_one('SELECT * FROM alumni_accounts WHERE email = ?', [$email]) : null;
$records = $email !== ''
    ? db_all(
        "SELECT * FROM alumni WHERE email = ?
         ORDER BY FIELD(education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate')",
        [$email]
    )
    : [$record];
$history = $email !== ''
    ? db_all(
        'SELECT h.*, ad.full_name AS admin_name
         FROM edit_history h
         LEFT JOIN admins ad ON ad.id = h.admin_id
         WHERE h.email = ?
         ORDER BY h.created_at DESC, h.id DESC
         LIMIT 20',
        [$email]
    )
    : db_all(
        'SELECT h.*, ad.full_name AS admin_name
         FROM edit_history h
         LEFT JOIN admins ad ON ad.id = h.admin_id
         WHERE h.record_id = ?
         ORDER BY h.created_at DESC, h.id DESC
         LIMIT 20',
        [(int) $record['id']]
    );
$levelById = [];
foreach ($records as $row) {
    $levelById[(int) $row['id']] = $row['education_level'];
}

$pageTitle = 'Alumni Profile';
$activeNav = 'alumni';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="profile-banner">
    <span class="avatar avatar-lg avatar-brand">
        <?php if (!empty($record['profile_picture'])): ?>
            <img src="<?= e(asset_url($record['profile_picture'])) ?>" alt="">
        <?php else: ?>
            <?= e(initials($record)) ?>
        <?php endif; ?>
    </span>
    <div>
        <h1 style="font-size:1.7rem;"><?= e(full_name($record)) ?></h1>
        <p>
            <?= e($record['email'] ?: 'No email on file') ?> &middot; <?= e($record['reference_no']) ?>
            &middot; <?= $account ? 'Registered account' : 'No login account' ?>
        </p>
        <div class="mt-1" style="display:flex; gap:.4rem; flex-wrap:wrap;">
            <?php foreach ($records as $row): ?>
                <span class="<?= e(level_badge($row['education_level'])) ?>"><?= e($row['education_level']) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="banner-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e(app_url('admin/alumni.php')) ?>">Back to list</a>
        <?php if ($account): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(app_url('admin/messages.php?account_id=' . (int) $account['id'])) ?>">Messages</a>
        <?php endif; ?>
    </div>
</div>

<div class="detail-layout mt-2">
    <div>
        <div class="form-card form-card-pad mb-2">
            <div class="admin-section-head">
                <div>
                    <h2>Education records</h2>
                    <p><?= count($records) ?> record<?= count($records) === 1 ? '' : 's' ?> on file for this alumni.</p>
                </div>
                <?php if ($email !== null && $email !== ''): ?>
                    <a class="btn btn-ghost btn-sm" href="<?= e(app_url('admin/alumni-add.php?email=' . urlencode($email))) ?>">Add another level</a>
                <?php endif; ?>
            </div>
            <div class="record-grid">
                <?php foreach ($records as $row): ?>
                    <article class="record-card">
                        <div class="record-card-top">
                            <div>
                                <span class="<?= e(level_badge($row['education_level'])) ?>"><?= e($row['education_level']) ?></span>
                                <h3 style="font-size:1rem; margin:.35rem 0 .2rem;"><?= e($row['course'] ?: ($row['strand'] ?: ($row['grade_level'] ?: $row['school_id']))) ?></h3>
                                <p class="small muted" style="margin:0;">SY <?= (int) $row['year_graduated'] ?><?= $row['graduation_period'] ? ' · ' . e($row['graduation_period']) : '' ?></p>
                            </div>
                        </div>
                        <dl class="info-list" style="padding: 0 1.2rem 1.2rem;">
                            <div><dt>School ID</dt><dd><?= e($row['school_id'] ?: '—') ?></dd></div>
                            <?php if ($row['grade_level']): ?><div><dt>Grade level</dt><dd><?= e($row['grade_level']) ?></dd></div><?php endif; ?>
                            <?php if ($row['strand']): ?><div><dt>Strand</dt><dd><?= e($row['strand']) ?></dd></div><?php endif; ?>
                            <?php if ($row['course']): ?><div><dt>Course</dt><dd><?= e($row['course']) ?></dd></div><?php endif; ?>
                            <?php if ($row['education_level'] === 'College'): ?>
                                <div><dt>Employment</dt><dd><?= e($row['employment_status'] ?: 'Not provided') ?></dd></div>
                                <?php if ($row['job_title']): ?><div><dt>Job title</dt><dd><?= e($row['job_title']) ?></dd></div><?php endif; ?>
                                <?php if ($row['employer_name']): ?><div><dt>Employer</dt><dd><?= e($row['employer_name']) ?></dd></div><?php endif; ?>
                                <?php if ($row['employment_updated_at']): ?><div><dt>Job details changed</dt><dd><?= e(format_date($row['employment_updated_at'])) ?></dd></div><?php endif; ?>
                            <?php endif; ?>
                            <div><dt>Added by</dt><dd><?= e($row['added_by']) ?> · <?= e(format_date($row['created_at'])) ?></dd></div>
                        </dl>
                        <div class="record-card-foot" style="margin-top:auto; padding: 0 1.2rem 1.2rem;">
                            <a class="btn btn-outline btn-sm" href="<?= e(app_url('admin/alumni-edit.php?id=' . (int) $row['id'])) ?>">Edit this record</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-card form-card-pad">
            <div class="admin-section-head">
                <div>
                    <h2>Recent changes</h2>
                    <p>The latest edits to this alumni's records.</p>
                </div>
            </div>
            <?php if ($history): ?>
                <div class="timeline">
                    <?php foreach ($history as $entry): ?>
                        <div class="timeline-item">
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
                                Edited by <?= e($entry['edited_by']) ?><?= $entry['edited_by'] === 'Admin' && $entry['admin_name'] ? ' (' . e($entry['admin_name']) . ')' : '' ?>
                                <?php if ($entry['record_id'] && isset($levelById[(int) $entry['record_id']])): ?>
                                    &middot; <?= e($levelById[(int) $entry['record_id']]) ?> record
                                <?php else: ?>
                                    &middot; Personal information
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="table-empty">No changes have been recorded for this alumni yet.</div>
            <?php endif; ?>
        </div>
    </div>

    <aside class="sticky">
        <div class="form-card form-card-pad mb-2">
            <div class="admin-section-head">
                <div><h2 style="font-size:1rem;">Personal information</h2></div>
            </div>
            <dl class="info-list">
                <div><dt>Full name</dt><dd><?= e(full_name($record)) ?></dd></div>
                <div><dt>Gender</dt><dd><?= e($record['gender']) ?></dd></div>
                <div><dt>Civil status</dt><dd><?= e($record['civil_status'] ?: '—') ?></dd></div>
                <div><dt>Date of birth</dt><dd><?= e(format_date($record['date_of_birth'])) ?></dd></div>
                <div><dt>Address</dt><dd><?= e(format_address($record) ?: '—') ?></dd></div>
                <div><dt>Contact no.</dt><dd><?= e($record['contact_number'] ?: '—') ?></dd></div>
                <div><dt>Email</dt><dd><?= e($record['email'] ?: '—') ?></dd></div>
            </dl>
        </div>

        <div class="form-card form-card-pad">
            <div class="admin-section-head">
                <div><h2 style="font-size:1rem;">Account</h2></div>
            </div>
            <?php if ($account): ?>
                <dl class="info-list">
                    <div><dt>Status</dt><dd><span class="badge badge-green">Registered</span></dd></div>
                    <div><dt>Account ID</dt><dd>#<?= (int) $account['id'] ?></dd></div>
                    <div><dt>Created</dt><dd><?= e(format_date($account['created_at'])) ?></dd></div>
                </dl>
            <?php else: ?>
                <p class="small muted">
                    <?php if ($email !== null && $email !== ''): ?>
                        This alumni was added by the office and has not registered for a login account. They can still register later using the same email address.
                    <?php else: ?>
                        This record was added without an email address. Add one when editing the record so the alumnus can register later.
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        </div>
    </aside>
</div>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
