<?php
/**
 * Authentication Helper Functions
 * Provides secure authentication and session management
 */

// Session hardening + session_start() now live in session_init.php so every
// entry point shares one bootstrap instead of racing to call session_start()
// before this file's ini_set() calls could ever take effect.
require_once 'session_init.php';


/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Require user to be logged in
 */
function requireLogin() {
    if (!isLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        header("Location: login.php");
        exit;
    }

    checkSessionTimeout();
    revalidateSessionUser();
}

/**
 * Re-check the logged-in user against the database (at most every $interval
 * seconds) so that suspensions, deletions and role changes take effect on
 * existing sessions. Fails open (keeps the session) only on a DB exception,
 * so a transient DB problem doesn't log everyone out.
 */
function revalidateSessionUser($interval = 60) {
    global $conn;

    if (!isLoggedIn() || !isset($conn) || !($conn instanceof PDO)) {
        return;
    }

    $lastCheck = (int)($_SESSION['last_db_check'] ?? 0);
    if ((time() - $lastCheck) < $interval) {
        return;
    }

    try {
        $stmt = $conn->prepare("SELECT status, user_type FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([getCurrentUserId()]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || $row['status'] !== 'active') {
            clearUserSession();
            header("Location: login.php?inactive=1");
            exit;
        }

        $roleStmt = $conn->prepare("
            SELECT r.name
            FROM roles r
            JOIN user_roles ur ON r.id = ur.role_id
            WHERE ur.user_id = ?
        ");
        $roleStmt->execute([getCurrentUserId()]);

        $_SESSION['roles'] = $roleStmt->fetchAll(PDO::FETCH_COLUMN);
        $_SESSION['user_type'] = $row['user_type'];
        $_SESSION['last_db_check'] = time();
    } catch (PDOException $e) {
        error_log("Session revalidation failed (keeping session): " . $e->getMessage());
    }
}

/**
 * Check if user has a specific role
 */
function hasRole($role) {
    if (!isLoggedIn()) {
        return false;
    }
    return in_array($role, $_SESSION['roles'] ?? []);
}

/**
 * Require user to have a specific role
 */
function requireRole($role) {
    requireLogin();
    if (!hasRole($role)) {
        die("
            <h1>Access Denied</h1>
            <p>You must be a(n) <strong>{$role}</strong> to view this page.</p>
            <a href='index.php'>Go to Dashboard</a>
        ");
    }
}

/**
 * Require user to have at least one role from array
 */
function requireAnyRole($roles = []) {
    requireLogin();
    foreach ($roles as $role) {
        if (hasRole($role)) {
            return true;
        }
    }
    die("
        <h1>Access Denied</h1>
        <p>You do not have the required permissions to view this page.</p>
        <a href='index.php'>Go to Dashboard</a>
    ");
}

/**
 * Get current user ID
 */
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current username
 */
function getCurrentUsername() {
    return $_SESSION['username'] ?? 'Guest';
}

/**
 * Get current user's roles
 */
function getCurrentUserRoles() {
    return $_SESSION['roles'] ?? [];
}

/**
 * Set user session after successful login
 */
function setUserSession($user, $roles = []) {
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['school_id'] = $user['school_id'];
    $_SESSION['user_type'] = $user['user_type'];
    $_SESSION['roles'] = $roles;
    $_SESSION['last_activity'] = time();
    $_SESSION['last_db_check'] = time();


    // Regenerate session ID for security
    session_regenerate_id(true);
}

/**
 * Clear user session (logout)
 */
function clearUserSession() {
    $_SESSION = [];

    // Destroy session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }

    session_destroy();
}

/**
 * Check session timeout (30 minutes default)
 */
function checkSessionTimeout($timeout = 1800) {
    if (isLoggedIn() && isset($_SESSION['last_activity'])) {
        if ((time() - $_SESSION['last_activity']) > $timeout) {
            clearUserSession();
            header("Location: login.php?timeout=1");
            exit;
        }
    }
    $_SESSION['last_activity'] = time();
}

/**
 * Generate CSRF token
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 */
function verifyCSRFToken($token) {
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        return false;
    }
    return true;
}

/**
 * Sanitize input
 */
function sanitizeInput($data) {
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate email
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

/**
 * Validate password strength
 * Requires: 8+ chars, uppercase, lowercase, number
 */
function validatePassword($password) {
    if (strlen($password) < 8) {
        return "Password must be at least 8 characters long";
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return "Password must contain at least one uppercase letter";
    }
    if (!preg_match('/[a-z]/', $password)) {
        return "Password must contain at least one lowercase letter";
    }
    if (!preg_match('/[0-9]/', $password)) {
        return "Password must contain at least one number";
    }
    return true;
}

/**
 * Hash password securely
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

/**
 * Verify password
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Display flash message
 */
function setFlashMessage($message, $type = 'info') {
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
}

/**
 * Get and clear flash message
 */
function getFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        $type = $_SESSION['flash_type'] ?? 'info';
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        return ['message' => $message, 'type' => $type];
    }
    return null;
}

/**
 * Log audit trail
 */
function logAudit($conn, $action, $tableName = null, $recordId = null) {
    if (!isLoggedIn()) return;

    try {
        $stmt = $conn->prepare("
            INSERT INTO audit_logs
            (user_id, action, table_name, record_id, ip_address, user_agent)
            VALUES (:user_id, :action, :table_name, :record_id, :ip_address, :user_agent)
        ");

        $stmt->execute([
            ':user_id' => getCurrentUserId(),
            ':action' => $action,
            ':table_name' => $tableName,
            ':record_id' => $recordId,
            ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    } catch (PDOException $e) {
        error_log("Audit log failed: " . $e->getMessage());
    }
}

/**
 * Administrator = holds the 'admin' role. The role is the single source of
 * truth, so granting or removing it in Edit User Roles takes effect on every
 * page (within a minute, via revalidateSessionUser). Accounts whose user_type
 * is 'admin' were given the role by migration 20261125_002.
 */
function isAdmin() {
    return hasRole('admin');
}

/**
 * Ethics Committee member: may review and decide ethical clearance
 * applications without full admin rights. Admins are always included.
 */
function isEthicsReviewer() {
    return isAdmin() || hasRole('ethics_committee');
}

function denyAccess($message = 'You do not have permission to view this page.') {
    http_response_code(403);
    $safe = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    die("
        <h1>Access Denied</h1>
        <p>{$safe}</p>
        <a href='index.php'>Go to Dashboard</a>
    ");
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        denyAccess('Only administrators can view this page.');
    }
}

function requireEthicsReviewer() {
    requireLogin();
    if (!isEthicsReviewer()) {
        denyAccess('Only Ethics Committee members and administrators can view this page.');
    }
}

function isStudent() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'student';
}

function isLecturer() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'lecturer';
}

function isSupervisor() {
    return hasRole('supervisor');
}

function isSupervisorFor($clearanceId) {
    global $conn;

    if (!isLoggedIn() || empty($clearanceId) || !isset($conn) || !($conn instanceof PDO)) {
        return false;
    }

    try {
        $stmt = $conn->prepare("
            SELECT 1
            FROM ethical_clearances
            WHERE id = ? AND supervisor_id = ?
            LIMIT 1
        ");
        $stmt->execute([(int)$clearanceId, getCurrentUserId()]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log("Supervisor clearance check failed: " . $e->getMessage());
        return false;
    }
}

function canSubmitResearch() {
    return isAdmin() || isLecturer() || isSupervisor();
}

function canSubmitClearance() {
    return isLoggedIn();
}

function canReviewClearance($clearanceId) {
    if (isAdmin()) return true;

    // Check if user is assigned supervisor
    if (isSupervisor()) {
        // Check if this clearance is assigned to them
        return isSupervisorFor($clearanceId);
    }

    return false;
}

function requireLecturer() {
    requireLogin();
    if (!isLecturer() && !isAdmin()) {
        die("Access denied. Lecturers only.");
    }
}

function requireStudent() {
    requireLogin();
    if (!isStudent() && !isAdmin()) {
        die("Access denied. Students only.");
    }
}

?>
