<?php
declare(strict_types=1);

/**
 * Profile claiming without a student ID.
 *
 * A record at any education level can be claimed automatically when birthdate,
 * level, graduation year, the College course or Senior High strand (when given)
 * and a fuzzy name match all line up, and the email entered is the email
 * already on the unclaimed record. Anything else becomes a manual request
 * reviewed by an administrator, who can then send a one-time link.
 */

const CLAIM_NAME_THRESHOLD = 0.82;
const CLAIM_TOKEN_TTL_DAYS = 7;
const CLAIM_DOCUMENT_MAX_BYTES = 5 * 1024 * 1024;

function claim_input_from_post(): array
{
    return [
        'first_name'      => capitalize_name(post('first_name')),
        'middle_name'     => capitalize_name(post('middle_name')),
        'last_name'       => capitalize_name(post('last_name')),
        'suffix'          => post('suffix'),
        'date_of_birth'   => post('date_of_birth'),
        'education_level' => post('education_level'),
        'course'          => post('course'),
        'strand'          => post('strand'),
        'year_graduated'  => post('year_graduated'),
        'student_id_hint' => post('student_id_hint'),
        'email'           => strtolower(post('email')),
        'contact_country' => strtoupper(post('contact_country')),
        'contact_number'  => post('contact_number'),
        'notes'           => trim((string) ($_POST['notes'] ?? '')),
    ];
}

