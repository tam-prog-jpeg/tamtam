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
    window.FLASH = <?= json_encode($flash) ?>;
</script>
<?php endif; ?>
<!-- Chart.js 4 (Global for KPI & Analytics Dashboards) -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="<?= BASE_URL ?>assets/js/main.js?v=<?= @filemtime(__DIR__ . '/../assets/js/main.js') ?: time() ?>"></script>
<?php if (!empty($extraScripts)): foreach ($extraScripts as $script): ?>
<script src="<?= BASE_URL . $script ?>?v=<?= @filemtime(__DIR__ . '/../' . $script) ?: time() ?>"></script>
<?php endforeach; endif; ?>
</body>
</html>
