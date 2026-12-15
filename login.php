<?php
require_once 'session_init.php';
require_once 'db.php';
require_once 'user.php';
require_once 'SisAuthService.php';
require_once 'auth.php';
// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}
$error = "";
$success = "";
$timeout = isset($_GET['timeout']) && $_GET['timeout'] == '1';
$registered = isset($_GET['registered']) && $_GET['registered'] == '1';
$inactive = isset($_GET['inactive']) && $_GET['inactive'] == '1';

/**
 * Lightweight per-IP login throttle (file based, so it survives cookie
 * dropping). Stores failure timestamps as JSON, keyed by sha256(IP).
 * Max LOGIN_MAX_FAILURES failures per LOGIN_WINDOW seconds.
 */
const LOGIN_MAX_FAILURES = 10;
const LOGIN_WINDOW = 900;

function loginLimiterFile() {
    $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'rms_login_limits';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir . DIRECTORY_SEPARATOR . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown') . '.json';
}

/**
 * Read (and optionally append to) the recent-failure list under an exclusive lock.
 * Returns the number of failures inside the window, or 0 if the store is unusable.
 */
function loginLimiterUpdate($recordFailure) {
    $fh = @fopen(loginLimiterFile(), 'c+');
    if ($fh === false) {
        return 0;
    }
    try {
        if (!flock($fh, LOCK_EX)) {
            return 0;
        }
        $data = json_decode((string)stream_get_contents($fh), true);
        $cutoff = time() - LOGIN_WINDOW;
        $times = array_values(array_filter(is_array($data) ? $data : [], function ($t) use ($cutoff) {
            return is_int($t) && $t > $cutoff;
        }));
        if ($recordFailure) {
            $times[] = time();
        }
        $times = array_slice($times, -LOGIN_MAX_FAILURES * 2);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($times));
        fflush($fh);
        flock($fh, LOCK_UN);
        return count($times);
    } finally {
        fclose($fh);
    }
}
// Get flash message
$flash = getFlashMessage();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Verify CSRF token
        $submittedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';

        if (empty($submittedToken) || empty($sessionToken)) {
            throw new Exception("Security token missing. Please refresh the page.");
        }

        if (!hash_equals($sessionToken, $submittedToken)) {
            throw new Exception("Invalid security token. Please refresh and try again.");
        }
        $username = sanitizeInput($_POST['username']);
        $password = $_POST['password'];
        $loginType = $_POST['login_type'] ?? 'auto'; // auto, sis, local
        if (empty($username) || empty($password)) {
            throw new Exception("Please enter both username and password");
        }
        if (loginLimiterUpdate(false) >= LOGIN_MAX_FAILURES) {
            throw new Exception("Too many failed attempts. Try again in 15 minutes.");
        }
        $userObj = new User($conn);
        $authenticated = false;
        $authSource = null;
        // AUTO: Try both SIS and local
        if ($loginType === 'auto' || $loginType === 'sis') {
            // Try SIS authentication first
            $sisAuth = new SisAuthService();
            $sisResult = $sisAuth->authenticate($username, $password);
            if ($sisResult['success']) {
                $result = $userObj->syncSisUser($sisResult['user']);
                if ($result['success']) {
                    // Set session
                    setUserSession($result['user'], $result['roles']);

                    // Store original SIS data in session
                    $sisUser = $sisResult['user'];
                    $_SESSION['sis_user_id'] = $sisUser['id'] ?? null;
                    $_SESSION['sis_full_name'] = $sisUser['full_name'] ?? $sisUser['username'];
                    $_SESSION['sis_programme'] = $sisUser['programme'] ?? null;
                    $_SESSION['sis_school_id'] = $sisUser['school_id'] ?? null;
                    $_SESSION['sis_school_name'] = $sisUser['school_name'] ?? null;
                    $_SESSION['sis_role_id'] = $sisUser['role_id'] ?? null;
                    $_SESSION['sis_role_name'] = $sisUser['role_name'] ?? null;
                    $_SESSION['sis_status'] = $sisUser['status'] ?? null;
                    $_SESSION['sis_phone'] = $sisUser['phone'] ?? null;
                    $_SESSION['auth_source'] = 'sis';

                    $authenticated = true;
                    $authSource = 'SIS';
                } else {
                    // SIS accepted the credentials but RMS could not create/sync the
                    // account (identity conflict, missing role, blocked SIS status...).
                    // Show syncSisUser()'s controlled message and stop: falling through
                    // to the local password check would hide the real cause behind a
                    // generic "Invalid username or password".
                    error_log('SIS login sync failed for SIS user id ' . ($sisResult['user']['id'] ?? 'unknown') . ': ' . ($result['message'] ?? 'no message'));
                    throw new Exception($result['message'] ?? 'Unable to complete your sign-in right now. Please contact the administrator.');
                }
            }
        }
        // If SIS failed or loginType is local, try local authentication
        if (!$authenticated && ($loginType === 'auto' || $loginType === 'local')) {
            // Direct DB query (bypasses User.php status filter)
            // This allows us to properly handle pending/rejected accounts
            $stmt = $conn->prepare("
                SELECT u.*, s.name as school_name
                FROM users u
                LEFT JOIN schools s ON u.school_id = s.id
                WHERE u.username = :username OR u.email = :email
                LIMIT 1
            ");
            $stmt->execute([':username' => $username, ':email' => $username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password'])) {
                // Password is correct - now check account status

                if ($user['status'] === 'pending') {
                    throw new Exception("Your account is pending approval. You will receive an email once approved.");
                }

                if ($user['status'] === 'rejected') {
                    throw new Exception("Your account application was not approved. Please contact the administrator.");
                }

                if ($user['status'] === 'suspended') {
                    throw new Exception("Your account is suspended. Please contact the administrator.");
                }

                if ($user['status'] !== 'active') {
                    throw new Exception("Your account is not active. Please contact the administrator.");
                }

                // Get user roles
                $roleStmt = $conn->prepare("
                    SELECT r.name
                    FROM roles r
                    JOIN user_roles ur ON r.id = ur.role_id
                    WHERE ur.user_id = ?
                ");
                $roleStmt->execute([$user['id']]);
                $roles = $roleStmt->fetchAll(PDO::FETCH_COLUMN);
                // Set session
                setUserSession($user, $roles);
                $_SESSION['auth_source'] = 'local';

                // For local students, store their data in SIS-format session variables
                if ($user['user_type'] === 'student') {
                    $_SESSION['sis_user_id'] = $user['student_id'];
                    $_SESSION['sis_full_name'] = $user['full_name'] ?? $user['username'];
                    $_SESSION['sis_programme'] = $user['programme'];
                    $_SESSION['sis_school_name'] = $user['school_name'] ?? 'External';
                    $_SESSION['sis_phone'] = $user['phone'];
                }

                // Update last login
                $conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);

                $authenticated = true;
                $authSource = 'Local';
            }
        }
        if ($authenticated) {
            // Log successful login
            logAudit($conn, 'USER_LOGIN', 'users', $_SESSION['user_id']);

            // Redirect
            $redirectTo = $_SESSION['redirect_after_login'] ?? 'index.php';
            unset($_SESSION['redirect_after_login']);

            if (isAdmin()) {
                $redirectTo = 'admin.php';
            }

            header("Location: {$redirectTo}");
            exit;
        } else {
            loginLimiterUpdate(true);
            throw new Exception("Invalid username or password");
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Keep the chosen account type selected after a failed attempt (defaults to ZCASU Student)
$selectedType = (($_POST['login_type'] ?? 'sis') === 'local') ? 'local' : 'sis';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login - ZCAS University RMS</title>
<link rel="stylesheet" href="CSS/style.css">
<link rel="stylesheet" href="CSS/login.css">
</head>
<body>
<div class="split">
    <!-- LEFT: Research narrative -->
    <div class="left">
        <div class="brand">
            <img src="img/zcasu-logo__1_-removebg-preview.png" alt="ZCASU" onerror="this.style.display='none'">
            <div><h2>ZCAS University</h2><span>Research Management System</span></div>
        </div>
        <h1>Advancing Knowledge Through <em>Research</em> &amp; Innovation</h1>
        <div class="definition">
            <p>"Research is a systematic process of inquiry involving the collection, analysis and interpretation of data in order to answer questions, solve problems and contribute new knowledge to a field of study."</p>
            <small>— Directorate of Research and Innovation</small>
        </div>
        <ul class="features">
            <li><span class="dot">✓</span> Submit &amp; track ethical clearance applications</li>
            <li><span class="dot">✓</span> Manage publications, projects, grants &amp; patents</li>
            <li><span class="dot">✓</span> Supervisor and Ethics Committee review workflows</li>
            <li><span class="dot">✓</span> Official approval letters &amp; research analytics</li>
        </ul>
    </div>
    <!-- RIGHT: Login -->
    <div class="right">
        <div class="card">
            <h2>Welcome Back</h2>
            <p class="sub">Sign in to continue to the Research Portal</p>
            <?php if ($registered): ?>
            <div class="alert alert-success"><span>✓</span><span>Account created! It is pending approval — you will receive an email once approved.</span></div>
            <?php endif; ?>
            <?php if ($timeout): ?>
            <div class="alert alert-error"><span>✗</span><span>Your session expired. Please sign in again.</span></div>
            <?php endif; ?>
            <?php if ($inactive): ?>
            <div class="alert alert-error"><span>✗</span><span>Your session has ended because your account is no longer active. Please contact the administrator.</span></div>
            <?php endif; ?>
            <?php if ($error): ?>
            <div class="alert alert-error"><span>✗</span><span><?php echo htmlspecialchars($error); ?></span></div>
            <?php endif; ?>
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">

                <fieldset class="account-switch">
                    <legend>I am signing in as</legend>
                    <label class="account-option">
                        <input type="radio" name="login_type" value="sis" <?php echo $selectedType === 'sis' ? 'checked' : ''; ?>>
                        <span class="account-card">
                            <span class="account-icon">🎓</span>
                            <span class="account-text">
                                <strong>ZCASU Student</strong>
                                <small>Use your SIS credentials</small>
                            </span>
                        </span>
                    </label>
                    <label class="account-option">
                        <input type="radio" name="login_type" value="local" <?php echo $selectedType === 'local' ? 'checked' : ''; ?>>
                        <span class="account-card">
                            <span class="account-icon">🌍</span>
                            <span class="account-text">
                                <strong>External</strong>
                                <small>Registered account</small>
                            </span>
                        </span>
                    </label>
                </fieldset>

                <div class="form-group">
                    <label for="username" id="usernameLabel">Student ID / Username</label>
                    <input type="text" id="username" name="username" required autofocus>
                    <div class="hint" id="typeHint">Use your ZCASU student credentials (SIS)</div>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                </div>
                <button type="submit" class="btn-login">Sign In</button>
            </form>
            <div class="links">
                External student or staff? <a href="signup.php">Create an account</a>
            </div>
        </div>
    </div>
</div>
<script>
const typeCopy = {
    sis:   { label: 'Student ID / Username', hint: 'Use your ZCASU student credentials (SIS)' },
    local: { label: 'Username or Email',     hint: 'Use the username and password you registered with' }
};
function applyType() {
    const type = document.querySelector('input[name="login_type"]:checked').value;
    document.getElementById('usernameLabel').textContent = typeCopy[type].label;
    document.getElementById('typeHint').textContent = typeCopy[type].hint;
}
document.querySelectorAll('input[name="login_type"]').forEach(function (r) {
    r.addEventListener('change', applyType);
});
applyType();
</script>
</body>
</html>