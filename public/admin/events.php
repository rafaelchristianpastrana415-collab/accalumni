<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

if (is_post()) {
    verify_csrf();
    $action = post('action');
    $id = post_int('id');
    $event = $id > 0 ? db_one('SELECT * FROM events WHERE id = ?', [$id]) : null;

    if ($event === null) {
        flash('error', 'That event could not be found.');
    } elseif ($action === 'toggle') {
        db_run('UPDATE events SET is_published = ? WHERE id = ?', [$event['is_published'] ? 0 : 1, $id]);
        log_activity((int) $admin['id'], ($event['is_published'] ? 'Unpublished' : 'Published') . ' event: ' . $event['title']);
        flash('success', $event['is_published'] ? 'The event is now hidden from the public pages.' : 'The event was published.');
    }

    redirect('admin/events.php');
}

$q = query('q');
$category = query('category');
$when = query('when');

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(title LIKE ? OR description LIKE ? OR location LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if (in_array($category, ['Alumni Event', 'School Event'], true)) {
    $where[] = 'category = ?';
    $params[] = $category;
} else {
    $category = '';
}
if ($when === 'upcoming') {
    $where[] = 'start_date >= CURDATE()';
} elseif ($when === 'past') {
    $where[] = 'start_date < CURDATE()';
} else {
    $when = '';
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$total = (int) db_value('SELECT COUNT(*) FROM events' . $whereSql, $params, 0);
$pagination = paginate($total, 10, query_int('page', 1));

$events = db_all(
    'SELECT * FROM events' . $whereSql . '
     ORDER BY start_date DESC, id DESC
     LIMIT ' . (int) $pagination['per_page'] . ' OFFSET ' . (int) $pagination['offset'],
    $params
);

$rsvpCountsByEvent = [];
$eventIds = array_column($events, 'id');
if ($eventIds) {
    $placeholders = implode(',', array_fill(0, count($eventIds), '?'));
    foreach (db_all("SELECT event_id, response, COUNT(*) AS total FROM event_responses WHERE event_id IN ($placeholders) GROUP BY event_id, response", $eventIds) as $rsvpRow) {
        $rsvpCountsByEvent[$rsvpRow['event_id']][$rsvpRow['response']] = (int) $rsvpRow['total'];
    }
}

$pageTitle = 'Events';
$activeNav = 'events';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>Events</h2>
        <p><?= number_format($total) ?> event<?= $total === 1 ? '' : 's' ?>. Published events appear on the public events page.</p>
    </div>
    <a class="btn btn-primary" href="<?= e(app_url('admin/event-form.php')) ?>">Create event</a>
</div>

<form class="filters" method="get" action="<?= e(app_url('admin/events.php')) ?>">
    <div class="filter-grid">
        <div class="field filter-search">
            <label for="q">Search</label>
            <input class="input" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Title, description or location">
        </div>
        <div class="field">
            <label for="category">Category</label>
            <select class="input" id="category" name="category" data-auto-submit>
                <option value="">All categories</option>
                <option value="Alumni Event" <?= selected('Alumni Event', $category) ?>>Alumni Event</option>
                <option value="School Event" <?= selected('School Event', $category) ?>>School Event</option>
            </select>
        </div>
        <div class="field">
            <label for="when">Schedule</label>
            <select class="input" id="when" name="when" data-auto-submit>
                <option value="">All dates</option>
                <option value="upcoming" <?= selected('upcoming', $when) ?>>Upcoming</option>
                <option value="past" <?= selected('past', $when) ?>>Past</option>
            </select>
        </div>
        <div class="field filter-actions">
            <button class="btn btn-primary" type="submit">Apply</button>
            <?php if ($q !== '' || $category !== '' || $when !== ''): ?>
                <a class="btn btn-ghost" href="<?= e(app_url('admin/events.php')) ?>">Reset</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<div class="table-wrap">
    <table class="table table-stack table-events">
        <thead>
            <tr>
                <th>Event</th>
                <th>Category</th>
                <th>Date</th>
                <th>Location</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if ($events): ?>
                <?php foreach ($events as $event): ?>
                    <tr>
                        <td>
                            <div class="person-cell">
                                <?php if (!empty($event['image_path'])): ?>
                                    <img src="<?= e(asset_url($event['image_path'])) ?>" alt="" style="width:52px; height:40px; object-fit:cover; border-radius:6px; flex-shrink:0;">
                                <?php endif; ?>
                                <div>
                                    <div class="person-name"><a href="<?= e(app_url('admin/event-form.php?id=' . (int) $event['id'])) ?>"><?= e($event['title']) ?></a></div>
                                    <div class="person-sub"><?= e(truncate($event['description'], 70)) ?></div>
                                    <?php
                                    $goingCount = $rsvpCountsByEvent[$event['id']]['going'] ?? 0;
                                    $notGoingCount = $rsvpCountsByEvent[$event['id']]['not_going'] ?? 0;
                                    ?>
                                    <?php if ($goingCount + $notGoingCount > 0): ?>
                                        <div class="person-sub">
                                            <a href="<?= e(app_url('admin/event-responses.php?id=' . (int) $event['id'])) ?>"><?= $goingCount ?> going &middot; <?= $notGoingCount ?> not going</a>
                                        </div>
                                    <?php else: ?>
                                        <div class="person-sub muted">No responses yet</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge badge-green"><?= e($event['category']) ?></span>
                        </td>
                        <td>
                            <?= e(format_date($event['start_date'])) ?>
                            <?php if (!empty($event['end_date'])): ?>
                                <span class="small muted">– <?= e(format_date($event['end_date'])) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($event['start_time'])): ?>
                                <div class="person-sub"><?= e(format_time($event['start_time'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= e($event['location'] ?: '—') ?></td>
                        <td>
                            <span class="badge <?= $event['is_published'] ? 'badge-green' : 'badge-muted' ?>">
                                <?= $event['is_published'] ? 'Published' : 'Draft' ?>
                            </span>
                        </td>
                        <td>
                            <div class="table-actions">
                                <?php
                                $eventMeta = $event['category']
                                    . ' · ' . format_date($event['start_date'])
                                    . (!empty($event['end_date']) ? ' – ' . format_date($event['end_date']) : '')
                                    . (!empty($event['start_time']) ? ' · ' . format_time($event['start_time']) : '')
                                    . ($event['location'] !== '' && $event['location'] !== null ? ' · ' . $event['location'] : '')
                                    . ($event['is_published'] ? '' : ' · Draft');
                                ?>
                                <button type="button" class="btn btn-ghost btn-sm" data-modal-view
                                    data-title="<?= e($event['title']) ?>"
                                    data-meta="<?= e($eventMeta) ?>"
                                    data-body="<?= str_replace("\n", '&#10;', e($event['description'])) ?>"
                                    <?= !empty($event['image_path']) ? 'data-image="' . e(asset_url($event['image_path'])) . '"' : '' ?>>View</button>
                                <a class="btn btn-outline btn-sm" href="<?= e(app_url('admin/event-form.php?id=' . (int) $event['id'])) ?>">Edit</a>
                                <form method="post" action="<?= e(app_url('admin/events.php')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $event['id'] ?>">
                                    <input type="hidden" name="action" value="toggle">
                                    <button class="btn btn-ghost btn-sm table-action-toggle" type="submit"><?= $event['is_published'] ? 'Unpublish' : 'Publish' ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6">
                        <div class="table-empty">
                            <strong>No events found.</strong><br>
                            <a href="<?= e(app_url('admin/event-form.php')) ?>">Create the first event</a>.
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
