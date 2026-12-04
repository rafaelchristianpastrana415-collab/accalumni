<?php
require_once __DIR__ . '/../../app/bootstrap.php';

require_admin();

$claimId = query_int('id');
$claim = $claimId > 0 ? db_one('SELECT * FROM profile_claims WHERE id = ?', [$claimId]) : null;
$file = $claim !== null ? claim_document_file($claim) : null;

if ($file === null) {
    http_response_code(404);
    exit('Document not found.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file) ?: '';
$allowed = ['image/jpeg', 'image/png', 'application/pdf'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(415);
    exit('Unsupported document type.');
}

$filename = (string) ($claim['document_name'] ?? 'document');
$filename = str_replace(['"', "\r", "\n"], '', basename($filename));
$disposition = $mime === 'application/pdf' ? 'attachment' : 'inline';

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($file));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');

readfile($file);
exit;
