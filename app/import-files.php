<?php
declare(strict_types=1);

/**
 * Readers for admin bulk imports: CSV, Excel (.xlsx) and Word (.docx).
 *
 * Office files are ZIP archives. PHP here runs without the zip extension, so
 * the central directory is parsed by hand and entries are inflated with zlib.
 * Only the XML parts needed for the data table are extracted.
 */

const IMPORT_COLUMNS = [
    'first_name', 'last_name', 'middle_name', 'suffix', 'gender', 'civil_status',
    'date_of_birth', 'street_address', 'city_name', 'state_name', 'zip_code', 'country_code',
    'contact_number', 'email', 'school_id',
    'education_level', 'grade_level', 'strand', 'course', 'year_graduated',
    'graduation_period', 'employment_status', 'job_title', 'employer_name',
];

const IMPORT_MAX_ROWS = 500;
const IMPORT_MAX_FILE_BYTES = 5 * 1024 * 1024;
const IMPORT_MAX_ENTRY_BYTES = 20 * 1024 * 1024;

function import_columns(): array
{
    return IMPORT_COLUMNS;
}

function import_normalize_label(string $label): string
{
    $label = (string) preg_replace('/^\xEF\xBB\xBF/', '', $label);
    $label = mb_strtolower(trim($label));
    $label = (string) preg_replace('/[^a-z0-9]+/', '_', $label);

    return trim($label, '_');
}

function import_header_aliases(): array
{
    return [
        'firstname'          => 'first_name',
        'given_name'         => 'first_name',
        'lastname'           => 'last_name',
        'surname'            => 'last_name',
        'family_name'        => 'last_name',
        'middle_name'        => 'middle_name',
        'middlename'         => 'middle_name',
        'middle_initial'     => 'middle_name',
        'name'               => 'full_name',
        'full_name'          => 'full_name',
        'fullname'           => 'full_name',
        'complete_name'      => 'full_name',
        'name_of_alumni'     => 'full_name',
        'alumni_name'        => 'full_name',
        'student_name'       => 'full_name',
        'age'                => 'age',
        'email_address'      => 'email',
        'e_mail'             => 'email',
        'mail'               => 'email',
        'birthday'           => 'date_of_birth',
        'birthdate'          => 'date_of_birth',
        'birth_date'         => 'date_of_birth',
        'dob'                => 'date_of_birth',
        'sex'                => 'gender',
        'marital_status'     => 'civil_status',
        'contact'            => 'contact_number',
        'contact_no'         => 'contact_number',
        'phone'              => 'contact_number',
        'phone_number'       => 'contact_number',
        'mobile'             => 'contact_number',
        'mobile_number'      => 'contact_number',
        'cellphone'          => 'contact_number',
        'cellphone_number'   => 'contact_number',
        'address'            => 'street_address',
        'street'             => 'street_address',
        'house_address'      => 'street_address',
        'barangay'           => 'street_address',
        'city'               => 'city_name',
        'municipality'       => 'city_name',
        'city_municipality'  => 'city_name',
        'town'               => 'city_name',
        'state'              => 'state_name',
        'province'           => 'state_name',
        'region'             => 'state_name',
        'zip'                => 'zip_code',
        'zipcode'            => 'zip_code',
        'postal_code'        => 'zip_code',
        'zip_postal_code'    => 'zip_code',
        'country'            => 'country_code',
        'country_name'       => 'country_code',
        'nationality'        => 'country_code',
        'schoolid'           => 'school_id',
        'student_id'         => 'school_id',
        'student_number'     => 'school_id',
        'id_number'          => 'school_id',
        'level'              => 'education_level',
        'education'          => 'education_level',
        'education_attainment' => 'education_level',
        'grade'              => 'grade_level',
        'year_level'         => 'grade_level',
        'yr_level'           => 'grade_level',
        'program'            => 'course',
        'degree'             => 'course',
        'course_program'     => 'course',
        'year'               => 'year_graduated',
        'graduation_year'    => 'year_graduated',
        'year_grad'          => 'year_graduated',
        'batch'              => 'year_graduated',
        'period'             => 'graduation_period',
        'semester'           => 'graduation_period',
        'employment'         => 'employment_status',
        'job'                => 'job_title',
        'position'           => 'job_title',
        'employer'           => 'employer_name',
        'company'            => 'employer_name',
    ];
}

