<?php
/**
 * includes/footer.php
 * -----------------------------------------------------------------
 * Closes the .page-body / .main-content / .app-shell divs opened by
 * each dashboard page, prints the queued flash message as JS so
 * main.js can render it as a toast, and loads the shared script.
 * -----------------------------------------------------------------
 */
$flash = get_flash();
?>
        </main><!-- /.page-body -->
    </div><!-- /.main-content -->
</div><!-- /.app-shell -->

<?php
if (empty($suppressSubmitModal) && normalize_role_name($_SESSION['role_name'] ?? '') === ROLE_APPLICANT && isset($conn)) {
    require_once __DIR__ . '/submit_application_modal.php';
}
if (!empty($_SESSION['show_avatar_onboarding']) && is_logged_in() && user_avatar_url($_SESSION['avatar'] ?? null) === null) {
    require_once __DIR__ . '/avatar_onboarding_modal.php';
}
?>

<?php if ($flash): ?>
<script>
    window.FLASH = <?= json_encode($flash, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php endif; ?>
<?php
if (is_logged_in() && isset($conn)) {
    $__qtRole = normalize_role_name($_SESSION['role_name'] ?? '');
    $__qtUserId = (int) ($_SESSION['user_id'] ?? 0);
    $__qtAutoStart = should_show_quick_tour($conn, $__qtUserId);
    $__qtScript = strtolower(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    $__qtIsDash = ($__qtScript === 'dashboard.php') || (($currentPage ?? '') === 'dashboard');
    $__qtPayload = [
        'userId'         => $__qtUserId,
        'firstName'      => (string) ($_SESSION['first_name'] ?? ''),
        'role'           => $__qtRole,
        'isDashboard'    => $__qtIsDash,
        'dashboardUrl'   => BASE_URL . role_home($__qtRole),
        'autoStart'      => $__qtAutoStart,
        'endpoint'       => BASE_URL . 'includes/quick_tour.php',
        'csrf'           => csrf_token(),
        'guideName'      => 'Edgar Coronel',
        'guideRole'      => 'ZPPSU-IPO',
        'guideAvatarUrl' => BASE_URL . 'assets/images/guide_edgar_coronel.jpg',
    ];
?>
<script>
    window.ZPPSU_QUICK_TOUR = <?= json_encode($__qtPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php } ?>
<!-- Chart.js 4.4.1 (Self-hosted pinned bundle — zero external CDN risk) -->
<script src="<?= BASE_URL ?>assets/vendor/chart.umd.min.js?v=<?= @filemtime(__DIR__ . '/../assets/vendor/chart.umd.min.js') ?: '1' ?>"></script>
<script src="<?= BASE_URL ?>assets/js/main.js?v=<?= @filemtime(__DIR__ . '/../assets/js/main.js') ?: time() ?>"></script>
<?php if (is_logged_in()): ?>
<script src="<?= BASE_URL ?>assets/js/quick_tour.js?v=<?= @filemtime(__DIR__ . '/../assets/js/quick_tour.js') ?: time() ?>"></script>
<?php endif; ?>
<script>
    window.ZPPSU_PWA = <?= json_encode([
        'baseUrl'         => BASE_URL,
        'swUrl'           => BASE_URL . 'sw.js',
        'iconUrl'         => BASE_URL . 'assets/images/icons/icon-192.png',
        'isAuthenticated' => is_logged_in(),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="<?= BASE_URL ?>assets/js/pwa.js?v=<?= @filemtime(__DIR__ . '/../assets/js/pwa.js') ?: time() ?>" defer></script>
<?php if (!empty($extraScripts)): foreach ($extraScripts as $script): ?>
<script src="<?= BASE_URL . $script ?>?v=<?= @filemtime(__DIR__ . '/../' . $script) ?: time() ?>"></script>
<?php endforeach; endif; ?>
</body>
</html>
