<?php
declare(strict_types=1);

function record_input_from_post(): array
{
    return [
        'last_name'         => capitalize_name(post('last_name')),
        'first_name'        => capitalize_name(post('first_name')),
        'middle_name'       => capitalize_name(post('middle_name')),
        'suffix'            => post('suffix'),
        'gender'            => post('gender'),
        'civil_status'      => post('civil_status'),
        'date_of_birth'     => post('date_of_birth'),
        'street_address'    => post('street_address'),
        'city_name'         => post('city_name'),
        'state_name'        => post('state_name'),
        'zip_code'          => post('zip_code'),
        'country_code'      => strtoupper(post('country_code')),
        'country_name'      => post('country_name'),
        'contact_country'   => strtoupper(post('contact_country')),
        'contact_number'    => post('contact_number'),
        'email'             => strtolower(post('email')),
        'school_id'         => post('school_id'),
        'education_level'   => post('education_level'),
        'grade_level'       => post('grade_level'),
        'strand'            => post('strand'),
        'course'            => post('course'),
        'year_graduated'    => post('year_graduated'),
        'graduation_period' => post('graduation_period'),
        'employment_status' => post('employment_status'),
        'job_title'         => post('job_title'),
        'employer_name'     => post('employer_name'),
    ];
}

/** Blanks conditional fields that do not apply to the chosen education level. */
function normalize_record(array $data): array
{
    $data = normalize_location($data);
    $data['first_name'] = capitalize_name((string) $data['first_name']);
    $data['middle_name'] = capitalize_name((string) $data['middle_name']);
    $data['last_name'] = capitalize_name((string) $data['last_name']);
    $level = $data['education_level'] ?? '';
    $rules = level_field_rules()[$level] ?? null;

    if ($rules === null) {
        return $data;
    }
    if (!$rules['grade']) {
        $data['grade_level'] = '';
    }
    if (!$rules['strand']) {
        $data['strand'] = '';
    }
    if (!$rules['course']) {
        $data['course'] = '';
    } else {
        $data['course'] = canonical_course((string) $data['course']) ?? '';
    }
    if (!$rules['period']) {
        $data['graduation_period'] = '';
    }
    if ($level !== 'College') {
        $data['employment_status'] = '';
        $data['job_title'] = '';
        $data['employer_name'] = '';
    }

    return $data;
}

function validate_personal_info(array $data, bool $lenient = false): array
{
    $errors = [];
    $hasFirst = $data['first_name'] !== '';
    $hasLast = $data['last_name'] !== '';

    if ($hasLast && mb_strlen($data['last_name']) > 100) {
        $errors['last_name'] = 'Last name is too long.';
    }
    if ($hasFirst && mb_strlen($data['first_name']) > 100) {
        $errors['first_name'] = 'First name is too long.';
    }
    if (!$lenient) {
        if (!$hasLast) {
            $errors['last_name'] = 'Last name is required.';
        }
        if (!$hasFirst) {
            $errors['first_name'] = 'First name is required.';
        }
    } elseif (!$hasFirst && !$hasLast) {
        $errors['first_name'] = 'A name is required.';
    }

    if ($data['middle_name'] === '') {
        $errors['middle_name'] = 'Middle name is required.';
    } elseif (mb_strlen($data['middle_name']) > 100) {
        $errors['middle_name'] = 'Middle name is too long.';
    }
    if (mb_strlen($data['suffix']) > 20) {
        $errors['suffix'] = 'Suffix is too long.';
    }

    if ($data['gender'] !== '') {
        if (!in_array($data['gender'], gender_options(), true)) {
            $errors['gender'] = 'Please choose a gender.';
        }
    } elseif (!$lenient) {
        $errors['gender'] = 'Please choose a gender.';
    }
    if ($data['civil_status'] !== '' && !in_array($data['civil_status'], civil_status_options(), true)) {
        $errors['civil_status'] = 'Please choose a valid civil status.';
    }

    $date = DateTimeImmutable::createFromFormat('Y-m-d', $data['date_of_birth']);
    if ($data['date_of_birth'] === '' || $date === false || $date->format('Y-m-d') !== $data['date_of_birth']) {
        $errors['date_of_birth'] = 'Please enter a valid date of birth.';
    } elseif ($date > new DateTimeImmutable('today')) {
        $errors['date_of_birth'] = 'Date of birth cannot be in the future.';
    } elseif ((int) $date->format('Y') < 1900) {
        $errors['date_of_birth'] = 'Please enter a valid date of birth.';
    }

    $errors += $lenient ? validate_location_relaxed($data) : validate_location($data);

    $dialCountry = null;
    if (($data['contact_country'] ?? '') !== '') {
        $dialCountry = dial_code_country($data['contact_country']);
        if ($dialCountry === null) {
            $errors['contact_country'] = 'Please choose a valid country code.';
        }
    }

    if ($data['contact_number'] === '') {
        if (!$lenient) {
            $errors['contact_number'] = 'Contact number is required.';
        }
    } elseif ($dialCountry !== null) {
        $local = preg_replace('/\D/', '', $data['contact_number']);
        $dial = preg_replace('/\D/', '', (string) $dialCountry['phone_code']);
        $total = strlen($dial) + strlen($local);
        if (strlen($local) < 6 || strlen($local) > 12 || $total < 7 || $total > 15) {
            $errors['contact_number'] = 'Enter a valid number without the country code.';
        }
    } elseif (!preg_match('/^[0-9+()\-\s]{7,20}$/', $data['contact_number'])) {
        $errors['contact_number'] = 'Please enter a valid contact number.';
    }

    return $errors;
}

