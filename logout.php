<?php
/**
 * logout.php
 * -----------------------------------------------------------------
 * CSRF-protected POST logout endpoint (v8.5): records an audit
 * entry, destroys the session completely (including cookie), and
 * redirects to login. Unauthenticated or GET requests cannot force
 * a signed-in user to log out (prevents Logout CSRF / CWE-352).
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (is_logged_in()) {
        redirect(role_home($_SESSION['role_name'] ?? ''));
    }
    redirect('login.php');
}

verify_csrf($_POST['csrf_token'] ?? '');

if (is_logged_in()) {
    log_audit($conn, $_SESSION['user_id'], 'logout', 'User logged out');
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}

session_destroy();

// Start a fresh session just to carry the flash message through the redirect.
session_start();
set_flash('success', 'You have been logged out.');
redirect('login.php');
