<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$id = is_post() ? post_int('id') : query_int('id');
$announcement = $id > 0 ? db_one('SELECT * FROM announcements WHERE id = ?', [$id]) : null;

if ($id > 0 && $announcement === null) {
    flash('error', 'That announcement could not be found.');
    redirect('admin/announcements.php');
}

$categories = [
    'General'            => 'General announcement',
    'Alumni Achievement' => 'Alumni achievement',
    'Event Notice'       => 'Event notice',
];

$errors = [];
$title = $announcement['title'] ?? '';
$body = $announcement['body'] ?? '';
$category = $announcement['category'] ?? 'General';
$imagePath = $announcement['image_path'] ?? null;
$isPublished = $announcement ? (bool) $announcement['is_published'] : true;

if (is_post()) {
    verify_csrf();
    $title = post('title');
    $body = post('body');
    $category = post('category');
    $isPublished = !empty($_POST['is_published']);

    if ($title === '') {
        $errors['title'] = 'Please enter a title.';
    } elseif (mb_strlen($title) > 200) {
        $errors['title'] = 'The title must be 200 characters or fewer.';
    }
    if ($body === '') {
        $errors['body'] = 'Please write the announcement.';
    }
    if (!isset($categories[$category])) {
        $errors['category'] = 'Please choose an announcement type.';
    }

    $uploadedImage = null;
    if ($errors === [] && !empty($_FILES['image']['name'])) {
        try {
            $filename = upload_image($_FILES['image'], UPLOAD_DIR . '/announcements');
            $uploadedImage = 'uploads/announcements/' . $filename;
            $imagePath = $uploadedImage;
        } catch (RuntimeException $exception) {
            $errors['image'] = $exception->getMessage();
        }
    } elseif (!empty($_POST['remove_image'])) {
        $imagePath = null;
    }

    if ($errors === []) {
        if ($announcement !== null) {
            db_run(
                'UPDATE announcements SET title = ?, body = ?, category = ?, image_path = ?, is_published = ? WHERE id = ?',
                [$title, $body, $category, $imagePath, $isPublished ? 1 : 0, $id]
            );
            log_activity((int) $admin['id'], 'Updated announcement: ' . $title);
            flash('success', 'The announcement was updated.');
        } else {
            db_run(
                'INSERT INTO announcements (title, body, category, image_path, is_published, admin_id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
                [$title, $body, $category, $imagePath, $isPublished ? 1 : 0, (int) $admin['id']]
            );
            $id = (int) db()->lastInsertId();
            log_activity((int) $admin['id'], 'Posted announcement: ' . $title);
            flash('success', 'The announcement was posted.');
        }

        if ($uploadedImage !== null) {
            remove_upload($announcement['image_path'] ?? null);
        } elseif ($imagePath === null && !empty($announcement['image_path'])) {
            remove_upload($announcement['image_path']);
        }

        redirect('admin/announcements.php');
    }
}

$pageTitle = $announcement ? 'Edit Announcement' : 'New Announcement';
$activeNav = 'announcements';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2><?= $announcement ? 'Edit announcement' : 'Write an announcement' ?></h2>
        <p>Published announcements appear on the home page and the announcements page.</p>
    </div>
</div>

<form class="form-card" method="post" action="<?= e(app_url('admin/announcement-form.php' . ($id > 0 ? '?id=' . $id : ''))) ?>" enctype="multipart/form-data" novalidate style="max-width: 900px;">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">

    <div class="form-section">
        <div class="form-section-head">
            <h2>Announcement details</h2>
            <p><?= $announcement ? 'Last posted ' . e(format_datetime($announcement['created_at'])) . '.' : 'Keep the title short and put the full message in the body.' ?></p>
        </div>

        <div class="form-grid">
            <div class="field full">
                <label for="title">Title <span class="req">*</span></label>
                <input class="input <?= isset($errors['title']) ? 'has-error' : '' ?>" type="text" id="title" name="title" value="<?= e($title) ?>" maxlength="200" required autofocus>
                <?php if (isset($errors['title'])): ?><span class="error"><?= e($errors['title']) ?></span><?php endif; ?>
            </div>
            <div class="field full">
                <label for="category">Announcement type <span class="req">*</span></label>
                <select class="input <?= isset($errors['category']) ? 'has-error' : '' ?>" id="category" name="category" required>
                    <?php foreach ($categories as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= selected($value, $category) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="hint">Choose “Alumni achievement” to celebrate a graduate’s latest award, promotion or success. It gets its own badge on the public pages.</span>
                <?php if (isset($errors['category'])): ?><span class="error"><?= e($errors['category']) ?></span><?php endif; ?>
            </div>
            <div class="field full">
                <label for="body">Announcement <span class="req">*</span></label>
                <textarea class="input" id="body" name="body" rows="12" required><?= e($body) ?></textarea>
                <span class="hint">Blank lines separate paragraphs on the public page.</span>
                <?php if (isset($errors['body'])): ?><span class="error"><?= e($errors['body']) ?></span><?php endif; ?>
            </div>
            <div class="field full">
                <label class="field-check">
                    <input type="checkbox" name="is_published" value="1" <?= checked($isPublished) ?>>
                    <span>
                        <strong>Publish this announcement</strong><br>
                        <span class="hint">Uncheck to save it as a draft that only the admin panel can see.</span>
                    </span>
                </label>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-head">
            <h2>Announcement photo</h2>
            <p>Optional. JPG or PNG, up to 2 MB. Use a photo of the alumnus or the moment being announced.</p>
        </div>
        <div class="upload-box">
            <span class="avatar avatar-gold announcement-preview" data-announcement-preview>
                <?php if (!empty($imagePath)): ?>
                    <img src="<?= e(asset_url($imagePath)) ?>" alt="">
                <?php else: ?>
                    ACC
                <?php endif; ?>
            </span>
            <div class="upload-meta">
                <strong>Upload a photo</strong>
                <span>Leave empty to keep the current photo.</span>
                <input type="file" id="image" name="image" accept="image/jpeg,image/png" data-preview="[data-announcement-preview]">
                <?php if (!empty($imagePath)): ?>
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
        <a class="btn btn-ghost" href="<?= e(app_url('admin/announcements.php')) ?>">Cancel</a>
        <button class="btn btn-primary" type="submit"><?= $announcement ? 'Save changes' : 'Post announcement' ?></button>
    </div>
</form>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
