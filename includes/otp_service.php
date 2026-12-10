<?php
/**
 * includes/otp_service.php
 * -----------------------------------------------------------------
 * Server-side Email OTP Verification Service for Applicant
 * multi-step registration.
 *
 * Security controls:
 *  - Cryptographically secure 6-digit OTP via random_int()
 *  - Keyed HMAC-SHA256 (OTP_SECRET) + password_hash() storage (never plaintext)
 *  - Database-clock expiry & cooldown (immune to PHP/MySQL TZ drift)
 *  - Per-email resend cooldown & hourly email/IP rate limiting
 *  - Maximum verification attempt limit before invalidation
 *  - Server-bound SHA-256 verified session token consumed atomically on signup
 *  - Removes undelivered OTP row if SMTP send fails (honest failure handling)
 * -----------------------------------------------------------------
 */

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/email_templates.php';

function otp_get_settings(): array
{
    return [
        'expiry_minutes'           => env_int('OTP_EXPIRY_MINUTES', 10, 2, 60),
        'resend_cooldown_seconds'  => env_int('OTP_RESEND_COOLDOWN_SECONDS', 60, 10, 600),
        'max_attempts'             => env_int('OTP_MAX_ATTEMPTS', 5, 3, 15),
        'max_sends_per_hour'       => env_int('OTP_MAX_SENDS_PER_HOUR', 5, 1, 30),
        'verified_session_minutes' => env_int('OTP_VERIFIED_SESSION_MINUTES', 30, 5, 180),
    ];
}

/**
 * True only when running in local development (localhost / loopback and
 * APP_ENV is not explicitly set to 'production').
 */
