<?php
/**
 * includes/rate_limiter.php
 * -----------------------------------------------------------------
 * Reusable database-backed sliding-window rate limiter (v4.7).
 * Uses MariaDB/MySQL server clock (`NOW()` / `TIMESTAMPDIFF`) so
 * windows are immune to PHP/MySQL timezone drift.
 *
 * Buckets store SHA-256 hashes of sensitive identifiers (usernames/
 * emails) rather than raw mistyped user input or credentials.
 * -----------------------------------------------------------------
 */

require_once __DIR__ . '/env.php';

/**
 * Idempotently ensure the `rate_limits` table exists once per request.
 */
function rl_ensure_schema(mysqli $conn): bool
{
    static $ready = false;
    if ($ready) {
        return true;
    }

    $sql = "
        CREATE TABLE IF NOT EXISTS rate_limits (
            rate_limit_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            action        VARCHAR(40) NOT NULL,
            bucket_key    VARCHAR(120) NOT NULL,
            ip_address    VARCHAR(45) DEFAULT NULL,
            created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (rate_limit_id),
            KEY idx_rl_lookup (action, bucket_key, created_at),
            KEY idx_rl_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    $ok = (bool) @mysqli_query($conn, $sql);
    if ($ok) {
        $ready = true;
    }
    return $ok;
}

/**
 * Resolve the client IP address safely.
 * Only honors `X-Forwarded-For` when `REMOTE_ADDR` explicitly appears
 * in the comma-separated `TRUSTED_PROXIES` env setting (prevents spoofing).
 */
function rl_client_ip(): string
{
    $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remote === '' || !filter_var($remote, FILTER_VALIDATE_IP)) {
        return '0.0.0.0';
    }

    $trustedRaw = trim((string) env_get('TRUSTED_PROXIES', ''));
    if ($trustedRaw !== '' && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $trusted = array_filter(array_map('trim', explode(',', $trustedRaw)));
        if (in_array($remote, $trusted, true)) {
            $forwarded = array_map('trim', explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']));
            foreach ($forwarded as $candidate) {
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return substr($candidate, 0, 45);
                }
            }
        }
    }

    return substr($remote, 0, 45);
}

/**
 * Hash an arbitrary bucket value (e.g., lowercased username/email)
 * so raw identifiers are never persisted in `rate_limits`.
 */
function rl_hash_key(string $prefix, string $raw): string
{
    $norm = strtolower(trim($raw));
    return $prefix . ':' . hash('sha256', $norm);
}

/**
 * Inspect sliding-window usage for (`$action`, `$bucketKey`) without
 * recording a new attempt.
 *
 * @return array{allowed:bool,count:int,remaining:int,retry_after:int}
 */
function rl_check(mysqli $conn, string $action, string $bucketKey, int $maxAttempts, int $windowSeconds): array
{
    $maxAttempts   = max(1, $maxAttempts);
    $windowSeconds = max(1, $windowSeconds);

    if (!rl_ensure_schema($conn)) {
        error_log('[ZPPSU-IPO SECURITY] Rate limiter schema unavailable for action=' . $action);
        return ['allowed' => true, 'count' => 0, 'remaining' => $maxAttempts, 'retry_after' => 0];
    }

    $stmt = @mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS cnt,
                MIN(created_at) AS oldest_at,
                TIMESTAMPDIFF(SECOND, MIN(created_at), NOW()) AS oldest_age
         FROM rate_limits
         WHERE action = ?
           AND bucket_key = ?
           AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)"
    );
    if (!$stmt) {
        error_log('[ZPPSU-IPO SECURITY] Rate limiter query prepare failed for action=' . $action);
        return ['allowed' => true, 'count' => 0, 'remaining' => $maxAttempts, 'retry_after' => 0];
    }

    mysqli_stmt_bind_param($stmt, 'ssi', $action, $bucketKey, $windowSeconds);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $count = (int) ($row['cnt'] ?? 0);
    $remaining = max(0, $maxAttempts - $count);
    $allowed = ($count < $maxAttempts);
    $retryAfter = 0;

    if (!$allowed) {
        $oldestAge = (int) ($row['oldest_age'] ?? 0);
        $retryAfter = max(1, $windowSeconds - max(0, $oldestAge));
    }

    return [
        'allowed'     => $allowed,
        'count'       => $count,
        'remaining'   => $remaining,
        'retry_after' => $retryAfter,
    ];
}

/**
 * Record an attempt in (`$action`, `$bucketKey`) and probabilistically
 * prune expired entries older than 24 hours.
 */
function rl_record(mysqli $conn, string $action, string $bucketKey, ?string $ipAddress = null): void
{
    if (!rl_ensure_schema($conn)) {
        return;
    }

    $ip = substr(trim($ipAddress ?? rl_client_ip()), 0, 45);
    $stmt = @mysqli_prepare(
        $conn,
        "INSERT INTO rate_limits (action, bucket_key, ip_address, created_at)
         VALUES (?, ?, ?, NOW())"
    );
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'sss', $action, $bucketKey, $ip);
        @mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    // Lightweight amortized cleanup (keeps table small without cron)
    try {
        if (random_int(1, 50) === 1) {
            @mysqli_query($conn, "DELETE FROM rate_limits WHERE created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR) LIMIT 500");
        }
    } catch (Throwable $e) {
        // Ignore non-critical cleanup failure
    }
}

/**
 * Clear recorded attempts for (`$action`, `$bucketKey`), e.g. after
 * a successful authentication.
 */
function rl_clear(mysqli $conn, string $action, string $bucketKey): void
{
    if (!rl_ensure_schema($conn)) {
        return;
    }

    $stmt = @mysqli_prepare($conn, "DELETE FROM rate_limits WHERE action = ? AND bucket_key = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ss', $action, $bucketKey);
        @mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

/**
 * Format retry delay seconds into concise human-readable text.
 */
function rl_format_wait(int $seconds): string
{
    $seconds = max(1, $seconds);
    if ($seconds < 60) {
        return $seconds . ' ' . ($seconds === 1 ? 'second' : 'seconds');
    }
    $mins = (int) ceil($seconds / 60);
    return $mins . ' ' . ($mins === 1 ? 'minute' : 'minutes');
}
