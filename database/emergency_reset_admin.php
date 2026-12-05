<?php
/**
 * database/emergency_reset_admin.php
 * -----------------------------------------------------------------
 * CLI-ONLY Emergency Password Recovery Utility (v4.7).
 * HTTP / web browser access is unconditionally rejected with 403
 * Forbidden (in addition to database/.htaccess blocking /database/).
 *
 * Usage (from project root):
 *   php database/emergency_reset_admin.php <username> <new_password>
 *
 * Delete this file on production servers when not needed.
 * -----------------------------------------------------------------
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    exit("403 Forbidden: This recovery utility can only be run from the server command line (CLI).\n");
}

require_once __DIR__ . '/../database.php';

$username    = isset($argv[1]) ? trim((string) $argv[1]) : '';
$newPassword = isset($argv[2]) ? (string) $argv[2] : '';

if ($username === '' || $newPassword === '') {
    fwrite(STDERR, "Usage: php database/emergency_reset_admin.php <username> <new_password>\n");
    fwrite(STDERR, "Note:  <new_password> must be at least 8 characters long.\n");
    exit(1);
}

if (strlen($newPassword) < 8) {
    fwrite(STDERR, "Error: New password must be at least 8 characters.\n");
    exit(1);
}

$stmt = mysqli_prepare($conn, "SELECT user_id, username FROM users WHERE username = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 's', $username);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$user) {
    fwrite(STDERR, "Error: No account found with username \"{$username}\".\n");
    exit(1);
}

$uid  = (int) $user['user_id'];
$hash = password_hash($newPassword, PASSWORD_DEFAULT);

$upd = mysqli_prepare($conn, "UPDATE users SET password_hash = ?, status = 'active' WHERE user_id = ? LIMIT 1");
mysqli_stmt_bind_param($upd, 'si', $hash, $uid);
$ok = mysqli_stmt_execute($upd);
mysqli_stmt_close($upd);

if (!$ok) {
    fwrite(STDERR, "Error: Failed to update password.\n");
    exit(1);
}

// Clear any failed-login lockout bucket for this account if rate_limits table exists
$keyHash = 'acct:' . hash('sha256', strtolower($username));
$clr = @mysqli_prepare($conn, "DELETE FROM rate_limits WHERE action = 'login_acct' AND bucket_key = ?");
if ($clr) {
    mysqli_stmt_bind_param($clr, 's', $keyHash);
    @mysqli_stmt_execute($clr);
    mysqli_stmt_close($clr);
}

// Record recovery event in audit trail
$aud = @mysqli_prepare($conn, "INSERT INTO audit_logs (user_id, action, details, ip_address) VALUES (?, 'cli_password_reset', ?, 'cli-local')");
if ($aud) {
    $detail = 'Emergency CLI password reset performed for username ' . $user['username'];
    mysqli_stmt_bind_param($aud, 'is', $uid, $detail);
    @mysqli_stmt_execute($aud);
    mysqli_stmt_close($aud);
}

fwrite(STDOUT, "Success: Password reset for \"{$user['username']}\" (user_id={$uid}). Account set to active.\n");
fwrite(STDOUT, "Reminder: Remove or archive database/emergency_reset_admin.php on production hosts.\n");
exit(0);