function claim_validate(array $data, bool $requirePassword = false, bool $requireCourse = true): array
{
    $errors = [];

    if ($data['first_name'] === '') {
        $errors['first_name'] = 'First name is required.';
    } elseif (mb_strlen($data['first_name']) > 100) {
        $errors['first_name'] = 'First name is too long.';
    }
    if ($data['last_name'] === '') {
        $errors['last_name'] = 'Last name is required.';
    } elseif (mb_strlen($data['last_name']) > 100) {
        $errors['last_name'] = 'Last name is too long.';
    }
    if ($data['middle_name'] === '') {
        $errors['middle_name'] = 'Middle name is required.';
    } elseif (mb_strlen($data['middle_name']) > 100) {
        $errors['middle_name'] = 'Middle name is too long.';
    }
    if (mb_strlen($data['suffix']) > 20) {
        $errors['suffix'] = 'Suffix is too long.';
    }

    $date = DateTimeImmutable::createFromFormat('Y-m-d', $data['date_of_birth']);
    if ($data['date_of_birth'] === '' || $date === false || $date->format('Y-m-d') !== $data['date_of_birth']) {
        $errors['date_of_birth'] = 'Please enter a valid date of birth.';
    } elseif ($date > new DateTimeImmutable('today')) {
        $errors['date_of_birth'] = 'Date of birth cannot be in the future.';
    } elseif ((int) $date->format('Y') < 1900) {
        $errors['date_of_birth'] = 'Please enter a valid date of birth.';
    }

    $level = (string) ($data['education_level'] ?? '');
    if (!in_array($level, education_levels(), true)) {
        $errors['education_level'] = 'Please choose your education level.';
    }

    if (in_array($level, ['College', 'Postgraduate'], true) && $data['course'] === '') {
        if ($requireCourse) {
            $errors['course'] = 'Please select your course from the official list.';
        }
    } elseif ($data['course'] !== '' && canonical_course($data['course']) === null) {
        $errors['course'] = 'Please select a course from the official program list.';
    }

    $strand = trim((string) ($data['strand'] ?? ''));
    if (mb_strlen($strand) > 100) {
        $errors['strand'] = 'Strand is too long.';
    } elseif ($strand !== '' && $level === 'Senior High School' && !in_array($strand, strand_options(), true)) {
        $errors['strand'] = 'Please choose a strand from the list.';
    }

    $maxYear = (int) date('Y') + 1;
    if ($data['year_graduated'] === '' || !ctype_digit($data['year_graduated'])) {
        $errors['year_graduated'] = 'Year graduated is required.';
    } elseif ((int) $data['year_graduated'] < 1950 || (int) $data['year_graduated'] > $maxYear) {
        $errors['year_graduated'] = 'Year graduated must be between 1950 and ' . $maxYear . '.';
    }

    if (mb_strlen($data['student_id_hint']) > 30) {
        $errors['student_id_hint'] = 'School ID is too long.';
    }

    if ($data['email'] === '' || !filter_var($data['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($data['email']) > 150) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    $contactCountry = strtoupper(trim((string) ($data['contact_country'] ?? '')));
    $dialCountry = $contactCountry !== '' ? dial_code_country($contactCountry) : null;
    if ($contactCountry === '') {
        $errors['contact_country'] = 'Please choose your country code.';
    } elseif ($dialCountry === null) {
        $errors['contact_country'] = 'Please choose a valid country code.';
    }

    if ($data['contact_number'] === '') {
        $errors['contact_number'] = 'Contact number is required.';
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
    if (mb_strlen($data['notes']) > 1000) {
        $errors['notes'] = 'Please keep your note under 1,000 characters.';
    }

    if ($requirePassword) {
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
    }

    return $errors;
}

/** Lowercase, strip accents/punctuation and collapse spaces for comparison. */
function claim_clean_name(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted !== false) {
            $value = $converted;
        }
    }
    $value = mb_strtolower($value);
    $value = (string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $value);

    return trim((string) preg_replace('/\s+/u', ' ', $value));
}

/** 0.0–1.0 similarity that tolerates typos, spacing and punctuation. */
function claim_similarity(string $left, string $right): float
{
    $left = claim_clean_name($left);
    $right = claim_clean_name($right);
    if ($left === '' || $right === '') {
        return 0.0;
    }
    if ($left === $right) {
        return 1.0;
    }
    if (str_replace(' ', '', $left) === str_replace(' ', '', $right)) {
        return 0.98;
    }

    $max = max(strlen($left), strlen($right));
    $levenshtein = $max > 0 ? 1 - (levenshtein($left, $right) / $max) : 0.0;
    similar_text($left, $right, $percent);

    return max(0.0, min(1.0, max($levenshtein, $percent / 100)));
}

/** First names often differ by an extra or shortened given name. */
function claim_first_name_similarity(string $left, string $right): float
{
    $score = claim_similarity($left, $right);
    $leftTokens = explode(' ', claim_clean_name($left));
    $rightTokens = explode(' ', claim_clean_name($right));

    if ($leftTokens[0] !== '' && $leftTokens[0] === $rightTokens[0]) {
        $score = max($score, 0.9);
    }

    return $score;
}

function claim_record_score(array $data, array $record): float
{
    $last = claim_similarity($data['last_name'], (string) $record['last_name']);
    $first = claim_first_name_similarity($data['first_name'], (string) $record['first_name']);
    $score = 0.55 * $last + 0.45 * $first;

    $inputMiddle = claim_clean_name((string) ($data['middle_name'] ?? ''));
    $recordMiddle = claim_clean_name((string) ($record['middle_name'] ?? ''));
    if ($inputMiddle !== '' && $recordMiddle !== '') {
        $middle = claim_similarity($inputMiddle, $recordMiddle);
        $score = 0.50 * $last + 0.40 * $first + 0.10 * $middle;
    }

    return $score;
}

/**
 * Matches the submitted biography against unclaimed records at the chosen
 * education level. Returns status: match | email_mismatch | ambiguous | none.
 */
function claim_find_match(array $data): array
{
    $level = (string) ($data['education_level'] ?? '');
    $year = (int) ($data['year_graduated'] ?? 0);
    $dateOfBirth = (string) ($data['date_of_birth'] ?? '');

    $empty = [
        'status'       => 'none',
        'record'       => null,
        'score'        => 0.0,
        'masked_email' => '',
    ];
    if (!in_array($level, education_levels(), true) || $year <= 0 || $dateOfBirth === '') {
        return $empty;
    }

    $where = 'a.education_level = ?
              AND a.year_graduated = ?
              AND a.date_of_birth = ?
              AND NOT EXISTS (SELECT 1 FROM alumni_accounts acc WHERE acc.email = a.email)';
    $params = [$level, $year, $dateOfBirth];

    if (in_array($level, ['College', 'Postgraduate'], true)) {
        $course = canonical_course((string) ($data['course'] ?? ''));
        if ($course === null) {
            return $empty;
        }
        $where .= ' AND a.course = ?';
        $params[] = $course;
    } elseif ($level === 'Senior High School') {
        $strand = trim((string) ($data['strand'] ?? ''));
        if ($strand !== '') {
            $where .= ' AND a.strand = ?';
            $params[] = $strand;
        }
    }

    $rows = db_all(
        'SELECT a.* FROM alumni a WHERE ' . $where . ' ORDER BY a.id ASC',
        $params
    );
    if ($rows === []) {
        return $empty;
    }

    $scored = [];
    foreach ($rows as $row) {
        $score = claim_record_score($data, $row);
        if ($score >= CLAIM_NAME_THRESHOLD) {
            $scored[] = ['record' => $row, 'score' => $score];
        }
    }
    if ($scored === []) {
        return $empty;
    }

    usort($scored, static fn (array $a, array $b) => $b['score'] <=> $a['score']);
    if (count($scored) > 1
        && abs($scored[0]['score'] - $scored[1]['score']) < 0.02
        && strcasecmp((string) $scored[0]['record']['email'], (string) $scored[1]['record']['email']) !== 0) {
        return ['status' => 'ambiguous', 'record' => $scored[0]['record'], 'score' => $scored[0]['score'], 'masked_email' => ''];
    }

    $best = $scored[0];
    $emailMatches = strcasecmp(trim((string) $best['record']['email']), trim((string) $data['email'])) === 0;

    return [
        'status'       => $emailMatches ? 'match' : 'email_mismatch',
        'record'       => $best['record'],
        'score'        => $best['score'],
        'masked_email' => masked_email((string) $best['record']['email']),
    ];
}

/** Pending OTP payload that claims one specific alumni row. */
function claim_otp_payload(array $data, array $record, string $password): array
{
    $payload = $data;
    $payload['course'] = canonical_course((string) $data['course']) ?? (string) $record['course'];
    $payload['education_level'] = (string) $record['education_level'];
    $payload['school_id'] = (string) $record['school_id'];
    $payload['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
    $payload['claim_record_id'] = (int) $record['id'];

    return $payload;
}

/** Stores an optional JPG/PNG/PDF document outside the web root. */
function claim_store_document(array $file): ?array
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('The document must not be larger than 5 MB.');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The document could not be uploaded. Please try again.');
    }
    if (($file['size'] ?? 0) > CLAIM_DOCUMENT_MAX_BYTES) {
        throw new RuntimeException('The document must not be larger than 5 MB.');
    }

    $tmpName = $file['tmp_name'] ?? '';
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new RuntimeException('The upload could not be verified. Please try again.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpName) ?: '';
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Upload a JPG, PNG or PDF document.');
    }
    if ($mime !== 'application/pdf' && @getimagesize($tmpName) === false) {
        throw new RuntimeException('The file is not a valid image.');
    }

    $directory = STORAGE_PATH . '/claims';
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('The claim folder is not writable.');
    }

    $filename = date('Ymd') . '-' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($tmpName, $directory . '/' . $filename)) {
        throw new RuntimeException('The document could not be saved. Please try again.');
    }

    $original = basename((string) ($file['name'] ?? 'document.' . $allowed[$mime]));
    $original = mb_substr((string) preg_replace('/[^\p{L}\p{N}._ \-]+/u', '_', $original), 0, 150);

    return [
        'path' => 'claims/' . $filename,
        'name' => $original !== '' ? $original : 'document.' . $allowed[$mime],
    ];
}