function otp_is_local_dev(): bool
{
    $env = strtolower(trim((string) env_get('APP_ENV', '')));
    if (in_array($env, ['production', 'prod', 'staging'], true)) {
        return false;
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    $hostOnly = preg_replace('/:\d+$/', '', $host);
    if (in_array($hostOnly, ['localhost', '127.0.0.1', '::1', '[::1]'], true)) {
        return true;
    }
    return PHP_SAPI === 'cli' && $env !== 'production';
}

/**
 * Validate OTP_SECRET strength. Fails closed in non-local/production
 * environments when OTP_SECRET is missing or shorter than 32 chars.
 */
function otp_secret_ready(): bool
{
    static $warned = false;
    $secret = trim((string) env_get('OTP_SECRET', ''));
    if (strlen($secret) >= 32) {
        return true;
    }
    if (!otp_is_local_dev()) {
        error_log('[ZPPSU-IPO SECURITY] OTP_SECRET must be set to at least 32 characters in .env outside local development.');
        return false;
    }
    if (!$warned) {
        $warned = true;
        error_log('[ZPPSU-IPO SECURITY WARNING] OTP_SECRET is missing or shorter than 32 characters; using dev fallback on localhost only.');
    }
    return true;
}

function otp_hmac(string $email, string $purpose, string $code): string
{
    $secret = trim((string) env_get('OTP_SECRET', ''));
    if (strlen($secret) < 32) {
        if (!otp_is_local_dev()) {
            throw new RuntimeException('OTP_SECRET is not configured for production.');
        }
        // Local-development-only fallback key when OTP_SECRET isn't configured yet
        $dbName = defined('DB_NAME') ? DB_NAME : 'zppsu_ipo';
        $secret = hash('sha256', 'zppsu-ipo-otp|' . $dbName . '|' . realpath(__DIR__ . '/../database.php'));
    }
    $payload = strtolower(trim($email)) . '|' . $purpose . '|' . trim($code);
    return hash_hmac('sha256', $payload, $secret);
}

/**
 * Normalize & validate an email address for OTP issuance.
 */
function otp_normalize_email(string $raw): string
{
    return strtolower(trim(strip_tags($raw)));
}

/**
 * Generate, hash, persist, and email a 6-digit registration verification code.
 *
 * @return array{ok:bool,message:string,code?:string,retry_after?:int,expires_in?:int,email?:string}
 */
function otp_send_registration_code(mysqli $conn, string $rawEmail, string $ipAddress = ''): array
{
    if (!otp_secret_ready()) {
        return [
            'ok'      => false,
            'code'    => 'server_misconfigured',
            'message' => 'Email verification is temporarily unavailable due to server configuration. Please contact the system administrator.',
        ];
    }
    ensure_email_schema($conn);
    $cfg = otp_get_settings();
    $email = otp_normalize_email($rawEmail);
    $ip = substr(trim($ipAddress !== '' ? $ipAddress : ($_SERVER['REMOTE_ADDR'] ?? 'unknown')), 0, 45);
    $purpose = 'registration';

    if ($email === '' || strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'code' => 'invalid_email', 'message' => 'Please enter a valid email address.'];
    }

    // Prevent sending OTPs to addresses that already own an active (non-deleted) account
    $delClause = (function_exists('ensure_user_soft_delete_columns') && ensure_user_soft_delete_columns($conn))
        ? ' AND deleted_at IS NULL'
        : '';
    $chkUser = mysqli_prepare($conn, "SELECT user_id FROM users WHERE LOWER(email) = ?{$delClause} LIMIT 1");
    mysqli_stmt_bind_param($chkUser, 's', $email);
    mysqli_stmt_execute($chkUser);
    $alreadyRegistered = (mysqli_num_rows(mysqli_stmt_get_result($chkUser)) > 0);
    mysqli_stmt_close($chkUser);

    if ($alreadyRegistered) {
        return [
            'ok'      => false,
            'code'    => 'email_exists',
            'message' => 'This email address is already registered. Please sign in or use a different email address.',
        ];
    }

    // If this exact session already verified this email and token is still fresh, avoid unnecessary resends
    $existingVerifiedId = otp_validate_verified_session($conn, $email);
    if ($existingVerifiedId !== null) {
        return [
            'ok'               => true,
            'code'             => 'already_verified',
            'already_verified' => true,
            'email'            => $email,
            'message'          => 'Your email address is already verified. You may proceed to Step 2.',
        ];
    }

    // Enforce resend cooldown using MariaDB server clock
    $cdStmt = mysqli_prepare(
        $conn,
        "SELECT verification_id, resend_count,
                TIMESTAMPDIFF(SECOND, last_sent_at, NOW()) AS secs_since_sent
         FROM email_verifications
         WHERE email = ? AND purpose = ?
         ORDER BY verification_id DESC
         LIMIT 1"
    );
    mysqli_stmt_bind_param($cdStmt, 'ss', $email, $purpose);
    mysqli_stmt_execute($cdStmt);
    $lastRow = mysqli_fetch_assoc(mysqli_stmt_get_result($cdStmt));
    mysqli_stmt_close($cdStmt);

    $nextResendCount = 0;
    if ($lastRow) {
        $elapsed = (int) $lastRow['secs_since_sent'];
        if ($elapsed >= 0 && $elapsed < $cfg['resend_cooldown_seconds']) {
            $wait = $cfg['resend_cooldown_seconds'] - $elapsed;
            return [
                'ok'          => false,
                'code'        => 'cooldown',
                'retry_after' => $wait,
                'message'     => "Please wait {$wait} second" . ($wait === 1 ? '' : 's') . " before requesting another verification code.",
            ];
        }
        $nextResendCount = min(250, ((int) $lastRow['resend_count']) + 1);
    }

    // Enforce per-email hourly rate limit
    $rlEmail = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS cnt FROM email_verifications
         WHERE email = ? AND purpose = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)"
    );
    mysqli_stmt_bind_param($rlEmail, 'ss', $email, $purpose);
    mysqli_stmt_execute($rlEmail);
    $emailHourCount = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($rlEmail))['cnt'] ?? 0);
    mysqli_stmt_close($rlEmail);

    if ($emailHourCount >= $cfg['max_sends_per_hour']) {
        return [
            'ok'      => false,
            'code'    => 'rate_limited',
            'message' => 'Too many verification requests for this email address. Please wait an hour and try again.',
        ];
    }

    // Enforce per-IP hourly rate limit (defense against mass email flooding)
    $ipLimit = max(15, $cfg['max_sends_per_hour'] * 3);
    if ($ip !== '' && $ip !== 'unknown') {
        $rlIp = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS cnt FROM email_verifications
             WHERE ip_address = ? AND purpose = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)"
        );
        mysqli_stmt_bind_param($rlIp, 'ss', $ip, $purpose);
        mysqli_stmt_execute($rlIp);
        $ipHourCount = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($rlIp))['cnt'] ?? 0);
        mysqli_stmt_close($rlIp);

        if ($ipHourCount >= $ipLimit) {
            return [
                'ok'      => false,
                'code'    => 'ip_rate_limited',
                'message' => 'Too many verification requests from your network. Please try again later.',
            ];
        }
    }

    // Generate cryptographically secure 6-digit OTP (never stored in plaintext or logged)
    $plainCode = (string) random_int(100000, 999999);
    $codeHash  = password_hash(otp_hmac($email, $purpose, $plainCode), PASSWORD_DEFAULT);

    // Clear any prior session verified state for a different/re-requested email
    unset($_SESSION['reg_verified']);

    // Build branded OTP email
    $brand = email_get_brand($conn);
    $tpl   = email_template_verification_otp([
        'code'           => $plainCode,
        'expiry_minutes' => $cfg['expiry_minutes'],
        'email'          => $email,
        'timestamp'      => date('F j, Y · g:i A'),
    ], $brand);

    // Send real email BEFORE locking cooldown / invalidating prior valid codes
    $sendRes = Mailer::sendLogged($conn, [
        'event_type'     => 'email_verification_otp',
        'event_key'      => null, // each OTP request is a distinct intentional delivery
        'recipient_role' => 'Applicant (Pending)',
        'to'             => $email,
        'subject'        => '[' . $brand['site_acronym'] . '] Email Verification Code', // log-safe subject; actual header below? Wait: keep OTP out of email_logs.subject!
        'html'           => $tpl['html'],
        'text'           => $tpl['text'],
        'redact_tokens'  => [$plainCode],
    ]);

    if (empty($sendRes['ok'])) {
        $isDisabled = ($sendRes['status'] ?? '') === 'skipped';
        return [
            'ok'      => false,
            'code'    => 'delivery_failed',
            'message' => $isDisabled
                ? 'Email verification delivery is temporarily disabled by the administrator. Please contact the IPO office.'
                : 'Unable to send the verification code to that email address right now. Please check your email or contact the IPO administrator.',
        ];
    }

    // Invalidate earlier unconsumed OTP rows for this email and persist the new hashed OTP
    $invStmt = mysqli_prepare(
        $conn,
        "UPDATE email_verifications
         SET expires_at = NOW()
         WHERE email = ? AND purpose = ? AND consumed_at IS NULL AND expires_at > NOW()"
    );
    mysqli_stmt_bind_param($invStmt, 'ss', $email, $purpose);
    mysqli_stmt_execute($invStmt);
    mysqli_stmt_close($invStmt);

    $expMins = (int) $cfg['expiry_minutes'];
    $maxAtt  = (int) $cfg['max_attempts'];
    $ins = mysqli_prepare(
        $conn,
        "INSERT INTO email_verifications
            (email, purpose, code_hash, attempts, max_attempts, resend_count, ip_address, last_sent_at, expires_at)
         VALUES (?, ?, ?, 0, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? MINUTE))"
    );
    mysqli_stmt_bind_param($ins, 'sssiisi', $email, $purpose, $codeHash, $maxAtt, $nextResendCount, $ip, $expMins);
    mysqli_stmt_execute($ins);
    mysqli_stmt_close($ins);

    // Store non-secret timer state in session so refreshing the page preserves countdown UI
    $_SESSION['reg_pending_email'] = [
        'email'               => $email,
        'resend_available_at' => time() + $cfg['resend_cooldown_seconds'],
        'expires_at'          => time() + ($cfg['expiry_minutes'] * 60),
    ];

    return [
        'ok'          => true,
        'code'        => 'sent',
        'email'       => $email,
        'retry_after' => $cfg['resend_cooldown_seconds'],
        'expires_in'  => $cfg['expiry_minutes'] * 60,
        'message'     => "A 6-digit verification code has been sent to {$email}. It expires in {$expMins} minutes.",
    ];
}

