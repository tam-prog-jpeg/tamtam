<?php
/**
 * includes/sidebar.php
 * -----------------------------------------------------------------
 * Streamlined 3-Role Transparent Orange Glass Sidebar (§4.1 & v3.1):
 *  1. Staff / Administrator (consolidated Admin + Manager + Staff)
 *  2. Technical Evaluator
 *  3. Applicant
 * Features official circular ZPPSU-IPO seal, whisper-quiet pills,
 * dark mode toggle, & compact user capsule (no approval rate meter).
 * -----------------------------------------------------------------
 */
$role = normalize_role_name($_SESSION['role_name'] ?? '');
$currentPage = $currentPage ?? '';

// Live actionable queue counts (never fabricated)
$awaitingApprovalBadge = 0;
$pendingEvalBadge = 0;

if (isset($conn) && isset($_SESSION['user_id'])) {
    if ($role === ROLE_ADMIN) {
        $qRes = @mysqli_query($conn, "SELECT COUNT(*) AS c FROM applications WHERE status = 'evaluated'");
        if ($qRes && ($qr = mysqli_fetch_assoc($qRes))) {
            $awaitingApprovalBadge = (int) ($qr['c'] ?? 0);
        }
    } elseif ($role === ROLE_EVALUATOR) {
        $eStmt = @mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM applications WHERE assigned_evaluator_id = ? AND status = 'under_review'");
        if ($eStmt) {
            mysqli_stmt_bind_param($eStmt, 'i', $_SESSION['user_id']);
            mysqli_stmt_execute($eStmt);
            $er = mysqli_fetch_assoc(mysqli_stmt_get_result($eStmt));
            $pendingEvalBadge = (int) ($er['c'] ?? 0);
            mysqli_stmt_close($eStmt);
        }
    }
}

$sbInitials = person_initials($_SESSION['first_name'] ?? '', $_SESSION['last_name'] ?? '');
$sbName = format_person_name(
    $_SESSION['last_name'] ?? '',
    $_SESSION['first_name'] ?? '',
    $_SESSION['middle_initial'] ?? ''
);
$sbAvatar = $_SESSION['avatar'] ?? null;
if (!array_key_exists('avatar', $_SESSION) && isset($conn) && isset($_SESSION['user_id'])) {
    $avStmt = @mysqli_prepare($conn, "SELECT avatar FROM users WHERE user_id = ? LIMIT 1");
    if ($avStmt) {
        mysqli_stmt_bind_param($avStmt, 'i', $_SESSION['user_id']);
        mysqli_stmt_execute($avStmt);
        $sbAvatar = mysqli_fetch_assoc(mysqli_stmt_get_result($avStmt))['avatar'] ?? null;
        $_SESSION['avatar'] = $sbAvatar;
        mysqli_stmt_close($avStmt);
    }
}
$sbHasAvatar = user_avatar_url($sbAvatar) !== null;

