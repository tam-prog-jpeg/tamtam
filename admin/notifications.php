<?php
/**
 * admin/notifications.php
 * -----------------------------------------------------------------
 * Notification inbox for the Administrator (e.g. "New application
 * submitted"). Same read/mark-all pattern as the applicant version.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'Notifications';
$currentPage = 'notifications';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_all') {
        $stmt = mysqli_prepare($conn, "UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        redirect('admin/notifications.php');
    }

    if ($action === 'mark') {
        $notifId = (int) ($_POST['notification_id'] ?? 0);
        $stmt = mysqli_prepare($conn, "SELECT link FROM notifications WHERE notification_id = ? AND user_id = ?");
        mysqli_stmt_bind_param($stmt, 'ii', $notifId, $_SESSION['user_id']);
        mysqli_stmt_execute($stmt);
        $link = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['link'] ?? null;
        mysqli_stmt_close($stmt);

        $upd = mysqli_prepare($conn, "UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?");
        mysqli_stmt_bind_param($upd, 'ii', $notifId, $_SESSION['user_id']);
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);

        redirect($link ?: 'admin/notifications.php');
    }

    if ($action === 'delete') {
        $notifId = (int) ($_POST['notification_id'] ?? 0);
        $stmt = mysqli_prepare($conn, "DELETE FROM notifications WHERE notification_id = ? AND user_id = ?");
        mysqli_stmt_bind_param($stmt, 'ii', $notifId, $_SESSION['user_id']);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        set_flash('success', 'Notification deleted.');
    }

    if ($action === 'clear_all') {
        $stmt = mysqli_prepare($conn, "DELETE FROM notifications WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        set_flash('success', 'All notifications cleared.');
    }
    redirect('admin/notifications.php');
}

// ---- Filter by Read status ----
$filter = sanitize_input($_GET['filter'] ?? 'all');
$whereFilter = '';
if ($filter === 'unread') {
    $whereFilter = 'AND is_read = 0';
} elseif ($filter === 'read') {
    $whereFilter = 'AND is_read = 1';
}

// ---- Stats for KPI cards ----
$kpiStmt = mysqli_prepare($conn, "
    SELECT 
        COUNT(*) AS total_all,
        COALESCE(SUM(is_read = 0), 0) AS total_unread,
        COALESCE(SUM(is_read = 1), 0) AS total_read
    FROM notifications 
    WHERE user_id = ?
");
mysqli_stmt_bind_param($kpiStmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($kpiStmt);
$kpiStats = mysqli_fetch_assoc(mysqli_stmt_get_result($kpiStmt)) ?: [
    'total_all' => 0,
    'total_unread' => 0,
    'total_read' => 0
];
mysqli_stmt_close($kpiStmt);

$stmt = mysqli_prepare($conn, "SELECT * FROM notifications WHERE user_id = ? $whereFilter ORDER BY created_at DESC LIMIT 50");
mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$notifications = mysqli_stmt_get_result($stmt);

require_once __DIR__ . '/../includes/header.php';
?>

<!-- 1. Sub-Header Bar -->
<div class="sub-header-bar">
    <div class="sub-header-left">
        <h1>Notifications &amp; Alerts</h1>
        <p>Real-time notifications for incoming applications, status changes, and evaluation updates.</p>
    </div>
    <div class="sub-header-actions">
        <form method="POST" action="<?= BASE_URL ?>admin/notifications.php" style="margin:0;display:inline-flex;">
            <?php csrf_field(); ?>
            <input type="hidden" name="action" value="mark_all">
            <button type="submit" class="btn btn-outline btn-sm">
                <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M18 6 7 17l-5-5"/><path d="m22 10-7.5 7.5L13 16"/></svg>
                Mark all as read
            </button>
        </form>
        <?php if ($kpiStats['total_all'] > 0): ?>
        <button type="button" class="btn btn-danger btn-sm" data-modal-target="#clearAllNotifModal" aria-haspopup="dialog">
            <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
            Clear All
        </button>
        <?php endif; ?>
    </div>
</div>

<!-- 2. KPI Summary Grid with Sparklines -->
<div class="kpi-grid" style="grid-template-columns: repeat(3, 1fr); margin-bottom:20px;">
    <!-- Total Notifications -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Inbox Total</span>
            <span class="kpi-info-tip" title="All active notifications in your inbox">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_all']) ?></div>
            <div class="kpi-spark">
                <svg class="sparkline-svg" viewBox="0 0 80 24" preserveAspectRatio="none">
                    <defs>
                        <linearGradient id="grad-blue-notif" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#105430" stop-opacity="0.3"/>
                            <stop offset="100%" stop-color="#105430" stop-opacity="0.0"/>
                        </linearGradient>
                    </defs>
                    <path d="M0 18 Q 20 8, 40 14 T 80 6 L 80 24 L 0 24 Z" fill="url(#grad-blue-notif)"/>
                    <path d="M0 18 Q 20 8, 40 14 T 80 6" fill="none" stroke="#105430" stroke-width="2"/>
                </svg>
            </div>
        </div>
        <div class="kpi-bottom">
            <span class="kpi-trend trend-neutral">Administrator messages</span>
        </div>
    </div>

    <!-- Unread Alerts -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Unread Alerts</span>
            <span class="kpi-info-tip" title="Notifications requiring your attention">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_unread']) ?></div>
            <div class="kpi-spark">
                <?= render_kpi_sparkline((int)$kpiStats['total_unread'], 'accent', null, 'sparkline-svg') ?>
            </div>
        </div>
        <div class="kpi-bottom">
            <span class="kpi-trend trend-warning">Unread notifications</span>
        </div>
    </div>

    <!-- Read / Archived -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Read Notifications</span>
            <span class="kpi-info-tip" title="Archived read notifications">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_read']) ?></div>
            <div class="kpi-spark">
                <?= render_kpi_sparkline((int)$kpiStats['total_read'], 'teal', null, 'sparkline-svg') ?>
            </div>
        </div>
        <div class="kpi-bottom">
            <span class="kpi-trend trend-neutral">Acknowledged notices</span>
        </div>
    </div>
</div>

<!-- 3. Category Filter Tabs -->
<div class="category-tabs" style="margin-bottom:16px;">
    <a href="<?= BASE_URL ?>admin/notifications.php?filter=all" class="tab-pill <?= $filter === 'all' ? 'active' : '' ?>">
        All Notifications
        <span class="tab-count"><?= (int)$kpiStats['total_all'] ?></span>
    </a>
    <a href="<?= BASE_URL ?>admin/notifications.php?filter=unread" class="tab-pill <?= $filter === 'unread' ? 'active' : '' ?>">
        Unread
        <?php if ($kpiStats['total_unread'] > 0): ?>
            <span class="tab-count" style="background:var(--color-danger);color:#fff;"><?= (int)$kpiStats['total_unread'] ?></span>
        <?php endif; ?>
    </a>
    <a href="<?= BASE_URL ?>admin/notifications.php?filter=read" class="tab-pill <?= $filter === 'read' ? 'active' : '' ?>">
        Read
        <span class="tab-count"><?= (int)$kpiStats['total_read'] ?></span>
    </a>
</div>

<!-- 4. Notifications Feed Container -->
<div class="card">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
        <div style="display:flex;align-items:center;gap:10px;">
            <h3>Notification Stream</h3>
            <span class="badge badge-secondary" style="font-size:11px;"><?= mysqli_num_rows($notifications) ?> Shown</span>
        </div>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (mysqli_num_rows($notifications) === 0): ?>
            <div class="empty-state">
                <div class="empty-state-icon">
                    <svg class="lucide-icon" aria-hidden="true" style="width:32px;height:32px;stroke-width:1.5;" viewBox="0 0 24 24"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                </div>
                <h4>No notifications in this view</h4>
                <p>You're all caught up! When actions occur in the system, updates will appear here.</p>
            </div>
        <?php else: ?>
            <div style="display:flex;flex-direction:column;">
                <?php while ($n = mysqli_fetch_assoc($notifications)): 
                    $isUnread = !$n['is_read'];
                ?>
                <div style="display:flex;align-items:center;padding:16px 20px;border-bottom:1px solid var(--color-border);transition:background 0.15s ease;<?= $isUnread ? 'background:rgba(16,84,48, 0.03);' : '' ?>">
                    <!-- Indicator Dot / Icon -->
                    <div style="margin-right:16px;display:flex;align-items:center;justify-content:center;">
                        <div style="width:36px;height:36px;border-radius:50%;background:<?= $isUnread ? 'var(--color-primary-50)' : 'var(--color-bg)' ?>;color:<?= $isUnread ? 'var(--color-primary-600)' : 'var(--color-text-subtle)' ?>;display:flex;align-items:center;justify-content:center;border:1px solid var(--color-border);flex-shrink:0;">
                            <svg class="lucide-icon" aria-hidden="true" style="width:18px;height:18px;" viewBox="0 0 24 24"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                        </div>
                    </div>

                    <!-- Content -->
                    <form method="POST" action="<?= BASE_URL ?>admin/notifications.php" style="flex:1;margin:0;min-width:0;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="action" value="mark">
                        <input type="hidden" name="notification_id" value="<?= (int) $n['notification_id'] ?>">
                        <button type="submit" style="display:block;width:100%;text-align:left;background:transparent;border:none;padding:0;color:inherit;font-family:inherit;cursor:pointer;">
                            <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;">
                                <span style="font-weight:600;font-size:14px;color:var(--color-text);"><?= clean($n['title']) ?></span>
                                <?php if ($isUnread): ?>
                                    <span class="badge badge-primary" style="font-size:10px;padding:1px 6px;">New</span>
                                <?php endif; ?>
                                <span style="margin-left:auto;font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                                    <?= format_date($n['created_at'], 'M d, Y · h:i A') ?>
                                </span>
                            </div>
                            <div style="font-size:13px;color:var(--color-text-muted);line-height:1.5;">
                                <?= clean($n['message']) ?>
                            </div>
                        </button>
                    </form>

                    <!-- Actions -->
                    <div style="margin-left:16px;">
                        <form method="POST" data-confirm="Delete this notification permanently?" data-confirm-title="Delete Notification" data-confirm-ok="Delete" data-confirm-loading="Deleting…" data-confirm-tone="danger" style="margin:0;">
                            <?php csrf_field(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="notification_id" value="<?= $n['notification_id'] ?>">
                            <button type="submit" class="btn btn-outline-danger btn-sm btn-icon" title="Delete Notification" aria-label="Delete notification">
                                <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
                            </button>
                        </form>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- 5. Clear All confirmation modal -->
<div class="modal-overlay" id="clearAllNotifModal" role="alertdialog" aria-modal="true" aria-hidden="true" aria-labelledby="clearAllNotifTitle" aria-describedby="clearAllNotifDesc">
    <div class="modal-box modal-sm" role="document">
        <form method="POST">
            <div class="modal-head">
                <div class="modal-head-brand">
                    <div class="modal-icon-tile is-danger" aria-hidden="true">
                        <i data-lucide="bell-off" aria-hidden="true" style="width:18px;height:18px;"></i>
                    </div>
                    <div>
                        <div class="modal-eyebrow">Destructive Action</div>
                        <h3 id="clearAllNotifTitle">Clear All Notifications</h3>
                        <p class="modal-subtitle">Purge your personal notification feed.</p>
                    </div>
                </div>
                <button type="button" class="modal-close" data-modal-close aria-label="Close modal">
                    <i data-lucide="x" aria-hidden="true" style="width:16px;height:16px;"></i>
                </button>
            </div>
            <div class="modal-body">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="clear_all">
                <div class="modal-callout is-danger" id="clearAllNotifDesc" style="margin-bottom:0;">
                    This will permanently clear <strong>all of your notifications</strong> (both read and unread). New notifications will continue to arrive as applications and reviews progress. This action cannot be undone.
                </div>
            </div>
            <div class="modal-foot">
                <span class="modal-kbd-hint" aria-hidden="true"><kbd>Esc</kbd> cancel</span>
                <div class="modal-foot-actions">
                    <button type="button" class="btn btn-outline btn-sm" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm" data-loading-text="Clearing…">
                        <i data-lucide="trash-2" aria-hidden="true" style="width:14px;height:14px;"></i>
                        Clear All Notifications
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
