<?php
/**
 * includes/avatar_onboarding.php
 * -----------------------------------------------------------------
 * Authenticated, CSRF-protected endpoint for the one-time first-login
 * profile photo onboarding modal (`action=upload` or `action=skip`).
 *
 * Responds with JSON when requested via fetch()/XHR, or gracefully
 * redirects back to the user's role home for non-JS form submits.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/rate_limiter.php';

$wantsJson = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
    || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
    || (($_POST['ajax'] ?? '') === '1');

function onboard_reply(bool $wantsJson, array $payload, int $status = 200, string $fallbackRoute = ''): void
{
    if ($wantsJson) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        header('X-Content-Type-Options: nosniff');
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!empty($payload['message'])) {
        set_flash(!empty($payload['ok']) ? 'success' : 'error', (string) $payload['message']);
    }
    $target = $fallbackRoute !== '' ? $fallbackRoute : role_home($_SESSION['role_name'] ?? '');
    redirect($target);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    onboard_reply($wantsJson, ['ok' => false, 'message' => 'Method not allowed.'], 405);
}

if (!is_logged_in()) {
    onboard_reply($wantsJson, ['ok' => false, 'code' => 'unauthenticated', 'message' => 'Please sign in to continue.'], 401, 'login.php');
}

// Enforce live session checks (active, verified, idle timeout, not deleted)
require_login();

$token = (string) ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if ($token === '' || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    onboard_reply($wantsJson, ['ok' => false, 'code' => 'csrf_failed', 'message' => 'Session expired. Please refresh the page and try again.'], 403);
}

$uid    = (int) $_SESSION['user_id'];
$role   = normalize_role_name($_SESSION['role_name'] ?? '');
$action = sanitize_input($_POST['action'] ?? '');

if ($action === 'skip') {
    mark_avatar_prompt_seen($conn, $uid);
    onboard_reply($wantsJson, [
        'ok'      => true,
        'skipped' => true,
        'message' => '',
    ], 200);
}

if ($action === 'upload') {
    $avBucket = 'uid:' . $uid;
    $avCheck  = rl_check($conn, 'avatar_upload', $avBucket, 10, 600);
    if (!$avCheck['allowed']) {
        header('Retry-After: ' . $avCheck['retry_after']);
        onboard_reply($wantsJson, [
            'ok'      => false,
            'code'    => 'rate_limited',
            'message' => 'Too many profile photo uploads. Please wait ' . rl_format_wait($avCheck['retry_after']) . '.',
        ], 429);
    }
    rl_record($conn, 'avatar_upload', $avBucket);

    $res = process_avatar_file_upload($conn, $uid, $_FILES['avatar'] ?? null, $role ?: 'User');
    if (empty($res['ok'])) {
        onboard_reply($wantsJson, [
            'ok'      => false,
            'code'    => 'validation_error',
            'message' => (string) ($res['error'] ?? 'Unable to upload profile picture.'),
        ], 422);
    }

    onboard_reply($wantsJson, [
        'ok'         => true,
        'avatar_url' => (string) ($res['avatar_url'] ?? ''),
        'message'    => 'Profile picture saved successfully.',
    ], 200);
}

onboard_reply($wantsJson, ['ok' => false, 'message' => 'Invalid action.'], 400);
