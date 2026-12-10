<?php
/**
 * includes/public_footer.php
 * -----------------------------------------------------------------
 * Comprehensive Philippine State University / Government-style footer
 * with accurate institutional identification, sitemap columns, live
 * service links, office directory, policies, and deferred public.js.
 * -----------------------------------------------------------------
 */
$footCfg = isset($publicSiteCfg) && is_array($publicSiteCfg)
    ? $publicSiteCfg
    : (isset($conn) ? get_public_site_config($conn) : [
        'site_name'       => 'ZPPSU Intellectual Property Office',
        'university_name' => 'Zamboanga Peninsula Polytechnic State University',
        'site_email'      => 'ipo@zppsu.edu.ph',
        'office_hours'    => 'Monday – Friday, 8:00 AM – 5:00 PM',
        'address'         => 'R.T. Lim Boulevard, Baliwasan, Zamboanga City 7000, Philippines',
    ]);
$footServices = isset($publicNavServices) && is_array($publicNavServices)
    ? $publicNavServices
    : (isset($conn) ? get_ip_service_catalog($conn) : []);
$footHome = BASE_URL . 'index.php' . (is_logged_in() ? '?view=home' : '');
$pubJsVer = @filemtime(__DIR__ . '/../assets/js/public.js') ?: time();
?>
<footer class="pub-footer" aria-label="Site footer">
    <div class="pub-container pub-footer-grid">
        <!-- Institutional Identity Column -->
        <div class="pub-footer-brand-col">
            <div class="pub-footer-crest">
                <img
                    src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png"
                    alt="ZPPSU Intellectual Property Office Official Seal"
                    width="54"
                    height="54"
                    loading="lazy"
                    decoding="async"
                >
                <div>
                    <div class="pub-footer-rep">Republic of the Philippines</div>
                    <strong class="pub-footer-univ"><?= clean($footCfg['university_name']) ?></strong>
                    <div class="pub-footer-office">Intellectual Property Office (ZPPSU-IPO)</div>
                </div>
            </div>
            <p class="pub-footer-desc">
                The official online disclosure, technical examination, and registry portal supporting
                ZPPSU students, faculty researchers, and university staff in protecting original
                inventions, designs, marks, and creative works under Republic Act No. 8293.
            </p>
            <ul class="pub-footer-contact-list">
                <li>
                    <i data-lucide="map-pin" aria-hidden="true"></i>
                    <span><?= clean($footCfg['address']) ?></span>
                </li>
                <li>
                    <i data-lucide="mail" aria-hidden="true"></i>
                    <a href="mailto:<?= clean($footCfg['site_email']) ?>"><?= clean($footCfg['site_email']) ?></a>
                </li>
                <li>
                    <i data-lucide="clock" aria-hidden="true"></i>
                    <span><?= clean($footCfg['office_hours']) ?></span>
                </li>
            </ul>
        </div>

        <!-- Column 2: About -->
        <div class="pub-footer-col">
            <h2 class="pub-footer-heading">About</h2>
            <ul class="pub-footer-links">
                <li><a href="<?= BASE_URL ?>about.php">Overview &amp; Background</a></li>
                <li><a href="<?= BASE_URL ?>about.php#mission-vision">Mission &amp; Vision</a></li>
                <li><a href="<?= BASE_URL ?>about.php#goals">Goals &amp; Objectives</a></li>
                <li><a href="<?= BASE_URL ?>about.php#functions">Core Functions</a></li>
                <li><a href="<?= BASE_URL ?>about.php#leadership">University Leadership</a></li>
                <li><a href="<?= BASE_URL ?>about.php#governance">Portal Roles &amp; Structure</a></li>
                <li><a href="<?= BASE_URL ?>about.php#units">Colleges &amp; Offices Served</a></li>
            </ul>
        </div>

        <!-- Column 3: IP Services (Live DB) -->
        <div class="pub-footer-col">
            <h2 class="pub-footer-heading">IP Services</h2>
            <ul class="pub-footer-links">
                <li><a href="<?= BASE_URL ?>services.php">All IP Services</a></li>
                <?php foreach ($footServices as $svc): ?>
                    <li>
                        <a href="<?= BASE_URL ?>services.php?type=<?= (int) $svc['type_id'] ?>">
                            <?= clean($svc['type_name']) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
                <li><a href="<?= $footHome ?>#process">Application Process</a></li>
            </ul>
        </div>

        <!-- Column 4: Announcements, Portal & Policies -->
        <div class="pub-footer-col">
            <h2 class="pub-footer-heading">Quick Links &amp; Policies</h2>
            <ul class="pub-footer-links">
                <li><a href="<?= $footHome ?>">Home</a></li>
                <li><a href="<?= BASE_URL ?>announcements.php">Announcements &amp; Advisories</a></li>
                <?php if (is_logged_in()): ?>
                    <li><a href="<?= BASE_URL . role_home($_SESSION['role_name']) ?>">User Portal Dashboard</a></li>
                <?php else: ?>
                    <li><a href="<?= BASE_URL ?>login.php">Application Portal Login</a></li>
                    <li><a href="<?= BASE_URL ?>register.php">Applicant Registration</a></li>
                <?php endif; ?>
                <li><a href="<?= $footHome ?>#faq">Guidelines &amp; FAQs</a></li>
                <li><a href="<?= $footHome ?>#contact">Contact Office</a></li>
                <li><a href="<?= BASE_URL ?>about.php#policies">Submission &amp; Privacy Notice</a></li>
                <li data-pwa-install-wrap hidden style="margin-top:8px;">
                    <button type="button" class="pwa-inline-install-btn" data-pwa-install>
                        <i data-lucide="download" aria-hidden="true" style="width:15px;height:15px;"></i>
                        <span>Install Portal App</span>
                    </button>
                </li>
            </ul>
        </div>
    </div>

    <div class="pub-footer-bottom">
        <div class="pub-container pub-footer-bottom-inner">
            <p>&copy; <?= date('Y') ?> <?= clean($footCfg['university_name']) ?> &mdash; Intellectual Property Office. All rights reserved.</p>
            <p class="pub-footer-legal">Standardized under the Intellectual Property Code of the Philippines (RA 8293).</p>
        </div>
    </div>
</footer>

<script>
    window.ZPPSU_PWA = <?= json_encode([
        'baseUrl'         => BASE_URL,
        'swUrl'           => BASE_URL . 'sw.js',
        'iconUrl'         => BASE_URL . 'assets/images/icons/icon-192.png',
        'isAuthenticated' => is_logged_in(),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="<?= BASE_URL ?>assets/js/public.js?v=<?= $pubJsVer ?>" defer></script>
<script src="<?= BASE_URL ?>assets/js/pwa.js?v=<?= @filemtime(__DIR__ . '/../assets/js/pwa.js') ?: time() ?>" defer></script>
</body>
</html>
