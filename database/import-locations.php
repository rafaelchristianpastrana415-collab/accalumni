<?php
declare(strict_types=1);

/**
 * Imports the GeoNames country / state / city directory into the
 * countries, states and cities tables.
 *
 * Usage:
 *   php database/import-locations.php
 *   php database/import-locations.php --fresh
 *
 * The script is safe to re-run. --fresh truncates the three location tables
 * first and is the fastest way to apply a newer dataset.
 *
 * Dataset: GeoNames (https://www.geonames.org) - CC BY 4.0.
 */

require __DIR__ . '/../app/config.php';
require __DIR__ . '/../app/database.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This importer can only be run from the command line.');
}

$options = getopt('', ['fresh']);
$fresh = isset($options['fresh']);
$dataDir = __DIR__ . '/locations';

$files = [
    'countries' => $dataDir . '/countryInfo.txt',
    'admin1'    => $dataDir . '/admin1CodesASCII.txt',
    'admin2'    => $dataDir . '/admin2Codes.txt',
    'cities'    => $dataDir . '/cities1000.txt.gz',
];

foreach ($files as $label => $path) {
    if (!is_file($path)) {
        fwrite(STDERR, "Missing {$label} dataset: {$path}\n");
        exit(1);
    }
}

function dataset_open(string $path)
{
    return str_ends_with($path, '.gz') ? gzopen($path, 'rb') : fopen($path, 'rb');
}

function dataset_line($handle, string $path): string|false
{
    $line = str_ends_with($path, '.gz') ? gzgets($handle) : fgets($handle);
    return $line === false ? false : rtrim($line, "\r\n");
}

function dataset_close($handle, string $path): void
{
    if (str_ends_with($path, '.gz')) {
        gzclose($handle);
    } else {
        fclose($handle);
    }
}

function clean_name(string $value): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $value));
}

function console(string $message): void
{
    fwrite(STDOUT, $message . "\n");
}

$pdo = db();
$started = microtime(true);

