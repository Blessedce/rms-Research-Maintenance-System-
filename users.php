<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'email.php';
require_once 'auth.php';

// Re-validates the session against the DB (status/roles) before the admin check.
requireLogin();

// Admin only
if (!isset($_SESSION['user_id']) || !in_array('admin', $_SESSION['roles'] ?? [])) {
    $_SESSION['error'] = "Access denied. Admin privileges required.";
    header('Location: index.php');
    exit;
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ============================================
// HANDLE ACTIONS (Approve, Reject, Suspend, etc.)
// ============================================

// Helper: Log admin action
// BUG FIX: this used to INSERT into columns (target_table, target_id, details)
// which do not exist on audit_logs (the real schema has table_name, record_id,
// old_values/new_values, ip_address, user_agent — see auth.php's logAudit() for
// the columns that actually exist). Every call silently failed and was
// swallowed by the catch below, so no admin action taken on this page was
// EVER actually recorded in the audit trail. Fixed to match the real schema.
function logAction($conn, $action, $targetUserId, $details = '') {
    try {
        $stmt = $conn->prepare("
            INSERT INTO audit_logs (user_id, action, table_name, record_id, new_values, ip_address, user_agent, created_at)
            VALUES (?, ?, 'users', ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $_SESSION['user_id'],
            $action,
            $targetUserId,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    } catch (Exception $e) {
        error_log("Audit log failed: " . $e->getMessage());
    }
}

// Single user actions
// SECURITY: this used to trigger on a plain GET request, which means any
// third-party page could get a logged-in admin's browser to approve/reject/
// suspend/reactivate a user just by getting them to load a crafted URL
// (e.g. <img src="users.php?action=suspend&id=5">) — a classic CSRF. Now
// requires POST plus a session-bound token that only our own forms know.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['id'])) {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
        $_SESSION['error'] = "Invalid security token. Please refresh and try again.";
        header('Location: users.php' . (isset($_POST['filter']) ? '?filter=' . urlencode($_POST['filter']) : ''));
        exit;
    }

    $action = $_POST['action'];
    $userId = (int)$_POST['id'];
    $redirectFilter = $_POST['filter'] ?? '';

    try {
        // Get user details
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            throw new Exception("User not found");
        }

        // SECURITY: the table only hides the "Suspend" button for the admin's
        // own row, but that's a UI nicety, not enforcement — nothing stopped a
        // crafted POST (or a second admin tab) from suspending/rejecting the
        // account that's making the request. Enforce it server-side too.
        if ($userId === (int)$_SESSION['user_id'] && in_array($action, ['suspend', 'reject'], true)) {
            throw new Exception("You cannot {$action} your own account.");
        }

        $userName = $user['full_name'] ?? $user['username'];

        switch ($action) {
            case 'approve':
                $conn->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$userId]);
                sendAccountApprovalEmail($user['email'], $userName, $user['username']);
                logAction($conn, 'USER_APPROVED', $userId, "Approved {$user['username']}");
                $_SESSION['success'] = "User '{$userName}' approved and notified via email.";
                break;

            case 'reject':
                $conn->prepare("UPDATE users SET status = 'rejected' WHERE id = ?")->execute([$userId]);
                sendEmail($user['email'], "Account Application Not Approved - ZCAS University RMS",
                    "Dear {$userName},\n\nWe regret to inform you that your account application has not been approved.\n\nIf you have questions, please contact the Research Office at info.support@zcasu.edu.zm\n\nBest regards,\nZCAS University Research Office");
                logAction($conn, 'USER_REJECTED', $userId, "Rejected {$user['username']}");
                $_SESSION['success'] = "User '{$userName}' rejected and notified.";
                break;

            case 'suspend':
                $conn->prepare("UPDATE users SET status = 'suspended' WHERE id = ?")->execute([$userId]);
                sendEmail($user['email'], "Account Suspended - ZCAS University RMS",
                    "Dear {$userName},\n\nYour account has been suspended. Please contact the administrator for more information.\n\nBest regards,\nZCAS University Research Office");
                logAction($conn, 'USER_SUSPENDED', $userId, "Suspended {$user['username']}");
                $_SESSION['success'] = "User '{$userName}' suspended.";
                break;

            case 'reactivate':
                $conn->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$userId]);
                sendEmail($user['email'], "Account Reactivated - ZCAS University RMS",
                    "Dear {$userName},\n\nYour account has been reactivated. You can now login to the system.\n\nBest regards,\nZCAS University Research Office");
                logAction($conn, 'USER_REACTIVATED', $userId, "Reactivated {$user['username']}");
                $_SESSION['success'] = "User '{$userName}' reactivated.";
                break;
        }
    } catch (Exception $e) {
        $_SESSION['error'] = "Error: " . $e->getMessage();
    }

    header('Location: users.php' . ($redirectFilter !== '' ? '?filter=' . urlencode($redirectFilter) : ''));
    exit;
}

