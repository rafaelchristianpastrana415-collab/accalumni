<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $path = ltrim($path, '/');
    return $path === '' ? APP_URL : APP_URL . '/' . $path;
}

function asset_url(string $path): string
{
    $path = ltrim($path, '/');
    $absolute = BASE_PATH . '/public/' . $path;
    $version = is_file($absolute) ? (string) filemtime($absolute) : '1';
    return app_url($path) . '?v=' . $version;
}

function redirect(string $path): never
{
    header('Location: ' . app_url($path));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function consume_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function post(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function query(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_is_valid(): bool
{
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($token) && $token !== '' && hash_equals(csrf_token(), $token);
}

function verify_csrf(): void
{
    if (!is_post() || csrf_is_valid()) {
        return;
    }
    http_response_code(419);
    exit('Your session has expired. Please go back, refresh the page and try again.');
}

function format_date(?string $date, string $fallback = '—'): string
{
    if (!$date) {
        return $fallback;
    }
    $timestamp = strtotime($date);
    return $timestamp === false ? $fallback : date('M j, Y', $timestamp);
}

function format_datetime(?string $value, string $fallback = '—'): string
{
    if (!$value) {
        return $fallback;
    }
    $timestamp = strtotime($value);
    return $timestamp === false ? $fallback : date('M j, Y g:i A', $timestamp);
}

function format_time(?string $time): string
{
    if (!$time) {
        return '';
    }
    $timestamp = strtotime($time);
    return $timestamp === false ? '' : date('g:i A', $timestamp);
}

function time_ago(string $datetime): string
{
    $timestamp = strtotime($datetime);
    if ($timestamp === false) {
        return $datetime;
    }
    $diff = time() - $timestamp;
    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' min ago';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' hr ago';
    }
    if ($diff < 604800) {
        return floor($diff / 86400) . ' day' . (floor($diff / 86400) > 1 ? 's' : '') . ' ago';
    }
    return format_date($datetime);
}

function capitalize_name(string $value): string
{
    $value = trim((string) preg_replace('/\s+/', ' ', $value));
    if ($value === '') {
        return '';
    }

    return (string) preg_replace_callback(
        "/(^|[\\s\\x27-])(\\p{L})/u",
        static fn (array $matches): string => $matches[1] . mb_strtoupper($matches[2], 'UTF-8'),
        $value
    );
}

function full_name(array $row): string
{
    $parts = [
        capitalize_name((string) ($row['first_name'] ?? '')),
        capitalize_name((string) ($row['middle_name'] ?? '')),
        capitalize_name((string) ($row['last_name'] ?? '')),
    ];
    $name = trim(preg_replace('/\s+/', ' ', implode(' ', $parts)) ?? '');
    if (!empty($row['suffix'])) {
        $name .= ' ' . $row['suffix'];
    }
    return $name;
}

function initials(array $row): string
{
    $first = $row['first_name'] ?? '';
    $last = $row['last_name'] ?? '';
    $value = strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
    return $value !== '' ? $value : 'AC';
}

function education_levels(): array
{
    return ['Kindergarten', 'Elementary', 'High School', 'Junior High School', 'Senior High School', 'College', 'Postgraduate'];
}

function grade_level_options(): array
{
    return [
        'Kindergarten'      => ['Kinder 1', 'Kinder 2'],
        'Elementary'        => ['Grade 6'],
        'High School'       => ['1st Year', '2nd Year', '3rd Year', '4th Year'],
        'Junior High School' => ['Grade 10'],
        'Senior High School' => ['Grade 12'],
        'College'           => [],
        'Postgraduate'      => [],
    ];
}

function graduation_periods(): array
{
    return ['1st Semester', '2nd Semester', 'Summer'];
}

function strand_options(): array
{
    return ['STEM', 'ABM', 'HUMSS', 'GAS', 'TVL - ICT', 'TVL - HE', 'TVL - IA'];
}

/** Official course and program options, read from the single source of truth. */
function course_options(): array
{
    static $options = null;
    if ($options === null) {
        $options = [];
        foreach (db_all('SELECT id, code, name FROM courses ORDER BY sort_order ASC, name ASC') as $course) {
            $name = trim((string) $course['name']);
            $isDuplicate = false;
            foreach ($options as $existingName) {
                if (strcasecmp($existingName, $name) === 0) {
                    $isDuplicate = true;
                    break;
                }
            }
            if (!$isDuplicate) {
                $options[(int) $course['id']] = $name;
            }
        }
    }
    return $options;
}

/** Returns the official spelling of a course, or null when it is not on the list. */
function canonical_course(string $course): ?string
{
    $course = trim((string) preg_replace('/\s+/', ' ', $course));
    if ($course === '') {
        return null;
    }
    foreach (course_options() as $name) {
        if (strcasecmp($name, $course) === 0) {
            return $name;
        }
    }
    return null;
}

function civil_status_options(): array
{
    return ['Single', 'Married', 'Widowed', 'Separated'];
}

function gender_options(): array
{
    return ['Male', 'Female'];
}

function employment_status_options(): array
{
    return ['Employed', 'Self-employed', 'Unemployed', 'Studying'];
}

/** Country calling codes for phone inputs, Philippines first. */
function dial_code_options(): array
{
    $options = [];
    foreach (location_countries() as $country) {
        $dial = ltrim(trim((string) ($country['phone_code'] ?? '')), '+');
        if ($dial === '') {
            continue;
        }
        $options[] = [
            'iso2' => $country['iso2'],
            'name' => $country['name'],
            'dial' => $dial,
        ];
    }
    usort($options, function (array $a, array $b): int {
        if ($a['iso2'] === 'PH') {
            return -1;
        }
        if ($b['iso2'] === 'PH') {
            return 1;
        }
        return strcasecmp($a['name'], $b['name']);
    });
    return $options;
}

/** Returns the country row for a dial-code selection, or null. */
function dial_code_country(string $iso2): ?array
{
    $iso2 = strtoupper(trim($iso2));
    if ($iso2 === '') {
        return null;
    }
    $country = location_country($iso2);
    $dial = ltrim(trim((string) ($country['phone_code'] ?? '')), '+');
    if ($country === null || $dial === '') {
        return null;
    }
    $country['phone_code'] = $dial;
    return $country;
}

/** Converts an ISO 3166-1 alpha-2 code into its flag emoji. */
function flag_emoji(string $iso2): string
{
    $iso2 = strtoupper(trim($iso2));
    if (strlen($iso2) !== 2 || !ctype_alpha($iso2)) {
        return '';
    }
    return mb_chr(0x1F1E6 + ord($iso2[0]) - 65, 'UTF-8')
        . mb_chr(0x1F1E6 + ord($iso2[1]) - 65, 'UTF-8');
}

function level_field_rules(): array
{
    return [
        'Kindergarten'       => ['grade' => true,  'strand' => false, 'course' => false, 'period' => false],
        'Elementary'         => ['grade' => true,  'strand' => false, 'course' => false, 'period' => false],
        'High School'        => ['grade' => true,  'strand' => false, 'course' => false, 'period' => false],
        'Junior High School' => ['grade' => true,  'strand' => false, 'course' => false, 'period' => false],
        'Senior High School' => ['grade' => true,  'strand' => true,  'course' => false, 'period' => false],
        'College'            => ['grade' => false, 'strand' => false, 'course' => true,  'period' => true],
        'Postgraduate'       => ['grade' => false, 'strand' => false, 'course' => true,  'period' => false],
    ];
}

function level_badge(string $level): string
{
    return match ($level) {
        'Kindergarten'       => 'badge badge-pink',
        'Elementary'         => 'badge badge-blue',
        'High School'        => 'badge badge-muted',
        'Junior High School' => 'badge badge-teal',
        'Senior High School' => 'badge badge-gold',
        'College'            => 'badge badge-green',
        'Postgraduate'       => 'badge badge-teal',
        default              => 'badge',
    };
}

function truncate(string $text, int $length = 160): string
{
    $text = trim(strip_tags($text));
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $length - 1)) . '…';
}

