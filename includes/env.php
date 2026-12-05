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

if (!function_exists('app_absolute_url')) {
    /**
     * Build a full clickable http(s):// URL for email buttons & links.
     */
    function app_absolute_url(string $relativePath = ''): string
    {
        $configured = rtrim((string) env_get('APP_URL', ''), '/');
        if ($configured === '') {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
                || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
            $scheme = $isHttps ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $base = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '/ZPPSU_IPO';
            $configured = $scheme . '://' . $host . $base;
        }
        $cleanRel = ltrim($relativePath, '/');
        return $cleanRel === '' ? $configured . '/' : $configured . '/' . $cleanRel;
    }
}
