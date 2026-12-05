<?php
/**
 * evaluator/dashboard.php
 * -----------------------------------------------------------------
 * Technical Evaluator Applications Dashboard (v3.5):
 *  - Visually unified with Staff Dashboard (.dash-hero, active KPI
 *    indicators, workload progress bar, next-pending spotlight,
 *    category filter dropdown, SQL column sorting w/ aria-sort,
 *    live search w/ subtle loading bar, exact 9-column table).
 *  - Strictly scoped to assigned_evaluator_id = $_SESSION['user_id'].
 *  - Examination charts remain in evaluator/reports.php.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Technical Evaluator']);

$pageTitle   = 'Dashboard';
$currentPage = 'dashboard';

$uid = (int) $_SESSION['user_id'];

$pending  = (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM applications WHERE assigned_evaluator_id = $uid AND status = 'under_review'"))['c'] ?? 0);
$approved = (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM evaluations WHERE evaluator_id = $uid AND decision = 'approved'"))['c'] ?? 0);
$rejected = (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM evaluations WHERE evaluator_id = $uid AND decision = 'rejected'"))['c'] ?? 0);
$returned = (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM evaluations WHERE evaluator_id = $uid AND decision = 'returned'"))['c'] ?? 0);

$tabCounts = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT
        COUNT(*) AS all_c,
        COALESCE(SUM(status = 'under_review'), 0) AS review_c,
        COALESCE(SUM(status = 'evaluated'), 0) AS eval_c,
        COALESCE(SUM(status = 'returned'), 0) AS ret_c,
        COALESCE(SUM(status = 'approved'), 0) AS app_c,
        COALESCE(SUM(status = 'rejected'), 0) AS rej_c
    FROM applications
    WHERE assigned_evaluator_id = $uid
")) ?: ['all_c' => 0, 'review_c' => 0, 'eval_c' => 0, 'ret_c' => 0, 'app_c' => 0, 'rej_c' => 0];

$totalAssigned = (int) ($tabCounts['all_c'] ?? 0);
$completedAssigned = max(0, $totalAssigned - (int) ($tabCounts['review_c'] ?? 0));

// Active categories dropdown
$catOptions = [];
$catRes = @mysqli_query($conn, "SELECT type_id, type_name FROM application_types WHERE is_active = 1 ORDER BY type_name ASC");
while ($catRes && ($cr = mysqli_fetch_assoc($catRes))) {
    $catOptions[] = $cr;
}

// Next oldest pending application spotlight (only when $pending > 0)
$nextPendingRow = null;
if ($pending > 0) {
    $npStmt = mysqli_prepare($conn, "
        SELECT a.application_id, a.tracking_code, a.title, a.submitted_at, a.custom_category,
               t.type_name, u.first_name, u.middle_initial, u.last_name, c.college_code
        FROM applications a
        JOIN applicants ap ON ap.applicant_id = a.applicant_id
        JOIN users u ON u.user_id = ap.user_id
        JOIN application_types t ON t.type_id = a.type_id
        LEFT JOIN colleges c ON c.college_id = a.college_id
        WHERE a.assigned_evaluator_id = ? AND a.status = 'under_review'
        ORDER BY a.submitted_at ASC
        LIMIT 1
    ");
    mysqli_stmt_bind_param($npStmt, 'i', $uid);
    mysqli_stmt_execute($npStmt);
    $nextPendingRow = mysqli_fetch_assoc(mysqli_stmt_get_result($npStmt)) ?: null;
    mysqli_stmt_close($npStmt);
}

$filterStatus = sanitize_input($_GET['status'] ?? '');
$filterType   = (int) ($_GET['type'] ?? 0);
$search       = sanitize_input($_GET['q'] ?? '');
$sortKey      = sanitize_input($_GET['sort'] ?? 'priority');
$allowedTabs  = ['under_review', 'evaluated', 'returned', 'approved', 'rejected'];
if (!in_array($filterStatus, $allowedTabs, true)) {
    $filterStatus = '';
}

$sortSqlMap = [
    'priority'   => "(a.status = 'under_review') DESC, a.submitted_at DESC",
    'filed_desc' => 'a.submitted_at DESC',
    'filed_asc'  => 'a.submitted_at ASC',
    'code_desc'  => 'a.tracking_code DESC',
    'code_asc'   => 'a.tracking_code ASC',
    'name_asc'   => 'u.last_name ASC, u.first_name ASC',
    'name_desc'  => 'u.last_name DESC, u.first_name DESC',
    'status_asc' => "FIELD(a.status,'under_review','evaluated','returned','approved','rejected','pending') ASC, a.submitted_at DESC",
];
if (!isset($sortSqlMap[$sortKey])) {
    $sortKey = 'priority';
}
$orderBySql = $sortSqlMap[$sortKey];

$where = ['a.assigned_evaluator_id = ?'];
$types = 'i';
$params = [$uid];
if ($filterStatus !== '') {
    $where[] = 'a.status = ?';
    $types .= 's';
    $params[] = $filterStatus;
}
if ($filterType > 0) {
    $where[] = 'a.type_id = ?';
    $types .= 'i';
    $params[] = $filterType;
}
if ($search !== '') {
    $where[] = "(a.tracking_code LIKE ? OR a.title LIKE ? OR u.last_name LIKE ? OR u.first_name LIKE ? OR t.type_name LIKE ? OR c.college_name LIKE ? OR c.college_code LIKE ?)";
    $like = "%$search%";
    $types .= 'sssssss';
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$qStmt = mysqli_prepare($conn, "
    SELECT a.application_id, a.tracking_code, a.title, a.status, a.submitted_at, a.custom_category,
           t.type_name, ap.applicant_type, u.first_name, u.middle_initial, u.last_name, u.email,
           c.college_code, c.college_name, d.department_name,
           eu.first_name AS eval_first_name, eu.middle_initial AS eval_middle_initial, eu.last_name AS eval_last_name
    FROM applications a
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    LEFT JOIN users eu ON eu.user_id = a.assigned_evaluator_id
    $whereSql
    ORDER BY {$orderBySql}
    LIMIT 20
");
$queue = bind_execute($qStmt, $types, $params);
$hasActiveFilters = ($filterStatus !== '' || $filterType > 0 || $search !== '');

function ev_qs($overrides = [])
{
    $cur = [];
    if (!empty($_GET['status'])) $cur['status'] = $_GET['status'];
    if (!empty($_GET['type']))   $cur['type']   = (int) $_GET['type'];
    if (!empty($_GET['q']))      $cur['q']      = $_GET['q'];
    if (!empty($_GET['sort']) && $_GET['sort'] !== 'priority') $cur['sort'] = $_GET['sort'];
    foreach ($overrides as $k => $v) {
        if ($v === '' || $v === null || ($k === 'sort' && $v === 'priority') || ($k === 'type' && (int) $v <= 0)) unset($cur[$k]);
        else $cur[$k] = $v;
    }
    return $cur ? ('?' . http_build_query($cur)) : 'dashboard.php';
}

function ev_sort_meta(string $currentSort, string $ascKey, string $descKey): array
{
    if ($currentSort === $ascKey)  return ['next' => $descKey, 'aria' => 'ascending',  'sym' => '↑', 'active' => true];
    if ($currentSort === $descKey) return ['next' => $ascKey,  'aria' => 'descending', 'sym' => '↓', 'active' => true];
    return ['next' => $ascKey, 'aria' => 'none', 'sym' => '↕', 'active' => false];
}

$evSegs = [
    ['key' => 'under_review', 'label' => 'Awaiting Review', 'count' => (int) $tabCounts['review_c'], 'color' => '#648B76'],
    ['key' => 'evaluated',    'label' => 'Recommended',     'count' => (int) $tabCounts['eval_c'],   'color' => '#2E6F50'],
    ['key' => 'returned',     'label' => 'Revision',        'count' => (int) $tabCounts['ret_c'],    'color' => '#D9622B'],
    ['key' => 'approved',     'label' => 'Approved',        'count' => (int) $tabCounts['app_c'],    'color' => '#105430'],
    ['key' => 'rejected',     'label' => 'Rejected',        'count' => (int) $tabCounts['rej_c'],    'color' => '#9E534B'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- 1. Unified Dashboard Header -->
<div class="dash-hero">
    <div>
        <div class="dash-eyebrow">Technical Examiner Workspace</div>
        <h1 class="dash-title">Assigned IP Applications</h1>
        <p class="dash-subtitle">
            Inspect technical disclosures inline, cite RA 8293 references, and issue formal recommendations
            &middot; <strong class="tabular"><?= number_format($totalAssigned) ?></strong> assigned dossier<?= $totalAssigned === 1 ? '' : 's' ?>
        </p>
    </div>
    <div class="dash-actions">
        <a href="<?= BASE_URL ?>evaluator/reports.php" class="btn btn-outline btn-sm">
            <i data-lucide="bar-chart-3" style="width:15px;height:15px;"></i>
            <span>Analytics &amp; Reports</span>
        </a>
        <a href="<?= BASE_URL ?>evaluator/evaluations.php" class="btn btn-primary btn-sm">
            <i data-lucide="clipboard-check" style="width:15px;height:15px;"></i>
            <span>Full Docket (<?= $pending ?>)</span>
        </a>
    </div>
</div>

<!-- 2. 4 Neutral KPI Cards with Active State -->
<div class="kpi-grid" style="margin-bottom:14px;">
    <a href="<?= ev_qs(['status' => 'under_review']) ?>" class="kpi-card<?= $filterStatus === 'under_review' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;" data-ev-nav>
        <div class="kpi-card-header">
            <span>Awaiting Evaluation</span>
            <span class="info-icon" title="Applications assigned to you needing examination"><i data-lucide="clock" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($pending) ?></div>
            <?= render_kpi_sparkline($pending, 'amber') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="clock" style="width:13px;height:13px;color:var(--color-accent-600);"></i>
            <span>Action required</span>
        </div>
    </a>

    <a href="<?= ev_qs(['status' => 'evaluated']) ?>" class="kpi-card<?= $filterStatus === 'evaluated' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;" data-ev-nav>
        <div class="kpi-card-header">
            <span>Recommended Approval</span>
            <span class="info-icon" title="Evaluations you recommended for approval"><i data-lucide="check-check" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($approved) ?></div>
            <?= render_kpi_sparkline($approved, 'green') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="check-check" style="width:13px;height:13px;color:var(--color-primary-600);"></i>
            <span>Forwarded to Staff / Admin</span>
        </div>
    </a>

    <a href="<?= ev_qs(['status' => 'returned']) ?>" class="kpi-card<?= $filterStatus === 'returned' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;" data-ev-nav>
        <div class="kpi-card-header">
            <span>Returned for Revision</span>
            <span class="info-icon" title="Applications returned for applicant revisions"><i data-lucide="rotate-ccw" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($returned) ?></div>
            <?= render_kpi_sparkline($returned, 'orange') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="rotate-ccw" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
            <span>Revisions requested</span>
        </div>
    </a>

    <a href="<?= ev_qs(['status' => 'rejected']) ?>" class="kpi-card<?= $filterStatus === 'rejected' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;" data-ev-nav>
        <div class="kpi-card-header">
            <span>Disqualified / Rejected</span>
            <span class="info-icon" title="Applications that did not meet statutory criteria"><i data-lucide="x-circle" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($rejected) ?></div>
            <?= render_kpi_sparkline($rejected, 'red') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="x-circle" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
            <span>Non-favorable findings</span>
        </div>
    </a>
</div>

<!-- 3. Live Workload Progress Strip -->
<?php if ($totalAssigned > 0): ?>
<div class="dash-pipeline-card" aria-label="My examination workload progress">
    <div class="dash-pipeline-top">
        <span class="dash-pipeline-title">My Examination Workload</span>
        <span class="dash-pipeline-meta tabular">
            <?= number_format($completedAssigned) ?> of <?= number_format($totalAssigned) ?> reviewed &middot; <?= number_format($pending) ?> awaiting action
        </span>
    </div>
    <div class="dash-pipeline-bar" role="img" aria-label="Status breakdown of <?= $totalAssigned ?> assigned dossiers">
        <?php foreach ($evSegs as $seg):
            if ($seg['count'] <= 0) continue;
            $pct = round(($seg['count'] / $totalAssigned) * 100, 2);
        ?>
            <div class="dash-pipe-seg" style="width:<?= $pct ?>%;background:<?= $seg['color'] ?>;" title="<?= clean($seg['label']) ?>: <?= $seg['count'] ?> (<?= $pct ?>%)"></div>
        <?php endforeach; ?>
    </div>
    <div class="dash-pipeline-legend">
        <?php foreach ($evSegs as $seg): ?>
            <a href="<?= ev_qs(['status' => $seg['key']]) ?>" class="dash-legend-item" data-ev-nav>
                <span class="dash-legend-dot" style="background:<?= $seg['color'] ?>;"></span>
                <span><?= clean($seg['label']) ?></span>
                <strong class="tabular" style="font-family:var(--font-mono);color:var(--color-text);"><?= $seg['count'] ?></strong>
            </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- 4. Next Pending Evaluation Spotlight (when >= 1 awaits review) -->
<?php if ($nextPendingRow): ?>
<section class="dash-spotlight" aria-label="Next pending evaluation">
    <div style="padding:14px 20px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:14px;">
        <div style="min-width:0;flex:1;">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;flex-wrap:wrap;">
                <span style="font-family:var(--font-mono);font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:0.07em;color:var(--color-accent-600);">Up Next in Queue</span>
                <span class="tracking-chip"><?= clean($nextPendingRow['tracking_code']) ?></span>
                <span class="badge badge-secondary"><?= clean(get_application_category_label($nextPendingRow)) ?></span>
            </div>
            <div style="font-size:14.5px;font-weight:700;color:var(--color-text);"><?= clean($nextPendingRow['title']) ?></div>
            <div style="font-size:12px;color:var(--color-text-muted);margin-top:2px;">
                Inventor: <span style="font-family:var(--font-mono);font-weight:600;"><?= clean(format_user_row_name($nextPendingRow)) ?></span>
                <?= !empty($nextPendingRow['college_code']) ? ' &middot; ' . clean($nextPendingRow['college_code']) : '' ?>
                &middot; Filed <?= format_date($nextPendingRow['submitted_at'], 'M d, Y') ?>
            </div>
        </div>
        <a href="<?= BASE_URL ?>evaluator/evaluation_view.php?id=<?= (int) $nextPendingRow['application_id'] ?>" class="btn btn-primary btn-sm">
            <i data-lucide="file-check" style="width:14px;height:14px;"></i>
            <span>Start Evaluation</span>
        </a>
    </div>
</section>
<?php endif; ?>

<!-- 5. Unified Toolbar: Status Tabs + Category Dropdown + Sort + Live Search -->
<div class="dash-toolbar">
    <div class="dash-toolbar-row">
        <div class="category-pill-tabs" role="tablist" aria-label="Filter assigned applications by status">
            <a href="<?= ev_qs(['status' => '']) ?>" class="category-pill <?= $filterStatus === '' ? 'active' : '' ?>" data-ev-nav>
                <span>All Assigned</span><span class="count"><?= (int) $tabCounts['all_c'] ?></span>
            </a>
            <a href="<?= ev_qs(['status' => 'under_review']) ?>" class="category-pill <?= $filterStatus === 'under_review' ? 'active' : '' ?>" data-ev-nav>
                <span>Awaiting Review</span><span class="count"><?= (int) $tabCounts['review_c'] ?></span>
            </a>
            <a href="<?= ev_qs(['status' => 'evaluated']) ?>" class="category-pill <?= $filterStatus === 'evaluated' ? 'active' : '' ?>" data-ev-nav>
                <span>Recommended</span><span class="count"><?= (int) $tabCounts['eval_c'] ?></span>
            </a>
            <a href="<?= ev_qs(['status' => 'returned']) ?>" class="category-pill <?= $filterStatus === 'returned' ? 'active' : '' ?>" data-ev-nav>
                <span>Revision</span><span class="count"><?= (int) $tabCounts['ret_c'] ?></span>
            </a>
            <a href="<?= ev_qs(['status' => 'approved']) ?>" class="category-pill <?= $filterStatus === 'approved' ? 'active' : '' ?>" data-ev-nav>
                <span>Approved</span><span class="count"><?= (int) $tabCounts['app_c'] ?></span>
            </a>
            <a href="<?= ev_qs(['status' => 'rejected']) ?>" class="category-pill <?= $filterStatus === 'rejected' ? 'active' : '' ?>" data-ev-nav>
                <span>Rejected</span><span class="count"><?= (int) $tabCounts['rej_c'] ?></span>
            </a>
        </div>

        <form method="GET" action="<?= BASE_URL ?>evaluator/dashboard.php" id="evDashSearchForm" class="dash-filter-form">
            <?php if ($filterStatus !== ''): ?><input type="hidden" name="status" value="<?= clean($filterStatus) ?>"><?php endif; ?>

            <select name="type" class="dash-select" id="evTypeFilter" aria-label="Filter by application category">
                <option value="">All Categories</option>
                <?php foreach ($catOptions as $co): ?>
                    <option value="<?= (int) $co['type_id'] ?>" <?= $filterType === (int) $co['type_id'] ? 'selected' : '' ?>>
                        <?= clean($co['type_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="sort" class="dash-select" id="evSortFilter" aria-label="Sort assigned applications">
                <option value="priority" <?= $sortKey === 'priority' ? 'selected' : '' ?>>Sort: Awaiting First</option>
                <option value="filed_desc" <?= $sortKey === 'filed_desc' ? 'selected' : '' ?>>Sort: Newest Filed</option>
                <option value="filed_asc" <?= $sortKey === 'filed_asc' ? 'selected' : '' ?>>Sort: Oldest Filed</option>
                <option value="code_asc" <?= $sortKey === 'code_asc' ? 'selected' : '' ?>>Sort: Code (A–Z)</option>
                <option value="name_asc" <?= $sortKey === 'name_asc' ? 'selected' : '' ?>>Sort: Applicant (A–Z)</option>
                <option value="status_asc" <?= $sortKey === 'status_asc' ? 'selected' : '' ?>>Sort: Status Stage</option>
            </select>

            <div class="staff-search-input-wrap" style="min-width:210px;">
                <i data-lucide="search" class="staff-search-icon"></i>
                <input type="search" name="q" id="evDashSearchInput" class="staff-search-input" value="<?= clean($search) ?>" placeholder="Search code, title, inventor..." autocomplete="off" aria-label="Search assigned applications">
                <?php if ($search !== ''): ?>
                    <a href="<?= ev_qs(['q' => '']) ?>" class="staff-search-clear" title="Clear search" data-ev-nav>&times;</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- 6. Assigned Applications Table (Exact 9-Column Format) -->
<?php
$eCode   = ev_sort_meta($sortKey, 'code_asc', 'code_desc');
$eName   = ev_sort_meta($sortKey, 'name_asc', 'name_desc');
$eFiled  = ev_sort_meta($sortKey, 'filed_asc', 'filed_desc');
$eStatus = ['next' => 'status_asc', 'aria' => $sortKey === 'status_asc' ? 'ascending' : 'none', 'sym' => $sortKey === 'status_asc' ? '↑' : '↕', 'active' => $sortKey === 'status_asc'];
?>
<div class="card dash-table-card" id="evTableCard">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;padding:15px 20px;flex-wrap:wrap;gap:10px;">
        <div style="display:flex;align-items:center;gap:10px;">
            <h2 style="margin:0;font-size:15px;font-weight:700;">Evaluation Docket</h2>
            <span class="badge badge-secondary tabular" style="font-size:11px;"><?= mysqli_num_rows($queue) ?> shown</span>
        </div>
        <div style="display:flex;align-items:center;gap:10px;">
            <?php if ($hasActiveFilters): ?>
                <a href="<?= BASE_URL ?>evaluator/dashboard.php" class="filter-clear-all" data-ev-nav>Clear filters</a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>evaluator/evaluations.php" class="btn btn-outline btn-sm">
                View All <i data-lucide="arrow-right" style="width:13px;height:13px;"></i>
            </a>
        </div>
    </div>
    <div class="table-wrap">
        <?php if (mysqli_num_rows($queue) === 0): ?>
            <div class="dash-empty">
                <div class="dash-empty-icon">
                    <i data-lucide="check-circle-2" style="width:22px;height:22px;color:var(--color-primary-600);"></i>
                </div>
                <h3 style="margin:0 0 6px;font-size:15px;color:var(--color-text);">
                    <?= $hasActiveFilters ? 'No matching assigned dossiers' : 'Your queue is caught up' ?>
                </h3>
                <p style="margin:0 0 14px;color:var(--color-text-muted);font-size:13px;">
                    <?= $hasActiveFilters ? 'Try resetting your status tab, category, or search term.' : 'Nothing is assigned to your examination docket right now.' ?>
                </p>
                <?php if ($hasActiveFilters): ?>
                    <a href="<?= BASE_URL ?>evaluator/dashboard.php" class="btn btn-outline btn-sm" data-ev-nav>Show All Assigned</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th aria-sort="<?= $eCode['aria'] ?>">
                        <a href="<?= ev_qs(['sort' => $eCode['next']]) ?>" class="th-sort-link<?= $eCode['active'] ? ' is-sorted' : '' ?>" data-ev-nav>
                            Tracking Code <span class="th-sort-ind" aria-hidden="true"><?= $eCode['sym'] ?></span>
                        </a>
                    </th>
                    <th aria-sort="<?= $eName['aria'] ?>">
                        <a href="<?= ev_qs(['sort' => $eName['next']]) ?>" class="th-sort-link<?= $eName['active'] ? ' is-sorted' : '' ?>" data-ev-nav>
                            Last Name / First M.I. <span class="th-sort-ind" aria-hidden="true"><?= $eName['sym'] ?></span>
                        </a>
                    </th>
                    <th>Office / Department</th>
                    <th>Role</th>
                    <th>Category</th>
                    <th>Evaluator</th>
                    <th aria-sort="<?= $eStatus['aria'] ?>">
                        <a href="<?= ev_qs(['sort' => $eStatus['next']]) ?>" class="th-sort-link<?= $eStatus['active'] ? ' is-sorted' : '' ?>" data-ev-nav>
                            Status <span class="th-sort-ind" aria-hidden="true"><?= $eStatus['sym'] ?></span>
                        </a>
                    </th>
                    <th aria-sort="<?= $eFiled['aria'] ?>">
                        <a href="<?= ev_qs(['sort' => $eFiled['next']]) ?>" class="th-sort-link<?= $eFiled['active'] ? ' is-sorted' : '' ?>" data-ev-nav>
                            Filed <span class="th-sort-ind" aria-hidden="true"><?= $eFiled['sym'] ?></span>
                        </a>
                    </th>
                    <th style="text-align:right;">Dossier</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($a = mysqli_fetch_assoc($queue)): ?>
                <tr>
                    <td><a href="<?= BASE_URL ?>evaluator/evaluation_view.php?id=<?= (int) $a['application_id'] ?>" class="tracking-chip" style="text-decoration:none;" title="<?= clean($a['title']) ?>"><?= clean($a['tracking_code']) ?></a></td>
                    <td>
                        <div style="font-family:var(--font-mono);font-size:12px;font-weight:700;color:var(--color-text);white-space:nowrap;"><?= clean(format_user_row_name($a)) ?></div>
                        <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($a['email']) ?></div>
                    </td>
                    <td>
                        <div style="font-size:12.5px;font-weight:600;color:var(--color-text);"><?= clean($a['department_name'] ?: ($a['college_code'] ?: '—')) ?></div>
                        <?php if (!empty($a['college_name']) && !empty($a['department_name'])): ?>
                            <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($a['college_code']) ?></div>
                        <?php elseif (!empty($a['college_name'])): ?>
                            <div style="font-size:11px;color:var(--color-text-muted);max-width:165px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= clean($a['college_name']) ?>"><?= clean($a['college_name']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge badge-secondary"><?= clean($a['applicant_type'] ?: 'Applicant') ?></span></td>
                    <td>
                        <span class="badge badge-secondary"><?= clean(get_application_category_label($a)) ?></span>
                        <div style="font-size:11px;color:var(--color-text-muted);max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:3px;" title="<?= clean($a['title']) ?>"><?= clean($a['title']) ?></div>
                    </td>
                    <td style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                        <?= !empty($a['eval_last_name']) ? clean(format_user_row_name($a, 'eval_')) : 'Assigned (You)' ?>
                    </td>
                    <td><span class="badge <?= status_badge_class($a['status']) ?>"><?= status_label($a['status']) ?></span></td>
                    <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;"><?= format_date($a['submitted_at'], 'M d, Y') ?></td>
                    <td style="text-align:right;white-space:nowrap;">
                        <?php if ($a['status'] === 'under_review'): ?>
                            <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>evaluator/evaluation_view.php?id=<?= (int) $a['application_id'] ?>">
                                <i data-lucide="file-check" style="width:13px;height:13px;"></i> Evaluate
                            </a>
                        <?php else: ?>
                            <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>evaluator/evaluation_view.php?id=<?= (int) $a['application_id'] ?>">
                                <i data-lucide="eye" style="width:13px;height:13px;"></i> View
                            </a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var frm = document.getElementById('evDashSearchForm');
    var inp = document.getElementById('evDashSearchInput');
    var typeSel = document.getElementById('evTypeFilter');
    var sortSel = document.getElementById('evSortFilter');
    var card = document.getElementById('evTableCard');
    var markLoading = function () { if (card) card.classList.add('is-loading'); };

    if (inp && frm) {
        var t;
        inp.addEventListener('input', function () {
            clearTimeout(t);
            t = setTimeout(function () { markLoading(); frm.submit(); }, 320);
        });
    }
    if (typeSel && frm) typeSel.addEventListener('change', function () { markLoading(); frm.submit(); });
    if (sortSel && frm) sortSel.addEventListener('change', function () { markLoading(); frm.submit(); });
    document.querySelectorAll('[data-ev-nav]').forEach(function (a) {
        a.addEventListener('click', markLoading);
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
