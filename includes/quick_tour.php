<?php
/**
 * includes/quick_tour.php
 * -----------------------------------------------------------------
 * Authenticated, CSRF-protected JSON endpoint for Quick Tour state
 * persistence (`action=complete`, `action=skip`, or `action=reset`),
 * tied strictly to the signed-in user's account (`users.quick_tour_seen`).
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function qt_reply(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    qt_reply(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

if (!is_logged_in()) {
    qt_reply(['ok' => false, 'code' => 'unauthenticated', 'message' => 'Please sign in to continue.'], 401);
}

require_login();

$token = (string) ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if ($token === '' || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    qt_reply(['ok' => false, 'code' => 'csrf_failed', 'message' => 'Session expired. Please refresh and try again.'], 403);
}

$uid    = (int) $_SESSION['user_id'];
$action = sanitize_input($_POST['action'] ?? '');

if ($action === 'complete' || $action === 'skip') {
    mark_quick_tour_seen($conn, $uid);
    qt_reply([
        'ok'     => true,
        'status' => $action === 'complete' ? 'completed' : 'skipped',
        'seen'   => true,
    ], 200);
}

if ($action === 'reset') {
    if (ensure_quick_tour_column($conn)) {
        $st = @mysqli_prepare($conn, "UPDATE users SET quick_tour_seen = 0 WHERE user_id = ? LIMIT 1");
        if ($st) {
            mysqli_stmt_bind_param($st, 'i', $uid);
            @mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
        }
    }
    $_SESSION['show_quick_tour'] = true;
    qt_reply([
        'ok'     => true,
        'status' => 'reset',
        'seen'   => false,
    ], 200);
}

qt_reply(['ok' => false, 'message' => 'Invalid action.'], 400);
