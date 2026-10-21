<?php
require_once 'session_init.php';
require_once 'db.php';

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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
            throw new Exception("Invalid security token. Please refresh and try again.");
        }

        $newRoles = $_POST['roles'] ?? [];

        // Prevent removing all roles
        if (empty($newRoles)) {
            throw new Exception("User must have at least one role.");
        }

        // Delete existing roles
        $stmt = $conn->prepare("DELETE FROM user_roles WHERE user_id = ?");
        $stmt->execute([$userId]);

        // Insert new roles
        foreach ($newRoles as $roleId) {
            $stmt = $conn->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
            $stmt->execute([$userId, $roleId]);
        }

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

// Get all roles
$roles = $conn->query("SELECT * FROM roles")->fetchAll(PDO::FETCH_ASSOC);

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
                                    <div class="role-title"><?php echo ucfirst($role['name']); ?></div>
                                    <p class="role-description">
                                        <?php
                                        $descriptions = [
                                            'admin' => 'Full system access - can manage users, view all submissions, and access admin panel',
                                            'author' => 'Standard user - can create, edit, and manage their own research submissions',
                                            'reviewer' => 'Can review ethical clearance applications and provide feedback',
                                            'guest' => 'Read-only access - can view but not create or edit submissions'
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