/** Location checks for imports, where only a free-text address may be supplied. */
function validate_location_relaxed(array $data): array
{
    $errors = [];
    $countryCode = trim((string) ($data['country_code'] ?? ''));

    if (mb_strlen(trim((string) ($data['street_address'] ?? ''))) > 255) {
        $errors['street_address'] = 'Street address / barangay is too long.';
    }
    if (mb_strlen(trim((string) ($data['state_name'] ?? ''))) > 150) {
        $errors['state_name'] = 'State / province / region is too long.';
    }
    if (mb_strlen(trim((string) ($data['city_name'] ?? ''))) > 150) {
        $errors['city_name'] = 'City / municipality is too long.';
    }
    if (mb_strlen(trim((string) ($data['zip_code'] ?? ''))) > 20) {
        $errors['zip_code'] = 'Postal code is too long.';
    }
    if ($countryCode !== '' && location_country($countryCode) === null) {
        $errors['country_code'] = 'Please select a country from the list.';
    }

    return $errors;
}

function validate_education_info(array $data, bool $schoolIdRequired = true, bool $lenient = false): array
{
    $errors = [];
    $level = $data['education_level'];
    $rules = level_field_rules()[$level] ?? null;

    if ($rules === null) {
        $errors['education_level'] = 'Please choose an education level.';
        return $errors;
    }

    if ($data['school_id'] === '') {
        if ($schoolIdRequired) {
            $errors['school_id'] = 'School ID is required.';
        }
    } elseif (mb_strlen($data['school_id']) > 30) {
        $errors['school_id'] = 'School ID is too long.';
    }

    $maxYear = (int) date('Y') + 1;
    $year = (int) $data['year_graduated'];
    if ($data['year_graduated'] === '' || !ctype_digit($data['year_graduated'])) {
        $errors['year_graduated'] = 'Year graduated is required.';
    } elseif ($year < 1950 || $year > $maxYear) {
        $errors['year_graduated'] = 'Year graduated must be between 1950 and ' . $maxYear . '.';
    }

    if ($rules['grade']) {
        $allowed = grade_level_options()[$level] ?? [];
        if ($data['grade_level'] === '') {
            if (!$lenient) {
                $errors['grade_level'] = 'Grade level is required.';
            }
        } elseif (!in_array($data['grade_level'], $allowed, true)) {
            $errors['grade_level'] = 'Please choose a valid grade level.';
        }
    }

    if ($rules['strand']) {
        if ($data['strand'] === '') {
            if (!$lenient) {
                $errors['strand'] = 'Strand is required.';
            }
        } elseif (!in_array($data['strand'], strand_options(), true)) {
            $errors['strand'] = 'Please choose a valid strand.';
        }
    }

    if ($rules['course']) {
        if ($data['course'] === '') {
            if (!$lenient) {
                $errors['course'] = 'Course / program is required.';
            }
        } elseif (canonical_course($data['course']) === null) {
            $errors['course'] = 'Please select a course from the official program list.';
        }
    }

    if ($rules['period']) {
        if ($data['graduation_period'] === '') {
            if (!$lenient) {
                $errors['graduation_period'] = 'Graduation period is required.';
            }
        } elseif (!in_array($data['graduation_period'], graduation_periods(), true)) {
            $errors['graduation_period'] = 'Please choose a valid graduation period.';
        }
    }

    return $errors;
}

