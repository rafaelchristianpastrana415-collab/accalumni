<?php
require_once __DIR__ . '/../../app/bootstrap.php';

$admin = require_admin();

$totalRecords = (int) db_value('SELECT COUNT(*) FROM alumni', [], 0);
$totalAlumni = (int) db_value('SELECT COUNT(DISTINCT email) FROM alumni', [], 0);
$totalAccounts = (int) db_value('SELECT COUNT(*) FROM alumni_accounts', [], 0);

$levelRows = db_all(
    "SELECT education_level, COUNT(*) AS total
     FROM alumni
     GROUP BY education_level
     ORDER BY FIELD(education_level, 'Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate')"
);
$levelCounts = [];
foreach ($levelRows as $row) {
    $levelCounts[$row['education_level']] = (int) $row['total'];
}

$collegeTotal = (int) db_value("SELECT COUNT(*) FROM alumni WHERE education_level = 'College'", [], 0);
$collegeWithStatus = (int) db_value(
    "SELECT COUNT(*) FROM alumni WHERE education_level = 'College' AND employment_status IS NOT NULL AND employment_status <> ''",
    [],
    0
);
$collegeEmployed = (int) db_value(
    "SELECT COUNT(*) FROM alumni WHERE education_level = 'College' AND employment_status IN ('Employed', 'Self-employed')",
    [],
    0
);
$employmentRate = $collegeWithStatus > 0 ? (int) round($collegeEmployed / $collegeWithStatus * 100) : 0;

$employmentRows = db_all(
    "SELECT employment_status, COUNT(*) AS total
     FROM alumni
     WHERE education_level = 'College' AND employment_status IS NOT NULL AND employment_status <> ''
     GROUP BY employment_status
     ORDER BY total DESC"
);

$genderRows = db_all(
    'SELECT gender, COUNT(*) AS total FROM alumni GROUP BY gender ORDER BY total DESC'
);

$courseRows = db_all(
    "SELECT course, COUNT(*) AS total
     FROM alumni
     WHERE education_level = 'College' AND course IS NOT NULL AND course <> ''
     GROUP BY course
     ORDER BY total DESC
     LIMIT 10"
);

$yearRows = db_all(
    'SELECT year_graduated, COUNT(*) AS total
     FROM alumni
     GROUP BY year_graduated
     ORDER BY year_graduated DESC
     LIMIT 10'
);
$yearRows = array_reverse($yearRows);
$maxYearTotal = $yearRows ? max(array_map(static fn ($row) => (int) $row['total'], $yearRows)) : 0;

$monthRows = db_all(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS total
     FROM alumni
     GROUP BY ym
     ORDER BY ym DESC
     LIMIT 6"
);
$monthRows = array_reverse($monthRows);

$pageTitle = 'Reports';
$activeNav = 'reports';
require __DIR__ . '/../../app/views/admin-header.php';
?>

<div class="admin-section-head">
    <div>
        <h2>Alumni reports</h2>
        <p>Summary of the records kept by the alumni office.</p>
    </div>
    <div class="report-actions" style="display:flex; gap:.6rem; flex-wrap:wrap;">
        <button class="btn btn-ghost" type="button" onclick="window.print()">Print</button>
        <a class="btn btn-outline" href="<?= e(app_url('admin/report-export.php?report=levels')) ?>">Export summary</a>
        <a class="btn btn-primary" href="<?= e(app_url('admin/report-export.php?report=alumni')) ?>">Export records</a>
    </div>
</div>

<div class="reports-print">
<div class="report-summary">
    <div class="report-tile"><span>Alumni records</span><strong><?= number_format($totalRecords) ?></strong></div>
    <div class="report-tile"><span>Distinct alumni</span><strong><?= number_format($totalAlumni) ?></strong></div>
    <div class="report-tile"><span>Registered accounts</span><strong><?= number_format($totalAccounts) ?></strong></div>
    <div class="report-tile"><span>College employment rate</span><strong><?= $employmentRate ?>%</strong></div>
</div>

