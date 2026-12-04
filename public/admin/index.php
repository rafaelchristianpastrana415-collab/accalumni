<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$totalRecords = (int) db_value('SELECT COUNT(*) FROM alumni', [], 0);
$totalAlumni = (int) db_value('SELECT COUNT(DISTINCT email) FROM alumni', [], 0);
$totalAccounts = (int) db_value('SELECT COUNT(*) FROM alumni_accounts', [], 0);
$unreadMessages = (int) db_value("SELECT COUNT(*) FROM messages WHERE sender = 'Alumni' AND is_read = 0", [], 0);
$pendingClaims = (int) db_value("SELECT COUNT(*) FROM profile_claims WHERE status = 'pending'", [], 0);
$publishedAnnouncements = (int) db_value('SELECT COUNT(*) FROM announcements WHERE is_published = 1', [], 0);
$upcomingEvents = (int) db_value('SELECT COUNT(*) FROM events WHERE is_published = 1 AND start_date >= CURDATE()', [], 0);
$addedThisMonth = (int) db_value(
    "SELECT COUNT(*) FROM alumni WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())",
    [],
    0
);

$levelCounts = [];
foreach (db_all('SELECT education_level, COUNT(*) AS total FROM alumni GROUP BY education_level') as $row) {
    $levelCounts[$row['education_level']] = (int) $row['total'];
}
$maxLevel = $levelCounts ? max($levelCounts) : 0;

$recentRecords = db_all(
    'SELECT * FROM alumni ORDER BY created_at DESC, id DESC LIMIT 6'
);
$recentMessages = db_all(
    "SELECT m.*, a.email AS account_email
     FROM messages m
     JOIN alumni_accounts a ON a.id = m.account_id
     ORDER BY m.created_at DESC, m.id DESC
     LIMIT 5"
);
$recentActivity = db_all(
    'SELECT l.*, ad.full_name AS admin_name
     FROM activity_logs l
     LEFT JOIN admins ad ON ad.id = l.admin_id
     ORDER BY l.created_at DESC, l.id DESC
     LIMIT 6'
);
$collegeEmployment = db_all(
    "SELECT employment_status, COUNT(*) AS total
     FROM alumni
     WHERE education_level = 'College' AND employment_status IS NOT NULL AND employment_status <> ''
     GROUP BY employment_status
     ORDER BY total DESC"
);

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<section class="stat-grid">
    <div class="stat-card">
        <span class="stat-label">Alumni records</span>
        <div class="stat-value"><?= number_format($totalRecords) ?></div>
        <span class="stat-sub"><?= number_format($totalAlumni) ?> distinct alumni · <?= number_format($addedThisMonth) ?> added this month</span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Registered accounts</span>
        <div class="stat-value"><?= number_format($totalAccounts) ?></div>
        <span class="stat-sub">Alumni who can log in and update their records</span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Pending for approval</span>
        <div class="stat-value"><?= number_format($pendingClaims) ?></div>
        <span class="stat-sub">Awaiting review</span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Unread messages</span>
        <div class="stat-value"><?= number_format($unreadMessages) ?></div>
        <span class="stat-sub">From registered alumni</span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Published content</span>
        <div class="stat-value"><?= number_format($publishedAnnouncements + $upcomingEvents) ?></div>
        <span class="stat-sub"><?= number_format($publishedAnnouncements) ?> announcements · <?= number_format($upcomingEvents) ?> upcoming events</span>
    </div>
</section>

