<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$account = require_alumni();
$email = $account['email'];
$personal = db_one(
    "SELECT * FROM alumni WHERE email = ?
     ORDER BY FIELD(education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate'), year_graduated
     LIMIT 1",
    [$email]
);
if ($personal === null) {
    flash('info', 'Please add an education level first.');
    redirect('alumni/add-level.php');
}

$errors = [];
if (is_post()) {
    verify_csrf();
    $currentPicture = (string) ($personal['profile_picture'] ?? '');
    $newPicture = $currentPicture !== '' ? $currentPicture : null;
    $pictureChanged = false;

    if (!empty($_FILES['profile_picture']['name'])) {
        try {
            $filename = upload_image($_FILES['profile_picture'], UPLOAD_DIR . '/profile');
            $newPicture = 'uploads/profile/' . $filename;
            $pictureChanged = true;
        } catch (RuntimeException $exception) {
            $errors['profile_picture'] = $exception->getMessage();
        }
    } elseif (post('remove_picture') === '1') {
        $newPicture = null;
        $pictureChanged = true;
    }

    if ($errors === []) {
        db_run('UPDATE alumni SET profile_picture = ? WHERE email = ?', [$newPicture, $email]);
        if ($pictureChanged && $currentPicture !== '' && $currentPicture !== $newPicture) {
            remove_upload($currentPicture);
        }
        flash('success', 'Your profile picture was updated.');
        redirect('alumni/index.php');
    }
}

$pageTitle = 'Change Profile Picture';
$activeNav = 'records';
require __DIR__ . '/../../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span>
            <a href="<?= e(app_url('alumni/index.php')) ?>">My Records</a><span>/</span>
            <span>Change profile picture</span>
        </nav>
        <h1>Change profile picture</h1>
        <p>This picture appears at the top of your alumni profile.</p>
    </div>
</section>

<section class="page-section">
    <div class="container" style="max-width: 720px;">
        <form class="form-card" method="post" action="<?= e(app_url('alumni/picture.php')) ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>

            <div class="form-section">
                <div class="form-section-head">
                    <h2>Profile picture</h2>
                    <p>JPG or PNG, up to 2 MB.</p>
                </div>
                <div class="upload-box">
                    <span class="avatar avatar-lg avatar-brand" data-picture-preview>
                        <?php if (!empty($personal['profile_picture'])): ?>
                            <img src="<?= e(asset_url($personal['profile_picture'])) ?>" alt="">
                        <?php else: ?>
                            <?= e(initials($personal)) ?>
                        <?php endif; ?>
                    </span>
                    <div class="upload-meta">
                        <strong>Choose a picture</strong>
                        <span>Leave empty to keep your current picture.</span>
                        <input type="file" id="profile_picture" name="profile_picture" accept="image/jpeg,image/png" data-preview="[data-picture-preview]">
                        <?php if (!empty($personal['profile_picture'])): ?>
                            <label class="field-check mt-1">
                                <input type="checkbox" name="remove_picture" value="1">
                                <span>Remove the current picture</span>
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (isset($errors['profile_picture'])): ?><span class="error"><?= e($errors['profile_picture']) ?></span><?php endif; ?>
            </div>

            <div class="form-actions split">
                <a class="btn btn-ghost" href="<?= e(app_url('alumni/index.php')) ?>">Cancel</a>
                <button class="btn btn-primary" type="submit">Save picture</button>
            </div>
        </form>
    </div>
</section>

<?php require __DIR__ . '/../../app/views/public-footer.php'; ?>
