<?php
/**
 * includes/functions.php
 * -----------------------------------------------------------------
 * Shared helper functions used across the ZPPSU-IPO system:
 *  - input sanitization & XSS output safety
 *  - CSRF token generation / validation
 *  - flash messages (toast notifications)
 *  - notifications & audit log writers
 *  - role lookup helper (eliminating hardcoded role_id magic numbers)
 *  - standardized UPPERCASE person name indexing (LAST, FIRST M.)
 *  - sequential yearly tracking code generator (YYYY-NNN)
 *  - strict PDF-only upload validator (ext + MIME + %PDF- magic bytes)
 *  - technical disclosure text parser for tabular display
 *  - ZPPSU Green / Orange KPI sparkline renderer
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/env.php';

// ===========================================================
// INPUT / OUTPUT SAFETY
// ===========================================================

/** Trim + convert to safe HTML for output (XSS prevention). */
function clean($value)
{
    return htmlspecialchars(trim((string) ($value ?? '')), ENT_QUOTES, 'UTF-8');
}

/** Sanitize raw POST/GET input before using it in queries/logic. */
function sanitize_input($value)
{
    return trim(strip_tags((string) ($value ?? '')));
}

// ===========================================================
// CSRF PROTECTION
// ===========================================================

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    echo '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function verify_csrf($token)
{
    if (empty($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        die('Invalid or expired form submission (CSRF check failed). Please go back and try again.');
    }
    return true;
}

// ===========================================================
// FLASH MESSAGES (toast notifications after a redirect)
// ===========================================================

function set_flash($type, $message)
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash()
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ===========================================================
// REDIRECT HELPER
// ===========================================================

function redirect($path)
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
    header('Location: ' . BASE_URL . ltrim($path, '/'));
    exit;
}

/**
 * Send an HTTP 302 redirect immediately after releasing the session file lock,
 * then execute optional non-critical post-commit work (such as outbound SMTP
 * emails) without blocking the user's browser navigation.
 *
 * IMPORTANT: Call `set_flash()` and finish all `$_SESSION` writes BEFORE this.
 */
function redirect_and_run($path, ?callable $afterResponse = null)
{
    $url = BASE_URL . ltrim((string) $path, '/');

    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }

    if ($afterResponse === null) {
        if (!headers_sent()) {
            header('Location: ' . $url, true, 302);
        }
        exit;
    }

    $isWebSapi = !in_array(PHP_SAPI, ['cli', 'phpdbg'], true);
    if ($isWebSapi) {
        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }
        @set_time_limit(60);

        if (!headers_sent()) {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            header('Location: ' . $url, true, 302);
            header('Content-Length: 0');
            header('Connection: close');
        }

        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        } else {
            @flush();
        }
    } elseif (!headers_sent()) {
        header('Location: ' . $url, true, 302);
    }

    try {
        $afterResponse();
    } catch (Throwable $e) {
        error_log('[ZPPSU-IPO] Post-redirect task error: ' . $e->getMessage());
    }
    exit;
}

// ===========================================================
// ROLE LOOKUP HELPER (§4.1 — 3 Consolidated Roles)
// ===========================================================

/**
 * Look up a role_id dynamically from `roles` by canonical name.
 */
function get_role_id($conn, $roleName)
{
    static $cache = [];
    $key = trim((string) $roleName);
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $stmt = mysqli_prepare($conn, "SELECT role_id FROM roles WHERE role_name = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $key);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    $id = $row ? (int) $row['role_id'] : 0;
    $cache[$key] = $id;
    return $id;
}

/**
 * Notify every active user belonging to a canonical role (e.g. 'Staff / Administrator').
 */
function notify_role($conn, $roleName, $title, $message, $link = null)
{
    $roleId = get_role_id($conn, $roleName);
    if ($roleId <= 0) {
        return;
    }
    $softDelClause = ensure_user_soft_delete_columns($conn) ? ' AND deleted_at IS NULL' : '';
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO notifications (user_id, title, message, link)
         SELECT user_id, ?, ?, ?
         FROM users
         WHERE role_id = ? AND status = 'active'{$softDelClause}"
    );
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'sssi', $title, $message, $link, $roleId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

// ===========================================================
// STANDARDIZED NAME INDEXING (§4.2)
// Format: FAMILY NAME, FIRST NAME M.I. (UPPERCASE)
// ===========================================================

/**
 * Normalize a middle initial: letters only, uppercase, max 2 letters, trailing dot.
 * Returns '' if empty.
 */
function normalize_middle_initial($mi)
{
    $clean = preg_replace('/[^A-Za-z]/', '', trim((string) ($mi ?? '')));
    if ($clean === '') {
        return '';
    }
    $letters = mb_strtoupper(mb_substr($clean, 0, 2, 'UTF-8'), 'UTF-8');
    return $letters . '.';
}

/**
 * Normalize name parts to uppercase for accurate database indexing.
 * Returns ['last_name' => string, 'first_name' => string, 'middle_initial' => ?string]
 */
function normalize_person_name_parts($last, $first, $mi = '')
{
    $ln = mb_strtoupper(preg_replace('/\s+/', ' ', sanitize_input($last)), 'UTF-8');
    $fn = mb_strtoupper(preg_replace('/\s+/', ' ', sanitize_input($first)), 'UTF-8');
    $m  = normalize_middle_initial($mi);
    return [
        'last_name'      => $ln,
        'first_name'     => $fn,
        'middle_initial' => $m !== '' ? $m : null,
    ];
}

/**
 * Format a person's name as: FAMILY NAME, FIRST NAME M.I. (e.g. ALVAREZ, ANGELYN S.)
 */
function format_person_name($last, $first, $mi = '', $uppercase = true)
{
    $ln = preg_replace('/\s+/', ' ', trim((string) ($last ?? '')));
    $fn = preg_replace('/\s+/', ' ', trim((string) ($first ?? '')));
    $m  = normalize_middle_initial($mi);

    if ($uppercase) {
        $ln = mb_strtoupper($ln, 'UTF-8');
        $fn = mb_strtoupper($fn, 'UTF-8');
    }

    if ($ln === '' && $fn === '') {
        return '—';
    }
    if ($ln === '') {
        return trim($fn . ($m !== '' ? ' ' . $m : ''));
    }
    if ($fn === '') {
        return $ln;
    }
    return $ln . ', ' . $fn . ($m !== '' ? ' ' . $m : '');
}

/**
 * Convenience wrapper for SQL rows with optional column prefix (e.g. 'eval_').
 */
function format_user_row_name(array $row, $prefix = '', $uppercase = true)
{
    return format_person_name(
        $row[$prefix . 'last_name'] ?? '',
        $row[$prefix . 'first_name'] ?? '',
        $row[$prefix . 'middle_initial'] ?? '',
        $uppercase
    );
}

/**
 * Build 2-letter avatar initials (First + Last) safely from a user row or formatted name.
 */
function person_initials($first, $last)
{
    $f = mb_strtoupper(mb_substr(trim((string) $first), 0, 1, 'UTF-8'), 'UTF-8');
    $l = mb_strtoupper(mb_substr(trim((string) $last), 0, 1, 'UTF-8'), 'UTF-8');
    $out = $f . $l;
    return $out !== '' ? $out : 'U';
}

/**
 * Format co_authors column (JSON array of strings or newline text) into clean array.
 */
function parse_co_authors($raw)
{
    $raw = trim((string) ($raw ?? ''));
    if ($raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        return array_values(array_filter(array_map(fn($x) => trim((string) $x), $decoded)));
    }
    $lines = preg_split('/\r\n|\r|\n/', $raw);
    return array_values(array_filter(array_map('trim', $lines)));
}

// ===========================================================
// NOTIFICATIONS
// ===========================================================

function create_notification($conn, $user_id, $title, $message, $link = null)
{
    $stmt = mysqli_prepare($conn, "INSERT INTO notifications (user_id, title, message, link) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, 'isss', $user_id, $title, $message, $link);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function count_unread_notifications($conn, $user_id)
{
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND is_read = 0");
    mysqli_stmt_bind_param($stmt, 'i', $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    return (int) ($row['total'] ?? 0);
}

// ===========================================================
// AUDIT LOG
// ===========================================================

function log_audit($conn, $user_id, $action, $details = '')
{
    if (function_exists('rl_client_ip')) {
        $ip = rl_client_ip();
    } else {
        $rawIp = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $ip = filter_var($rawIp, FILTER_VALIDATE_IP) ? substr($rawIp, 0, 45) : 'unknown';
    }
    // Strip CR/LF/NUL control characters to prevent log injection (CWE-117)
    $safeAction  = substr(trim((string) preg_replace('/[\r\n\0\x01-\x1F\x7F]+/', ' ', (string) $action)), 0, 80);
    $safeDetails = substr(trim((string) preg_replace('/[\r\n\0]+/', ' ', (string) $details)), 0, 1000);
    $stmt = mysqli_prepare($conn, "INSERT INTO audit_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'isss', $user_id, $safeAction, $safeDetails, $ip);
        @mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

// ===========================================================
// PASSWORD POLICY, SESSION VERSIONING & RE-AUTH (v8.5)
// ===========================================================

/**
 * Centralized password policy validator enforced uniformly across
 * registration, profile password updates, and admin resets.
 * Enforces 8–72 bytes (bcrypt safe limit), mixed case + digit,
 * and rejects common/weak passwords (ASVS 5.0 §6.2.4).
 *
 * @return string[] List of validation error messages (empty when valid)
 */
function validate_strong_password(string $password): array
{
    $errors = [];
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if (strlen($password) > 72) {
        $errors[] = 'Password must be 72 characters or fewer.';
    }
    if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors[] = 'Password must include at least one uppercase letter, one lowercase letter, and one number.';
    }
    static $commonWeak = [
        'password', 'password1', 'password123', 'password1234', 'passw0rd',
        '12345678', '123456789', '1234567890', 'qwerty123', 'qwerty1234',
        'admin123', 'admin1234', 'admin@123', 'welcome1', 'welcome123',
        'letmein1', 'changeme1', 'iloveyou1', 'abcd1234', 'abc12345',
        'zppsu123', 'zppsu1234', 'zppsu2025', 'zppsu2026', 'zppsuipo1',
        'test1234', 'user1234', 'p@ssw0rd', 'p@ssword1',
    ];
    if (in_array(strtolower(trim($password)), $commonWeak, true)) {
        $errors[] = 'This password is too common. Please choose a more unique password.';
    }
    return $errors;
}

/**
 * Idempotently ensure `users.session_version` exists (v8.5).
 */
function ensure_session_version_column($conn): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    if (!$conn) {
        return false;
    }
    $res = @mysqli_query(
        $conn,
        "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'session_version'"
    );
    $has = $res && ((int) (mysqli_fetch_assoc($res)['c'] ?? 0) > 0);
    if (!$has) {
        $has = (bool) @mysqli_query($conn, "ALTER TABLE users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER quick_tour_seen");
    }
    $ready = $has;
    return $ready;
}

/**
 * Increment a user's `session_version` so all other active sessions
 * are immediately revoked on their next request (ASVS 5.0 §7.4.1).
 * Returns the new session version number.
 */
function bump_user_session_version($conn, int $userId): int
{
    if (!ensure_session_version_column($conn) || $userId <= 0) {
        return 1;
    }
    $upd = @mysqli_prepare($conn, "UPDATE users SET session_version = session_version + 1 WHERE user_id = ? LIMIT 1");
    if ($upd) {
        mysqli_stmt_bind_param($upd, 'i', $userId);
        @mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);
    }
    $sel = @mysqli_prepare($conn, "SELECT session_version FROM users WHERE user_id = ? LIMIT 1");
    if ($sel) {
        mysqli_stmt_bind_param($sel, 'i', $userId);
        mysqli_stmt_execute($sel);
        $ver = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($sel))['session_version'] ?? 1);
        mysqli_stmt_close($sel);
        return max(1, $ver);
    }
    return 1;
}

/**
 * Re-verify the currently authenticated user's password before
 * authorizing high-impact destructive operations.
 */
function verify_actor_password($conn, int $userId, string $plainPassword): bool
{
    if ($userId <= 0 || $plainPassword === '') {
        return false;
    }
    $stmt = mysqli_prepare($conn, "SELECT password_hash FROM users WHERE user_id = ? LIMIT 1");
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $hash = (string) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['password_hash'] ?? '');
    mysqli_stmt_close($stmt);
    return $hash !== '' && password_verify($plainPassword, $hash);
}

