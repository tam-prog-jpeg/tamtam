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

$stmt = mysqli_prepare($conn, "
    SELECT u.user_id, u.username, u.email, u.password_hash,
           u.first_name, u.middle_initial, u.last_name,
           u.status, u.is_verified, r.role_name
    FROM users u
    JOIN roles r ON r.role_id = u.role_id
    WHERE u.username = ? OR u.email = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, 'ss', $identifier, $identifier);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

$genericError = 'Invalid username/email or password.';

if (!$user || !password_verify($password, $user['password_hash'])) {
    set_flash('error', $genericError);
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

session_regenerate_id(true);
$_SESSION['user_id']        = (int) $user['user_id'];
$_SESSION['username']       = $user['username'];
$_SESSION['first_name']     = $user['first_name'];
$_SESSION['middle_initial'] = $user['middle_initial'] ?? '';
$_SESSION['last_name']      = $user['last_name'];
$_SESSION['full_name']      = format_person_name($user['last_name'], $user['first_name'], $user['middle_initial'] ?? '');
$_SESSION['role_name']      = $canonicalRole;
$_SESSION['is_verified']    = (int) ($user['is_verified'] ?? 1);
$_SESSION['last_regen']     = time();

log_audit($conn, (int) $user['user_id'], 'login', 'User logged in (' . $canonicalRole . ')');

set_flash('success', 'Welcome back, ' . $_SESSION['full_name'] . '!');
redirect(role_home($canonicalRole));
