<?php
/**
 * includes/topbar.php
 * -----------------------------------------------------------------
 * Role-aware Topbar (3 consolidated roles) with tactile orange
 * hamburger menu trigger, official ZPPSU institutional wordmark,
 * Notification Bell popover, and standardized UPPERCASE name
 * capsule (FAMILY NAME, FIRST NAME M.I.).
 * -----------------------------------------------------------------
 */
$role = normalize_role_name($_SESSION['role_name'] ?? '');
$unread = isset($_SESSION['user_id']) ? count_unread_notifications($conn, $_SESSION['user_id']) : 0;
$initials = person_initials($_SESSION['first_name'] ?? '', $_SESSION['last_name'] ?? '');
$displayName = format_person_name(
    $_SESSION['last_name'] ?? '',
    $_SESSION['first_name'] ?? '',
    $_SESSION['middle_initial'] ?? ''
);

$notifLinkMap = [
    ROLE_ADMIN     => 'admin/notifications.php',
    ROLE_EVALUATOR => 'evaluator/notifications.php',
    ROLE_APPLICANT => 'applicant/notifications.php',
];
$notifLink = $notifLinkMap[$role] ?? '#';

$profileLinkMap = [
    ROLE_ADMIN     => 'admin/profile.php',
    ROLE_EVALUATOR => 'evaluator/profile.php',
    ROLE_APPLICANT => 'applicant/profile.php',
];
$profileLink = $profileLinkMap[$role] ?? null;