/** Maps a header row to column keys. Returns [map: index => column, missing: string[]]. */
function import_map_header(array $header): array
{
    $columns = import_columns();
    $aliases = import_header_aliases();
    $virtual = ['full_name', 'age'];
    $map = [];

    foreach ($header as $index => $label) {
        $key = import_normalize_label((string) $label);
        if (isset($aliases[$key])) {
            $key = $aliases[$key];
        }
        if ((in_array($key, $columns, true) || in_array($key, $virtual, true)) && !in_array($key, $map, true)) {
            $map[$index] = $key;
        }
    }

    $keys = array_values($map);
    $hasName = in_array('full_name', $keys, true)
        || in_array('first_name', $keys, true)
        || in_array('last_name', $keys, true);

    return ['map' => $map, 'missing' => $hasName ? [] : ['a Name column (or First Name and Last Name)']];
}

/** Splits a single "Name" cell into first, middle, last and suffix parts. */
function import_split_name(string $name): array
{
    $name = trim((string) preg_replace('/\s+/', ' ', $name));
    if ($name === '') {
        return ['first_name' => '', 'middle_name' => '', 'last_name' => '', 'suffix' => ''];
    }

    $suffix = '';
    if (preg_match('/\s+(jr\.?|sr\.?|ii|iii|iv|v)$/i', $name, $match)) {
        $raw = strtoupper(rtrim($match[1], '.'));
        $suffix = in_array($raw, ['JR', 'SR'], true) ? ucfirst($raw) : $raw;
        $name = trim(substr($name, 0, -strlen($match[0])));
    }

    if (str_contains($name, ',')) {
        [$last, $rest] = array_map('trim', explode(',', $name, 2));
        $parts = $rest === '' ? [] : explode(' ', $rest);
        $first = $parts === [] ? '' : array_shift($parts);

        return [
            'first_name'  => $first,
            'middle_name' => implode(' ', $parts),
            'last_name'   => $last,
            'suffix'      => $suffix,
        ];
    }

    $parts = explode(' ', $name);
    if (count($parts) === 1) {
        return ['first_name' => $parts[0], 'middle_name' => '', 'last_name' => '', 'suffix' => $suffix];
    }

    $first = array_shift($parts);
    $last = array_pop($parts);

    return [
        'first_name'  => $first,
        'middle_name' => implode(' ', $parts),
        'last_name'   => $last,
        'suffix'      => $suffix,
    ];
}

/** Infers the education level when the file only names a course or grade. */
function import_infer_level(string $level, string $course, string $gradeLevel): string
{
    if ($level !== '') {
        return $level;
    }
    $normalizedCourse = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $course)));
    if ($normalizedCourse !== '') {
        if (in_array($normalizedCourse, [
            'master of arts in education',
            'master in business administration',
            'juris doctor',
        ], true)) {
            return 'Postgraduate';
        }
        return 'College';
    }

    $grade = mb_strtolower(trim($gradeLevel));
    if ($grade === '') {
        return '';
    }
    if (str_contains($grade, 'kinder') || str_contains($grade, 'nursery')) {
        return 'Kindergarten';
    }
    // Pre-K-12 secondary schooling used year levels (1st Year to 4th Year).
    if (preg_match('/\b(1st|2nd|3rd|4th|first|second|third|fourth)\s*year\b/', $grade)) {
        return 'High School';
    }
    if (preg_match('/\b(11|12)\b/', $grade)) {
        return 'Senior High School';
    }
    if (preg_match('/\b(7|8|9|10)\b/', $grade)) {
        return 'Junior High School';
    }
    if (preg_match('/\b[1-6]\b/', $grade)) {
        return 'Elementary';
    }

    return '';
}

