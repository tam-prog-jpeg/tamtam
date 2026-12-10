<?php
/**
 * register_process.php
 * -----------------------------------------------------------------
 * Processes Multi-Step Applicant Registration (v3.4):
 *  - Verifies CSRF token
 *  - Enforces server-side OTP verified session token (cannot bypass Step 1)
 *  - Enforces UPPERCASE name indexing: FAMILY NAME, FIRST NAME M.I.
 *  - Validates strong password rules (>= 8 chars, upper, lower, digit)
 *  - Atomically creates `users` (with email_verified_at = NOW()) +
 *    `applicants` + consumes the OTP verification record
 *  - Redirects to login with pending IPO Administrator approval notice
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/rate_limiter.php';
require_once __DIR__ . '/includes/otp_service.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('register.php');
}

verify_csrf($_POST['csrf_token'] ?? '');

// Sliding-window registration rate limit per IP (prevents automated account spam)
$regIp     = rl_client_ip();
$regBucket = rl_hash_key('ip', $regIp);
$regCheck  = rl_check($conn, 'register_submit', $regBucket, env_int('REGISTER_MAX_PER_HOUR', 10, 3, 60), 3600);
if (!$regCheck['allowed']) {
    if (!headers_sent()) {
        header('Retry-After: ' . $regCheck['retry_after']);
    }
    set_flash('error', 'Too many registration attempts from your network. Please wait ' . rl_format_wait($regCheck['retry_after']) . ' before trying again.');
    redirect('register.php');
}
rl_record($conn, 'register_submit', $regBucket, $regIp);

ensure_email_schema($conn);

$nameParts = normalize_person_name_parts(
    $_POST['last_name'] ?? '',
    $_POST['first_name'] ?? '',
    $_POST['middle_initial'] ?? ''
);
$last_name        = $nameParts['last_name'];
$first_name       = $nameParts['first_name'];
$middle_initial   = $nameParts['middle_initial'];
$username         = sanitize_input($_POST['username'] ?? '');
$email            = otp_normalize_email($_POST['email'] ?? '');
$password         = (string) ($_POST['password'] ?? '');
$confirm_password = (string) ($_POST['confirm_password'] ?? '');
$contact_number   = sanitize_input($_POST['contact_number'] ?? '');
$applicant_type   = sanitize_input($_POST['applicant_type'] ?? 'Faculty');
$college_id       = !empty($_POST['college_id']) ? (int) $_POST['college_id'] : 0;
$department_id    = !empty($_POST['department_id']) ? (int) $_POST['department_id'] : null;
$address          = sanitize_input($_POST['address'] ?? '');

$_SESSION['old_input'] = [
    'last_name'      => $last_name,
    'first_name'     => $first_name,
    'middle_initial' => $middle_initial ?? '',
    'username'       => $username,
    'email'          => $email,
    'contact_number' => $contact_number,
    'applicant_type' => $applicant_type,
    'college_id'     => $college_id,
];

// ---- Step 1 Server-Side OTP Verification Gate (cannot be bypassed) ----
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['reg_return_step'] = 1;
    set_flash('error', 'Please enter and verify a valid email address before registering.');
    redirect('register.php');
}

$verificationId = otp_validate_verified_session($conn, $email);
if ($verificationId === null) {
    $_SESSION['reg_return_step'] = 1;
    set_flash('error', 'Your email address has not been verified or your verification session expired. Please verify your email with a 6-digit code.');
    redirect('register.php');
}

// ---- Step 2 & Step 3 Validation ----
$errors = [];
$returnStep = 2;

if ($last_name === '' || $first_name === '') {
    $errors[] = 'Family name and first name are required.';
}
if (strlen($username) < 4 || strlen($username) > 50) {
    $errors[] = 'Username must be between 4 and 50 characters.';
} elseif (!preg_match('/^[A-Za-z0-9._@-]+$/', $username)) {
    $errors[] = 'Username may only contain letters, numbers, dots, underscores, @, or hyphens.';
}
if (!in_array($applicant_type, ['Student', 'Faculty', 'Staff'], true)) {
    $errors[] = 'Please choose a valid applicant type.';
}

$collegeName = '—';
if ($college_id <= 0) {
    $errors[] = 'Please select your College or University Office.';
} else {
    $chkCol = mysqli_prepare($conn, "SELECT college_name FROM colleges WHERE college_id = ? LIMIT 1");
    mysqli_stmt_bind_param($chkCol, 'i', $college_id);
    mysqli_stmt_execute($chkCol);
    $colRow = mysqli_fetch_assoc(mysqli_stmt_get_result($chkCol));
    mysqli_stmt_close($chkCol);
    if (!$colRow) {
        $errors[] = 'Selected College or Office does not exist.';
    } else {
        $collegeName = (string) $colRow['college_name'];
    }
}

$step2HasErrors = !empty($errors);

// Step 3 Password rules (centralized strong policy + weak password denylist)
$pwErrs = validate_strong_password($password);
if (!empty($pwErrs)) {
    $errors = array_merge($errors, $pwErrs);
}
if ($password !== $confirm_password) {
    $errors[] = 'Passwords do not match.';
}

if (!$step2HasErrors && !empty($errors)) {
    $returnStep = 3;
}

$applicantRoleId = get_role_id($conn, ROLE_APPLICANT);
if ($applicantRoleId <= 0) {
    $errors[] = 'System role configuration error. Please contact the administrator.';
}

if (empty($errors)) {
    // Only active (non-deleted) accounts reserve usernames and emails
    $delClause = ensure_user_soft_delete_columns($conn) ? ' AND deleted_at IS NULL' : '';
    $stmt = mysqli_prepare($conn, "SELECT user_id, username, email FROM users WHERE (username = ? OR email = ?){$delClause} LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ss', $username, $email);
    mysqli_stmt_execute($stmt);
    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($existing) {
        if (strtolower((string) $existing['email']) === $email) {
            $errors[] = 'That email address is already registered. Please sign in instead.';
            $returnStep = 1;
        } else {
            $errors[] = 'That username is already taken. Please choose another.';
            $returnStep = 2;
        }
    }
}

if (!empty($errors)) {
    $_SESSION['reg_return_step'] = $returnStep;
    set_flash('error', implode(' ', $errors));
    redirect('register.php');
}

// ---- Atomic Account Creation + OTP Consumption ----
mysqli_begin_transaction($conn);
try {
    // Consume the OTP first inside the transaction to block concurrent duplicate submissions
    if (!otp_consume_verification($conn, $verificationId)) {
        mysqli_rollback($conn);
        otp_clear_registration_session();
        $_SESSION['reg_return_step'] = 1;
        set_flash('error', 'This email verification was already used. Please verify again or sign in.');
        redirect('register.php');
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $isVerified = 0; // Email is verified (email_verified_at); awaiting IPO administrative legitimacy check
    $emailNotifs = 1;

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO users
            (role_id, username, email, password_hash, first_name, middle_initial, last_name, contact_number, status, is_verified, email_verified_at, email_notifications)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, NOW(), ?)"
    );
    mysqli_stmt_bind_param(
        $stmt,
        'isssssssii',
        $applicantRoleId,
        $username,
        $email,
        $hash,
        $first_name,
        $middle_initial,
        $last_name,
        $contact_number,
        $isVerified,
        $emailNotifs
    );
    mysqli_stmt_execute($stmt);
    $userId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    $stmt2 = mysqli_prepare(
        $conn,
        "INSERT INTO applicants (user_id, applicant_type, college_id, department_id, address)
         VALUES (?, ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param($stmt2, 'isiis', $userId, $applicant_type, $college_id, $department_id, $address);
    mysqli_stmt_execute($stmt2);
    $applicantId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt2);

    mysqli_commit($conn);

    $formattedName = format_person_name($last_name, $first_name, $middle_initial ?? '');
    log_audit($conn, $userId, 'register', "New {$applicant_type} applicant registered (email OTP verified): {$formattedName}");
    notify_role(
        $conn,
        ROLE_ADMIN,
        'New Applicant Registered',
        "{$formattedName} ({$applicant_type}) verified their email and created an account awaiting legitimacy verification.",
        'admin/applicant_view.php?id=' . $applicantId
    );

    // Clear verification & draft session state
    otp_clear_registration_session();
    unset($_SESSION['old_input'], $_SESSION['reg_return_step']);

    set_flash('success', "Registration submitted for {$formattedName}. Your account is pending ZPPSU-IPO Administrator approval; you will be notified by email once approved to sign in.");
    redirect('login.php');
} catch (Throwable $e) {
    mysqli_rollback($conn);
    error_log('Registration failed: ' . $e->getMessage());
    set_flash('error', 'Something went wrong while creating your account. Please try again.');
    redirect('register.php');
}
