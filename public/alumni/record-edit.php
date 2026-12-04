<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$account = require_alumni();
$email = $account['email'];
$id = query_int('id', 0);

$record = db_one('SELECT * FROM alumni WHERE id = ? AND email = ?', [$id, $email]);
if ($record === null) {
    flash('error', 'That record could not be found under your account.');
    redirect('alumni/index.php');
}

$errors = [];
$schoolIdRequired = (string) ($record['school_id'] ?? '') !== '';
$data = is_post() ? record_input_from_post() : $record;
$data['email'] = $email;

if (is_post()) {
    verify_csrf();
    $errors = validate_education_info($data, $schoolIdRequired) + validate_employment_info($data);

    if ($data['education_level'] !== $record['education_level']
        && record_exists_for_level($email, $data['education_level'], $id)) {
        $errors['education_level'] = 'You already have a ' . $data['education_level'] . ' record. Edit that record instead.';
    }

    if ($data['school_id'] !== '' && !isset($errors['school_id'])
        && school_id_conflict($data['school_id'], $data['education_level'], $id) !== null) {
        $errors['school_id'] = 'This School ID is already on file for that education level. Please contact the alumni office if you believe this is an error.';
    }

    if ($errors === []) {
        update_education_record($record, $data, $record['profile_picture'], (int) $account['id'], 'Alumni');
        flash('success', 'Your ' . $data['education_level'] . ' record was updated.');
        redirect('alumni/index.php');
    }
}

$pageTitle = 'Edit Education Record';
$activeNav = 'records';
require __DIR__ . '/../../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span>
            <a href="<?= e(app_url('alumni/index.php')) ?>">My Records</a><span>/</span>
            <span>Edit education record</span>
        </nav>
        <h1>Edit <?= e($record['education_level']) ?> record</h1>
        <p>Reference <?= e($record['reference_no']) ?> &middot; School ID <?= e($record['school_id']) ?></p>
    </div>
</section>

<section class="page-section">
    <div class="container" style="max-width: 960px;">
        <form class="form-card" method="post" action="<?= e(app_url('alumni/record-edit.php?id=' . (int) $record['id'])) ?>" novalidate>
            <?= csrf_field() ?>

            <div class="form-section">
                <div class="form-section-head">
                    <h2>Education details</h2>
                    <p>Only this record is changed. Personal information is edited on a separate page.</p>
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
                        <label for="school_id">School ID <?php if ($schoolIdRequired): ?><span class="req">*</span><?php endif; ?></label>
                        <input class="input <?= isset($errors['school_id']) ? 'has-error' : '' ?>" type="text" id="school_id" name="school_id" value="<?= e($data['school_id']) ?>" <?= $schoolIdRequired ? 'required' : '' ?> maxlength="30" placeholder="<?= $schoolIdRequired ? '' : 'Leave empty if unknown' ?>">
                        <?php if (!$schoolIdRequired): ?><span class="hint">Optional. Your record has no ID on file.</span><?php endif; ?>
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
                        <input class="input" type="text" id="job_title" name="job_title" value="<?= e($data['job_title']) ?>" placeholder="e.g. Software Developer">
                        <?php if (isset($errors['job_title'])): ?><span class="error"><?= e($errors['job_title']) ?></span><?php endif; ?>
                    </div>
                    <div class="field full">
                        <label for="employer_name">Employer / company</label>
                        <input class="input" type="text" id="employer_name" name="employer_name" value="<?= e($data['employer_name']) ?>" placeholder="e.g. Aklan Digital Solutions">
                        <?php if (isset($errors['employer_name'])): ?><span class="error"><?= e($errors['employer_name']) ?></span><?php endif; ?>
                    </div>
                    <?php if (!empty($record['employment_updated_at'])): ?>
                        <div class="field full">
                            <span class="hint">Your job details were last changed on <?= e(format_datetime($record['employment_updated_at'])) ?>.</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-actions split">
                <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
                    <a class="btn btn-ghost" href="<?= e(app_url('alumni/index.php')) ?>">Cancel</a>
                    <a class="btn btn-ghost" href="<?= e(app_url('alumni/history.php?record=' . (int) $record['id'])) ?>">Record history</a>
                </div>
                <button class="btn btn-primary" type="submit">Save record</button>
            </div>
        </form>
    </div>
</section>

<?php require __DIR__ . '/../../app/views/public-footer.php'; ?>
