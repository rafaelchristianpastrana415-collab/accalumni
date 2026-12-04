<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$errors = [];
$create = ['full_name' => '', 'username' => '', 'email' => ''];
$changeId = query_int('change', 0);

if (is_post()) {
    verify_csrf();
    $action = post('action', '');

    if ($action === 'create') {
        $create = [
            'full_name' => trim(post('full_name')),
            'username'  => trim(post('username')),
            'email'     => strtolower(trim(post('email'))),
        ];
        $password = (string) post('password');
        $confirm = (string) post('password_confirm');

        if ($create['full_name'] === '') {
            $errors['full_name'] = 'Full name is required.';
        } elseif (mb_strlen($create['full_name']) > 100) {
            $errors['full_name'] = 'Full name is too long.';
        }

        if ($create['username'] === '') {
            $errors['username'] = 'Username is required.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $create['username'])) {
            $errors['username'] = 'Use 3-50 letters, numbers, dots, dashes or underscores.';
        } elseif (db_one('SELECT id FROM admins WHERE username = ?', [$create['username']])) {
            $errors['username'] = 'That username is already taken.';
        }

        if ($create['email'] !== '' && !filter_var($create['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        } elseif ($create['email'] !== '' && db_one('SELECT id FROM admins WHERE email = ?', [$create['email']])) {
            $errors['email'] = 'That email is already used by another administrator.';
        }

        if (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        } elseif (strlen($password) > 72) {
            $errors['password'] = 'Password must not be longer than 72 characters.';
        } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors['password'] = 'Password must contain at least one letter and one number.';
        }
        if ($confirm !== $password) {
            $errors['password_confirm'] = 'The two passwords do not match.';
        }

        if ($errors === []) {
            db_run(
                'INSERT INTO admins (username, full_name, email, password_hash, is_active) VALUES (?, ?, ?, ?, 1)',
                [
                    $create['username'],
                    $create['full_name'],
                    $create['email'] !== '' ? $create['email'] : null,
                    password_hash($password, PASSWORD_DEFAULT),
                ]
            );
            log_activity((int) $admin['id'], 'Created administrator account ' . $create['username']);
            flash('success', 'Administrator account created for ' . $create['full_name'] . '.');
            redirect('admin/admins.php');
        }
    } elseif ($action === 'password') {
        $changeId = post_int('id');
        $target = db_one('SELECT * FROM admins WHERE id = ?', [$changeId]);
        $newPassword = (string) post('new_password');
        $confirm = (string) post('new_password_confirm');

        if ($target === null) {
            $errors['pw_general'] = 'That administrator account no longer exists.';
            $changeId = 0;
        } else {
            if (strlen($newPassword) < 8) {
                $errors['pw_password'] = 'Password must be at least 8 characters.';
            } elseif (strlen($newPassword) > 72) {
                $errors['pw_password'] = 'Password must not be longer than 72 characters.';
            } elseif (!preg_match('/[A-Za-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword)) {
                $errors['pw_password'] = 'Password must contain at least one letter and one number.';
            }
            if ($confirm !== $newPassword) {
                $errors['pw_confirm'] = 'The two passwords do not match.';
            }

            if ($errors === []) {
                db_run(
                    'UPDATE admins SET password_hash = ? WHERE id = ?',
                    [password_hash($newPassword, PASSWORD_DEFAULT), $changeId]
                );
                log_activity((int) $admin['id'], 'Changed the password of administrator ' . $target['username']);
                if ($changeId === (int) $admin['id']) {
                    session_regenerate_id(true);
                }
                flash('success', 'Password updated for ' . $target['full_name'] . '.');
                redirect('admin/admins.php');
            }
        }
    }
}

$admins = db_all('SELECT * FROM admins ORDER BY is_active DESC, full_name ASC');
$changeAdmin = $changeId > 0 ? db_one('SELECT * FROM admins WHERE id = ?', [$changeId]) : null;
if ($changeAdmin === null) {
    $changeId = 0;
}

$pageTitle = 'Administrators';
$activeNav = 'admins';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>Administrators</h2>
        <p>Accounts that can sign in to this admin panel.</p>
    </div>
</div>

<?php if (isset($errors['pw_general'])): ?>
    <div class="alert alert-error mb-2"><span><?= e($errors['pw_general']) ?></span></div>
<?php endif; ?>

<div class="admin-grid">
    <div class="form-card">
        <div class="admin-section-head" style="padding: 1.4rem 1.5rem 0; margin-bottom: .8rem;">
            <div>
                <h2>Office accounts</h2>
                <p><?= count($admins) ?> administrator<?= count($admins) === 1 ? '' : 's' ?></p>
            </div>
        </div>
        <div class="table-wrap" style="border:0; box-shadow:none;">
            <table class="table table-stack table-admins">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($admins as $row): ?>
                        <tr>
                            <td>
                                <div class="person-cell">
                                    <span class="avatar avatar-sm avatar-brand">
                                        <?php if (!empty($row['avatar_path'])): ?>
                                            <img src="<?= e(asset_url($row['avatar_path'])) ?>" alt="">
                                        <?php else: ?>
                                            <?= e(strtoupper(mb_substr($row['full_name'], 0, 1))) ?>
                                        <?php endif; ?>
                                    </span>
                                    <div>
                                        <div class="person-name">
                                            <?= e($row['full_name']) ?>
                                            <?php if ((int) $row['id'] === (int) $admin['id']): ?>
                                                <span class="badge badge-muted">You</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="person-sub"><?= e($row['username']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= e($row['email'] ?: '—') ?></td>
                            <td>
                                <span class="badge <?= (int) $row['is_active'] === 1 ? 'badge-green' : 'badge-muted' ?>">
                                    <?= (int) $row['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td><?= e(format_date($row['created_at'])) ?></td>
                            <td>
                                <div class="table-actions">
                                    <a class="btn btn-outline btn-sm" href="<?= e(app_url('admin/admins.php?change=' . (int) $row['id'])) ?>">Change password</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div>
        <?php if ($changeAdmin): ?>
            <form class="form-card" method="post" action="<?= e(app_url('admin/admins.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="password">
                <input type="hidden" name="id" value="<?= (int) $changeAdmin['id'] ?>">

                <div class="form-section" style="padding: 1.4rem 1.5rem;">
                    <div class="form-section-head">
                        <h2>Change password</h2>
                        <p><?= e($changeAdmin['full_name']) ?> &middot; <?= e($changeAdmin['username']) ?></p>
                    </div>

                    <div class="form-grid" style="grid-template-columns: 1fr;">
                        <div class="field">
                            <label for="new_password">New password</label>
                            <div class="password-wrap">
                                <input class="input <?= isset($errors['pw_password']) ? 'has-error' : '' ?>" type="password" id="new_password" name="new_password" minlength="8" required autocomplete="new-password">
                                <button type="button" class="password-toggle" data-toggle-password="new_password" aria-label="Show password">Show</button>
                            </div>
                            <?php if (isset($errors['pw_password'])): ?><span class="error"><?= e($errors['pw_password']) ?></span><?php endif; ?>
                            <span class="hint">At least 8 characters, including a letter and a number.</span>
                        </div>
                        <div class="field">
                            <label for="new_password_confirm">Confirm new password</label>
                            <div class="password-wrap">
                                <input class="input <?= isset($errors['pw_confirm']) ? 'has-error' : '' ?>" type="password" id="new_password_confirm" name="new_password_confirm" minlength="8" required autocomplete="new-password">
                                <button type="button" class="password-toggle" data-toggle-password="new_password_confirm" aria-label="Show password">Show</button>
                            </div>
                            <?php if (isset($errors['pw_confirm'])): ?><span class="error"><?= e($errors['pw_confirm']) ?></span><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="form-actions split">
                    <a class="btn btn-ghost" href="<?= e(app_url('admin/admins.php')) ?>">Cancel</a>
                    <button class="btn btn-primary" type="submit">Update password</button>
                </div>
            </form>
        <?php else: ?>
            <form class="form-card" method="post" action="<?= e(app_url('admin/admins.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">

                <div class="form-section" style="padding: 1.4rem 1.5rem;">
                    <div class="form-section-head">
                        <h2>Add administrator</h2>
                        <p>New accounts can sign in immediately.</p>
                    </div>

                    <?php if ($errors !== [] && post('action', '') === 'create'): ?>
                        <div class="alert alert-error mb-2"><span>Please correct the highlighted fields.</span></div>
                    <?php endif; ?>

                    <div class="form-grid" style="grid-template-columns: 1fr;">
                        <div class="field">
                            <label for="full_name">Full name</label>
                            <input class="input <?= isset($errors['full_name']) ? 'has-error' : '' ?>" type="text" id="full_name" name="full_name" value="<?= e($create['full_name']) ?>" required autocomplete="name">
                            <?php if (isset($errors['full_name'])): ?><span class="error"><?= e($errors['full_name']) ?></span><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="username">Username</label>
                            <input class="input <?= isset($errors['username']) ? 'has-error' : '' ?>" type="text" id="username" name="username" value="<?= e($create['username']) ?>" required autocomplete="off">
                            <?php if (isset($errors['username'])): ?><span class="error"><?= e($errors['username']) ?></span><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="email">Email <span class="small muted">(optional)</span></label>
                            <input class="input <?= isset($errors['email']) ? 'has-error' : '' ?>" type="email" id="email" name="email" value="<?= e($create['email']) ?>" autocomplete="email">
                            <?php if (isset($errors['email'])): ?><span class="error"><?= e($errors['email']) ?></span><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="password">Password</label>
                            <div class="password-wrap">
                                <input class="input <?= isset($errors['password']) ? 'has-error' : '' ?>" type="password" id="password" name="password" minlength="8" required autocomplete="new-password">
                                <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Show password">Show</button>
                            </div>
                            <?php if (isset($errors['password'])): ?><span class="error"><?= e($errors['password']) ?></span><?php endif; ?>
                            <span class="hint">At least 8 characters, including a letter and a number.</span>
                        </div>
                        <div class="field">
                            <label for="password_confirm">Confirm password</label>
                            <div class="password-wrap">
                                <input class="input <?= isset($errors['password_confirm']) ? 'has-error' : '' ?>" type="password" id="password_confirm" name="password_confirm" minlength="8" required autocomplete="new-password">
                                <button type="button" class="password-toggle" data-toggle-password="password_confirm" aria-label="Show password">Show</button>
                            </div>
                            <?php if (isset($errors['password_confirm'])): ?><span class="error"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <button class="btn btn-primary" type="submit">Create administrator</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