/**
 * Safely delete a file ONLY if its resolved realpath resides strictly
 * inside UPLOAD_DIR (and optional expected subfolder such as 'documents',
 * 'avatars', or 'announcements'). Prevents path traversal deletion (CWE-22).
 */
function safe_unlink_in_uploads(?string $relPath, string $expectedSubdir = ''): bool
{
    $rel = trim((string) ($relPath ?? ''));
    if ($rel === '' || str_contains($rel, "\0")) {
        return false;
    }
    $baseDir = UPLOAD_DIR . ($expectedSubdir !== '' ? (trim($expectedSubdir, '/\\') . '/') : '');
    $baseReal = realpath($baseDir);
    if (!$baseReal) {
        return false;
    }
    $candidate = realpath(__DIR__ . '/../' . ltrim($rel, '/\\'));
    if (!$candidate || !is_file($candidate)) {
        return false;
    }
    $prefix = rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with(strtolower($candidate), strtolower($prefix))) {
        return false;
    }
    return @unlink($candidate);
}

/**
 * Re-encode a validated raster image (JPG, PNG, WebP) through PHP GD to
 * strip EXIF/GPS metadata and neutralize any embedded polyglot payloads.
 * Returns true if cleanly saved to `$destPath`.
 */
function reencode_safe_image(string $srcPath, string $destPath, string $canonicalExt): bool
{
    if (!extension_loaded('gd')) {
        return @move_uploaded_file($srcPath, $destPath);
    }

    $img = match ($canonicalExt) {
        'jpg', 'jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($srcPath) : false,
        'png'         => function_exists('imagecreatefrompng')  ? @imagecreatefrompng($srcPath)  : false,
        'webp'        => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false,
        default       => false,
    };
    if (!$img) {
        return false;
    }

    $ok = false;
    if ($canonicalExt === 'png') {
        @imagealphablending($img, false);
        @imagesavealpha($img, true);
        $ok = @imagepng($img, $destPath, 6);
    } elseif ($canonicalExt === 'webp' && function_exists('imagewebp')) {
        @imagepalettetotruecolor($img);
        @imagealphablending($img, true);
        @imagesavealpha($img, true);
        $ok = @imagewebp($img, $destPath, 88);
    } else {
        $ok = @imagejpeg($img, $destPath, 88);
    }
    @imagedestroy($img);
    if ($ok) {
        @chmod($destPath, 0644);
    }
    return $ok;
}

// ===========================================================
// SYSTEM SETTINGS & PROFILE HELPERS
// ===========================================================

/**
 * Retrieve system upload configuration.
 * Application document uploads are strictly locked to PDF only (§4.3).
 */
function get_upload_config($conn)
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $maxMb = 10;
    if ($conn) {
        $settings = get_system_settings_map($conn);
        if (isset($settings['max_upload_mb']) && is_numeric($settings['max_upload_mb'])) {
            $maxMb = max(1, min(100, (int) $settings['max_upload_mb']));
        }
    }

    $config = ['max_mb' => $maxMb, 'allowed_types' => ['pdf', 'docx']];
    return $config;
}

/**
 * Load all system_settings key => value pairs (cached per request unless refreshed).
 */
function get_system_settings_map($conn, bool $refresh = false): array
{
    static $map = null;
    if ($map !== null && !$refresh) {
        return $map;
    }
    $map = [];
    if ($conn) {
        $res = @mysqli_query($conn, "SELECT setting_key, setting_value FROM system_settings");
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $map[$row['setting_key']] = $row['setting_value'];
            }
        }
    }
    return $map;
}

/**
 * Insert an application_status_history entry recording previous_status -> new_status,
 * responsible actor, remarks, and timestamp. Returns inserted history_id.
 */
