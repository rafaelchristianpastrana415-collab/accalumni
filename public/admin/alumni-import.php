<?php
require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/import-files.php';

$admin = require_admin();

/** Parses and validates an uploaded file, returning preview rows with per-field errors. */
function import_read(string $path, string $extension): array
{
    $parsed = import_parse_file($path, $extension);
    if (isset($parsed['error'])) {
        return ['error' => $parsed['error']];
    }

    $rows = $parsed['rows'];
    $header = array_shift($rows);
    if (!is_array($header)) {
        return ['error' => 'The file is empty.'];
    }

    $mapped = import_map_header($header);
    if ($mapped['missing'] !== []) {
        return ['error' => 'The header row needs ' . implode(', ', $mapped['missing']) . '. Download the template to see the recognized column names.'];
    }

    $columns = import_columns();
    $result = [];
    $seenPeople = [];
    $seenSchools = [];
    $line = 1;

    foreach ($rows as $cells) {
        $line++;
        if (count($result) >= IMPORT_MAX_ROWS) {
            return ['error' => 'The file has more than ' . IMPORT_MAX_ROWS . ' data rows. Split it into smaller files.'];
        }

        $data = array_fill_keys($columns, '');
        $fullName = '';
        foreach ($mapped['map'] as $index => $key) {
            $value = trim((string) ($cells[$index] ?? ''));
            if ($key === 'full_name') {
                $fullName = $value;
            } elseif ($key === 'age') {
                continue;
            } else {
                $data[$key] = $value;
            }
        }
        if ($fullName !== '' && ($data['first_name'] === '' || $data['last_name'] === '')) {
            $split = import_split_name($fullName);
            foreach (['first_name', 'middle_name', 'last_name', 'suffix'] as $nameField) {
                if ($data[$nameField] === '') {
                    $data[$nameField] = $split[$nameField];
                }
            }
        }

        $data = import_normalize_row($data);
        if ($data['country_code'] === '') {
            $data['country_code'] = 'PH';
        }
        if ($data['education_level'] === '') {
            $data['education_level'] = import_infer_level('', $data['course'], $data['grade_level']);
        }

        $rowErrors = [];
        $hasEmail = $data['email'] !== '';
        if ($hasEmail) {
            if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $rowErrors['email'] = 'Enter a valid email address.';
            } elseif (mb_strlen($data['email']) > 150) {
                $rowErrors['email'] = 'Email address is too long.';
            }
        }

        $rowErrors += validate_record($data, true, false, true);

        if (!isset($rowErrors['education_level'])) {
            $personKey = $hasEmail
                ? mb_strtolower($data['email']) . '|' . $data['education_level']
                : mb_strtolower($data['first_name'] . '|' . $data['last_name'] . '|' . $data['date_of_birth']) . '|' . $data['education_level'];
            if (isset($seenPeople[$personKey])) {
                $rowErrors['email'] = 'Duplicate of line ' . $seenPeople[$personKey] . ' in this file.';
            } else {
                $seenPeople[$personKey] = $line;
            }
            if ($hasEmail) {
                if (record_exists_for_level($data['email'], $data['education_level'])) {
                    $rowErrors['education_level'] = 'A record for this email and level already exists.';
                }
            } elseif ($data['first_name'] !== '' || $data['last_name'] !== '') {
                $existing = (int) db_value(
                    'SELECT COUNT(*) FROM alumni WHERE first_name = ? AND last_name = ? AND date_of_birth = ? AND education_level = ?',
                    [$data['first_name'], $data['last_name'], $data['date_of_birth'], $data['education_level']],
                    0
                );
                if ($existing > 0) {
                    $rowErrors['education_level'] = 'A record for this person and level already exists.';
                }
            }
        }

        if (!isset($rowErrors['school_id']) && !isset($rowErrors['education_level']) && $data['school_id'] !== '') {
            $schoolKey = mb_strtolower($data['school_id']) . '|' . $data['education_level'];
            if (isset($seenSchools[$schoolKey])) {
                $rowErrors['school_id'] = 'Duplicate of line ' . $seenSchools[$schoolKey] . ' in this file.';
            } else {
                $seenSchools[$schoolKey] = $line;
            }
            if (school_id_conflict($data['school_id'], $data['education_level']) !== null) {
                $rowErrors['school_id'] = 'School ID is already on file for that education level.';
            }
        }

        if ($hasEmail && !isset($rowErrors['email'])) {
            $identity = claimed_identity_conflict($data);
            if ($identity !== null) {
                $rowErrors['email'] = 'A record for this person already exists under ' . $identity['email'] . '.';
            }
        }

        $result[] = ['line' => $line, 'data' => $data, 'errors' => $rowErrors];
    }

    if ($result === []) {
        return ['error' => 'The file has no data rows.'];
    }

    $invalid = 0;
    foreach ($result as $row) {
        if ($row['errors'] !== []) {
            $invalid++;
        }
    }

    return [
        'rows'    => $result,
        'total'   => count($result),
        'valid'   => count($result) - $invalid,
        'invalid' => $invalid,
    ];
}

