<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'auth.php';

requireLogin();

// Admin only
if (!isset($_SESSION['user_id']) || !in_array('admin', $_SESSION['roles'] ?? [])) {
    $_SESSION['error'] = "Access denied.";
    header('Location: index.php');
    exit;
}

$userId = (int)($_GET['id'] ?? 0);

if ($userId <= 0) {
    $_SESSION['error'] = "Invalid user ID.";
    header('Location: users.php');
    exit;
}

// Prevent self-deletion
if ($userId == $_SESSION['user_id']) {
    $_SESSION['error'] = "You cannot delete your own account.";
    header('Location: users.php');
    exit;
}

// Get user info
$stmt = $conn->prepare("SELECT u.*, s.name as school_name,
        (SELECT COUNT(*) FROM articles WHERE user_id = u.id) +
        (SELECT COUNT(*) FROM conferences WHERE user_id = u.id) +
        (SELECT COUNT(*) FROM books WHERE user_id = u.id) +
        (SELECT COUNT(*) FROM book_chapters WHERE user_id = u.id) +
        (SELECT COUNT(*) FROM research_projects WHERE user_id = u.id) +
        (SELECT COUNT(*) FROM grants WHERE user_id = u.id) +
        (SELECT COUNT(*) FROM patents WHERE user_id = u.id) as total_submissions
        FROM users u
        LEFT JOIN schools s ON u.school_id = s.id
        WHERE u.id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    $_SESSION['error'] = "User not found.";
    header('Location: users.php');
    exit;
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle confirmed deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
    try {
        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
            throw new Exception("Invalid security token. Please refresh and try again.");
        }

        // Record the deletion before the row disappears (audit_logs.user_id is
        // the acting admin, so this survives the delete).
        logAudit($conn, 'USER_DELETED', 'users', $userId);

        // Begin transaction
        $conn->beginTransaction();

        // Delete user's submissions
        $conn->prepare("DELETE FROM articles WHERE user_id = ?")->execute([$userId]);
        $conn->prepare("DELETE FROM conferences WHERE user_id = ?")->execute([$userId]);
        $conn->prepare("DELETE FROM books WHERE user_id = ?")->execute([$userId]);
        $conn->prepare("DELETE FROM book_chapters WHERE user_id = ?")->execute([$userId]);
        $conn->prepare("DELETE FROM research_projects WHERE user_id = ?")->execute([$userId]);
        $conn->prepare("DELETE FROM grants WHERE user_id = ?")->execute([$userId]);
        $conn->prepare("DELETE FROM patents WHERE user_id = ?")->execute([$userId]);

        // Delete user roles
        $conn->prepare("DELETE FROM user_roles WHERE user_id = ?")->execute([$userId]);

        // Delete user
        $conn->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);

        // Commit transaction
        $conn->commit();

        $_SESSION['success'] = "User '{$user['username']}' and all their submissions have been deleted.";
        header('Location: users.php');
        exit;

    } catch (Exception $e) {
        // Rollback on error
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if ($e instanceof PDOException && $e->getCode() === '23000') {
            // Foreign-key constraint: the user is still referenced elsewhere
            // (clearances, reviews, audit history, supervised students...).
            error_log("User {$userId} delete blocked by FK constraint: " . $e->getMessage());
            $_SESSION['error'] = "This user cannot be deleted because other records still reference them. Suspend the account instead.";
        } elseif ($e instanceof PDOException) {
            error_log("User {$userId} delete failed: " . $e->getMessage());
            $_SESSION['error'] = "Error deleting user. Please try again or suspend the account instead.";
        } else {
            $_SESSION['error'] = "Error deleting user: " . $e->getMessage();
        }
        header('Location: users.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delete User - Research Portal</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/app-shell.css">
    <link rel="stylesheet" href="CSS/submission-forms.css">
    <link rel="stylesheet" href="CSS/delete-user.css">
</head>
<body>
    <nav class="top-navbar">
        <div class="navbar-container">
            <div class="navbar-logo">
                <img src="img/zcasu-logo__1_-removebg-preview.png" alt="ZCASU">
                <h2>Research Portal</h2>
            </div>
            <ul class="navbar-menu">
                <li><a href="users.php">Back to Users</a></li>
                <li><a href="logout.php" style="color: var(--danger-color);">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="page-container">
        <div class="confirm-container">
            <div class="warning-header">
                <div class="warning-icon">⚠️</div>
                <h1>Confirm User Deletion</h1>
                <p>This action cannot be undone</p>
            </div>

            <div class="user-details">
                <h3>User to be deleted:</h3>
                <p><strong>Username:</strong> <?php echo htmlspecialchars($user['username']); ?></p>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
                <?php if ($user['school_name']): ?>
                    <p><strong>School:</strong> <?php echo htmlspecialchars($user['school_name']); ?></p>
                <?php endif; ?>
                <p><strong>Total Submissions:</strong> <?php echo $user['total_submissions']; ?></p>
                <p><strong>Member Since:</strong> <?php echo date('M d, Y', strtotime($user['created_at'])); ?></p>
            </div>

            <div class="warning-list">
                <h4>⚠️ Warning: The following will be permanently deleted:</h4>
                <ul>
                    <li>User account and profile</li>
                    <li>All research submissions (<?php echo $user['total_submissions']; ?> items)</li>
                    <li>All user roles and permissions</li>
                    <li>This action is <strong>irreversible</strong></li>
                </ul>
            </div>

            <form method="POST" onsubmit="return confirm('Are you absolutely sure you want to delete this user? Type YES to confirm.');">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <div class="form-actions">
                    <a href="users.php" class="btn-cancel">Cancel</a>
                    <button type="submit" name="confirm_delete" class="btn-danger">
                        Yes, Delete User Permanently
                    </button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
