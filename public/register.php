<?php
require_once __DIR__ . '/../app/bootstrap.php';

if (current_account() !== null) {
    redirect('alumni/index.php');
}

$errors = [];
$data = record_input_from_post();
if (!is_post() && $data['contact_country'] === '') {
    $data['contact_country'] = 'PH';
}
$maxYear = (int) date('Y') + 1;
$password = (string) ($_POST['password'] ?? '');
$confirm = (string) ($_POST['password_confirm'] ?? '');
$tempPicture = pending_form_picture('register');

if (is_post()) {
    verify_csrf();

    if (too_many_attempts('register', 8, 900)) {
        $errors['general'] = 'Too many registration attempts. Please wait a few minutes and try again.';
    } else {
        $errors += validate_record($data, true, false);
        if ($data['contact_country'] === '') {
            $errors['contact_country'] = 'Please choose your country code.';
        }

        if ($data['email'] === '') {
            $errors['email'] = 'Email address is required.';
        } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($data['email']) > 150) {
            $errors['email'] = 'Please enter a valid email address.';
        } elseif (db_value('SELECT COUNT(*) FROM alumni_accounts WHERE email = ?', [$data['email']], 0) > 0) {
            $errors['email'] = 'An account with this email already exists. Please log in or reset your password.';
            $errors['email_help'] = true;
        } elseif (alias_account_email($data['email']) !== null) {
            $errors['email'] = 'An account with this email already exists. Please log in or reset your password.';
            $errors['email_help'] = true;
        } elseif ($data['school_id'] !== '' && ($conflict = school_id_conflict($data['school_id'], $data['education_level'])) !== null
            && strcasecmp($conflict['email'], $data['email']) !== 0) {
            $errors['school_id'] = 'This School ID is already on file for that education level under another email address. Please contact the alumni office if this is your record.';
        } elseif (($identity = claimed_identity_conflict($data)) !== null) {
            if (!empty($identity['has_account'])) {
                $errors['email'] = 'An account for this alumnus already exists under another email address. Please log in or reset your password.';
                $errors['email_help'] = true;
            } else {
                $errors['email'] = 'An alumni record with this name and birth date already exists under another email address. Use "Claim your existing profile" instead so the office can verify it, rather than creating a duplicate.';
            }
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

        if (post('terms') !== '1') {
            $errors['terms'] = 'Please confirm that the information you entered is true and correct.';
        }

        if (!empty($_FILES['profile_picture']['name'])) {
            try {
                $tempPicture = store_pending_form_picture('register', $_FILES['profile_picture']);
            } catch (RuntimeException $exception) {
                $errors['profile_picture'] = $exception->getMessage();
            }
        }

        if ($errors === []) {
            $dialCountry = dial_code_country($data['contact_country']);
            if ($dialCountry !== null) {
                $data['contact_number'] = '+' . $dialCountry['phone_code'] . ' '
                    . preg_replace('/\D/', '', $data['contact_number']);
            }
            $payload = $data;
            $payload['password_hash'] = password_hash($password, PASSWORD_DEFAULT);

            $code = otp_store($data['email'], 'registration', $payload, $tempPicture);
            clear_pending_form_picture('register');

            $sent = send_verification_email(
                $data['email'],
                $code,
                trim($data['first_name'] . ' ' . $data['last_name']),
                'registration'
            );
            unset($_SESSION['dev_code']);
            if (DEV_SHOW_CODE) {
                $_SESSION['dev_code'] = $code;
            }
            record_attempt('register');

            if ($sent) {
                flash('info', 'A six-digit verification code was sent to ' . $data['email'] . '. It expires in 15 minutes.');
            } else {
                flash('warning', 'The email could not be sent right now. The code was saved to the mail log for the administrator.');
            }
            redirect('verify.php?email=' . urlencode($data['email']));
        }
    }
}

$pageTitle = 'Register';
$activeNav = 'register';
require __DIR__ . '/../app/views/public-header.php';
?>

