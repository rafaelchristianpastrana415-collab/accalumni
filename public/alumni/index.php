<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$account = require_alumni();
$email = $account['email'];

$records = db_all(
    "SELECT * FROM alumni WHERE email = ?
     ORDER BY FIELD(education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate'),
              year_graduated ASC",
    [$email]
);
$personal = $records[0] ?? null;
$levelsOnFile = array_column($records, 'education_level');
$canAddLevel = count($levelsOnFile) < count(education_levels());
$latestHistory = db_all(
    'SELECT * FROM edit_history WHERE email = ? ORDER BY created_at DESC, id DESC LIMIT 4',
    [$email]
);

$pageTitle = 'My Records';
$activeNav = 'records';
require __DIR__ . '/../../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span><span>My Records</span>
        </nav>
        <h1>My Records</h1>
        <p>Every ACC education level saved under <?= e(masked_email($email)) ?>.</p>
    </div>
</section>

<section class="page-section">
    <div class="container">
        <div class="profile-banner">
            <span class="avatar avatar-lg avatar-brand">
                <?php if (!empty($personal['profile_picture'])): ?>
                    <img src="<?= e(asset_url($personal['profile_picture'])) ?>" alt="">
                <?php else: ?>
                    <?= e($personal ? initials($personal) : 'AC') ?>
                <?php endif; ?>
            </span>
            <div>
                <h1><?= e($personal ? full_name($personal) : 'ACC Alumnus/Alumna') ?></h1>
                <p><?= e($email) ?> &middot; <?= count($records) ?> education record<?= count($records) === 1 ? '' : 's' ?> on file</p>
                <?php if ($personal && !empty($personal['contact_number'])): ?>
                    <p><?= e($personal['contact_number']) ?> &middot; <?= e(format_address($personal)) ?></p>
                <?php endif; ?>
            </div>
            <div class="banner-actions">
                <?php if ($personal): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(app_url('alumni/picture.php')) ?>">Change picture</a>
                    <a class="btn btn-outline btn-sm" href="<?= e(app_url('alumni/edit.php')) ?>">Edit personal info</a>
                <?php endif; ?>
                <?php if ($canAddLevel && $records): ?>
                    <a class="btn btn-primary btn-sm" href="<?= e(app_url('alumni/add-level.php')) ?>">Add education level</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="detail-layout">
            <div>
                <?php if ($records): ?>
                    <div class="record-grid">
                        <?php foreach ($records as $record): ?>
                            <article class="record-card">
                                <div class="record-card-top">
                                    <div class="record-title">
                                        <span class="<?= e(level_badge($record['education_level'])) ?>"><?= e($record['education_level']) ?></span>
                                        <h2 class="mt-1"><?= $record['school_id'] !== null && $record['school_id'] !== '' ? 'School ID ' . e($record['school_id']) : 'No School ID on file' ?></h2>
                                        <p>Graduated <?= e($record['year_graduated']) ?><?php if (!empty($record['graduation_period'])): ?> &middot; <?= e($record['graduation_period']) ?><?php endif; ?></p>
                                    </div>
                                </div>
                                <div class="record-card-body">
                                    <div class="record-info">
                                        <?php if (!empty($record['grade_level'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Grade level</span>
                                                <span class="info-value"><?= e($record['grade_level']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($record['strand'])): ?>
                                            <div class="info-item">
                                                <span class="info-label">Strand</span>
                                                <span class="info-value"><?= e($record['strand']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($record['course'])): ?>
                                            <div class="info-item" style="grid-column: 1 / -1;">
                                                <span class="info-label">Course / program</span>
                                                <span class="info-value"><?= e($record['course']) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <div class="info-item">
                                            <span class="info-label">Record added</span>
                                            <span class="info-value"><?= e(format_date($record['created_at'])) ?> by <?= e($record['added_by']) ?></span>
                                        </div>
                                    </div>

                                    <?php if ($record['education_level'] === 'College'): ?>
                                        <div class="employment-strip">
                                            <span class="badge <?= $record['employment_status'] ? 'badge-green' : 'badge-muted' ?>">
                                                <?= e($record['employment_status'] ?: 'No employment info') ?>
                                            </span>
                                            <span class="employment-text">
                                                <?php if ($record['job_title'] || $record['employer_name']): ?>
                                                    <?= e($record['job_title'] ?: 'Employee') ?><span> at </span><?= e($record['employer_name'] ?: '—') ?>
                                                <?php else: ?>
                                                    Add your current work details.
                                                <?php endif; ?>
                                            </span>
                                            <?php if (!empty($record['employment_updated_at'])): ?>
                                                <span class="employment-date">Job details changed <?= e(format_date($record['employment_updated_at'])) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="record-card-foot">
                                    <a class="btn btn-ghost btn-sm" href="<?= e(app_url('alumni/record-edit.php?id=' . (int) $record['id'])) ?>">Edit record</a>
                                    <a class="small" href="<?= e(app_url('alumni/history.php?record=' . (int) $record['id'])) ?>">View history &rsaquo;</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-mark">+</div>
                        <h3>No education record yet</h3>
                        <p>Add the first ACC level that you completed to complete your alumni profile.</p>
                        <a class="btn btn-primary" href="<?= e(app_url('alumni/add-level.php')) ?>">Add education level</a>
                    </div>
                <?php endif; ?>

                <?php if ($latestHistory): ?>
                    <div class="card mt-3">
                        <div class="card-head">
                            <h2>Recent changes</h2>
                            <a class="small" href="<?= e(app_url('alumni/history.php')) ?>">Full edit history</a>
                        </div>
                        <div class="card-body">
                            <ul class="timeline">
                                <?php foreach ($latestHistory as $entry): ?>
                                    <li class="timeline-item">
                                        <div class="timeline-head">
                                            <strong><?= e($entry['field_label']) ?></strong>
                                            <time><?= e(format_datetime($entry['created_at'])) ?></time>
                                        </div>
                                        <div class="timeline-values">
                                            <span class="old-value"><?= e($entry['old_value'] ?? '—') ?></span>
                                            <span class="arrow">&rarr;</span>
                                            <span class="new-value"><?= e($entry['new_value'] ?? '—') ?></span>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <aside class="article-side">
                <div class="side-card">
                    <div class="side-head">
                        <h3>Personal information</h3>
                    </div>
                    <?php if ($personal): ?>
                        <dl class="info-list">
                            <div><dt>Full name</dt><dd><?= e(full_name($personal)) ?></dd></div>
                            <div><dt>Gender</dt><dd><?= e($personal['gender']) ?></dd></div>
                            <div><dt>Civil status</dt><dd><?= e($personal['civil_status'] ?: '—') ?></dd></div>
                            <div><dt>Date of birth</dt><dd><?= e(format_date($personal['date_of_birth'])) ?></dd></div>
                            <div><dt>Contact</dt><dd><?= e($personal['contact_number'] ?: '—') ?></dd></div>
                            <div><dt>Address</dt><dd><?= e(format_address($personal) ?: '—') ?></dd></div>
                            <div><dt>Email</dt><dd><?= e($email) ?></dd></div>
                        </dl>
                    <?php else: ?>
                        <p class="small muted">Add an education level to complete your personal information.</p>
                    <?php endif; ?>
                </div>

                <div class="side-card" style="background: var(--gold-soft); border-color: #ead9ad;">
                    <h3>Keep your record accurate</h3>
                    <p>Your information is saved directly. Please review it regularly and correct anything that has changed.</p>
                </div>
            </aside>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../../app/views/public-footer.php'; ?>
