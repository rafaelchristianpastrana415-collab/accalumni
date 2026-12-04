<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

function load_env_file(string $path): array
{
    $values = [];
    if (!is_file($path)) {
        return $values;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if (strlen($value) >= 2) {
            $first = $value[0];
            $last = $value[strlen($value) - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $value = substr($value, 1, -1);
            }
        }
        $values[$key] = $value;
    }

    return $values;
}

$GLOBALS['__env'] = load_env_file(BASE_PATH . '/.env');

function env(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['__env'][$key] ?? null;
    if ($value === null || $value === '') {
        return $default;
    }
    $normalized = strtolower((string) $value);
    return match ($normalized) {
        'true', '1', 'yes', 'on' => true,
        'false', '0', 'no', 'off' => false,
        'null' => null,
        default => $value,
    };
}

define('APP_NAME', (string) env('APP_NAME', 'ACC Alumni Management System'));
define('APP_URL', rtrim((string) env('APP_URL', 'http://localhost:8000'), '/'));
define('APP_DEBUG', (bool) env('APP_DEBUG', false));
define('APP_TIMEZONE', (string) env('APP_TIMEZONE', 'Asia/Manila'));

define('DB_HOST', (string) env('DB_HOST', '127.0.0.1'));
define('DB_PORT', (int) env('DB_PORT', 3306));
define('DB_NAME', (string) env('DB_NAME', 'acc_alumni'));
define('DB_USER', (string) env('DB_USER', 'root'));
define('DB_PASS', (string) env('DB_PASS', ''));

define('MAIL_HOST', (string) env('MAIL_HOST', ''));
define('MAIL_PORT', (int) env('MAIL_PORT', 587));
define('MAIL_USERNAME', (string) env('MAIL_USERNAME', ''));
define('MAIL_PASSWORD', (string) env('MAIL_PASSWORD', ''));
define('MAIL_ENCRYPTION', (string) env('MAIL_ENCRYPTION', 'tls'));
define('MAIL_FROM_ADDRESS', (string) env('MAIL_FROM_ADDRESS', 'alumniacc6@gmail.com'));
define('MAIL_FROM_NAME', (string) env('MAIL_FROM_NAME', APP_NAME));
define('DEV_SHOW_CODE', (bool) env('DEV_SHOW_CODE', false));

define('UPLOAD_MAX_BYTES', 2 * 1024 * 1024);
define('UPLOAD_DIR', BASE_PATH . '/public/uploads');
define('STORAGE_PATH', BASE_PATH . '/storage');

date_default_timezone_set(APP_TIMEZONE);

if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', STORAGE_PATH . '/logs/php-error.log');
}
