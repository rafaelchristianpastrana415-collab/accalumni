<?php
require_once __DIR__ . '/../app/bootstrap.php';

$id = query_int('id', 0);
$event = $id > 0
    ? db_one('SELECT * FROM events WHERE id = ? AND is_published = 1', [$id])
    : null;

if ($event === null) {
    http_response_code(404);
    $pageTitle = 'Event not found';
    require __DIR__ . '/../app/views/public-header.php';
    ?>
    <section class="page-section">
        <div class="container">
            <div class="empty-state">
                <div class="empty-mark">404</div>
                <h3>Event not found</h3>
                <p>The event you are looking for may have been unpublished or removed.</p>
                <a class="btn btn-primary" href="<?= e(app_url('events.php')) ?>">View all events</a>
            </div>
        </div>
    </section>
    <?php
    require __DIR__ . '/../app/views/public-footer.php';
    exit;
}

$account = current_account();

if ($event['rsvp_enabled'] && is_post() && $account !== null && post('action') === 'rsvp') {
    verify_csrf();
    $response = post('response');
    if (in_array($response, ['going', 'not_going'], true)) {
        db_run(
            'INSERT INTO event_responses (event_id, alumni_account_id, response, responded_at)
             VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE response = VALUES(response), responded_at = NOW()',
            [$id, (int) $account['id'], $response]
        );
        flash('success', $response === 'going'
            ? 'You are marked as going. See you there!'
            : 'Thanks for letting us know you will not attend.');
    }
    redirect('event.php?id=' . $id);
}

$rsvpCounts = ['going' => 0, 'not_going' => 0];
$myResponse = null;
if ($event['rsvp_enabled']) {
    foreach (db_all('SELECT response, COUNT(*) AS total FROM event_responses WHERE event_id = ? GROUP BY response', [$id]) as $rsvpRow) {
        $rsvpCounts[$rsvpRow['response']] = (int) $rsvpRow['total'];
    }
    $myResponse = $account !== null
        ? db_value('SELECT response FROM event_responses WHERE event_id = ? AND alumni_account_id = ?', [$id, (int) $account['id']], null)
        : null;
}

$otherEvents = db_all(
    'SELECT * FROM events WHERE is_published = 1 AND id <> ? AND start_date >= CURDATE()
     ORDER BY start_date ASC LIMIT 4',
    [$id]
);
if ($otherEvents === []) {
    $otherEvents = db_all(
        'SELECT * FROM events WHERE is_published = 1 AND id <> ? ORDER BY start_date DESC LIMIT 4',
        [$id]
    );
}

$isPast = strtotime($event['start_date']) < strtotime('today');
$pageTitle = $event['title'];
$activeNav = 'events';
require __DIR__ . '/../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span>
            <a href="<?= e(app_url('events.php')) ?>">Events</a><span>/</span>
            <span>Detail</span>
        </nav>
        <span class="badge badge-green"><?= e($event['category']) ?></span>
        <h1 class="mt-2"><?= e($event['title']) ?></h1>
        <p><?= $isPast ? 'This event has already taken place.' : 'Join us for this upcoming activity.' ?></p>
    </div>
</section>

<section class="page-section">
    <div class="container detail-layout">
        <article class="article-card">
            <?php if (!empty($event['image_path'])): ?>
                <div class="event-hero-img">
                    <img src="<?= e(asset_url($event['image_path'])) ?>" alt="<?= e($event['title']) ?>">
                </div>
            <?php endif; ?>

            <div class="event-facts">
                <div class="info-item">
                    <span class="info-label">Date</span>
                    <span class="info-value">
                        <?= e(format_date($event['start_date'])) ?>
                        <?php if (!empty($event['end_date']) && $event['end_date'] !== $event['start_date']): ?>
                            – <?= e(format_date($event['end_date'])) ?>
                        <?php endif; ?>
                    </span>
                </div>
                <?php if (!empty($event['start_time'])): ?>
                    <div class="info-item">
                        <span class="info-label">Time</span>
                        <span class="info-value"><?= e(format_time($event['start_time'])) ?></span>
                    </div>
                <?php endif; ?>
                <div class="info-item">
                    <span class="info-label">Location</span>
                    <span class="info-value"><?= e($event['location'] ?: 'To be announced') ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Category</span>
                    <span class="info-value"><?= e($event['category']) ?></span>
                </div>
            </div>

            <?php if ($event['rsvp_enabled']): ?>
            <div class="rsvp-card">
                <div class="rsvp-info">
                    <h3>Will you attend?</h3>
                    <span class="rsvp-counts"><strong><?= $rsvpCounts['going'] ?></strong> going &middot; <strong><?= $rsvpCounts['not_going'] ?></strong> not going</span>
                </div>
                <?php if ($account !== null): ?>
                    <form method="post" action="<?= e(app_url('event.php?id=' . $id)) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="rsvp">
                        <div class="rsvp-actions">
                            <button type="submit" name="response" value="going" class="btn btn-sm <?= $myResponse === 'going' ? 'btn-primary' : 'btn-outline' ?>">Going</button>
                            <button type="submit" name="response" value="not_going" class="btn btn-sm <?= $myResponse === 'not_going' ? 'btn-primary' : 'btn-outline' ?>">Not going</button>
                        </div>
                        <?php if ($myResponse !== null): ?>
                            <span class="hint">Your current response: <?= $myResponse === 'going' ? 'Going' : 'Not going' ?>. Press a button to change it.</span>
                        <?php endif; ?>
                    </form>
                <?php else: ?>
                    <div>
                        <p class="small muted" style="margin: 0 0 .7rem;">Log in with your alumni account to let the organizers know.</p>
                        <a class="btn btn-outline btn-sm" href="<?= e(app_url('login.php')) ?>">Log in to respond</a>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="article-body">
                <?= nl2p($event['description']) ?>
            </div>
            <div class="card-foot" style="border-radius:0;">
                <a class="btn btn-ghost btn-sm" href="<?= e(app_url('events.php')) ?>">&larr; All events</a>
            </div>
        </article>

        <aside class="article-side">
            <div class="side-card" style="background: var(--gold-soft); border-color: #ead9ad;">
                <h3>Stay connected</h3>
                <p>Make sure your contact details are current so the alumni office can reach you about events and announcements.</p>
                <a class="btn btn-primary btn-sm mt-2" href="<?= e(app_url(current_account() ? 'alumni/index.php' : 'register.php')) ?>">
                    <?= current_account() ? 'Review my records' : 'Register as alumni' ?>
                </a>
            </div>

            <div class="side-card">
                <h3>More events</h3>
                <?php if ($otherEvents): ?>
                    <div class="mini-list">
                        <?php foreach ($otherEvents as $other): ?>
                            <div class="mini-row">
                                <div class="mini-body">
                                    <strong><a href="<?= e(app_url('event.php?id=' . (int) $other['id'])) ?>"><?= e($other['title']) ?></a></strong>
                                    <small><?= e(format_date($other['start_date'])) ?> · <?= e($other['category']) ?></small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p>No other events posted at the moment.</p>
                <?php endif; ?>
            </div>

            <div class="side-card">
                <h3>Announcements</h3>
                <p>Read the latest official updates from the college.</p>
                <a class="btn btn-outline btn-sm mt-2" href="<?= e(app_url('announcements.php')) ?>">Read announcements</a>
            </div>
        </aside>
    </div>
</section>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
