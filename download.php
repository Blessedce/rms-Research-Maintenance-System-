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

if (!file_exists($file['file_path'])) {
    die("File no longer exists on server.");
}

// Set headers for download
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $file['file_original_name'] . '"');
header('Content-Length: ' . filesize($file['file_path']));
header('Cache-Control: must-revalidate');
header('Pragma: public');

// Output file
readfile($file['file_path']);
exit;
?>