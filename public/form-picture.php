<?php
require_once __DIR__ . '/../app/bootstrap.php';

$form = query('form');
if (!in_array($form, ['register', 'claim'], true)) {
    http_response_code(404);
    exit;
}

$filename = pending_form_picture($form);
if ($filename === null) {
    http_response_code(404);
    exit;
}

$path = STORAGE_PATH . '/tmp/' . $filename;
$mime = str_ends_with($filename, '.png') ? 'image/png' : 'image/jpeg';
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: private, no-store, max-age=0');
readfile($path);