<div class="admin-grid-even reports-grid">
    <div class="reports-column">
        <div class="form-card report-education" style="padding: 1.4rem 1.5rem;">
            <div class="admin-section-head"><div><h2>Records by education level</h2></div></div>
            <div class="table-wrap" style="box-shadow:none; border:0;">
                <table class="table table-mobile-stack table-levels">
                    <thead><tr><th>Level</th><th>Records</th><th>Share</th></tr></thead>
                    <tbody>
                        <?php foreach (education_levels() as $level): ?>
                            <?php $count = $levelCounts[$level] ?? 0; ?>
                            <tr>
                                <td><span class="<?= e(level_badge($level)) ?>"><?= e($level) ?></span></td>
                                <td><?= number_format($count) ?></td>
                                <td><?= $totalRecords > 0 ? round($count / $totalRecords * 100) : 0 ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="form-card report-employment" style="padding: 1.4rem 1.5rem;">
            <div class="admin-section-head">
                <div>
                    <h2>College employment</h2>
                    <p><?= number_format($collegeEmployed) ?> of <?= number_format($collegeWithStatus) ?> College graduates with a status are employed or self-employed.</p>
                </div>
            </div>
            <?php if ($employmentRows): ?>
                <div class="level-bars">
                    <?php
                    $maxEmployment = max(array_map(static fn ($row) => (int) $row['total'], $employmentRows));
                    foreach ($employmentRows as $row):
                        $count = (int) $row['total'];
                        ?>
                        <div class="level-bar-row">
                            <span><?= e($row['employment_status']) ?></span>
                            <span class="level-bar-track">
                                <span class="level-bar-fill" style="width: <?= $maxEmployment > 0 ? round($count / $maxEmployment * 100) : 0 ?>%; display: block;"></span>
                            </span>
                            <span class="level-bar-count"><?= number_format($count) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="small muted" style="margin-top:1rem;">College records on file: <?= number_format($collegeTotal) ?>. <?= number_format($collegeTotal - $collegeWithStatus) ?> have no employment status yet.</p>
            <?php else: ?>
                <div class="table-empty">No employment information has been recorded yet.</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="reports-column">
        <div class="form-card report-gender" style="padding: 1.4rem 1.5rem;">
            <div class="admin-section-head"><div><h2>Gender distribution</h2></div></div>
            <div class="table-wrap" style="box-shadow:none; border:0;">
                <table class="table table-mobile-stack table-gender">
                    <thead><tr><th>Gender</th><th>Records</th><th>Share</th></tr></thead>
                    <tbody>
                        <?php foreach ($genderRows as $row): ?>
                            <tr>
                                <td><?= e($row['gender']) ?></td>
                                <td><?= number_format((int) $row['total']) ?></td>
                                <td><?= $totalRecords > 0 ? round((int) $row['total'] / $totalRecords * 100) : 0 ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$genderRows): ?><tr><td colspan="3" class="muted">No records yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="form-card report-courses" style="padding: 1.4rem 1.5rem;">
            <div class="admin-section-head"><div><h2>Top College courses</h2></div></div>
            <?php if ($courseRows): ?>
                <div class="table-wrap" style="box-shadow:none; border:0;">
                    <table class="table table-mobile-stack table-courses">
                        <thead><tr><th>Course / program</th><th>Graduates</th></tr></thead>
                        <tbody>
                            <?php foreach ($courseRows as $row): ?>
                                <tr>
                                    <td><?= e($row['course']) ?></td>
                                    <td><?= number_format((int) $row['total']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="table-empty">No College courses have been recorded yet.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="form-card mt-2" style="padding: 1.4rem 1.5rem;">
    <div class="admin-section-head">
        <div>
            <h2>Graduates by year</h2>
            <p>The ten most recent graduation years on file.</p>
        </div>
    </div>
    <?php if ($yearRows): ?>
        <div class="level-bars">
            <?php foreach ($yearRows as $row): ?>
                <?php $count = (int) $row['total']; ?>
                <div class="level-bar-row">
                    <span><?= (int) $row['year_graduated'] ?></span>
                    <span class="level-bar-track">
                        <span class="level-bar-fill" style="width: <?= $maxYearTotal > 0 ? round($count / $maxYearTotal * 100) : 0 ?>%; display: block;"></span>
                    </span>
                    <span class="level-bar-count"><?= number_format($count) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="table-empty">No graduates have been recorded yet.</div>
    <?php endif; ?>
</div>

<div class="form-card mt-2 mb-2" style="padding: 1.4rem 1.5rem;">
    <div class="admin-section-head">
        <div>
            <h2>Records added in the last six months</h2>
        </div>
    </div>
    <?php if ($monthRows): ?>
        <div class="table-wrap" style="box-shadow:none; border:0;">
            <table class="table table-mobile-stack table-months">
                <thead><tr><th>Month</th><th>Records added</th></tr></thead>
                <tbody>
                    <?php foreach ($monthRows as $row): ?>
                        <tr>
                            <td><?= e(date('F Y', strtotime($row['ym'] . '-01'))) ?></td>
                            <td><?= number_format((int) $row['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="table-empty">No records have been added yet.</div>
    <?php endif; ?>
</div>
</div>

<?php require __DIR__ . '/../../app/views/admin-footer.php'; ?>
