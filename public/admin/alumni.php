<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$q = query('q');
$level = query('level');
$year = query('year');
$employment = query('employment');
$country = query('country');
$city = query('city');
$zip = query('zip');
$sort = query('sort');
if (!in_array($sort, ['name_asc', 'recent_desc'], true)) {
    $sort = 'recent_desc';
}

if ($country !== '' && location_country_by_name($country) === null) {
    $country = '';
}
if (mb_strlen($city) > 150) {
    $city = '';
}
if ($zip !== '' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-]{0,19}$/', $zip)) {
    $zip = '';
}

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR a.middle_name LIKE ? OR a.email LIKE ? OR a.school_id LIKE ? OR a.reference_no LIKE ? OR CONCAT(a.first_name, " ", a.last_name) LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
}
if (in_array($level, education_levels(), true)) {
    $where[] = 'a.education_level = ?';
    $params[] = $level;
} else {
    $level = '';
}
if ($year !== '' && ctype_digit($year)) {
    $where[] = 'a.year_graduated = ?';
    $params[] = (int) $year;
} else {
    $year = '';
}
if ($employment !== '') {
    $where[] = 'a.employment_status = ?';
    $params[] = $employment;
}
if ($country !== '') {
    $where[] = 'a.country_name = ?';
    $params[] = $country;
}
if ($city !== '') {
    $where[] = 'a.city_name = ?';
    $params[] = $city;
}
if ($zip !== '') {
    $where[] = 'a.zip_code LIKE ?';
    $params[] = $zip . '%';
}

if ($where === []) {
    $where[] = '(a.email IS NULL OR a.email = \'\' OR a.id = (
        SELECT latest_record.id
        FROM alumni latest_record
        WHERE latest_record.email = a.email
        ORDER BY FIELD(latest_record.education_level, "Kindergarten", "Elementary", "High School", "Junior High School", "Senior High School", "College", "Postgraduate") DESC,
            latest_record.created_at DESC, latest_record.id DESC
        LIMIT 1
    ))';
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$orderSql = $sort === 'name_asc'
    ? 'a.first_name ASC, a.middle_name ASC, a.last_name ASC, a.id ASC'
    : 'a.created_at DESC, a.id DESC';

$total = (int) db_value('SELECT COUNT(*) FROM alumni a' . $whereSql, $params, 0);
$pagination = paginate($total, 20, query_int('page', 1));

$records = db_all(
    'SELECT a.*, acc.id AS account_id
     FROM alumni a
     LEFT JOIN alumni_accounts acc ON acc.email = a.email' . $whereSql . '
     ORDER BY ' . $orderSql . '
     LIMIT ' . (int) $pagination['per_page'] . ' OFFSET ' . (int) $pagination['offset'],
    $params
);

$years = db_all('SELECT DISTINCT year_graduated FROM alumni ORDER BY year_graduated DESC');
$cityOptions = $country !== ''
    ? db_all(
        'SELECT DISTINCT city_name FROM alumni
         WHERE country_name = ? AND city_name IS NOT NULL AND city_name <> \'\'
         ORDER BY city_name ASC',
        [$country]
    )
    : [];

$exportQuery = query_string(['page' => null]);
$pageTitle = 'Alumni Records';
$activeNav = 'alumni';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>All alumni records</h2>
        <p><?= number_format($total) ?> record<?= $total === 1 ? '' : 's' ?> found<?= $q !== '' ? ' for “' . e($q) . '”' : '' ?>.</p>
    </div>
    <div style="display:flex; gap:.6rem; flex-wrap:wrap;">
        <a class="btn btn-ghost" href="<?= e(app_url('admin/alumni-import.php')) ?>">Import CSV, Excel or Word</a>
        <a class="btn btn-ghost" href="<?= e(app_url('admin/report-export.php?report=alumni' . ($exportQuery !== '' ? '&' . ltrim($exportQuery, '?') : ''))) ?>">Export to Excel</a>
        <a class="btn btn-primary" href="<?= e(app_url('admin/alumni-add.php')) ?>">Add alumni record</a>
    </div>
</div>

