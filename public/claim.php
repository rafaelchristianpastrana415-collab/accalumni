<?php
require_once __DIR__ . '/../app/bootstrap.php';

if (current_account() !== null) {
    redirect('alumni/index.php');
}

$errors = [];
$manualMode = false;
$manualReason = '';
$registerInstead = false;
$submitted = query('submitted') === '1';
$data = claim_input_from_post();
if (!is_post() && $data['contact_country'] === '') {
    $data['contact_country'] = 'PH';
}
$maxYear = (int) date('Y') + 1;
$password = (string) ($_POST['password'] ?? '');
$passwordConfirm = (string) ($_POST['password_confirm'] ?? '');
$tempPicture = pending_form_picture('claim');

if (!is_post() && $data['email'] === '') {
    $data['email'] = strtolower(trim(query('email')));
}

if (is_post()) {
    verify_csrf();
    $action = post('action', 'match');
    $switchTo = post('switch_to');

    if ($switchTo === 'auto') {
        // Going back to automatic matching keeps everything already typed in the form.
        $manualMode = false;
    } elseif (too_many_attempts('claim', 10, 900)) {
        $errors['general'] = 'Too many claim attempts. Please wait 15 minutes and try again.';
    } else {
        if ($action === 'manual') {
            $manualMode = true;
        }
        $errors += claim_validate($data, $action !== 'manual', $action !== 'manual');

        if (post('terms') !== '1') {
            $errors['terms'] = 'Please confirm that the information you entered is true and correct.';
        }

        if ($data['email'] !== '' && filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            if (db_value('SELECT COUNT(*) FROM alumni_accounts WHERE email = ?', [$data['email']], 0) > 0) {
                $errors['email'] = 'An account with this email already exists. Please log in or reset your password.';
                $errors['email_help'] = true;
            } elseif (alias_account_email($data['email']) !== null) {
                $errors['email'] = 'An account with this email already exists. Please log in or reset your password.';
                $errors['email_help'] = true;
            } elseif (($identity = claimed_identity_conflict($data)) !== null && !empty($identity['has_account'])) {
                $errors['email'] = 'An account for this alumnus already exists under another email address. Please log in or reset your password instead of claiming again.';
                $errors['email_help'] = true;
            }

            $pendingClaim = claim_pending_for_email($data['email']);
            if ($pendingClaim !== null) {
                $errors['general'] = $pendingClaim['status'] === 'approved'
                    ? 'A claim for this email has already been approved. Check your inbox for the access link, or ask the alumni office to resend it.'
                    : 'A claim request for this email is already waiting for review. The alumni office will contact you soon.';
            }
        }

        if ($action !== 'manual' && !empty($_FILES['profile_picture']['name'])) {
            try {
                $tempPicture = store_pending_form_picture('claim', $_FILES['profile_picture']);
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
        }

        if ($action === 'manual') {
            $document = null;
            if ($errors === []) {
                try {
                    $document = claim_store_document($_FILES['document'] ?? []);
                } catch (RuntimeException $exception) {
                    $errors['document'] = $exception->getMessage();
                }
            }

            if ($errors === []) {
                $candidate = claim_find_match($data);
                $candidateId = $candidate['record'] !== null && $candidate['status'] !== 'none'
                    ? (int) $candidate['record']['id']
                    : null;

                claim_create_request($data, $candidateId, $document);
                $unusedPicture = clear_pending_form_picture('claim');
                if ($unusedPicture !== null) {
                    @unlink(STORAGE_PATH . '/tmp/' . $unusedPicture);
                }
                record_attempt('claim');
                flash('info', 'Your request was received. The alumni office will review it and send an access link to ' . $data['email'] . ' once your record is verified.');
                redirect('claim.php?submitted=1&email=' . urlencode($data['email']));
            }
        } elseif ($errors === []) {
            $match = claim_find_match($data);

            if ($match['status'] === 'match' && $match['record'] !== null) {
                $payload = claim_otp_payload($data, $match['record'], $password);
                $code = otp_store($data['email'], 'registration', $payload, $tempPicture);
                clear_pending_form_picture('claim');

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
                record_attempt('claim');

                if ($sent) {
                    flash('info', 'We found your record. A six-digit verification code was sent to ' . $data['email'] . ' to confirm the claim.');
                } else {
                    flash('warning', 'We found your record, but the email could not be sent. The code was saved to the mail log for the administrator.');
                }
                redirect('verify.php?email=' . urlencode($data['email']));
            }

            if ($match['status'] === 'email_mismatch') {
                $manualMode = true;
                $manualReason = 'We found a record that matches your name, birthdate, education level and graduation year, but the email you entered is not the one on file'
                    . ($match['masked_email'] !== '' ? ' (ours ends in ' . $match['masked_email'] . ')' : '')
                    . '. Automatic claiming needs the email on record, so please request manual verification and add a supporting document.';
            } elseif ($match['status'] === 'ambiguous') {
                $manualMode = true;
                $manualReason = 'More than one unclaimed record matches those details, so we cannot automatically choose one. Please request manual verification so the alumni office can identify the correct record.';
            } else {
                $registerInstead = true;
                $manualReason = 'We could not find an alumni record with those details. Claiming only works for records the school already keeps, so please register instead. The six-digit verification code is sent to your email during registration.';
            }
            $errors['general'] = $manualReason;
        }
    }
}

$pageTitle = 'Claim Profile';
$activeNav = 'claim';
require __DIR__ . '/../app/views/public-header.php';
?>

<div class="auth-wrap">
    <div class="container">
        <div class="auth-shell register-shell">
            <aside class="auth-aside">
                <img src="<?= e(asset_url('assets/img/acc-logo.jpg')) ?>" alt="">
                <span class="eyebrow" style="color: var(--gold-light);">Alumni profile claim</span>
                <h2>No student ID? You can still claim your record.</h2>
                <p>Tell us the details from your time at ACC. We match your birthdate, education level, graduation year and name against unclaimed alumni records, then confirm the email on file.</p>
                <ul>
                    <li>No School ID required</li>
                    <li>Spelling and suffix differences are tolerated</li>
                    <li>Email verification protects every claim</li>
                    <li>Manual review when your record exists under a different email</li>
                </ul>
            </aside>

            <div class="auth-form auth-form-wide">
                <?php if ($submitted): ?>
                    <h1>Request received</h1>
                    <p class="auth-sub">The alumni office will review your details and any document you uploaded.</p>
                    <div class="alert alert-success mb-2">
                        <span>If everything checks out, an access link will be emailed to <strong><?= e(masked_email(strtolower(trim(query('email'))))) ?></strong>. The link lets you set a password and open your alumni account.</span>
                    </div>
                    <div class="auth-links" style="margin-top:1rem;">
                        <a href="<?= e(app_url('login.php')) ?>">Go to log in</a>
                        <a href="<?= e(app_url('index.php')) ?>">Back to home</a>
                    </div>
                <?php else: ?>
                    <h1><?= $manualMode ? 'Request manual verification' : 'Claim your alumni profile' ?></h1>
                    <p class="auth-sub">
                        <?= $manualMode
                            ? 'Enter the same details you provided to ACC and, if you can, upload one supporting document. Fields marked <span class="req">*</span> are required.'
                            : 'Enter the details from your College record. Fields marked <span class="req">*</span> are required.' ?>
                    </p>

                    <?php if (isset($errors['general'])): ?>
                        <div class="alert <?= $manualMode && $manualReason !== '' ? 'alert-warning' : 'alert-error' ?> mb-2">
                            <span>
                                <?= e($errors['general']) ?>
                            </span>
                        </div>
                    <?php endif; ?>

                    <?php if ($manualMode): ?>
                        <div class="alert alert-info mb-2">
                            <span>Manual requests are reviewed by the Office of Student Affairs. You do not set a password here &mdash; after approval, a one-time access link is emailed to you.</span>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="<?= e(app_url('claim.php')) ?>" enctype="multipart/form-data" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= $manualMode ? 'manual' : 'match' ?>">
                        <input type="hidden" name="switch_to" value="">

                        <div class="form-section" style="padding:0 0 1.4rem; border-bottom:1px solid var(--line); margin-bottom:1.4rem;">
                            <div class="form-section-head">
                                <h2>Your identity</h2>
                                <p>Use the name recorded when you studied at ACC. The middle name is required; the suffix is optional.</p>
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
                                    <input class="input" type="text" id="middle_name" name="middle_name" value="<?= e($data['middle_name']) ?>" autocomplete="additional-name" required>
                                    <?php if (isset($errors['middle_name'])): ?><span class="error"><?= e($errors['middle_name']) ?></span><?php endif; ?>
                                </div>
                                <div class="field">
                                    <label for="suffix">Suffix</label>
                                    <input class="input" type="text" id="suffix" name="suffix" value="<?= e($data['suffix']) ?>" placeholder="Jr., Sr., III, etc.">
                                    <?php if (isset($errors['suffix'])): ?><span class="error"><?= e($errors['suffix']) ?></span><?php endif; ?>
                                </div>
                                <div class="field">
                                    <label for="date_of_birth">Date of birth <span class="req">*</span></label>
                                    <input class="input <?= isset($errors['date_of_birth']) ? 'has-error' : '' ?>" type="date" id="date_of_birth" name="date_of_birth" value="<?= e($data['date_of_birth']) ?>" max="<?= date('Y-m-d') ?>" required autocomplete="bday">
                                    <?php if (isset($errors['date_of_birth'])): ?><span class="error"><?= e($errors['date_of_birth']) ?></span><?php endif; ?>
                                </div>
                                <?php
                                $phoneData = $data;
                                $phoneErrors = $errors;
                                require BASE_PATH . '/app/views/phone-field.php';
                                ?>
                            </div>
                        </div>

                        <div class="form-section" style="padding:0 0 1.4rem; border-bottom:1px solid var(--line); margin-bottom:1.4rem;">
                            <div class="form-section-head">
                                <h2>Your school record</h2>
                                <p>Birthdate, education level and graduation year must match the record on file.</p>
                            </div>
                            <div class="form-grid">
                                <div class="field">
                                    <label for="education_level">Education level <span class="req">*</span></label>
                                    <select class="input <?= isset($errors['education_level']) ? 'has-error' : '' ?>" id="education_level" name="education_level" required data-education-level>
                                        <option value="">Select level</option>
                                        <?php foreach (education_levels() as $levelOption): ?>
                                            <option value="<?= e($levelOption) ?>" <?= selected($levelOption, $data['education_level']) ?>><?= e($levelOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if (isset($errors['education_level'])): ?><span class="error"><?= e($errors['education_level']) ?></span><?php endif; ?>
                                </div>
                                <div class="field">
                                    <label for="year_graduated">Year graduated <span class="req">*</span></label>
                                    <input class="input <?= isset($errors['year_graduated']) ? 'has-error' : '' ?>" type="number" id="year_graduated" name="year_graduated" value="<?= e($data['year_graduated']) ?>" min="1950" max="<?= $maxYear ?>" placeholder="<?= date('Y') ?>" required>
                                    <?php if (isset($errors['year_graduated'])): ?><span class="error"><?= e($errors['year_graduated']) ?></span><?php endif; ?>
                                </div>
                                <div class="field" data-level-field data-levels="College|Postgraduate">
                                    <label for="course">Course / program <?= $manualMode ? '' : '<span class="req">*</span>' ?></label>
                                    <select class="input <?= isset($errors['course']) ? 'has-error' : '' ?>" id="course" name="course" <?= $manualMode ? '' : 'data-required-when-visible' ?> <?= !$manualMode && in_array($data['education_level'], ['College', 'Postgraduate'], true) ? 'required' : '' ?>>
                                        <option value=""><?= $manualMode ? 'Select if you remember it' : 'Select a course / program' ?></option>
                                        <?php foreach (course_options() as $courseOption): ?>
                                            <option value="<?= e($courseOption) ?>" <?= selected($courseOption, $data['course']) ?>><?= e($courseOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if (isset($errors['course'])): ?><span class="error"><?= e($errors['course']) ?></span><?php endif; ?>
                                </div>
                                <div class="field" data-level-field data-levels="Senior High School">
                                    <label for="strand">Strand</label>
                                    <select class="input <?= isset($errors['strand']) ? 'has-error' : '' ?>" id="strand" name="strand">
                                        <option value="">Select if you remember it</option>
                                        <?php foreach (strand_options() as $strandOption): ?>
                                            <option value="<?= e($strandOption) ?>" <?= selected($strandOption, $data['strand'] ?? '') ?>><?= e($strandOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if (isset($errors['strand'])): ?><span class="error"><?= e($errors['strand']) ?></span><?php endif; ?>
                                </div>
                                <div class="field full">
                                    <label for="student_id_hint">School ID (optional)</label>
                                    <input class="input" type="text" id="student_id_hint" name="student_id_hint" value="<?= e($data['student_id_hint']) ?>" maxlength="30" placeholder="Leave blank if you do not have or remember it">
                                    <span class="hint">We do not require a School ID. If you know it, it helps the alumni office verify your request faster.</span>
                                    <?php if (isset($errors['student_id_hint'])): ?><span class="error"><?= e($errors['student_id_hint']) ?></span><?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="form-section" style="padding:0 0 1.4rem; border-bottom:1px solid var(--line); margin-bottom:1.4rem;">
                            <div class="form-section-head">
                                <h2>Email address</h2>
                                <p><?= $manualMode
                                    ? 'We will send the access link to this address after review.'
                                    : 'For automatic claiming, this must be the email address already on your alumni record.' ?></p>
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
                            </div>
                        </div>

                        <?php if ($manualMode): ?>
                            <div class="form-section" style="padding:0 0 1.4rem; border-bottom:1px solid var(--line); margin-bottom:1.4rem;">
                                <div class="form-section-head">
                                    <h2>Supporting information</h2>
                                    <p>A short note and an optional document help the reviewer confirm your identity.</p>
                                </div>
                                <div class="form-grid">
                                    <div class="field full">
                                        <label for="notes">Message to the alumni office</label>
                                        <textarea class="input" id="notes" name="notes" rows="3" maxlength="1000" placeholder="Anything that helps us identify you (former name, year section, etc.)"><?= e($data['notes']) ?></textarea>
                                        <?php if (isset($errors['notes'])): ?><span class="error"><?= e($errors['notes']) ?></span><?php endif; ?>
                                    </div>
                                    <div class="field full">
                                        <label for="document">Verification document (optional)</label>
                                        <input class="input <?= isset($errors['document']) ? 'has-error' : '' ?>" type="file" id="document" name="document" accept="image/jpeg,image/png,application/pdf">
                                        <span class="hint">Old diploma, yearbook page, transcript or government ID. JPG, PNG or PDF up to 5 MB. Documents are private and visible only to alumni office staff.</span>
                                        <?php if (isset($errors['document'])): ?><span class="error"><?= e($errors['document']) ?></span><?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="form-section" style="padding:0 0 1.4rem; border-bottom:1px solid var(--line); margin-bottom:1.4rem;">
                                <div class="form-section-head">
                                    <h2>Create your password</h2>
                                    <p>Your account is created only after the email code is confirmed.</p>
                                </div>
                                <div class="form-grid">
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
                                            <input class="input <?= isset($errors['password_confirm']) ? 'has-error' : '' ?>" type="password" id="password_confirm" name="password_confirm" value="<?= e($passwordConfirm) ?>" minlength="8" required autocomplete="new-password">
                                            <button type="button" class="password-toggle" data-toggle-password="password_confirm" aria-label="Show password">Show</button>
                                        </div>
                                        <?php if (isset($errors['password_confirm'])): ?><span class="error"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
                                    </div>
                                    <div class="field full">
                                        <label for="profile_picture">Profile picture (optional)</label>
                                        <div class="upload-box">
                                            <div class="avatar avatar-lg" data-picture-preview>
                                                <?php if ($tempPicture !== null): ?>
                                                    <img src="<?= e(app_url('form-picture.php?form=claim')) ?>" alt="Selected profile picture">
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
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="field full">
                            <label class="field-check">
                                <input type="checkbox" name="terms" value="1" <?= post('terms') === '1' ? 'checked' : '' ?> required>
                                <span>I confirm that the information I entered is true and correct, and I allow Aklan Catholic College to use it to verify my alumni record.</span>
                            </label>
                            <?php if (isset($errors['terms'])): ?><span class="error"><?= e($errors['terms']) ?></span><?php endif; ?>
                        </div>

                        <div class="form-actions auth-form-actions">
                            <?php if ($manualMode): ?>
                                <a class="btn btn-ghost" href="<?= e(app_url('claim.php')) ?>" onclick="this.closest('form').elements['switch_to'].value='auto'; this.closest('form').submit(); return false;">Try automatic matching</a>
                                <button class="btn btn-primary" type="submit">Submit for review</button>
                            <?php elseif ($registerInstead): ?>
                                <a class="btn btn-primary" href="<?= e(app_url('register.php')) ?>">Register instead</a>
                            <?php else: ?>
                                <a class="btn btn-ghost" href="<?= e(app_url('register.php')) ?>">Register instead</a>
                                <button class="btn btn-primary" type="submit">Find my record</button>
                            <?php endif; ?>
                        </div>
                    </form>

                    <p class="auth-foot" style="margin-top:1.5rem;">Already claimed your account? <a href="<?= e(app_url('login.php')) ?>">Log in</a></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../app/views/public-footer.php'; ?>