/** Absolute path of a stored document, or null when it is missing/unsafe. */
function claim_document_file(array $claim): ?string
{
    $relative = ltrim((string) ($claim['document_path'] ?? ''), '/\\');
    if ($relative === '') {
        return null;
    }
    $base = realpath(STORAGE_PATH . '/claims');
    $real = realpath(STORAGE_PATH . '/' . $relative);
    if ($base === false || $real === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
        return null;
    }

    return $real;
}

function claim_pending_for_email(string $email): ?array
{
    return db_one(
        "SELECT * FROM profile_claims WHERE email = ? AND status IN ('pending', 'approved') ORDER BY id DESC LIMIT 1",
        [strtolower(trim($email))]
    );
}

function claim_create_request(array $data, ?int $candidateId, ?array $document): int
{
    $data['first_name'] = capitalize_name((string) $data['first_name']);
    $data['middle_name'] = capitalize_name((string) $data['middle_name']);
    $data['last_name'] = capitalize_name((string) $data['last_name']);

    db_run(
        'INSERT INTO profile_claims
            (matched_alumni_id, first_name, middle_name, last_name, suffix, date_of_birth,
             education_level, course, strand, year_graduated, student_id_hint, email, contact_number, notes,
             document_path, document_name, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
        [
            $candidateId,
            $data['first_name'],
            $data['middle_name'] !== '' ? $data['middle_name'] : null,
            $data['last_name'],
            $data['suffix'] !== '' ? $data['suffix'] : null,
            $data['date_of_birth'],
            $data['education_level'] !== '' ? $data['education_level'] : null,
            in_array($data['education_level'], ['College', 'Postgraduate'], true)
                ? canonical_course((string) $data['course'])
                : null,
            $data['education_level'] === 'Senior High School' && trim((string) ($data['strand'] ?? '')) !== ''
                ? trim((string) $data['strand'])
                : null,
            (int) $data['year_graduated'],
            $data['student_id_hint'] !== '' ? $data['student_id_hint'] : null,
            $data['email'],
            $data['contact_number'] !== '' ? $data['contact_number'] : null,
            $data['notes'] !== '' ? $data['notes'] : null,
            $document['path'] ?? null,
            $document['name'] ?? null,
            'pending',
        ]
    );

    return (int) db()->lastInsertId();
}

/** An unclaimed alumni row, or null when it is missing or already claimed. */
function claim_unclaimed_record(int $id): ?array
{
    return db_one(
        'SELECT a.*
         FROM alumni a
         WHERE a.id = ?
           AND NOT EXISTS (SELECT 1 FROM alumni_accounts acc WHERE acc.email = a.email)
         LIMIT 1',
        [$id]
    );
}

function claim_search_unclaimed(string $q, int $limit = 20, string $sort = 'name'): array
{
    $where = ['NOT EXISTS (SELECT 1 FROM alumni_accounts acc WHERE acc.email = a.email)'];
    $params = [];
    if ($q !== '') {
        $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR a.email LIKE ? OR a.school_id LIKE ? OR a.reference_no LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }

    $orderBy = match ($sort) {
        'year_desc' => 'a.year_graduated DESC, a.last_name ASC, a.first_name ASC',
        'year_asc'  => 'a.year_graduated ASC, a.last_name ASC, a.first_name ASC',
        default     => 'a.last_name ASC, a.first_name ASC',
    };

    return db_all(
        'SELECT a.* FROM alumni a WHERE ' . implode(' AND ', $where) . '
         ORDER BY ' . $orderBy . '
         LIMIT ' . max(1, min(50, $limit)),
        $params
    );
}

/** Marks a pending claim approved and returns the raw one-time token. */
function claim_approve(int $claimId, int $alumniId, int $adminId): string
{
    $token = bin2hex(random_bytes(32));
    db_run(
        'UPDATE profile_claims
         SET matched_alumni_id = ?, status = ?, token_hash = ?,
             token_expires_at = DATE_ADD(NOW(), INTERVAL ' . CLAIM_TOKEN_TTL_DAYS . ' DAY),
             reviewed_by = ?, reviewed_at = NOW(), used_at = NULL
         WHERE id = ?',
        [$alumniId, 'approved', hash('sha256', $token), $adminId, $claimId]
    );

    return $token;
}

/** Issues a fresh link for an approved claim without changing its review data. */
function claim_resend_token(array $claim): string
{
    $token = bin2hex(random_bytes(32));
    db_run(
        'UPDATE profile_claims
         SET token_hash = ?, token_expires_at = DATE_ADD(NOW(), INTERVAL ' . CLAIM_TOKEN_TTL_DAYS . ' DAY)
         WHERE id = ? AND status = ?',
        [hash('sha256', $token), (int) $claim['id'], 'approved']
    );

    return $token;
}

function claim_access_link(string $token): string
{
    return app_url('claim-access.php?token=' . urlencode($token));
}

function claim_find_by_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }

    return db_one(
        "SELECT * FROM profile_claims
         WHERE token_hash = ? AND status = ? AND token_expires_at > NOW()
         LIMIT 1",
        [hash('sha256', $token), 'approved']
    );
}

