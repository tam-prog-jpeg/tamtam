<?php
/**
 * admin/dashboard.php
 * -----------------------------------------------------------------
 * Consolidated Staff / Administrator Applications Dashboard (v3.5):
 *  - Unified .dash-hero hierarchy (semantic h1), live KPI cards with
 *    active state indicators, real-data pipeline distribution bar,
 *    Awaiting Sign-Off spotlight (when > 0), category filter dropdown,
 *    SQL-backed column sorting (aria-sort), live 320ms wildcard search,
 *    table loading bar, and exact 9-column table order.
 *  - All Chart.js analytics graphs remain in admin/reports.php.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'Dashboard';
$currentPage = 'dashboard';

// ---- 1. Live Status & Account Counters ----
$statusRow = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'pending'), 0) AS pending,
        COALESCE(SUM(status = 'under_review'), 0) AS under_review,
        COALESCE(SUM(status = 'evaluated'), 0) AS evaluated,
        COALESCE(SUM(status = 'returned'), 0) AS returned,
        COALESCE(SUM(status = 'approved'), 0) AS approved,
        COALESCE(SUM(status = 'rejected'), 0) AS rejected,
        COALESCE(SUM(assigned_evaluator_id IS NULL AND status IN ('pending','under_review')), 0) AS unassigned_active
    FROM applications
")) ?: [];

$kpiTotal          = (int) ($statusRow['total'] ?? 0);
$kpiPending        = (int) ($statusRow['pending'] ?? 0);
$kpiUnderReview    = (int) ($statusRow['under_review'] ?? 0);
$kpiEvaluated      = (int) ($statusRow['evaluated'] ?? 0);
$kpiReturned       = (int) ($statusRow['returned'] ?? 0);
$kpiApproved       = (int) ($statusRow['approved'] ?? 0);
$kpiRejected       = (int) ($statusRow['rejected'] ?? 0);
$kpiUnassigned     = (int) ($statusRow['unassigned_active'] ?? 0);

$applicantRoleId = get_role_id($conn, ROLE_APPLICANT);
$hasSoftDelDash  = ensure_user_soft_delete_columns($conn);
$dashDelClause   = $hasSoftDelDash ? ' AND deleted_at IS NULL' : '';
$unverifiedCount = (int) (mysqli_fetch_assoc(mysqli_query(
    $conn,
    "SELECT COUNT(*) AS c FROM users WHERE role_id = {$applicantRoleId} AND is_verified = 0{$dashDelClause}"
))['c'] ?? 0);

$totalApplicantsSql = $hasSoftDelDash
    ? "SELECT COUNT(*) AS c FROM applicants ap JOIN users u ON u.user_id = ap.user_id WHERE u.deleted_at IS NULL"
    : "SELECT COUNT(*) AS c FROM applicants";
$totalApplicants = (int) (mysqli_fetch_assoc(mysqli_query($conn, $totalApplicantsSql))['c'] ?? 0);

// Live active application categories for filter dropdown
$catOptions = [];
$catRes = @mysqli_query($conn, "SELECT type_id, type_name FROM application_types WHERE is_active = 1 ORDER BY type_name ASC");
while ($catRes && ($cr = mysqli_fetch_assoc($catRes))) {
    $catOptions[] = $cr;
}

// Compact 6-month filing rhythm for Total KPI sparkline
$sparkPoints = [0, 0, 0, 0, 0, 0];
$sparkIdx = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-$i months", strtotime(date('Y-m-01'))));
    $sparkIdx[$ym] = 5 - $i;
}
$spRes = @mysqli_query($conn, "
    SELECT DATE_FORMAT(submitted_at, '%Y-%m') AS ym, COUNT(*) AS c
    FROM applications
    WHERE submitted_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY ym
");
while ($spRes && ($sr = mysqli_fetch_assoc($spRes))) {
    if (isset($sparkIdx[$sr['ym']])) {
        $sparkPoints[$sparkIdx[$sr['ym']]] = (int) $sr['c'];
    }
}

// ---- 2. Awaiting Final Approval Spotlight Queue (only rendered when > 0) ----
$approvalQueueRows = [];
if ($kpiEvaluated > 0) {
    $aqRes = mysqli_query($conn, "
        SELECT a.application_id, a.tracking_code, a.title, a.submitted_at, a.custom_category,
               t.type_name, u.first_name, u.middle_initial, u.last_name,
               c.college_code,
               eu.first_name AS eval_first_name, eu.middle_initial AS eval_middle_initial, eu.last_name AS eval_last_name
        FROM applications a
        JOIN applicants ap ON ap.applicant_id = a.applicant_id
        JOIN users u ON u.user_id = ap.user_id
        JOIN application_types t ON t.type_id = a.type_id
        LEFT JOIN colleges c ON c.college_id = a.college_id
        LEFT JOIN users eu ON eu.user_id = a.assigned_evaluator_id
        WHERE a.status = 'evaluated'
        ORDER BY a.updated_at ASC
        LIMIT 5
    ");
    while ($aqRes && ($r = mysqli_fetch_assoc($aqRes))) {
        $approvalQueueRows[] = $r;
    }
}

// ---- 3. Main Dashboard Applications Query (Status + Category + Search + Sort + Paging) ----
$filterStatus = sanitize_input($_GET['status'] ?? '');
$filterType   = (int) ($_GET['type'] ?? 0);
$search       = sanitize_input($_GET['q'] ?? '');
$sortKey      = sanitize_input($_GET['sort'] ?? 'filed_desc');
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 10;

$validStatuses = ['pending', 'under_review', 'evaluated', 'returned', 'approved', 'rejected'];
if (!in_array($filterStatus, $validStatuses, true)) {
    $filterStatus = '';
}

$sortSqlMap = [
    'filed_desc' => 'a.submitted_at DESC',
    'filed_asc'  => 'a.submitted_at ASC',
    'code_desc'  => 'a.tracking_code DESC',
    'code_asc'   => 'a.tracking_code ASC',
    'name_asc'   => 'u.last_name ASC, u.first_name ASC',
    'name_desc'  => 'u.last_name DESC, u.first_name DESC',
    'status_asc' => "FIELD(a.status,'pending','under_review','evaluated','returned','approved','rejected') ASC, a.submitted_at DESC",
];
if (!isset($sortSqlMap[$sortKey])) {
    $sortKey = 'filed_desc';
}
$orderBySql = $sortSqlMap[$sortKey];

$where = [];
$types = '';
$params = [];

if ($filterStatus !== '') {
    $where[] = "a.status = ?";
    $types .= 's';
    $params[] = $filterStatus;
}
if ($filterType > 0) {
    $where[] = "a.type_id = ?";
    $types .= 'i';
    $params[] = $filterType;
}
if ($search !== '') {
    $where[] = "(a.tracking_code LIKE ? OR a.title LIKE ? OR u.last_name LIKE ? OR u.first_name LIKE ? OR u.middle_initial LIKE ? OR CONCAT(u.last_name, ', ', u.first_name) LIKE ? OR CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ? OR t.type_name LIKE ? OR a.custom_category LIKE ? OR c.college_name LIKE ? OR c.college_code LIKE ? OR d.department_name LIKE ? OR d.department_code LIKE ?)";
    $like = "%$search%";
    $types .= str_repeat('s', 14);
    for ($i = 0; $i < 14; $i++) {
        $params[] = $like;
    }
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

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
$cStmt = mysqli_prepare($conn, $countSql);
$totalMatching = (int) (mysqli_fetch_assoc(bind_execute($cStmt, $types, $params))['total'] ?? 0);
mysqli_stmt_close($cStmt);

$p = paginate($totalMatching, $perPage, $page);

$listSql = "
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
    LIMIT {$p['perPage']} OFFSET {$p['offset']}
";
$lStmt = mysqli_prepare($conn, $listSql);
$appResult = bind_execute($lStmt, $types, $params);

$hasActiveFilters = ($filterStatus !== '' || $filterType > 0 || $search !== '');

function dash_qs($overrides = [])
{
    $cur = [];
    if (!empty($_GET['status'])) $cur['status'] = $_GET['status'];
    if (!empty($_GET['type']))   $cur['type']   = (int) $_GET['type'];
    if (!empty($_GET['q']))      $cur['q']      = $_GET['q'];
    if (!empty($_GET['sort']) && $_GET['sort'] !== 'filed_desc') $cur['sort'] = $_GET['sort'];
    foreach ($overrides as $k => $v) {
        if ($v === '' || $v === null || ($k === 'sort' && $v === 'filed_desc') || ($k === 'type' && (int) $v <= 0)) {
            unset($cur[$k]);
        } else {
            $cur[$k] = $v;
        }
    }
    return $cur ? ('?' . http_build_query($cur)) : 'dashboard.php';
}

function dash_sort_meta(string $currentSort, string $ascKey, string $descKey): array
{
    if ($currentSort === $ascKey)  return ['next' => $descKey, 'aria' => 'ascending',  'sym' => '↑', 'active' => true];
    if ($currentSort === $descKey) return ['next' => $ascKey,  'aria' => 'descending', 'sym' => '↓', 'active' => true];
    return ['next' => $ascKey, 'aria' => 'none', 'sym' => '↕', 'active' => false];
}

$pipelineSegs = [
    ['key' => 'pending',      'label' => 'Pending',      'count' => $kpiPending,     'color' => '#A3ABA6'],
    ['key' => 'under_review', 'label' => 'Under Review', 'count' => $kpiUnderReview, 'color' => '#648B76'],
    ['key' => 'evaluated',    'label' => 'Recommended',  'count' => $kpiEvaluated,   'color' => '#2E6F50'],
    ['key' => 'returned',     'label' => 'Revision',     'count' => $kpiReturned,    'color' => '#D9622B'],
    ['key' => 'approved',     'label' => 'Approved',     'count' => $kpiApproved,    'color' => '#105430'],
    ['key' => 'rejected',     'label' => 'Rejected',     'count' => $kpiRejected,    'color' => '#9E534B'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- 1. Unified Dashboard Header -->
<div class="dash-hero">
    <div>
        <div class="dash-eyebrow">Staff / Administrator Workspace</div>
        <h1 class="dash-title">IP Applications Overview</h1>
        <p class="dash-subtitle">
            <strong class="tabular"><?= number_format($kpiTotal) ?></strong> application<?= $kpiTotal === 1 ? '' : 's' ?> recorded across
            <strong class="tabular"><?= number_format($totalApplicants) ?></strong> applicant<?= $totalApplicants === 1 ? '' : 's' ?>
            <?php if ($kpiUnassigned > 0): ?>
                &middot; <span style="color:var(--color-accent-600);font-weight:600;"><?= number_format($kpiUnassigned) ?> unassigned</span>
            <?php endif; ?>
        </p>
    </div>
    <div class="dash-actions">
        <a href="<?= BASE_URL ?>admin/reports.php" class="btn btn-outline btn-sm">
            <i data-lucide="bar-chart-3" style="width:15px;height:15px;"></i>
            <span>Analytics &amp; Reports</span>
        </a>
        <a href="<?= BASE_URL ?>admin/export_csv.php<?= $whereSql ? ('?' . http_build_query(array_filter(['status' => $filterStatus, 'type' => $filterType ?: null, 'q' => $search]))) : '' ?>" class="btn btn-outline btn-sm">
            <i data-lucide="download" style="width:15px;height:15px;"></i>
            <span>Export CSV</span>
        </a>
        </a>
    </div>
</div>

<!-- 2. Unverified Applicants Notice (only rendered when > 0) -->
<?php if ($unverifiedCount > 0): ?>
<div class="dossier-notice is-warning" style="margin-bottom:16px;align-items:center;justify-content:space-between;flex-wrap:wrap;">
    <div style="display:flex;align-items:center;gap:10px;color:var(--color-text);">
        <span style="width:8px;height:8px;border-radius:50%;background:#D9622B;flex-shrink:0;"></span>
        <span><strong class="tabular"><?= number_format($unverifiedCount) ?></strong> newly registered applicant account<?= $unverifiedCount === 1 ? ' is' : 's are' ?> awaiting legitimacy verification.</span>
    </div>
    <a href="<?= BASE_URL ?>admin/applicants.php?verified=0" class="btn btn-outline btn-sm">Review &amp; Verify</a>
</div>
<?php endif; ?>

<!-- 3. Primary 4 KPI Counter Cards (Clickable quick-filters with active state) -->
<div class="kpi-grid" style="margin-bottom:12px;">
    <a href="<?= dash_qs(['status' => '', 'page' => null]) ?>" class="kpi-card<?= $filterStatus === '' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;" data-dash-nav>
        <div class="kpi-card-header">
            <span>Total Applications</span>
            <span class="info-icon" title="All recorded IP disclosures"><i data-lucide="layers" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($kpiTotal) ?></div>
            <?= render_kpi_sparkline($kpiTotal, 'primary', $sparkPoints) ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="users" style="width:13px;height:13px;color:var(--color-primary-600);"></i>
            <span><?= number_format($totalApplicants) ?> registered applicants</span>
        </div>
    </a>

    <a href="<?= dash_qs(['status' => 'pending', 'page' => null]) ?>" class="kpi-card<?= $filterStatus === 'pending' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;" data-dash-nav>
        <div class="kpi-card-header">
            <span>Pending Verification</span>
            <span class="info-icon" title="New & resubmitted PDFs awaiting completeness check"><i data-lucide="clock" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($kpiPending) ?></div>
            <?= render_kpi_sparkline($kpiPending, 'amber') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="file-search" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
            <span>Awaiting PDF screening</span>
        </div>
    </a>

    <a href="<?= dash_qs(['status' => 'under_review', 'page' => null]) ?>" class="kpi-card<?= $filterStatus === 'under_review' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;" data-dash-nav>
        <div class="kpi-card-header">
            <span>Under Technical Review</span>
            <span class="info-icon" title="Assigned to a Technical Evaluator"><i data-lucide="flask-conical" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($kpiUnderReview) ?></div>
            <?= render_kpi_sparkline($kpiUnderReview, 'teal') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="microscope" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
            <span>Active examinations</span>
        </div>
    </a>

    <a href="<?= dash_qs(['status' => 'evaluated', 'page' => null]) ?>" class="kpi-card<?= $filterStatus === 'evaluated' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;" data-dash-nav>
        <div class="kpi-card-header">
            <span>Awaiting Final Approval</span>
            <span class="info-icon" title="Evaluator recommended approval — needs final sign-off"><i data-lucide="stamp" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($kpiEvaluated) ?></div>
            <?= render_kpi_sparkline($kpiEvaluated, 'orange') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="arrow-right-circle" style="width:13px;height:13px;color:var(--color-accent-600);"></i>
            <span>Ready for executive sign-off</span>
        </div>
    </a>
</div>

<!-- 3b. Compact Secondary Status Counter Strip -->
<div class="kpi-mini-grid" style="margin-bottom:14px;">
    <a href="<?= dash_qs(['status' => 'returned', 'page' => null]) ?>" class="kpi-mini-card<?= $filterStatus === 'returned' ? ' is-active' : '' ?>" data-dash-nav>
        <div>
            <div class="kpi-mini-left">
                <span class="kpi-mini-dot" style="background:#D9622B;"></span>
                <span>Needs Revision</span>
            </div>
            <div class="kpi-mini-val tabular" style="margin-top:6px;"><?= number_format($kpiReturned) ?></div>
        </div>
        <span class="badge badge-orange">Returned</span>
    </a>
    <a href="<?= dash_qs(['status' => 'approved', 'page' => null]) ?>" class="kpi-mini-card<?= $filterStatus === 'approved' ? ' is-active' : '' ?>" data-dash-nav>
        <div>
            <div class="kpi-mini-left">
                <span class="kpi-mini-dot" style="background:#105430;"></span>
                <span>Approved &amp; Registered</span>
            </div>
            <div class="kpi-mini-val tabular" style="margin-top:6px;"><?= number_format($kpiApproved) ?></div>
        </div>
        <span class="badge badge-success">Approved</span>
    </a>
    <a href="<?= dash_qs(['status' => 'rejected', 'page' => null]) ?>" class="kpi-mini-card<?= $filterStatus === 'rejected' ? ' is-active' : '' ?>" data-dash-nav>
        <div>
            <div class="kpi-mini-left">
                <span class="kpi-mini-dot" style="background:#9E534B;"></span>
                <span>Disqualified / Rejected</span>
            </div>
            <div class="kpi-mini-val tabular" style="margin-top:6px;"><?= number_format($kpiRejected) ?></div>
        </div>
        <span class="badge badge-danger">Rejected</span>
    </a>
</div>

<!-- 3c. Live Registry Pipeline Distribution Bar (real DB counts, zero charts) -->
<?php if ($kpiTotal > 0): ?>
<div class="dash-pipeline-card" aria-label="Registry pipeline distribution">
    <div class="dash-pipeline-top">
        <span class="dash-pipeline-title">Registry Pipeline Distribution</span>
        <span class="dash-pipeline-meta tabular">
            <?= number_format($kpiApproved) ?> finalized &middot; <?= number_format($kpiPending + $kpiUnderReview + $kpiEvaluated + $kpiReturned) ?> active
        </span>
    </div>
    <div class="dash-pipeline-bar" role="img" aria-label="Distribution of <?= $kpiTotal ?> applications by workflow status">
        <?php foreach ($pipelineSegs as $seg):
            if ($seg['count'] <= 0) continue;
            $pct = round(($seg['count'] / $kpiTotal) * 100, 2);
        ?>
            <div class="dash-pipe-seg" style="width:<?= $pct ?>%;background:<?= $seg['color'] ?>;" title="<?= clean($seg['label']) ?>: <?= $seg['count'] ?> (<?= $pct ?>%)"></div>
        <?php endforeach; ?>
    </div>
    <div class="dash-pipeline-legend">
        <?php foreach ($pipelineSegs as $seg): ?>
            <a href="<?= dash_qs(['status' => $seg['key'], 'page' => null]) ?>" class="dash-legend-item" data-dash-nav>
                <span class="dash-legend-dot" style="background:<?= $seg['color'] ?>;"></span>
                <span><?= clean($seg['label']) ?></span>
                <strong class="tabular" style="font-family:var(--font-mono);color:var(--color-text);"><?= $seg['count'] ?></strong>
            </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- 4. Priority Spotlight: Awaiting Final Executive Sign-Off -->
<?php if (!empty($approvalQueueRows)): ?>
<section class="dash-spotlight" aria-label="Applications awaiting final executive sign-off">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;padding:13px 20px;">
        <div style="display:flex;align-items:center;gap:9px;">
            <i data-lucide="stamp" style="width:16px;height:16px;color:var(--color-accent-600);"></i>
            <h2 style="margin:0;font-size:14.5px;font-weight:700;">Awaiting Final Executive Sign-Off</h2>
            <span class="badge badge-orange tabular" style="font-size:11px;"><?= number_format($kpiEvaluated) ?></span>
        </div>
        <a href="<?= BASE_URL ?>admin/applications.php?status=evaluated" class="btn btn-outline btn-sm">Open Queue</a>
    </div>
    <div class="table-wrap">
        <table class="data-table" aria-label="Recent intellectual property applications">
            <thead>
                <tr>
                    <th scope="col">Code</th>
                    <th scope="col">Title &amp; Primary Inventor</th>
                    <th scope="col">Endorsed By</th>
                    <th scope="col" style="text-align:right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($approvalQueueRows as $q): ?>
                <tr>
                    <td><a href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $q['application_id'] ?>#final-signoff" class="tracking-chip" style="text-decoration:none;"><?= clean($q['tracking_code']) ?></a></td>
                    <td>
                        <div style="font-weight:600;color:var(--color-text);font-size:13.5px;"><?= clean($q['title']) ?></div>
                        <div style="font-size:11.5px;font-family:var(--font-mono);color:var(--color-text-muted);">
                            <?= clean(format_user_row_name($q)) ?><?= !empty($q['college_code']) ? ' · ' . clean($q['college_code']) : '' ?>
                        </div>
                    </td>
                    <td style="font-size:12px;font-family:var(--font-mono);color:var(--color-text-muted);">
                        <?= !empty($q['eval_last_name']) ? clean(format_user_row_name($q, 'eval_')) : 'Technical Evaluator' ?>
                    </td>
                    <td style="text-align:right;">
                        <a href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $q['application_id'] ?>#final-signoff" class="btn btn-primary btn-sm">
                            Review &amp; Sign-Off
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<!-- 5. Unified Toolbar: Status Tabs + Category Dropdown + Sort + Live Search -->
<div class="dash-toolbar">
    <div class="dash-toolbar-row">
        <div class="category-pill-tabs" role="tablist" aria-label="Filter applications by status">
            <a href="<?= dash_qs(['status' => '', 'page' => null]) ?>" class="category-pill <?= $filterStatus === '' ? 'active' : '' ?>" data-dash-nav>
                <span>All</span><span class="count"><?= $kpiTotal ?></span>
            </a>
            <a href="<?= dash_qs(['status' => 'pending', 'page' => null]) ?>" class="category-pill <?= $filterStatus === 'pending' ? 'active' : '' ?>" data-dash-nav>
                <span>Pending</span><span class="count"><?= $kpiPending ?></span>
            </a>
            <a href="<?= dash_qs(['status' => 'under_review', 'page' => null]) ?>" class="category-pill <?= $filterStatus === 'under_review' ? 'active' : '' ?>" data-dash-nav>
                <span>Under Review</span><span class="count"><?= $kpiUnderReview ?></span>
            </a>
            <a href="<?= dash_qs(['status' => 'evaluated', 'page' => null]) ?>" class="category-pill <?= $filterStatus === 'evaluated' ? 'active' : '' ?>" data-dash-nav>
                <span>Recommended</span><span class="count"><?= $kpiEvaluated ?></span>
            </a>
            <a href="<?= dash_qs(['status' => 'returned', 'page' => null]) ?>" class="category-pill <?= $filterStatus === 'returned' ? 'active' : '' ?>" data-dash-nav>
                <span>Revision</span><span class="count"><?= $kpiReturned ?></span>
            </a>
            <a href="<?= dash_qs(['status' => 'approved', 'page' => null]) ?>" class="category-pill <?= $filterStatus === 'approved' ? 'active' : '' ?>" data-dash-nav>
                <span>Approved</span><span class="count"><?= $kpiApproved ?></span>
            </a>
            <a href="<?= dash_qs(['status' => 'rejected', 'page' => null]) ?>" class="category-pill <?= $filterStatus === 'rejected' ? 'active' : '' ?>" data-dash-nav>
                <span>Rejected</span><span class="count"><?= $kpiRejected ?></span>
            </a>
        </div>

        <form method="GET" action="<?= BASE_URL ?>admin/dashboard.php" id="dashSearchForm" class="dash-filter-form">
            <?php if ($filterStatus !== ''): ?>
                <input type="hidden" name="status" value="<?= clean($filterStatus) ?>">
            <?php endif; ?>

            <select name="type" class="dash-select" id="dashTypeFilter" aria-label="Filter by application category">
                <option value="">All Categories</option>
                <?php foreach ($catOptions as $co): ?>
                    <option value="<?= (int) $co['type_id'] ?>" <?= $filterType === (int) $co['type_id'] ? 'selected' : '' ?>>
                        <?= clean($co['type_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="sort" class="dash-select" id="dashSortFilter" aria-label="Sort applications">
                <option value="filed_desc" <?= $sortKey === 'filed_desc' ? 'selected' : '' ?>>Sort: Newest Filed</option>
                <option value="filed_asc" <?= $sortKey === 'filed_asc' ? 'selected' : '' ?>>Sort: Oldest Filed</option>
                <option value="code_desc" <?= $sortKey === 'code_desc' ? 'selected' : '' ?>>Sort: Code (Z–A)</option>
                <option value="code_asc" <?= $sortKey === 'code_asc' ? 'selected' : '' ?>>Sort: Code (A–Z)</option>
                <option value="name_asc" <?= $sortKey === 'name_asc' ? 'selected' : '' ?>>Sort: Applicant (A–Z)</option>
                <option value="status_asc" <?= $sortKey === 'status_asc' ? 'selected' : '' ?>>Sort: Status Stage</option>
            </select>

            <div class="staff-search-input-wrap" style="min-width:230px;">
                <i data-lucide="search" class="staff-search-icon"></i>
                <input
                    type="search"
                    name="q"
                    id="dashSearchInput"
                    class="staff-search-input"
                    value="<?= clean($search) ?>"
                    placeholder="Search title, code, inventor, unit..."
                    autocomplete="off"
                    aria-label="Search dashboard applications"
                >
                <?php if ($search !== ''): ?>
                    <a href="<?= dash_qs(['q' => '', 'page' => null]) ?>" class="staff-search-clear" title="Clear search" data-dash-nav>&times;</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- 6. Main 9-Column Applications Table -->
<?php
$sCode   = dash_sort_meta($sortKey, 'code_asc', 'code_desc');
$sName   = dash_sort_meta($sortKey, 'name_asc', 'name_desc');
$sFiled  = dash_sort_meta($sortKey, 'filed_asc', 'filed_desc');
$sStatus = ['next' => 'status_asc', 'aria' => $sortKey === 'status_asc' ? 'ascending' : 'none', 'sym' => $sortKey === 'status_asc' ? '↑' : '↕', 'active' => $sortKey === 'status_asc'];
?>
<div class="card dash-table-card" id="dashTableCard">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;padding:15px 20px;flex-wrap:wrap;gap:10px;">
        <div style="display:flex;align-items:center;gap:10px;">
            <h2 style="margin:0;font-size:15px;font-weight:700;">
                <?= $filterStatus !== '' ? clean(status_label($filterStatus)) : 'All IP Applications' ?>
            </h2>
            <span class="badge badge-secondary tabular" style="font-size:11px;">
                <?= number_format($totalMatching) ?> <?= $totalMatching === 1 ? 'record' : 'records' ?>
            </span>
        </div>
        <div style="display:flex;align-items:center;gap:12px;font-size:12px;color:var(--color-text-muted);">
            <?php if ($hasActiveFilters): ?>
                <a href="<?= BASE_URL ?>admin/dashboard.php" class="filter-clear-all" data-dash-nav>Clear filters</a>
            <?php endif; ?>
            <span class="tabular">Page <?= (int) $p['currentPage'] ?> of <?= (int) $p['totalPages'] ?></span>
        </div>
    </div>

    <div class="table-wrap">
        <?php if (!$appResult || mysqli_num_rows($appResult) === 0): ?>
            <div class="dash-empty">
                <div class="dash-empty-icon">
                    <i data-lucide="folder-open" style="width:22px;height:22px;"></i>
                </div>
                <h3 style="margin:0 0 6px;font-size:15px;color:var(--color-text);">No matching applications</h3>
                <p style="margin:0 0 14px;font-size:13px;color:var(--color-text-muted);">
                    <?= $hasActiveFilters ? 'No submissions match your active status, category, or search criteria.' : 'New disclosures submitted by applicants will appear here automatically.' ?>
                </p>
                <?php if ($hasActiveFilters): ?>
                    <a href="<?= BASE_URL ?>admin/dashboard.php" class="btn btn-outline btn-sm" data-dash-nav>Show All Applications</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <table class="data-table" aria-label="Recent intellectual property applications">
                <thead>
                    <tr>
                        <th scope="col" aria-sort="<?= $sCode['aria'] ?>">
                            <a href="<?= dash_qs(['sort' => $sCode['next'], 'page' => null]) ?>" class="th-sort-link<?= $sCode['active'] ? ' is-sorted' : '' ?>" data-dash-nav>
                                Tracking Code <span class="th-sort-ind" aria-hidden="true"><?= $sCode['sym'] ?></span>
                            </a>
                        </th>
                        <th scope="col" aria-sort="<?= $sName['aria'] ?>">
                            <a href="<?= dash_qs(['sort' => $sName['next'], 'page' => null]) ?>" class="th-sort-link<?= $sName['active'] ? ' is-sorted' : '' ?>" data-dash-nav>
                                Last Name / First M.I. <span class="th-sort-ind" aria-hidden="true"><?= $sName['sym'] ?></span>
                            </a>
                        </th>
                        <th scope="col">Office / Department</th>
                        <th scope="col">Role</th>
                        <th scope="col">Category</th>
                        <th scope="col">Evaluator</th>
                        <th scope="col" aria-sort="<?= $sStatus['aria'] ?>">
                            <a href="<?= dash_qs(['sort' => $sStatus['next'], 'page' => null]) ?>" class="th-sort-link<?= $sStatus['active'] ? ' is-sorted' : '' ?>" data-dash-nav>
                                Status <span class="th-sort-ind" aria-hidden="true"><?= $sStatus['sym'] ?></span>
                            </a>
                        </th>
                        <th scope="col" aria-sort="<?= $sFiled['aria'] ?>">
                            <a href="<?= dash_qs(['sort' => $sFiled['next'], 'page' => null]) ?>" class="th-sort-link<?= $sFiled['active'] ? ' is-sorted' : '' ?>" data-dash-nav>
                                Filed <span class="th-sort-ind" aria-hidden="true"><?= $sFiled['sym'] ?></span>
                            </a>
                        </th>
                        <th scope="col" style="text-align:right;">Dossier</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($a = mysqli_fetch_assoc($appResult)): ?>
                    <tr>
                        <td>
                            <a href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $a['application_id'] ?>" class="tracking-chip" style="text-decoration:none;" title="<?= clean($a['title']) ?>">
                                <?= clean($a['tracking_code']) ?>
                            </a>
                        </td>
                        <td>
                            <div style="font-family:var(--font-mono);font-size:12px;font-weight:700;color:var(--color-text);white-space:nowrap;"><?= clean(format_user_row_name($a)) ?></div>
                            <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($a['email']) ?></div>
                        </td>
                        <td>
                            <div style="font-size:12.5px;font-weight:600;color:var(--color-text);">
                                <?= clean($a['department_name'] ?: ($a['college_code'] ?: '—')) ?>
                            </div>
                            <?php if (!empty($a['college_name']) && !empty($a['department_name'])): ?>
                                <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($a['college_code']) ?></div>
                            <?php elseif (!empty($a['college_name'])): ?>
                                <div style="font-size:11px;color:var(--color-text-muted);max-width:170px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= clean($a['college_name']) ?>"><?= clean($a['college_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-secondary"><?= clean($a['applicant_type'] ?: 'Applicant') ?></span>
                        </td>
                        <td>
                            <span class="badge badge-secondary"><?= clean(get_application_category_label($a)) ?></span>
                            <div style="font-size:11px;color:var(--color-text-muted);max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:3px;" title="<?= clean($a['title']) ?>"><?= clean($a['title']) ?></div>
                        </td>
                        <td style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                            <?= !empty($a['eval_last_name']) ? clean(format_user_row_name($a, 'eval_')) : '<span style="font-family:var(--font-body);color:var(--color-text-subtle);">Unassigned</span>' ?>
                        </td>
                        <td>
                            <span class="badge <?= status_badge_class($a['status']) ?>"><?= status_label($a['status']) ?></span>
                            <?php if ($a['status'] === 'approved'): ?>
                                <span title="Read-only locked record" style="margin-left:3px;color:var(--color-success);vertical-align:middle;display:inline-flex;">
                                    <i data-lucide="lock" style="width:12px;height:12px;"></i>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                            <?= format_date($a['submitted_at'], 'M d, Y') ?>
                        </td>
                        <td style="text-align:right;white-space:nowrap;">
                            <?php if ($a['status'] === 'evaluated'): ?>
                                <a href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $a['application_id'] ?>#final-signoff" class="btn btn-primary btn-sm">
                                    Sign-Off
                                </a>
                            <?php else: ?>
                                <a href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $a['application_id'] ?>" class="btn btn-outline btn-sm">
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

<?php if ($p['totalPages'] > 1): ?>
<nav class="pagination" style="margin-top:18px;" aria-label="Pagination">
    <?php if ($p['currentPage'] > 1): ?>
        <a href="<?= dash_qs(['page' => $p['currentPage'] - 1]) ?>" aria-label="Previous page" data-dash-nav>&laquo;</a>
    <?php endif; ?>
    <?php for ($i = 1; $i <= $p['totalPages']; $i++): ?>
        <a href="<?= dash_qs(['page' => $i]) ?>" class="<?= $i === $p['currentPage'] ? 'active' : '' ?>"<?= $i === $p['currentPage'] ? ' aria-current="page"' : '' ?> data-dash-nav><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($p['currentPage'] < $p['totalPages']): ?>
        <a href="<?= dash_qs(['page' => $p['currentPage'] + 1]) ?>" aria-label="Next page" data-dash-nav>&raquo;</a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var frm = document.getElementById('dashSearchForm');
    var inp = document.getElementById('dashSearchInput');
    var typeSel = document.getElementById('dashTypeFilter');
    var sortSel = document.getElementById('dashSortFilter');
    var card = document.getElementById('dashTableCard');
    var markLoading = function () { if (card) card.classList.add('is-loading'); };

    if (inp && frm) {
        var timer;
        inp.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () { markLoading(); frm.submit(); }, 320);
        });
    }
    if (typeSel && frm) typeSel.addEventListener('change', function () { markLoading(); frm.submit(); });
    if (sortSel && frm) sortSel.addEventListener('change', function () { markLoading(); frm.submit(); });
    document.querySelectorAll('[data-dash-nav]').forEach(function (a) {
        a.addEventListener('click', markLoading);
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