/** Picks the table whose header matches the most import columns. */
function import_pick_table(array $tables): array
{
    $best = null;
    $bestScore = -1;

    foreach ($tables as $rows) {
        if ($rows === []) {
            continue;
        }
        $mapped = import_map_header($rows[0]);
        $keys = array_values($mapped['map']);
        $score = count($keys);
        $hasFullName = in_array('full_name', $keys, true);
        if (!$hasFullName && (!in_array('first_name', $keys, true) || !in_array('last_name', $keys, true))) {
            $score -= 100;
        }
        if ($score > $bestScore) {
            $bestScore = $score;
            $best = $rows;
        }
    }

    return $best ?? [];
}

function import_normalize_gender(string $value): string
{
    $key = mb_strtolower(trim($value));

    return match ($key) {
        'm', 'male'   => 'Male',
        'f', 'female' => 'Female',
        default       => trim($value),
    };
}

function import_normalize_choice(string $value, array $options): string
{
    $key = mb_strtolower((string) preg_replace('/[^a-z0-9]+/i', '', trim($value)));
    if ($key === '') {
        return '';
    }
    foreach ($options as $option) {
        if ($key === mb_strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $option))) {
            return $option;
        }
    }

    return trim($value);
}

function import_normalize_level(string $value): string
{
    $key = mb_strtolower(trim($value));
    $key = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z ]+/', '', $key)));

    $aliases = [
        'kinder'             => 'Kindergarten',
        'kindergarten'       => 'Kindergarten',
        'preschool'          => 'Kindergarten',
        'pre school'         => 'Kindergarten',
        'elementary'         => 'Elementary',
        'elementary school'  => 'Elementary',
        'grade school'       => 'Elementary',
        'primary'            => 'Elementary',
        'jhs'                => 'Junior High School',
        'junior high'        => 'Junior High School',
        'junior high school' => 'Junior High School',
        'high school'        => 'High School',
        'highschool'         => 'High School',
        'shs'                => 'Senior High School',
        'senior high'        => 'Senior High School',
        'senior high school' => 'Senior High School',
        'college'            => 'College',
        'tertiary'           => 'College',
        'undergraduate'      => 'College',
        'postgraduate'       => 'Postgraduate',
        'post graduate'      => 'Postgraduate',
        'graduate studies'   => 'Postgraduate',
    ];

    return $aliases[$key] ?? trim($value);
}

function import_normalize_country(string $value): string
{
    $trimmed = trim($value);
    if ($trimmed === '') {
        return '';
    }
    if (strlen($trimmed) === 2) {
        return strtoupper($trimmed);
    }
    $country = location_country_by_name($trimmed);

    return $country === null ? $trimmed : $country['iso2'];
}

function import_normalize_date(string $value): string
{
    $trimmed = trim($value);
    if ($trimmed === '') {
        return '';
    }
    if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $trimmed, $match)) {
        return $match[1];
    }
    if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $trimmed, $match)) {
        return checkdate((int) $match[1], (int) $match[2], (int) $match[3])
            ? sprintf('%04d-%02d-%02d', (int) $match[3], (int) $match[1], (int) $match[2])
            : $trimmed;
    }
    // Excel stores dates as serial day numbers.
    if (preg_match('/^\d{4,5}(?:\.\d+)?$/', $trimmed)) {
        $serial = (int) $trimmed;
        if ($serial > 2000 && $serial < 80000) {
            return (new DateTimeImmutable('1899-12-30'))->modify('+' . $serial . ' days')->format('Y-m-d');
        }
    }

    return $trimmed;
}

function import_normalize_year(string $value): string
{
    $trimmed = trim($value);
    if ($trimmed === '' || preg_match('/^(19|20)\d{2}$/', $trimmed)) {
        return $trimmed;
    }
    if (preg_match('/\b(19\d{2}|20\d{2})\b/', $trimmed, $match)) {
        return $match[1];
    }

    return $trimmed;
}

