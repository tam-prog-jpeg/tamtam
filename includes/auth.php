<?php
/**
 * includes/auth.php
 * -----------------------------------------------------------------
 * Session bootstrap + 3-role RBAC (Panel Directive §4.1).
 * Consolidated canonical roles:
 *   1. Staff / Administrator  -> admin/dashboard.php
 *   2. Technical Evaluator    -> evaluator/dashboard.php
 *   3. Applicant              -> applicant/dashboard.php
 * -----------------------------------------------------------------
 */

if (!defined('ROLE_ADMIN')) {
    define('ROLE_ADMIN', 'Staff / Administrator');
    define('ROLE_EVALUATOR', 'Technical Evaluator');
    define('ROLE_APPLICANT', 'Applicant');
}

// ---- Secure session bootstrap -------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Regenerate the session id periodically to reduce session fixation risk.
if (empty($_SESSION['last_regen'])) {
    $_SESSION['last_regen'] = time();
} elseif (time() - $_SESSION['last_regen'] > 1800) {
    session_regenerate_id(true);
    $_SESSION['last_regen'] = time();
}

/** Normalize any legacy session role string to the 3 canonical roles. */
function normalize_role_name($roleName)
{
    return match (trim((string) $roleName)) {
        'Administrator', 'Staff', 'Manager', 'Staff / Administrator' => ROLE_ADMIN,
        'Evaluator', 'Technical Evaluator'                           => ROLE_EVALUATOR,
        'Applicant'                                                  => ROLE_APPLICANT,
        default                                                      => (string) $roleName,
    };
}

/** Automatically migrate any pre-revision active session role in place. */
if (!empty($_SESSION['role_name'])) {
    $_SESSION['role_name'] = normalize_role_name($_SESSION['role_name']);
}

/** True if the supplied (or current session) role is Staff / Administrator. */
function is_admin_role($roleName = null)
{
    $name = $roleName ?? ($_SESSION['role_name'] ?? '');
    return normalize_role_name($name) === ROLE_ADMIN;
}

/** True if a user is currently logged in. */
function is_logged_in()
{
    return !empty($_SESSION['user_id']);
}

/** Redirect to login if not authenticated. Call at the top of every protected page. */
function require_login()
{
    if (!is_logged_in()) {
        set_flash('error', 'Please log in to continue.');
        redirect('login.php');
    }
    // Live session guard: if an account is revoked (is_verified=0) or deactivated mid-session, force logout
    global $conn;
    if (isset($conn) && $conn instanceof mysqli) {
        $uid = (int) ($_SESSION['user_id'] ?? 0);
        $chk = @mysqli_prepare($conn, "SELECT status, is_verified FROM users WHERE user_id = ? LIMIT 1");
        if ($chk) {
            mysqli_stmt_bind_param($chk, 'i', $uid);
            mysqli_stmt_execute($chk);
            $uState = mysqli_fetch_assoc(mysqli_stmt_get_result($chk));
            mysqli_stmt_close($chk);
            if ($uState) {
                if ($uState['status'] !== 'active') {
                    $_SESSION = [];
                    set_flash('error', 'Your account is currently ' . $uState['status'] . '. Please contact the IPO office.');
                    redirect('login.php');
                }
                if ((int) ($uState['is_verified'] ?? 0) !== 1) {
                    $_SESSION = [];
                    set_flash('warning', 'Your account requires approved verification from the ZPPSU-IPO Administrator before you can log in. Please wait for your verification approval email.');
                    redirect('login.php');
                }
                $_SESSION['is_verified'] = 1;
            }
        }
    }
}

/**
 * Guard a page to specific canonical roles, e.g. require_role(['Staff / Administrator']).
 */
function require_role(array $allowedRoles)
{
    require_login();
    $current = normalize_role_name($_SESSION['role_name'] ?? '');
    $normalizedAllowed = array_map('normalize_role_name', $allowedRoles);
    if (!in_array($current, $normalizedAllowed, true)) {
        http_response_code(403);
        die('<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>403 Forbidden</title>'
          . '<style>body{font-family:"Public Sans",system-ui,-apple-system,"Segoe UI",Arial,sans-serif;background:#F4F7F5;color:#142019;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}'
          . '.box{background:#fff;border:1px solid #D4DFD7;border-radius:14px;padding:32px 36px;max-width:440px;text-align:center;box-shadow:0 8px 24px rgba(16,84,48,.08);}'
          . 'h2{font-family:"Merriweather",Georgia,serif;color:#105430;margin:0 0 8px;font-size:20px;font-weight:700;letter-spacing:-0.012em;}p{color:#47584E;font-size:14px;margin:0 0 20px;}'
          . 'a{display:inline-block;background:#105430;color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px;font-size:13.5px;font-weight:600;}</style></head>'
          . '<body><div class="box"><h2>403 &mdash; Access Restricted</h2>'
          . '<p>You are not authorized to view this page with your current account role.</p>'
          . '<a href="' . htmlspecialchars(BASE_URL . role_home($current), ENT_QUOTES, 'UTF-8') . '">Return to Dashboard</a>'
          . '</div></body></html>');
    }
}

/** Map a canonical role name to its dashboard path for post-login redirects. */
function role_home($roleName)
{
    return match (normalize_role_name($roleName)) {
        ROLE_ADMIN     => 'admin/dashboard.php',
        ROLE_EVALUATOR => 'evaluator/dashboard.php',
        ROLE_APPLICANT => 'applicant/dashboard.php',
        default        => 'login.php',
    };
}