<form class="filters" method="get" action="<?= e(app_url('admin/alumni.php')) ?>">
    <div class="filter-grid">
        <div class="field filter-search">
            <label for="q">Search</label>
            <input class="input" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, email, School ID or reference no.">
        </div>
        <div class="field">
            <label for="level">Education level</label>
            <select class="input" id="level" name="level" data-auto-submit>
                <option value="">All levels</option>
                <?php foreach (education_levels() as $option): ?>
                    <option value="<?= e($option) ?>" <?= selected($option, $level) ?>><?= e($option) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="year">Year graduated</label>
            <select class="input" id="year" name="year" data-auto-submit>
                <option value="">All years</option>
                <?php foreach ($years as $row): ?>
                    <option value="<?= (int) $row['year_graduated'] ?>" <?= selected((string) $row['year_graduated'], $year) ?>><?= (int) $row['year_graduated'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="employment">Employment</label>
            <select class="input" id="employment" name="employment" data-auto-submit>
                <option value="">All</option>
                <?php foreach (employment_status_options() as $option): ?>
                    <option value="<?= e($option) ?>" <?= selected($option, $employment) ?>><?= e($option) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="sort">Sort by</label>
            <select class="input" id="sort" name="sort" data-auto-submit>
                <option value="recent_desc" <?= selected('recent_desc', $sort) ?>>Recently added</option>
                <option value="name_asc" <?= selected('name_asc', $sort) ?>>A–Z</option>
            </select>
        </div>
    </div>

    <div class="filter-grid filter-grid-location">
        <div class="field">
            <label for="country">Country</label>
            <select class="input" id="country" name="country">
                <option value="">All countries</option>
                <?php foreach (location_countries() as $row): ?>
                    <option value="<?= e($row['name']) ?>" <?= selected($row['name'], $country) ?>><?= e($row['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="city">City / Municipality</label>
            <input class="input" type="text" id="city" name="city" value="<?= e($city) ?>" list="admin-city-options" placeholder="<?= $country !== '' ? 'Any city in ' . e($country) : 'Choose a country first' ?>" <?= $country === '' ? 'disabled' : '' ?>>
        </div>
        <div class="field">
            <label for="zip">ZIP / Postal Code</label>
            <input class="input" type="text" id="zip" name="zip" value="<?= e($zip) ?>" maxlength="20" placeholder="Starts with…">
        </div>
        <div class="field filter-actions">
            <button class="btn btn-primary" type="submit">Apply</button>
            <?php if ($q !== '' || $level !== '' || $year !== '' || $employment !== '' || $country !== '' || $city !== '' || $zip !== '' || $sort !== 'recent_desc'): ?>
                <a class="btn btn-ghost" href="<?= e(app_url('admin/alumni.php')) ?>">Reset</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($cityOptions): ?>
        <datalist id="admin-city-options">
            <?php foreach ($cityOptions as $cityOption): ?>
                <option value="<?= e($cityOption['city_name']) ?>"></option>
            <?php endforeach; ?>
        </datalist>
    <?php endif; ?>
</form>

<div class="table-wrap">
    <table class="table table-stack table-alumni">
        <thead>
            <tr>
                <th>Alumni</th>
                <th>Level</th>
                <th>Year graduated</th>
                <th>Location</th>
                <th>Employment</th>
                <th>Account</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if ($records): ?>
                <?php foreach ($records as $record): ?>
                    <tr class="alumni-row">
                        <td>
                            <div class="person-cell">
                                <span class="avatar avatar-sm avatar-brand">
                                    <?php if (!empty($record['profile_picture'])): ?>
                                        <img src="<?= e(asset_url($record['profile_picture'])) ?>" alt="">
                                    <?php else: ?>
                                        <?= e(initials($record)) ?>
                                    <?php endif; ?>
                                </span>
                                <div>
                                    <div class="person-name"><a href="<?= e(app_url('admin/alumni-view.php?id=' . (int) $record['id'])) ?>"><?= e(full_name($record)) ?></a></div>
                                    <div class="person-sub"><?= e($record['email'] ?: 'No email on file') ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="<?= e(level_badge($record['education_level'])) ?>"><?= e($record['education_level']) ?></span>
                        </td>
                        <td><?= $record['year_graduated'] ? (int) $record['year_graduated'] : '—' ?></td>
                        <td>
                            <?php
                            $locationLine = trim((string) ($record['city_name'] ?? ''));
                            if (!empty($record['state_name'])) {
                                $locationLine = trim($locationLine . ($locationLine !== '' ? ', ' : '') . $record['state_name']);
                            }
                            $locationSub = trim((string) ($record['country_name'] ?? ''));
                            if (!empty($record['zip_code'])) {
                                $locationSub = trim($locationSub . ($locationSub !== '' ? ' ' : '') . $record['zip_code']);
                            }
                            ?>
                            <div class="small"><?= e($locationLine !== '' ? $locationLine : '—') ?></div>
                            <?php if ($locationSub !== ''): ?><div class="person-sub"><?= e($locationSub) ?></div><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($record['education_level'] === 'College' && $record['employment_status']): ?>
                                <span class="badge badge-muted"><?= e($record['employment_status']) ?></span>
                            <?php elseif ($record['education_level'] === 'College'): ?>
                                <span class="small muted">Not provided</span>
                            <?php else: ?>
                                <span class="small muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($record['account_id']): ?>
                                <span class="badge badge-green">Registered</span>
                            <?php else: ?>
                                <span class="badge badge-muted">No account</span>
                            <?php endif; ?>
                            <div class="person-sub">Added by <?= e($record['added_by']) ?></div>
                        </td>
                        <td>
                            <div class="table-actions">
                                <a class="btn btn-outline btn-sm" href="<?= e(app_url('admin/alumni-edit.php?id=' . (int) $record['id'])) ?>">Edit</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7">
                        <div class="table-empty">
                            <strong>No alumni records matched.</strong><br>
                            Try a different search term or clear the filters.
                        </div>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
    <div class="table-foot">
        <span>Showing <?= $pagination['from'] ?>–<?= $pagination['to'] ?> of <?= number_format($pagination['total']) ?></span>
    </div>
</div>

<?php require __DIR__ . '/../../app/views/pagination.php'; ?>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
