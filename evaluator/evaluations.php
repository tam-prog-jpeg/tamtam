<?php
/**
 * evaluator/evaluations.php
 * -----------------------------------------------------------------
 * Full list of applications assigned to the logged-in evaluator,
 * with search + status filter + pagination.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Technical Evaluator']);

$pageTitle   = 'Evaluations';
$currentPage = 'evaluations';

$uid = (int) $_SESSION['user_id'];

$search  = sanitize_input($_GET['q'] ?? '');
$status  = sanitize_input($_GET['status'] ?? '');
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

// ---- Quick KPI counts for this evaluator ----
$kpiCounts = [
    'under_review' => (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM applications WHERE assigned_evaluator_id = $uid AND status = 'under_review'"))['c'] ?? 0),
    'evaluated'    => (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM applications WHERE assigned_evaluator_id = $uid AND status = 'evaluated'"))['c'] ?? 0),
    'returned'     => (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM applications WHERE assigned_evaluator_id = $uid AND status = 'returned'"))['c'] ?? 0),
    'rejected'     => (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM applications WHERE assigned_evaluator_id = $uid AND status = 'rejected'"))['c'] ?? 0),
];
$totalAssigned = (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM applications WHERE assigned_evaluator_id = $uid"))['c'] ?? 0);

$where = ['a.assigned_evaluator_id = ?']; $types = 'i'; $params = [$uid];
if ($search !== '') {
    $where[] = "(a.tracking_code LIKE ? OR a.title LIKE ? OR u.last_name LIKE ? OR u.first_name LIKE ? OR CONCAT(u.last_name, ', ', u.first_name) LIKE ? OR c.college_name LIKE ? OR c.college_code LIKE ?)";
    $like = "%$search%";
    $types .= 'sssssss';
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
}
if ($status !== '') { 
    $where[] = "a.status = ?"; 
    $types .= 's'; 
    $params[] = $status; 
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$countStmt = mysqli_prepare($conn, "
    SELECT COUNT(*) total FROM applications a 
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    $whereSql
");
$countResult = bind_execute($countStmt, $types, $params);
$totalRows = mysqli_fetch_assoc($countResult)['total'] ?? 0;
mysqli_stmt_close($countStmt);
$p = paginate($totalRows, $perPage, $page);

$listStmt = mysqli_prepare($conn, "
    SELECT a.application_id, a.tracking_code, a.title, a.status, a.submitted_at, a.custom_category, t.type_name,
           ap.applicant_type, u.first_name, u.middle_initial, u.last_name, u.email,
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
    ORDER BY a.submitted_at DESC
    LIMIT {$p['perPage']} OFFSET {$p['offset']}
");
$applications = bind_execute($listStmt, $types, $params);

function qsE($overrides = [])
{
    $current = $_GET;
    foreach ($overrides as $k => $v) { 
        if ($v === null || $v === '') {
            unset($current[$k]);
        } else {
            $current[$k] = $v;
        }
    }
    return '?' . http_build_query($current);
}

require_once __DIR__ . '/../includes/header.php';
?>

<!-- 1. Unified Header Bar -->
<div class="dash-hero">
    <div>
        <div class="dash-eyebrow">Technical Examination Queue</div>
        <h1 class="dash-title">Evaluations Docket</h1>
        <p class="dash-subtitle">Conduct substantive examination, cite prior art, and submit formal recommendations.</p>
    </div>
    <div class="dash-actions">
        <a href="<?= BASE_URL ?>evaluator/dashboard.php" class="btn btn-outline btn-sm">
            <i data-lucide="layout-dashboard" style="width:14px;height:14px;"></i>
            <span>Overview</span>
        </a>
        <a href="<?= BASE_URL ?>evaluator/reports.php" class="btn btn-outline btn-sm" title="View Evaluation Analytics">
            <i data-lucide="bar-chart-3" style="width:14px;height:14px;"></i>
            <span>Analytics &amp; Reports</span>
        </a>
    </div>
</div>

<!-- 2. Unified Neutral KPI Summary Cards (Zero rainbow numeral drift) -->
<div class="kpi-grid" style="margin-bottom:18px;">
    <a href="<?= qsE(['status' => 'under_review', 'page' => 1]) ?>" class="kpi-card<?= $status === 'under_review' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;">
        <div class="kpi-card-header">
            <span>Awaiting Evaluation</span>
            <span class="info-icon" title="Assigned applications pending technical review"><i data-lucide="clock" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($kpiCounts['under_review']) ?></div>
            <?= render_kpi_sparkline($kpiCounts['under_review'], 'amber') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="clock" style="width:13px;height:13px;color:var(--color-accent-600);"></i>
            <span>Active queue &middot; Needs decision</span>
        </div>
    </a>

    <a href="<?= qsE(['status' => 'evaluated', 'page' => 1]) ?>" class="kpi-card<?= $status === 'evaluated' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;">
        <div class="kpi-card-header">
            <span>Recommended for Approval</span>
            <span class="info-icon" title="Evaluations completed and forwarded to Staff / Administrator"><i data-lucide="check-circle" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($kpiCounts['evaluated']) ?></div>
            <?= render_kpi_sparkline($kpiCounts['evaluated'], 'green') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="check-check" style="width:13px;height:13px;color:var(--color-primary-600);"></i>
            <span>With Staff / Administrator</span>
        </div>
    </a>

    <a href="<?= qsE(['status' => 'returned', 'page' => 1]) ?>" class="kpi-card<?= $status === 'returned' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;">
        <div class="kpi-card-header">
            <span>Returned for Revision</span>
            <span class="info-icon" title="Returned for technical clarification"><i data-lucide="rotate-ccw" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($kpiCounts['returned']) ?></div>
            <?= render_kpi_sparkline($kpiCounts['returned'], 'orange') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="rotate-ccw" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
            <span>Awaiting applicant revision</span>
        </div>
    </a>

    <a href="<?= qsE(['status' => '', 'page' => 1]) ?>" class="kpi-card<?= $status === '' ? ' is-active' : '' ?>" style="text-decoration:none;color:inherit;">
        <div class="kpi-card-header">
            <span>Total Assigned Dossiers</span>
            <span class="info-icon" title="Total lifetime evaluations assigned to you"><i data-lucide="folder-check" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($totalAssigned) ?></div>
            <?= render_kpi_sparkline($totalAssigned, 'primary') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="layers" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
            <span>Assigned portfolio</span>
        </div>
    </a>
</div>

<!-- 3. Segmented Filter Tabs & Search -->
<div class="filter-card">
    <div class="filter-row">
        <div class="segmented-control">
            <a href="<?= qsE(['status' => '', 'page' => 1]) ?>" class="segment-btn <?= $status === '' ? 'active' : '' ?>">
                All <span class="count-pill"><?= number_format($totalAssigned) ?></span>
            </a>
            <a href="<?= qsE(['status' => 'under_review', 'page' => 1]) ?>" class="segment-btn <?= $status === 'under_review' ? 'active' : '' ?>">
                Under Review <span class="count-pill"><?= number_format($kpiCounts['under_review']) ?></span>
            </a>
            <a href="<?= qsE(['status' => 'evaluated', 'page' => 1]) ?>" class="segment-btn <?= $status === 'evaluated' ? 'active' : '' ?>">
                Recommended <span class="count-pill"><?= number_format($kpiCounts['evaluated']) ?></span>
            </a>
            <a href="<?= qsE(['status' => 'returned', 'page' => 1]) ?>" class="segment-btn <?= $status === 'returned' ? 'active' : '' ?>">
                Returned <span class="count-pill"><?= number_format($kpiCounts['returned']) ?></span>
            </a>
            <a href="<?= qsE(['status' => 'rejected', 'page' => 1]) ?>" class="segment-btn <?= $status === 'rejected' ? 'active' : '' ?>">
                Rejected <span class="count-pill"><?= number_format($kpiCounts['rejected']) ?></span>
            </a>
        </div>

        <form method="GET" id="evalSearchForm" data-no-loading style="display:flex;gap:8px;align-items:center;">
            <?php if ($status !== ''): ?>
                <input type="hidden" name="status" value="<?= clean($status) ?>">
            <?php endif; ?>
            <div style="position:relative;">
                <i data-lucide="search" style="position:absolute;left:10px;top:10px;width:14px;height:14px;color:var(--color-text-muted);pointer-events:none;"></i>
                <input type="text" name="q" id="evalSearchInput" class="form-control" placeholder="Search family name, title, 2026-001…" value="<?= clean($search) ?>" style="padding-left:32px;height:36px;font-size:13px;width:270px;" autocomplete="off">
            </div>
            <?php if ($search !== '' || $status !== ''): ?>
                <a href="<?= BASE_URL ?>evaluator/evaluations.php" class="btn btn-outline btn-sm" style="height:36px;">Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var inp = document.getElementById('evalSearchInput');
    var frm = document.getElementById('evalSearchForm');
    if (inp && frm) {
        var timer;
        inp.addEventListener('input', function() {
            clearTimeout(timer);
            timer = setTimeout(function() { frm.submit(); }, 300);
        });
    }
});
</script>

<!-- 4. Evaluations Data Table -->
<div class="card" style="box-shadow:var(--shadow-sm);border:1px solid var(--color-border);border-radius:var(--radius-lg);overflow:hidden;">
    <div class="card-header" style="padding:14px 20px;border-bottom:1px solid var(--color-border);background:var(--color-surface);display:flex;justify-content:space-between;align-items:center;">
        <div style="display:flex;align-items:center;gap:8px;">
            <i data-lucide="flask-conical" style="width:16px;height:16px;color:var(--color-primary);"></i>
            <h3 style="font-size:15px;margin:0;font-weight:600;">Assigned Applications</h3>
            <span class="badge badge-secondary tabular" style="font-size:11px;"><?= number_format($totalRows) ?> total</span>
        </div>
        <div style="font-size:12px;color:var(--color-text-muted);">
            Showing <?= (int) $totalRows === 0 ? 0 : (($p['currentPage'] - 1) * $p['perPage'] + 1) ?>–<?= min($p['currentPage'] * $p['perPage'], $totalRows) ?>
        </div>
    </div>
    <div class="table-wrap">
        <?php if (mysqli_num_rows($applications) === 0): ?>
            <div class="empty-state" style="padding:48px 20px;text-align:center;">
                <div style="width:48px;height:48px;border-radius:50%;background:var(--color-bg);display:flex;align-items:center;justify-content:center;margin:0 auto 12px;color:var(--color-text-muted);">
                    <i data-lucide="inbox" style="width:24px;height:24px;"></i>
                </div>
                <div style="font-weight:600;font-size:14px;color:var(--color-text);margin-bottom:4px;">No evaluations found</div>
                <div style="font-size:12.5px;color:var(--color-text-muted);margin-bottom:12px;">No applications match your filter criteria.</div>
                <?php if ($search !== '' || $status !== ''): ?>
                    <a href="<?= BASE_URL ?>evaluator/evaluations.php" class="btn btn-outline btn-sm">Clear Filter</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Tracking Code</th>
                    <th>Last Name / First M.I.</th>
                    <th>Office / Department</th>
                    <th>Role</th>
                    <th>Category</th>
                    <th>Evaluator</th>
                    <th>Status</th>
                    <th>Filed</th>
                    <th style="text-align:right;">Dossier</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($a = mysqli_fetch_assoc($applications)): ?>
                <tr>
                    <td>
                        <a href="<?= BASE_URL ?>evaluator/evaluation_view.php?id=<?= (int) $a['application_id'] ?>" class="tracking-chip" style="text-decoration:none;" title="<?= clean($a['title']) ?>"><?= clean($a['tracking_code']) ?></a>
                    </td>
                    <td>
                        <div style="font-weight:700;font-size:12px;font-family:var(--font-mono);color:var(--color-text);white-space:nowrap;"><?= clean(format_user_row_name($a)) ?></div>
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
                    <td>
                        <span class="badge <?= status_badge_class($a['status']) ?>">
                            <?= status_label($a['status']) ?>
                        </span>
                    </td>
                    <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                        <?= format_date($a['submitted_at'], 'M d, Y') ?>
                    </td>
                    <td style="text-align:right;white-space:nowrap;">
                        <a class="btn <?= $a['status'] === 'under_review' ? 'btn-primary' : 'btn-outline' ?> btn-sm" href="<?= BASE_URL ?>evaluator/evaluation_view.php?id=<?= (int) $a['application_id'] ?>">
                            <i data-lucide="<?= $a['status'] === 'under_review' ? 'file-check' : 'eye' ?>" style="width:13px;height:13px;"></i>
                            <?= $a['status'] === 'under_review' ? 'Evaluate' : 'View' ?>
                        </a>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- 5. Pagination -->
<?php if ($p['totalPages'] > 1): ?>
<div class="pagination" style="margin-top:20px;display:flex;justify-content:center;gap:6px;">
    <?php if ($p['currentPage'] > 1): ?>
        <a href="<?= qsE(['page' => $p['currentPage'] - 1]) ?>" class="pagination-link">&laquo; Prev</a>
    <?php endif; ?>

    <?php for ($i = 1; $i <= $p['totalPages']; $i++): ?>
        <a href="<?= qsE(['page' => $i]) ?>" class="pagination-link <?= $i === $p['currentPage'] ? 'active' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>

    <?php if ($p['currentPage'] < $p['totalPages']): ?>
        <a href="<?= qsE(['page' => $p['currentPage'] + 1]) ?>" class="pagination-link">Next &raquo;</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