if (query('template') === 'xlsx') {
    $workbook = import_build_xlsx(import_template_rows());
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="ACC-alumni-import-sample.xlsx"');
    header('Content-Length: ' . strlen($workbook));
    echo $workbook;
    exit;
}

if (query('template') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="alumni-import-template.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, import_columns());
    fputcsv($output, ['Maria', 'Santos', 'Reyes', '', 'Female', 'Single', '1998-05-14', 'Andagao', 'Kalibo', 'Aklan', '5600', 'PH', '09171234567', 'maria.santos@example.com', 'ACC-COLL-2020-0231', 'College', '', '', 'BS Information Technology', '2020', '1st Semester', 'Employed', 'Software Developer', 'Aklan Digital Solutions']);
    fputcsv($output, ['John', 'Reyes', 'Dela Cruz', 'Jr.', 'Male', 'Married', '1990-11-02', 'Poblacion', 'New Washington', 'Aklan', '5610', 'PH', '09289876543', 'john.reyes@example.com', 'ACC-JHS-2007-0088', 'Junior High School', 'Grade 10', '', '', '2007', '', '', '', '']);
    fclose($output);
    exit;
}

if (query('cancel') === '1') {
    unset($_SESSION['alumni_import']);
    redirect('admin/alumni-import.php');
}

$errors = [];
$preview = null;

if (is_post()) {
    verify_csrf();
    $action = post('action', 'preview');

    if ($action === 'cancel') {
        unset($_SESSION['alumni_import']);
        redirect('admin/alumni-import.php');
    }

    if ($action === 'import') {
        $stored = $_SESSION['alumni_import'] ?? null;
        if (!is_array($stored) || empty($stored['rows'])) {
            flash('error', 'The import preview expired. Please upload the file again.');
            redirect('admin/alumni-import.php');
        }
        if ((int) $stored['valid'] === 0) {
            $errors['general'] = 'There are no valid rows to import. Fix the flagged rows and upload the file again.';
            $preview = $stored;
        } else {
            $imported = 0;
            $skipped = 0;
            try {
                db()->beginTransaction();
                foreach ($stored['rows'] as $row) {
                    if ($row['errors'] !== []) {
                        $skipped++;
                        continue;
                    }
                    $data = $row['data'];
                    if (($data['email'] !== '' && record_exists_for_level($data['email'], $data['education_level']))
                        || ($data['school_id'] !== '' && school_id_conflict($data['school_id'], $data['education_level']) !== null)) {
                        throw new RuntimeException('A row now conflicts with an existing record. Please preview the file again.');
                    }
                    insert_record($data, 'Admin');
                    $imported++;
                }
                db()->commit();
            } catch (Throwable $exception) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                $errors['general'] = $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'The import could not be completed. Please try again.';
                $preview = $stored;
            }

            if ($errors === []) {
                unset($_SESSION['alumni_import']);
                log_activity((int) $admin['id'], 'Imported ' . $imported . ' alumni record(s) from ' . ($stored['source'] ?? 'file'));
                flash('success', $imported . ' record' . ($imported === 1 ? '' : 's') . ' imported.'
                    . ($skipped > 0 ? ' ' . $skipped . ' invalid row' . ($skipped === 1 ? ' was' : 's were') . ' skipped.' : ''));
                redirect('admin/alumni.php');
            }
        }
    } else {
        $file = $_FILES['file'] ?? null;
        $name = is_array($file) ? (string) ($file['name'] ?? '') : '';
        $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $errors['file'] = 'Choose a CSV, Excel or Word file to upload.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $errors['file'] = 'The file could not be uploaded. Please try again.';
        } elseif (!in_array($extension, ['csv', 'xlsx', 'docx'], true)) {
            $errors['file'] = 'Only .csv, .xlsx (Excel) and .docx (Word) files are accepted.';
        } elseif ((int) $file['size'] > IMPORT_MAX_FILE_BYTES) {
            $errors['file'] = 'The file must be 5 MB or smaller.';
        } elseif (!is_uploaded_file((string) $file['tmp_name'])) {
            $errors['file'] = 'The uploaded file could not be verified.';
        } else {
            $parsed = import_read((string) $file['tmp_name'], $extension);
            if (isset($parsed['error'])) {
                $errors['file'] = $parsed['error'];
            } else {
                $parsed['filename'] = $name;
                $parsed['source'] = strtoupper($extension);
                $_SESSION['alumni_import'] = $parsed;
                $preview = $parsed;
            }
        }
    }
}

