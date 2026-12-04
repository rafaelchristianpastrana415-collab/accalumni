<?php
// Router for the PHP built-in server: php -S localhost:8000 -t public public/router.php
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if (preg_match('#^/uploads(?:/|$)#i', $path) === 1
    && preg_match('/\.(?:jpe?g|png)$/i', $path) !== 1) {
    http_response_code(404);
    exit;
}

$aliases = [
    '/verify-otp'       => __DIR__ . '/api/verify-otp.php',
    '/verify-otp/'      => __DIR__ . '/api/verify-otp.php',
    '/resend-otp'       => __DIR__ . '/api/resend-otp.php',
    '/resend-otp/'      => __DIR__ . '/api/resend-otp.php',
];

if (isset($aliases[$path])) {
    require $aliases[$path];
    return true;
}

return false;
