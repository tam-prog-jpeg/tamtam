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

require_once __DIR__ . '/env.php';

if (!defined('ROLE_ADMIN')) {
    define('ROLE_ADMIN', 'Staff / Administrator');
    define('ROLE_EVALUATOR', 'Technical Evaluator');
    define('ROLE_APPLICANT', 'Applicant');
}

/** True when the current HTTP request arrived over TLS/HTTPS. */
function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    if (function_exists('is_trusted_proxy_request') && is_trusted_proxy_request()) {
        $proto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        return $proto === 'https';
    }
    return false;
}

/**
 * Emit baseline HTTP security headers (idempotent; also mirrored in .htaccess
 * so protection still applies if Apache mod_headers is disabled).
 */
function send_security_headers(): void
{
    static $sent = false;
    if ($sent || PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    $sent = true;
    @header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline'; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com data:; "
        . "img-src 'self' data: blob:; "
        . "frame-src 'self' blob:; "
        . "object-src 'self' blob:; "
        . "connect-src 'self'; "
        . "worker-src 'self'; "
        . "manifest-src 'self'; "
        . "base-uri 'self'; "
        . "form-action 'self'; "
        . "frame-ancestors 'self';"
    );
    if (is_https_request()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

send_security_headers();

// ---- Secure session bootstrap -------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    // Use an app-specific cookie name so other localhost XAMPP apps sharing
    // PHPSESSID cannot inject foreign $_SESSION['user_id'] keys into ZPPSU-IPO.
    session_name('ZPPSU_IPO_SESSID');
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https_request(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Clear all session state and rotate the session ID (e.g. on forced logout). */
function force_session_reset(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }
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

/** True if a user is currently logged in with a valid canonical ZPPSU-IPO role. */
function is_logged_in()
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['role_name'])) {
        return false;
    }
    $role = normalize_role_name($_SESSION['role_name']);
    return in_array($role, [ROLE_ADMIN, ROLE_EVALUATOR, ROLE_APPLICANT], true);
}

/** Redirect to login if not authenticated. Call at the top of every protected page. */
function require_login()
{
    if (!is_logged_in()) {
        set_flash('error', 'Please log in to continue.');
        redirect('login.php');
    }

    // Prevent browser back-button / shared-PC caching of authenticated pages
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }

    // Idle session timeout (default 60 min; configurable via SESSION_IDLE_MINUTES in .env)
    $idleMinutes = env_int('SESSION_IDLE_MINUTES', 60, 5, 1440);
    $idleSeconds = $idleMinutes * 60;
    if (!empty($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > $idleSeconds) {
        force_session_reset();
        set_flash('warning', 'Your session expired due to inactivity. Please sign in again.');
        redirect('login.php');
    }
    $_SESSION['last_activity'] = time();

    // Live session guard: enforce active, verified, non-deleted, live role & session_version (v8.5)
    global $conn;
    if (isset($conn) && $conn instanceof mysqli) {
        $uid = (int) ($_SESSION['user_id'] ?? 0);
        $hasSoftDel = function_exists('ensure_user_soft_delete_columns') && ensure_user_soft_delete_columns($conn);
        $hasSessVer = function_exists('ensure_session_version_column') && ensure_session_version_column($conn);
        $delSelect  = $hasSoftDel ? ', u.deleted_at' : ', NULL AS deleted_at';
        $verSelect  = $hasSessVer ? ', u.session_version' : ', 1 AS session_version';
        $chk = @mysqli_prepare(
            $conn,
            "SELECT u.status, u.is_verified{$delSelect}{$verSelect}, r.role_name
             FROM users u
             JOIN roles r ON r.role_id = u.role_id
             WHERE u.user_id = ?
             LIMIT 1"
        );
        if ($chk) {
            mysqli_stmt_bind_param($chk, 'i', $uid);
            mysqli_stmt_execute($chk);
            $uState = mysqli_fetch_assoc(mysqli_stmt_get_result($chk));
            mysqli_stmt_close($chk);
            if (!$uState) {
                force_session_reset();
                set_flash('error', 'Your session is no longer valid. Please sign in again.');
                redirect('login.php');
            }
            if (!empty($uState['deleted_at'])) {
                force_session_reset();
                set_flash('error', 'Your account has been archived or deactivated. Please contact the IPO office.');
                redirect('login.php');
            }
            if ($uState['status'] !== 'active') {
                $statusLabel = (string) $uState['status'];
                force_session_reset();
                set_flash('error', 'Your account is currently ' . $statusLabel . '. Please contact the IPO office.');
                redirect('login.php');
            }
            if ((int) ($uState['is_verified'] ?? 0) !== 1) {
                force_session_reset();
                set_flash('warning', 'Your account requires approved verification from the ZPPSU-IPO Administrator before you can log in. Please wait for your verification approval email.');
                redirect('login.php');
            }
            if ($hasSessVer) {
                $dbVer = (int) ($uState['session_version'] ?? 1);
                $sessVer = isset($_SESSION['session_version']) ? (int) $_SESSION['session_version'] : null;
                if (($sessVer !== null && $sessVer !== $dbVer) || ($sessVer === null && $dbVer > 1)) {
                    force_session_reset();
                    set_flash('warning', 'Your session expired because your password or account permissions were updated. Please sign in again.');
                    redirect('login.php');
                }
                $_SESSION['session_version'] = $dbVer;
            }
            // Keep session role synced with live DB role (blocks stale privilege retention after demotion)
            if (!empty($uState['role_name'])) {
                $_SESSION['role_name'] = normalize_role_name($uState['role_name']);
            }
            $_SESSION['is_verified'] = 1;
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
        global $conn;
        if (isset($conn) && $conn instanceof mysqli && function_exists('log_audit')) {
            $reqUri = substr((string) ($_SERVER['REQUEST_URI'] ?? ($_SERVER['SCRIPT_NAME'] ?? 'unknown')), 0, 180);
            log_audit($conn, (int) ($_SESSION['user_id'] ?? 0) ?: null, 'access_denied', "403 Forbidden: role \"{$current}\" attempted to access {$reqUri}");
        }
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