/**
 * Creates the account for an approved claim and links the alumni row.
 * @throws RuntimeException for recoverable conflicts.
 */
function claim_complete(array $claim, string $password): int
{
    $claimId = (int) $claim['id'];
    $email = strtolower(trim((string) $claim['email']));
    $alumniId = (int) ($claim['matched_alumni_id'] ?? 0);

    if ($alumniId <= 0) {
        throw new RuntimeException('This claim does not have an alumni record attached. Please contact the alumni office.');
    }

    $record = db_one('SELECT * FROM alumni WHERE id = ?', [$alumniId]);
    if ($record === null) {
        throw new RuntimeException('The linked alumni record could not be found. Please contact the alumni office.');
    }
    if (db_value('SELECT COUNT(*) FROM alumni_accounts WHERE email = ?', [$email], 0) > 0) {
        throw new RuntimeException('An account with this email already exists. Please log in or reset your password.');
    }
    if (strcasecmp((string) $record['email'], $email) !== 0
        && db_value('SELECT COUNT(*) FROM alumni_accounts WHERE email = ?', [(string) $record['email']], 0) > 0) {
        throw new RuntimeException('This record has already been claimed by another account.');
    }
    if (alias_account_email($email) !== null) {
        throw new RuntimeException('An account with this email already exists. Please log in or reset your password.');
    }
    $identity = claimed_identity_conflict([
        'first_name'    => (string) $record['first_name'],
        'last_name'     => (string) $record['last_name'],
        'date_of_birth' => (string) $record['date_of_birth'],
        'email'         => $email,
    ]);
    if ($identity !== null && !empty($identity['has_account'])) {
        throw new RuntimeException('An account for this alumnus already exists under another email address. Please log in or contact the alumni office.');
    }
    if (db_value(
        'SELECT COUNT(*) FROM alumni WHERE email = ? AND education_level = ? AND id <> ?',
        [$email, (string) $record['education_level'], $alumniId],
        0
    ) > 0) {
        throw new RuntimeException('Another record already uses this email for the same education level. Please contact the alumni office.');
    }

    db()->beginTransaction();
    try {
        db_run(
            'INSERT INTO alumni_accounts (email, password_hash, created_at) VALUES (?, ?, NOW())',
            [$email, password_hash($password, PASSWORD_DEFAULT)]
        );
        $accountId = (int) db()->lastInsertId();

        if (strcasecmp((string) $record['email'], $email) !== 0) {
            db_run('UPDATE alumni SET email = ? WHERE id = ?', [$email, $alumniId]);
        }

        db_run(
            "UPDATE profile_claims SET status = 'used', used_at = NOW(), token_hash = NULL, token_expires_at = NULL WHERE id = ?",
            [$claimId]
        );
        db()->commit();

        return $accountId;
    } catch (Throwable $exception) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $exception;
    }
}

function claim_status_badge(string $status): string
{
    return match ($status) {
        'pending'  => 'badge badge-gold',
        'approved' => 'badge badge-blue',
        'rejected' => 'badge badge-pink',
        'used'     => 'badge badge-green',
        default    => 'badge',
    };
}
