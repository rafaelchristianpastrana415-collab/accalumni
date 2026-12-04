<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$id = query_int('id', 0);
$event = $id > 0 ? db_one('SELECT * FROM events WHERE id = ?', [$id]) : null;
if ($event === null) {
    flash('error', 'That event could not be found.');
    redirect('admin/events.php');
}

$responses = db_all(
    "SELECT er.response, er.responded_at, aa.email,
            al.last_name, al.first_name, al.middle_name, al.suffix
     FROM event_responses er
     JOIN alumni_accounts aa ON aa.id = er.alumni_account_id
     LEFT JOIN alumni al ON al.id = (
         SELECT MIN(a2.id) FROM alumni a2 WHERE a2.email = aa.email
     )
     WHERE er.event_id = ?
     ORDER BY er.responded_at DESC, er.id DESC",
    [$id]
);

$goingCount = 0;
$notGoingCount = 0;
foreach ($responses as $responseRow) {
    if ($responseRow['response'] === 'going') {
        $goingCount++;
    } else {
        $notGoingCount++;
    }
}

$pageTitle = 'Event responses';
$activeNav = 'events';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>Responses: <?= e($event['title']) ?></h2>
        <p>
            <?= e(format_date($event['start_date'])) ?>
            <?= !empty($event['end_date']) ? '– ' . e(format_date($event['end_date'])) : '' ?>
            &middot; <?= e($event['location'] ?: 'Location to be announced') ?>
        </p>
    </div>
    <a class="btn btn-ghost" href="<?= e(app_url('admin/events.php')) ?>">Back to events</a>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <span class="stat-value"><?= $goingCount ?></span>
        <span class="stat-sub">Going</span>
    </div>
    <div class="stat-card">
        <span class="stat-value"><?= $notGoingCount ?></span>
        <span class="stat-sub">Not going</span>
    </div>
    <div class="stat-card">
        <span class="stat-value"><?= count($responses) ?></span>
        <span class="stat-sub">Total responses</span>
    </div>
</div>

<div class="table-wrap">
    <table class="table table-stack table-responses">
        <thead>
            <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Response</th>
                <th>Responded</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($responses): ?>
                <?php foreach ($responses as $responseRow): ?>
                    <tr>
                        <td>
                            <?php if ($responseRow['last_name'] !== null): ?>
                                <div class="person-name"><?= e(full_name($responseRow)) ?></div>
                            <?php else: ?>
                                <span class="muted">Record removed</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($responseRow['email']) ?></td>
                        <td>
                            <span class="badge <?= $responseRow['response'] === 'going' ? 'badge-green' : 'badge-muted' ?>">
                                <?= $responseRow['response'] === 'going' ? 'Going' : 'Not going' ?>
                            </span>
                        </td>
                        <td><?= e(format_datetime($responseRow['responded_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4">
                        <div class="table-empty">
                            <strong>No responses yet.</strong><br>
                            Responses appear here when alumni press Going or Not going on the event page.
                        </div>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
