<?php
/**
 * login_process.php
 * -----------------------------------------------------------------
 * Authenticates users across the 3 consolidated roles (§4.1),
 * storing standardized UPPERCASE name parts (incl. middle_initial)
 * and formatted full_name (FAMILY NAME, FIRST NAME M.I.).
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/rate_limiter.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('login.php');
}

verify_csrf($_POST['csrf_token'] ?? '');

$identifier = sanitize_input($_POST['username'] ?? '');
$password   = $_POST['password'] ?? '';

if ($identifier === '' || $password === '') {
    set_flash('error', 'Please enter your username/email and password.');
    redirect('login.php');
}

// ---- Sliding-window brute-force protection (per-account & per-IP) ----
$clientIp      = rl_client_ip();
$acctBucket    = rl_hash_key('acct', $identifier);
$ipBucket      = rl_hash_key('ip', $clientIp);
$windowSeconds = env_int('LOGIN_WINDOW_MINUTES', 15, 1, 120) * 60;
$maxAcctTries  = env_int('LOGIN_MAX_ATTEMPTS', 5, 3, 50);
$maxIpTries    = env_int('LOGIN_IP_MAX_ATTEMPTS', 20, 5, 200);

$acctCheck = rl_check($conn, 'login_acct', $acctBucket, $maxAcctTries, $windowSeconds);
$ipCheck   = rl_check($conn, 'login_ip', $ipBucket, $maxIpTries, $windowSeconds);

if (!$acctCheck['allowed'] || !$ipCheck['allowed']) {
    $waitSec  = max($acctCheck['retry_after'], $ipCheck['retry_after']);
    $waitText = rl_format_wait($waitSec);
    $scope    = !$acctCheck['allowed'] ? 'account' : 'ip';
    $idPreview = mb_substr($identifier, 0, 80);
    log_audit($conn, null, 'login_rate_limited', "Blocked login attempt ({$scope} limit) for identifier \"{$idPreview}\" from {$clientIp}; retry in {$waitSec}s");
    if (!headers_sent()) {
        header('Retry-After: ' . $waitSec);
    }
    set_flash('error', "Too many failed sign-in attempts. Please wait {$waitText} before trying again.");
    redirect('login.php');
}

$hasPromptCol = ensure_avatar_onboarding_column($conn);
$promptSelect = $hasPromptCol ? ', u.avatar_prompt_seen' : ', 1 AS avatar_prompt_seen';
$hasTourCol   = ensure_quick_tour_column($conn);
$tourSelect   = $hasTourCol ? ', u.quick_tour_seen' : ', 1 AS quick_tour_seen';
$hasSoftDel   = ensure_user_soft_delete_columns($conn);
$delSelect    = $hasSoftDel ? ', u.deleted_at' : ', NULL AS deleted_at';
$hasSessVer   = ensure_session_version_column($conn);
$verSelect    = $hasSessVer ? ', u.session_version' : ', 1 AS session_version';
$delOrder     = $hasSoftDel ? ' ORDER BY (u.deleted_at IS NULL) DESC, u.user_id DESC' : '';

$stmt = mysqli_prepare($conn, "
    SELECT u.user_id, u.username, u.email, u.password_hash,
           u.first_name, u.middle_initial, u.last_name,
           u.status, u.is_verified, u.avatar{$promptSelect}{$tourSelect}{$delSelect}{$verSelect}, r.role_name
    FROM users u
    JOIN roles r ON r.role_id = u.role_id
    WHERE u.username = ? OR u.email = ?{$delOrder}
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, 'ss', $identifier, $identifier);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

// If no active match exists, check archived credentials so deleted accounts get an honest explanation
if (!$user && $hasSoftDel) {
    $arcStmt = mysqli_prepare($conn, "
        SELECT u.user_id, u.username, u.archived_username, u.email, u.password_hash,
               u.first_name, u.middle_initial, u.last_name,
               u.status, u.is_verified, u.avatar{$promptSelect}{$tourSelect}, u.deleted_at, r.role_name
        FROM users u
        JOIN roles r ON r.role_id = u.role_id
        WHERE u.deleted_at IS NOT NULL
          AND (u.archived_username = ? OR u.archived_email = ?)
        ORDER BY u.deleted_at DESC, u.user_id DESC
        LIMIT 1
    ");
    if ($arcStmt) {
        mysqli_stmt_bind_param($arcStmt, 'ss', $identifier, $identifier);
        mysqli_stmt_execute($arcStmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($arcStmt));
        mysqli_stmt_close($arcStmt);
    }
}

$genericError = 'Invalid username/email or password.';
// Constant-time dummy bcrypt check mitigates username-timing enumeration
$dummyHash = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
$hashToVerify = $user ? (string) $user['password_hash'] : $dummyHash;
$pwdValid = password_verify($password, $hashToVerify);

if (!$user || !$pwdValid) {
    rl_record($conn, 'login_acct', $acctBucket, $clientIp);
    rl_record($conn, 'login_ip', $ipBucket, $clientIp);
    $idPreview = mb_substr($identifier, 0, 80);
    $failUid = $user ? (int) $user['user_id'] : null;
    log_audit($conn, $failUid, 'login_failed', "Failed sign-in attempt for identifier \"{$idPreview}\" from {$clientIp}");
    set_flash('error', $genericError);
    redirect('login.php');
}

if (!empty($user['deleted_at'])) {
    $delUserLabel = user_display_username($user);
    log_audit($conn, (int) $user['user_id'], 'login_blocked_deleted', 'Blocked login for soft-deleted account (' . $delUserLabel . ')');
    set_flash('error', 'This account has been deleted/archived. You may register a new account using this email, or ask the ZPPSU-IPO Administrator to restore it.');
    redirect('login.php');
}

if ($user['status'] !== 'active') {
    set_flash('error', 'Your account is currently ' . $user['status'] . '. Please contact the IPO office.');
    redirect('login.php');
}

// Strict administrative verification gate: unverified accounts cannot log in until approved
if (empty($user['is_verified']) || (int) $user['is_verified'] !== 1) {
    log_audit($conn, (int) $user['user_id'], 'login_blocked_unverified', 'Blocked login for unverified account (' . $user['username'] . ')');
    set_flash('warning', 'Your account requires approved verification from the ZPPSU-IPO Administrator before you can log in. Please wait for your verification approval email.');
    redirect('login.php');
}

$canonicalRole = normalize_role_name($user['role_name']);

// Maintenance mode: only Staff / Administrator may log in while enabled
$maintRow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode' LIMIT 1"));
if (($maintRow['setting_value'] ?? '0') === '1' && !is_admin_role($canonicalRole)) {
    set_flash('error', 'The system is currently under maintenance. Please try again later.');
    redirect('login.php');
}

// Clear account failed-login window after successful authentication
rl_clear($conn, 'login_acct', $acctBucket);
if (!empty($user['username'])) {
    rl_clear($conn, 'login_acct', rl_hash_key('acct', (string) $user['username']));
}
if (!empty($user['email'])) {
    rl_clear($conn, 'login_acct', rl_hash_key('acct', (string) $user['email']));
}

// Detect brand-new account's first login BEFORE recording this login audit row
$uidInt = (int) $user['user_id'];
$priorLogins = 0;
$plStmt = @mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM audit_logs WHERE user_id = ? AND action = 'login'");
if ($plStmt) {
    mysqli_stmt_bind_param($plStmt, 'i', $uidInt);
    mysqli_stmt_execute($plStmt);
    $priorLogins = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($plStmt))['cnt'] ?? 0);
    mysqli_stmt_close($plStmt);
}
$promptSeen  = (int) ($user['avatar_prompt_seen'] ?? 0);
$hasAvatar   = user_avatar_url($user['avatar'] ?? null) !== null;
$showOnboard = (!$hasAvatar && $promptSeen === 0 && $priorLogins === 0);
$showTour    = ((int) ($user['quick_tour_seen'] ?? 0) === 0 && $priorLogins === 0);

session_regenerate_id(true);
$_SESSION['user_id']                = $uidInt;
$_SESSION['username']               = $user['username'];
$_SESSION['first_name']             = $user['first_name'];
$_SESSION['middle_initial']         = $user['middle_initial'] ?? '';
$_SESSION['last_name']              = $user['last_name'];
$_SESSION['full_name']              = format_person_name($user['last_name'], $user['first_name'], $user['middle_initial'] ?? '');
$_SESSION['role_name']              = $canonicalRole;
$_SESSION['is_verified']            = (int) ($user['is_verified'] ?? 1);
$_SESSION['session_version']        = (int) ($user['session_version'] ?? 1);
$_SESSION['avatar']                 = $user['avatar'] ?? null;
$_SESSION['show_avatar_onboarding'] = $showOnboard;
$_SESSION['show_quick_tour']        = $showTour;
$_SESSION['last_regen']             = time();
$_SESSION['last_activity']          = time();

log_audit($conn, $uidInt, 'login', 'User logged in (' . $canonicalRole . ')');

set_flash('success', 'Welcome back, ' . $_SESSION['full_name'] . '!');
redirect(role_home($canonicalRole));