function record_status_history($conn, int $applicationId, ?string $previousStatus, string $newStatus, string $remarks, ?int $changedBy): int
{
    ensure_email_schema($conn);
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO application_status_history (application_id, previous_status, status, remarks, changed_by)
         VALUES (?, ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param($stmt, 'isssi', $applicationId, $previousStatus, $newStatus, $remarks, $changedBy);
    mysqli_stmt_execute($stmt);
    $id = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    return $id;
}

/**
 * Idempotently ensure email/OTP tables & columns exist (portable across MariaDB & MySQL 8).
 */
function ensure_email_schema($conn): void
{
    static $done = false;
    if ($done || !$conn) {
        return;
    }

    // Fast single-query metadata check avoids 5 DDL round-trips on migrated databases
    $metaRes = @mysqli_query($conn, "
        SELECT
            (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'application_status_history' AND COLUMN_NAME = 'previous_status') AS has_prev,
            (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email_verified_at') AS has_evat,
            (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email_notifications') AS has_enotif,
            (SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_verifications') AS has_evtbl,
            (SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_logs') AS has_eltbl
    ");
    if ($metaRes && ($meta = mysqli_fetch_assoc($metaRes))) {
        if (
            (int) $meta['has_prev'] > 0
            && (int) $meta['has_evat'] > 0
            && (int) $meta['has_enotif'] > 0
            && (int) $meta['has_evtbl'] > 0
            && (int) $meta['has_eltbl'] > 0
        ) {
            $done = true;
            return;
        }
    }

    $chkPrev = @mysqli_query($conn, "SHOW COLUMNS FROM application_status_history LIKE 'previous_status'");
    if ($chkPrev && mysqli_num_rows($chkPrev) === 0) {
        @mysqli_query($conn, "ALTER TABLE application_status_history ADD COLUMN previous_status VARCHAR(30) DEFAULT NULL AFTER application_id");
    }

    $chkEvAt = @mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'email_verified_at'");
    if ($chkEvAt && mysqli_num_rows($chkEvAt) === 0) {
        @mysqli_query($conn, "ALTER TABLE users ADD COLUMN email_verified_at DATETIME DEFAULT NULL AFTER is_verified");
    }

    $chkNotif = @mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'email_notifications'");
    if ($chkNotif && mysqli_num_rows($chkNotif) === 0) {
        @mysqli_query($conn, "ALTER TABLE users ADD COLUMN email_notifications TINYINT(1) NOT NULL DEFAULT 1 AFTER email_verified_at");
    }

    @mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS email_verifications (
            verification_id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(150) NOT NULL,
            purpose VARCHAR(40) NOT NULL DEFAULT 'registration',
            code_hash VARCHAR(255) NOT NULL,
            verified_token_hash VARCHAR(64) DEFAULT NULL,
            attempts TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
            max_attempts TINYINT(3) UNSIGNED NOT NULL DEFAULT 5,
            resend_count TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
            ip_address VARCHAR(45) DEFAULT NULL,
            last_sent_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            verified_at DATETIME DEFAULT NULL,
            consumed_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (verification_id),
            KEY idx_ev_email_purpose (email, purpose, created_at),
            KEY idx_ev_ip_created (ip_address, created_at),
            KEY idx_ev_token (verified_token_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    @mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS email_logs (
            email_log_id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            event_key VARCHAR(120) DEFAULT NULL,
            event_type VARCHAR(60) NOT NULL,
            application_id INT(10) UNSIGNED DEFAULT NULL,
            recipient_user_id INT(10) UNSIGNED DEFAULT NULL,
            recipient_email VARCHAR(150) NOT NULL,
            recipient_role VARCHAR(50) DEFAULT NULL,
            subject VARCHAR(255) NOT NULL,
            status ENUM('sent','failed','skipped') NOT NULL DEFAULT 'sent',
            provider VARCHAR(40) NOT NULL DEFAULT 'smtp',
            message_id VARCHAR(255) DEFAULT NULL,
            error_summary VARCHAR(500) DEFAULT NULL,
            triggered_by INT(10) UNSIGNED DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (email_log_id),
            UNIQUE KEY uniq_el_sent_event (event_key, recipient_email),
            KEY idx_el_event_type (event_type, created_at),
            KEY idx_el_app (application_id),
            KEY idx_el_recipient (recipient_email),
            KEY idx_el_status (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $done = true;
}

/**
 * Update a user's standardized profile fields (enforcing UPPERCASE names + middle_initial).
 */
function update_user_profile($conn, $userId, $firstName, $lastName, $contactNumber, $recoveryEmail = '', $middleInitial = null)
{
    $parts = normalize_person_name_parts($lastName, $firstName, $middleInitial ?? '');
    $fn = $parts['first_name'];
    $ln = $parts['last_name'];
    $mi = $parts['middle_initial'];

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE users
         SET first_name = ?, middle_initial = ?, last_name = ?, contact_number = ?, recovery_email = ?
         WHERE user_id = ?"
    );
    mysqli_stmt_bind_param($stmt, 'sssssi', $fn, $mi, $ln, $contactNumber, $recoveryEmail, $userId);
    $res = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $res;
}

// ===========================================================
// FILE UPLOAD HELPERS (§4.3 — Strict PDF Enforcement)
// ===========================================================

/**
 * Validate an uploaded file against allowed extensions, size, MIME type,
 * and magic bytes (for PDF files: `%PDF-`).
 * Returns ['ok' => bool, 'error' => string|null, 'ext' => string]
 */
function validate_upload(array $file, array $allowed_ext = ['pdf'], $max_mb = 10)
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        $code = $file['error'] ?? -1;
        $errMsg = match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "File exceeds the {$max_mb}MB server upload limit.",
            UPLOAD_ERR_PARTIAL                        => 'File was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_FILE                        => 'No file was selected for upload.',
            default                                   => 'Upload failed. Please try again.',
        };
        return ['ok' => false, 'error' => $errMsg, 'ext' => ''];
    }

    if (empty($file['tmp_name']) || !is_file($file['tmp_name'])) {
        return ['ok' => false, 'error' => 'Uploaded temporary file could not be read.', 'ext' => ''];
    }
    if (PHP_SAPI !== 'cli' && !is_uploaded_file($file['tmp_name'])) {
        return ['ok' => false, 'error' => 'Invalid uploaded file submission.', 'ext' => ''];
    }

    $rawName = (string) ($file['name'] ?? '');
    if ($rawName === '' || str_contains($rawName, "\0") || strlen($rawName) > 255) {
        return ['ok' => false, 'error' => 'Invalid file name.', 'ext' => ''];
    }

    if (($file['size'] ?? 0) <= 0) {
        return ['ok' => false, 'error' => 'Uploaded file is empty.', 'ext' => ''];
    }

    if ($file['size'] > $max_mb * 1024 * 1024) {
        return ['ok' => false, 'error' => "File exceeds the {$max_mb}MB size limit.", 'ext' => ''];
    }

    $allowed_ext = array_map('strtolower', $allowed_ext);
    $ext = strtolower(pathinfo($rawName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_ext, true)) {
        if ($allowed_ext === ['pdf']) {
            return ['ok' => false, 'error' => 'Only PDF documents (.pdf) are accepted. Non-PDF files are blocked.', 'ext' => $ext];
        }
        if (count($allowed_ext) === 2 && in_array('pdf', $allowed_ext, true) && in_array('docx', $allowed_ext, true)) {
            return ['ok' => false, 'error' => 'Only PDF (.pdf) and Word (.docx) documents are accepted. Other file types are blocked.', 'ext' => $ext];
        }
        return ['ok' => false, 'error' => 'File type not allowed. Allowed: ' . strtoupper(implode(', ', $allowed_ext)), 'ext' => $ext];
    }

    // Strict PDF binary verification: %PDF- magic header + %%EOF marker + finfo MIME + polyglot/script scan
    if ($ext === 'pdf') {
        $fh = @fopen($file['tmp_name'], 'rb');
        $header = $fh ? fread($fh, 1024) : '';
        $tail   = '';
        if ($fh) {
            $fSize = (int) $file['size'];
            @fseek($fh, max(0, $fSize - 2048));
            $tail = (string) fread($fh, 2048);
            fclose($fh);
        }
        if ($header === false || !str_starts_with(ltrim($header, "\xEF\xBB\xBF\r\n\t "), '%PDF-')) {
            return ['ok' => false, 'error' => 'Invalid PDF file. The file header does not match a genuine PDF document.', 'ext' => $ext];
        }
        if (strpos($tail, '%%EOF') === false) {
            return ['ok' => false, 'error' => 'Invalid or truncated PDF document (missing EOF trailer).', 'ext' => $ext];
        }
        // Reject obvious HTML/PHP polyglots masquerading as PDFs
        if (preg_match('/(<\?php|<script\b|<!DOCTYPE\s+html|<html\b)/i', $header)) {
            return ['ok' => false, 'error' => 'Uploaded PDF failed security content inspection.', 'ext' => $ext];
        }
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = @finfo_file($finfo, $file['tmp_name']);
                @finfo_close($finfo);
                $validPdfMimes = ['application/pdf', 'application/x-pdf', 'application/acrobat'];
                if (!$mime || !in_array(strtolower((string) $mime), $validPdfMimes, true)) {
                    return ['ok' => false, 'error' => 'Only authentic PDF documents (.pdf) are allowed (detected: ' . ($mime ?: 'unknown') . ').', 'ext' => $ext];
                }
            }
        }
    }

    // Strict Word (.docx) OOXML binary/archive verification (PKZIP + Zip-bomb + macro + XXE checks)
    if ($ext === 'docx') {
        require_once __DIR__ . '/docx_to_pdf.php';
        $docxCheck = validate_docx_archive($file['tmp_name'], (int) ($max_mb * 1024 * 1024));
        if (!$docxCheck['ok']) {
            return ['ok' => false, 'error' => $docxCheck['error'], 'ext' => $ext];
        }
    }

    // Strict raster image verification when image extensions are allowed (no SVG/HTML polyglots)
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        $imgInfo = @getimagesize($file['tmp_name']);
        if (!is_array($imgInfo) || empty($imgInfo[0]) || empty($imgInfo[1])) {
            return ['ok' => false, 'error' => 'Uploaded file is not a valid raster image.', 'ext' => $ext];
        }
        $allowedImgMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        $infoMime = strtolower((string) ($imgInfo['mime'] ?? ''));
        if (!in_array($infoMime, $allowedImgMimes, true)) {
            return ['ok' => false, 'error' => 'Unsupported image format.', 'ext' => $ext];
        }
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = strtolower((string) @finfo_file($finfo, $file['tmp_name']));
                @finfo_close($finfo);
                if (!in_array($mime, $allowedImgMimes, true)) {
                    return ['ok' => false, 'error' => 'Uploaded file is not a valid image.', 'ext' => $ext];
                }
            }
        }
    }

    return ['ok' => true, 'error' => null, 'ext' => $ext];
}

/** Move an already-validated upload into UPLOAD_DIR with a random safe name. */
function store_upload(array $file, $ext, $subfolder = 'documents')
{
    $targetDir = UPLOAD_DIR . trim($subfolder, '/') . '/';
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
    $destination = $targetDir . $storedName;
    if (move_uploaded_file($file['tmp_name'], $destination)) {
        return [
            'stored_name' => $storedName,
            'file_path'   => 'uploads/' . trim($subfolder, '/') . '/' . $storedName,
        ];
    }
    return false;
}

/**
 * Store a validated applicant document as a verified PDF in UPLOAD_DIR.
 *  - .pdf  -> stored directly as PDF via store_upload().
 *  - .docx -> automatically converted to a genuine PDF via convert_docx_to_pdf()
 *             so Admin and Evaluators always inspect/download a standard PDF.
 *             The raw .docx is never persisted in uploads/.
 *
 * @return array{ok:bool,error:?string,file_name:string,stored_name:string,file_path:string,file_type:string,file_size:int,converted_from_docx:bool,engine:string}
 */
function store_document_as_pdf(array $file, string $ext, string $subfolder = 'documents'): array
{
    $ext = strtolower($ext);
    $origName = basename((string) ($file['name'] ?? 'document.pdf'));

    if ($ext === 'pdf') {
        $stored = store_upload($file, 'pdf', $subfolder);
        if (!$stored) {
            return [
                'ok' => false, 'error' => 'Failed to save uploaded PDF: ' . $origName,
                'file_name' => $origName, 'stored_name' => '', 'file_path' => '',
                'file_type' => 'pdf', 'file_size' => 0, 'converted_from_docx' => false, 'engine' => 'native',
            ];
        }
        return [
            'ok'                  => true,
            'error'               => null,
            'file_name'           => $origName,
            'stored_name'         => $stored['stored_name'],
            'file_path'           => $stored['file_path'],
            'file_type'           => 'pdf',
            'file_size'           => (int) ($file['size'] ?? 0),
            'converted_from_docx' => false,
            'engine'              => 'native',
        ];
    }

    if ($ext === 'docx') {
        require_once __DIR__ . '/docx_to_pdf.php';
        $targetDir = UPLOAD_DIR . trim($subfolder, '/') . '/';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        $storedName  = bin2hex(random_bytes(16)) . '.pdf';
        $destination = $targetDir . $storedName;

        $conv = convert_docx_to_pdf($file['tmp_name'], $destination, $origName);
        if (!$conv['ok'] || !is_file($destination)) {
            if (is_file($destination)) {
                @unlink($destination);
            }
            return [
                'ok' => false, 'error' => $conv['error'] ?: ('Failed to convert Word document to PDF: ' . $origName),
                'file_name' => $origName, 'stored_name' => '', 'file_path' => '',
                'file_type' => 'pdf', 'file_size' => 0, 'converted_from_docx' => false, 'engine' => (string) ($conv['engine'] ?? 'none'),
            ];
        }

        $baseName = trim((string) preg_replace('/\.docx$/i', '', $origName));
        if ($baseName === '' || $baseName === '.') {
            $baseName = 'document';
        }
        $pdfDisplayName = $baseName . '.pdf';

        return [
            'ok'                  => true,
            'error'               => null,
            'file_name'           => $pdfDisplayName,
            'stored_name'         => $storedName,
            'file_path'           => 'uploads/' . trim($subfolder, '/') . '/' . $storedName,
            'file_type'           => 'pdf',
            'file_size'           => (int) filesize($destination),
            'converted_from_docx' => true,
            'engine'              => (string) ($conv['engine'] ?? 'php'),
        ];
    }

    return [
        'ok' => false, 'error' => 'Unsupported document type for PDF storage.',
        'file_name' => $origName, 'stored_name' => '', 'file_path' => '',
        'file_type' => '', 'file_size' => 0, 'converted_from_docx' => false, 'engine' => 'none',
    ];
}

/** Return the RBAC-protected inline document streaming URL. */
function document_view_url($documentId, $download = false)
{
    $url = BASE_URL . 'includes/view_document.php?id=' . (int) $documentId;
    if ($download) {
        $url .= '&download=1';
    }
    return $url;
}

/** True if a document row is a standard PDF attachment. */
function is_pdf_document($fileTypeOrName)
{
    $val = strtolower(trim((string) $fileTypeOrName));
    if ($val === 'pdf' || $val === 'application/pdf') {
        return true;
    }
    return strtolower(pathinfo($val, PATHINFO_EXTENSION)) === 'pdf';
}

// ===========================================================
// DYNAMIC QUERY HELPER (for filterable list pages)
// ===========================================================

function bind_execute($stmt, $types, $params)
{
    if ($types !== '') {
        $refs = [];
        foreach ($params as $k => $v) {
            $refs[$k] = &$params[$k];
        }
        array_unshift($refs, $types);
        call_user_func_array([$stmt, 'bind_param'], $refs);
    }
    mysqli_stmt_execute($stmt);
    return mysqli_stmt_get_result($stmt);
}

/**
 * Load unified Office / College / Department dropdown options for filters.
 * Returns ['colleges' => [...], 'departments' => [...]]
 */
function load_unit_filter_options($conn)
{
    $colleges = [];
    $cRes = mysqli_query($conn, "SELECT college_id, college_code, college_name FROM colleges ORDER BY college_name ASC");
    while ($cRes && ($r = mysqli_fetch_assoc($cRes))) {
        $colleges[] = $r;
    }

    $departments = [];
    $dRes = mysqli_query(
        $conn,
        "SELECT d.department_id, d.department_code, d.department_name, c.college_code
         FROM departments d
         JOIN colleges c ON c.college_id = d.college_id
         ORDER BY d.department_name ASC"
    );
    while ($dRes && ($r = mysqli_fetch_assoc($dRes))) {
        $departments[] = $r;
    }

    return ['colleges' => $colleges, 'departments' => $departments];
}

/**
 * Append a unified college/department filter clause (`c:<id>` or `d:<id>` or legacy numeric dept id).
 */
function apply_unit_filter($unitParam, $alias, array &$where, &$types, array &$params)
{
    $unitParam = trim((string) $unitParam);
    if ($unitParam === '') {
        return;
    }
    if (str_starts_with($unitParam, 'c:')) {
        $cid = (int) substr($unitParam, 2);
        if ($cid > 0) {
            $where[] = "{$alias}.college_id = ?";
            $types  .= 'i';
            $params[] = $cid;
        }
    } elseif (str_starts_with($unitParam, 'd:')) {
        $did = (int) substr($unitParam, 2);
        if ($did > 0) {
            $where[] = "{$alias}.department_id = ?";
            $types  .= 'i';
            $params[] = $did;
        }
    } elseif (ctype_digit($unitParam) && (int) $unitParam > 0) {
        $did = (int) $unitParam;
        $where[] = "{$alias}.department_id = ?";
        $types  .= 'i';
        $params[] = $did;
    }
}

// ===========================================================
// DOCUMENT VERSIONING & CLEANUP
// ===========================================================

function next_document_version($conn, $applicationId, $fileName)
{
    $stmt = mysqli_prepare($conn, "SELECT MAX(version) AS v FROM documents WHERE application_id = ? AND file_name = ?");
    mysqli_stmt_bind_param($stmt, 'is', $applicationId, $fileName);
    mysqli_stmt_execute($stmt);
    $max = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['v'] ?? null;
    mysqli_stmt_close($stmt);
    return $max ? ((int) $max + 1) : 1;
}

function delete_application_files($conn, $applicationId)
{
    $stmt = mysqli_prepare($conn, "SELECT file_path FROM documents WHERE application_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $applicationId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        safe_unlink_in_uploads($row['file_path'] ?? '', 'documents');
    }
    mysqli_stmt_close($stmt);
}

function delete_applicant_files($conn, $applicantId)
{
    $stmt = mysqli_prepare($conn, "SELECT application_id FROM applications WHERE applicant_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $applicantId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $appIds = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $appIds[] = $row['application_id'];
    }
    mysqli_stmt_close($stmt);

    foreach ($appIds as $appId) {
        delete_application_files($conn, $appId);
    }
}

// ===========================================================
// FORMATTING & DISCLOSURE PARSING HELPERS
// ===========================================================

function format_date($datetime, $format = 'M d, Y h:i A')
{
    if (empty($datetime)) {
        return '—';
    }
    return date($format, strtotime($datetime));
}

function format_file_size($bytes)
{
    $b = (float) ($bytes ?? 0);
    if ($b <= 0) {
        return '0 KB';
    }
    if ($b >= 1048576) {
        return number_format($b / 1048576, 2) . ' MB';
    }
    return number_format($b / 1024, 1) . ' KB';
}

function status_badge_class($status)
{
    return match ($status) {
        'pending'      => 'badge-warning',
        'under_review' => 'badge-info',
        'evaluated'    => 'badge-primary',
        'returned'     => 'badge-orange',
        'approved'     => 'badge-success',
        'rejected'     => 'badge-danger',
        default        => 'badge-secondary',
    };
}

function status_label($status)
{
    return match ($status) {
        'pending'      => 'Pending Verification',
        'under_review' => 'Under Technical Review',
        'evaluated'    => 'Recommended for Approval',
        'returned'     => 'Needs Revision',
        'approved'     => 'Approved & Registered',
        'rejected'     => 'Disqualified / Rejected',
        default        => ucwords(str_replace('_', ' ', $status ?? '')),
    };
}

/**
 * Parse compiled `applications.description` text into structured label => value rows
 * for high-contrast tabular disclosure presentation (§4.4).
 *
 * Returns array of ['label' => string, 'value' => string]
 */
function parse_disclosure_sections($description)
{
    $raw = trim((string) ($description ?? ''));
    if ($raw === '') {
        return [];
    }

    $humanizeLabel = static function ($label) {
        $clean = trim(preg_replace('/^\d+\.\s*/', '', (string) $label));
        if ($clean === '') {
            return 'Technical Narrative';
        }
        // Convert ALL-CAPS labels into clean readable Title Case while preserving acronyms
        $lettersOnly = preg_replace('/[^A-Za-z]/', '', $clean);
        if ($lettersOnly !== '' && $lettersOnly === strtoupper($lettersOnly) && strlen($lettersOnly) > 4) {
            $minor = ['of', 'the', 'and', 'in', 'for', 'to', 'a', 'an', 'or', 'on', 'with', 'at', 'by'];
            $acronyms = ['IP', 'IPO', 'PDF', 'RA', 'ICT', 'IOT', 'PCB', 'DOI', 'API', '3D', 'DAU', 'ZPPSU', 'UI', 'UX', 'AI', 'ML', 'GPS', 'LED', 'USB', 'HTML', 'CSS', 'PHP', 'SQL'];
            $words = preg_split('/(\s+|\/|-)/', strtolower($clean), -1, PREG_SPLIT_DELIM_CAPTURE);
            $out = '';
            $first = true;
            foreach ($words as $w) {
                if (preg_match('/^(\s+|\/|-)$/', $w)) {
                    $out .= $w;
                    continue;
                }
                $upper = strtoupper(trim($w, '()'));
                if (in_array($upper, $acronyms, true)) {
                    $out .= str_ireplace($upper, $upper === 'IOT' ? 'IoT' : $upper, $w);
                } elseif (!$first && in_array($w, $minor, true)) {
                    $out .= $w;
                } else {
                    $out .= preg_replace_callback('/[a-z]/', static fn($mm) => strtoupper($mm[0]), $w, 1);
                }
                $first = false;
            }
            return $out;
        }
        return $clean;
    };

    $lines = preg_split('/\r\n|\r|\n/', $raw);
    $sections = [];
    $currentLabel = 'Abstract & Technical Overview';
    $buffer = [];

    $flush = function () use (&$sections, &$currentLabel, &$buffer, $humanizeLabel) {
        $text = trim(implode("\n", $buffer));
        if ($text !== '') {
            $sections[] = ['label' => $humanizeLabel($currentLabel), 'value' => $text];
        }
        $buffer = [];
    };

    foreach ($lines as $line) {
        $trimmed = trim($line);
        // Skip horizontal divider lines (----- or _____ )
        if (preg_match('/^[-_]{5,}$/', $trimmed)) {
            $flush();
            continue;
        }
        // Skip decorative === banner lines
        if (preg_match('/^={3,}.*={3,}$/', $trimmed)) {
            $flush();
            $title = trim($trimmed, "= \t");
            if ($title !== '' && stripos($title, 'TECHNICAL DISCLOSURE') === false) {
                $currentLabel = $title;
            }
            continue;
        }
        // Match "[Section Heading]"
        if (preg_match('/^\[([^\]]{2,80})\]$/', $trimmed, $m)) {
            $flush();
            $currentLabel = trim($m[1]);
            continue;
        }
        // Match numbered or uppercase heading: "1. TECHNICAL FIELD & DISCIPLINE: ..." or "LABEL: value"
        if (preg_match('/^(?:[-•]\s*|\d+\.\s*)?([A-Z][A-Za-z0-9 \/\(\)&,\-]{1,72}):\s*(.*)$/', $trimmed, $m)) {
            $possibleLabel = trim($m[1]);
            $possibleValue = trim($m[2]);
            // Avoid splitting URLs like "https:..." or inline prose sentences with many lowercase words
            $wordCount = count(preg_split('/\s+/', $possibleLabel));
            $isLikelyHeading = !in_array(strtolower($possibleLabel), ['http', 'https', 'mailto', 'note'], true)
                && ($wordCount <= 9)
                && ($possibleValue === '' || $possibleLabel === strtoupper($possibleLabel) || preg_match('/^\d+\.\s/', $trimmed) || $wordCount <= 5);
            if ($isLikelyHeading) {
                $flush();
                $currentLabel = $possibleLabel;
                if ($possibleValue !== '') {
                    $buffer[] = $possibleValue;
                }
                continue;
            }
        }
        $buffer[] = $line;
    }
    $flush();

    if (empty($sections)) {
        return [['label' => 'Technical Disclosure & Description', 'value' => $raw]];
    }
    return $sections;
}

/**
 * Ensures the 'Others' category exists in application_types and
 * custom_category / co_authors / form_data columns exist in applications.
 */
function ensure_application_schema($conn)
{
    static $ensured = false;
    if ($ensured || !$conn) {
        return;
    }

    // Fast single-query check skips DDL on already-migrated databases
    $metaRes = @mysqli_query($conn, "
        SELECT
            (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications' AND COLUMN_NAME IN ('custom_category','co_authors','form_data')) AS col_cnt,
            (SELECT COUNT(*) FROM application_types WHERE type_name = 'Others') AS has_others
    ");
    if ($metaRes && ($meta = mysqli_fetch_assoc($metaRes))) {
        if ((int) $meta['col_cnt'] === 3 && (int) $meta['has_others'] > 0) {
            $ensured = true;
            return;
        }
    }

    $checkCol = @mysqli_query($conn, "SHOW COLUMNS FROM applications LIKE 'custom_category'");
    if ($checkCol && mysqli_num_rows($checkCol) === 0) {
        @mysqli_query($conn, "ALTER TABLE applications ADD COLUMN custom_category VARCHAR(150) DEFAULT NULL AFTER type_id");
    }

    $checkCo = @mysqli_query($conn, "SHOW COLUMNS FROM applications LIKE 'co_authors'");
    if ($checkCo && mysqli_num_rows($checkCo) === 0) {
        @mysqli_query($conn, "ALTER TABLE applications ADD COLUMN co_authors TEXT DEFAULT NULL AFTER description");
    }

    $checkFd = @mysqli_query($conn, "SHOW COLUMNS FROM applications LIKE 'form_data'");
    if ($checkFd && mysqli_num_rows($checkFd) === 0) {
        @mysqli_query($conn, "ALTER TABLE applications ADD COLUMN form_data LONGTEXT DEFAULT NULL AFTER co_authors");
    }

    $checkType = @mysqli_query($conn, "SELECT type_id FROM application_types WHERE type_name = 'Others' LIMIT 1");
    if ($checkType && mysqli_num_rows($checkType) === 0) {
        @mysqli_query($conn, "INSERT INTO application_types (type_name, description, requirements, is_active) VALUES ('Others', 'Custom or emerging intellectual property category', 'Complete technical disclosure and supporting PDF documentation', 1)");
    }

    $ensured = true;
}

function get_application_category_label($row)
{
    if (is_string($row)) {
        return $row;
    }
    $typeName = $row['type_name'] ?? '';
    $customCat = trim((string) ($row['custom_category'] ?? ''));

    if ($typeName === 'Others') {
        return $customCat !== '' ? $customCat : 'Others';
    }
    return $typeName !== '' ? $typeName : ($customCat !== '' ? $customCat : 'Unspecified');
}

/**
 * Generate a structured, sequential yearly tracking code: YYYY-NNN (e.g. 2026-001, 2026-002).
 * Call inside a transaction when inserting to take full advantage of FOR UPDATE locking (§4.2).
 */
function generate_tracking_code($conn, $year = null)
{
    $yr = $year ? preg_replace('/[^0-9]/', '', (string) $year) : date('Y');
    $likePrefix = $yr . '-%';
    // LIKE prefix uses the UNIQUE B-tree index on tracking_code before REGEXP filtering
    $sql = "SELECT MAX(CAST(SUBSTRING_INDEX(tracking_code, '-', -1) AS UNSIGNED)) AS max_seq
            FROM applications
            WHERE tracking_code LIKE ?
              AND tracking_code REGEXP CONCAT('^', ?, '-[0-9]+$')
            FOR UPDATE";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ss', $likePrefix, $yr);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $nextSeq = (int) ($row['max_seq'] ?? 0) + 1;
    return sprintf('%s-%03d', $yr, $nextSeq);
}

/** Simple pagination math shared by every list page. */
function paginate($totalRows, $perPage = 10, $currentPage = 1)
{
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $currentPage = max(1, min($currentPage, $totalPages));
    $offset = ($currentPage - 1) * $perPage;
    return compact('totalPages', 'currentPage', 'offset', 'perPage');
}

/**
 * Render a data-aware SVG sparkline using the ZPPSU Green & Orange visual system.
 */
function render_kpi_sparkline($value, $color = 'primary', $history = null, $extraClass = 'kpi-sparkline')
{
    static $sparkCounter = 0;
    $sparkCounter++;

    $palette = [
        'primary' => ['stroke' => '#105430', 'grad' => '#105430'],
        'blue'    => ['stroke' => '#105430', 'grad' => '#105430'],
        'teal'    => ['stroke' => '#5A7668', 'grad' => '#5A7668'],
        'cyan'    => ['stroke' => '#5A7668', 'grad' => '#5A7668'],
        'purple'  => ['stroke' => '#5A7668', 'grad' => '#5A7668'],
        'green'   => ['stroke' => '#105430', 'grad' => '#105430'],
        'orange'  => ['stroke' => '#D9622B', 'grad' => '#D9622B'],
        'accent'  => ['stroke' => '#B84718', 'grad' => '#B84718'],
        'amber'   => ['stroke' => '#8A918C', 'grad' => '#8A918C'],
        'yellow'  => ['stroke' => '#8A918C', 'grad' => '#8A918C'],
        'warning' => ['stroke' => '#8A918C', 'grad' => '#8A918C'],
        'red'     => ['stroke' => '#9B5A53', 'grad' => '#9B5A53'],
        'danger'  => ['stroke' => '#9B5A53', 'grad' => '#9B5A53'],
        'gray'    => ['stroke' => '#8A918C', 'grad' => '#8A918C'],
    ];

    $scheme = $palette[$color] ?? $palette['primary'];
    $stroke = $scheme['stroke'];
    $gradCol = $scheme['grad'];
    $gradId = 'kpi_spk_' . preg_replace('/[^a-z0-9]/i', '', $color) . '_' . $sparkCounter;

    $num = (float) $value;

    if (is_array($history) && count($history) >= 2) {
        $maxVal = max($history);
        $minVal = min($history);
        if ($maxVal == 0 && $minVal == 0) {
            $num = 0;
        } else {
            $range = max(1, $maxVal - $minVal);
            $count = count($history);
            $points = [];
            foreach ($history as $idx => $v) {
                $x = round(($idx / ($count - 1)) * 100, 1);
                $y = round(30 - ((($v - $minVal) / $range) * 22), 1);
                $points[] = "$x,$y";
            }
            $linePath = 'M' . implode(' L', $points);
            $areaPath = $linePath . ' L100,36 L0,36 Z';

            return '<svg class="' . clean($extraClass) . '" viewBox="0 0 100 36" preserveAspectRatio="none" fill="none" aria-hidden="true">'
                . '<defs><linearGradient id="' . $gradId . '" x1="0" y1="0" x2="0" y2="1">'
                . '<stop offset="0%" stop-color="' . $gradCol . '" stop-opacity="0.10"/>'
                . '<stop offset="100%" stop-color="' . $gradCol . '" stop-opacity="0.0"/>'
                . '</linearGradient></defs>'
                . '<path d="' . $areaPath . '" fill="url(#' . $gradId . ')"/>'
                . '<path d="' . $linePath . '" stroke="' . $stroke . '" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'
                . '</svg>';
        }
    }

    if ($num <= 0) {
        return '<svg class="' . clean($extraClass) . '" viewBox="0 0 100 36" preserveAspectRatio="none" fill="none" aria-hidden="true">'
            . '<defs><linearGradient id="' . $gradId . '" x1="0" y1="0" x2="0" y2="1">'
            . '<stop offset="0%" stop-color="' . $gradCol . '" stop-opacity="0.06"/>'
            . '<stop offset="100%" stop-color="' . $gradCol . '" stop-opacity="0.0"/>'
            . '</linearGradient></defs>'
            . '<path d="M0,30 L100,30 L100,36 L0,36 Z" fill="url(#' . $gradId . ')"/>'
            . '<path d="M0,30 L100,30" stroke="' . $stroke . '" stroke-width="2" stroke-linecap="round" stroke-dasharray="3,3" opacity="0.55"/>'
            . '</svg>';
    }

    if ($num <= 3) {
        $linePath = 'M0,28 Q30,24 60,20 T100,16';
    } elseif ($num <= 10) {
        $linePath = 'M0,28 Q25,22 50,16 T100,10';
    } else {
        $linePath = 'M0,30 Q25,20 50,14 T100,6';
    }
    $areaPath = $linePath . ' L100,36 L0,36 Z';

    return '<svg class="' . clean($extraClass) . '" viewBox="0 0 100 36" preserveAspectRatio="none" fill="none" aria-hidden="true">'
        . '<defs><linearGradient id="' . $gradId . '" x1="0" y1="0" x2="0" y2="1">'
        . '<stop offset="0%" stop-color="' . $gradCol . '" stop-opacity="0.09"/>'
        . '<stop offset="100%" stop-color="' . $gradCol . '" stop-opacity="0.0"/>'
        . '</linearGradient></defs>'
        . '<path d="' . $areaPath . '" fill="url(#' . $gradId . ')"/>'
        . '<path d="' . $linePath . '" stroke="' . $stroke . '" stroke-width="1.8" stroke-linecap="round"/>'
        . '</svg>';
}

// ===========================================================
// CSV FORMULA INJECTION PROTECTION (v4.7)
// ===========================================================

/**
 * Neutralize spreadsheet formula triggers (=, +, -, @, TAB, CR)
 * so untrusted text cannot execute formulas when opened in Excel
 * or LibreOffice Calc.
 */
function csv_safe_cell($value): string
{
    $str = (string) ($value ?? '');
    if ($str === '') {
        return '';
    }
    if (preg_match('/^[\t\r]/', $str) || preg_match('/^[\x00-\x20]*[=+\-@]/', $str)) {
        return "'" . $str;
    }
    return $str;
}

/** Apply csv_safe_cell() across every cell in an exported CSV row. */
function csv_safe_row(array $row): array
{
    return array_map('csv_safe_cell', $row);
}

// ===========================================================
// USER PROFILE PICTURE (AVATAR) HELPERS (v5.0)
// ===========================================================

/**
 * Safely resolve a stored `users.avatar` relative path into a
 * cache-busted public URL, or null when unset / missing / invalid.
 */
function user_avatar_url(?string $avatarPath): ?string
{
    $rel = ltrim(str_replace('\\', '/', trim((string) ($avatarPath ?? ''))), '/');
    if ($rel === '' || !preg_match('#^uploads/avatars/[a-f0-9]{32}\.(jpg|jpeg|png|webp)$#i', $rel)) {
        return null;
    }
    $avatarRoot = realpath(UPLOAD_DIR . 'avatars');
    $abs        = realpath(__DIR__ . '/../' . $rel);
    if (!$avatarRoot || !$abs || !is_file($abs)) {
        return null;
    }
    if (!str_starts_with(strtolower($abs), strtolower($avatarRoot . DIRECTORY_SEPARATOR))) {
        return null;
    }
    $ver = @filemtime($abs) ?: time();
    return BASE_URL . $rel . '?v=' . $ver;
}

/**
 * Safely delete a previously stored avatar file inside uploads/avatars/.
 */
function delete_avatar_file(?string $avatarPath): void
{
    $rel = ltrim(str_replace('\\', '/', trim((string) ($avatarPath ?? ''))), '/');
    if ($rel === '' || !preg_match('#^uploads/avatars/[a-f0-9]{32}\.(jpg|jpeg|png|webp)$#i', $rel)) {
        return;
    }
    $avatarRoot = realpath(UPLOAD_DIR . 'avatars');
    $abs        = realpath(__DIR__ . '/../' . $rel);
    if ($avatarRoot && $abs && is_file($abs) && str_starts_with(strtolower($abs), strtolower($avatarRoot . DIRECTORY_SEPARATOR))) {
        @unlink($abs);
    }
}

/**
 * Render the inner content of a circular user avatar:
 * uploaded raster photo (with explicit width/height) or clean initials.
 */
function render_avatar_inner(?string $avatarPath, string $initials, int $size = 38, string $alt = ''): string
{
    $url = user_avatar_url($avatarPath);
    if ($url !== null) {
        return '<img src="' . clean($url) . '" alt="' . clean($alt) . '" class="avatar-photo-img" width="' . $size . '" height="' . $size . '" decoding="async">';
    }
    return clean($initials);
}

/**
 * Idempotently ensure `users.deleted_at`, `users.deleted_by`,
 * `users.archived_email`, and `users.archived_username` exist once per
 * request so soft-deleted accounts release their email/username for reuse
 * without breaking older DB dumps or historical foreign keys.
 */
function ensure_user_soft_delete_columns(mysqli $conn): bool
{
    static $checked = null;
    if ($checked !== null) {
        return $checked;
    }
    $res = @mysqli_query(
        $conn,
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
           AND COLUMN_NAME IN ('deleted_at','deleted_by','archived_email','archived_username')"
    );
    $found = [];
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $found[$row['COLUMN_NAME']] = true;
        }
    }
    if (isset($found['deleted_at'], $found['deleted_by'], $found['archived_email'], $found['archived_username'])) {
        $checked = true;
        return true;
    }
    @mysqli_query(
        $conn,
        "ALTER TABLE users
            ADD COLUMN IF NOT EXISTS deleted_at DATETIME DEFAULT NULL AFTER updated_at,
            ADD COLUMN IF NOT EXISTS deleted_by INT UNSIGNED DEFAULT NULL AFTER deleted_at,
            ADD COLUMN IF NOT EXISTS archived_email VARCHAR(150) DEFAULT NULL AFTER deleted_by,
            ADD COLUMN IF NOT EXISTS archived_username VARCHAR(50) DEFAULT NULL AFTER archived_email,
            ADD INDEX IF NOT EXISTS idx_users_deleted_at (deleted_at)"
    );
    $c1 = @mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'deleted_at'");
    $c2 = @mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'deleted_by'");
    $ok = (bool) ($c1 && mysqli_num_rows($c1) > 0 && $c2 && mysqli_num_rows($c2) > 0);
    $checked = $ok;
    return $checked;
}

/**
 * Return the human-readable email/username for active or soft-deleted user rows.
 */
function user_display_email(array $row): string
{
    if (!empty($row['deleted_at']) && !empty($row['archived_email'])) {
        return (string) $row['archived_email'];
    }
    return (string) ($row['email'] ?? '');
}

function user_display_username(array $row): string
{
    if (!empty($row['deleted_at']) && !empty($row['archived_username'])) {
        return (string) $row['archived_username'];
    }
    return (string) ($row['username'] ?? '');
}

/**
 * Idempotently ensure `users.avatar_prompt_seen` exists once per request
 * so older database dumps upgrade safely without runtime SQL errors.
 */
function ensure_avatar_onboarding_column(mysqli $conn): bool
{
    static $checked = null;
    if ($checked !== null) {
        return $checked;
    }
    $colRes = @mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'avatar_prompt_seen'");
    if ($colRes && mysqli_num_rows($colRes) > 0) {
        $checked = true;
        return true;
    }
    $added = (bool) @mysqli_query(
        $conn,
        "ALTER TABLE users ADD COLUMN IF NOT EXISTS avatar_prompt_seen TINYINT(1) NOT NULL DEFAULT 0 AFTER avatar"
    );
    if ($added) {
        @mysqli_query(
            $conn,
            "UPDATE users u SET u.avatar_prompt_seen = 1
             WHERE u.avatar_prompt_seen = 0
               AND ((u.avatar IS NOT NULL AND u.avatar <> '')
                    OR EXISTS (SELECT 1 FROM audit_logs al WHERE al.user_id = u.user_id AND al.action = 'login'))"
        );
    }
    $checked = $added;
    return $checked;
}

/**
 * Mark a user's one-time first-login avatar prompt as seen/dismissed.
 */
function mark_avatar_prompt_seen(mysqli $conn, int $userId): void
{
    if (ensure_avatar_onboarding_column($conn)) {
        $st = @mysqli_prepare($conn, "UPDATE users SET avatar_prompt_seen = 1 WHERE user_id = ? LIMIT 1");
        if ($st) {
            mysqli_stmt_bind_param($st, 'i', $userId);
            @mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
        }
    }
    $_SESSION['show_avatar_onboarding'] = false;
}

/**
 * Idempotently ensure `users.quick_tour_seen` exists once per request
 * so older database dumps upgrade safely without runtime SQL errors.
 */
function ensure_quick_tour_column(mysqli $conn): bool
{
    static $checked = null;
    if ($checked !== null) {
        return $checked;
    }
    $colRes = @mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'quick_tour_seen'");
    if ($colRes && mysqli_num_rows($colRes) > 0) {
        $checked = true;
        return true;
    }
    $added = (bool) @mysqli_query(
        $conn,
        "ALTER TABLE users ADD COLUMN IF NOT EXISTS quick_tour_seen TINYINT(1) NOT NULL DEFAULT 0 AFTER avatar_prompt_seen"
    );
    if ($added) {
        @mysqli_query(
            $conn,
            "UPDATE users u SET u.quick_tour_seen = 1
             WHERE u.quick_tour_seen = 0
               AND EXISTS (SELECT 1 FROM audit_logs al WHERE al.user_id = u.user_id AND al.action = 'login')"
        );
    }
    $checked = $added;
    return $checked;
}

/**
 * Determine whether the signed-in user should be offered the one-time
 * Quick Tour automatically (strictly first-time account login only).
 */
function should_show_quick_tour(mysqli $conn, int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }
    if (isset($_SESSION['show_quick_tour'])) {
        return (bool) $_SESSION['show_quick_tour'];
    }
    if (!ensure_quick_tour_column($conn)) {
        $_SESSION['show_quick_tour'] = false;
        return false;
    }
    $seen = 1;
    $loginCount = 2;
    $st = @mysqli_prepare(
        $conn,
        "SELECT u.quick_tour_seen,
                (SELECT COUNT(*) FROM audit_logs al WHERE al.user_id = u.user_id AND al.action = 'login') AS login_cnt
         FROM users u
         WHERE u.user_id = ?
         LIMIT 1"
    );
    if ($st) {
        mysqli_stmt_bind_param($st, 'i', $userId);
        mysqli_stmt_execute($st);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        $seen = (int) ($row['quick_tour_seen'] ?? 1);
        $loginCount = (int) ($row['login_cnt'] ?? 2);
        mysqli_stmt_close($st);
    }
    $_SESSION['show_quick_tour'] = ($seen === 0 && $loginCount <= 1);
    return $_SESSION['show_quick_tour'];
}