function validate_employment_info(array $data, bool $lenient = false): array
{
    $errors = [];
    if (($data['education_level'] ?? '') !== 'College') {
        return $errors;
    }

    if ($data['employment_status'] !== '' && !in_array($data['employment_status'], employment_status_options(), true)) {
        $errors['employment_status'] = 'Please choose a valid employment status.';
    }
    if ($lenient) {
        if (mb_strlen($data['job_title']) > 100) {
            $errors['job_title'] = 'Job title is too long.';
        }
        if (mb_strlen($data['employer_name']) > 150) {
            $errors['employer_name'] = 'Employer name is too long.';
        }
        return $errors;
    }

    $hasDetails = $data['job_title'] !== '' || $data['employer_name'] !== '';
    $employed = in_array($data['employment_status'], ['Employed', 'Self-employed'], true);
    if ($data['employment_status'] === '' && $hasDetails) {
        $errors['employment_status'] = 'Please choose an employment status.';
    }
    if ($employed || $hasDetails) {
        if ($data['job_title'] === '') {
            $errors['job_title'] = 'Job title is required when you are employed.';
        }
        if ($data['employer_name'] === '') {
            $errors['employer_name'] = 'Company / employer is required when you are employed.';
        }
    }
    if (mb_strlen($data['job_title']) > 100) {
        $errors['job_title'] = 'Job title is too long.';
    }
    if (mb_strlen($data['employer_name']) > 150) {
        $errors['employer_name'] = 'Employer name is too long.';
    }

    return $errors;
}

function validate_record(array $data, bool $includePersonal = true, bool $schoolIdRequired = true, bool $lenient = false): array
{
    $errors = [];
    if ($includePersonal) {
        $errors += validate_personal_info($data, $lenient);
    }
    $errors += validate_education_info($data, $schoolIdRequired, $lenient);
    $errors += validate_employment_info($data, $lenient);

    return $errors;
}

function record_exists_for_level(string $email, string $level, int $excludeId = 0): bool
{
    $count = db_value(
        'SELECT COUNT(*) FROM alumni WHERE email = ? AND education_level = ? AND id <> ?',
        [$email, $level, $excludeId],
        0
    );
    return (int) $count > 0;
}

function account_id_for_email(string $email): ?int
{
    $value = db_value('SELECT id FROM alumni_accounts WHERE email = ?', [$email]);
    return $value === null ? null : (int) $value;
}

/** Finds another record with the same School ID and education level. */
function school_id_conflict(string $schoolId, string $level, int $excludeId = 0): ?array
{
    return db_one(
        'SELECT * FROM alumni WHERE school_id = ? AND education_level = ? AND id <> ? ORDER BY id LIMIT 1',
        [trim($schoolId), $level, $excludeId]
    );
}

/** Key that treats Gmail dot/plus aliases as the same mailbox. */
function email_alias_key(string $email): string
{
    $email = strtolower(trim($email));
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
        return $email;
    }
    [$local, $domain] = $parts;
    if ($domain === 'gmail.com' || $domain === 'googlemail.com') {
        $plus = strpos($local, '+');
        if ($plus !== false) {
            $local = substr($local, 0, $plus);
        }
        return str_replace('.', '', $local) . '@gmail.com';
    }
    return $email;
}

