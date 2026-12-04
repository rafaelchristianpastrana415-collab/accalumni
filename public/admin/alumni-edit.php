<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$id = is_post() ? post_int('id') : query_int('id');
$record = $id > 0 ? db_one('SELECT * FROM alumni WHERE id = ?', [$id]) : null;

if ($record === null) {
    http_response_code(404);
    $pageTitle = 'Record not found';
    $activeNav = 'alumni';
    require __DIR__ . '/../../app/views/admin-header.php';
    ?>
    <div class="empty-state">
        <div class="empty-mark">404</div>
        <h3>Alumni record not found</h3>
        <p>The record may have been removed or the link is incomplete.</p>
        <a class="btn btn-primary" href="<?= e(app_url('admin/alumni.php')) ?>">Back to alumni records</a>
    </div>
    <?php
    require __DIR__ . '/../../app/views/admin-footer.php';
    exit;
}

$oldEmail = (string) ($record['email'] ?? '');
$account = $oldEmail !== '' ? db_one('SELECT * FROM alumni_accounts WHERE email = ?', [$oldEmail]) : null;
$siblingRecords = $oldEmail !== ''
    ? db_all(
        "SELECT * FROM alumni WHERE email = ?
         ORDER BY FIELD(education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate')",
        [$oldEmail]
    )
    : [$record];

$data = record_input_from_post();
if (!is_post()) {
    foreach (['last_name', 'first_name', 'middle_name', 'suffix', 'gender', 'civil_status', 'date_of_birth', 'street_address', 'city_name', 'state_name', 'zip_code', 'country_code', 'contact_number', 'email', 'school_id', 'education_level', 'grade_level', 'strand', 'course', 'year_graduated', 'graduation_period', 'employment_status', 'job_title', 'employer_name'] as $field) {
        $data[$field] = (string) ($record[$field] ?? '');
    }
    if ($data['contact_country'] === '') {
        $data['contact_country'] = 'PH';
    }
}

$errors = [];

if (is_post()) {
    verify_csrf();

    if ($data['email'] !== '' && (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($data['email']) > 150)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    $errors += validate_record($data, true, false);
    if ($data['contact_country'] === '') {
        $errors['contact_country'] = 'Please choose your country code.';
    }

    if (!isset($errors['email']) && $data['email'] !== $oldEmail) {
        if ($data['email'] === '') {
            if ($account !== null) {
                $errors['email'] = 'This record has a registered login account, so its email cannot be removed.';
            }
        } else {
            $otherRecords = (int) db_value(
                'SELECT COUNT(*) FROM alumni WHERE email = ? AND id <> ?',
                [$data['email'], $id],
                0
            );
            if ($otherRecords > 0) {
                $errors['email'] = 'That email address is already used by another alumni record.';
            } elseif (account_id_for_email($data['email']) !== null) {
                $errors['email'] = 'That email address already belongs to a registered alumni account.';
            }
        }
    }

    if (!isset($errors['education_level']) && $data['email'] !== '' && record_exists_for_level($data['email'], $data['education_level'], $id)) {
        $errors['education_level'] = 'A ' . $data['education_level'] . ' record already exists for this email address.';
    }

    if (!isset($errors['education_level']) && !isset($errors['school_id']) && $data['school_id'] !== ''
        && ($conflict = school_id_conflict($data['school_id'], $data['education_level'], $id)) !== null) {
        $errors['school_id'] = 'This School ID is already used by another ' . $data['education_level'] . ' record (' . $conflict['email'] . ').';
    }

    $newPicture = $record['profile_picture'];
    $uploadedPicture = null;

    if ($errors === [] && !empty($_FILES['profile_picture']['name'])) {
        try {
            $filename = upload_image($_FILES['profile_picture'], UPLOAD_DIR . '/profile');
            $uploadedPicture = 'uploads/profile/' . $filename;
            $newPicture = $uploadedPicture;
        } catch (RuntimeException $exception) {
            $errors['profile_picture'] = $exception->getMessage();
        }
    } elseif (!empty($_POST['remove_picture'])) {
        $newPicture = null;
    }

    if ($errors === []) {
        $dialCountry = dial_code_country($data['contact_country']);
        if ($dialCountry !== null) {
            $data['contact_number'] = '+' . $dialCountry['phone_code'] . ' '
                . preg_replace('/\D/', '', $data['contact_number']);
        }

        $accountId = $account !== null ? (int) $account['id'] : null;
        $newEmail = $data['email'];

        $oldRecordForHistory = $record;
        $oldRecordForHistory['email'] = $newEmail;

        try {
            db()->beginTransaction();

            if ($newEmail !== $oldEmail) {
                if ($oldEmail === '') {
                    db_run('UPDATE alumni SET email = ? WHERE id = ?', [$newEmail !== '' ? $newEmail : null, $id]);
                    db_run('UPDATE edit_history SET email = ? WHERE record_id = ? AND email = \'\'', [$newEmail, $id]);
                } else {
                    db_run('UPDATE alumni SET email = ? WHERE email = ?', [$newEmail !== '' ? $newEmail : null, $oldEmail]);
                    if ($account !== null) {
                        db_run('UPDATE alumni_accounts SET email = ? WHERE email = ?', [$newEmail, $oldEmail]);
                    }
                    db_run('UPDATE edit_history SET email = ? WHERE email = ?', [$newEmail, $oldEmail]);
                }
            }

            update_shared_personal($newEmail, $record, $data, $accountId, 'Admin', (int) $admin['id'], $id);
            update_education_record($oldRecordForHistory, $data, $newPicture, $accountId, 'Admin', (int) $admin['id']);

            db()->commit();
        } catch (Throwable $exception) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            $errors['general'] = 'The record could not be saved. Please try again.';
        }

        if ($errors === []) {
            if ($uploadedPicture !== null) {
                remove_upload($record['profile_picture']);
            } elseif ($newPicture === null && $record['profile_picture']) {
                remove_upload($record['profile_picture']);
            }

            log_activity((int) $admin['id'], 'Updated ' . $data['education_level'] . ' record of ' . trim($data['first_name'] . ' ' . $data['last_name'])
                . ($newEmail !== '' ? ' (' . $newEmail . ')' : ' (no email)'), $id);
            flash('success', 'The alumni record was updated.');
            redirect('admin/alumni-view.php?id=' . $id);
        }
    }
}

$pageTitle = 'Edit Alumni Record';
$activeNav = 'alumni';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>Edit <?= e(full_name($record)) ?></h2>
        <p><?= e($record['reference_no']) ?> &middot; <?= e($record['education_level']) ?> record &middot; <?= e($oldEmail !== '' ? $oldEmail : 'No email on file') ?></p>
    </div>
    <div style="display:flex; gap:.6rem; flex-wrap:wrap;">
        <?php if ($oldEmail !== ''): ?>
            <a class="btn btn-outline" href="<?= e(app_url('admin/alumni-add.php?email=' . urlencode($oldEmail))) ?>">Add another level</a>
        <?php endif; ?>
    </div>
</div>

<?php if (isset($errors['general'])): ?>
    <div class="alert alert-error mb-2"><span><?= e($errors['general']) ?></span></div>
<?php endif; ?>

<?php if (count($siblingRecords) > 1): ?>
    <div class="alert alert-info mb-2">
        <span>This alumni has <?= count($siblingRecords) ?> education records. Personal information is shared by all of them; education and employment details below apply only to the <?= e($record['education_level']) ?> record.</span>
    </div>
<?php endif; ?>

<form class="form-card" method="post" action="<?= e(app_url('admin/alumni-edit.php?id=' . $id)) ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">

    <div class="form-section">
        <div class="form-section-head">
            <h2>Personal information</h2>
            <p><?= $oldEmail !== '' ? 'Saving changes here updates every education record that shares this email address.' : 'This record has no email yet, so the changes here apply only to this record.' ?></p>
        </div>
        <div class="form-grid form-grid-3">
            <div class="field">
                <label for="first_name">First name <span class="req">*</span></label>
                <input class="input <?= isset($errors['first_name']) ? 'has-error' : '' ?>" type="text" id="first_name" name="first_name" value="<?= e($data['first_name']) ?>" required>
                <?php if (isset($errors['first_name'])): ?><span class="error"><?= e($errors['first_name']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="middle_name">Middle name <span class="req">*</span></label>
                <input class="input <?= isset($errors['middle_name']) ? 'has-error' : '' ?>" type="text" id="middle_name" name="middle_name" value="<?= e($data['middle_name']) ?>" required>
                <?php if (isset($errors['middle_name'])): ?><span class="error"><?= e($errors['middle_name']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="last_name">Last name <span class="req">*</span></label>
                <input class="input <?= isset($errors['last_name']) ? 'has-error' : '' ?>" type="text" id="last_name" name="last_name" value="<?= e($data['last_name']) ?>" required>
                <?php if (isset($errors['last_name'])): ?><span class="error"><?= e($errors['last_name']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="suffix">Suffix</label>
                <input class="input" type="text" id="suffix" name="suffix" value="<?= e($data['suffix']) ?>">
                <?php if (isset($errors['suffix'])): ?><span class="error"><?= e($errors['suffix']) ?></span><?php endif; ?>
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
                    <option value="">Not specified</option>
                    <?php foreach (civil_status_options() as $option): ?>
                        <option value="<?= e($option) ?>" <?= selected($option, $data['civil_status']) ?>><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['civil_status'])): ?><span class="error"><?= e($errors['civil_status']) ?></span><?php endif; ?>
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
            <div class="field">
                <label for="email">Email address</label>
                <input class="input <?= isset($errors['email']) ? 'has-error' : '' ?>" type="email" id="email" name="email" value="<?= e($data['email']) ?>">
                <span class="hint">Optional for old alumni without an email on file. Changing the email moves all records and the login account, if one exists.</span>
                <?php if (isset($errors['email'])): ?><span class="error"><?= e($errors['email']) ?></span><?php endif; ?>
            </div>
            <?php
            $locationData = $data;
            $locationErrors = $errors;
            require BASE_PATH . '/app/views/location-selector.php';
            ?>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-head">
            <h2>Education information</h2>
            <p>These fields apply only to the selected education record.</p>
        </div>
        <div class="form-grid">
            <div class="field">
                <label for="education_level">Education level <span class="req">*</span></label>
                <select class="input" id="education_level" name="education_level" required data-education-level>
                    <?php foreach (education_levels() as $level): ?>
                        <option value="<?= e($level) ?>" <?= selected($level, $data['education_level']) ?>><?= e($level) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['education_level'])): ?><span class="error"><?= e($errors['education_level']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="school_id">School ID</label>
                <input class="input <?= isset($errors['school_id']) ? 'has-error' : '' ?>" type="text" id="school_id" name="school_id" value="<?= e($data['school_id']) ?>" maxlength="30" placeholder="Leave empty if unknown">
                <span class="hint">Optional for old alumni who have no ID on file.</span>
                <?php if (isset($errors['school_id'])): ?><span class="error"><?= e($errors['school_id']) ?></span><?php endif; ?>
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
                <input class="input <?= isset($errors['year_graduated']) ? 'has-error' : '' ?>" type="number" id="year_graduated" name="year_graduated" value="<?= e($data['year_graduated']) ?>" min="1950" max="<?= (int) date('Y') + 1 ?>" required>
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

    <div class="form-section" data-level-field data-levels="College">
        <div class="form-section-head">
            <h2>Employment information</h2>
            <p>Only College records keep employment details. Job title and company are required when employed or self-employed.</p>
        </div>
        <div class="form-grid">
            <div class="field">
                <label for="employment_status">Employment status</label>
                <select class="input" id="employment_status" name="employment_status">
                    <option value="">Not specified</option>
                    <?php foreach (employment_status_options() as $status): ?>
                        <option value="<?= e($status) ?>" <?= selected($status, $data['employment_status']) ?>><?= e($status) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['employment_status'])): ?><span class="error"><?= e($errors['employment_status']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="job_title">Job title / position</label>
                <input class="input" type="text" id="job_title" name="job_title" value="<?= e($data['job_title']) ?>">
                <?php if (isset($errors['job_title'])): ?><span class="error"><?= e($errors['job_title']) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="employer_name">Employer / company</label>
                <input class="input" type="text" id="employer_name" name="employer_name" value="<?= e($data['employer_name']) ?>">
                <?php if (isset($errors['employer_name'])): ?><span class="error"><?= e($errors['employer_name']) ?></span><?php endif; ?>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-head">
            <h2>Profile picture</h2>
            <p>Optional. JPG or PNG, up to 2 MB. The picture is stored with this education record.</p>
        </div>
        <div class="upload-box">
            <span class="avatar avatar-lg avatar-brand" data-picture-preview>
                <?php if (!empty($record['profile_picture'])): ?>
                    <img src="<?= e(asset_url($record['profile_picture'])) ?>" alt="">
                <?php else: ?>
                    <?= e(initials($record)) ?>
                <?php endif; ?>
            </span>
            <div class="upload-meta">
                <strong>Replace the picture</strong>
                <span>Leave empty to keep the current picture.</span>
                <input type="file" id="profile_picture" name="profile_picture" accept="image/jpeg,image/png" data-preview="[data-picture-preview]">
                <?php if (!empty($record['profile_picture'])): ?>
                    <label class="field-check" style="margin-top:.4rem;">
                        <input type="checkbox" name="remove_picture" value="1">
                        <span>Remove the current picture</span>
                    </label>
                <?php endif; ?>
            </div>
        </div>
        <?php if (isset($errors['profile_picture'])): ?><span class="error"><?= e($errors['profile_picture']) ?></span><?php endif; ?>
    </div>

    <div class="form-actions split">
        <a class="btn btn-ghost" href="<?= e(app_url('admin/alumni-view.php?id=' . $id)) ?>">Cancel</a>
        <button class="btn btn-primary" type="submit">Save changes</button>
    </div>
</form>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