if (!function_exists('nav_link')) {
    function nav_link($href, $icon, $label, $key, $currentPage, $badge = null, $attention = false, $extraAttrs = '')
    {
        $active = ($currentPage === $key) ? ' active' : '';
        $ariaCurrent = ($currentPage === $key) ? ' aria-current="page"' : '';
        $attrStr = $extraAttrs !== '' ? ' ' . trim($extraAttrs) : '';
        echo '<li><a class="' . trim($active) . '" href="' . BASE_URL . $href . '"' . $ariaCurrent . $attrStr . '>';
        echo '<span class="nav-icon"><i data-lucide="' . $icon . '"></i></span>';
        echo '<span class="nav-label-text">' . $label . '</span>';
        if ($badge !== null && $badge > 0) {
            $cls = 'nav-pill-badge' . ($attention ? ' is-attention' : '');
            echo '<span class="' . $cls . '">' . ($badge > 99 ? '99+' : $badge) . '</span>';
        }
        echo '</a></li>';
    }
}
$isDrawerSidebar = in_array($role, [ROLE_APPLICANT, ROLE_EVALUATOR], true);
?>
<aside class="sidebar<?= $isDrawerSidebar ? ' is-drawer-sidebar' : '' ?>" id="sidebar" aria-label="Primary navigation"<?= $isDrawerSidebar ? ' aria-hidden="true" inert' : '' ?>>
    <div class="sidebar-brand-wrapper">
        <a href="<?= BASE_URL ?>index.php?view=home" class="sidebar-brand" title="ZPPSU Intellectual Property Office">
            <img src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png" alt="ZPPSU-IPO Official Seal" class="brand-seal-img" width="36" height="36">
            <div class="sidebar-brand-text">
                ZPPSU-IPO
                <small>IP Registry</small>
            </div>
        </a>
        <?php if ($isDrawerSidebar): ?>
        <button type="button" class="sidebar-collapse-btn sidebar-drawer-close" id="sidebarDrawerClose" title="Close menu" aria-label="Close navigation menu">
            <i data-lucide="x" style="width:18px;height:18px;"></i>
        </button>
        <?php else: ?>
        <button type="button" class="sidebar-collapse-btn" id="sidebarCollapseBtn" title="Toggle Sidebar" aria-label="Toggle Sidebar">
            <i data-lucide="panel-left" style="width:17px;height:17px;"></i>
        </button>
        <?php endif; ?>
    </div>

    <ul class="sidebar-nav">
        <?php if ($role === ROLE_ADMIN): ?>
            <li class="nav-label">Overview</li>
            <?php nav_link('admin/dashboard.php', 'layout-dashboard', 'Dashboard', 'dashboard', $currentPage); ?>
            <?php nav_link('admin/applications.php', 'file-text', 'Applications', 'applications', $currentPage, $awaitingApprovalBadge, $awaitingApprovalBadge > 0); ?>
            <?php nav_link('admin/approved_applications.php', 'award', 'Approved Registry', 'approved_applications', $currentPage); ?>

            <li class="nav-label">Directory &amp; Files</li>
            <?php nav_link('admin/applicants.php', 'users', 'Applicants', 'applicants', $currentPage); ?>
            <?php nav_link('admin/documents.php', 'folder-open', 'Documents', 'documents', $currentPage); ?>
            <?php nav_link('admin/reports.php', 'bar-chart-3', 'Analytics & Reports', 'reports', $currentPage); ?>

            <li class="nav-label">Administration</li>
            <?php nav_link('admin/users.php', 'user-cog', 'User Management', 'users', $currentPage); ?>
            <?php nav_link('admin/announcements.php', 'megaphone', 'Announcements', 'announcements', $currentPage); ?>
            <?php nav_link('admin/audit_logs.php', 'history', 'Audit Logs', 'audit_logs', $currentPage); ?>
            <?php nav_link('admin/settings.php', 'settings', 'Settings', 'settings', $currentPage); ?>

        <?php elseif ($role === ROLE_EVALUATOR): ?>
            <li class="nav-label">Examination</li>
            <?php nav_link('evaluator/dashboard.php', 'layout-dashboard', 'Dashboard', 'dashboard', $currentPage); ?>
            <?php nav_link('evaluator/evaluations.php', 'clipboard-check', 'Evaluations', 'evaluations', $currentPage, $pendingEvalBadge, $pendingEvalBadge > 0); ?>
            <li class="nav-label">Insights &amp; Account</li>
            <?php nav_link('evaluator/reports.php', 'bar-chart-3', 'Analytics & Reports', 'reports', $currentPage); ?>
            <?php nav_link('evaluator/profile.php', 'user', 'My Profile', 'profile', $currentPage); ?>

        <?php elseif ($role === ROLE_APPLICANT): ?>
            <li class="nav-label">Applicant Portal</li>
            <?php nav_link('applicant/dashboard.php', 'layout-dashboard', 'Dashboard', 'dashboard', $currentPage); ?>
            <?php nav_link('applicant/submit_application.php', 'file-plus-2', 'Submit Application', 'submit', $currentPage); ?>
            <?php nav_link('applicant/my_applications.php', 'files', 'My Applications', 'my_applications', $currentPage); ?>
            <li class="nav-label">Account</li>
            <?php nav_link('applicant/profile.php', 'user', 'My Profile', 'profile', $currentPage); ?>
        <?php endif; ?>
    </ul>

    <div class="sidebar-footer">
        <button type="button" class="sidebar-tour-btn" id="sidebarQuickTourBtn" data-start-quick-tour title="Take an interactive Quick Tour of the portal">
            <span class="sidebar-tour-left">
                <i data-lucide="compass" aria-hidden="true"></i>
                <span>Quick Tour</span>
            </span>
            <span class="sidebar-tour-tag" aria-hidden="true">Guide</span>
        </button>

        <div class="sidebar-dark-mode-row">
            <span class="dark-mode-label">
                <i data-lucide="moon" style="width:15px;height:15px;"></i>
                <span>Dark Mode</span>
            </span>
            <label class="ui-switch" title="Toggle Dark Mode">
                <input type="checkbox" id="themeSwitch">
                <span class="ui-switch-slider"></span>
            </label>
        </div>

        <div class="sidebar-profile-row">
            <div class="sidebar-profile-avatar<?= $sbHasAvatar ? ' has-avatar-img' : '' ?>"><?= render_avatar_inner($sbAvatar, $sbInitials, 32) ?></div>
            <div class="sidebar-profile-meta">
                <span class="sidebar-profile-name" title="<?= clean($sbName) ?>"><?= clean($sbName ?: 'User') ?></span>
                <span class="sidebar-profile-role"><?= clean($role ?: 'User') ?></span>
            </div>
        </div>
    </div>
</aside>