function nl2p(string $text): string
{
    $escaped = e($text);
    $paragraphs = preg_split('/\r\n|\r|\n{2,}/', $escaped) ?: [];
    $paragraphs = array_filter(array_map('trim', $paragraphs), static fn ($p) => $p !== '');
    return implode('', array_map(static fn ($p) => '<p>' . nl2br($p) . '</p>', $paragraphs));
}

/**
 * Validates and stores an uploaded JPG/PNG image. Returns the generated name.
 * @throws RuntimeException with a message safe to display to the user.
 */
function upload_image(array $file, string $absoluteDir): string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Please choose a picture to upload.');
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('The picture must not be larger than 2 MB.');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The picture could not be uploaded. Please try again.');
    }
    if (($file['size'] ?? 0) > UPLOAD_MAX_BYTES) {
        throw new RuntimeException('The picture must not be larger than 2 MB.');
    }

    $tmpName = $file['tmp_name'] ?? '';
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new RuntimeException('The upload could not be verified. Please try again.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpName) ?: '';
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only JPG and PNG pictures are accepted.');
    }
    if (@getimagesize($tmpName) === false) {
        throw new RuntimeException('The file is not a valid image.');
    }

    if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true) && !is_dir($absoluteDir)) {
        throw new RuntimeException('The upload folder is not writable.');
    }

    $filename = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $destination = rtrim($absoluteDir, '/\\') . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmpName, $destination)) {
        throw new RuntimeException('The picture could not be saved. Please try again.');
    }

    return $filename;
}

