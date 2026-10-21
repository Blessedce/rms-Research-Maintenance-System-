<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'FileUpload.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$fileId = (int)($_GET['file'] ?? 0);

if ($fileId <= 0) {
    die("Invalid file ID.");
}

$fileUpload = new FileUpload($conn);
$file = $fileUpload->getFileById($fileId);

if (!$file) {
    die("File not found.");
}

// SECURITY: this used to serve any file to any logged-in user who
// guessed/incremented ?file=<id> — there was no ownership check at all.
// Only the uploader, the owner of the submission the file is attached to,
// or an admin may download it.
$isAdmin = in_array('admin', $_SESSION['roles'] ?? []);
if (!$fileUpload->canAccessFile($file, $_SESSION['user_id'], $isAdmin)) {
    die("Access denied.");
}

// SECURITY: the stored path must resolve to a real file strictly inside
// RMS_DATA_DIR/uploads (guards against a tampered file_path / traversal).
if (!rms_path_within($file['file_path'], RMS_DATA_DIR . '/uploads')) {
    die("File no longer exists on server.");
}
$realFile = realpath($file['file_path']);
if ($realFile === false || !is_file($realFile)) {
    die("File no longer exists on server.");
}

// Set headers for download (sanitised filename, nosniff)
rms_send_download_headers($realFile, (string)($file['file_original_name'] ?? basename($realFile)));

// Output file
readfile($realFile);
exit;
?>