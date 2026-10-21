<?php
/**
 * Central session bootstrap.
 *
 * SECURITY: session.cookie_httponly / session.use_only_cookies /
 * session.cookie_samesite only take effect when set via ini_set() BEFORE
 * session_start() runs — PHP silently ignores them once a session is
 * already active. This codebase used to call session_start() as the very
 * first line of almost every entry point, often before requiring auth.php
 * (which held this same ini_set() block) — so by the time auth.php ran,
 * the session was already active and the hardening never actually applied
 * anywhere. Every entry point should now do
 * `require_once 'session_init.php';` instead of calling session_start()
 * directly, so the ini_set() calls always run first.
 *
 * secureSessionStart() is idempotent (a no-op if a session is already
 * active) but safe to call again after session_destroy() resets the
 * session status back to PHP_SESSION_NONE — logout.php relies on this to
 * start a fresh, still-hardened session for its post-logout flash message.
 */

if (!function_exists('secureSessionStart')) {
    function secureSessionStart() {
        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.cookie_httponly', 1);
            ini_set('session.use_only_cookies', 1);
            ini_set('session.cookie_samesite', 'Strict');
            session_start();
        }
    }
}

secureSessionStart();
