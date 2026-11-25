<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'auth.php';

requireLogin();

// Admin only
if (!isset($_SESSION['user_id']) || !isAdmin()) {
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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
            throw new Exception("Invalid security token. Please refresh and try again.");
        }

        $submittedRoles = $_POST['roles'] ?? [];
        if (!is_array($submittedRoles)) {
            $submittedRoles = [];
        }

        // Whitelist submitted role ids against the roles table
        $validRoleIds = array_map('intval', $conn->query("SELECT id FROM roles")->fetchAll(PDO::FETCH_COLUMN));
        $newRoles = array_values(array_unique(array_intersect(
            array_map('intval', array_filter($submittedRoles, 'is_scalar')),
            $validRoleIds
        )));

        // Prevent removing all roles
        if (empty($newRoles)) {
            throw new Exception("User must have at least one role.");
        }

        // Prevent an admin from removing their own admin role
        if ($userId === (int)$_SESSION['user_id']) {
            $adminRoleStmt = $conn->prepare("SELECT id FROM roles WHERE name = 'admin' LIMIT 1");
            $adminRoleStmt->execute();
            $adminRoleId = $adminRoleStmt->fetchColumn();
            if ($adminRoleId !== false && !in_array((int)$adminRoleId, $newRoles, true)) {
                throw new Exception("You cannot remove your own admin role.");
            }
        }

        try {
            $conn->beginTransaction();

            // Delete existing roles
            $stmt = $conn->prepare("DELETE FROM user_roles WHERE user_id = ?");
            $stmt->execute([$userId]);

            // Insert new roles
            $stmt = $conn->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
            foreach ($newRoles as $roleId) {
                $stmt->execute([$userId, $roleId]);
            }

            $conn->commit();
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log("Role update failed for user {$userId}: " . $e->getMessage());
            throw new Exception("Failed to update user roles. Please try again.");
        }

        logAudit($conn, 'USER_ROLES_UPDATED', 'users', $userId);

        $_SESSION['success'] = "User roles updated successfully!";
        header('Location: users.php');
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Get user info
$stmt = $conn->prepare("SELECT u.*, s.name as school_name FROM users u LEFT JOIN schools s ON u.school_id = s.id WHERE u.id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    $_SESSION['error'] = "User not found.";
    header('Location: users.php');
    exit;
}

// Friendly role names for the checkboxes
$roleTitles = [
    'admin' => 'Administrator',
    'ethics_committee' => 'Ethics Committee',
    'lecturer' => 'Lecturer',
    'student' => 'Student',
    'author' => 'Author',
    'reviewer' => 'Reviewer',
    'editor' => 'Editor',
];

// Get all roles
$roles = $conn->query("SELECT * FROM roles ORDER BY FIELD(name, 'admin', 'ethics_committee', 'lecturer', 'student') = 0, FIELD(name, 'admin', 'ethics_committee', 'lecturer', 'student'), name")->fetchAll(PDO::FETCH_ASSOC);

// Get user's current roles
$stmt = $conn->prepare("SELECT role_id FROM user_roles WHERE user_id = ?");
$stmt->execute([$userId]);
$userRoles = $stmt->fetchAll(PDO::FETCH_COLUMN);

$error = $error ?? '';

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User Roles - Research Portal</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/app-shell.css">
    <link rel="stylesheet" href="CSS/submission-forms.css">
    <link rel="stylesheet" href="CSS/edit-user.css">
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
        <div class="form-container">
            <div class="form-header">
                <h1>Edit User Roles</h1>
                <p>Manage permissions and access levels</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <strong>✗</strong> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <div class="user-info-box">
                <h3><?php echo htmlspecialchars($user['username']); ?></h3>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
                <?php if ($user['school_name']): ?>
                    <p><strong>School:</strong> <?php echo htmlspecialchars($user['school_name']); ?></p>
                <?php endif; ?>
                <p><strong>Member Since:</strong> <?php echo date('M d, Y', strtotime($user['created_at'])); ?></p>
            </div>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <div class="form-group">
                    <label style="font-size: 1.1rem; font-weight: 700; margin-bottom: 1rem; display: block;">
                        Select Roles (at least one required):
                    </label>
                    <?php foreach ($roles as $role): ?>
                        <label class="role-checkbox <?php echo in_array($role['id'], $userRoles) ? 'checked' : ''; ?>">
                            <div style="display: flex; align-items: start;">
                                <input
                                    type="checkbox"
                                    name="roles[]"
                                    value="<?php echo $role['id']; ?>"
                                    <?php echo in_array($role['id'], $userRoles) ? 'checked' : ''; ?>
                                    onchange="this.closest('.role-checkbox').classList.toggle('checked', this.checked)"
                                >
                                <div>
                                    <div class="role-title"><?php echo htmlspecialchars($roleTitles[$role['name']] ?? ucwords(str_replace('_', ' ', $role['name']))); ?></div>
                                    <p class="role-description">
                                        <?php
                                        $descriptions = [
                                            'admin' => 'Full system access: manage users and roles, admin panel, all submissions, and ethics review',
                                            'ethics_committee' => 'Reviews and decides ethical clearance applications (approve, reject, request revisions) and sees their documents. No admin rights',
                                            'lecturer' => 'Academic staff (normally set from SIS): supervises students and submits research outputs',
                                            'student' => 'Student researcher (normally set from SIS): submits topics and ethical clearance applications',
                                            'author' => 'Not used by the system yet',
                                            'reviewer' => 'Not used by the system yet. For ethics review, use Ethics Committee',
                                            'editor' => 'Not used by the system yet',
                                        ];
                                        echo $descriptions[$role['name']] ?? 'User role with specific permissions';
                                        ?>
                                    </p>
                                </div>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="form-actions">
                    <a href="users.php" class="btn-cancel">Cancel</a>
                    <button type="submit" class="btn-primary">Update Roles</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>