<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$id = is_post() ? post_int('id') : query_int('id');
$event = $id > 0 ? db_one('SELECT * FROM events WHERE id = ?', [$id]) : null;

if ($id > 0 && $event === null) {
    flash('error', 'That event could not be found.');
    redirect('admin/events.php');
}

$errors = [];
$data = [
    'title'       => $event['title'] ?? '',
    'description' => $event['description'] ?? '',
    'category'    => $event['category'] ?? 'Alumni Event',
    'start_date'  => $event['start_date'] ?? '',
    'end_date'    => $event['end_date'] ?? '',
    'start_time'  => !empty($event['start_time']) ? substr($event['start_time'], 0, 5) : '',
    'location'    => $event['location'] ?? '',
];
$isPublished = $event ? (bool) $event['is_published'] : true;
$rsvpEnabled = $event ? (bool) $event['rsvp_enabled'] : true;

if (is_post()) {
    verify_csrf();
    $data = [
        'title'       => post('title'),
        'description' => post('description'),
        'category'    => post('category'),
        'start_date'  => post('start_date'),
        'end_date'    => post('end_date'),
        'start_time'  => post('start_time'),
        'location'    => post('location'),
    ];
    $isPublished = !empty($_POST['is_published']);
    $rsvpEnabled = !empty($_POST['rsvp_enabled']);

    if ($data['title'] === '') {
        $errors['title'] = 'Please enter the event title.';
    } elseif (mb_strlen($data['title']) > 200) {
        $errors['title'] = 'The title must be 200 characters or fewer.';
    }
    if ($data['description'] === '') {
        $errors['description'] = 'Please describe the event.';
    }
    if (!in_array($data['category'], ['Alumni Event', 'School Event'], true)) {
        $errors['category'] = 'Please choose a category.';
    }

    $start = DateTimeImmutable::createFromFormat('Y-m-d', $data['start_date']);
    if ($data['start_date'] === '' || $start === false || $start->format('Y-m-d') !== $data['start_date']) {
        $errors['start_date'] = 'Please choose a valid start date.';
    }

    if ($data['end_date'] !== '') {
        $end = DateTimeImmutable::createFromFormat('Y-m-d', $data['end_date']);
        if ($end === false || $end->format('Y-m-d') !== $data['end_date']) {
            $errors['end_date'] = 'Please choose a valid end date.';
        } elseif ($start !== false && $end < $start) {
            $errors['end_date'] = 'The end date cannot be before the start date.';
        }
    }

    if ($data['start_time'] !== '' && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $data['start_time'])) {
        $errors['start_time'] = 'Please choose a valid start time.';
    }
    if (mb_strlen($data['location']) > 200) {
        $errors['location'] = 'The location is too long.';
    }

    $newImage = $event['image_path'] ?? null;
    $uploadedImage = null;
    if ($errors === [] && !empty($_FILES['image']['name'])) {
        try {
            $filename = upload_image($_FILES['image'], UPLOAD_DIR . '/events');
            $uploadedImage = 'uploads/events/' . $filename;
            $newImage = $uploadedImage;
        } catch (RuntimeException $exception) {
            $errors['image'] = $exception->getMessage();
        }
    } elseif (!empty($_POST['remove_image'])) {
        $newImage = null;
    }

    if ($errors === []) {
        $params = [
            $data['title'],
            $data['description'],
            $data['category'],
            $data['start_date'],
            $data['end_date'] !== '' ? $data['end_date'] : null,
            $data['start_time'] !== '' ? $data['start_time'] : null,
            $data['location'] !== '' ? $data['location'] : null,
            $newImage,
            $isPublished ? 1 : 0,
            $rsvpEnabled ? 1 : 0,
        ];

        if ($event !== null) {
            $params[] = (int) $admin['id'];
            $params[] = $id;
            db_run(
                'UPDATE events SET title = ?, description = ?, category = ?, start_date = ?, end_date = ?,
                    start_time = ?, location = ?, image_path = ?, is_published = ?, rsvp_enabled = ?,
                    admin_id = ?
                 WHERE id = ?',
                $params
            );
            log_activity((int) $admin['id'], 'Updated event: ' . $data['title']);
            flash('success', 'The event was updated.');
        } else {
            $params[] = (int) $admin['id'];
            db_run(
                'INSERT INTO events (title, description, category, start_date, end_date, start_time, location, image_path, is_published, rsvp_enabled, admin_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                $params
            );
            log_activity((int) $admin['id'], 'Created event: ' . $data['title']);
            flash('success', 'The event was created.');
        }

        if ($uploadedImage !== null) {
            remove_upload($event['image_path'] ?? null);
        } elseif ($newImage === null && !empty($event['image_path'])) {
            remove_upload($event['image_path']);
        }

        redirect('admin/events.php');
    }
}

$pageTitle = $event ? 'Edit Event' : 'New Event';
$activeNav = 'events';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2><?= $event ? 'Edit event' : 'Create an event' ?></h2>
        <p>Published events appear on the public events page and in the home page highlights.</p>
    </div>
