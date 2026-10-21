<?php
/**
 * Location of user data (uploads) — kept OUTSIDE the deployed code.
 *
 * Deploys are versioned (/var/www/rms/releases/<id>/, with /var/www/html a
 * symlink to the current release), so anything written under __DIR__ would
 * be lost on the next deploy. RMS_DATA_DIR is the directory that CONTAINS
 * the 'uploads/' folder (e.g. /var/www/rms/shared). The database stores
 * paths relative to it, like 'uploads/submissions/...', unchanged.
 *
 * Resolution order: real process env RMS_DATA_DIR -> .env (via env()) ->
 * __DIR__ (local/XAMPP setups keep working with uploads/ next to the code).
 */
require_once __DIR__ . '/env.php';

if (!defined('RMS_DATA_DIR')) {
    $rmsDataDir = getenv('RMS_DATA_DIR');
    if ($rmsDataDir === false || $rmsDataDir === '') {
        $rmsDataDir = function_exists('env') ? (string)env('RMS_DATA_DIR', '') : '';
    }
    if ($rmsDataDir === '') {
        $rmsDataDir = __DIR__;
    }
    $rmsDataDir = rtrim($rmsDataDir, '/\\');
    define('RMS_DATA_DIR', $rmsDataDir === '' ? '/' : $rmsDataDir);
    unset($rmsDataDir);
}

if (!function_exists('rms_data_path')) {
    /**
     * Join RMS_DATA_DIR with a stored relative path (e.g. 'uploads/...').
     */
    function rms_data_path(string $relative): string {
        return rtrim(RMS_DATA_DIR, '/\\') . '/' . ltrim($relative, '/\\');
    }
}

if (!function_exists('rms_path_within')) {
    /**
     * True if $path (resolved with realpath) is strictly inside $baseDir.
     * Compares against "<base>/" so a sibling like "uploads_evil" can't pass.
     */
    function rms_path_within(string $path, string $baseDir): bool {
        $realBase = realpath($baseDir);
        $realFile = realpath($path);
        if ($realBase === false || $realFile === false) {
            return false;
        }
        return strpos($realFile, rtrim($realBase, '/\\') . DIRECTORY_SEPARATOR) === 0;
    }
}

if (!function_exists('rms_send_download_headers')) {
    /**
     * Send safe download headers for $filePath, offered as $downloadName.
     */
    function rms_send_download_headers(string $filePath, string $downloadName): void {
        $name = basename(str_replace('\\', '/', $downloadName));
        // Strip quotes, backslashes, semicolons, CR/LF and other control chars.
        $clean = preg_replace('/["\\\\;\x00-\x1F\x7F]/u', '', $name);
        if ($clean === null) { // invalid UTF-8: fall back to byte-wise stripping
            $clean = preg_replace('/["\\\\;\x00-\x1F\x7F]/', '', $name) ?? '';
        }
        $name = $clean;
        $name = trim($name);
        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'download';
        }
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $name);

        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
    }
}
