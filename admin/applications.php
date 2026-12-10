<?php
/**
 * admin/applications.php
 * -----------------------------------------------------------------
 * Full institutional list of every IP application in the system.
 *  - Segregated status tabs with live aggregate counts
 *  - Real-time live debounce search (300ms) - manual Filter button removed
 *  - Unified Office/Department filter and table display
 *  - Fixed filing date range validation & portfolio query binding
 *  - Export CSV & Purge All actions
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'Applications';
$currentPage = 'applications';

// ---- Handle delete / clear-all ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int) ($_POST['application_id'] ?? 0);
        delete_application_files($conn, $id);
        $stmt = mysqli_prepare($conn, "DELETE FROM applications WHERE application_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        log_audit($conn, $_SESSION['user_id'], 'delete_application', "Deleted application #$id");
        set_flash('success', 'Application deleted.');
    }

    if ($action === 'clear_all') {
        $confirmPhrase = trim((string) ($_POST['confirm_phrase'] ?? ''));
        $adminPassword = (string) ($_POST['admin_password'] ?? '');
        if ($confirmPhrase !== 'DELETE' || !verify_actor_password($conn, (int) $_SESSION['user_id'], $adminPassword)) {
            log_audit($conn, $_SESSION['user_id'], 'clear_all_applications_denied', 'Blocked bulk application purge due to failed confirmation or password re-authentication');
            set_flash('error', 'Purge aborted: you must type DELETE and confirm your administrator password.');
            redirect('admin/applications.php');
        }
        $ids = mysqli_query($conn, "SELECT application_id FROM applications");
        while ($row = mysqli_fetch_assoc($ids)) {
            delete_application_files($conn, $row['application_id']);
        }
        mysqli_query($conn, "DELETE FROM applications");
        log_audit($conn, $_SESSION['user_id'], 'clear_all_applications', 'Cleared every application in the system (password re-authenticated)');
        set_flash('success', 'All applications have been cleared.');
    }
    redirect('admin/applications.php');
}

// ---- Read filters from the query string ----
$search    = sanitize_input($_GET['q'] ?? '');
$status    = sanitize_input($_GET['status'] ?? '');
$typeId    = (int) ($_GET['type_id'] ?? 0);
$unitParam = sanitize_input($_GET['unit'] ?? '');
if ($unitParam === '' && !empty($_GET['department_id'])) {
    $unitParam = 'd:' . (int) $_GET['department_id'];
} elseif ($unitParam === '' && !empty($_GET['college_id'])) {
    $unitParam = 'c:' . (int) $_GET['college_id'];
}
$dateFrom  = sanitize_input($_GET['date_from'] ?? '');
$dateTo    = sanitize_input($_GET['date_to'] ?? '');
$page      = max(1, (int) ($_GET['page'] ?? 1));
$perPage   = 10;

// Auto-swap filing dates if inverted
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    $tempDate = $dateFrom;
    $dateFrom = $dateTo;
    $dateTo   = $tempDate;
}

// ---- Status segregation counts for tabs and KPI cards ----
$statusCountsQuery = "
    SELECT 
        COUNT(*) AS total_all,
        COALESCE(SUM(status = 'pending'), 0) AS total_pending,
        COALESCE(SUM(status = 'under_review'), 0) AS total_under_review,
        COALESCE(SUM(status = 'evaluated'), 0) AS total_evaluated,
        COALESCE(SUM(status = 'returned'), 0) AS total_returned,
        COALESCE(SUM(status = 'approved'), 0) AS total_approved,
        COALESCE(SUM(status = 'rejected'), 0) AS total_rejected
    FROM applications
";
$statusCountsRes = mysqli_query($conn, $statusCountsQuery);
$statusCounts = mysqli_fetch_assoc($statusCountsRes) ?: [
    'total_all'          => 0,
    'total_pending'      => 0,
    'total_under_review' => 0,
    'total_evaluated'    => 0,
    'total_returned'     => 0,
    'total_approved'     => 0,
    'total_rejected'     => 0
];

// ---- Build the WHERE clause dynamically & safely ----
$where  = [];
$types  = '';
$params = [];

if ($search !== '') {
    $where[] = "(a.tracking_code LIKE ? OR a.title LIKE ? OR u.last_name LIKE ? OR u.first_name LIKE ? OR u.middle_initial LIKE ? OR CONCAT(u.last_name, ', ', u.first_name) LIKE ? OR CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ? OR t.type_name LIKE ? OR a.custom_category LIKE ? OR c.college_name LIKE ? OR c.college_code LIKE ? OR d.department_name LIKE ? OR d.department_code LIKE ?)";
    $like = "%$search%";
    $types .= str_repeat('s', 14);
    for ($i = 0; $i < 14; $i++) {
        $params[] = $like;
    }
}

$validStatuses = ['pending', 'under_review', 'evaluated', 'returned', 'approved', 'rejected'];
if (in_array($status, $validStatuses, true)) {
    $where[] = "a.status = ?";
    $types .= 's';
    $params[] = $status;
}

if ($typeId > 0) {
    $where[] = "a.type_id = ?";
    $types .= 'i';
    $params[] = $typeId;
}

apply_unit_filter($unitParam, 'a', $where, $types, $params);

if ($dateFrom !== '') {
    $where[] = "DATE(a.submitted_at) >= ?";
    $types .= 's';
    $params[] = $dateFrom;
}

if ($dateTo !== '') {
    $where[] = "DATE(a.submitted_at) <= ?";
    $types .= 's';
    $params[] = $dateTo;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// ---- Count total for pagination ----
$countSql = "
    SELECT COUNT(*) AS total
    FROM applications a
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    $whereSql
";
$countStmt = mysqli_prepare($conn, $countSql);
$countResult = bind_execute($countStmt, $types, $params);
$totalRows = mysqli_fetch_assoc($countResult)['total'] ?? 0;
mysqli_stmt_close($countStmt);

$p = paginate($totalRows, $perPage, $page);

// ---- Fetch the page of results ----
$listSql = "
    SELECT a.application_id, a.tracking_code, a.title, a.status, a.submitted_at, a.custom_category,
           t.type_name, ap.applicant_type, u.first_name, u.middle_initial, u.last_name, u.email,
           c.college_name, c.college_code, d.department_name,
           eu.first_name AS eval_first_name, eu.middle_initial AS eval_middle_initial, eu.last_name AS eval_last_name
    FROM applications a
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    LEFT JOIN users eu ON eu.user_id = a.assigned_evaluator_id
    $whereSql
    ORDER BY a.submitted_at DESC
    LIMIT {$p['perPage']} OFFSET {$p['offset']}
";
$listStmt = mysqli_prepare($conn, $listSql);
$applications = bind_execute($listStmt, $types, $params);

// ---- Data for filter dropdowns ----
$types_lookup = mysqli_query($conn, "SELECT type_id, type_name FROM application_types ORDER BY type_name");

// Unified Colleges & Departments options (`c:<id>` & `d:<id>`)
$unitOptions = load_unit_filter_options($conn);
$selectedUnitLabel = '';
foreach ($unitOptions['colleges'] as $cItem) {
    if ($unitParam === 'c:' . $cItem['college_id']) {
        $selectedUnitLabel = $cItem['college_code'] . ' — ' . $cItem['college_name'];
    }
}
foreach ($unitOptions['departments'] as $dItem) {
    if ($unitParam === 'd:' . $dItem['department_id']) {
        $selectedUnitLabel = $dItem['department_name'] . ' (' . $dItem['college_code'] . ')';
    }
}

function qs($overrides = [])
{
    $current = $_GET;
    foreach ($overrides as $k => $v) { $current[$k] = $v; }
    return '?' . http_build_query($current);
}

require_once __DIR__ . '/../includes/header.php';
?>

<!-- 1. Sub-Header Bar -->
<div class="sub-header-bar">
    <div class="sub-header-left">
        <h1>Applications Directory</h1>
        <p>Monitor, review, and organize institutional IP filings across all categories and university departments.</p>
    </div>
    <div class="sub-header-actions">
        <a href="<?= BASE_URL ?>admin/export_csv.php<?= $whereSql ? ('?' . http_build_query($_GET)) : '' ?>" class="btn btn-outline btn-sm" title="Export filtered applications to CSV">
            <i data-lucide="download" style="width:15px;height:15px;"></i>
            Export CSV
        </a>
        <button type="button" class="btn btn-danger btn-sm" data-modal-target="#clearAllModal" aria-haspopup="dialog" title="Purge all applications">
            <i data-lucide="trash-2" style="width:15px;height:15px;"></i>
            Clear All
        </button>
    </div>
</div>

<!-- 2. KPI Summary Grid with Sparklines -->
<div class="kpi-grid" style="margin-bottom:20px;">
    <!-- Total Filings -->
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Total Submissions</span>
            <span class="info-icon" title="All-time registered intellectual property applications">
                <i data-lucide="info" style="width:14px;height:14px;"></i>
            </span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format((int)$statusCounts['total_all']) ?></div>
            <?= render_kpi_sparkline((int)$statusCounts['total_all'], 'primary') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="archive" style="width:13px;height:13px;color:var(--color-primary-600);"></i>
            <span>Master archive count</span>
        </div>
    </div>

    <!-- Pending Intake -->
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Awaiting Review</span>
            <span class="info-icon" title="Applications awaiting formality check or evaluator assignment">
                <i data-lucide="info" style="width:14px;height:14px;"></i>
            </span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format((int)$statusCounts['total_pending']) ?></div>
            <?= render_kpi_sparkline((int)$statusCounts['total_pending'], 'amber') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="alert-circle" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
            <span>Requires office action</span>
        </div>
    </div>

    <!-- In Assessment (Under Review + Evaluated) -->
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>In Assessment</span>
            <span class="info-icon" title="Applications under technical review or substantive evaluation">
                <i data-lucide="info" style="width:14px;height:14px;"></i>
            </span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format((int)($statusCounts['total_under_review'] + $statusCounts['total_evaluated'])) ?></div>
            <?= render_kpi_sparkline((int)($statusCounts['total_under_review'] + $statusCounts['total_evaluated']), 'teal') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="clock" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
            <span>Actively in technical evaluation</span>
        </div>
    </div>

    <!-- Approved / Registered -->
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Approved / Registered</span>
            <span class="info-icon" title="Officially approved and certified intellectual properties">
                <i data-lucide="info" style="width:14px;height:14px;"></i>
            </span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format((int)$statusCounts['total_approved']) ?></div>
            <?= render_kpi_sparkline((int)$statusCounts['total_approved'], 'green') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="check-check" style="width:13px;height:13px;color:var(--color-success);"></i>
            <span>Certified registered assets</span>
        </div>
    </div>
</div>

<!-- 3. Status Segregation Tabs (Recessed Pill Track mirroring maydin.co) -->
<div class="category-pill-tabs" style="margin-bottom:18px;">
    <a href="<?= qs(['status' => '', 'page' => 1]) ?>" class="category-pill <?= empty($status) ? 'active' : '' ?>">
        <span>All</span>
        <span class="count"><?= (int)$statusCounts['total_all'] ?></span>
    </a>
    <a href="<?= qs(['status' => 'pending', 'page' => 1]) ?>" class="category-pill <?= $status === 'pending' ? 'active' : '' ?>">
        <span>Pending</span>
        <span class="count"><?= (int)$statusCounts['total_pending'] ?></span>
    </a>
    <a href="<?= qs(['status' => 'under_review', 'page' => 1]) ?>" class="category-pill <?= $status === 'under_review' ? 'active' : '' ?>">
        <span>Under Review</span>
        <span class="count"><?= (int)$statusCounts['total_under_review'] ?></span>
    </a>
    <a href="<?= qs(['status' => 'evaluated', 'page' => 1]) ?>" class="category-pill <?= $status === 'evaluated' ? 'active' : '' ?>">
        <span>Recommended</span>
        <span class="count"><?= (int)$statusCounts['total_evaluated'] ?></span>
    </a>
    <a href="<?= qs(['status' => 'returned', 'page' => 1]) ?>" class="category-pill <?= $status === 'returned' ? 'active' : '' ?>">
        <span>Revision</span>
        <span class="count"><?= (int)$statusCounts['total_returned'] ?></span>
    </a>
    <a href="<?= qs(['status' => 'approved', 'page' => 1]) ?>" class="category-pill <?= $status === 'approved' ? 'active' : '' ?>">
        <span>Approved</span>
        <span class="count"><?= (int)$statusCounts['total_approved'] ?></span>
    </a>
    <a href="<?= qs(['status' => 'rejected', 'page' => 1]) ?>" class="category-pill <?= $status === 'rejected' ? 'active' : '' ?>">
        <span>Rejected</span>
        <span class="count"><?= (int)$statusCounts['total_rejected'] ?></span>
    </a>
</div>

<!-- 4. Real-time Search & Filter Card (Filter Button Removed) -->
<div class="card" style="margin-bottom:20px;border-radius:var(--radius-lg);">
    <div class="card-body" style="padding:18px 20px;">
        <form method="GET" action="<?= BASE_URL ?>admin/applications.php" id="appsFilterForm">
            <!-- Retain current status when filtering -->
            <?php if (!empty($status)): ?>
                <input type="hidden" name="status" value="<?= clean($status) ?>">
            <?php endif; ?>

            <div class="filter-controls-grid" style="display:grid;grid-template-columns:repeat(12, 1fr);gap:14px;align-items:end;">
                <!-- Live Search Portfolio (Real-time debounce) -->
                <div class="form-group" style="margin-bottom:0;grid-column:span 4;">
                    <label class="form-label-eyebrow" for="portfolioSearchInput">Real-time Portfolio Search</label>
                    <div class="input-icon-wrap has-left-icon">
                        <i data-lucide="search" class="input-icon-left"></i>
                        <input type="text" name="q" id="portfolioSearchInput" class="form-control" 
                               placeholder="Wildcard: Family Name, title, 2026-001, college, email…" 
                               value="<?= clean($search) ?>" autocomplete="off">
                    </div>
                </div>

                <!-- IP Type -->
                <div class="form-group" style="margin-bottom:0;grid-column:span 2;">
                    <label class="form-label-eyebrow" for="filterTypeId">IP Category</label>
                    <select name="type_id" id="filterTypeId" class="form-control form-select">
                        <option value="0">All Categories</option>
                        <?php mysqli_data_seek($types_lookup, 0); while ($t = mysqli_fetch_assoc($types_lookup)): ?>
                            <option value="<?= $t['type_id'] ?>" <?= $typeId === (int)$t['type_id'] ? 'selected' : '' ?>><?= clean($t['type_name']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <!-- Unified College / Office / Department (`c:<id>` & `d:<id>`) -->
                <div class="form-group" style="margin-bottom:0;grid-column:span 3;">
                    <label class="form-label-eyebrow" for="filterDeptId">Office / College / Department</label>
                    <select name="unit" id="filterDeptId" class="form-control form-select">
                        <option value="">All Colleges &amp; Offices</option>
                        <optgroup label="Colleges &amp; University Offices">
                            <?php foreach ($unitOptions['colleges'] as $cItem): $val = 'c:' . $cItem['college_id']; ?>
                                <option value="<?= $val ?>" <?= $unitParam === $val ? 'selected' : '' ?>>
                                    <?= clean($cItem['college_code'] . ' — ' . $cItem['college_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php if (!empty($unitOptions['departments'])): ?>
                        <optgroup label="Specific Academic Departments">
                            <?php foreach ($unitOptions['departments'] as $dItem): $val = 'd:' . $dItem['department_id']; ?>
                                <option value="<?= $val ?>" <?= $unitParam === $val ? 'selected' : '' ?>>
                                    <?= clean($dItem['department_name'] . ' (' . $dItem['college_code'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endif; ?>
                    </select>
                </div>

                <!-- Filing Date Range + Quick Presets -->
                <div class="form-group" style="margin-bottom:0;grid-column:span 3;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;gap:6px;">
                        <label class="form-label-eyebrow" for="filterDateFrom" style="margin-bottom:0;">Filing Date Range</label>
                        <span style="display:inline-flex;gap:6px;font-size:10.5px;">
                            <a href="<?= qs(['date_from' => date('Y-m-01'), 'date_to' => date('Y-m-d'), 'page' => 1]) ?>" style="color:var(--color-primary-600);font-weight:600;">Month</a>
                            <a href="<?= qs(['date_from' => date('Y-01-01'), 'date_to' => date('Y-m-d'), 'page' => 1]) ?>" style="color:var(--color-primary-600);font-weight:600;">Year</a>
                            <?php if ($dateFrom !== '' || $dateTo !== ''): ?>
                                <a href="<?= qs(['date_from' => '', 'date_to' => '', 'page' => 1]) ?>" style="color:#B84718;font-weight:600;">Clear</a>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div style="display:flex;gap:6px;align-items:center;">
                        <input type="date" name="date_from" id="filterDateFrom" class="form-control" value="<?= clean($dateFrom) ?>" title="Start Date" style="font-size:12px;padding:6px 10px;">
                        <span style="color:var(--color-text-subtle);font-weight:600;">&ndash;</span>
                        <input type="date" name="date_to" id="filterDateTo" class="form-control" value="<?= clean($dateTo) ?>" title="End Date" style="font-size:12px;padding:6px 10px;">
                    </div>
                </div>
            </div>

            <!-- Active Filter Badges Bar -->
            <?php 
            $activeFilterCount = ($search !== '' ? 1 : 0)
                + ($typeId > 0 ? 1 : 0)
                + ($unitParam !== '' ? 1 : 0)
                + (($dateFrom !== '' || $dateTo !== '') ? 1 : 0);
            if ($activeFilterCount > 0): 
            ?>
                <div class="active-filter-bar active-filter-chips" style="margin-top:14px;padding-top:12px;border-top:1px solid var(--color-border-subtle);">
                    <span class="active-filter-label" style="font-size:12px;color:var(--color-text-muted);display:inline-flex;align-items:center;gap:6px;font-weight:600;">
                        <i data-lucide="sliders-horizontal" style="width:13px;height:13px;"></i>
                        Filters
                        <span class="filter-count-dot"><?= $activeFilterCount ?></span>
                    </span>
                    <?php if ($search !== ''): ?>
                        <span class="filter-chip">
                            Keyword <strong>&ldquo;<?= clean($search) ?>&rdquo;</strong>
                            <a href="<?= qs(['q' => '', 'page' => 1]) ?>" class="filter-chip-remove" title="Remove keyword filter">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if ($typeId > 0): 
                        mysqli_data_seek($types_lookup, 0);
                        $typeName = 'Category';
                        while ($t = mysqli_fetch_assoc($types_lookup)) {
                            if ((int)$t['type_id'] === $typeId) { $typeName = $t['type_name']; break; }
                        }
                    ?>
                        <span class="filter-chip">
                            Category <strong><?= clean($typeName) ?></strong>
                            <a href="<?= qs(['type_id' => 0, 'page' => 1]) ?>" class="filter-chip-remove" title="Remove category filter">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if ($unitParam !== ''): ?>
                        <span class="filter-chip">
                            Unit <strong><?= clean($selectedUnitLabel ?: $unitParam) ?></strong>
                            <a href="<?= qs(['unit' => '', 'department_id' => '', 'college_id' => '', 'page' => 1]) ?>" class="filter-chip-remove" title="Remove unit filter">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if ($dateFrom !== '' || $dateTo !== ''): ?>
                        <span class="filter-chip">
                            Dates <strong><?= clean($dateFrom ?: 'Any') ?> &ndash; <?= clean($dateTo ?: 'Any') ?></strong>
                            <a href="<?= qs(['date_from' => '', 'date_to' => '', 'page' => 1]) ?>" class="filter-chip-remove" title="Remove date range filter">&times;</a>
                        </span>
                    <?php endif; ?>
                    <a href="<?= BASE_URL ?>admin/applications.php<?= !empty($status) ? '?status=' . urlencode($status) : '' ?>" class="filter-clear-all" style="margin-left:auto;">
                        Clear all
                    </a>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- 5. Applications Data Table -->
<div class="card">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
        <div style="display:flex;align-items:center;gap:10px;">
            <h3>Application Records</h3>
            <span class="badge badge-secondary" style="font-size:11px;"><?= (int) $totalRows ?> Filings Found</span>
        </div>
        <div style="font-size:12px;color:var(--color-text-muted);">
            Showing page <?= (int)$p['currentPage'] ?> of <?= (int)$p['totalPages'] ?>
        </div>
    </div>
    <div class="table-wrap">
        <?php if (mysqli_num_rows($applications) === 0): ?>
            <div class="empty-state">
                <div class="empty-state-icon">
                    <i data-lucide="file-question" style="width:36px;height:36px;color:var(--color-text-subtle);"></i>
                </div>
                <h4>No applications found</h4>
                <p>No applications match your specified search keywords or active filters.</p>
                <a href="<?= BASE_URL ?>admin/applications.php<?= !empty($status) ? '?status=' . urlencode($status) : '' ?>" class="btn btn-outline btn-sm" style="margin-top:10px;">Clear Filters</a>
            </div>
        <?php else: ?>
        <table class="data-table" aria-label="Applications directory">
            <thead>
                <tr>
                    <th scope="col">Tracking Code</th>
                    <th scope="col">Last Name / First M.I.</th>
                    <th scope="col">Office / Department</th>
                    <th scope="col">Role</th>
                    <th scope="col">Category</th>
                    <th scope="col">Evaluator</th>
                    <th scope="col">Status</th>
                    <th scope="col">Filed</th>
                    <th scope="col" style="text-align:right;">Dossier</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($a = mysqli_fetch_assoc($applications)): ?>
                <tr>
                    <td>
                        <a href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $a['application_id'] ?>" class="tracking-chip" style="text-decoration:none;" title="<?= clean($a['title']) ?>">
                            <?= clean($a['tracking_code']) ?>
                        </a>
                    </td>
                    <td>
                        <div style="font-weight:700;font-family:var(--font-mono);font-size:12px;color:var(--color-text);white-space:nowrap;"><?= clean(format_user_row_name($a)) ?></div>
                        <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($a['email']) ?></div>
                    </td>
                    <td>
                        <div style="font-size:12.5px;font-weight:600;color:var(--color-text);">
                            <?= clean($a['department_name'] ?: ($a['college_code'] ?: '—')) ?>
                        </div>
                        <?php if ($a['department_name'] && $a['college_name']): ?>
                            <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($a['college_code']) ?></div>
                        <?php elseif (!empty($a['college_name'])): ?>
                            <div style="font-size:11px;color:var(--color-text-muted);max-width:170px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= clean($a['college_name']) ?>"><?= clean($a['college_name']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge badge-secondary"><?= clean($a['applicant_type'] ?: 'Applicant') ?></span>
                    </td>
                    <td>
                        <span class="badge badge-secondary" style="font-size:11px;">
                            <?= clean(get_application_category_label($a)) ?>
                        </span>
                        <div style="font-size:11px;color:var(--color-text-muted);max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:3px;" title="<?= clean($a['title']) ?>">
                            <?= clean($a['title']) ?>
                        </div>
                    </td>
                    <td style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                        <?= !empty($a['eval_last_name']) ? clean(format_user_row_name($a, 'eval_')) : '<span style="font-family:var(--font-body);color:var(--color-text-subtle);">Unassigned</span>' ?>
                    </td>
                    <td>
                        <span class="badge <?= status_badge_class($a['status']) ?>">
                            <?= status_label($a['status']) ?>
                        </span>
                        <?php if ($a['status'] === 'approved'): ?>
                            <span title="Record is locked in read-only mode" style="margin-left:4px;color:var(--color-success);display:inline-flex;vertical-align:middle;">
                                <i data-lucide="lock" style="width:12px;height:12px;"></i>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                        <?= format_date($a['submitted_at'], 'M d, Y') ?>
                    </td>
                    <td style="text-align:right;white-space:nowrap;">
                        <div style="display:inline-flex;gap:6px;justify-content:flex-end;align-items:center;">
                            <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $a['application_id'] ?>" title="View Dossier">
                                <i data-lucide="eye" style="width:13px;height:13px;"></i>
                                View
                            </a>
                            <form method="POST" data-confirm="Permanently delete this application and all attached PDF documents, evaluations, and status history? This cannot be undone." data-confirm-title="Delete Application" data-confirm-ok="Delete" data-confirm-loading="Deleting…" data-confirm-tone="danger" style="margin:0;display:inline-flex;">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="application_id" value="<?= (int) $a['application_id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete Application" aria-label="Delete application">
                                    <i data-lucide="trash-2" style="width:13px;height:13px;"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- 6. Pagination -->
<?php if ($p['totalPages'] > 1): ?>
<nav class="pagination" style="margin-top:20px;" aria-label="Pagination">
    <?php if ($p['currentPage'] > 1): ?>
        <a href="<?= qs(['page' => $p['currentPage'] - 1]) ?>" class="page-link" title="Previous Page" aria-label="Previous page">&laquo;</a>
    <?php endif; ?>
    <?php for ($i = 1; $i <= $p['totalPages']; $i++): ?>
        <a href="<?= qs(['page' => $i]) ?>" class="<?= $i === $p['currentPage'] ? 'active' : '' ?>"<?= $i === $p['currentPage'] ? ' aria-current="page"' : '' ?>><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($p['currentPage'] < $p['totalPages']): ?>
        <a href="<?= qs(['page' => $p['currentPage'] + 1]) ?>" class="page-link" title="Next Page" aria-label="Next page">&raquo;</a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<!-- 7. Clear All confirmation modal -->
<div class="modal-overlay" id="clearAllModal" role="alertdialog" aria-modal="true" aria-hidden="true" aria-labelledby="clearAllAppsTitle" aria-describedby="clearAllAppsDesc">
    <div class="modal-box modal-sm" role="document">
        <form method="POST">
            <div class="modal-head">
                <div class="modal-head-brand">
                    <div class="modal-icon-tile is-danger" aria-hidden="true">
                        <i data-lucide="alert-triangle" aria-hidden="true" style="width:18px;height:18px;"></i>
                    </div>
                    <div>
                        <div class="modal-eyebrow">Destructive Action</div>
                        <h3 id="clearAllAppsTitle">Purge All Application Records</h3>
                        <p class="modal-subtitle">Irreversible institutional archive purge.</p>
                    </div>
                </div>
                <button type="button" class="modal-close" data-modal-close aria-label="Close modal">
                    <i data-lucide="x" aria-hidden="true" style="width:16px;height:16px;"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="modal-callout is-danger" id="clearAllAppsDesc">
                    This will permanently purge <strong>every application</strong> in the system—including all associated technical disclosures, evaluations, and audit status histories. This action <strong>cannot</strong> be undone.
                </div>
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="clear_all">
                <div class="form-group">
                    <label class="form-label" for="clearAllAppsConfirmInput">
                        Type <strong style="color:var(--color-danger);font-family:var(--font-mono);">DELETE</strong> to authorize purge <span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <div class="input-icon-wrap has-left-icon">
                        <i data-lucide="shield-alert" aria-hidden="true" class="input-icon-left" style="color:var(--color-danger);"></i>
                        <input type="text" name="confirm_phrase" id="clearAllAppsConfirmInput" class="form-control" autocomplete="off" spellcheck="false" autocapitalize="characters" data-reset-on-close required
                               placeholder="Type DELETE in uppercase" aria-describedby="clearAllAppsDesc" style="font-family:var(--font-mono);font-weight:700;letter-spacing:0.05em;">
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="clearAllAppsPasswordInput">
                        Confirm Administrator Password <span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <div class="input-icon-wrap has-left-icon">
                        <i data-lucide="lock" aria-hidden="true" class="input-icon-left"></i>
                        <input type="password" name="admin_password" id="clearAllAppsPasswordInput" class="form-control" autocomplete="current-password" data-reset-on-close required placeholder="Enter your current password">
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <span class="modal-kbd-hint" aria-hidden="true"><kbd>Esc</kbd> cancel</span>
                <div class="modal-foot-actions">
                    <button type="button" class="btn btn-outline btn-sm" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm" id="clearAllAppsSubmitBtn" disabled data-loading-text="Purging…">
                        <i data-lucide="trash-2" aria-hidden="true" style="width:14px;height:14px;"></i>
                        Confirm Purge
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    // Purge confirmation + password re-auth gate
    function syncAppsPurgeBtn() {
        const phraseOk = (document.getElementById('clearAllAppsConfirmInput')?.value.trim() || '') === 'DELETE';
        const pwOk     = (document.getElementById('clearAllAppsPasswordInput')?.value || '').length > 0;
        const btn      = document.getElementById('clearAllAppsSubmitBtn');
        if (btn) btn.disabled = !(phraseOk && pwOk);
    }
    document.getElementById('clearAllAppsConfirmInput')?.addEventListener('input', syncAppsPurgeBtn);
    document.getElementById('clearAllAppsPasswordInput')?.addEventListener('input', syncAppsPurgeBtn);

    // Real-time Live Debounce Search (300ms) without needing a Filter button
    const searchInput = document.getElementById('portfolioSearchInput');
    const filterForm = document.getElementById('appsFilterForm');
    let searchDebounceTimer = null;

    if (searchInput && filterForm) {
        searchInput.addEventListener('input', function () {
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(function () {
                filterForm.submit();
            }, 300);
        });
    }

    // Auto-filter immediately upon dropdown change
    ['filterTypeId', 'filterDeptId', 'filterDateFrom', 'filterDateTo'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el && filterForm) {
            el.addEventListener('change', function () {
                filterForm.submit();
            });
        }
    });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
