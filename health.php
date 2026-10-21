<?php
/**
 * Deployment health check. Used by deploy/rms-deploy right after a new
 * release goes live; if this doesn't answer "OK", the deploy rolls back.
 *
 * Only answers requests from the server itself, and never prints details.
 */
$remote = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
    http_response_code(404);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$problems = [];

foreach (['db.php', 'auth.php', 'env.php', 'paths.php', 'vendor/autoload.php'] as $file) {
    if (!is_file(__DIR__ . '/' . $file)) {
        $problems[] = "missing $file";
    }
}

if (!$problems) {
    try {
        require_once __DIR__ . '/env.php';
        $dsn = 'mysql:host=' . env('DB_HOST', 'localhost') . ';port=' . env('DB_PORT', '3306')
             . ';dbname=' . env('DB_NAME', '') . ';charset=utf8mb4';
        $pdo = new PDO($dsn, env('DB_USER', ''), env('DB_PASS', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $pdo->query('SELECT 1 FROM users LIMIT 1');
    } catch (Throwable $e) {
        error_log('health.php: database check failed: ' . $e->getMessage());
        $problems[] = 'database';
    }

    require_once __DIR__ . '/paths.php';
    if (!is_dir(RMS_DATA_DIR . '/uploads') || !is_writable(RMS_DATA_DIR . '/uploads')) {
        $problems[] = 'uploads folder not writable';
    }
}

if ($problems) {
    http_response_code(503);
    echo 'FAIL: ' . implode(', ', $problems) . "\n";
    exit;
}

$revision = @file_get_contents(__DIR__ . '/REVISION');
echo 'OK ' . trim((string)$revision) . "\n";