if ($fresh) {
    console('Truncating location tables...');
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec('TRUNCATE TABLE cities');
    $pdo->exec('TRUNCATE TABLE states');
    $pdo->exec('TRUNCATE TABLE countries');
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

/* --------------------------------------------------------------------------
 * Countries
 * ----------------------------------------------------------------------- */
console('Importing countries...');
$countryHandle = dataset_open($files['countries']);
if ($countryHandle === false) {
    fwrite(STDERR, "Could not open countryInfo.txt\n");
    exit(1);
}

$countryBatch = [];
$countryCount = 0;
while (($line = dataset_line($countryHandle, $files['countries'])) !== false) {
    if ($line === '' || str_starts_with($line, '#')) {
        continue;
    }
    $columns = explode("\t", $line);
    if (count($columns) < 16) {
        continue;
    }
    $iso2 = strtoupper(trim($columns[0]));
    if (strlen($iso2) !== 2) {
        continue;
    }
    $countryBatch[] = [
        $iso2,
        trim($columns[1]) !== '' ? strtoupper(trim($columns[1])) : null,
        clean_name($columns[4]),
        trim($columns[12]) !== '' ? trim($columns[12]) : null,
        trim($columns[13]) !== '' ? trim($columns[13]) : null,
        trim($columns[14]) !== '' ? trim($columns[14]) : null,
    ];
    if (count($countryBatch) >= 100) {
        $placeholders = implode(',', array_fill(0, count($countryBatch), '(?,?,?,?,?,?)'));
        $params = array_merge(...$countryBatch);
        db_run(
            "INSERT INTO countries (iso2, iso3, name, phone_code, postal_code_format, postal_code_regex)
             VALUES {$placeholders}
             ON DUPLICATE KEY UPDATE iso3 = VALUES(iso3), name = VALUES(name),
                 phone_code = VALUES(phone_code), postal_code_format = VALUES(postal_code_format),
                 postal_code_regex = VALUES(postal_code_regex)",
            $params
        );
        $countryCount += count($countryBatch);
        $countryBatch = [];
    }
}
dataset_close($countryHandle, $files['countries']);

if ($countryBatch !== []) {
    $placeholders = implode(',', array_fill(0, count($countryBatch), '(?,?,?,?,?,?)'));
    db_run(
        "INSERT INTO countries (iso2, iso3, name, phone_code, postal_code_format, postal_code_regex)
         VALUES {$placeholders}
         ON DUPLICATE KEY UPDATE iso3 = VALUES(iso3), name = VALUES(name),
             phone_code = VALUES(phone_code), postal_code_format = VALUES(postal_code_format),
             postal_code_regex = VALUES(postal_code_regex)",
        array_merge(...$countryBatch)
    );
    $countryCount += count($countryBatch);
}

$countryMap = [];
foreach (db_all('SELECT id, iso2, name FROM countries') as $row) {
    $countryMap[strtoupper($row['iso2'])] = $row;
}
console('  ' . $countryCount . ' country rows processed (' . count($countryMap) . ' available).');
unset($countryBatch);

/* --------------------------------------------------------------------------
 * States
 * PH: provinces (admin2) + National Capital Region (admin1).
 * Everywhere else: admin1 regions.
 * ----------------------------------------------------------------------- */
console('Importing states / provinces...');
$stateBatch = [];
$stateCount = 0;

$admin1Handle = dataset_open($files['admin1']);
if ($admin1Handle === false) {
    fwrite(STDERR, "Could not open admin1CodesASCII.txt\n");
    exit(1);
}

while (($line = dataset_line($admin1Handle, $files['admin1'])) !== false) {
    if ($line === '' || str_starts_with($line, '#')) {
        continue;
    }
    $columns = explode("\t", $line);
    if (count($columns) < 2) {
        continue;
    }
    $code = trim($columns[0]);
    $countryCode = strtoupper(substr($code, 0, 2));
    $country = $countryMap[$countryCode] ?? null;
    if ($country === null) {
        continue;
    }
    if ($countryCode === 'PH' && $code !== 'PH.NCR') {
        continue;
    }
    $name = clean_name($columns[1]);
    if ($name === '') {
        continue;
    }
    $stateBatch[] = [(int) $country['id'], $code, $name];
    if (count($stateBatch) >= 100) {
        $placeholders = implode(',', array_fill(0, count($stateBatch), '(?,?,?)'));
        db_run(
            "INSERT INTO states (country_id, code, name) VALUES {$placeholders}
             ON DUPLICATE KEY UPDATE name = VALUES(name)",
            array_merge(...$stateBatch)
        );
        $stateCount += count($stateBatch);
        $stateBatch = [];
    }
}
dataset_close($admin1Handle, $files['admin1']);

$admin2Handle = dataset_open($files['admin2']);
if ($admin2Handle === false) {
    fwrite(STDERR, "Could not open admin2Codes.txt\n");
    exit(1);
}
while (($line = dataset_line($admin2Handle, $files['admin2'])) !== false) {
    if ($line === '' || str_starts_with($line, '#')) {
        continue;
    }
    $columns = explode("\t", $line);
    if (count($columns) < 2) {
        continue;
    }
    $code = trim($columns[0]);
    if (!str_starts_with($code, 'PH.') || str_starts_with($code, 'PH.NCR.')) {
        continue;
    }
    $name = clean_name($columns[1]);
    if (str_starts_with($name, 'Province of ')) {
        $name = clean_name(substr($name, strlen('Province of ')));
    }
    if ($name === '') {
        continue;
    }
    $stateBatch[] = [(int) $countryMap['PH']['id'], $code, $name];
    if (count($stateBatch) >= 100) {
        $placeholders = implode(',', array_fill(0, count($stateBatch), '(?,?,?)'));
        db_run(
            "INSERT INTO states (country_id, code, name) VALUES {$placeholders}
             ON DUPLICATE KEY UPDATE name = VALUES(name)",
            array_merge(...$stateBatch)
        );
        $stateCount += count($stateBatch);
        $stateBatch = [];
    }
}
dataset_close($admin2Handle, $files['admin2']);

if ($stateBatch !== []) {
    $placeholders = implode(',', array_fill(0, count($stateBatch), '(?,?,?)'));
    db_run(
        "INSERT INTO states (country_id, code, name) VALUES {$placeholders}
         ON DUPLICATE KEY UPDATE name = VALUES(name)",
        array_merge(...$stateBatch)
    );
    $stateCount += count($stateBatch);
}
$stateBatch = [];

$stateMap = [];
foreach (db_all('SELECT id, code, name FROM states') as $row) {
    $stateMap[$row['code']] = $row;
}
console('  ' . $stateCount . ' state rows processed (' . count($stateMap) . ' available).');

/* --------------------------------------------------------------------------
 * Cities
 * ----------------------------------------------------------------------- */
console('Importing cities...');
$cityHandle = dataset_open($files['cities']);
if ($cityHandle === false) {
    fwrite(STDERR, "Could not open cities dataset\n");
    exit(1);
}

$cityBatch = [];
$cityCount = 0;
$citySkipped = 0;
$syntheticStates = [];

$flushCities = static function () use (&$cityBatch, &$cityCount): void {
    if ($cityBatch === []) {
        return;
    }
    $placeholders = implode(',', array_fill(0, count($cityBatch), '(?,?)'));
    db_run(
        "INSERT INTO cities (state_id, name) VALUES {$placeholders}
         ON DUPLICATE KEY UPDATE name = VALUES(name)",
        array_merge(...$cityBatch)
    );
    $cityCount += count($cityBatch);
    $cityBatch = [];
};

while (($line = dataset_line($cityHandle, $files['cities'])) !== false) {
    if ($line === '') {
        continue;
    }
    $columns = explode("\t", $line);
    if (count($columns) < 15 || $columns[6] !== 'P') {
        continue;
    }
    $countryCode = strtoupper(trim($columns[8]));
    if ($countryCode === '' || !isset($countryMap[$countryCode])) {
        $citySkipped++;
        continue;
    }
    $admin1 = trim($columns[10]);
    $admin2 = trim($columns[11]);
    $name = clean_name($columns[1]);
    if ($name === '' || preg_match('/^(brgy\.?|barangay)\b/i', $name)) {
        continue;
    }

    $state = null;
    if ($countryCode === 'PH') {
        if ($admin1 === 'NCR') {
            $state = $stateMap['PH.NCR'] ?? null;
        } elseif ($admin2 !== '' && isset($stateMap['PH.' . $admin1 . '.' . $admin2])) {
            $state = $stateMap['PH.' . $admin1 . '.' . $admin2];
        } elseif ($admin1 !== '' && isset($stateMap['PH.' . $admin1])) {
            $state = $stateMap['PH.' . $admin1];
        }
    } else {
        $stateCode = $countryCode . '.' . $admin1;
        if ($admin1 !== '' && isset($stateMap[$stateCode])) {
            $state = $stateMap[$stateCode];
        } else {
            $syntheticCode = $countryCode . '.ZZ';
            if (!isset($stateMap[$syntheticCode])) {
                db_run(
                    'INSERT INTO states (country_id, code, name) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE name = VALUES(name)',
                    [(int) $countryMap[$countryCode]['id'], $syntheticCode, $countryMap[$countryCode]['name']]
                );
                $row = db_one('SELECT id, code, name FROM states WHERE code = ?', [$syntheticCode]);
                if ($row !== null) {
                    $stateMap[$syntheticCode] = $row;
                    $syntheticStates[$countryCode] = true;
                }
            }
            $state = $stateMap[$syntheticCode] ?? null;
        }
    }

    if ($state === null) {
        $citySkipped++;
        continue;
    }

    $cityBatch[] = [(int) $state['id'], $name];
    if (count($cityBatch) >= 500) {
        $flushCities();
    }
}
dataset_close($cityHandle, $files['cities']);
$flushCities();

console('  ' . $cityCount . ' city rows processed.');
if ($citySkipped > 0) {
    console('  ' . $citySkipped . ' city rows skipped (no matching province / state).');
}
if ($syntheticStates !== []) {
    console('  ' . count($syntheticStates) . ' synthetic "country" states added for countries without admin1 data.');
}

$elapsed = number_format(microtime(true) - $started, 1);
console('');
console('Done in ' . $elapsed . 's.');
console('  Countries: ' . (int) db_value('SELECT COUNT(*) FROM countries', [], 0));
console('  States:    ' . (int) db_value('SELECT COUNT(*) FROM states', [], 0));
console('  Cities:    ' . (int) db_value('SELECT COUNT(*) FROM cities', [], 0));