/**
 * Persist that the user completed or skipped the Quick Tour.
 */
function mark_quick_tour_seen(mysqli $conn, int $userId): void
{
    if ($userId > 0 && ensure_quick_tour_column($conn)) {
        $st = @mysqli_prepare($conn, "UPDATE users SET quick_tour_seen = 1 WHERE user_id = ? LIMIT 1");
        if ($st) {
            mysqli_stmt_bind_param($st, 'i', $userId);
            @mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
        }
    }
    $_SESSION['show_quick_tour'] = false;
}

/**
 * Validate, persist, and activate an uploaded user profile picture.
 * Shared by profile pages (`handle_profile_avatar_post`) and the
 * first-login onboarding endpoint (`includes/avatar_onboarding.php`).
 *
 * @return array{ok:bool,error?:string,rel_path?:string,avatar_url?:string}
 */
function process_avatar_file_upload(mysqli $conn, int $userId, ?array $file, string $roleLabel): array
{
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Please select an image file (JPG, PNG, or WebP) to upload.'];
    }

    $maxBytes = 2 * 1024 * 1024; // 2 MB
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errMsg = match ($file['error'] ?? -1) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Profile picture exceeds the 2 MB maximum file size.',
            UPLOAD_ERR_PARTIAL                        => 'Upload was interrupted. Please try again.',
            default                                   => 'Unable to upload profile picture. Please try again.',
        };
        return ['ok' => false, 'error' => $errMsg];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        return ['ok' => false, 'error' => 'The selected image file is empty.'];
    }
    if ($size > $maxBytes) {
        return ['ok' => false, 'error' => 'Profile picture must be 2 MB or smaller.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Invalid uploaded file submission.'];
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, or WebP images are allowed for profile pictures.'];
    }

    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    $detectedMime = '';
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detectedMime = strtolower((string) @finfo_file($finfo, $tmpPath));
            @finfo_close($finfo);
        }
    }
    $imgInfo = @getimagesize($tmpPath);
    if (!is_array($imgInfo) || empty($imgInfo[0]) || empty($imgInfo[1])) {
        return ['ok' => false, 'error' => 'The selected file is not a valid raster image.'];
    }
    $infoMime = strtolower((string) ($imgInfo['mime'] ?? ''));
    $mimeToCheck = $detectedMime !== '' ? $detectedMime : $infoMime;
    if (!isset($mimeMap[$mimeToCheck]) || ($infoMime !== '' && !isset($mimeMap[$infoMime]))) {
        return ['ok' => false, 'error' => 'Unsupported image content. Please upload a genuine JPG, PNG, or WebP photo.'];
    }
    if ((int) $imgInfo[0] < 32 || (int) $imgInfo[1] < 32) {
        return ['ok' => false, 'error' => 'Profile picture must be at least 32 × 32 pixels.'];
    }
    if ((int) $imgInfo[0] > 6000 || (int) $imgInfo[1] > 6000) {
        return ['ok' => false, 'error' => 'Profile picture dimensions must not exceed 6000 × 6000 pixels.'];
    }

    $oldAvatar = null;
    $curStmt = mysqli_prepare($conn, "SELECT avatar FROM users WHERE user_id = ? LIMIT 1");
    if ($curStmt) {
        mysqli_stmt_bind_param($curStmt, 'i', $userId);
        mysqli_stmt_execute($curStmt);
        $oldAvatar = mysqli_fetch_assoc(mysqli_stmt_get_result($curStmt))['avatar'] ?? null;
        mysqli_stmt_close($curStmt);
    }

    $canonicalExt = $mimeMap[$mimeToCheck];
    $targetDir = UPLOAD_DIR . 'avatars/';
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Server storage folder for profile pictures is unavailable.'];
    }

    $storedName = bin2hex(random_bytes(16)) . '.' . $canonicalExt;
    $destPath   = $targetDir . $storedName;
    $relPath    = 'uploads/avatars/' . $storedName;

    // Re-encode through GD to strip EXIF metadata & neutralize polyglot payloads
    if (!reencode_safe_image($tmpPath, $destPath, $canonicalExt)) {
        return ['ok' => false, 'error' => 'Could not safely process profile picture. Please upload a valid JPG, PNG, or WebP photo.'];
    }

    $hasSeenCol = ensure_avatar_onboarding_column($conn);
    $sql = $hasSeenCol
        ? "UPDATE users SET avatar = ?, avatar_prompt_seen = 1 WHERE user_id = ? LIMIT 1"
        : "UPDATE users SET avatar = ? WHERE user_id = ? LIMIT 1";
    $upd = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($upd, 'si', $relPath, $userId);
    $saved = mysqli_stmt_execute($upd);
    mysqli_stmt_close($upd);

    if (!$saved) {
        @unlink($destPath);
        return ['ok' => false, 'error' => 'Failed to save profile picture reference. Please try again.'];
    }

    delete_avatar_file($oldAvatar);
    $_SESSION['avatar'] = $relPath;
    $_SESSION['show_avatar_onboarding'] = false;

    log_audit($conn, $userId, 'update_avatar', "{$roleLabel} updated their profile picture");
    return [
        'ok'         => true,
        'rel_path'   => $relPath,
        'avatar_url' => user_avatar_url($relPath) ?: (BASE_URL . $relPath),
    ];
}

