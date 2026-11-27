<?php
/**
 * Serves an uploaded letter signature image (stored in the protected uploads
 * folder, which is not reachable directly from the web) to logged-in users,
 * for display on approval letters and the Letter signatories page.
 */
require_once 'session_init.php';
require_once 'db.php';
require_once 'auth.php';
require_once 'LetterSignatory.php';

requireLogin();

$row = (new LetterSignatory($conn))->find((int)($_GET['id'] ?? 0));
if (!$row || empty($row['signature_path']) || strpos($row['signature_path'], 'uploads/') !== 0) {
    http_response_code(404);
    exit;
}
$path = rms_data_path($row['signature_path']);
if (!rms_path_within($path, RMS_DATA_DIR . '/uploads') || !is_file($path)) {
    http_response_code(404);
    exit;
}
$info = @getimagesize($path);
$mime = $info['mime'] ?? '';
if (!in_array($mime, ['image/png', 'image/jpeg'], true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($path);
