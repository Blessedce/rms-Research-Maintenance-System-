<?php
/**
 * Serves the "Proof of Payment" / "Research Attachment" files stored on an
 * ethical clearance application.
 *
 * BUG FIX: ethics_review.php, supervisor_review.php, and my_clearances.php
 * have all linked to "download_attachment.php?id=..&type=.." since the
 * attachment feature was built, but this file never existed — every one of
 * those links 404'd, meaning students, supervisors, and the ethics
 * committee could never actually retrieve the uploaded evidence. This
 * implements it against the real storage: ethical_clearances.proof_of_payment
 * / research_attachment hold a path (relative to this file's directory, see
 * FileUpload.php's uploadClearanceFile()), not a FileUpload-table row like
 * download.php serves.
 */
require_once 'session_init.php';
require_once 'db.php';
require_once __DIR__ . '/auth.php';
require_once 'Ethicalclearance.php';
require_once 'FileUpload.php'; // for UPLOAD_BASE_DIR (also loads paths.php)

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$clearanceId = (int)($_GET['id'] ?? 0);
$type = $_GET['type'] ?? '';

if ($clearanceId <= 0 || !in_array($type, ['payment', 'research'], true)) {
    die("Invalid request.");
}

$clearanceObj = new EthicalClearance($conn);
$clearance = $clearanceObj->getClearanceById($clearanceId);

if (!$clearance) {
    die("Clearance application not found.");
}

// SECURITY: only the applicant, an assigned supervisor/co-supervisor, or an
// admin (ethics committee) may download attachments for this application.
$userId = $_SESSION['user_id'];
$isAdmin = isAdmin();
$isOwner = isset($clearance['user_id']) && (int)$clearance['user_id'] === (int)$userId;
$supervisorIds = array_filter([
    $clearance['supervisor_id'] ?? null,
    $clearance['co_supervisor1_id'] ?? null,
    $clearance['co_supervisor2_id'] ?? null,
]);
$isSupervisor = in_array((int)$userId, array_map('intval', $supervisorIds), true);
// Ethics Committee members see documents once the application has passed the
// supervisor stage (i.e. it is, or has been, before the committee).
$isCommittee = hasRole('ethics_committee')
    && in_array($clearance['supervisor_approval_status'] ?? '', ['approved', 'not_required'], true);

if (!$isAdmin && !$isOwner && !$isSupervisor && !$isCommittee) {
    die("Access denied.");
}

$pathColumn = $type === 'payment' ? 'proof_of_payment' : 'research_attachment';
$nameColumn = $type === 'payment' ? 'proof_of_payment_filename' : 'research_attachment_filename';

$relativePath = $clearance[$pathColumn] ?? null;
if (empty($relativePath)) {
    die("No file attached.");
}

// SECURITY: resolve against RMS_DATA_DIR (where the stored 'uploads/...'
// path is relative to, see paths.php) and confirm the real path stays
// strictly inside the upload base dir — same guard deleteClearanceFile()
// uses — before ever touching the filesystem, in case the stored value were
// ever tampered with.
$fullPath = rms_data_path($relativePath);
if (!rms_path_within($fullPath, UPLOAD_BASE_DIR)) {
    die("File not found.");
}
$realFile = realpath($fullPath);

if ($realFile === false || !is_file($realFile)) {
    die("File no longer exists on server.");
}

$downloadName = $clearance[$nameColumn] ?? basename($realFile);

rms_send_download_headers($realFile, (string)$downloadName);

readfile($realFile);
exit;
