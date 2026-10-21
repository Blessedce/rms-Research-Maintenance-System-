<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'auth.php';   // logAudit()
require_once 'paths.php';  // RMS_DATA_DIR / rms_path_within()

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// SECURITY: deletion must only ever happen via POST with a valid CSRF token.
// The old version accepted a plain GET request (delete.php?type=...&id=...),
// which is forgeable: any third-party page could get a logged-in admin's
// browser to send that request automatically (e.g. via <img src="...">),
// deleting records the admin never intended to touch. Requiring a session-
// bound token that only our own forms know means a forged cross-site
// request can no longer succeed.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = "Invalid request method.";
    header('Location: index.php');
    exit;
}

$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';
if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
    $_SESSION['error'] = "Invalid security token. Please refresh and try again.";
    header('Location: index.php');
    exit;
}

// Get parameters
$type = $_POST['type'] ?? '';
$id = (int)($_POST['id'] ?? 0);

if (empty($type) || $id <= 0) {
    $_SESSION['error'] = "Invalid delete request.";
    header('Location: index.php');
    exit;
}

// Check if user is admin OR owns the submission
$isAdmin = in_array('admin', $_SESSION['roles'] ?? []);
$userId = $_SESSION['user_id'];

// Map types to table names
$tableMap = [
    'article' => 'articles',
    'conference' => 'conferences',
    'book' => 'books',
    'chapter' => 'book_chapters',
    'project' => 'research_projects',
    'grant' => 'grants',
    'patent' => 'patents'
];

if (!isset($tableMap[$type])) {
    $_SESSION['error'] = "Invalid submission type.";
    header('Location: index.php');
    exit;
}

$tableName = $tableMap[$type];

try {
    // Check ownership if not admin
    if (!$isAdmin) {
        $stmt = $conn->prepare("SELECT user_id FROM $tableName WHERE id = ?");
        $stmt->execute([$id]);
        $submission = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$submission || $submission['user_id'] != $userId) {
            $_SESSION['error'] = "You don't have permission to delete this submission.";
            header('Location: index.php');
            exit;
        }
    }

    // Collect attached files before removing their rows
    $stmt = $conn->prepare("SELECT file_path FROM submission_files WHERE submission_type = ? AND submission_id = ?");
    $stmt->execute([$type, $id]);
    $attachedPaths = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Delete the submission and its file rows together
    $conn->beginTransaction();
    $stmt = $conn->prepare("DELETE FROM submission_files WHERE submission_type = ? AND submission_id = ?");
    $stmt->execute([$type, $id]);
    $stmt = $conn->prepare("DELETE FROM $tableName WHERE id = ?");
    $deleted = $stmt->execute([$id]);
    $conn->commit();

    if ($deleted) {
        // Remove files on disk - only ever inside RMS_DATA_DIR/uploads.
        $uploadsRoot = RMS_DATA_DIR . '/uploads';
        foreach ($attachedPaths as $relPath) {
            if (empty($relPath)) {
                continue;
            }
            $fullPath = rms_data_path($relPath);
            if (rms_path_within($fullPath, $uploadsRoot)) {
                $realFile = realpath($fullPath);
                if ($realFile !== false && is_file($realFile) && !@unlink($realFile)) {
                    error_log("delete.php: could not remove file $realFile");
                }
            }
        }
        logAudit($conn, 'DELETE', $tableName, $id);
        $_SESSION['success'] = "Submission deleted successfully!";
    } else {
        $_SESSION['error'] = "Failed to delete submission.";
    }

} catch (PDOException $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log("delete.php: error deleting $tableName #$id: " . $e->getMessage());
    $_SESSION['error'] = "Error deleting submission. Please try again or contact support.";
}

// Redirect back
if ($isAdmin && isset($_POST['from']) && $_POST['from'] === 'admin') {
    header('Location: admin.php?view=' . $type . 's');
} else {
    header('Location: index.php');
}
exit;