/** An existing account that uses an alias of this email address, or null. */
function alias_account_email(string $email): ?string
{
    $email = strtolower(trim($email));
    $key = email_alias_key($email);
    foreach (db_all('SELECT email FROM alumni_accounts') as $row) {
        $existing = strtolower((string) $row['email']);
        if ($existing !== $email && email_alias_key($existing) === $key) {
            return (string) $row['email'];
        }
    }
    return null;
}

/**
 * Finds another record for the same person (same name and birth date) under a
 * different email address — already claimed by an account or still unclaimed.
 * The returned row carries has_account so callers can word the message.
 */
function claimed_identity_conflict(array $data): ?array
{
    $email = strtolower(trim((string) ($data['email'] ?? '')));
    $params = [
        $data['first_name'],
        $data['last_name'],
        $data['date_of_birth'],
    ];
    $emailFilter = '';
    if ($email !== '') {
        $emailFilter = " AND COALESCE(a.email, '') <> ?";
        $params[] = $email;
    }

    return db_one(
        "SELECT a.*, EXISTS (SELECT 1 FROM alumni_accounts acc WHERE acc.email = a.email) AS has_account
         FROM alumni a
         WHERE a.first_name = ? AND a.last_name = ? AND a.date_of_birth = ?" . $emailFilter . "
         ORDER BY has_account DESC, a.id ASC
         LIMIT 1",
        $params
    );
}

function insert_record(array $data, string $addedBy): int
{
    $data = normalize_record($data);
    $now = date('Y-m-d H:i:s');
    $hasEmployment = $data['education_level'] === 'College'
        && ($data['employment_status'] !== '' || $data['job_title'] !== '' || $data['employer_name'] !== '');

    db_run(
        'INSERT INTO alumni
            (reference_no, last_name, first_name, middle_name, suffix, gender, civil_status,
             date_of_birth, street_address, city_name, state_name, zip_code, country_code, country_name,
             contact_number, email, school_id, education_level,
             grade_level, strand, course, year_graduated, graduation_period, employment_status,
             job_title, employer_name, employment_updated_at, added_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            generate_reference_no(),
            $data['last_name'],
            $data['first_name'],
            $data['middle_name'] !== '' ? $data['middle_name'] : null,
            $data['suffix'] !== '' ? $data['suffix'] : null,
            $data['gender'],
            $data['civil_status'] !== '' ? $data['civil_status'] : null,
            $data['date_of_birth'],
            $data['street_address'] !== '' ? $data['street_address'] : null,
            $data['city_name'] !== '' ? $data['city_name'] : null,
            $data['state_name'] !== '' ? $data['state_name'] : null,
            $data['zip_code'] !== '' ? $data['zip_code'] : null,
            $data['country_code'] !== '' ? $data['country_code'] : null,
            $data['country_name'] !== '' ? $data['country_name'] : null,
            $data['contact_number'] !== '' ? $data['contact_number'] : null,
            $data['email'] !== '' ? $data['email'] : null,
            $data['school_id'] !== '' ? $data['school_id'] : null,
            $data['education_level'],
            $data['grade_level'] !== '' ? $data['grade_level'] : null,
            $data['strand'] !== '' ? $data['strand'] : null,
            $data['course'] !== '' ? $data['course'] : null,
            (int) $data['year_graduated'],
            $data['graduation_period'] !== '' ? $data['graduation_period'] : null,
            $data['employment_status'] !== '' ? $data['employment_status'] : null,
            $data['job_title'] !== '' ? $data['job_title'] : null,
            $data['employer_name'] !== '' ? $data['employer_name'] : null,
            $hasEmployment ? $now : null,
            $addedBy,
            $now,
        ]
    );

    return (int) db()->lastInsertId();
}

