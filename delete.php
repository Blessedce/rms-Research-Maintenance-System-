<?php
require_once 'session_init.php';
require_once 'db.php';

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

    // Delete the submission
    $stmt = $conn->prepare("DELETE FROM $tableName WHERE id = ?");
    if ($stmt->execute([$id])) {
        $_SESSION['success'] = "Submission deleted successfully!";
    } else {
        $_SESSION['error'] = "Failed to delete submission.";
    }

} catch (PDOException $e) {
    $_SESSION['error'] = "Error deleting submission: " . $e->getMessage();
}

// Redirect back
if ($isAdmin && isset($_POST['from']) && $_POST['from'] === 'admin') {
    header('Location: admin.php?view=' . $type . 's');
} else {
    header('Location: index.php');
}
exit;
