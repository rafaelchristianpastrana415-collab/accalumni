<?php
require_once __DIR__ . '/../app/bootstrap.php';

$token = trim((string) ($_POST['token'] ?? query('token')));
$claim = claim_find_by_token($token);
$errors = [];

if (current_account() !== null && !is_post()) {
    flash('info', 'You are already logged in to an alumni account.');
    redirect('alumni/index.php');
}

if (is_post() && $claim !== null) {
    verify_csrf();

    $throttleKey = 'claim_access_' . sha1(strtolower((string) $claim['email']));
    if (too_many_attempts($throttleKey, 8, 900)) {
        $errors['general'] = 'Too many attempts. Please wait 15 minutes and try again.';
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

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
            try {
                $accountId = claim_complete($claim, $password);
                $account = db_one('SELECT * FROM alumni_accounts WHERE id = ?', [$accountId]);
                if ($account === null) {
                    throw new RuntimeException('Your account was created but could not be loaded. Please log in.');
                }

                clear_attempts($throttleKey);
                login_account($account);
                flash('success', 'Your alumni profile is now linked to your account. Welcome back to ACC.');
                redirect('alumni/index.php');
            } catch (RuntimeException $exception) {
                $errors['general'] = $exception->getMessage();
            } catch (PDOException $exception) {
                $errors['general'] = $exception->getCode() === '23000'
                    ? 'This record has already been claimed by another account. Please log in or contact the alumni office.'
                    : (APP_DEBUG
                        ? 'Your account could not be saved: ' . $exception->getMessage()
                        : 'Your account could not be saved right now. Please try again.');
            }
        } else {
            record_attempt($throttleKey);
        }
    }

    if ($errors !== []) {
        $claim = claim_find_by_token($token);
    }
}

$pageTitle = 'Activate Claimed Profile';
$activeNav = 'claim';
require __DIR__ . '/../app/views/public-header.php';
?>

<div class="auth-wrap">
    <div class="container">
        <div class="auth-shell">
            <aside class="auth-aside">
                <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="">
                <span class="eyebrow" style="color: var(--gold-light);">Claim approved</span>
                <h2>Set your password and step back into ACC.</h2>
                <p>The Office of Student Affairs has verified your identity. This secure link is your final step to open the alumni portal.</p>
                <ul>
                    <li>The link works only once</li>
                    <li>It expires 7 days after approval</li>
                    <li>Your alumni record is linked automatically</li>
                </ul>
            </aside>

            <div class="auth-form">
                <?php if ($claim === null): ?>
                    <h1>This link is not valid</h1>
                    <p class="auth-sub">It may have already been used, expired, or been replaced by a newer link.</p>
                    <div class="alert alert-warning mt-2">
                        <span>If you still need access, contact the alumni office so they can resend your access link.</span>
                    </div>
                    <div class="auth-links" style="margin-top:1rem;">
                        <a href="<?= e(app_url('claim.php')) ?>">Claim your profile</a>
                        <a href="<?= e(app_url('login.php')) ?>">Go to log in</a>
                    </div>
                <?php else: ?>
                    <h1>Set your password</h1>
                    <p class="auth-sub">
                        Claim for <strong><?= e(trim(capitalize_name((string) $claim['first_name']) . ' ' . capitalize_name((string) $claim['last_name']))) ?></strong>
                        (<?= e(masked_email((string) $claim['email'])) ?>).
                    </p>

                    <?php if (isset($errors['general'])): ?>
                        <div class="alert alert-error mb-2"><span><?= e($errors['general']) ?></span></div>
                    <?php endif; ?>

                    <div class="alert alert-info mb-2">
                        <span>This link expires <?= e(format_datetime($claim['token_expires_at'])) ?> and can be used once.</span>
                    </div>

                    <form method="post" action="<?= e(app_url('claim-access.php')) ?>" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="token" value="<?= e($token) ?>">

                        <div class="field">
                            <label for="password">Password</label>
                            <div class="password-wrap">
                                <input class="input <?= isset($errors['password']) ? 'has-error' : '' ?>" type="password" id="password" name="password" minlength="8" required autocomplete="new-password" autofocus>
                                <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Show password">Show</button>
                            </div>
                            <span class="hint">At least 8 characters, with a letter and a number.</span>
                            <?php if (isset($errors['password'])): ?><span class="error"><?= e($errors['password']) ?></span><?php endif; ?>
                        </div>

                        <div class="field mt-2">
                            <label for="password_confirm">Confirm password</label>
                            <div class="password-wrap">
                                <input class="input <?= isset($errors['password_confirm']) ? 'has-error' : '' ?>" type="password" id="password_confirm" name="password_confirm" minlength="8" required autocomplete="new-password">
                                <button type="button" class="password-toggle" data-toggle-password="password_confirm" aria-label="Show password">Show</button>
                            </div>
                            <?php if (isset($errors['password_confirm'])): ?><span class="error"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
                        </div>

                        <button class="btn btn-primary btn-block mt-2" type="submit">Activate my alumni account</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