<div class="auth-wrap">
    <div class="container">
        <div class="auth-shell register-shell">
            <aside class="auth-aside">
                <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="">
                <span class="eyebrow" style="color: var(--gold-light);">Alumni registration</span>
                <h2>Begin with one verified record.</h2>
                <p>Create your alumni account and tell us about the first ACC level you completed. You can add the other levels after your email is confirmed.</p>
                <ul>
                    <li>Six-digit email verification code</li>
                    <li>One account for all ACC levels</li>
                    <li>Editable personal and education details</li>
                    <li>Direct messages to the alumni office</li>
                </ul>
            </aside>

            <div class="auth-form auth-form-wide">
                <h1>Create your alumni account</h1>
                <p class="auth-sub">Fields marked <span class="req">*</span> are required. Your record is saved only after the email code is confirmed.</p>

                <?php if (isset($errors['general'])): ?>
                    <div class="alert alert-error mb-2"><span><?= e($errors['general']) ?></span></div>
                <?php endif; ?>

                <form method="post" action="<?= e(app_url('register.php')) ?>" enctype="multipart/form-data" novalidate>
                    <?= csrf_field() ?>

                    <div class="form-section" style="padding:0 0 1.4rem; border-bottom:1px solid var(--line); margin-bottom:1.4rem;">
                        <div class="form-section-head">
                            <h2>Personal information</h2>
                            <p>This information is shared by all of your ACC records.</p>
                        </div>
                        <div class="form-grid">
                            <div class="field">
                                <label for="first_name">First name <span class="req">*</span></label>
                                <input class="input <?= isset($errors['first_name']) ? 'has-error' : '' ?>" type="text" id="first_name" name="first_name" value="<?= e($data['first_name']) ?>" required autocomplete="given-name">
                                <?php if (isset($errors['first_name'])): ?><span class="error"><?= e($errors['first_name']) ?></span><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="last_name">Last name <span class="req">*</span></label>
                                <input class="input <?= isset($errors['last_name']) ? 'has-error' : '' ?>" type="text" id="last_name" name="last_name" value="<?= e($data['last_name']) ?>" required autocomplete="family-name">
                                <?php if (isset($errors['last_name'])): ?><span class="error"><?= e($errors['last_name']) ?></span><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="middle_name">Middle name <span class="req">*</span></label>
                                <input class="input <?= isset($errors['middle_name']) ? 'has-error' : '' ?>" type="text" id="middle_name" name="middle_name" value="<?= e($data['middle_name']) ?>" required autocomplete="additional-name">
                                <?php if (isset($errors['middle_name'])): ?><span class="error"><?= e($errors['middle_name']) ?></span><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="suffix">Suffix</label>
                                <input class="input" type="text" id="suffix" name="suffix" value="<?= e($data['suffix']) ?>" placeholder="Jr., III, etc.">
                            </div>
                            <div class="field">
                                <label for="gender">Gender <span class="req">*</span></label>
                                <select class="input" id="gender" name="gender" required>
                                    <option value="">Select gender</option>
                                    <?php foreach (gender_options() as $option): ?>
                                        <option value="<?= e($option) ?>" <?= selected($option, $data['gender']) ?>><?= e($option) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['gender'])): ?><span class="error"><?= e($errors['gender']) ?></span><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="civil_status">Civil status</label>
                                <select class="input" id="civil_status" name="civil_status">
                                    <option value="">Prefer not to say</option>
                                    <?php foreach (civil_status_options() as $option): ?>
                                        <option value="<?= e($option) ?>" <?= selected($option, $data['civil_status']) ?>><?= e($option) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="date_of_birth">Date of birth <span class="req">*</span></label>
                                <input class="input <?= isset($errors['date_of_birth']) ? 'has-error' : '' ?>" type="date" id="date_of_birth" name="date_of_birth" value="<?= e($data['date_of_birth']) ?>" max="<?= date('Y-m-d') ?>" required>
                                <?php if (isset($errors['date_of_birth'])): ?><span class="error"><?= e($errors['date_of_birth']) ?></span><?php endif; ?>
                            </div>
                            <?php
                            $phoneData = $data;
                            $phoneErrors = $errors;
                            $phoneFull = true;
                            require BASE_PATH . '/app/views/phone-field.php';
                            ?>
                            <?php
                            $locationData = $data;
                            $locationErrors = $errors;
                            require BASE_PATH . '/app/views/location-selector.php';
                            ?>
                        </div>
                    </div>

                    <div class="form-section" style="padding:0 0 1.4rem; border-bottom:1px solid var(--line); margin-bottom:1.4rem;">
                        <div class="form-section-head">
                            <h2>Education at ACC</h2>
                            <p>Choose the first level you completed. Other levels can be added later.</p>
                        </div>
                        <div class="form-grid">
                            <div class="field">
                                <label for="education_level">Education level <span class="req">*</span></label>
                                <select class="input" id="education_level" name="education_level" required data-education-level>
                                    <option value="">Select level</option>
                                    <?php foreach (education_levels() as $level): ?>
                                        <option value="<?= e($level) ?>" <?= selected($level, $data['education_level']) ?>><?= e($level) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['education_level'])): ?><span class="error"><?= e($errors['education_level']) ?></span><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="school_id">School ID</label>
                                <input class="input <?= isset($errors['school_id']) ? 'has-error' : '' ?>" type="text" id="school_id" name="school_id" value="<?= e($data['school_id']) ?>" maxlength="30" placeholder="Leave empty if unknown">
                                <span class="hint">Optional, especially for old alumni who may not remember it. If provided, one ID can only be claimed by one account per level.</span>
                                <?php if (isset($errors['school_id'])): ?><span class="error"><?= e($errors['school_id'] ?? '') ?></span><?php endif; ?>
                            </div>
                            <div class="field" data-level-field data-levels="Kindergarten|Elementary|High School|Junior High School|Senior High School">
                                <label for="grade_level">Grade / year level <span class="req">*</span></label>
                                <select class="input" id="grade_level" name="grade_level" data-required-when-visible>
                                    <option value="">Select grade / year</option>
                                    <?php foreach (['Kinder 1', 'Kinder 2', 'Grade 6', '1st Year', '2nd Year', '3rd Year', '4th Year', 'Grade 10', 'Grade 12'] as $grade): ?>
                                        <option value="<?= e($grade) ?>" <?= selected($grade, $data['grade_level']) ?>><?= e($grade) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['grade_level'])): ?><span class="error"><?= e($errors['grade_level']) ?></span><?php endif; ?>
                            </div>
                            <div class="field" data-level-field data-levels="Senior High School">
                                <label for="strand">Strand <span class="req">*</span></label>
                                <select class="input" id="strand" name="strand" data-required-when-visible>
                                    <option value="">Select strand</option>
                                    <?php foreach (strand_options() as $strand): ?>
                                        <option value="<?= e($strand) ?>" <?= selected($strand, $data['strand']) ?>><?= e($strand) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['strand'])): ?><span class="error"><?= e($errors['strand']) ?></span><?php endif; ?>
                            </div>
                            <div class="field" data-level-field data-levels="College|Postgraduate">
                                <label for="course">Course / program <span class="req">*</span></label>
                                <select class="input <?= isset($errors['course']) ? 'has-error' : '' ?>" id="course" name="course" data-required-when-visible>
                                    <option value="">Select a course / program</option>
                                    <?php foreach (course_options() as $courseOption): ?>
                                        <option value="<?= e($courseOption) ?>" <?= selected($courseOption, $data['course']) ?>><?= e($courseOption) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['course'])): ?><span class="error"><?= e($errors['course']) ?></span><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="year_graduated">Year graduated <span class="req">*</span></label>
                                <input class="input <?= isset($errors['year_graduated']) ? 'has-error' : '' ?>" type="number" id="year_graduated" name="year_graduated" value="<?= e($data['year_graduated']) ?>" min="1950" max="<?= $maxYear ?>" placeholder="<?= date('Y') ?>" required>
                                <?php if (isset($errors['year_graduated'])): ?><span class="error"><?= e($errors['year_graduated']) ?></span><?php endif; ?>
                            </div>
                            <div class="field" data-level-field data-levels="College">
                                <label for="graduation_period">Graduation period <span class="req">*</span></label>
                                <select class="input" id="graduation_period" name="graduation_period" data-required-when-visible>
                                    <option value="">Select period</option>
                                    <?php foreach (graduation_periods() as $period): ?>
                                        <option value="<?= e($period) ?>" <?= selected($period, $data['graduation_period']) ?>><?= e($period) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['graduation_period'])): ?><span class="error"><?= e($errors['graduation_period']) ?></span><?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="form-section" style="padding:0;">
                        <div class="form-section-head">
                            <h2>Account and photo</h2>
                            <p>You will use this email address to log in and to receive the verification code.</p>
                        </div>
                        <div class="form-grid">
                            <div class="field full">
                                <label for="email">Email address <span class="req">*</span></label>
                                <input class="input <?= isset($errors['email']) ? 'has-error' : '' ?>" type="email" id="email" name="email" value="<?= e($data['email']) ?>" required autocomplete="email" maxlength="150">
                                <?php if (isset($errors['email'])): ?>
                                    <span class="error">
                                        <?= e($errors['email']) ?>
                                        <?php if (!empty($errors['email_help'])): ?>
                                            <a href="<?= e(app_url('login.php?email=' . urlencode($data['email']))) ?>">Log in</a>
                                            &middot;
                                            <a href="<?= e(app_url('forgot-password.php')) ?>">Reset password</a>
                                        <?php endif; ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="password">Password <span class="req">*</span></label>
                                <div class="password-wrap">
                                    <input class="input <?= isset($errors['password']) ? 'has-error' : '' ?>" type="password" id="password" name="password" value="<?= e($password) ?>" minlength="8" required autocomplete="new-password">
                                    <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Show password">Show</button>
                                </div>
                                <span class="hint">At least 8 characters, with a letter and a number.</span>
                                <?php if (isset($errors['password'])): ?><span class="error"><?= e($errors['password']) ?></span><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="password_confirm">Confirm password <span class="req">*</span></label>
                                <div class="password-wrap">
                                    <input class="input <?= isset($errors['password_confirm']) ? 'has-error' : '' ?>" type="password" id="password_confirm" name="password_confirm" value="<?= e($confirm) ?>" minlength="8" required autocomplete="new-password">
                                    <button type="button" class="password-toggle" data-toggle-password="password_confirm" aria-label="Show password">Show</button>
                                </div>
                                <?php if (isset($errors['password_confirm'])): ?><span class="error"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
                            </div>
                            <div class="field full">
                                <label for="profile_picture">Profile picture (optional)</label>
                                <div class="upload-box">
                                    <div class="avatar avatar-lg" data-picture-preview>
                                        <?php if ($tempPicture !== null): ?>
                                            <img src="<?= e(app_url('form-picture.php?form=register')) ?>" alt="Selected profile picture">
                                        <?php else: ?>
                                            Photo
                                        <?php endif; ?>
                                    </div>
                                    <div class="upload-meta">
                                        <strong>Upload a clear photo of yourself</strong>
                                        <span>JPG or PNG, up to 2 MB. You can change it anytime from your profile.</span>
                                        <?php if ($tempPicture !== null): ?>
                                            <span>Your picture was kept. Choose another file only if you want to replace it.</span>
                                        <?php endif; ?>
                                        <input type="file" id="profile_picture" name="profile_picture" accept="image/jpeg,image/png" data-preview="[data-picture-preview]">
                                    </div>
                                </div>
                                <?php if (isset($errors['profile_picture'])): ?><span class="error"><?= e($errors['profile_picture']) ?></span><?php endif; ?>
                            </div>
                            <div class="field full">
                                <label class="field-check">
                                    <input type="checkbox" name="terms" value="1" <?= post('terms') === '1' ? 'checked' : '' ?> required>
                                    <span>I confirm that the information I entered is true and correct, and I allow Aklan Catholic College to keep it for alumni records and communication.</span>
                                </label>
                                <?php if (isset($errors['terms'])): ?><span class="error"><?= e($errors['terms']) ?></span><?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions auth-form-actions">
                        <a class="btn btn-ghost" href="<?= e(app_url('login.php')) ?>">Already registered?</a>
                        <button class="btn btn-primary" type="submit">Create account &amp; send code</button>
                    </div>
                </form>

                <p class="auth-foot" style="margin-top:1.5rem;">Already have an ACC record on file? <a href="<?= e(app_url('claim.php')) ?>">Claim your existing profile</a></p>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
