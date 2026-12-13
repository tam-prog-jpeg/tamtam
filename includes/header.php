<?php
/**
 * includes/header.php
 * -----------------------------------------------------------------
 * Opens the HTML document + authenticated dashboard shell
 * (calm neutral sidebar + topbar + page-body). Pair with footer.php.
 * -----------------------------------------------------------------
 */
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
    <title><?= clean($pageTitle ?? 'Dashboard') ?> · ZPPSU IPO Management</title>
    <link rel="manifest" href="<?= BASE_URL ?>manifest.webmanifest">
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= BASE_URL ?>assets/images/icons/apple-touch-icon-180.png">

    <script>
        (function() {
            var theme = localStorage.getItem('theme');
            if (theme === 'dark' || (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.setAttribute('data-theme', 'dark');
                var tc = document.querySelector('meta[name="theme-color"]');
                if (tc) tc.setAttribute('content', '#0D1117');
            }
        })();
    </script>

    <!-- Google Fonts: Merriweather (formal headings), Public Sans (USWDS UI & body), IBM Plex Mono (tracking IDs) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@700&family=Public+Sans:ital,wght@0,400;0,500;0,600;0,700;1,400&family=IBM+Plex+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Core Design System Stylesheets (auto cache-busting) -->
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?: time() ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/theme.css?v=<?= @filemtime(__DIR__ . '/../assets/css/theme.css') ?: time() ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/dark_theme.css?v=<?= @filemtime(__DIR__ . '/../assets/css/dark_theme.css') ?: time() ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/quick_tour.css?v=<?= @filemtime(__DIR__ . '/../assets/css/quick_tour.css') ?: time() ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/pwa.css?v=<?= @filemtime(__DIR__ . '/../assets/css/pwa.css') ?: time() ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/ipophl_theme.css?v=<?= @filemtime(__DIR__ . '/../assets/css/ipophl_theme.css') ?: time() ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/institutional_forms.css?v=<?= @filemtime(__DIR__ . '/../assets/css/institutional_forms.css') ?: time() ?>">
    <?php if (!empty($extraStyles)): foreach ($extraStyles as $style): ?>
    <link rel="stylesheet" href="<?= BASE_URL . $style ?>?v=<?= @filemtime(__DIR__ . '/../' . $style) ?: time() ?>">
    <?php endforeach; endif; ?>

    <!-- Lucide Outline Icons (self-hosted pinned build — zero external CDN risk) -->
    <script src="<?= BASE_URL ?>assets/vendor/lucide.min.js?v=<?= @filemtime(__DIR__ . '/../assets/vendor/lucide.min.js') ?: '1' ?>"></script>
</head>
<body data-app-role="<?= clean(normalize_role_name($_SESSION['role_name'] ?? '')) ?>">
<a href="#main-content" class="skip-link">Skip to main content</a>
<?php
$__shellRole = normalize_role_name($_SESSION['role_name'] ?? '');
$__useDrawerSidebar = in_array($__shellRole, [ROLE_APPLICANT, ROLE_EVALUATOR], true);
?>
<div class="app-shell<?= $__useDrawerSidebar ? ' sidebar-drawer-mode' : '' ?>" id="appShell">
    <?php require_once __DIR__ . '/sidebar.php'; ?>
    <div class="sidebar-scrim" id="sidebarScrim" aria-hidden="true"></div>
    <div class="main-content" id="mainContent">
        <?php require_once __DIR__ . '/topbar.php'; ?>
        <main class="page-body" id="main-content" tabindex="-1">