<div class="admin-grid">
    <div>
        <div class="form-card" style="padding: 1.4rem 1.5rem; margin-bottom: 1.4rem;">
            <div class="admin-section-head">
                <div>
                    <h2>Records by education level</h2>
                    <p>One record is kept for every level a graduate completed.</p>
                </div>
                <a class="btn btn-ghost btn-sm" href="<?= e(app_url('admin/alumni.php')) ?>">View all alumni</a>
            </div>
            <div class="level-bars">
                <?php foreach (education_levels() as $level): ?>
                    <?php $count = $levelCounts[$level] ?? 0; ?>
                    <div class="level-bar-row">
                        <span><?= e($level) ?></span>
                        <span class="level-bar-track">
                            <span class="level-bar-fill" style="width: <?= $maxLevel > 0 ? round($count / $maxLevel * 100) : 0 ?>%; display: block;"></span>
                        </span>
                        <span class="level-bar-count"><?= number_format($count) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-card" style="padding: 1.4rem 1.5rem; margin-bottom: 1.4rem;">
            <div class="admin-section-head">
                <div>
                    <h2>Latest alumni records</h2>
                    <p>The newest records added by alumni or by the office.</p>
                </div>
            </div>
            <?php if ($recentRecords): ?>
                <div class="mini-list">
                    <?php foreach ($recentRecords as $record): ?>
                        <div class="mini-row">
                            <span class="avatar avatar-sm avatar-brand"><?= e(initials($record)) ?></span>
                            <div class="mini-body">
                                <strong><a href="<?= e(app_url('admin/alumni-view.php?id=' . (int) $record['id'])) ?>"><?= e(full_name($record)) ?></a></strong>
                                <small><?= e($record['education_level']) ?> · <?= e($record['course'] ?: ($record['strand'] ?: ($record['grade_level'] ?: $record['school_id']))) ?></small>
                            </div>
                            <time datetime="<?= e($record['created_at']) ?>"><?= e(time_ago($record['created_at'])) ?></time>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="table-empty">No alumni records yet.</div>
            <?php endif; ?>
        </div>

        <div class="form-card" style="padding: 1.4rem 1.5rem;">
            <div class="admin-section-head">
                <div>
                    <h2>College employment snapshot</h2>
                    <p>Employment status of alumni with a College record.</p>
                </div>
                <a class="btn btn-ghost btn-sm" href="<?= e(app_url('admin/reports.php')) ?>">Open reports</a>
            </div>
            <?php if ($collegeEmployment): ?>
                <div class="level-bars">
                    <?php
                    $maxEmployment = max(array_map(static fn ($row) => (int) $row['total'], $collegeEmployment));
                    foreach ($collegeEmployment as $row):
                        $count = (int) $row['total'];
                        ?>
                        <div class="level-bar-row">
                            <span><?= e($row['employment_status']) ?></span>
                            <span class="level-bar-track">
                                <span class="level-bar-fill" style="width: <?= $maxEmployment > 0 ? round($count / $maxEmployment * 100) : 0 ?>%; display: block;"></span>
                            </span>
                            <span class="level-bar-count"><?= number_format($count) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="table-empty">No employment information has been recorded yet.</div>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="form-card" style="padding: 1.4rem 1.5rem; margin-bottom: 1.4rem;">
            <div class="admin-section-head">
                <div>
                    <h2>Quick actions</h2>
                </div>
            </div>
            <div style="display: grid; gap: .6rem;">
                <a class="btn btn-primary btn-block" href="<?= e(app_url('admin/alumni-add.php')) ?>">Add an alumni record</a>
                <?php if ($pendingClaims > 0): ?>
                    <a class="btn btn-gold btn-block" href="<?= e(app_url('admin/claims.php?status=pending')) ?>">Review <?= number_format($pendingClaims) ?> registration request<?= $pendingClaims === 1 ? '' : 's' ?></a>
                <?php endif; ?>
                <a class="btn btn-ghost btn-block" href="<?= e(app_url('admin/announcement-form.php')) ?>">Post an announcement</a>
                <a class="btn btn-ghost btn-block" href="<?= e(app_url('admin/event-form.php')) ?>">Create an event</a>
                <a class="btn btn-ghost btn-block" href="<?= e(app_url('admin/report-export.php?report=alumni')) ?>">Download alumni report</a>
            </div>
        </div>

        <div class="form-card" style="padding: 1.4rem 1.5rem; margin-bottom: 1.4rem;">
            <div class="admin-section-head">
                <div>
                    <h2>Recent messages</h2>
                </div>
                <a class="link-arrow" href="<?= e(app_url('admin/messages.php')) ?>">All</a>
            </div>
            <?php if ($recentMessages): ?>
                <div class="mini-list">
                    <?php foreach ($recentMessages as $message): ?>
                        <div class="mini-row">
                            <span class="avatar avatar-sm <?= $message['sender'] === 'Admin' ? 'avatar-gold' : 'avatar-brand' ?>"><?= $message['sender'] === 'Admin' ? 'A' : 'AL' ?></span>
                            <div class="mini-body">
                                <strong><?= e($message['sender'] === 'Admin' ? 'You replied' : $message['account_email']) ?></strong>
                                <small><?= e($message['deleted_at'] !== null ? 'This message was deleted.' : ($message['body'] !== '' ? truncate($message['body'], 64) : 'Photo attachment')) ?></small>
                            </div>
                            <time datetime="<?= e($message['created_at']) ?>"><?= e(time_ago($message['created_at'])) ?></time>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="table-empty">No messages yet.</div>
            <?php endif; ?>
        </div>

        <div class="form-card" style="padding: 1.4rem 1.5rem;">
            <div class="admin-section-head">
                <div>
                    <h2>Recent activity</h2>
                </div>
                <a class="link-arrow" href="<?= e(app_url('admin/activity-log.php')) ?>">All</a>
            </div>
            <?php if ($recentActivity): ?>
                <div class="mini-list mini-list-wrap">
                    <?php foreach ($recentActivity as $entry): ?>
                        <div class="mini-row">
                            <span class="nav-dot" style="background: var(--gold);"></span>
                            <div class="mini-body">
                                <strong><?= e($entry['action']) ?></strong>
                                <small><?= e($entry['admin_name'] ?? 'System') ?></small>
                            </div>
                            <time datetime="<?= e($entry['created_at']) ?>"><?= e(time_ago($entry['created_at'])) ?></time>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="table-empty">No activity recorded yet.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