</div>

<form class="form-card" method="post" action="<?= e(app_url('admin/event-form.php' . ($id > 0 ? '?id=' . $id : ''))) ?>" enctype="multipart/form-data" novalidate style="max-width: 980px;">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">

    <div class="form-section">
        <div class="form-section-head">
            <h2>Event details</h2>
            <p>Only the title, category, start date and description are required.</p>
        </div>
        <div class="form-grid">
            <div class="field full">
                <label for="title">Title <span class="req">*</span></label>
                <input class="input <?= isset($errors['title']) ? 'has-error' : '' ?>" type="text" id="title" name="title" value="<?= e($data['title']) ?>" maxlength="200" required autofocus>
                <?php if (isset($errors['title'])): ?><span class="error"><?= e($errors['title']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="category">Category <span class="req">*</span></label>
                <select class="input" id="category" name="category" required>
                    <option value="Alumni Event" <?= selected('Alumni Event', $data['category']) ?>>Alumni Event</option>
                    <option value="School Event" <?= selected('School Event', $data['category']) ?>>School Event</option>
                </select>
                <?php if (isset($errors['category'])): ?><span class="error"><?= e($errors['category']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="location">Location</label>
                <input class="input" type="text" id="location" name="location" value="<?= e($data['location']) ?>" maxlength="200" placeholder="ACC Campus, Kalibo, Aklan">
                <?php if (isset($errors['location'])): ?><span class="error"><?= e($errors['location']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="start_date">Start date <span class="req">*</span></label>
                <input class="input <?= isset($errors['start_date']) ? 'has-error' : '' ?>" type="date" id="start_date" name="start_date" value="<?= e($data['start_date']) ?>" required>
                <?php if (isset($errors['start_date'])): ?><span class="error"><?= e($errors['start_date']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="end_date">End date</label>
                <input class="input <?= isset($errors['end_date']) ? 'has-error' : '' ?>" type="date" id="end_date" name="end_date" value="<?= e($data['end_date']) ?>">
                <span class="hint">Optional. Leave empty for a one-day event.</span>
                <?php if (isset($errors['end_date'])): ?><span class="error"><?= e($errors['end_date']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="start_time">Start time</label>
                <input class="input" type="time" id="start_time" name="start_time" value="<?= e($data['start_time']) ?>">
                <span class="hint">Optional.</span>
                <?php if (isset($errors['start_time'])): ?><span class="error"><?= e($errors['start_time']) ?></span><?php endif; ?>
            </div>
            <div class="field full">
                <label for="description">Description <span class="req">*</span></label>
                <textarea class="input" id="description" name="description" rows="8" required><?= e($data['description']) ?></textarea>
                <span class="hint">Blank lines separate paragraphs on the public page.</span>
                <?php if (isset($errors['description'])): ?><span class="error"><?= e($errors['description']) ?></span><?php endif; ?>
            </div>
            <div class="field full">
                <label class="field-check">
                    <input type="checkbox" name="is_published" value="1" <?= checked($isPublished) ?>>
                    <span>
                        <strong>Publish this event</strong><br>
                        <span class="hint">Uncheck to keep it hidden from the public pages.</span>
                    </span>
                </label>
            </div>
            <div class="field full">
                <label class="field-check">
                    <input type="checkbox" name="rsvp_enabled" value="1" <?= checked($rsvpEnabled) ?>>
                    <span>
                        <strong>Let alumni respond Going / Not going</strong><br>
                        <span class="hint">Turn off for events that do not need a headcount. Responses are kept and shown again if you turn this back on.</span>
                    </span>
                </label>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-head">
            <h2>Event photo</h2>
            <p>Optional. JPG or PNG, up to 2 MB. A wide photo works best on the event cards.</p>
        </div>
        <div class="upload-box">
            <span class="avatar avatar-gold event-preview" data-event-preview>
                <?php if (!empty($event['image_path'])): ?>
                    <img src="<?= e(asset_url($event['image_path'])) ?>" alt="">
                <?php else: ?>
                    ACC
                <?php endif; ?>
            </span>
            <div class="upload-meta">
                <strong>Upload a photo</strong>
                <span>Leave empty to keep the current photo.</span>
                <input type="file" id="image" name="image" accept="image/jpeg,image/png" data-preview="[data-event-preview]">
                <?php if (!empty($event['image_path'])): ?>
                    <label class="field-check" style="margin-top:.4rem;">
                        <input type="checkbox" name="remove_image" value="1">
                        <span>Remove the current photo</span>
                    </label>
                <?php endif; ?>
            </div>
        </div>
        <?php if (isset($errors['image'])): ?><span class="error"><?= e($errors['image']) ?></span><?php endif; ?>
    </div>

    <div class="form-actions split">
        <a class="btn btn-ghost" href="<?= e(app_url('admin/events.php')) ?>">Cancel</a>
        <button class="btn btn-primary" type="submit"><?= $event ? 'Save changes' : 'Create event' ?></button>
    </div>
</form>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