function import_normalize_row(array $data): array
{
    $data['first_name'] = capitalize_name((string) $data['first_name']);
    $data['middle_name'] = capitalize_name((string) $data['middle_name']);
    $data['last_name'] = capitalize_name((string) $data['last_name']);
    $data['email'] = strtolower(trim((string) $data['email']));
    $data['gender'] = import_normalize_gender((string) $data['gender']);
    $data['civil_status'] = import_normalize_choice((string) $data['civil_status'], civil_status_options());
    $data['education_level'] = import_normalize_level((string) $data['education_level']);
    $data['employment_status'] = import_normalize_choice((string) $data['employment_status'], employment_status_options());
    $data['date_of_birth'] = import_normalize_date((string) $data['date_of_birth']);
    $data['year_graduated'] = import_normalize_year((string) $data['year_graduated']);
    $data['country_code'] = import_normalize_country((string) $data['country_code']);
    $data['course'] = trim((string) preg_replace('/\s+/', ' ', (string) $data['course']));

    return $data;
}

function import_parse_csv(string $path): array
{
    $handle = @fopen($path, 'r');
    if ($handle === false) {
        return ['error' => 'The uploaded file could not be read.'];
    }

    $rows = [];
    while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
        if ($cells === [null]) {
            continue;
        }
        $cells = array_map(static fn ($value): string => trim((string) $value), $cells);
        if (implode('', $cells) === '') {
            continue;
        }
        $rows[] = $cells;
        if (count($rows) > IMPORT_MAX_ROWS + 1) {
            fclose($handle);
            return ['error' => 'The file has more than ' . IMPORT_MAX_ROWS . ' data rows. Split it into smaller files.'];
        }
    }
    fclose($handle);

    return $rows === [] ? ['error' => 'The file is empty.'] : ['rows' => $rows];
}

/** Central-directory index of a ZIP/Office file: name => entry metadata. */
function import_zip_index(string $path): array
{
    $size = @filesize($path);
    if ($size === false || $size < 22) {
        throw new RuntimeException('The uploaded file is not a valid Office document.');
    }

    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        throw new RuntimeException('The uploaded file could not be read.');
    }

    try {
        $tailLength = min($size, 65557 + 22);
        fseek($handle, $size - $tailLength);
        $tail = (string) fread($handle, $tailLength);
        $eocd = strrpos($tail, "PK\x05\x06");
        if ($eocd === false) {
            throw new RuntimeException('The uploaded file is not a valid Office document.');
        }

        $footer = unpack(
            'vdisk/vcdDisk/vdiskEntries/ventries/VcdSize/VcdOffset/vcommentLen',
            substr($tail, $eocd + 4, 18)
        );
        $cdOffset = (int) $footer['cdOffset'];
        $cdSize = (int) $footer['cdSize'];
        $entries = (int) $footer['entries'];
        if ($cdOffset <= 0 || $cdSize <= 0 || $entries <= 0) {
            throw new RuntimeException('The uploaded file is not a valid Office document.');
        }

        fseek($handle, $cdOffset);
        $directory = (string) fread($handle, $cdSize);
        $position = 0;
        $index = [];

        for ($i = 0; $i < $entries; $i++) {
            if (substr($directory, $position, 4) !== "PK\x01\x02") {
                break;
            }
            $header = unpack(
                'vversionMadeBy/vversionNeeded/vflags/vmethod/vmtime/vmdate/Vcrc/VcompSize/Vsize/vnameLen/vextraLen/vcommentLen/vdiskStart/vintAttr/VextAttr/VlocalOffset',
                substr($directory, $position + 4, 42)
            );
            $name = substr($directory, $position + 46, (int) $header['nameLen']);
            $position += 46 + (int) $header['nameLen'] + (int) $header['extraLen'] + (int) $header['commentLen'];

            $index[$name] = [
                'offset'   => (int) $header['localOffset'],
                'method'   => (int) $header['method'],
                'compSize' => (int) $header['compSize'],
                'size'     => (int) $header['size'],
            ];
        }

        if ($index === []) {
            throw new RuntimeException('The uploaded file is not a valid Office document.');
        }

        return $index;
    } finally {
        fclose($handle);
    }
}

