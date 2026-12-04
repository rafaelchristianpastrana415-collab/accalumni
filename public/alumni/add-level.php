<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$account = require_alumni();
$email = $account['email'];

$records = db_all(
    "SELECT * FROM alumni WHERE email = ?
     ORDER BY FIELD(education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate'), year_graduated",
    [$email]
);
$personal = $records[0] ?? null;
if ($personal === null) {
    flash('info', 'Please complete your personal information through the registration page first.');
    redirect('alumni/index.php');
}

$existingLevels = array_column($records, 'education_level');
$availableLevels = array_values(array_diff(education_levels(), $existingLevels));

$errors = [];
$data = record_input_from_post();
if (!is_post()) {
    $data['education_level'] = $availableLevels[0] ?? '';
}
$data['email'] = $email;

if (is_post()) {
    verify_csrf();

    if (!in_array($data['education_level'], $availableLevels, true)) {
        $errors['education_level'] = 'You already have a record for that education level.';
    }
    $errors += validate_education_info($data);
    $errors += validate_employment_info($data);

    if (!isset($errors['education_level']) && !isset($errors['school_id'])
        && school_id_conflict($data['school_id'], $data['education_level']) !== null) {
        $errors['school_id'] = 'This School ID is already on file for that education level. Please check the ID or contact the alumni office.';
    }

    if ($errors === []) {
        $payload = $data;
        foreach (['last_name', 'first_name', 'middle_name', 'suffix', 'gender', 'civil_status', 'date_of_birth', 'street_address', 'city_name', 'state_name', 'zip_code', 'country_code', 'contact_number'] as $field) {
            $payload[$field] = (string) ($personal[$field] ?? '');
        }
        $payload['email'] = $email;

        $newId = insert_record($payload, 'Alumni');
        if (!empty($personal['profile_picture'])) {
            db_run('UPDATE alumni SET profile_picture = ? WHERE id = ?', [$personal['profile_picture'], $newId]);
        }

        flash('success', 'Your ' . $data['education_level'] . ' record was added.');
        redirect('alumni/index.php');
    }
}

$pageTitle = 'Add Education Level';
$activeNav = 'records';
require __DIR__ . '/../../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span>
            <a href="<?= e(app_url('alumni/index.php')) ?>">My Records</a><span>/</span>
            <span>Add education level</span>
        </nav>
        <h1>Add an education level</h1>
        <p>Your personal information is reused automatically. Only the education details are entered here.</p>
    </div>
</section>

<section class="page-section">
    <div class="container" style="max-width: 960px;">
        <?php if ($availableLevels === []): ?>
            <div class="empty-state">
                <div class="empty-mark">✓</div>
                <h3>All education levels are on file</h3>
                <p><?= e(implode(', ', education_levels())) ?> records already exist under <?= e($email) ?>.</p>
                <a class="btn btn-primary" href="<?= e(app_url('alumni/index.php')) ?>">Back to My Records</a>
            </div>
        <?php else: ?>
            <div class="card card-pad mb-2" style="background: var(--gold-soft); border-color: #ead9ad;">
                <div style="display:flex; gap:1rem; align-items:center; flex-wrap:wrap;">
                    <span class="avatar avatar-brand"><?= e(initials($personal)) ?></span>
                    <div>
                        <strong><?= e(full_name($personal)) ?></strong>
                        <div class="small muted"><?= e($email) ?> &middot; Personal information will be copied from this profile.</div>
                    </div>
                    <a class="btn btn-ghost btn-sm" style="margin-left:auto;" href="<?= e(app_url('alumni/edit.php')) ?>">Edit personal info</a>
                </div>
            </div>

            <form class="form-card" method="post" action="<?= e(app_url('alumni/add-level.php')) ?>" novalidate>
                <?= csrf_field() ?>

                <div class="form-section">
                    <div class="form-section-head">
                        <h2>Education details</h2>
                        <p>Choose one of the levels that is not yet on file. Levels already saved are hidden.</p>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label for="education_level">Education level <span class="req">*</span></label>
                            <select class="input" id="education_level" name="education_level" required data-education-level>
                                <option value="">Select level</option>
                                <?php foreach ($availableLevels as $level): ?>
                                    <option value="<?= e($level) ?>" <?= selected($level, $data['education_level']) ?>><?= e($level) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['education_level'])): ?><span class="error"><?= e($errors['education_level']) ?></span><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="school_id">School ID <span class="req">*</span></label>
                            <input class="input <?= isset($errors['school_id']) ? 'has-error' : '' ?>" type="text" id="school_id" name="school_id" value="<?= e($data['school_id']) ?>" required maxlength="30">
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
                        <p>Only for College graduates. If you are employed or self-employed, both job title and company are required.</p>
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
                        <div class="field full">
                            <label for="employer_name">Employer / company</label>
                            <input class="input" type="text" id="employer_name" name="employer_name" value="<?= e($data['employer_name']) ?>">
                            <?php if (isset($errors['employer_name'])): ?><span class="error"><?= e($errors['employer_name']) ?></span><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="form-actions split">
                    <a class="btn btn-ghost" href="<?= e(app_url('alumni/index.php')) ?>">Cancel</a>
                    <button class="btn btn-primary" type="submit">Add education level</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../../app/views/public-footer.php'; ?>