/**
 * Handle profile picture upload (`form=avatar_upload`) or removal
 * (`form=avatar_remove`) uniformly across Admin, Evaluator, & Applicant.
 *
 * Returns an array of validation error strings (redirects on success).
 *
 * @return string[]
 */
function handle_profile_avatar_post(mysqli $conn, int $userId, string $roleLabel, string $redirectPath): array
{
    $form = $_POST['form'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($form, ['avatar_upload', 'avatar_remove'], true)) {
        return [];
    }

    verify_csrf($_POST['csrf_token'] ?? '');

    if ($form === 'avatar_remove') {
        $oldAvatar = null;
        $curStmt = mysqli_prepare($conn, "SELECT avatar FROM users WHERE user_id = ? LIMIT 1");
        if ($curStmt) {
            mysqli_stmt_bind_param($curStmt, 'i', $userId);
            mysqli_stmt_execute($curStmt);
            $oldAvatar = mysqli_fetch_assoc(mysqli_stmt_get_result($curStmt))['avatar'] ?? null;
            mysqli_stmt_close($curStmt);
        }

        $upd = mysqli_prepare($conn, "UPDATE users SET avatar = NULL WHERE user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($upd, 'i', $userId);
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);

        delete_avatar_file($oldAvatar);
        $_SESSION['avatar'] = null;
        mark_avatar_prompt_seen($conn, $userId);

        log_audit($conn, $userId, 'remove_avatar', "{$roleLabel} removed their profile picture");
        set_flash('success', 'Profile picture removed.');
        redirect($redirectPath);
    }

    // Per-user sliding-window rate limit on profile picture uploads
    if (function_exists('rl_check')) {
        $avBucket = 'uid:' . $userId;
        $avCheck  = rl_check($conn, 'avatar_upload', $avBucket, 10, 600);
        if (!$avCheck['allowed']) {
            return ['Too many profile photo updates. Please wait ' . rl_format_wait($avCheck['retry_after']) . ' before trying again.'];
        }
        rl_record($conn, 'avatar_upload', $avBucket);
    }

    $res = process_avatar_file_upload($conn, $userId, $_FILES['avatar'] ?? null, $roleLabel);
    if (empty($res['ok'])) {
        return [(string) ($res['error'] ?? 'Unable to upload profile picture.')];
    }

    set_flash('success', 'Profile picture updated successfully.');
    redirect($redirectPath);
}

