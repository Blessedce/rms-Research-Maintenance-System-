<?php
require_once 'db.php';
require_once 'auth.php';

// Log the logout action
if (isLoggedIn()) {
    logAudit($conn, 'USER_LOGOUT', 'users', getCurrentUserId());
}

// Clear session
clearUserSession();

// Set flash message
// clearUserSession() destroyed the session above, so we need a fresh one to
// carry this message to login.php. Call the hardened starter directly
// (session_init.php's require_once already ran once via auth.php, so a
// second require_once would be a no-op) rather than a bare session_start().
secureSessionStart();
setFlashMessage("You have been successfully logged out.", "success");

// Redirect to login
header("Location: login.php");
exit;
?>