/** Updates the shared personal fields on every record of the account email. */
function update_shared_personal(
    string $email,
    array $oldPersonal,
    array $newPersonal,
    ?int $accountId,
    string $editedBy,
    ?int $adminId = null,
    ?int $recordId = null
): void {
    $newPersonal = normalize_location($newPersonal);
    $newPersonal['first_name'] = capitalize_name((string) $newPersonal['first_name']);
    $newPersonal['middle_name'] = capitalize_name((string) $newPersonal['middle_name']);
    $newPersonal['last_name'] = capitalize_name((string) $newPersonal['last_name']);
    $where = $email !== '' ? 'WHERE email = ?' : ($recordId !== null ? 'WHERE id = ?' : '');
    if ($where === '') {
        return;
    }
    db_run(
        'UPDATE alumni SET last_name = ?, first_name = ?, middle_name = ?, suffix = ?,
            gender = ?, civil_status = ?, date_of_birth = ?, street_address = ?, city_name = ?,
            state_name = ?, zip_code = ?, country_code = ?, country_name = ?, contact_number = ?
         ' . $where,
        [
            $newPersonal['last_name'],
            $newPersonal['first_name'],
            $newPersonal['middle_name'] !== '' ? $newPersonal['middle_name'] : null,
            $newPersonal['suffix'] !== '' ? $newPersonal['suffix'] : null,
            $newPersonal['gender'],
            $newPersonal['civil_status'] !== '' ? $newPersonal['civil_status'] : null,
            $newPersonal['date_of_birth'],
            $newPersonal['street_address'] !== '' ? $newPersonal['street_address'] : null,
            $newPersonal['city_name'] !== '' ? $newPersonal['city_name'] : null,
            $newPersonal['state_name'] !== '' ? $newPersonal['state_name'] : null,
            $newPersonal['zip_code'] !== '' ? $newPersonal['zip_code'] : null,
            $newPersonal['country_code'] !== '' ? $newPersonal['country_code'] : null,
            $newPersonal['country_name'] !== '' ? $newPersonal['country_name'] : null,
            $newPersonal['contact_number'] !== '' ? $newPersonal['contact_number'] : null,
            $email !== '' ? $email : (int) $recordId,
        ]
    );

    record_changes(
        $accountId,
        $email,
        $email !== '' ? null : $recordId,
        $oldPersonal,
        $newPersonal,
        personal_field_labels(),
        $editedBy,
        $adminId
    );
}

/** Updates one education record (education + employment + picture). */
function update_education_record(
    array $oldRecord,
    array $newData,
    ?string $newPicture,
    ?int $accountId,
    string $editedBy,
    ?int $adminId = null
): void {
    $newData = normalize_record($newData);

    $employmentChanged = (string) ($oldRecord['employment_status'] ?? '') !== $newData['employment_status']
        || (string) ($oldRecord['job_title'] ?? '') !== $newData['job_title']
        || (string) ($oldRecord['employer_name'] ?? '') !== $newData['employer_name'];

    $employmentUpdatedAt = $oldRecord['employment_updated_at'];
    if ($employmentChanged) {
        $employmentUpdatedAt = date('Y-m-d H:i:s');
    }
    if ($newData['education_level'] !== 'College') {
        $employmentUpdatedAt = null;
    }

    db_run(
        'UPDATE alumni SET school_id = ?, education_level = ?, grade_level = ?, strand = ?, course = ?,
            year_graduated = ?, graduation_period = ?, profile_picture = ?,
            employment_status = ?, job_title = ?, employer_name = ?, employment_updated_at = ?
         WHERE id = ?',
        [
            $newData['school_id'] !== '' ? $newData['school_id'] : null,
            $newData['education_level'],
            $newData['grade_level'] !== '' ? $newData['grade_level'] : null,
            $newData['strand'] !== '' ? $newData['strand'] : null,
            $newData['course'] !== '' ? $newData['course'] : null,
            (int) $newData['year_graduated'],
            $newData['graduation_period'] !== '' ? $newData['graduation_period'] : null,
            $newPicture,
            $newData['employment_status'] !== '' ? $newData['employment_status'] : null,
            $newData['job_title'] !== '' ? $newData['job_title'] : null,
            $newData['employer_name'] !== '' ? $newData['employer_name'] : null,
            $employmentUpdatedAt,
            (int) $oldRecord['id'],
        ]
    );

    record_changes(
        $accountId,
        (string) ($oldRecord['email'] ?? ''),
        (int) $oldRecord['id'],
        $oldRecord,
        $newData,
        education_field_labels() + employment_field_labels(),
        $editedBy,
        $adminId
    );
}