function import_zip_read(string $path, array $entry): ?string
{
    if ((int) $entry['size'] > IMPORT_MAX_ENTRY_BYTES) {
        throw new RuntimeException('The Office file contains a part that is too large to process.');
    }

    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        return null;
    }

    try {
        if (fseek($handle, (int) $entry['offset']) !== 0) {
            return null;
        }
        $local = (string) fread($handle, 30);
        if (strlen($local) < 30 || substr($local, 0, 4) !== "PK\x03\x04") {
            return null;
        }
        $header = unpack(
            'vversion/vflags/vmethod/vmtime/vmdate/Vcrc/VcompSize/Vsize/vnameLen/vextraLen',
            substr($local, 4, 26)
        );
        $start = (int) $entry['offset'] + 30 + (int) $header['nameLen'] + (int) $header['extraLen'];
        if (fseek($handle, $start) !== 0) {
            return null;
        }
        $raw = (string) fread($handle, (int) $entry['compSize']);

        if ((int) $entry['method'] === 0) {
            return $raw;
        }
        if ((int) $entry['method'] === 8) {
            $inflated = @gzinflate($raw);
            return $inflated === false ? null : $inflated;
        }

        return null;
    } finally {
        fclose($handle);
    }
}

function import_xml(string $xml): ?SimpleXMLElement
{
    $previous = libxml_use_internal_errors(true);
    $document = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return $document === false ? null : $document;
}

function import_xlsx_column_index(string $reference): int
{
    if (!preg_match('/^([A-Za-z]+)/', $reference, $match)) {
        return -1;
    }
    $index = 0;
    foreach (str_split(strtoupper($match[1])) as $letter) {
        $index = $index * 26 + (ord($letter) - 64);
    }

    return $index - 1;
}

/** Worksheet paths in workbook order (falls back to any sheet part). */
function import_xlsx_sheet_paths(array $index, string $path): array
{
    $paths = [];
    $workbookXml = isset($index['xl/workbook.xml']) ? import_zip_read($path, $index['xl/workbook.xml']) : null;
    $relsXml = isset($index['xl/_rels/workbook.xml.rels']) ? import_zip_read($path, $index['xl/_rels/workbook.xml.rels']) : null;

    if ($workbookXml !== null && $relsXml !== null) {
        $workbook = import_xml($workbookXml);
        $rels = import_xml($relsXml);
        if ($workbook !== null && $rels !== null) {
            $targets = [];
            foreach ($rels->xpath('//*[local-name()="Relationship"]') as $rel) {
                $targets[(string) $rel['Id']] = (string) $rel['Target'];
            }
            foreach ($workbook->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]') as $sheet) {
                $rid = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                $target = $targets[$rid] ?? '';
                if ($target === '') {
                    continue;
                }
                $target = ltrim($target, '/');
                if (!str_starts_with($target, 'xl/')) {
                    $target = 'xl/' . $target;
                }
                if (isset($index[$target])) {
                    $paths[] = $target;
                }
            }
        }
    }

    if ($paths === []) {
        foreach (array_keys($index) as $name) {
            if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $name)) {
                $paths[] = $name;
            }
        }
        sort($paths);
    }

    return $paths;
}