$pageTitle = 'Import Alumni Records';
$activeNav = 'alumni';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>Import alumni records</h2>
        <p>Upload a CSV, Excel (.xlsx) or Word (.docx) file to add multiple records at once. A name column is the only required header — birthday, address, course and year graduated are enough; email, gender, contact number, School ID, country, employment status, job title and employer can be left out and completed later. Courses must match the official program list.</p>
    </div>
    <div style="display:flex; gap:.6rem; flex-wrap:wrap;">
        <a class="btn btn-primary" href="<?= e(app_url('admin/alumni-import.php?template=xlsx')) ?>">Download sample Excel</a>
        <a class="btn btn-ghost" href="<?= e(app_url('admin/alumni-import.php?template=1')) ?>">CSV template</a>
    </div>
</div>

<p class="small muted" style="margin:-.4rem 0 1.2rem;">
    The sample Excel lists a few old alumni — replace them with your own list and upload it. Reference numbers are generated automatically, so the sheet has no Reference No column. Imported records stay unclaimed until the alumnus registers.
</p>

<?php if (isset($errors['general'])): ?>
    <div class="alert alert-error mb-2"><span><?= e($errors['general']) ?></span></div>
<?php endif; ?>

<?php if ($preview === null): ?>
    <form class="form-card" method="post" action="<?= e(app_url('admin/alumni-import.php')) ?>" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="preview">

        <div class="form-section">
            <div class="form-section-head">
                <h2>Select a CSV, Excel or Word file</h2>
                <p>Up to 5 MB and 500 data rows. The first row must name the columns — use the template for the exact names. For Word files, put the records in a table. Only a name is required: a single “Name” column is split into first, middle and last names for you.</p>
            </div>

            <div class="field">
                <label for="file">File <span class="req">*</span></label>
                <input class="input <?= isset($errors['file']) ? 'has-error' : '' ?>" type="file" id="file" name="file"
                       accept=".csv,.xlsx,.docx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required>
                <?php if (isset($errors['file'])): ?><span class="error"><?= e($errors['file']) ?></span><?php endif; ?>
                <span class="hint">
                    Recognized headers include “Name”, “Full Name”, “First Name”, “Last Name”, “Age”, “Address”, “Birthday”, “Course” and “Year Graduated”.
                    “Name” is split into first, middle and last automatically, and “Age” is ignored. A middle name is required: the name column (or the Middle Name column) must include one, and rows without it stay unready. A course column sets the level to College when no level is given, and a year level of 1st–4th Year sets High School.
                    Missing birthday, middle name, address or year graduated still needs to be filled in for the row to be ready. Courses must match the official program list.
                    Excel dates and Word table cells are read automatically. Employment status, job title, employer and School ID are optional, even for College rows. The sample Excel shows a minimal old-alumni list you can copy.
                </span>
            </div>
        </div>

        <div class="form-actions split">
            <a class="btn btn-ghost" href="<?= e(app_url('admin/alumni.php')) ?>">Cancel</a>
            <button class="btn btn-primary" type="submit">Preview file</button>
        </div>
    </form>
