<?php
/**
 * admin/reports.php
 * -----------------------------------------------------------------
 * Institutional IP Analytics & Report Generator (v3.1):
 *  - Houses ALL 4 dynamic, theme-reactive Chart.js 4 graphs:
 *      1. Filing & Approval Trend (Monthly 12 mo / Quarterly toggle)
 *      2. Applications by Status (6-stage earthy editorial scale)
 *      3. Applications by College / Office (horizontal monochrome)
 *      4. Applications by IP Category (vertical monochrome)
 *  - Top Filing Units (% share of scoped total)
 *  - Multi-criteria wildcard search, status, type, unified c:/d: unit,
 *    and auto-swapping filing date range + CSV & Printable PDF export
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'Analytics & Reports';
$currentPage = 'reports';

$search    = sanitize_input($_GET['q'] ?? '');
$status    = sanitize_input($_GET['status'] ?? '');
$typeId    = (int) ($_GET['type_id'] ?? 0);
$unitParam = sanitize_input($_GET['unit'] ?? '');
if ($unitParam === '' && !empty($_GET['department_id'])) {
    $unitParam = 'd:' . (int) $_GET['department_id'];
}
$dateFrom  = sanitize_input($_GET['date_from'] ?? '');
$dateTo    = sanitize_input($_GET['date_to'] ?? '');

if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}

$where = []; $types = ''; $params = [];
if ($search !== '') {
    $where[] = "(a.tracking_code LIKE ? OR a.title LIKE ? OR u.last_name LIKE ? OR u.first_name LIKE ? OR CONCAT(u.last_name, ', ', u.first_name) LIKE ? OR c.college_name LIKE ? OR c.college_code LIKE ? OR d.department_name LIKE ?)";
    $like = "%$search%";
    $types .= 'ssssssss';
    for ($i = 0; $i < 8; $i++) $params[] = $like;
}
if ($status !== '')   { $where[] = "a.status = ?"; $types .= 's'; $params[] = $status; }
if ($typeId > 0)      { $where[] = "a.type_id = ?"; $types .= 'i'; $params[] = $typeId; }
apply_unit_filter($unitParam, 'a', $where, $types, $params);
if ($dateFrom !== '') { $where[] = "DATE(a.submitted_at) >= ?"; $types .= 's'; $params[] = $dateFrom; }
if ($dateTo !== '')   { $where[] = "DATE(a.submitted_at) <= ?"; $types .= 's'; $params[] = $dateTo; }
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$baseFrom = "
    FROM applications a
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    LEFT JOIN users eu ON eu.user_id = a.assigned_evaluator_id
    LEFT JOIN (
        SELECT application_id, MAX(changed_at) AS approved_at
        FROM application_status_history
        WHERE status = 'approved'
        GROUP BY application_id
    ) ah ON ah.application_id = a.application_id
    $whereSql
";

// Fetch matching rows once to drive KPIs, all 4 scoped charts, Top Units, & table consistently
$listStmt = mysqli_prepare($conn, "
    SELECT a.application_id, a.tracking_code, a.title, a.status, a.submitted_at, a.updated_at, a.custom_category,
           ah.approved_at, ap.applicant_type,
           t.type_name, u.first_name, u.middle_initial, u.last_name, u.email,
           c.college_id, c.college_code, c.college_name, d.department_name,
           eu.first_name AS eval_first_name, eu.middle_initial AS eval_middle_initial, eu.last_name AS eval_last_name
    $baseFrom
    ORDER BY a.submitted_at DESC
");
$appRes = bind_execute($listStmt, $types, $params);
$rows = [];
$statusDist = ['pending' => 0, 'under_review' => 0, 'evaluated' => 0, 'returned' => 0, 'approved' => 0, 'rejected' => 0];
$collegeDist = [];
$collegeMeta = [];
$typeDist = [];

// Prepare 12-month & 4-quarter trend series
$monthlyLabels = [];
$monthlySubmitted = [];
$monthlyApproved = [];
$monthIndex = [];
for ($i = 11; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-$i months", strtotime(date('Y-m-01'))));
    $monthIndex[$ym] = count($monthlyLabels);
    $monthlyLabels[] = date('M Y', strtotime($ym . '-01'));
    $monthlySubmitted[] = 0;
    $monthlyApproved[] = 0;
}

$curYear = (int) date('Y');
$quarterlyLabels = ["Q1 $curYear", "Q2 $curYear", "Q3 $curYear", "Q4 $curYear"];
$quarterlySubmitted = [0, 0, 0, 0];
$quarterlyApproved  = [0, 0, 0, 0];

// Pre-seed active IP categories so zero-count categories still align cleanly when unfiltered
$hasFilters = ($search !== '' || $status !== '' || $typeId > 0 || $unitParam !== '' || $dateFrom !== '' || $dateTo !== '');
if (!$hasFilters) {
    $seedTypes = @mysqli_query($conn, "SELECT type_name FROM application_types WHERE is_active = 1 ORDER BY type_name ASC");
    while ($seedTypes && ($st = mysqli_fetch_assoc($seedTypes))) {
        $typeDist[$st['type_name']] = 0;
    }
}

while ($r = mysqli_fetch_assoc($appRes)) {
    $rows[] = $r;
    if (isset($statusDist[$r['status']])) {
        $statusDist[$r['status']]++;
    }
    $cc = $r['college_code'] ?: 'UNSPEC';
    $collegeDist[$cc] = ($collegeDist[$cc] ?? 0) + 1;
    if (!isset($collegeMeta[$cc])) {
        $collegeMeta[$cc] = [
            'college_id'   => (int) ($r['college_id'] ?? 0),
            'college_code' => $cc,
            'college_name' => $r['college_name'] ?: 'Unspecified Unit',
        ];
    }
    $cat = $r['type_name'];
    $typeDist[$cat] = ($typeDist[$cat] ?? 0) + 1;

    // Trend aggregation
    if (!empty($r['submitted_at'])) {
        $ts = strtotime($r['submitted_at']);
        $subYm = date('Y-m', $ts);
        if (isset($monthIndex[$subYm])) {
            $monthlySubmitted[$monthIndex[$subYm]]++;
        }
        if ((int) date('Y', $ts) === $curYear) {
            $qi = (int) ceil(((int) date('n', $ts)) / 3) - 1;
            if ($qi >= 0 && $qi < 4) $quarterlySubmitted[$qi]++;
        }
    }
    if ($r['status'] === 'approved') {
        $appDate = $r['approved_at'] ?: $r['updated_at'];
        if (!empty($appDate)) {
            $ats = strtotime($appDate);
            $appYm = date('Y-m', $ats);
            if (isset($monthIndex[$appYm])) {
                $monthlyApproved[$monthIndex[$appYm]]++;
            }
            if ((int) date('Y', $ats) === $curYear) {
                $qi = (int) ceil(((int) date('n', $ats)) / 3) - 1;
                if ($qi >= 0 && $qi < 4) $quarterlyApproved[$qi]++;
            }
        }
    }
}
mysqli_stmt_close($listStmt);

// Pad unfiltered college chart to show structured slots (at least 6)
$totalUnitsCount = (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM colleges"))['c'] ?? 0);
$collegeChartMap = $collegeDist;
arsort($collegeChartMap);
if (!$hasFilters && count($collegeChartMap) < 6) {
    $cPad = @mysqli_query($conn, "SELECT college_code FROM colleges ORDER BY college_code ASC");
    while ($cPad && ($cp = mysqli_fetch_assoc($cPad))) {
        if (!isset($collegeChartMap[$cp['college_code']])) {
            $collegeChartMap[$cp['college_code']] = 0;
        }
        if (count($collegeChartMap) >= 6) break;
    }
}
$collegeChartMap = array_slice($collegeChartMap, 0, 10, true);
arsort($collegeDist);
arsort($typeDist);

$totalCount    = count($rows);
$pendingCount  = $statusDist['pending'] + $statusDist['under_review'] + $statusDist['evaluated'];
$approvedCount = $statusDist['approved'];
$rejectedCount = $statusDist['rejected'];
$approvalRate  = $totalCount > 0 ? round(($approvedCount / $totalCount) * 100, 1) : 0;

$typesLookup = mysqli_query($conn, "SELECT type_id, type_name FROM application_types ORDER BY type_name");
$unitOptions = load_unit_filter_options($conn);
$queryString = http_build_query($_GET);

$activeFilterCount = ($search !== '' ? 1 : 0)
    + ($status !== '' ? 1 : 0)
    + ($typeId > 0 ? 1 : 0)
    + ($unitParam !== '' ? 1 : 0)
    + (($dateFrom !== '' || $dateTo !== '') ? 1 : 0);

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/report_period_picker.php';
?>

<div class="sub-header-bar">
    <div>
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.07em;color:var(--color-accent-600);margin-bottom:2px;">
            Analytics &amp; Reporting Hub
        </div>
        <h1 style="font-size:22px;margin:0 0 4px;font-weight:800;letter-spacing:-0.025em;">Institutional IP Analytics &amp; Reports</h1>
        <div style="font-size:13px;color:var(--color-text-muted);">
            Interactive filing trends, status distribution, unit performance, and exportable registry reports.
        </div>
    </div>
    <div class="action-controls-group" style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>admin/dashboard.php" class="btn btn-outline btn-sm">
            <i data-lucide="arrow-left" style="width:14px;height:14px;"></i> Applications
        </a>
        <a href="<?= BASE_URL ?>admin/export_csv.php?<?= $queryString ?>" class="btn btn-outline btn-sm">
            <i data-lucide="download" style="width:15px;height:15px;"></i> Export CSV
        </a>
        <a href="<?= BASE_URL ?>admin/report_print.php?<?= $queryString ?>" class="btn btn-primary btn-sm" target="_blank">
            <i data-lucide="printer" style="width:15px;height:15px;"></i> Print / PDF
        </a>
    </div>
</div>

<!-- 1. Multi-Criteria Scope Filter Bar -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:18px 20px;">
        <form method="GET" id="reportFilterForm" data-no-loading style="display:flex;flex-direction:column;gap:12px;">
            <div class="report-filter-grid">
                <div class="form-group report-filter-search" style="margin-bottom:0;">
                    <label class="form-label-eyebrow" for="repSearchInput">Wildcard Keyword Search</label>
                    <div class="input-icon-wrap has-left-icon">
                        <i data-lucide="search" class="input-icon-left"></i>
                        <input type="text" name="q" id="repSearchInput" class="form-control" value="<?= clean($search) ?>" placeholder="Family name, title, 2026-001, college..." autocomplete="off">
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label-eyebrow" for="repStatusSelect">Status</label>
                    <select name="status" id="repStatusSelect" class="form-control form-select rep-auto">
                        <option value="">All Statuses</option>
                        <?php foreach (['pending','under_review','evaluated','returned','approved','rejected'] as $s): ?>
                            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= status_label($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label-eyebrow" for="repTypeSelect">IP Category</label>
                    <select name="type_id" id="repTypeSelect" class="form-control form-select rep-auto">
                        <option value="0">All Categories</option>
                        <?php while ($typesLookup && ($t = mysqli_fetch_assoc($typesLookup))): ?>
                            <option value="<?= (int) $t['type_id'] ?>" <?= $typeId === (int) $t['type_id'] ? 'selected' : '' ?>><?= clean($t['type_name']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label-eyebrow" for="repUnitSelect">Office / College / Dept</label>
                    <select name="unit" id="repUnitSelect" class="form-control form-select rep-auto">
                        <option value="">All Units</option>
                        <optgroup label="Colleges &amp; Offices">
                            <?php foreach ($unitOptions['colleges'] as $cItem): $val = 'c:' . $cItem['college_id']; ?>
                                <option value="<?= $val ?>" <?= $unitParam === $val ? 'selected' : '' ?>><?= clean($cItem['college_code'] . ' — ' . $cItem['college_name']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php if (!empty($unitOptions['departments'])): ?>
                        <optgroup label="Academic Departments">
                            <?php foreach ($unitOptions['departments'] as $dItem): $val = 'd:' . $dItem['department_id']; ?>
                                <option value="<?= $val ?>" <?= $unitParam === $val ? 'selected' : '' ?>><?= clean($dItem['department_name'] . ' (' . $dItem['college_code'] . ')') ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label-eyebrow" for="repDateFrom">Date From</label>
                    <input type="date" id="repDateFrom" name="date_from" class="form-control rep-auto" value="<?= clean($dateFrom) ?>" style="font-size:12.5px;height:40px;">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label-eyebrow" for="repDateTo">Date To</label>
                    <input type="date" id="repDateTo" name="date_to" class="form-control rep-auto" value="<?= clean($dateTo) ?>" style="font-size:12.5px;height:40px;">
                </div>
            </div>
            <?php if ($activeFilterCount > 0): ?>
            <div class="active-filter-chips" style="border-top:1px solid var(--color-border-subtle);padding-top:10px;">
                <span style="font-size:12px;font-weight:600;color:var(--color-text-muted);display:inline-flex;align-items:center;gap:6px;">
                    <i data-lucide="sliders-horizontal" style="width:13px;height:13px;"></i>
                    Scoped Filters <span class="filter-count-dot"><?= $activeFilterCount ?></span>
                </span>
                <span style="font-size:12px;color:var(--color-text-subtle);">All graphs &amp; exports below reflect the active scope.</span>
                <a href="<?= BASE_URL ?>admin/reports.php" class="filter-clear-all" style="margin-left:auto;">Clear all</a>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- 2. KPI Summary Cards -->
<div class="kpi-grid" style="margin-bottom:20px;">
    <div class="kpi-card">
        <div class="kpi-card-header"><span>Total Filings in Scope</span></div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($totalCount) ?></div>
            <?= render_kpi_sparkline($totalCount, 'primary', array_slice($monthlySubmitted, -6)) ?>
        </div>
        <div class="kpi-card-footer"><span><?= $hasFilters ? 'Matching current filters' : 'All-time institutional archive' ?></span></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card-header"><span>Active in Pipeline</span></div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($pendingCount) ?></div>
            <?= render_kpi_sparkline($pendingCount, 'amber') ?>
        </div>
        <div class="kpi-card-footer"><span>Pending / review / recommended</span></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card-header"><span>Approved &amp; Registered</span></div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($approvedCount) ?></div>
            <?= render_kpi_sparkline($approvedCount, 'green') ?>
        </div>
        <div class="kpi-card-footer"><span><?= $approvalRate ?>% approval share</span></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card-header"><span>Disqualified / Rejected</span></div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($rejectedCount) ?></div>
            <?= render_kpi_sparkline($rejectedCount, 'accent') ?>
        </div>
        <div class="kpi-card-footer"><span>Terminated filings</span></div>
    </div>
</div>

<!-- 3. Executive Charts Row 1: Filing & Approval Trend + By Status -->
<div class="grid-2" style="margin-bottom:18px;">
    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
            <div>
                <h3 style="margin:0 0 2px;font-size:15px;font-weight:700;">Filing &amp; Approval Trend</h3>
                <span style="font-size:12px;color:var(--color-text-muted);">Submitted disclosures vs. final approved records</span>
            </div>
            <select id="trendGranularity" class="form-control" style="width:auto;height:32px;font-size:12px;padding:0 10px;" aria-label="Trend granularity">
                <option value="monthly" selected>Monthly (12 mo)</option>
                <option value="quarterly">Quarterly (<?= $curYear ?>)</option>
            </select>
        </div>
        <div class="card-body" style="padding:18px 20px;">
            <?php if ($totalCount === 0): ?>
                <div class="empty-state" style="padding:52px 16px;text-align:center;">
                    <p style="margin:0;font-size:13px;color:var(--color-text-muted);">No filing records in the active scope to plot a trend.</p>
                </div>
            <?php else: ?>
                <div style="position:relative;height:260px;width:100%;">
                    <canvas id="adminTrendLineChart" aria-label="Line graph showing submitted versus approved IP applications over time"></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
            <div>
                <h3 style="margin:0 0 2px;font-size:15px;font-weight:700;">Applications by Status</h3>
                <span style="font-size:12px;color:var(--color-text-muted);">Distribution across all 6 workflow stages</span>
            </div>
            <span class="badge badge-secondary tabular" style="font-size:11px;"><?= number_format($totalCount) ?> Total</span>
        </div>
        <div class="card-body" style="padding:18px 20px;">
            <div style="position:relative;height:260px;width:100%;">
                <canvas id="repStatusChart" aria-label="Bar chart showing application count across all 6 statuses"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- 4. Executive Charts Row 2: By College / Office + By IP Category -->
<div class="grid-2" style="margin-bottom:18px;">
    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
            <div>
                <h3 style="margin:0 0 2px;font-size:15px;font-weight:700;">Applications by College / Office</h3>
                <span style="font-size:12px;color:var(--color-text-muted);">Filing volume per academic unit &amp; university office</span>
            </div>
            <span class="badge badge-secondary" style="font-size:11px;"><?= $totalUnitsCount ?> Units</span>
        </div>
        <div class="card-body" style="padding:18px 20px;">
            <div style="position:relative;height:260px;width:100%;">
                <canvas id="repCollegeChart" aria-label="Horizontal bar chart of applications by college or office"></canvas>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
            <div>
                <h3 style="margin:0 0 2px;font-size:15px;font-weight:700;">Applications by IP Category</h3>
                <span style="font-size:12px;color:var(--color-text-muted);">Portfolio mix across statutory protection types</span>
            </div>
            <span class="badge badge-secondary" style="font-size:11px;">RA 8293</span>
        </div>
        <div class="card-body" style="padding:18px 20px;">
            <div style="position:relative;height:260px;width:100%;">
                <canvas id="repTypeChart" aria-label="Bar chart showing applications by intellectual property category"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- 5. Top Filing Units (% Share Breakdown — moved from Dashboard) -->
<?php if (!empty($collegeDist)): ?>
<div class="card" style="margin-bottom:20px;">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;padding:14px 20px;">
        <div>
            <h3 style="margin:0 0 2px;font-size:15px;font-weight:700;">Top Filing Units</h3>
            <span style="font-size:12px;color:var(--color-text-muted);">Real percentage share of filings within the active scope</span>
        </div>
        <span class="badge badge-secondary tabular" style="font-size:11px;"><?= count($collegeDist) ?> Active</span>
    </div>
    <div class="card-body" style="padding:16px 20px;display:grid;grid-template-columns:repeat(auto-fit, minmax(260px, 1fr));gap:16px 28px;">
        <?php
        $unitRank = 0;
        foreach ($collegeDist as $codeKey => $cnt):
            if ($unitRank >= 6) break;
            $unitRank++;
            $meta = $collegeMeta[$codeKey] ?? ['college_id' => 0, 'college_name' => $codeKey];
            $share = $totalCount > 0 ? round(($cnt / $totalCount) * 100, 1) : 0;
            $drillHref = $meta['college_id'] > 0
                ? (BASE_URL . 'admin/applications.php?unit=c:' . $meta['college_id'])
                : (BASE_URL . 'admin/applications.php');
        ?>
        <div>
            <div style="display:flex;justify-content:space-between;align-items:baseline;gap:8px;margin-bottom:6px;">
                <a href="<?= $drillHref ?>" style="font-size:13px;font-weight:600;color:var(--color-text);text-decoration:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= clean($meta['college_name']) ?>">
                    <span style="font-family:var(--font-mono);color:var(--color-primary-600);font-weight:700;"><?= clean($codeKey) ?></span>
                    &middot; <?= clean($meta['college_name']) ?>
                </a>
                <span class="tabular" style="font-family:var(--font-mono);font-size:12px;font-weight:600;color:var(--color-text-muted);white-space:nowrap;">
                    <?= $cnt ?> (<?= $share ?>%)
                </span>
            </div>
            <div style="height:6px;background:var(--color-surface-muted);border-radius:999px;overflow:hidden;">
                <div style="height:100%;width:<?= min(100, max(4, $share)) ?>%;background:<?= $unitRank === 1 ? '#105430' : '#8FA99A' ?>;border-radius:999px;"></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- 6. Matching Applications Table (Data-Table Alternative & Export Source) -->
<div class="card">
    <div class="card-header" style="display:flex;align-items:center;justify-content:space-between;padding:16px 20px;flex-wrap:wrap;gap:10px;">
        <div>
            <h3 style="margin:0 0 2px;font-size:15px;">Matching Applications in Scope</h3>
            <span style="font-size:12.5px;color:var(--color-text-muted);">Displaying <?= number_format($totalCount) ?> record<?= $totalCount === 1 ? '' : 's' ?>.</span>
        </div>
        <div style="display:flex;gap:8px;">
            <a href="<?= BASE_URL ?>admin/export_csv.php?<?= $queryString ?>" class="btn btn-outline btn-sm">CSV</a>
            <a href="<?= BASE_URL ?>admin/report_print.php?<?= $queryString ?>" class="btn btn-primary btn-sm" target="_blank">Print PDF</a>
        </div>
    </div>
    <div class="table-wrap">
        <?php if (empty($rows)): ?>
            <div class="empty-state" style="padding:48px 24px;text-align:center;">
                <i data-lucide="file-spreadsheet" style="width:38px;height:38px;color:var(--color-text-subtle);margin-bottom:10px;"></i>
                <h4 style="margin:0 0 6px;">No matching records</h4>
                <p style="margin:0;font-size:13px;color:var(--color-text-muted);">Try broadening your keyword, college, status, or date filters.</p>
            </div>
        <?php else: ?>
        <table class="data-table" aria-label="Analytics applications summary">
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
                <?php foreach ($rows as $a): ?>
                <tr>
                    <td><a href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $a['application_id'] ?>" class="tracking-chip" style="text-decoration:none;" title="<?= clean($a['title']) ?>"><?= clean($a['tracking_code']) ?></a></td>
                    <td>
                        <div style="font-family:var(--font-mono);font-size:12px;font-weight:700;color:var(--color-text);white-space:nowrap;"><?= clean(format_user_row_name($a)) ?></div>
                        <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($a['email']) ?></div>
                    </td>
                    <td>
                        <div style="font-size:12.5px;font-weight:600;"><?= clean($a['department_name'] ?: ($a['college_code'] ?: '—')) ?></div>
                        <?php if ($a['department_name'] && $a['college_name']): ?>
                            <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($a['college_code']) ?></div>
                        <?php elseif (!empty($a['college_name'])): ?>
                            <div style="font-size:11px;color:var(--color-text-muted);max-width:170px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= clean($a['college_name']) ?>"><?= clean($a['college_name']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge badge-secondary"><?= clean($a['applicant_type'] ?: 'Applicant') ?></span></td>
                    <td>
                        <span class="badge badge-secondary" style="font-size:10.5px;"><?= clean(get_application_category_label($a)) ?></span>
                        <div style="font-size:11px;color:var(--color-text-muted);max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:3px;" title="<?= clean($a['title']) ?>"><?= clean($a['title']) ?></div>
                    </td>
                    <td style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                        <?= !empty($a['eval_last_name']) ? clean(format_user_row_name($a, 'eval_')) : '<span style="font-family:var(--font-body);color:var(--color-text-subtle);">Unassigned</span>' ?>
                    </td>
                    <td><span class="badge <?= status_badge_class($a['status']) ?>"><?= status_label($a['status']) ?></span></td>
                    <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;"><?= format_date($a['submitted_at'], 'M d, Y') ?></td>
                    <td style="text-align:right;white-space:nowrap;">
                        <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $a['application_id'] ?>">
                            <i data-lucide="eye" style="width:13px;height:13px;"></i> View
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var frm = document.getElementById('reportFilterForm');
    var inp = document.getElementById('repSearchInput');
    if (inp && frm) {
        var timer;
        inp.addEventListener('input', function() { clearTimeout(timer); timer = setTimeout(function() { frm.submit(); }, 320); });
    }
    document.querySelectorAll('.rep-auto').forEach(function(el) {
        el.addEventListener('change', function() { frm?.submit(); });
    });

    const dataMonthly = {
        labels: <?= json_encode($monthlyLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        submitted: <?= json_encode($monthlySubmitted, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        approved: <?= json_encode($monthlyApproved, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
    };
    const dataQuarterly = {
        labels: <?= json_encode($quarterlyLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        submitted: <?= json_encode($quarterlySubmitted, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        approved: <?= json_encode($quarterlyApproved, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
    };

    function repTheme() {
        const dark = document.documentElement.getAttribute('data-theme') === 'dark';
        return {
            tick: dark ? '#8B949E' : '#5A605C',
            grid: dark ? '#21262D' : '#F0F0EE',
            tipBg: dark ? '#1C2128' : '#FFFFFF',
            tipTitle: dark ? '#F0F6FC' : '#161816',
            tipBody: dark ? '#8B949E' : '#5A605C',
            tipBorder: dark ? '#30363D' : '#E7E8E5',
            green: dark ? '#3FB950' : '#105430',
            greenFill: dark ? 'rgba(63, 185, 80, 0.12)' : 'rgba(16, 84, 48, 0.07)',
            orange: dark ? '#F0883E' : '#D9622B',
            sage: dark ? '#58A6FF' : '#8FA99A',
            hover: dark ? '#FFA657' : '#B84718',
            status: dark
                ? ['#6E7681', '#58A6FF', '#2EA043', '#F0883E', '#3FB950', '#FF7B72']
                : ['#A3ABA6', '#648B76', '#2E6F50', '#D9622B', '#105430', '#9E534B']
        };
    }

    function monoCols(vals, tc) {
        const m = Math.max(0, ...vals);
        return vals.map(function (v) { return (m > 0 && v === m) ? tc.green : tc.sage; });
    }

    function makeTip(tc) {
        return {
            backgroundColor: tc.tipBg,
            titleColor: tc.tipTitle,
            bodyColor: tc.tipBody,
            borderColor: tc.tipBorder,
            borderWidth: 1,
            padding: 10,
            cornerRadius: 8,
            titleFont: { family: 'Public Sans', weight: '700', size: 12 },
            bodyFont: { family: 'Public Sans', size: 12 }
        };
    }

    const repCharts = [];
    const tc0 = repTheme();

    // 1. Trend Line Graph (Monthly / Quarterly)
    const trendEl = document.getElementById('adminTrendLineChart');
    if (trendEl) {
        const trendChart = new Chart(trendEl, {
            type: 'line',
            data: {
                labels: dataMonthly.labels,
                datasets: [
                    {
                        label: 'Submitted',
                        data: dataMonthly.submitted,
                        borderColor: tc0.green,
                        backgroundColor: tc0.greenFill,
                        fill: true,
                        tension: 0.34,
                        borderWidth: 2,
                        pointRadius: 2.5,
                        pointHoverRadius: 5,
                        pointBackgroundColor: tc0.green
                    },
                    {
                        label: 'Approved',
                        data: dataMonthly.approved,
                        borderColor: tc0.orange,
                        borderDash: [5, 4],
                        fill: false,
                        tension: 0.34,
                        borderWidth: 2,
                        pointRadius: 2.5,
                        pointHoverRadius: 5,
                        pointBackgroundColor: tc0.orange
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        align: 'end',
                        labels: {
                            color: tc0.tick,
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 6,
                            boxHeight: 6,
                            padding: 14,
                            font: { family: 'Public Sans', size: 12 }
                        }
                    },
                    tooltip: makeTip(tc0)
                },
                scales: {
                    x: { grid: { display: false }, ticks: { color: tc0.tick, font: { family: 'Public Sans', size: 11 } } },
                    y: { beginAtZero: true, grid: { color: tc0.grid }, ticks: { precision: 0, color: tc0.tick, font: { family: 'Public Sans', size: 11 } } }
                }
            }
        });
        repCharts.push({ inst: trendChart, kind: 'trend' });

        const sel = document.getElementById('trendGranularity');
        if (sel) {
            sel.addEventListener('change', function () {
                const src = this.value === 'quarterly' ? dataQuarterly : dataMonthly;
                trendChart.data.labels = src.labels;
                trendChart.data.datasets[0].data = src.submitted;
                trendChart.data.datasets[1].data = src.approved;
                trendChart.update();
            });
        }
    }

    // 2. Applications by Status Bar Graph
    const stEl = document.getElementById('repStatusChart');
    if (stEl) {
        repCharts.push({
            inst: new Chart(stEl, {
                type: 'bar',
                data: {
                    labels: ['Pending', 'Under Review', 'Recommended', 'Needs Revision', 'Approved', 'Rejected'],
                    datasets: [{ label: 'Applications', data: <?= json_encode(array_values($statusDist), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, backgroundColor: tc0.status, borderRadius: 6, maxBarThickness: 34 }]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: makeTip(tc0) },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: tc0.tick, font: { family: 'Public Sans', size: 11 } } },
                        y: { beginAtZero: true, grid: { color: tc0.grid }, ticks: { precision: 0, color: tc0.tick, font: { family: 'Public Sans', size: 11 } } }
                    }
                }
            }),
            kind: 'status'
        });
    }

    // 3. Applications by College Horizontal Bar Graph
    const colEl = document.getElementById('repCollegeChart');
    const colVals = <?= json_encode(array_values($collegeChartMap) ?: [0], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    if (colEl) {
        repCharts.push({
            inst: new Chart(colEl, {
                type: 'bar',
                data: {
                    labels: <?= json_encode(array_keys($collegeChartMap) ?: ['None'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    datasets: [{ label: 'Filings', data: colVals, backgroundColor: monoCols(colVals, tc0), hoverBackgroundColor: tc0.hover, borderRadius: 6, maxBarThickness: 20 }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: makeTip(tc0) },
                    scales: {
                        x: { beginAtZero: true, grid: { color: tc0.grid }, ticks: { precision: 0, color: tc0.tick, font: { family: 'Public Sans', size: 11 } } },
                        y: { grid: { display: false }, ticks: { color: tc0.tick, font: { family: 'IBM Plex Mono', size: 11, weight: '600' } } }
                    }
                }
            }),
            values: colVals,
            kind: 'mono'
        });
    }

    // 4. Applications by IP Type Bar Graph
    const typeEl = document.getElementById('repTypeChart');
    const typeVals = <?= json_encode(array_values($typeDist) ?: [0], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    if (typeEl) {
        repCharts.push({
            inst: new Chart(typeEl, {
                type: 'bar',
                data: {
                    labels: <?= json_encode(array_keys($typeDist) ?: ['None'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    datasets: [{ label: 'Filings', data: typeVals, backgroundColor: monoCols(typeVals, tc0), hoverBackgroundColor: tc0.hover, borderRadius: 6, maxBarThickness: 34 }]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: makeTip(tc0) },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: tc0.tick, font: { family: 'Public Sans', size: 11 } } },
                        y: { beginAtZero: true, grid: { color: tc0.grid }, ticks: { precision: 0, color: tc0.tick, font: { family: 'Public Sans', size: 11 } } }
                    }
                }
            }),
            values: typeVals,
            kind: 'mono'
        });
    }

    window.addEventListener('zppsu:themechange', function () {
        const tc = repTheme();
        repCharts.forEach(function (c) {
            if (c.kind === 'trend') {
                c.inst.data.datasets[0].borderColor = tc.green;
                c.inst.data.datasets[0].backgroundColor = tc.greenFill;
                c.inst.data.datasets[0].pointBackgroundColor = tc.green;
                c.inst.data.datasets[1].borderColor = tc.orange;
                c.inst.data.datasets[1].pointBackgroundColor = tc.orange;
                if (c.inst.options.plugins?.legend?.labels) c.inst.options.plugins.legend.labels.color = tc.tick;
            } else if (c.kind === 'status') {
                c.inst.data.datasets[0].backgroundColor = tc.status;
            } else {
                c.inst.data.datasets[0].backgroundColor = monoCols(c.values, tc);
                c.inst.data.datasets[0].hoverBackgroundColor = tc.hover;
            }
            if (c.inst.options.scales?.x?.ticks) c.inst.options.scales.x.ticks.color = tc.tick;
            if (c.inst.options.scales?.y?.ticks) c.inst.options.scales.y.ticks.color = tc.tick;
            if (c.inst.options.scales?.x?.grid?.color) c.inst.options.scales.x.grid.color = tc.grid;
            if (c.inst.options.scales?.y?.grid?.color) c.inst.options.scales.y.grid.color = tc.grid;
            c.inst.options.plugins.tooltip = makeTip(tc);
            c.inst.update();
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
