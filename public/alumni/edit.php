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
    flash('info', 'Please add an education level first.');
    redirect('alumni/add-level.php');
}

$errors = [];
$data = is_post() ? record_input_from_post() : $personal;
$data['email'] = $email;
if (!is_post() && ($data['contact_country'] ?? '') === '') {
    $data['contact_country'] = 'PH';
}

$lastNameEditable = ($data['gender'] ?? '') === 'Female' && ($data['civil_status'] ?? '') === 'Married';
if (is_post()) {
    $data['first_name'] = (string) ($personal['first_name'] ?? '');
    $data['middle_name'] = (string) ($personal['middle_name'] ?? '');
    if (!$lastNameEditable) {
        $data['last_name'] = (string) ($personal['last_name'] ?? '');
    }
}

if (is_post()) {
    verify_csrf();
    $errors = validate_personal_info($data);
    if ($data['contact_country'] === '') {
        $errors['contact_country'] = 'Please choose your country code.';
    }

    if ($errors === []) {
        $dialCountry = dial_code_country($data['contact_country']);
        if ($dialCountry !== null) {
            $data['contact_number'] = '+' . $dialCountry['phone_code'] . ' '
                . preg_replace('/\D/', '', $data['contact_number']);
        }
        update_shared_personal($email, $personal, $data, (int) $account['id'], 'Alumni');
        flash('success', 'Your personal information was updated on all of your records.');
        redirect('alumni/index.php');
    }
}

$pageTitle = 'Edit Personal Information';
$activeNav = 'records';
require __DIR__ . '/../../app/views/public-header.php';
?>

<section class="page-hero">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(app_url('index.php')) ?>">Home</a><span>/</span>
            <a href="<?= e(app_url('alumni/index.php')) ?>">My Records</a><span>/</span>
            <span>Edit personal information</span>
        </nav>
        <h1>Edit personal information</h1>
        <p>These details are shared by all education records under <?= e($email) ?>.</p>
    </div>
</section>

<section class="page-section">
    <div class="container" style="max-width: 940px;">
        <form class="form-card" method="post" action="<?= e(app_url('alumni/edit.php')) ?>" novalidate>
            <?= csrf_field() ?>

            <div class="form-section">
                <div class="form-section-head">
                    <h2>Personal details</h2>
                    <p>Changes are applied to every record saved under your email and are written to the edit history.</p>
                </div>

                <div class="form-grid">
                    <div class="field">
                        <label for="first_name">First name <span class="req">*</span></label>
                        <input class="input <?= isset($errors['first_name']) ? 'has-error' : '' ?>" type="text" id="first_name" name="first_name" value="<?= e($data['first_name']) ?>" required autocomplete="given-name" readonly>
                        <?php if (isset($errors['first_name'])): ?><span class="error"><?= e($errors['first_name']) ?></span><?php endif; ?>
                    </div>
                    <div class="field">
                        <label for="last_name">Last name <span class="req">*</span></label>
                        <input class="input <?= isset($errors['last_name']) ? 'has-error' : '' ?>" type="text" id="last_name" name="last_name" value="<?= e($data['last_name']) ?>" required autocomplete="family-name" <?= $lastNameEditable ? '' : 'readonly' ?>>
                        <?php if (!$lastNameEditable): ?>
                            <span class="hint">Last name can be changed only when Gender is Female and Civil status is Married. Contact the alumni office for other corrections.</span>
                        <?php else: ?>
                            <span class="hint">You may update your last name after marriage.</span>
                        <?php endif; ?>
                        <?php if (isset($errors['last_name'])): ?><span class="error"><?= e($errors['last_name']) ?></span><?php endif; ?>
                    </div>
                    <div class="field">
                        <label for="middle_name">Middle name <span class="req">*</span></label>
                        <input class="input <?= isset($errors['middle_name']) ? 'has-error' : '' ?>" type="text" id="middle_name" name="middle_name" value="<?= e($data['middle_name']) ?>" required autocomplete="additional-name" readonly>
                        <span class="hint">First and middle names cannot be edited here. Contact the alumni office for corrections.</span>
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
                    require BASE_PATH . '/app/views/phone-field.php';
                    ?>
                    <?php
                    $locationData = $data;
                    $locationErrors = $errors;
                    require BASE_PATH . '/app/views/location-selector.php';
                    ?>
                    <div class="field full">
                        <label>Email address</label>
                        <input class="input" type="email" value="<?= e($email) ?>" readonly disabled>
                        <span class="hint">Your email address is the identifier of your account and cannot be changed here. Contact the alumni office if it needs to be updated.</span>
                    </div>
                </div>
            </div>

            <div class="form-actions split">
                <a class="btn btn-ghost" href="<?= e(app_url('alumni/index.php')) ?>">Cancel</a>
                <button class="btn btn-primary" type="submit">Save personal information</button>
            </div>
        </form>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var gender = document.getElementById('gender');
    var civilStatus = document.getElementById('civil_status');
    var lastName = document.getElementById('last_name');
    if (!gender || !civilStatus || !lastName) return;
    var toggle = function () {
        lastName.readOnly = !(gender.value === 'Female' && civilStatus.value === 'Married');
    };
    gender.addEventListener('change', toggle);
    civilStatus.addEventListener('change', toggle);
    toggle();
});
</script>

<?php require __DIR__ . '/../../app/views/public-footer.php'; ?>