/**
 * Verify a submitted 6-digit OTP code on the server side.
 *
 * @return array{ok:bool,message:string,code?:string,attempts_remaining?:int,email?:string}
 */
function otp_verify_registration_code(mysqli $conn, string $rawEmail, string $rawCode): array
{
    if (!otp_secret_ready()) {
        return [
            'ok'      => false,
            'code'    => 'server_misconfigured',
            'message' => 'Email verification is temporarily unavailable due to server configuration. Please contact the system administrator.',
        ];
    }
    ensure_email_schema($conn);
    $email   = otp_normalize_email($rawEmail);
    $digits  = preg_replace('/\D/', '', trim($rawCode));
    $purpose = 'registration';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'code' => 'invalid_email', 'message' => 'Please enter a valid email address.'];
    }
    if (strlen($digits) !== 6) {
        return ['ok' => false, 'code' => 'invalid_format', 'message' => 'Please enter the complete 6-digit verification code.'];
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT verification_id, code_hash, attempts, max_attempts, verified_at,
                (expires_at <= NOW()) AS is_expired
         FROM email_verifications
         WHERE email = ? AND purpose = ? AND consumed_at IS NULL
         ORDER BY verification_id DESC
         LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt, 'ss', $email, $purpose);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return [
            'ok'      => false,
            'code'    => 'not_found',
            'message' => 'No active verification code was found for this email. Please request a new code.',
        ];
    }

    $verId       = (int) $row['verification_id'];
    $attempts    = (int) $row['attempts'];
    $maxAttempts = max(1, (int) $row['max_attempts']);

    if (!empty($row['is_expired'])) {
        return [
            'ok'      => false,
            'code'    => 'expired',
            'message' => 'This verification code has expired. Please click "Resend Code" to receive a new one.',
        ];
    }

    if ($attempts >= $maxAttempts) {
        return [
            'ok'                 => false,
            'code'               => 'max_attempts',
            'attempts_remaining' => 0,
            'message'            => 'Maximum verification attempts reached. Please request a new verification code.',
        ];
    }

    // Atomically reserve 1 verification attempt BEFORE running bcrypt (prevents parallel TOCTOU brute-force / CWE-362)
    $resv = mysqli_prepare(
        $conn,
        "UPDATE email_verifications
         SET attempts = attempts + 1
         WHERE verification_id = ? AND attempts < max_attempts AND expires_at > NOW() AND consumed_at IS NULL"
    );
    mysqli_stmt_bind_param($resv, 'i', $verId);
    mysqli_stmt_execute($resv);
    $reserved = mysqli_stmt_affected_rows($resv);
    mysqli_stmt_close($resv);

    if ($reserved !== 1) {
        return [
            'ok'                 => false,
            'code'               => 'max_attempts',
            'attempts_remaining' => 0,
            'message'            => 'Maximum verification attempts reached or code expired. Please request a new verification code.',
        ];
    }

    $expectedHmac = otp_hmac($email, $purpose, $digits);
    if (!password_verify($expectedHmac, (string) $row['code_hash'])) {
        $newAttempts = $attempts + 1;
        $remaining = max(0, $maxAttempts - $newAttempts);
        if ($remaining === 0) {
            return [
                'ok'                 => false,
                'code'               => 'max_attempts',
                'attempts_remaining' => 0,
                'message'            => 'Incorrect code. Maximum attempts reached — please request a new verification code.',
            ];
        }
        return [
            'ok'                 => false,
            'code'               => 'invalid_code',
            'attempts_remaining' => $remaining,
            'message'            => "Invalid verification code. {$remaining} attempt" . ($remaining === 1 ? '' : 's') . ' remaining.',
        ];
    }

    // Valid OTP — issue server-side cryptographic session proof token
    $plainToken = bin2hex(random_bytes(32));
    $tokenHash  = hash('sha256', $plainToken);

    $mark = mysqli_prepare(
        $conn,
        "UPDATE email_verifications
         SET verified_at = NOW(), verified_token_hash = ?
         WHERE verification_id = ?"
    );
    mysqli_stmt_bind_param($mark, 'si', $tokenHash, $verId);
    mysqli_stmt_execute($mark);
    mysqli_stmt_close($mark);

    $_SESSION['reg_verified'] = [
        'verification_id' => $verId,
        'email'           => $email,
        'token'           => $plainToken,
        'verified_at'     => time(),
    ];
    unset($_SESSION['reg_pending_email']);

    return [
        'ok'      => true,
        'code'    => 'verified',
        'email'   => $email,
        'message' => 'Email verified successfully! You can now complete your personal information.',
    ];
}

