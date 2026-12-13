<?php
/**
 * includes/public_head.php
 * -----------------------------------------------------------------
 * Shared HTML <head> opener for all public-facing institutional
 * pages (index.php, about.php, services.php, announcements.php,
 * announcement.php).
 * Typography: Official government-standard pairing —
 *   - Merriweather (formal institutional headings & editorial titles)
 *   - Public Sans  (USWDS neutral government sans-serif UI & body)
 *   - IBM Plex Mono (tabular tracking codes, dates & statutory refs)
 * -----------------------------------------------------------------
 */
if (function_exists('send_security_headers')) {
    send_security_headers();
} elseif (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
}
$docTitle = isset($publicPageTitle) && $publicPageTitle !== ''
    ? $publicPageTitle . ' — ZPPSU Intellectual Property Office'
    : 'ZPPSU Intellectual Property Office — Official Registry Portal';
$docDesc = isset($publicPageDesc) && $publicPageDesc !== ''
    ? $publicPageDesc
    : 'Official Intellectual Property Office portal of Zamboanga Peninsula Polytechnic State University (ZPPSU) for patents, utility models, industrial designs, trademarks, and copyright applications.';
$pubCssVer = @filemtime(__DIR__ . '/../assets/css/public.css') ?: time();
$pwaCssVer = @filemtime(__DIR__ . '/../assets/css/pwa.css') ?: time();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#105430">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="ZPPSU-IPO">
    <meta name="description" content="<?= clean($docDesc) ?>">
    <title><?= clean($docTitle) ?></title>
    <link rel="manifest" href="<?= BASE_URL ?>manifest.webmanifest">
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= BASE_URL ?>assets/images/icons/apple-touch-icon-180.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@700;900&family=Public+Sans:ital,wght@0,400;0,500;0,600;0,700;1,400&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
    <?php if (!empty($publicPreloadImage)): ?>
        <link rel="preload" as="image" href="<?= clean($publicPreloadImage) ?>" fetchpriority="high">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/public.css?v=<?= $pubCssVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pwa.css?v=<?= $pwaCssVer ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ipophl_theme.css?v=<?= @filemtime(__DIR__ . '/../assets/css/ipophl_theme.css') ?: time() ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/institutional_forms.css?v=<?= @filemtime(__DIR__ . '/../assets/css/institutional_forms.css') ?: time() ?>">
    <script src="<?= BASE_URL ?>assets/vendor/lucide.min.js?v=<?= @filemtime(__DIR__ . '/../assets/vendor/lucide.min.js') ?: '1' ?>" defer></script>
</head>
<body class="pub-body">
    <a class="pub-skip-link" href="#main-content">Skip to main content</a>