/**
 * Render an IPOPHL-style 4-stage chevron progress tracker for Admin & Evaluator dossier views.
 */
function render_ipophl_workflow_tracker(string $status): string
{
    $st = strtolower(trim($status));
    $stages = [
        ['1', 'Intake Screening', 'Staff formality check', ''],
        ['2', 'Technical Review', 'Evaluator examination', ''],
        ['3', 'Executive Sign-Off', 'IPO Director review', ''],
        ['4', 'Determination', 'Registry finalization', ''],
    ];

    if ($st === 'pending') {
        $stages[0][3] = 'is-active';
    } elseif ($st === 'returned') {
        $stages[0][3] = 'is-warn';
        $stages[0][2] = 'Returned for revision';
    } elseif ($st === 'under_review') {
        $stages[0][3] = 'is-done';
        $stages[1][3] = 'is-active';
    } elseif ($st === 'evaluated') {
        $stages[0][3] = 'is-done';
        $stages[1][3] = 'is-done';
        $stages[2][3] = 'is-active';
    } elseif ($st === 'approved') {
        $stages[0][3] = 'is-done';
        $stages[1][3] = 'is-done';
        $stages[2][3] = 'is-done';
        $stages[3][3] = 'is-done';
        $stages[3][2] = 'Approved & Registered';
    } elseif ($st === 'rejected') {
        $stages[0][3] = 'is-done';
        $stages[1][3] = 'is-done';
        $stages[2][3] = 'is-done';
        $stages[3][3] = 'is-danger';
        $stages[3][2] = 'Disqualified / Rejected';
    }

    $badgeHtml = '<span class="badge ' . status_badge_class($st) . '">' . clean(status_label($st)) . '</span>';
    $itemsHtml = '';
    foreach ($stages as [$num, $title, $sub, $cls]) {
        $itemsHtml .= '<li class="ipophl-chevron-step ' . $cls . '">'
            . '<span class="ipophl-chevron-num" aria-hidden="true">' . clean($num) . '</span>'
            . '<div class="ipophl-chevron-body">'
            . '<span class="ipophl-chevron-title">' . clean($title) . '</span>'
            . '<span class="ipophl-chevron-sub">' . clean($sub) . '</span>'
            . '</div>'
            . '</li>';
    }

    return '<section class="ipophl-chevron-card no-print" aria-label="Application workflow progress">'
        . '<div class="ipophl-chevron-head">'
        . '<h3>Application Progress Tracker</h3>'
        . $badgeHtml
        . '</div>'
        . '<ol class="ipophl-chevron-track">' . $itemsHtml . '</ol>'
        . '</section>';
}
