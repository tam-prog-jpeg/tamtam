<?php
/**
 * includes/navbar.php
 * -----------------------------------------------------------------
 * Institutional Philippine State University & Government-Style Header:
 *  - Slim GOVPH-inspired Republic / University utility strip
 *  - Crisp single-row white sticky header with official circular
 *    ZPPSU-IPO seal, maroon ZPPSU wordmark, accessible dropdown menus,
 *    active page indicator, and Portal Login / Register actions.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/public_helpers.php';

$navActive = $publicNavActive ?? 'home';
$navServices = isset($publicNavServices) && is_array($publicNavServices)
    ? $publicNavServices
    : (isset($conn) ? get_ip_service_catalog($conn) : []);
$navCfg = isset($publicSiteCfg) && is_array($publicSiteCfg)
    ? $publicSiteCfg
    : (isset($conn) ? get_public_site_config($conn) : [
        'site_email'   => 'ipo@zppsu.edu.ph',
        'office_hours' => 'Monday – Friday, 8:00 AM – 5:00 PM',
    ]);

$homeUrl = BASE_URL . 'index.php' . (is_logged_in() ? '?view=home' : '');
$contactUrl = ($navActive === 'home') ? '#contact' : ($homeUrl . '#contact');
$processUrl = ($navActive === 'home') ? '#process' : ($homeUrl . '#process');
?>
<!-- 1. Slim Government / University Utility Strip -->
<div class="pub-govbar" role="region" aria-label="Official institutional identification">
    <div class="pub-container pub-govbar-inner">
        <div class="pub-govbar-left">
            <span class="pub-govbar-flag" aria-hidden="true">GOVPH</span>
            <span class="pub-govbar-sep" aria-hidden="true">|</span>
            <span>Republic of the Philippines &middot; Zamboanga Peninsula Polytechnic State University</span>
        </div>
        <div class="pub-govbar-right">
            <a href="mailto:<?= clean($navCfg['site_email']) ?>" class="pub-govbar-link">
                <i data-lucide="mail" aria-hidden="true"></i>
                <span><?= clean($navCfg['site_email']) ?></span>
            </a>
            <span class="pub-govbar-sep pub-hide-sm" aria-hidden="true">|</span>
            <span class="pub-govbar-hours pub-hide-sm">
                <i data-lucide="clock" aria-hidden="true"></i>
                <span>Mon &ndash; Fri, 8:00 AM &ndash; 5:00 PM</span>
            </span>
        </div>
    </div>
</div>

<!-- 2. Primary Sticky Institutional Header -->
<header class="pub-header" id="siteHeader">
    <div class="pub-container pub-header-inner">
        <!-- Brand Lockup: Official Seal + Maroon ZPPSU Wordmark -->
        <a href="<?= $homeUrl ?>" class="pub-brand" aria-label="ZPPSU Intellectual Property Office — Home">
            <img
                src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png"
                alt="ZPPSU Intellectual Property Office Official Seal"
                width="44"
                height="44"
                class="pub-brand-seal"
                decoding="async"
            >
            <span class="pub-brand-text">
                <img
                    src="<?= BASE_URL ?>assets/images/zppsu_wordmark.png"
                    alt="Zamboanga Peninsula Polytechnic State University"
                    width="150"
                    height="42"
                    class="pub-brand-wordmark"
                    decoding="async"
                >
                <span class="pub-brand-office">Intellectual Property Office</span>
            </span>
        </a>

        <!-- Primary Desktop & Mobile Navigation -->
        <nav class="pub-nav" id="publicPrimaryNav" aria-label="Primary navigation">
            <ul class="pub-nav-list">
                <li>
                    <a href="<?= $homeUrl ?>" class="pub-nav-link <?= $navActive === 'home' ? 'is-active' : '' ?>" <?= $navActive === 'home' ? 'aria-current="page"' : '' ?>>
                        Home
                    </a>
                </li>

                <!-- About Dropdown -->
                <li class="pub-nav-item has-sub">
                    <button
                        type="button"
                        class="pub-nav-link pub-nav-trigger <?= $navActive === 'about' ? 'is-active' : '' ?>"
                        aria-expanded="false"
                        aria-haspopup="true"
                        aria-controls="navSubAbout"
                    >
                        <span>About</span>
                        <i data-lucide="chevron-down" class="pub-chev" aria-hidden="true"></i>
                    </button>
                    <div class="pub-dropdown" id="navSubAbout" role="menu" aria-label="About ZPPSU-IPO">
                        <a href="<?= BASE_URL ?>about.php" role="menuitem">About ZPPSU-IPO</a>
                        <a href="<?= BASE_URL ?>about.php#mission-vision" role="menuitem">Mission &amp; Vision</a>
                        <a href="<?= BASE_URL ?>about.php#goals" role="menuitem">Goals &amp; Objectives</a>
                        <a href="<?= BASE_URL ?>about.php#functions" role="menuitem">Core Functions</a>
                        <a href="<?= BASE_URL ?>about.php#leadership" role="menuitem">University Leadership</a>
                        <a href="<?= BASE_URL ?>about.php#governance" role="menuitem">Portal Roles &amp; Structure</a>
                        <a href="<?= BASE_URL ?>about.php#units" role="menuitem">Colleges &amp; Offices Served</a>
                    </div>
                </li>

                <!-- Services Dropdown (Live DB Application Categories) -->
                <li class="pub-nav-item has-sub">
                    <button
                        type="button"
                        class="pub-nav-link pub-nav-trigger <?= $navActive === 'services' ? 'is-active' : '' ?>"
                        aria-expanded="false"
                        aria-haspopup="true"
                        aria-controls="navSubServices"
                    >
                        <span>Services</span>
                        <i data-lucide="chevron-down" class="pub-chev" aria-hidden="true"></i>
                    </button>
                    <div class="pub-dropdown pub-dropdown-wide" id="navSubServices" role="menu" aria-label="IP Services">
                        <a href="<?= BASE_URL ?>services.php" class="pub-dropdown-lead" role="menuitem">
                            <strong>All IP Services Overview</strong>
                            <span>Compare statutory categories &amp; requirements</span>
                        </a>
                        <div class="pub-dropdown-divider" role="separator"></div>
                        <?php foreach ($navServices as $svc): ?>
                            <a href="<?= BASE_URL ?>services.php?type=<?= (int) $svc['type_id'] ?>" role="menuitem">
                                <?= clean($svc['type_name']) ?>
                            </a>
                        <?php endforeach; ?>
                        <div class="pub-dropdown-divider" role="separator"></div>
                        <a href="<?= $processUrl ?>" role="menuitem">Application Process</a>
                    </div>
                </li>

                <li>
                    <a href="<?= BASE_URL ?>announcements.php" class="pub-nav-link <?= $navActive === 'announcements' ? 'is-active' : '' ?>" <?= $navActive === 'announcements' ? 'aria-current="page"' : '' ?>>
                        Announcements
                    </a>
                </li>

                <li>
                    <a href="<?= $contactUrl ?>" class="pub-nav-link <?= $navActive === 'contact' ? 'is-active' : '' ?>">
                        Contact Us
                    </a>
                </li>

                <!-- Mobile-only Portal Auth Controls -->
                <li class="pub-nav-mobile-auth">
                    <?php if (is_logged_in()): ?>
                        <a href="<?= BASE_URL . role_home($_SESSION['role_name']) ?>" class="pub-btn pub-btn-primary pub-btn-block">Open User Portal</a>
                        <form method="POST" action="<?= BASE_URL ?>logout.php" style="margin:0;width:100%;">
                            <?php csrf_field(); ?>
                            <button type="submit" class="pub-btn pub-btn-outline pub-btn-block">Log Out</button>
                        </form>
                    <?php else: ?>
                        <a href="<?= BASE_URL ?>login.php" class="pub-btn pub-btn-outline pub-btn-block">Portal Login</a>
                        <a href="<?= BASE_URL ?>register.php" class="pub-btn pub-btn-primary pub-btn-block">Register</a>
                    <?php endif; ?>
                </li>
            </ul>
        </nav>

        <!-- Right-side Portal Actions + Mobile Hamburger -->
        <div class="pub-header-actions">
            <?php if (is_logged_in()): ?>
                <a href="<?= BASE_URL . role_home($_SESSION['role_name']) ?>" class="pub-btn pub-btn-primary pub-btn-sm">
                    <i data-lucide="layout-dashboard" aria-hidden="true"></i>
                    <span>User Portal</span>
                </a>
                <form method="POST" action="<?= BASE_URL ?>logout.php" style="margin:0;display:inline;">
                    <?php csrf_field(); ?>
                    <button type="submit" class="pub-btn pub-btn-ghost pub-btn-sm pub-hide-md">Log Out</button>
                </form>
            <?php else: ?>
                <a href="<?= BASE_URL ?>login.php" class="pub-btn pub-btn-outline pub-btn-sm">Login</a>
                <a href="<?= BASE_URL ?>register.php" class="pub-btn pub-btn-primary pub-btn-sm">Register</a>
            <?php endif; ?>

            <button
                type="button"
                class="pub-menu-toggle"
                id="publicNavToggle"
                aria-label="Open navigation menu"
                aria-expanded="false"
                aria-controls="publicPrimaryNav"
            >
                <span class="pub-hamburger" aria-hidden="true">
                    <span></span><span></span><span></span>
                </span>
                <span class="pub-menu-toggle-lbl">Menu</span>
            </button>
        </div>
    </div>
</header>
