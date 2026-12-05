<?php
/**
 * register_otp.php
 * -----------------------------------------------------------------
 * CSRF-protected JSON endpoint powering Step 1 (Email Verification)
 * & Step 2 username availability check in the multi-step applicant
 * registration workflow (register.php).
 *
 * Security:
 *  - POST only, JSON response, no-store cache headers
 *  - Requires valid session CSRF token (never exposes OTP or secrets)
 *  - Rejects already-authenticated sessions
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/otp_service.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function json_reply(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_reply(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

if (is_logged_in()) {
    json_reply(['ok' => false, 'message' => 'You are already signed in.'], 400);
}

// Validate CSRF token (supports both JSON body and form-encoded POST)
$rawBody = file_get_contents('php://input');
$input = $_POST;
if ($rawBody !== false && $rawBody !== '' && empty($input)) {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $input = $decoded;
    }
}

$token = (string) ($input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if ($token === '' || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    json_reply(['ok' => false, 'code' => 'csrf_failed', 'message' => 'Session expired. Please refresh the page and try again.'], 403);
}

$action = sanitize_input($input['action'] ?? '');

if ($action === 'send_otp') {
    $email = (string) ($input['email'] ?? '');
    $ip    = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $res   = otp_send_registration_code($conn, $email, $ip);

    $http = 200;
    if (empty($res['ok'])) {
        $http = match ($res['code'] ?? '') {
            'invalid_email' => 422,
            'email_exists'  => 409,
            'cooldown', 'rate_limited', 'ip_rate_limited' => 429,
            'delivery_failed' => 502,
            default => 400,
        };
    }
    json_reply($res, $http);
}

if ($action === 'verify_otp') {
    $email = (string) ($input['email'] ?? '');
    $code  = (string) ($input['code'] ?? '');
    $res   = otp_verify_registration_code($conn, $email, $code);

    $http = empty($res['ok']) ? 422 : 200;
    if (($res['code'] ?? '') === 'max_attempts') {
        $http = 429;
    }
    json_reply($res, $http);
}

if ($action === 'change_email') {
    otp_clear_registration_session();
    json_reply(['ok' => true, 'message' => 'You can now enter a different email address.']);
}

if ($action === 'check_username') {
    $username = sanitize_input($input['username'] ?? '');
    if (strlen($username) < 4 || strlen($username) > 50) {
        json_reply(['ok' => false, 'available' => false, 'message' => 'Username must be between 4 and 50 characters.'], 422);
    }
    if (!preg_match('/^[A-Za-z0-9._@-]+$/', $username)) {
        json_reply(['ok' => false, 'available' => false, 'message' => 'Username may contain letters, numbers, dots, underscores, @, or hyphens only.'], 422);
    }
    $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $username);
    mysqli_stmt_execute($stmt);
    $taken = (mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0);
    mysqli_stmt_close($stmt);

    if ($taken) {
        json_reply(['ok' => false, 'available' => false, 'message' => 'That username is already taken. Please choose another.'], 409);
    }
    json_reply(['ok' => true, 'available' => true, 'message' => 'Username is available.']);
}

json_reply(['ok' => false, 'message' => 'Unknown action.'], 400);