<?php else: ?>
    <div class="card card-pad mb-2">
        <div style="display:flex; gap:1rem; align-items:center; flex-wrap:wrap;">
            <div>
                <strong><?= e($preview['filename']) ?></strong>
                <?php if (!empty($preview['source'])): ?><span class="badge badge-muted"><?= e($preview['source']) ?></span><?php endif; ?>
                <div class="small muted">
                    <?= (int) $preview['total'] ?> row<?= (int) $preview['total'] === 1 ? '' : 's' ?> &middot;
                    <span style="color: var(--primary); font-weight:700;"><?= (int) $preview['valid'] ?> ready</span> &middot;
                    <span style="color: var(--red); font-weight:700;"><?= (int) $preview['invalid'] ?> with errors</span>
                </div>
            </div>
        </div>
    </div>

    <?php if ((int) $preview['invalid'] > 0): ?>
        <div class="alert alert-warning mb-2">
            <span>Rows with errors are skipped. Fix the flagged values in your file and upload it again to import them.</span>
        </div>
    <?php endif; ?>

    <div class="table-wrap import-preview">
        <table class="table table-stack table-import">
            <thead>
                <tr>
                    <th>Line</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Level</th>
                    <th>Course / program</th>
                    <th>Location</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($preview['rows'] as $row): ?>
                    <?php
                    $data = $row['data'];
                    $locationFields = ['country_code', 'state_name', 'city_name', 'zip_code', 'street_address'];
                    $locationHasError = false;
                    foreach ($locationFields as $locationField) {
                        if (isset($row['errors'][$locationField])) {
                            $locationHasError = true;
                            break;
                        }
                    }
                    $locationLine = trim($data['city_name'] . ($data['city_name'] !== '' && $data['state_name'] !== '' ? ', ' : '') . $data['state_name']);
                    if ($locationLine === '') {
                        $locationLine = $data['street_address'];
                    }
                    $locationSub = trim($data['country_code'] . ($data['zip_code'] !== '' ? ' ' . $data['zip_code'] : ''));
                    ?>
                    <tr>
                        <td><?= (int) $row['line'] ?></td>
                        <td><?= e(trim($data['first_name'] . ' ' . $data['last_name'])) ?></td>
                        <td><?= e($data['email'] !== '' ? $data['email'] : '—') ?></td>
                        <td><?= e($data['education_level']) ?></td>
                        <td class="<?= isset($row['errors']['course']) ? 'cell-error' : '' ?>"><?= e($data['course'] !== '' ? $data['course'] : '—') ?></td>
                        <td class="<?= $locationHasError ? 'cell-error' : '' ?>">
                            <div><?= e($locationLine !== '' ? $locationLine : '—') ?></div>
                            <?php if ($locationSub !== ''): ?><div class="person-sub"><?= e($locationSub) ?></div><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($row['errors'] === []): ?>
                                <span class="badge badge-green">Ready</span>
                            <?php else: ?>
                                <ul class="import-errors">
                                    <?php foreach ($row['errors'] as $message): ?>
                                        <li><?= e($message) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="form-actions split mt-2">
        <a class="btn btn-ghost" href="<?= e(app_url('admin/alumni-import.php?cancel=1')) ?>">Choose another file</a>
        <form method="post" action="<?= e(app_url('admin/alumni-import.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="import">
            <button class="btn btn-primary" type="submit" <?= (int) $preview['valid'] === 0 ? 'disabled' : '' ?>>
                Import <?= (int) $preview['valid'] ?> valid row<?= (int) $preview['valid'] === 1 ? '' : 's' ?>
            </button>
        </form>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
