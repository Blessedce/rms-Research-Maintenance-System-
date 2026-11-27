<?php
/**
 * Database Connection Configuration
 * Updated for enhanced system
 */

require_once __DIR__ . '/env.php';

// Database credentials
// SECURITY: these used to be hardcoded literals in this file (a real DB
// password, committed to source). They now come from environment
// variables — see env.php and .env.example — so the real values live only
// in .env (git-ignored) or the host's actual environment.
define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_PORT', env('DB_PORT', '3306'));
define('DB_NAME', env('DB_NAME'));
define('DB_USER', env('DB_USER'));
define('DB_PASS', env('DB_PASS'));

// Only show verbose PHP errors when explicitly opted into via APP_DEBUG.
// SECURITY: this used to unconditionally enable display_errors, which can
// leak file paths, query fragments, and other internals to any visitor who
// triggers a PHP warning/notice — a real risk on a live production site.
$appDebug = strtolower((string)env('APP_DEBUG', 'false')) === 'true';
error_reporting(E_ALL);
ini_set('display_errors', $appDebug ? '1' : '0');

try {
    // Create PDO connection
    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
    ];

    $conn = new PDO($dsn, DB_USER, DB_PASS, $options);

    // Set timezone
    // Use the same clock as PHP (the server's time zone, e.g. Lusaka +02:00).
    // This used to be '+00:00' (UTC) while PHP formats dates in local time,
    // so every time the app displayed was 2 hours early. TIMESTAMP columns
    // (created_at, updated_at, action_date, ...) convert automatically, so
    // existing ones now show correctly too.
    $conn->exec("SET time_zone = '" . date('P') . "'");

} catch (PDOException $e) {
    // Always log the real error server-side.
    error_log("Database Connection Error: " . $e->getMessage());

    // SECURITY: never echo the raw exception message to the visitor by
    // default — it can reveal hostnames, usernames, or schema details.
    // Only show it when APP_DEBUG is explicitly enabled (local dev).
    if ($appDebug) {
        die("
            <h1>Database Connection Error</h1>
            <p>Unable to connect to the database. Please contact the system administrator.</p>
            <details open>
                <summary>Technical Details (APP_DEBUG is on)</summary>
                <pre>" . htmlspecialchars($e->getMessage()) . "</pre>
            </details>
        ");
    }

    die("
        <h1>Database Connection Error</h1>
        <p>Unable to connect to the database. Please contact the system administrator.</p>
    ");
}

// SECURITY: many pages guard with a bare isset($_SESSION['user_id']) instead
// of requireLogin(), so suspensions/role changes never reached those sessions.
// Re-check the logged-in user here (throttled to once per 60s in auth.php).
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['user_id'])) {
    require_once __DIR__ . '/auth.php';
    revalidateSessionUser();
}

/**
 * Helper function to check database connection
 */
function testDatabaseConnection() {
    global $conn;
    try {
        $stmt = $conn->query("SELECT 1");
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Helper function to get database info
 */
function getDatabaseInfo() {
    global $conn;
    try {
        $info = [];
        $info['database'] = $conn->query("SELECT DATABASE()")->fetchColumn();
        $info['version'] = $conn->query("SELECT VERSION()")->fetchColumn();
        $info['connection_id'] = $conn->query("SELECT CONNECTION_ID()")->fetchColumn();
        return $info;
    } catch (PDOException $e) {
        return null;
    }
}
?>
