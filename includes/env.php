<?php
/**
 * includes/env.php
 * -----------------------------------------------------------------
 * Lightweight, zero-dependency .env loader for ZPPSU-IPO.
 * Precedence: real OS / web-server environment variables first,
 * then values parsed once from `<project_root>/.env`.
 * Never echoes or exposes secret values to frontend output.
 * -----------------------------------------------------------------
 */

if (!function_exists('load_env_file')) {
    function load_env_file(?string $customPath = null, bool $forceReload = false): array
    {
        static $cache = null;
        static $loadedPath = null;

        $path = $customPath ?? (__DIR__ . '/../.env');
        if (!$forceReload && $cache !== null && $loadedPath === $path) {
            return $cache;
        }

        $parsed = [];
        if (is_file($path) && is_readable($path)) {
            $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (is_array($lines)) {
                foreach ($lines as $rawLine) {
                    $line = trim($rawLine);
                    if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, ';')) {
                        continue;
                    }
                    if (str_starts_with($line, 'export ')) {
                        $line = trim(substr($line, 7));
                    }
                    $eqPos = strpos($line, '=');
                    if ($eqPos === false) {
                        continue;
                    }
                    $key = trim(substr($line, 0, $eqPos));
                    if ($key === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                        continue;
                    }
                    $val = trim(substr($line, $eqPos + 1));
                    if ($val !== '') {
                        $first = $val[0];
                        if (($first === '"' || $first === "'") && strlen($val) >= 2 && substr($val, -1) === $first) {
                            $val = substr($val, 1, -1);
                            if ($first === '"') {
                                $val = str_replace(['\\"', '\\n', '\\r', '\\\\'], ['"', "\n", "\r", '\\'], $val);
                            }
                        } else {
                            // Strip unquoted inline comment preceded by whitespace
                            $val = preg_replace('/\s+[#;].*$/', '', $val);
                            $val = trim((string) $val);
                        }
                    }
                    $parsed[$key] = $val;
                }
            }
        }

        $cache = $parsed;
        $loadedPath = $path;
        return $cache;
    }
}

if (!function_exists('env_get')) {
    /**
     * Read an environment value safely (OS env -> $_ENV -> $_SERVER -> .env file -> default).
     */
    function env_get(string $key, $default = null)
    {
        $sys = getenv($key);
        if ($sys !== false && $sys !== '') {
            return $sys;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '' && !str_starts_with($key, 'HTTP_')) {
            return $_SERVER[$key];
        }
        $fileVars = load_env_file();
        if (array_key_exists($key, $fileVars) && $fileVars[$key] !== '') {
            return $fileVars[$key];
        }
        return $default;
    }
}

if (!function_exists('env_bool')) {
    function env_bool(string $key, bool $default = false): bool
    {
        $raw = env_get($key, null);
        if ($raw === null) {
            return $default;
        }
        $norm = strtolower(trim((string) $raw));
        if (in_array($norm, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($norm, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }
        return $default;
    }
}

if (!function_exists('env_int')) {
    function env_int(string $key, int $default, int $min = 0, int $max = 1000000): int
    {
        $raw = env_get($key, null);
        if ($raw === null || !is_numeric($raw)) {
            return $default;
        }
        return max($min, min($max, (int) $raw));
    }
}

if (!function_exists('is_trusted_proxy_request')) {
    /**
     * True only when REMOTE_ADDR explicitly matches an IP listed in TRUSTED_PROXIES.
     * Prevents unauthenticated clients from spoofing X-Forwarded-* headers.
     */
    function is_trusted_proxy_request(): bool
    {
        $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remote === '' || !filter_var($remote, FILTER_VALIDATE_IP)) {
            return false;
        }
        $trustedRaw = trim((string) env_get('TRUSTED_PROXIES', ''));
        if ($trustedRaw === '') {
            return false;
        }
        $trusted = array_filter(array_map('trim', explode(',', $trustedRaw)));
        return in_array($remote, $trusted, true);
    }
}

if (!function_exists('app_absolute_url')) {
    /**
     * Build a full clickable http(s):// URL for email buttons & links.
     * Hardened against Host Header Injection (CWE-644):
     *  1. Prefers explicit APP_URL configured in .env.
     *  2. Never trusts raw HTTP_HOST unless matched against ALLOWED_HOSTS or local loopback.
     *  3. Honors X-Forwarded-Proto only behind configured TRUSTED_PROXIES.
     */
    function app_absolute_url(string $relativePath = ''): string
    {
        $configured = rtrim((string) env_get('APP_URL', ''), '/');
        if ($configured === '' || !preg_match('#^https?://[A-Za-z0-9.\-:\[\]]+(/[^\s<>"\']*)?$#', $configured)) {
            $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
                || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
                || (is_trusted_proxy_request() && strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https');
            $scheme = $isHttps ? 'https' : 'http';

            // Validate host strictly against SERVER_NAME or ALLOWED_HOSTS (never blind HTTP_HOST)
            $serverHost = strtolower(trim((string) ($_SERVER['SERVER_NAME'] ?? 'localhost')));
            $port       = (int) ($_SERVER['SERVER_PORT'] ?? ($isHttps ? 443 : 80));
            $allowedRaw = trim((string) env_get('ALLOWED_HOSTS', ''));
            $allowed    = array_values(array_filter(array_map(
                static fn($h) => strtolower(trim($h)),
                explode(',', $allowedRaw)
            )));

            $candidateHost = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
            $candidateBare = preg_replace('/:\d+$/', '', $candidateHost);
            $safeHost = 'localhost';

            if ($candidateHost !== '' && preg_match('/^[a-z0-9.\-]+(:\d{1,5})?$/', $candidateHost)) {
                if (!empty($allowed) && (in_array($candidateHost, $allowed, true) || in_array($candidateBare, $allowed, true))) {
                    $safeHost = $candidateHost;
                } elseif (in_array($candidateBare, ['localhost', '127.0.0.1'], true)) {
                    $safeHost = $candidateHost;
                } elseif ($serverHost !== '' && preg_match('/^[a-z0-9.\-]+$/', $serverHost) && $candidateBare === $serverHost) {
                    $safeHost = $candidateHost;
                }
            }
            if ($safeHost === 'localhost' && $serverHost !== '' && preg_match('/^[a-z0-9.\-]+$/', $serverHost)) {
                $defaultPort = $isHttps ? 443 : 80;
                $safeHost = ($port > 0 && $port !== $defaultPort) ? ($serverHost . ':' . $port) : $serverHost;
            }

            $base = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '/zppsu_ipo';
            $configured = $scheme . '://' . $safeHost . $base;
        }
        $cleanRel = ltrim($relativePath, '/');
        return $cleanRel === '' ? $configured . '/' : $configured . '/' . $cleanRel;
    }
}
