<?php
/**
 * applicant/notifications.php
 * -----------------------------------------------------------------
 * Lists all notifications for the logged-in applicant, newest first.
 * Supports marking a single notification read (click-through) and
 * "mark all as read".
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Applicant']);

$pageTitle   = 'Notifications';
$currentPage = 'notifications';

// ---- CSRF-protected POST notification state changes (v8.5) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_all') {
        $stmt = mysqli_prepare($conn, "UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        redirect('applicant/notifications.php');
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

        redirect($link ?: 'applicant/notifications.php');
    }
    redirect('applicant/notifications.php');
}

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

<!-- 1. Deli-Prop Sub-Header Bar -->
<div class="sub-header-bar">
    <div>
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:var(--color-primary-600);margin-bottom:2px;">Applicant Center</div>
        <h1 style="font-size:19px;margin:0 0 4px;">Status Updates &amp; Notifications</h1>
        <div style="font-size:13px;color:var(--color-text-muted);">Real-time alerts regarding your submitted applications, verification remarks, and evaluation results.</div>
    </div>
    <div class="action-controls-group">
        <?php if ($kpiStats['total_unread'] > 0): ?>
        <form method="POST" action="<?= BASE_URL ?>applicant/notifications.php" style="margin:0;display:inline-flex;">
            <?php csrf_field(); ?>
            <input type="hidden" name="action" value="mark_all">
            <button type="submit" class="btn btn-outline btn-sm" style="gap:6px;">
                <i data-lucide="check-check" style="width:14px;height:14px;"></i> Mark All Read
            </button>
        </form>
        <?php endif; ?>
    </div>
</div>

<!-- 2. KPI Summary Grid -->
<div class="kpi-grid" style="grid-template-columns: repeat(3, 1fr); margin-bottom:18px;">
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Total Updates</span>
            <span class="info-icon" title="All notifications received for your filings"><i data-lucide="bell" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($kpiStats['total_all']) ?></div>
            <svg class="kpi-sparkline" viewBox="0 0 100 40" fill="none">
                <path d="M0,25 Q30,15 60,25 T100,10" stroke="#105430" stroke-width="2.5" stroke-linecap="round"/>
            </svg>
        </div>
        <div class="kpi-card-footer">
            <span class="kpi-trend up"><i data-lucide="inbox" style="width:13px;height:13px;"></i> Full History</span>
            <span>All Updates</span>
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Unread Notifications</span>
            <span class="info-icon" title="Updates you haven't opened yet"><i data-lucide="bell-ring" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular" style="color:var(--color-primary);"><?= number_format($kpiStats['total_unread']) ?></div>
            <svg class="kpi-sparkline" viewBox="0 0 100 40" fill="none">
                <path d="M0,30 Q35,10 70,25 T100,5" stroke="#D9622B" stroke-width="1.8" stroke-linecap="round"/>
            </svg>
        </div>
        <div class="kpi-card-footer">
            <span class="kpi-trend <?= $kpiStats['total_unread'] > 0 ? 'up' : 'neutral' ?>">
                <i data-lucide="clock" style="width:13px;height:13px;"></i> <?= $kpiStats['total_unread'] > 0 ? 'New Alerts' : 'Caught Up' ?>
            </span>
            <span>Unread</span>
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Read / Archived</span>
            <span class="info-icon" title="Previously opened notifications"><i data-lucide="check-circle" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($kpiStats['total_read']) ?></div>
            <svg class="kpi-sparkline" viewBox="0 0 100 40" fill="none">
                <path d="M0,20 Q30,30 60,15 T100,20" stroke="#10B981" stroke-width="2.5" stroke-linecap="round"/>
            </svg>
        </div>
        <div class="kpi-card-footer">
            <span class="kpi-trend neutral"><i data-lucide="archive" style="width:13px;height:13px;"></i> Completed</span>
            <span>Reviewed</span>
        </div>
    </div>
</div>

<!-- 3. Segmented Filter Tabs -->
<div class="filter-card">
    <div class="filter-row">
        <div class="segmented-control">
            <a href="<?= BASE_URL ?>applicant/notifications.php?filter=all" class="segment-btn <?= $filter === 'all' ? 'active' : '' ?>">
                All <span class="count-pill"><?= number_format($kpiStats['total_all']) ?></span>
            </a>
            <a href="<?= BASE_URL ?>applicant/notifications.php?filter=unread" class="segment-btn <?= $filter === 'unread' ? 'active' : '' ?>">
                Unread <span class="count-pill"><?= number_format($kpiStats['total_unread']) ?></span>
            </a>
            <a href="<?= BASE_URL ?>applicant/notifications.php?filter=read" class="segment-btn <?= $filter === 'read' ? 'active' : '' ?>">
                Read <span class="count-pill"><?= number_format($kpiStats['total_read']) ?></span>
            </a>
        </div>
    </div>
</div>

<!-- 4. Notification List Card -->
<div class="card" style="box-shadow:var(--shadow-sm);border:1px solid var(--color-border);border-radius:var(--radius-lg);overflow:hidden;">
    <div class="card-body" style="padding:0;">
        <?php if (mysqli_num_rows($notifications) === 0): ?>
            <div class="empty-state" style="padding:56px 20px;text-align:center;">
                <div style="width:52px;height:52px;border-radius:50%;background:var(--color-bg);display:flex;align-items:center;justify-content:center;margin:0 auto 12px;color:var(--color-text-muted);">
                    <i data-lucide="bell-off" style="width:26px;height:26px;"></i>
                </div>
                <div style="font-weight:600;font-size:15px;color:var(--color-text);margin-bottom:4px;">No notifications found</div>
                <div style="font-size:13px;color:var(--color-text-muted);">You're all caught up! New updates on your intellectual property submissions will appear here.</div>
            </div>
        <?php else: ?>
            <?php while ($n = mysqli_fetch_assoc($notifications)): ?>
            <form method="POST" action="<?= BASE_URL ?>applicant/notifications.php" style="margin:0;">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="mark">
                <input type="hidden" name="notification_id" value="<?= (int) $n['notification_id'] ?>">
                <button type="submit"
                   style="display:flex;width:100%;text-align:left;border:none;gap:14px;padding:16px 20px;border-bottom:1px solid var(--color-border);<?= $n['is_read'] ? 'background:var(--color-surface);' : 'background:rgba(16,84,48,0.04);' ?>color:inherit;font-family:inherit;cursor:pointer;transition:background var(--transition-fast);">
                    <div style="width:36px;height:36px;border-radius:50%;background:<?= $n['is_read'] ? 'var(--color-bg)' : 'rgba(16,84,48,0.12)' ?>;display:flex;align-items:center;justify-content:center;color:<?= $n['is_read'] ? 'var(--color-text-muted)' : 'var(--color-primary)' ?>;flex-shrink:0;">
                        <i data-lucide="<?= $n['is_read'] ? 'bell' : 'bell-ring' ?>" style="width:17px;height:17px;"></i>
                    </div>
                    <div style="flex:1;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                            <div style="font-weight:600;font-size:13.5px;color:var(--color-text);">
                                <?= clean($n['title']) ?>
                                <?php if (!$n['is_read']): ?>
                                    <span class="badge badge-info" style="font-size:10.5px;margin-left:6px;padding:2px 6px;">New</span>
                                <?php endif; ?>
                            </div>
                            <span class="tabular" style="font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                                <?= format_date($n['created_at'], 'M d, Y · h:i A') ?>
                            </span>
                        </div>
                        <div style="font-size:13px;color:var(--color-text-muted);line-height:1.5;">
                            <?= clean($n['message']) ?>
                        </div>
                    </div>
                </button>
            </form>
            <?php endwhile; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