// Bulk actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (empty($submittedToken) || empty($sessionToken) || !hash_equals($sessionToken, $submittedToken)) {
        $_SESSION['error'] = "Invalid security token. Please refresh and try again.";
        header('Location: users.php');
        exit;
    }

    $bulkAction = $_POST['bulk_action'];
    $userIds = $_POST['user_ids'] ?? [];

    if (empty($userIds)) {
        $_SESSION['error'] = "No users selected.";
    } else {
        $processed = 0;
        foreach ($userIds as $userId) {
            $userId = (int)$userId;
            $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) continue;
            // SECURITY: same self-action guard as the single-user handler —
            // don't let an admin bulk-reject their own account.
            if ($userId === (int)$_SESSION['user_id']) continue;
            $userName = $user['full_name'] ?? $user['username'];

            if ($bulkAction === 'approve') {
                $conn->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$userId]);
                sendAccountApprovalEmail($user['email'], $userName, $user['username']);
                logAction($conn, 'USER_APPROVED', $userId, "Bulk approved {$user['username']}");
                $processed++;
            } elseif ($bulkAction === 'reject') {
                $conn->prepare("UPDATE users SET status = 'rejected' WHERE id = ?")->execute([$userId]);
                // BUG FIX: single-user reject notifies the applicant by email;
                // bulk reject silently updated their status with no notice at
                // all. Send the same message here for consistency.
                sendEmail($user['email'], "Account Application Not Approved - ZCAS University RMS",
                    "Dear {$userName},\n\nWe regret to inform you that your account application has not been approved.\n\nIf you have questions, please contact the Research Office at info.support@zcasu.edu.zm\n\nBest regards,\nZCAS University Research Office");
                logAction($conn, 'USER_REJECTED', $userId, "Bulk rejected {$user['username']}");
                $processed++;
            }
        }
        $_SESSION['success'] = "Bulk action completed on {$processed} user(s).";
    }
    header('Location: users.php');
    exit;
}

// ============================================
// FETCH DATA
// ============================================

// Filter and search
$filter = $_GET['filter'] ?? 'all';
$search = trim($_GET['search'] ?? '');
$validFilters = ['all', 'pending', 'active', 'suspended', 'rejected'];
if (!in_array($filter, $validFilters)) $filter = 'all';

// Build query
$where = [];
$params = [];

if ($filter !== 'all') {
    $where[] = "u.status = :status";
    $params[':status'] = $filter;
}

if (!empty($search)) {
    // Native prepares (EMULATE_PREPARES=false) reject a reused named placeholder
    $where[] = "(u.username LIKE :search1 OR u.email LIKE :search2 OR u.full_name LIKE :search3 OR u.student_id LIKE :search4)";
    for ($i = 1; $i <= 4; $i++) {
        $params[":search$i"] = "%{$search}%";
    }
}

$whereClause = !empty($where) ? "WHERE " . implode(' AND ', $where) : '';

