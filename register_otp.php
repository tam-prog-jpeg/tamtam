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
require_once __DIR__ . '/includes/rate_limiter.php';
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
    // Per-IP sliding-window guard blocks unauthenticated email enumeration & SMTP abuse
    $ip        = rl_client_ip();
    $sBucket   = rl_hash_key('ip', $ip);
    $sMax      = env_int('OTP_SEND_IP_MAX_PER_HOUR', 15, 5, 60);
    $sCheck    = rl_check($conn, 'otp_send_ip', $sBucket, $sMax, 3600);
    if (!$sCheck['allowed']) {
        header('Retry-After: ' . $sCheck['retry_after']);
        json_reply([
            'ok'          => false,
            'code'        => 'ip_rate_limited',
            'retry_after' => $sCheck['retry_after'],
            'message'     => 'Too many verification requests from your network. Please wait ' . rl_format_wait($sCheck['retry_after']) . '.',
        ], 429);
    }
    rl_record($conn, 'otp_send_ip', $sBucket, $ip);

    $email = (string) ($input['email'] ?? '');
    $res   = otp_send_registration_code($conn, $email, $ip);

    $http = 200;
    if (empty($res['ok'])) {
        $http = match ($res['code'] ?? '') {
            'invalid_email' => 422,
            'email_exists'  => 409,
            'cooldown', 'rate_limited', 'ip_rate_limited' => 429,
            'delivery_failed' => 502,
            'server_misconfigured' => 503,
            default => 400,
        };
    }
    json_reply($res, $http);
}

if ($action === 'verify_otp') {
    // Per-IP sliding-window guard against distributed OTP brute-force
    $vIp     = rl_client_ip();
    $vBucket = rl_hash_key('ip', $vIp);
    $vMax    = env_int('OTP_VERIFY_IP_MAX_PER_15M', 20, 5, 100);
    $vCheck  = rl_check($conn, 'otp_verify_ip', $vBucket, $vMax, 900);
    if (!$vCheck['allowed']) {
        header('Retry-After: ' . $vCheck['retry_after']);
        json_reply([
            'ok'          => false,
            'code'        => 'ip_rate_limited',
            'retry_after' => $vCheck['retry_after'],
            'message'     => 'Too many verification attempts from your network. Please wait ' . rl_format_wait($vCheck['retry_after']) . '.',
        ], 429);
    }
    rl_record($conn, 'otp_verify_ip', $vBucket, $vIp);

    $email = (string) ($input['email'] ?? '');
    $code  = (string) ($input['code'] ?? '');
    $res   = otp_verify_registration_code($conn, $email, $code);

    $http = empty($res['ok']) ? 422 : 200;
    if (($res['code'] ?? '') === 'max_attempts') {
        $http = 429;
    } elseif (($res['code'] ?? '') === 'server_misconfigured') {
        $http = 503;
    }
    json_reply($res, $http);
}

if ($action === 'change_email') {
    otp_clear_registration_session();
    json_reply(['ok' => true, 'message' => 'You can now enter a different email address.']);
}

if ($action === 'check_username') {
    // Per-IP sliding-window limit prevents automated username enumeration
    $clientIp = rl_client_ip();
    $uBucket  = rl_hash_key('ip', $clientIp);
    $uMax     = env_int('USERNAME_CHECK_MAX_PER_5M', 30, 5, 120);
    $uCheck   = rl_check($conn, 'check_username', $uBucket, $uMax, 300);
    if (!$uCheck['allowed']) {
        header('Retry-After: ' . $uCheck['retry_after']);
        json_reply([
            'ok'          => false,
            'available'   => false,
            'code'        => 'rate_limited',
            'retry_after' => $uCheck['retry_after'],
            'message'     => 'Too many username checks. Please wait ' . rl_format_wait($uCheck['retry_after']) . ' before trying again.',
        ], 429);
    }
    rl_record($conn, 'check_username', $uBucket, $clientIp);

    $username = sanitize_input($input['username'] ?? '');
    if (strlen($username) < 4 || strlen($username) > 50) {
        json_reply(['ok' => false, 'available' => false, 'message' => 'Username must be between 4 and 50 characters.'], 422);
    }
    if (!preg_match('/^[A-Za-z0-9._@-]+$/', $username)) {
        json_reply(['ok' => false, 'available' => false, 'message' => 'Username may contain letters, numbers, dots, underscores, @, or hyphens only.'], 422);
    }
    $delClause = ensure_user_soft_delete_columns($conn) ? ' AND deleted_at IS NULL' : '';
    $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE LOWER(username) = LOWER(?){$delClause} LIMIT 1");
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
