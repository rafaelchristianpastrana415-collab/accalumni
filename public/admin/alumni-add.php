<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$prefillEmail = strtolower(query('email'));
$existingRecords = $prefillEmail !== ''
    ? db_all(
        "SELECT * FROM alumni WHERE email = ?
         ORDER BY FIELD(education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate')",
        [$prefillEmail]
    )
    : [];
$personal = $existingRecords[0] ?? null;
$existingLevels = array_column($existingRecords, 'education_level');
$availableLevels = array_values(array_diff(education_levels(), $existingLevels));

$data = record_input_from_post();
if (!is_post()) {
    if ($personal !== null) {
        foreach (['last_name', 'first_name', 'middle_name', 'suffix', 'gender', 'civil_status', 'date_of_birth', 'street_address', 'city_name', 'state_name', 'zip_code', 'country_code', 'contact_number', 'email'] as $field) {
            $data[$field] = (string) ($personal[$field] ?? '');
        }
    }
    $data['education_level'] = $availableLevels[0] ?? '';
}
if (!is_post() && $data['contact_country'] === '') {
    $data['contact_country'] = 'PH';
}

$errors = [];

if (is_post()) {
    verify_csrf();

    if ($data['email'] !== '' && (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($data['email']) > 150)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if (!in_array($data['education_level'], education_levels(), true)) {
        $errors['education_level'] = 'Please choose an education level.';
    }

    $errors += validate_record($data, true, false);
    if ($data['contact_country'] === '') {
        $errors['contact_country'] = 'Please choose your country code.';
    }

    if ($errors === [] && $data['email'] !== '' && record_exists_for_level($data['email'], $data['education_level'])) {
        $errors['education_level'] = 'A ' . $data['education_level'] . ' record already exists for this email address.';
    }

    if ($errors === [] && $data['school_id'] !== ''
        && ($conflict = school_id_conflict($data['school_id'], $data['education_level'])) !== null) {
        $errors['school_id'] = 'This School ID is already used by another ' . $data['education_level'] . ' record (' . $conflict['email'] . '). Open that record instead of creating a duplicate.';
    }

    if ($errors === [] && ($identity = claimed_identity_conflict($data)) !== null) {
        $errors['email'] = 'A record for ' . trim($data['first_name'] . ' ' . $data['last_name'])
            . ' (born ' . $data['date_of_birth'] . ') already exists'
            . (!empty($identity['email']) ? ' under ' . $identity['email'] : ' without an email address')
            . '. Open that record and add the education level there instead of creating a duplicate.';
    }

    $picturePath = !empty($personal['profile_picture']) ? (string) $personal['profile_picture'] : null;
    if ($errors === [] && !empty($_FILES['profile_picture']['name'])) {
        try {
            $filename = upload_image($_FILES['profile_picture'], UPLOAD_DIR . '/profile');
            $picturePath = 'uploads/profile/' . $filename;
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
        $newId = insert_record($data, 'Admin');
        if ($picturePath !== null) {
            db_run('UPDATE alumni SET profile_picture = ? WHERE id = ?', [$picturePath, $newId]);
        }

        $recordsForEmail = $data['email'] !== ''
            ? db_all('SELECT * FROM alumni WHERE email = ? AND id <> ?', [$data['email'], $newId])
            : [];
        if ($recordsForEmail) {
            $oldPersonal = $recordsForEmail[0];
            update_shared_personal(
                $data['email'],
                $oldPersonal,
                $data,
                account_id_for_email($data['email']),
                'Admin',
                (int) $admin['id']
            );
        }

        log_activity((int) $admin['id'], 'Added ' . $data['education_level'] . ' record for ' . trim($data['first_name'] . ' ' . $data['last_name'])
            . ($data['email'] !== '' ? ' (' . $data['email'] . ')' : ' (no email)'), $newId);
        flash('success', 'The alumni record was added.');
        redirect('admin/alumni-view.php?id=' . $newId);
    }
}

$pageTitle = 'Add Alumni Record';
$activeNav = 'alumni';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2><?= $existingRecords ? 'Add another education level' : 'New alumni record' ?></h2>
        <p>
            <?php if ($existingRecords): ?>
                <?= e(full_name($personal)) ?> already has <?= count($existingRecords) ?> record<?= count($existingRecords) === 1 ? '' : 's' ?> on file. The personal information below is shared by every level.
            <?php else: ?>
                Enter the graduate's personal, education and employment information. A login account is not required.
            <?php endif; ?>
        </p>
    </div>
</div>

<?php if ($existingRecords): ?>
    <div class="card card-pad mb-2" style="background: var(--gold-soft); border-color: #ead9ad;">
        <div style="display:flex; gap:1rem; align-items:center; flex-wrap:wrap;">
            <span class="avatar avatar-brand"><?= e(initials($personal)) ?></span>
            <div>
                <strong><?= e(full_name($personal)) ?></strong>
                <div class="small muted">
                    <?= e($prefillEmail) ?> &middot; Levels on file:
                    <?= e(implode(', ', $existingLevels)) ?>
                </div>
            </div>
            <a class="btn btn-ghost btn-sm" style="margin-left:auto;" href="<?= e(app_url('admin/alumni-view.php?id=' . (int) $personal['id'])) ?>">Open profile</a>
        </div>
    </div>
<?php endif; ?>

<form class="form-card" method="post" action="<?= e(app_url('admin/alumni-add.php')) ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>

    <div class="form-section">
        <div class="form-section-head">
            <h2>Personal information</h2>
            <p>These fields are shared by all education records of the same alumni.</p>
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
                <input class="input" type="text" id="suffix" name="suffix" value="<?= e($data['suffix']) ?>" placeholder="Jr., Sr., III">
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
                <span class="hint">Optional for old alumni without an email on file. Leave it blank and the record can still be claimed later using the name and date of birth.</span>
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
            <p>One record per education level. Fields change based on the level selected.</p>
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
            <p>Only for College graduates. Job title and company are required when employed or self-employed.</p>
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

    <?php if (!$existingRecords): ?>
        <div class="form-section">
            <div class="form-section-head">
                <h2>Profile picture</h2>
                <p>Optional. JPG or PNG, up to 2 MB.</p>
            </div>
            <div class="upload-box">
                <span class="avatar avatar-lg avatar-brand" data-picture-preview><?= e($personal ? initials($personal) : 'AC') ?></span>
                <div class="upload-meta">
                    <strong>Upload a picture</strong>
                    <span>The picture is stored with this education record.</span>
                    <input type="file" id="profile_picture" name="profile_picture" accept="image/jpeg,image/png" data-preview="[data-picture-preview]">
                </div>
            </div>
            <?php if (isset($errors['profile_picture'])): ?><span class="error"><?= e($errors['profile_picture']) ?></span><?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="form-actions split">
        <a class="btn btn-ghost" href="<?= e(app_url('admin/alumni.php')) ?>">Cancel</a>
        <button class="btn btn-primary" type="submit">Save alumni record</button>
    </div>
</form>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
