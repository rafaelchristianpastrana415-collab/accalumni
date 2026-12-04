<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();
$myId = (int) $admin['id'];

$errors = [];
$form = [
    'full_name' => (string) $admin['full_name'],
    'username'  => (string) $admin['username'],
    'email'     => (string) ($admin['email'] ?? ''),
];
$avatarPath = $admin['avatar_path'] ?? null;

if (is_post()) {
    verify_csrf();
    $oldAvatar = $admin['avatar_path'] ?? null;
    $uploadedImage = null;
    $removedAvatar = false;

    $form = [
        'full_name' => post('full_name'),
        'username'  => post('username'),
        'email'     => strtolower(post('email')),
    ];

    if ($form['full_name'] === '') {
        $errors['full_name'] = 'Full name is required.';
    } elseif (mb_strlen($form['full_name']) > 100) {
        $errors['full_name'] = 'Full name is too long.';
    }

    if ($form['username'] === '') {
        $errors['username'] = 'Username is required.';
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $form['username'])) {
        $errors['username'] = 'Use 3-50 letters, numbers, dots, dashes or underscores.';
    } elseif (db_one('SELECT id FROM admins WHERE username = ? AND id <> ?', [$form['username'], $myId])) {
        $errors['username'] = 'That username is already taken.';
    }

    if ($form['email'] !== '') {
        if (mb_strlen($form['email']) > 150) {
            $errors['email'] = 'Email address is too long.';
        } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        } elseif (db_one('SELECT id FROM admins WHERE email = ? AND id <> ?', [$form['email'], $myId])) {
            $errors['email'] = 'That email is already used by another administrator.';
        }
    }

    if ($errors === []) {
        if (!empty($_FILES['avatar']['name'])) {
            try {
                $filename = upload_image($_FILES['avatar'], UPLOAD_DIR . '/admins');
                $uploadedImage = 'uploads/admins/' . $filename;
                $avatarPath = $uploadedImage;
            } catch (RuntimeException $exception) {
                $errors['avatar'] = $exception->getMessage();
            }
        } elseif (!empty($_POST['remove_avatar'])) {
            $avatarPath = null;
            $removedAvatar = $oldAvatar !== null;
        }
    }

    if ($errors === []) {
        db_run(
            'UPDATE admins SET full_name = ?, username = ?, email = ?, avatar_path = ? WHERE id = ?',
            [
                $form['full_name'],
                $form['username'],
                $form['email'] !== '' ? $form['email'] : null,
                $avatarPath,
                $myId,
            ]
        );
        if ($oldAvatar !== null && $oldAvatar !== $avatarPath) {
            remove_upload($oldAvatar);
        }

        $usernameChanged = $form['username'] !== (string) $admin['username'];
        $accountChanged = $form['full_name'] !== (string) $admin['full_name']
            || $usernameChanged
            || $form['email'] !== (string) ($admin['email'] ?? '');
        $pictureChanged = $oldAvatar !== $avatarPath;

        $notices = [];
        if ($accountChanged) {
            $notices[] = 'Your account details were updated.'
                . ($usernameChanged ? ' Use your new username the next time you sign in.' : '');
        }
        if ($uploadedImage !== null) {
            $notices[] = 'Your profile picture was updated.';
        } elseif ($pictureChanged) {
            $notices[] = 'Your profile picture was removed.';
        }

        if ($accountChanged || $pictureChanged) {
            $parts = [];
            if ($accountChanged) {
                $parts[] = 'account details';
            }
            if ($uploadedImage !== null) {
                $parts[] = 'profile picture';
            } elseif ($pictureChanged) {
                $parts[] = 'removed profile picture';
            }
            log_activity($myId, 'Updated own ' . implode(' and ', $parts));
        }

        flash('success', $notices === [] ? 'Your profile was saved.' : implode(' ', $notices));
        redirect('admin/profile.php');
    }
}

$pageTitle = 'My Profile';
$activeNav = 'profile';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>My profile</h2>
        <p>Manage the account details and profile picture shown across the admin panel.</p>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="alert alert-error mb-2"><span>Please correct the highlighted fields.</span></div>
<?php endif; ?>

<form class="form-card" method="post" action="<?= e(app_url('admin/profile.php')) ?>" enctype="multipart/form-data" novalidate style="max-width: 900px;">
    <?= csrf_field() ?>

    <div class="form-section">
        <div class="form-section-head">
            <h2>Account details</h2>
            <p>Your full name appears in the admin header. Your username and email identify your account.</p>
        </div>
        <div class="form-grid">
            <div class="field">
                <label for="full_name">Full name</label>
                <input class="input <?= isset($errors['full_name']) ? 'has-error' : '' ?>" type="text" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" required maxlength="100" autocomplete="name">
                <?php if (isset($errors['full_name'])): ?><span class="error"><?= e($errors['full_name']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="username">Username</label>
                <input class="input <?= isset($errors['username']) ? 'has-error' : '' ?>" type="text" id="username" name="username" value="<?= e($form['username']) ?>" required minlength="3" maxlength="50" autocomplete="username">
                <?php if (isset($errors['username'])): ?><span class="error"><?= e($errors['username']) ?></span><?php endif; ?>
                <span class="hint">3–50 letters, numbers, dots, dashes or underscores. You sign in with this.</span>
            </div>
            <div class="field">
                <label for="email">Email <span class="small muted">(optional)</span></label>
                <input class="input <?= isset($errors['email']) ? 'has-error' : '' ?>" type="email" id="email" name="email" value="<?= e($form['email']) ?>" maxlength="150" autocomplete="email">
                <?php if (isset($errors['email'])): ?><span class="error"><?= e($errors['email']) ?></span><?php endif; ?>
                <span class="hint">Used for account contact, such as password help.</span>
            </div>
            <div class="field">
                <label>Administrator since</label>
                <input class="input" type="text" value="<?= e(format_date($admin['created_at'])) ?>" disabled>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-head">
            <h2>Profile picture</h2>
            <p>Optional. JPG or PNG, up to 2 MB. A square photo works best.</p>
        </div>
        <div class="upload-box">
            <span class="avatar avatar-brand admin-preview" data-admin-preview>
                <?php if (!empty($avatarPath)): ?>
                    <img src="<?= e(asset_url($avatarPath)) ?>" alt="">
                <?php else: ?>
                    <?= e(strtoupper(mb_substr($form['full_name'] !== '' ? $form['full_name'] : $admin['full_name'], 0, 1))) ?>
                <?php endif; ?>
            </span>
            <div class="upload-meta">
                <strong>Upload a picture</strong>
                <span>Leave empty to keep the current picture.</span>
                <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png" data-preview="[data-admin-preview]">
                <?php if (!empty($avatarPath)): ?>
                    <label class="field-check" style="margin-top:.4rem;">
                        <input type="checkbox" name="remove_avatar" value="1">
                        <span>Remove the current picture</span>
                    </label>
                <?php endif; ?>
            </div>
        </div>
        <?php if (isset($errors['avatar'])): ?><span class="error"><?= e($errors['avatar']) ?></span><?php endif; ?>
    </div>

    <div class="form-actions split">
        <a class="btn btn-ghost" href="<?= e(app_url('admin/index.php')) ?>">Back to dashboard</a>
        <button class="btn btn-primary" type="submit">Save changes</button>
    </div>
</form>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