function pending_form_picture(string $form): ?string
{
    $filename = $_SESSION['pending_form_pictures'][$form] ?? null;
    $valid = is_string($filename) && preg_match('/^\d{8}-[a-f0-9]{16}\.(jpg|png)$/', $filename);

    if (!$valid || !is_file(STORAGE_PATH . '/tmp/' . $filename)) {
        unset($_SESSION['pending_form_pictures'][$form]);
        return null;
    }

    return $filename;
}

function store_pending_form_picture(string $form, array $file): string
{
    $filename = upload_image($file, STORAGE_PATH . '/tmp');
    $previous = pending_form_picture($form);
    $_SESSION['pending_form_pictures'][$form] = $filename;

    if ($previous !== null && $previous !== $filename) {
        @unlink(STORAGE_PATH . '/tmp/' . $previous);
    }

    return $filename;
}

function clear_pending_form_picture(string $form): ?string
{
    $filename = pending_form_picture($form);
    unset($_SESSION['pending_form_pictures'][$form]);
    if (($_SESSION['pending_form_pictures'] ?? []) === []) {
        unset($_SESSION['pending_form_pictures']);
    }

    return $filename;
}

/** Deletes a file that lives under public/uploads. */
function remove_upload(?string $relativePath): void
{
    if (!$relativePath || !str_starts_with($relativePath, 'uploads/')) {
        return;
    }
    $absolute = BASE_PATH . '/public/' . $relativePath;
    if (is_file($absolute)) {
        @unlink($absolute);
    }
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

/** Sends a JSON payload with a long-lived cache policy and ETag revalidation. */
function json_cached_response(array $payload, int $maxAge = 604800): never
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $etag = '"' . sha1((string) $json) . '"';

    header('Cache-Control: public, max-age=' . $maxAge . ', stale-while-revalidate=86400');
    header('ETag: ' . $etag);

    $ifNoneMatch = trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
    if ($ifNoneMatch !== '' && trim($ifNoneMatch, 'W/"') === trim($etag, '"')) {
        http_response_code(304);
        exit;
    }

    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo $json;
    exit;
}

function paginate(int $total, int $perPage, int $page): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    return [
        'total'    => $total,
        'per_page' => $perPage,
        'page'     => $page,
        'pages'    => $pages,
        'offset'   => ($page - 1) * $perPage,
        'from'     => $total === 0 ? 0 : ($page - 1) * $perPage + 1,
        'to'       => min($total, $page * $perPage),
    ];
}

function query_string(array $overrides = []): string
{
    $params = array_merge($_GET, $overrides);
    foreach ($params as $key => $value) {
        if ($value === '' || $value === null) {
            unset($params[$key]);
        }
    }
    return $params === [] ? '' : '?' . http_build_query($params);
}

function current_script(): string
{
    return basename($_SERVER['SCRIPT_NAME'] ?? '');
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function random_code(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function generate_reference_no(): string
{
    do {
        $reference = 'ACC-' . date('Y') . '-' . str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        $exists = db_value('SELECT COUNT(*) FROM alumni WHERE reference_no = ?', [$reference], 0);
    } while ((int) $exists > 0);

    return $reference;
}

function post_int(string $key, int $default = 0): int
{
    $value = filter_input(INPUT_POST, $key, FILTER_VALIDATE_INT);
    return $value === false || $value === null ? $default : $value;
}

function query_int(string $key, int $default = 0): int
{
    $value = filter_input(INPUT_GET, $key, FILTER_VALIDATE_INT);
    return $value === false || $value === null ? $default : $value;
}

function masked_email(string $email): string
{
    [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');
    if ($domain === '') {
        return $email;
    }
    $visible = mb_substr($user, 0, 2);
    return $visible . str_repeat('•', max(2, mb_strlen($user) - 2)) . '@' . $domain;
}

function selected(string|int|null $value, string|int|null $current): string
{
    return (string) $value === (string) $current ? 'selected' : '';
}

function checked(bool $condition): string
{
    return $condition ? 'checked' : '';
}

/** Page numbers for a pagination control, with null used as an ellipsis. */
function pagination_window(int $page, int $pages): array
{
    if ($pages <= 8) {
        return range(1, $pages);
    }
    $items = [1];
    $start = max(2, $page - 1);
    $end = min($pages - 1, $page + 1);
    if ($start > 2) {
        $items[] = null;
    }
    for ($i = $start; $i <= $end; $i++) {
        $items[] = $i;
    }
    if ($end < $pages - 1) {
        $items[] = null;
    }
    $items[] = $pages;
    return $items;
}