function import_xlsx_sheet_rows(string $path, array $index, string $sheetPath): array
{
    $shared = [];
    if (isset($index['xl/sharedStrings.xml'])) {
        $sharedXml = import_zip_read($path, $index['xl/sharedStrings.xml']);
        $sharedDoc = $sharedXml !== null ? import_xml($sharedXml) : null;
        if ($sharedDoc !== null) {
            foreach ($sharedDoc->xpath('//*[local-name()="si"]') as $item) {
                $value = '';
                foreach ($item->xpath('./*[local-name()="t"] | ./*[local-name()="r"]/*[local-name()="t"]') as $text) {
                    $value .= (string) $text;
                }
                $shared[] = $value;
            }
        }
    }

    $sheetXml = import_zip_read($path, $index[$sheetPath]);
    $sheet = $sheetXml !== null ? import_xml($sheetXml) : null;
    if ($sheet === null) {
        return [];
    }

    $grid = [];
    $columns = 0;
    foreach ($sheet->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') as $rowElement) {
        $rowIndex = (int) ($rowElement['r'] ?? (count($grid) + 1));
        $cells = [];
        $fallback = 0;

        foreach ($rowElement->xpath('./*[local-name()="c"]') as $cell) {
            $column = import_xlsx_column_index((string) ($cell['r'] ?? ''));
            if ($column < 0) {
                $column = $fallback;
            }
            $fallback = $column + 1;

            $type = (string) ($cell['t'] ?? '');
            $value = '';
            if ($type === 'inlineStr') {
                foreach ($cell->xpath('./*[local-name()="is"]//*[local-name()="t"]') as $text) {
                    $value .= (string) $text;
                }
            } else {
                $raw = $cell->xpath('./*[local-name()="v"]');
                if ($raw !== []) {
                    $rawValue = (string) $raw[0];
                    if ($type === 's') {
                        $value = $shared[(int) $rawValue] ?? '';
                    } elseif ($type === 'b') {
                        $value = $rawValue === '1' ? 'TRUE' : 'FALSE';
                    } else {
                        $value = $rawValue;
                    }
                }
            }

            $cells[$column] = trim($value);
            $columns = max($columns, $column + 1);
        }

        if ($cells !== []) {
            $grid[$rowIndex - 1] = $cells;
        }
        if (count($grid) > IMPORT_MAX_ROWS + 5) {
            break;
        }
    }

    if ($grid === []) {
        return [];
    }

    $rows = [];
    $lastRow = max(array_keys($grid));
    for ($row = 0; $row <= $lastRow; $row++) {
        $values = [];
        for ($column = 0; $column < $columns; $column++) {
            $values[] = $grid[$row][$column] ?? '';
        }
        if (implode('', $values) !== '') {
            $rows[] = $values;
        }
    }

    return $rows;
}

function import_parse_xlsx(string $path): array
{
    $index = import_zip_index($path);
    if (!isset($index['xl/workbook.xml'])) {
        return ['error' => 'That Excel file could not be read. Save it as .xlsx and try again.'];
    }

    $tables = [];
    foreach (import_xlsx_sheet_paths($index, $path) as $sheetPath) {
        $rows = import_xlsx_sheet_rows($path, $index, $sheetPath);
        if ($rows !== []) {
            $tables[] = $rows;
        }
    }

    $rows = import_pick_table($tables);
    return $rows === [] ? ['error' => 'The Excel workbook does not contain any data rows.'] : ['rows' => $rows];
}

function import_docx_tables(string $path): array
{
    $index = import_zip_index($path);
    if (!isset($index['word/document.xml'])) {
        return [];
    }
    $xml = import_zip_read($path, $index['word/document.xml']);
    $document = $xml !== null ? import_xml($xml) : null;
    if ($document === null) {
        return [];
    }

    $tables = [];
    foreach ($document->xpath('//*[local-name()="tbl"]') as $table) {
        $rows = [];
        foreach ($table->xpath('./*[local-name()="tr"]') as $rowElement) {
            $cells = [];
            foreach ($rowElement->xpath('./*[local-name()="tc"]') as $cell) {
                $parts = [];
                foreach ($cell->xpath('./*[local-name()="p"]') as $paragraph) {
                    $chunk = '';
                    foreach ($paragraph->xpath('.//*[local-name()="t"]') as $text) {
                        $chunk .= (string) $text;
                    }
                    if (trim($chunk) !== '') {
                        $parts[] = trim($chunk);
                    }
                }
                $cells[] = implode(' ', $parts);
            }
            if (implode('', $cells) !== '') {
                $rows[] = $cells;
            }
            if (count($rows) > IMPORT_MAX_ROWS + 5) {
                break;
            }
        }
        if (count($rows) >= 2) {
            $tables[] = $rows;
        }
    }

    return $tables;
}

function import_parse_docx(string $path): array
{
    $tables = import_docx_tables($path);
    if ($tables === []) {
        return ['error' => 'No table was found in the Word document. Put the records in a table with a header row.'];
    }

    $rows = import_pick_table($tables);
    if ($rows === []) {
        return ['error' => 'The Word table header row was not recognized. Use column names such as First Name, Last Name, Email, Date of Birth, Education Level and Year Graduated.'];
    }

    return ['rows' => $rows];
}