/**
 * Validate on the server that the current session holds an active, unconsumed,
 * non-expired OTP verification token matching the exact email address.
 * Returns verification_id on success, or null if not verified.
 */
function otp_validate_verified_session(mysqli $conn, string $rawEmail): ?int
{
    ensure_email_schema($conn);
    $email = otp_normalize_email($rawEmail);
    $sess  = $_SESSION['reg_verified'] ?? null;

    if (!is_array($sess) || empty($sess['verification_id']) || empty($sess['token']) || empty($sess['email'])) {
        return null;
    }
    if (!hash_equals(strtolower((string) $sess['email']), $email)) {
        return null;
    }

    $cfg    = otp_get_settings();
    $verId  = (int) $sess['verification_id'];
    $maxMin = (int) $cfg['verified_session_minutes'];

    $stmt = mysqli_prepare(
        $conn,
        "SELECT verification_id, email, verified_token_hash, verified_at, consumed_at,
                TIMESTAMPDIFF(MINUTE, verified_at, NOW()) AS mins_since_verified
         FROM email_verifications
         WHERE verification_id = ? AND purpose = 'registration'
         LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt, 'i', $verId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row || empty($row['verified_at']) || !empty($row['consumed_at']) || empty($row['verified_token_hash'])) {
        return null;
    }
    if (strtolower((string) $row['email']) !== $email) {
        return null;
    }
    $mins = (int) $row['mins_since_verified'];
    if ($mins > $maxMin) {
        return null;
    }

    $providedHash = hash('sha256', (string) $sess['token']);
    if (!hash_equals((string) $row['verified_token_hash'], $providedHash)) {
        return null;
    }

    return $verId;
}

/**
 * Consume a verified OTP record inside the registration DB transaction so it
 * can never be replayed for duplicate account creation.
 */
function otp_consume_verification(mysqli $conn, int $verificationId): bool
{
    $stmt = mysqli_prepare(
        $conn,
        "UPDATE email_verifications
         SET consumed_at = NOW(), verified_token_hash = NULL
         WHERE verification_id = ? AND consumed_at IS NULL AND verified_at IS NOT NULL"
    );
    mysqli_stmt_bind_param($stmt, 'i', $verificationId);
    mysqli_stmt_execute($stmt);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);
    return $affected === 1;
}

/**
 * Clear pending/verified registration email session state when changing email.
 */
function otp_clear_registration_session(): void
{
    unset($_SESSION['reg_verified'], $_SESSION['reg_pending_email']);
}
