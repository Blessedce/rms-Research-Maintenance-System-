<?php
/**
 * User Activity — admin-only audit trail viewer for a single user.
 *
 * BUG FIX: users.php has linked every row to "user_activity.php?id=..." since
 * the user table was built, but this file never existed — clicking "Activity"
 * on any user 404'd. This implements it against the real audit_logs schema
 * (see auth.php's logAudit() and the fixed logAction() in users.php).
 */
require_once 'session_init.php';
require_once 'db.php';
require_once __DIR__ . '/auth.php';

// Admin only
if (!isset($_SESSION['user_id']) || !isAdmin()) {
    $_SESSION['error'] = "Access denied. Admin privileges required.";
    header('Location: index.php');
    exit;
}

$userId = (int)($_GET['id'] ?? 0);

if ($userId <= 0) {
    $_SESSION['error'] = "Invalid user ID.";
    header('Location: users.php');
    exit;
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

// Activity log: rows where this user was the actor (e.g. USER_LOGIN/LOGOUT)
// UNION rows where this user was the target of an admin action (e.g.
// USER_APPROVED/USER_SUSPENDED, logged with table_name='users' and
// record_id = this user's id but user_id = the admin who acted).
$stmt = $conn->prepare("
    SELECT al.*, u.username as actor_username
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    WHERE al.user_id = :uid
       OR (al.table_name = 'users' AND al.record_id = :uid2)
    ORDER BY al.created_at DESC
    LIMIT 200
");
$stmt->execute([':uid' => $userId, ':uid2' => $userId]);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$actionLabels = [
    'USER_LOGIN' => ['🔓', 'Logged in'],
    'USER_LOGOUT' => ['🚪', 'Logged out'],
    'USER_APPROVED' => ['✅', 'Account approved'],
    'USER_REJECTED' => ['❌', 'Account rejected'],
    'USER_SUSPENDED' => ['🚫', 'Account suspended'],
    'USER_REACTIVATED' => ['🔄', 'Account reactivated'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Activity - Research Portal</title>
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
                <h1>User Activity</h1>
                <p>Audit trail for this account</p>
            </div>

            <div class="user-info-box">
                <h3><?php echo htmlspecialchars($user['full_name'] ?? $user['username']); ?></h3>
                <p><strong>Username:</strong> @<?php echo htmlspecialchars($user['username']); ?></p>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
                <?php if (!empty($user['school_name'])): ?>
                    <p><strong>School:</strong> <?php echo htmlspecialchars($user['school_name']); ?></p>
                <?php endif; ?>
                <p><strong>Status:</strong> <?php echo ucfirst($user['status'] ?? 'active'); ?></p>
                <p><strong>Member Since:</strong> <?php echo date('M d, Y', strtotime($user['created_at'])); ?></p>
            </div>

            <?php if (empty($logs)): ?>
                <div class="empty-state">
                    <h3>No activity recorded</h3>
                    <p>Nothing has been logged for this account yet.</p>
                </div>
            <?php else: ?>
                <table style="width: 100%; border-collapse: collapse; margin-top: 1.5rem;">
                    <thead>
                        <tr style="text-align: left; border-bottom: 2px solid var(--border-color, #e0e0e0);">
                            <th style="padding: 0.6rem;">Event</th>
                            <th style="padding: 0.6rem;">By</th>
                            <th style="padding: 0.6rem;">Details</th>
                            <th style="padding: 0.6rem;">IP Address</th>
                            <th style="padding: 0.6rem;">Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <?php
                            $label = $actionLabels[$log['action']] ?? ['📋', $log['action']];
                            $isSelfEvent = $log['action'] === 'USER_LOGIN' || $log['action'] === 'USER_LOGOUT';
                            ?>
                            <tr style="border-bottom: 1px solid var(--border-color, #eee);">
                                <td style="padding: 0.6rem;"><?php echo $label[0]; ?> <?php echo htmlspecialchars($label[1]); ?></td>
                                <td style="padding: 0.6rem;">
                                    <?php echo $isSelfEvent ? 'Self' : htmlspecialchars('@' . ($log['actor_username'] ?? 'Unknown')); ?>
                                </td>
                                <td style="padding: 0.6rem; color: var(--text-secondary);"><?php echo htmlspecialchars($log['new_values'] ?? ''); ?></td>
                                <td style="padding: 0.6rem; font-size: 0.85rem; color: var(--text-secondary);"><?php echo htmlspecialchars($log['ip_address'] ?? '—'); ?></td>
                                <td style="padding: 0.6rem; font-size: 0.85rem; color: var(--text-secondary);"><?php echo date('M d, Y g:i A', strtotime($log['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <div class="form-actions">
                <a href="users.php" class="btn-cancel">Back to Users</a>
            </div>
        </div>
    </div>
</body>
</html>