/** Parses an uploaded file into rows, first row being the header. */
function import_parse_file(string $path, string $extension): array
{
    try {
        return match ($extension) {
            'csv'  => import_parse_csv($path),
            'xlsx' => import_parse_xlsx($path),
            'docx' => import_parse_docx($path),
            default => ['error' => 'Unsupported file type.'],
        };
    } catch (RuntimeException $exception) {
        return ['error' => $exception->getMessage()];
    }
}

/** Header row and example old-alumni rows for the downloadable Excel sample. */
function import_template_rows(): array
{
    return [
        ['Name', 'Birthday', 'Address', 'City / Municipality', 'Province', 'Education Level', 'Course', 'Year Graduated'],
        ['Maria Santos Reyes', '1968-05-14', 'Andagao', 'Kalibo', 'Aklan', 'College', 'BS Information Technology', '1990'],
        ['Juan Dela Cruz', '1975-11-02', 'Poblacion', 'New Washington', 'Aklan', 'College', 'Bachelor of Elementary Education', '1998'],
        ['Ana Villanueva', '1983-03-21', 'Estancia', 'Kalibo', 'Aklan', 'College', 'BS Nursing', '2005'],
    ];
}

function import_xlsx_column_letters(int $index): string
{
    $letters = '';
    $index++;
    while ($index > 0) {
        $letters = chr(65 + ($index - 1) % 26) . $letters;
        $index = intdiv($index - 1, 26);
    }

    return $letters;
}

/** Builds a ZIP archive with uncompressed entries (no zip extension needed). */
function import_zip_build(array $files): string
{
    $local = '';
    $central = '';
    $offset = 0;
    $dosTime = 0;
    $dosDate = 33;

    foreach ($files as $name => $data) {
        $name = (string) $name;
        $data = (string) $data;
        $crc = crc32($data);
        $size = strlen($data);

        $local .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $dosTime, $dosDate, $crc, $size, $size, strlen($name), 0)
            . $name . $data;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, $dosTime, $dosDate, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset)
            . $name;
        $offset += 30 + strlen($name) + $size;
    }

    $count = count($files);
    $footer = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($local), 0);

    return $local . $central . $footer;
}

/** Minimal .xlsx workbook holding one sheet of text cells. */
function import_build_xlsx(array $rows, string $sheetName = 'Alumni'): string
{
    $sheetRows = '';
    foreach (array_values($rows) as $rowIndex => $cells) {
        $rowNumber = $rowIndex + 1;
        $sheetRows .= '<row r="' . $rowNumber . '">';
        foreach (array_values($cells) as $columnIndex => $value) {
            $reference = import_xlsx_column_letters($columnIndex) . $rowNumber;
            $style = $rowNumber === 1 ? ' s="1"' : '';
            $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $sheetRows .= '<c r="' . $reference . '"' . $style . ' t="inlineStr"><is><t xml:space="preserve">' . $text . '</t></is></c>';
        }
        $sheetRows .= '</row>';
    }

    $header = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $sheetName = htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8');

    $parts = [
        '[Content_Types].xml' => $header
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>',
        '_rels/.rels' => $header
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => $header
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $sheetName . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>',
        'xl/_rels/workbook.xml.rels' => $header
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>',
        'xl/styles.xml' => $header
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            . '<borders count="1"><border/></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            . '</styleSheet>',
        'xl/worksheets/sheet1.xml' => $header
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<cols>'
            . '<col min="1" max="1" width="28" customWidth="1"/>'
            . '<col min="2" max="2" width="14" customWidth="1"/>'
            . '<col min="3" max="5" width="20" customWidth="1"/>'
            . '<col min="6" max="6" width="18" customWidth="1"/>'
            . '<col min="7" max="7" width="40" customWidth="1"/>'
            . '<col min="8" max="8" width="15" customWidth="1"/>'
            . '</cols>'
            . '<sheetData>' . $sheetRows . '</sheetData>'
            . '</worksheet>',
    ];

    return import_zip_build($parts);
}