$sql = "SELECT u.*,
        (SELECT GROUP_CONCAT(r.name) FROM user_roles ur
         JOIN roles r ON ur.role_id = r.id
         WHERE ur.user_id = u.id) as roles,
        s.name as school_name
        FROM users u
        LEFT JOIN schools s ON u.school_id = s.id
        $whereClause
        ORDER BY
            CASE u.status
                WHEN 'pending' THEN 1
                WHEN 'active' THEN 2
                WHEN 'suspended' THEN 3
                WHEN 'rejected' THEN 4
                ELSE 5
            END,
            u.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get counts for each status
$counts = $conn->query("
    SELECT status, COUNT(*) as count
    FROM users
    GROUP BY status
")->fetchAll(PDO::FETCH_KEY_PAIR);

$totalUsers = array_sum($counts);
$pendingCount = $counts['pending'] ?? 0;
$activeCount = $counts['active'] ?? 0;
$suspendedCount = $counts['suspended'] ?? 0;
$rejectedCount = $counts['rejected'] ?? 0;

$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Research Portal</title>
    <link rel="stylesheet" href="CSS/style.css">
    <link rel="stylesheet" href="CSS/admin-stats.css">
    <link rel="stylesheet" href="CSS/users.css">
    <!-- layout.css last — same reasoning as admin.php: gives this page the
         same gradient hero navbar + role-themed page-header as the rest of
         the admin/dashboard views instead of the old flat app-shell.css
         look, without breaking the stat-card color modifiers below (those
         win on specificity regardless of load order). -->
    <link rel="stylesheet" href="CSS/layout.css">
</head>
<body class="dashboard-admin">
    <!-- Hidden, page-level form used by the single-user action buttons below.
         It lives outside the bulk-action form (HTML forms cannot nest), and
         carries the CSRF token + filter along with whichever action/id the
         clicked button sets via JS before submitting. -->
    <form method="POST" action="users.php" id="userActionForm" style="display:none;">
        <input type="hidden" name="action" id="userActionType">
        <input type="hidden" name="id" id="userActionId">
        <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
    </form>

    <nav class="top-navbar">
        <div class="navbar-container">
            <div class="navbar-logo">
                <img src="img/zcasu-logo__1_-removebg-preview.png" alt="ZCASU">
                <h2>Research Portal</h2>
            </div>
            <ul class="navbar-menu">
                <li><a href="index.php">Home</a></li>
                <li><a href="admin.php">Admin</a></li>
                <li><a href="search.php">Search</a></li>
                <li><a href="users.php" class="active">Users</a></li>
                <li><a href="ethics_review.php">Ethics Review</a></li>
                <li><a href="logout.php" style="color: var(--danger-color);">Logout</a></li>
            </ul>
        </div>
    </nav>

    <div class="page-container">
        <?php if ($success): ?>
            <div class="alert alert-success"><strong>✅</strong> <?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><strong>⚠️</strong> <?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="page-header">
            <div class="page-header-icon">🛡️</div>
            <div class="page-header-text">
                <span class="user-badge-header">🛡️ Administrator Portal</span>
                <h1>User Management</h1>
                <p>Approve registrations, manage accounts, and control access</p>
            </div>
        </div>

        <!-- Stats Cards (Clickable for filtering) -->
        <div class="stats-grid">
            <a href="?filter=all" class="stat-card blue">
                <div class="stat-label">Total Users</div>
                <div class="stat-number"><?php echo $totalUsers; ?></div>
            </a>
            <a href="?filter=pending" class="stat-card orange">
                <div class="stat-label">⏳ Pending Approval</div>
                <div class="stat-number"><?php echo $pendingCount; ?></div>
            </a>
            <a href="?filter=active" class="stat-card green">
                <div class="stat-label">✅ Active</div>
                <div class="stat-number"><?php echo $activeCount; ?></div>
            </a>
            <a href="?filter=suspended" class="stat-card red">
                <div class="stat-label">🚫 Suspended</div>
                <div class="stat-number"><?php echo $suspendedCount; ?></div>
            </a>
            <a href="?filter=rejected" class="stat-card gray">
                <div class="stat-label">❌ Rejected</div>
                <div class="stat-number"><?php echo $rejectedCount; ?></div>
            </a>
        </div>

        <!-- Toolbar -->
        <form method="GET" class="toolbar">
            <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
            <input type="text" name="search" class="search-box" placeholder="Search by name, username, email, or student ID..." value="<?php echo htmlspecialchars($search); ?>">
            <button type="submit" class="btn-sm btn-edit-sm" style="padding: 0.6rem 1.2rem;">Search</button>
            <?php if (!empty($search)): ?>
                <a href="?filter=<?php echo $filter; ?>" class="btn-sm" style="background: #6c757d; color: white; padding: 0.6rem 1.2rem;">Clear</a>
            <?php endif; ?>

            <div class="filter-tabs" style="margin-left: auto;">
                <a href="?filter=all<?php echo $search ? '&search=' . urlencode($search) : ''; ?>" class="filter-tab <?php echo $filter === 'all' ? 'active' : ''; ?>">All</a>
                <a href="?filter=pending<?php echo $search ? '&search=' . urlencode($search) : ''; ?>" class="filter-tab <?php echo $filter === 'pending' ? 'active' : ''; ?>">Pending</a>
                <a href="?filter=active<?php echo $search ? '&search=' . urlencode($search) : ''; ?>" class="filter-tab <?php echo $filter === 'active' ? 'active' : ''; ?>">Active</a>
                <a href="?filter=suspended<?php echo $search ? '&search=' . urlencode($search) : ''; ?>" class="filter-tab <?php echo $filter === 'suspended' ? 'active' : ''; ?>">Suspended</a>
                <a href="?filter=rejected<?php echo $search ? '&search=' . urlencode($search) : ''; ?>" class="filter-tab <?php echo $filter === 'rejected' ? 'active' : ''; ?>">Rejected</a>
            </div>
        </form>

        <!-- Bulk Action Bar -->
        <form method="POST" id="bulkForm">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <div class="bulk-bar" id="bulkBar">
                <span class="selected-count"><span id="selectedCount">0</span> user(s) selected</span>
                <button type="submit" name="bulk_action" value="approve" class="btn-sm btn-approve" onclick="return confirm('Approve all selected users?')">✅ Approve Selected</button>
                <button type="submit" name="bulk_action" value="reject" class="btn-sm btn-reject" onclick="return confirm('Reject all selected users?')">❌ Reject Selected</button>
                <button type="button" class="btn-sm" style="background: #6c757d; color: white;" onclick="clearSelection()">Clear Selection</button>
            </div>

            <!-- Users Table -->
            <div class="user-table">
                <?php if (empty($users)): ?>
                    <div class="empty-state">
                        <h3>No users found</h3>
                        <p>Try adjusting your filters or search.</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th class="checkbox-cell"><input type="checkbox" id="selectAll" onchange="toggleAll(this)"></th>
                                <th>User</th>
                                <th>Type</th>
                                <th>Email</th>
                                <th>School / Programme</th>
                                <th>Status</th>
                                <th>Registered</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td class="checkbox-cell">
                                        <?php if ($user['status'] === 'pending'): ?>
                                            <input type="checkbox" name="user_ids[]" value="<?php echo $user['id']; ?>" class="user-check" onchange="updateBulkBar()">
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="user-cell">
                                            <div class="user-avatar-sm"><?php echo strtoupper(substr($user['full_name'] ?? $user['username'], 0, 1)); ?></div>
                                            <div class="user-meta-sm">
                                                <div class="name"><?php echo htmlspecialchars($user['full_name'] ?? $user['username']); ?></div>
                                                <div class="username">@<?php echo htmlspecialchars($user['username']); ?></div>
                                                <?php if (!empty($user['student_id'])): ?>
                                                    <div class="username">ID: <?php echo htmlspecialchars($user['student_id']); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php
                                        $type = $user['user_type'] ?? 'student';
                                        $isAdmin = str_contains($user['roles'] ?? '', 'admin');
                                        if ($isAdmin): ?>
                                            <span class="type-badge type-admin">Admin</span>
                                        <?php else: ?>
                                            <span class="type-badge type-<?php echo $type; ?>"><?php echo ucfirst($type); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size: 0.9rem;"><?php echo htmlspecialchars($user['email']); ?></td>
                                    <td style="font-size: 0.85rem;">
                                        <?php if (!empty($user['school_name'])): ?>
                                            <div><?php echo htmlspecialchars($user['school_name']); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($user['programme'])): ?>
                                            <div style="color: var(--text-secondary);"><?php echo htmlspecialchars($user['programme']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo $user['status'] ?? 'active'; ?>">
                                            <?php echo ucfirst($user['status'] ?? 'active'); ?>
                                        </span>
                                    </td>
                                    <td style="font-size: 0.85rem; color: var(--text-secondary);">
                                        <?php echo date('M d, Y', strtotime($user['created_at'])); ?>
                                    </td>
                                    <td>
                                        <div class="action-btns">
                                            <?php if ($user['status'] === 'pending'): ?>
                                                <button type="button" class="btn-sm btn-approve" onclick="return confirmAndSubmit('approve', <?php echo (int)$user['id']; ?>, 'Approve this user? They will receive an email notification.')">✓ Approve</button>
                                                <button type="button" class="btn-sm btn-reject" onclick="return confirmAndSubmit('reject', <?php echo (int)$user['id']; ?>, 'Reject this user?')">✗ Reject</button>
                                            <?php elseif ($user['status'] === 'active'): ?>
                                                <a href="edit_user.php?id=<?php echo $user['id']; ?>" class="btn-sm btn-edit-sm">Edit</a>
                                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                    <button type="button" class="btn-sm btn-suspend" onclick="return confirmAndSubmit('suspend', <?php echo (int)$user['id']; ?>, 'Suspend this user?')">Suspend</button>
                                                <?php endif; ?>
                                            <?php elseif ($user['status'] === 'suspended'): ?>
                                                <button type="button" class="btn-sm btn-reactivate" onclick="return confirmAndSubmit('reactivate', <?php echo (int)$user['id']; ?>, 'Reactivate this user?')">Reactivate</button>
                                                <a href="edit_user.php?id=<?php echo $user['id']; ?>" class="btn-sm btn-edit-sm">Edit</a>
                                            <?php elseif ($user['status'] === 'rejected'): ?>
                                                <button type="button" class="btn-sm btn-approve" onclick="return confirmAndSubmit('approve', <?php echo (int)$user['id']; ?>, 'Approve this previously rejected user?')">Approve</button>
                                            <?php endif; ?>
                                            <a href="user_activity.php?id=<?php echo $user['id']; ?>" class="btn-sm" style="background: #6c757d; color: white;">Activity</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <script>
        function confirmAndSubmit(action, id, message) {
            if (!confirm(message)) return false;
            document.getElementById('userActionType').value = action;
            document.getElementById('userActionId').value = id;
            document.getElementById('userActionForm').submit();
            return false;
        }
        function toggleAll(source) {
            document.querySelectorAll('.user-check').forEach(cb => cb.checked = source.checked);
            updateBulkBar();
        }
        function updateBulkBar() {
            const selected = document.querySelectorAll('.user-check:checked').length;
            document.getElementById('selectedCount').textContent = selected;
            document.getElementById('bulkBar').classList.toggle('visible', selected > 0);
        }
        function clearSelection() {
            document.querySelectorAll('.user-check, #selectAll').forEach(cb => cb.checked = false);
            updateBulkBar();
        }
    </script>
</body>
</html>