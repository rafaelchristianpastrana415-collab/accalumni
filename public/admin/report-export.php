<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$report = query('report', 'alumni');
if (!in_array($report, ['alumni', 'levels'], true)) {
    http_response_code(404);
    exit('Unknown report.');
}

$filename = 'acc-alumni-' . $report . '-' . date('Ymd') . '.xls';

header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

echo "\xEF\xBB\xBF";
?>
<html>
<head>
    <meta charset="utf-8">
    <style>
        table { border-collapse: collapse; }
        th, td { border: 1px solid #b9a888; padding: 6px 9px; font-family: Arial, sans-serif; font-size: 11pt; }
        th { background: #146c43; color: #ffffff; text-align: left; }
        h1 { font-family: Georgia, serif; font-size: 16pt; color: #0a3f27; }
        .sub { font-family: Arial, sans-serif; font-size: 10pt; color: #555555; }
    </style>
</head>
<body>
<?php if ($report === 'alumni'): ?>
    <?php
    $q = query('q');
    $level = query('level');
    $year = query('year');
    $employment = query('employment');
    $country = query('country');
    $city = query('city');
    $zip = query('zip');

    $where = [];
    $params = [];
    if ($q !== '') {
        $where[] = '(first_name LIKE ? OR last_name LIKE ? OR middle_name LIKE ? OR email LIKE ? OR school_id LIKE ? OR reference_no LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }
    if (in_array($level, education_levels(), true)) {
        $where[] = 'education_level = ?';
        $params[] = $level;
    }
    if ($year !== '' && ctype_digit($year)) {
        $where[] = 'year_graduated = ?';
        $params[] = (int) $year;
    }
    if ($employment !== '') {
        $where[] = 'employment_status = ?';
        $params[] = $employment;
    }
    if ($country !== '') {
        $where[] = 'country_name = ?';
        $params[] = $country;
    }
    if ($city !== '') {
        $where[] = 'city_name = ?';
        $params[] = $city;
    }
    if ($zip !== '') {
        $where[] = 'zip_code LIKE ?';
        $params[] = $zip . '%';
    }
    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    $rows = db_all(
        'SELECT * FROM alumni' . $whereSql . '
         ORDER BY last_name ASC, first_name ASC, FIELD(education_level, "Kindergarten", "Elementary", "High School", "Junior High School", "Senior High School", "College", "Postgraduate")',
        $params
    );
    ?>
    <h1>ACC Alumni Records</h1>
    <p class="sub">
        Generated <?= e(date('F j, Y g:i A')) ?> by <?= e($admin['full_name']) ?>.
        <?= count($rows) ?> record<?= count($rows) === 1 ? '' : 's' ?>.
    </p>
    <table>
        <thead>
            <tr>
                <th>Reference No.</th>
                <th>Last Name</th>
                <th>First Name</th>
                <th>Middle Name</th>
                <th>Suffix</th>
                <th>Gender</th>
                <th>Civil Status</th>
                <th>Date of Birth</th>
                <th>Street Address / Barangay</th>
                <th>City / Municipality</th>
                <th>State / Province</th>
                <th>ZIP / Postal Code</th>
                <th>Country</th>
                <th>Contact Number</th>
                <th>Email</th>
                <th>School ID</th>
                <th>Education Level</th>
                <th>Grade Level</th>
                <th>Strand</th>
                <th>Course</th>
                <th>Year Graduated</th>
                <th>Graduation Period</th>
                <th>Employment Status</th>
                <th>Job Title</th>
                <th>Employer</th>
                <th>Added By</th>
                <th>Date Added</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?= e($row['reference_no']) ?></td>
                    <td><?= e(capitalize_name((string) $row['last_name'])) ?></td>
                    <td><?= e(capitalize_name((string) $row['first_name'])) ?></td>
                    <td><?= e(capitalize_name((string) ($row['middle_name'] ?? ''))) ?></td>
                    <td><?= e($row['suffix'] ?? '') ?></td>
                    <td><?= e($row['gender']) ?></td>
                    <td><?= e($row['civil_status'] ?? '') ?></td>
                    <td><?= e($row['date_of_birth']) ?></td>
                    <td><?= e($row['street_address'] ?? '') ?></td>
                    <td><?= e($row['city_name'] ?? '') ?></td>
                    <td><?= e($row['state_name'] ?? '') ?></td>
                    <td><?= e($row['zip_code'] ?? '') ?></td>
                    <td><?= e($row['country_name'] ?? '') ?></td>
                    <td><?= e($row['contact_number'] ?? '') ?></td>
                    <td><?= e($row['email']) ?></td>
                    <td><?= e($row['school_id']) ?></td>
                    <td><?= e($row['education_level']) ?></td>
                    <td><?= e($row['grade_level'] ?? '') ?></td>
                    <td><?= e($row['strand'] ?? '') ?></td>
                    <td><?= e($row['course'] ?? '') ?></td>
                    <td><?= (int) $row['year_graduated'] ?></td>
                    <td><?= e($row['graduation_period'] ?? '') ?></td>
                    <td><?= e($row['employment_status'] ?? '') ?></td>
                    <td><?= e($row['job_title'] ?? '') ?></td>
                    <td><?= e($row['employer_name'] ?? '') ?></td>
                    <td><?= e($row['added_by']) ?></td>
                    <td><?= e(format_date($row['created_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="27">No records matched the export filters.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
<?php else: ?>
    <?php
    $totalRecords = (int) db_value('SELECT COUNT(*) FROM alumni', [], 0);
    $totalAlumni = (int) db_value('SELECT COUNT(DISTINCT email) FROM alumni', [], 0);
    $totalAccounts = (int) db_value('SELECT COUNT(*) FROM alumni_accounts', [], 0);
    $levelRows = db_all(
        "SELECT education_level, COUNT(*) AS total
         FROM alumni
         GROUP BY education_level
         ORDER BY FIELD(education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate')"
    );
    $employmentRows = db_all(
        "SELECT employment_status, COUNT(*) AS total
         FROM alumni
         WHERE education_level = 'College' AND employment_status IS NOT NULL AND employment_status <> ''
         GROUP BY employment_status
         ORDER BY total DESC"
    );
    $yearRows = db_all('SELECT year_graduated, COUNT(*) AS total FROM alumni GROUP BY year_graduated ORDER BY year_graduated DESC LIMIT 15');
    $genderRows = db_all('SELECT gender, COUNT(*) AS total FROM alumni GROUP BY gender ORDER BY total DESC');
    ?>
    <h1>ACC Alumni Summary Report</h1>
    <p class="sub">Generated <?= e(date('F j, Y g:i A')) ?> by <?= e($admin['full_name']) ?>.</p>

    <table style="margin-bottom:18px;">
        <tr><th>Alumni records</th><td><?= number_format($totalRecords) ?></td></tr>
        <tr><th>Distinct alumni</th><td><?= number_format($totalAlumni) ?></td></tr>
        <tr><th>Registered accounts</th><td><?= number_format($totalAccounts) ?></td></tr>
    </table>

    <h3>Records by education level</h3>
    <table>
        <thead><tr><th>Education level</th><th>Records</th><th>Share</th></tr></thead>
        <tbody>
            <?php foreach ($levelRows as $row): ?>
                <tr>
                    <td><?= e($row['education_level']) ?></td>
                    <td><?= number_format((int) $row['total']) ?></td>
                    <td><?= $totalRecords > 0 ? round((int) $row['total'] / $totalRecords * 100) : 0 ?>%</td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h3>Records by gender</h3>
    <table>
        <thead><tr><th>Gender</th><th>Records</th></tr></thead>
        <tbody>
            <?php foreach ($genderRows as $row): ?>
                <tr><td><?= e($row['gender']) ?></td><td><?= number_format((int) $row['total']) ?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h3>College employment</h3>
    <table>
        <thead><tr><th>Employment status</th><th>Records</th></tr></thead>
        <tbody>
            <?php foreach ($employmentRows as $row): ?>
                <tr><td><?= e($row['employment_status']) ?></td><td><?= number_format((int) $row['total']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$employmentRows): ?><tr><td colspan="2">No employment information recorded.</td></tr><?php endif; ?>
        </tbody>
    </table>

    <h3>Graduates by year</h3>
    <table>
        <thead><tr><th>Year graduated</th><th>Records</th></tr></thead>
        <tbody>
            <?php foreach ($yearRows as $row): ?>
                <tr><td><?= (int) $row['year_graduated'] ?></td><td><?= number_format((int) $row['total']) ?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</body>
</html>