$userEmail = '';
$userAvatar = $_SESSION['avatar'] ?? null;
$recentNotifs = [];
if (isset($_SESSION['user_id']) && isset($conn)) {
    $emailStmt = mysqli_prepare($conn, "SELECT email, avatar FROM users WHERE user_id = ?");
    if ($emailStmt) {
        mysqli_stmt_bind_param($emailStmt, 'i', $_SESSION['user_id']);
        mysqli_stmt_execute($emailStmt);
        $uMetaRow = mysqli_fetch_assoc(mysqli_stmt_get_result($emailStmt)) ?: [];
        $userEmail  = $uMetaRow['email'] ?? '';
        $userAvatar = $uMetaRow['avatar'] ?? null;
        $_SESSION['avatar'] = $userAvatar;
        mysqli_stmt_close($emailStmt);
    }

    $notifStmt = mysqli_prepare($conn, "SELECT notification_id, title, message, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
    if ($notifStmt) {
        mysqli_stmt_bind_param($notifStmt, 'i', $_SESSION['user_id']);
        mysqli_stmt_execute($notifStmt);
        $notifRes = mysqli_stmt_get_result($notifStmt);
        while ($nrow = mysqli_fetch_assoc($notifRes)) {
            $recentNotifs[] = $nrow;
        }
        mysqli_stmt_close($notifStmt);
    }
}
?>
<?php $isDrawerRole = in_array($role, [ROLE_APPLICANT, ROLE_EVALUATOR], true); ?>
<header class="topbar">
    <div class="topbar-left">
        <button
            type="button"
            class="sidebar-toggle is-hamburger-trigger<?= $isDrawerRole ? ' is-drawer-always' : '' ?>"
            id="sidebarToggle"
            aria-expanded="false"
            aria-controls="sidebar"
            aria-label="Open navigation menu"
            title="Open navigation menu"
        >
            <svg class="hamburger-icon" width="20" height="17" viewBox="0 0 28 24" fill="none" aria-hidden="true">
                <rect class="hb-bar hb-top" x="1.5" y="1.8" width="25" height="5.0" rx="2.5" fill="currentColor"/>
                <rect class="hb-bar hb-mid" x="1.5" y="9.5" width="25" height="5.0" rx="2.5" fill="currentColor"/>
                <rect class="hb-bar hb-bot" x="1.5" y="17.2" width="25" height="5.0" rx="2.5" fill="currentColor"/>
            </svg>
            <span class="hamburger-label" aria-hidden="true">Menu</span>
        </button>
    </div>

    <!-- Official Institutional University Wordmark -->
    <div class="topbar-univ-banner" aria-label="Zamboanga Peninsula Polytechnic State University — Intellectual Property Office">
        <img
            src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png"
            alt=""
            class="topbar-univ-seal"
            width="28"
            height="28"
            aria-hidden="true"
        >
        <div class="topbar-univ-text">
            <span class="topbar-univ-name">ZAMBOANGA PENINSULA POLYTECHNIC STATE UNIVERSITY</span>
            <span class="topbar-univ-short" aria-hidden="true">ZPPSU</span>
            <span class="topbar-univ-sub">Intellectual Property Office</span>
        </div>
    </div>

    <div class="topbar-actions">
        <!-- Notification Bell & Popover -->
        <div class="topbar-notif-wrap" id="notifWrapper" style="position:relative;">
            <button type="button" class="topbar-icon-btn" id="notifBellBtn" title="Notifications" aria-label="Notifications<?= $unread > 0 ? ' (' . (int)$unread . ' unread)' : '' ?>" aria-haspopup="true" aria-expanded="false" aria-controls="notifDropdown">
                <i data-lucide="bell" aria-hidden="true" style="width:18px;height:18px;"></i>
                <?php if ($unread > 0): ?>
                    <span class="badge-dot" aria-hidden="true"></span>
                <?php endif; ?>
            </button>

            <div id="notifDropdown" class="notif-dropdown" role="region" aria-label="Recent notifications">
                <div class="notif-dropdown-head">
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span style="font-weight:700;font-size:14px;color:var(--color-text);">Notifications</span>
                        <?php if ($unread > 0): ?>
                            <span class="notif-count-pill"><?= $unread ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($unread > 0): ?>
                        <a href="<?= BASE_URL . $notifLink ?>?mark_all=1" class="notif-head-action">Mark all as read</a>
                    <?php endif; ?>
                </div>

                <div class="notif-dropdown-body">
                    <?php if (empty($recentNotifs)): ?>
                        <div class="notif-empty-state">
                            <i data-lucide="bell-off" style="width:26px;height:26px;color:var(--color-text-subtle);margin-bottom:6px;"></i>
                            <div style="font-size:13px;font-weight:600;color:var(--color-text);">No new notifications</div>
                            <div style="font-size:12px;color:var(--color-text-muted);">You're all caught up with your updates.</div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recentNotifs as $n): ?>
                            <a href="<?= BASE_URL . $notifLink ?>?mark=<?= (int) $n['notification_id'] ?>" class="notif-drop-item <?= $n['is_read'] ? 'read' : 'unread' ?>">
                                <div class="notif-drop-icon">
                                    <i data-lucide="<?= $n['is_read'] ? 'bell' : 'bell-ring' ?>" style="width:15px;height:15px;"></i>
                                </div>
                                <div class="notif-drop-content">
                                    <div class="notif-drop-title"><?= clean($n['title']) ?></div>
                                    <div class="notif-drop-msg"><?= clean($n['message']) ?></div>
                                    <div class="notif-drop-time"><?= date('M j, Y · g:i A', strtotime($n['created_at'])) ?></div>
                                </div>
                                <?php if (!$n['is_read']): ?>
                                    <span class="notif-drop-dot"></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="notif-dropdown-foot">
                    <a href="<?= BASE_URL . $notifLink ?>" class="notif-view-all">View all notifications &rarr;</a>
                </div>
            </div>
        </div>

        <div class="topbar-divider"></div>

        <!-- Profile Capsule (accessible menu button) -->
        <div class="topbar-user-wrap" style="position:relative;">
            <button
                type="button"
                class="topbar-user"
                id="userMenuToggle"
                aria-haspopup="menu"
                aria-expanded="false"
                aria-controls="userMenuDropdown"
                aria-label="Account menu for <?= clean($displayName) ?>"
            >
                <?php $__tbHasAvatar = user_avatar_url($userAvatar) !== null; ?>
                <span class="avatar<?= $__tbHasAvatar ? ' has-avatar-img' : '' ?>" aria-hidden="true"><?= render_avatar_inner($userAvatar, $initials, 38) ?></span>
                <span class="who">
                    <span class="name" style="font-size:12.5px;letter-spacing:0.01em;"><?= clean($displayName) ?></span>
                    <span class="role"><?= clean($userEmail ?: $role) ?></span>
                </span>
                <span class="chevron" aria-hidden="true">
                    <i data-lucide="chevron-down" aria-hidden="true" style="width:16px;height:16px;"></i>
                </span>
            </button>

            <div id="userMenuDropdown" class="account-menu" role="menu" aria-labelledby="userMenuToggle">
                <div class="account-menu-header">
                    <div class="avatar-lg<?= $__tbHasAvatar ? ' has-avatar-img' : '' ?>" aria-hidden="true"><?= render_avatar_inner($userAvatar, $initials, 44) ?></div>
                    <div class="account-menu-name-block">
                        <div class="account-menu-name" style="font-size:13px;"><?= clean($displayName) ?></div>
                        <div class="account-menu-email"><?= clean($userEmail) ?></div>
                        <span class="badge badge-primary" style="margin-top:6px;"><?= clean($role) ?></span>
                    </div>
                </div>

                <div class="account-menu-list" role="none">
                    <?php if ($profileLink): ?>
                    <a href="<?= BASE_URL . $profileLink ?>" class="account-menu-item" role="menuitem">
                        <span class="left">
                            <i data-lucide="user" aria-hidden="true" style="width:16px;height:16px;color:var(--color-text-muted);"></i>
                            My Profile
                        </span>
                        <span class="chevron" aria-hidden="true"><i data-lucide="chevron-right" aria-hidden="true" style="width:14px;height:14px;"></i></span>
                    </a>

                    <a href="<?= BASE_URL . $profileLink ?>?tab=security" class="account-menu-item" role="menuitem">
                        <span class="left">
                            <i data-lucide="key-round" aria-hidden="true" style="width:16px;height:16px;color:var(--color-text-muted);"></i>
                            Security &amp; Password
                        </span>
                        <span class="chevron" aria-hidden="true"><i data-lucide="chevron-right" aria-hidden="true" style="width:14px;height:14px;"></i></span>
                    </a>
                    <?php endif; ?>

                    <?php if ($role === ROLE_ADMIN): ?>
                    <a href="<?= BASE_URL ?>admin/settings.php" class="account-menu-item" role="menuitem">
                        <span class="left">
                            <i data-lucide="settings" aria-hidden="true" style="width:16px;height:16px;color:var(--color-text-muted);"></i>
                            System Settings
                        </span>
                        <span class="chevron" aria-hidden="true"><i data-lucide="chevron-right" aria-hidden="true" style="width:14px;height:14px;"></i></span>
                    </a>
                    <?php endif; ?>

                    <button type="button" class="account-menu-item" id="topbarQuickTourBtn" data-start-quick-tour role="menuitem">
                        <span class="left">
                            <i data-lucide="compass" aria-hidden="true" style="width:16px;height:16px;color:var(--color-text-muted);"></i>
                            Quick Tour
                        </span>
                        <span class="chevron" aria-hidden="true"><i data-lucide="chevron-right" aria-hidden="true" style="width:14px;height:14px;"></i></span>
                    </button>

                    <button type="button" class="account-menu-item" id="topbarPwaInstallBtn" data-pwa-install role="menuitem" hidden>
                        <span class="left">
                            <i data-lucide="download" aria-hidden="true" style="width:16px;height:16px;color:var(--color-text-muted);"></i>
                            Install App
                        </span>
                        <span class="chevron" aria-hidden="true"><i data-lucide="chevron-right" aria-hidden="true" style="width:14px;height:14px;"></i></span>
                    </button>
                </div>

                <div class="account-menu-divider" role="separator"></div>

                <div class="account-menu-list" role="none">
                    <a href="<?= BASE_URL ?>logout.php" class="account-menu-item danger" role="menuitem">
                        <span class="left">
                            <i data-lucide="log-out" aria-hidden="true" style="width:16px;height:16px;"></i>
                            Sign Out
                        </span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</header>
