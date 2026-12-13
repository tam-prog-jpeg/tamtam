<?php
/**
 * includes/view_document.php
 * -----------------------------------------------------------------
 * Authenticated, RBAC-protected inline PDF streaming endpoint (§4.3).
 * Streams application documents inline inside the Gmail-style PDF
 * preview modal without forcing local downloads unless `?download=1`.
 *
 * Access policy:
 *  - Staff / Administrator : all documents
 *  - Technical Evaluator   : only documents for assigned applications
 *  - Applicant             : only documents belonging to their own filings
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/rate_limiter.php';

require_login();

// Generous anti-scraping sliding-window rate limit (120 document views per 5 minutes per user)
$vdBucket = 'uid:' . (int) ($_SESSION['user_id'] ?? 0);
$vdCheck  = rl_check($conn, 'view_document', $vdBucket, env_int('DOC_VIEW_MAX_PER_5M', 120, 20, 600), 300);
if (!$vdCheck['allowed']) {
    http_response_code(429);
    header('Retry-After: ' . $vdCheck['retry_after']);
    header('Content-Type: text/plain; charset=UTF-8');
    die('Too many document requests. Please wait ' . rl_format_wait($vdCheck['retry_after']) . '.');
}
rl_record($conn, 'view_document', $vdBucket);

$docId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$forceDownload = !empty($_GET['download']);

if ($docId <= 0) {
    http_response_code(400);
    die('Invalid document reference.');
}

$sql = "SELECT d.document_id, d.application_id, d.file_name, d.file_path, d.file_type,
               a.assigned_evaluator_id, ap.user_id AS applicant_user_id
        FROM documents d
        JOIN applications a ON a.application_id = d.application_id
        JOIN applicants ap  ON ap.applicant_id = a.applicant_id
        WHERE d.document_id = ?
        LIMIT 1";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $docId);
mysqli_stmt_execute($stmt);
$doc = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$doc) {
    http_response_code(404);
    die('Document not found.');
}

$role = normalize_role_name($_SESSION['role_name'] ?? '');
$uid  = (int) ($_SESSION['user_id'] ?? 0);

$authorized = match ($role) {
    ROLE_ADMIN     => true,
    ROLE_EVALUATOR => ((int) ($doc['assigned_evaluator_id'] ?? 0) === $uid),
    ROLE_APPLICANT => ((int) ($doc['applicant_user_id'] ?? 0) === $uid),
    default        => false,
};

if (!$authorized) {
    log_audit($conn, $uid ?: null, 'access_denied', "403 Forbidden: role \"{$role}\" attempted to access document #{$docId} (application #{$doc['application_id']})");
    http_response_code(403);
    die('You are not authorized to access this document.');
}

// Copyright protection: Technical Evaluators may inspect inline only and cannot download files
if ($role === ROLE_EVALUATOR && $forceDownload) {
    log_audit($conn, $uid ?: null, 'download_blocked', "Blocked download attempt by Technical Evaluator on document #{$docId} (copyright protection)");
    http_response_code(403);
    die('Document downloads are disabled for Technical Evaluators to protect applicant copyright.');
}

$uploadRoot = realpath(UPLOAD_DIR);
$candidate  = realpath(__DIR__ . '/../' . ltrim((string) $doc['file_path'], '/\\'));

if (!$uploadRoot || !$candidate || !str_starts_with(strtolower($candidate), strtolower($uploadRoot . DIRECTORY_SEPARATOR)) || !is_file($candidate)) {
    http_response_code(404);
    die('Physical document file is missing on the server.');
}

$ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
$streamPath = $candidate;
$tempConvertedPdf = null;

// On-the-fly PDF conversion fallback for any legacy .docx files viewed by Admin or Evaluator
if ($ext === 'docx' && in_array($role, [ROLE_ADMIN, ROLE_EVALUATOR], true)) {
    require_once __DIR__ . '/docx_to_pdf.php';
    $tmpPdf = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'zppsu_doc_' . $docId . '_' . bin2hex(random_bytes(6)) . '.pdf';
    $conv = convert_docx_to_pdf($candidate, $tmpPdf, (string) $doc['file_name']);
    if (!empty($conv['ok']) && is_file($tmpPdf)) {
        $streamPath       = $tmpPdf;
        $tempConvertedPdf = $tmpPdf;
        $ext              = 'pdf';
    }
}

$mimeMap = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
    'gif'  => 'image/gif',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'doc'  => 'application/msword',
];
$mime = $mimeMap[$ext] ?? 'application/octet-stream';

// Sanitize filename for Content-Disposition header
$rawDisplayName = basename((string) $doc['file_name']);
if ($tempConvertedPdf !== null) {
    $rawDisplayName = preg_replace('/\.docx$/i', '', $rawDisplayName) . '.pdf';
}
$safeName = preg_replace('/[^\w\s\.\-\(\)]/u', '_', $rawDisplayName);
if ($safeName === '' || $safeName === '.') {
    $safeName = 'document_' . $docId . '.' . $ext;
}

$canInline = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif'], true);
$disposition = ($forceDownload || !$canInline) ? 'attachment' : 'inline';

$size = filesize($streamPath);

// Clear any accidental output buffers before streaming binary bytes
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: ' . $mime);
header('Content-Disposition: ' . $disposition . '; filename="' . addslashes($safeName) . '"; filename*=UTF-8\'\'' . rawurlencode($safeName));
header('Content-Length: ' . $size);
header("Content-Security-Policy: default-src 'none'; object-src 'self'; frame-ancestors 'self';");
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('Accept-Ranges: bytes');

try {
    readfile($streamPath);
} finally {
    if ($tempConvertedPdf !== null && is_file($tempConvertedPdf)) {
        @unlink($tempConvertedPdf);
    }
}
exit;
