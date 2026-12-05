<?php
/**
 * admin/approved_applications.php
 * -----------------------------------------------------------------
 * Consolidated Approved IP Registry (migrated from manager/).
 * Lists all applications granted final approval and read-only lock,
 * with category tabs, live debounced wildcard search, uppercase
 * inventor indexing, and sequential tracking codes.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'Approved Registry';
$currentPage = 'approved_applications';

$search  = sanitize_input($_GET['q'] ?? '');
$typeId  = (int) ($_GET['type_id'] ?? 0);
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$where  = ["a.status = 'approved'"];
$types  = '';
$params = [];

if ($search !== '') {
    $where[] = "(a.tracking_code LIKE ? OR a.title LIKE ? OR u.last_name LIKE ? OR u.first_name LIKE ? OR CONCAT(u.last_name, ', ', u.first_name) LIKE ? OR c.college_name LIKE ? OR c.college_code LIKE ?)";
    $like = "%$search%";
    $types .= 'sssssss';
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
}
if ($typeId > 0) {
    $where[] = "a.type_id = ?";
    $types .= 'i';
    $params[] = $typeId;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$countSql = "
    SELECT COUNT(DISTINCT a.application_id) AS total
    FROM applications a
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    $whereSql
";
$countStmt = mysqli_prepare($conn, $countSql);
$countRes  = bind_execute($countStmt, $types, $params);
$totalRows = (int) (mysqli_fetch_assoc($countRes)['total'] ?? 0);
mysqli_stmt_close($countStmt);

$p = paginate($totalRows, $perPage, $page);
$offset = $p['offset'];

$querySql = "
    SELECT a.application_id, a.tracking_code, a.title, a.status, a.submitted_at, a.updated_at, a.custom_category,
           t.type_name, ap.applicant_type,
           u.first_name, u.middle_initial, u.last_name, u.email,
           c.college_name, c.college_code, d.department_name,
           eu.first_name AS eval_first_name, eu.middle_initial AS eval_middle_initial, eu.last_name AS eval_last_name,
           MAX(h.changed_at) AS approved_at,
           MAX(h.remarks) AS approval_remarks
    FROM applications a
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    LEFT JOIN users eu ON eu.user_id = a.assigned_evaluator_id
    LEFT JOIN application_status_history h ON h.application_id = a.application_id AND h.status = 'approved'
    $whereSql
    GROUP BY a.application_id
    ORDER BY COALESCE(MAX(h.changed_at), a.updated_at) DESC
    LIMIT $offset, $perPage
";
$queryStmt = mysqli_prepare($conn, $querySql);
$applications = bind_execute($queryStmt, $types, $params);
mysqli_stmt_close($queryStmt);

// Portfolio statistics
$totalApprovedAll = (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM applications WHERE status = 'approved'"))['c'] ?? 0);
$currentYear = date('Y');
$approvedThisYear = (int) (mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COUNT(DISTINCT a.application_id) c
    FROM applications a
    LEFT JOIN application_status_history h ON h.application_id = a.application_id AND h.status = 'approved'
    WHERE a.status = 'approved' AND (YEAR(h.changed_at) = '$currentYear' OR (h.changed_at IS NULL AND YEAR(a.updated_at) = '$currentYear'))
"))['c'] ?? 0);

$certifiedInventions = (int) (mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COUNT(*) c FROM applications a JOIN application_types t ON t.type_id = a.type_id
    WHERE a.status = 'approved' AND t.type_name IN ('Patent', 'Utility Model')
"))['c'] ?? 0);

$certifiedCreative = (int) (mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COUNT(*) c FROM applications a JOIN application_types t ON t.type_id = a.type_id
    WHERE a.status = 'approved' AND t.type_name IN ('Copyright', 'Trademark', 'Industrial Design')
"))['c'] ?? 0);

$typesResult = mysqli_query($conn, "
    SELECT t.type_id, t.type_name, COUNT(a.application_id) AS approved_count
    FROM application_types t
    LEFT JOIN applications a ON a.type_id = t.type_id AND a.status = 'approved'
    WHERE t.is_active = 1
    GROUP BY t.type_id, t.type_name
    ORDER BY t.type_id ASC
");
$categoryOptions = [];
while ($typesResult && ($row = mysqli_fetch_assoc($typesResult))) {
    $categoryOptions[] = $row;
}

function qsApp($overrides = []) {
    $merged = array_merge($_GET, $overrides);
    foreach ($merged as $k => $v) {
        if ($v === '' || $v === null) unset($merged[$k]);
    }
    return '?' . http_build_query($merged);
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="sub-header-bar">
    <div>
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:var(--color-accent-600);margin-bottom:2px;">
            Official Institutional Archive
        </div>
        <h1 style="font-size:20px;margin:0 0 4px;font-weight:800;letter-spacing:-0.025em;">Approved &amp; Registered IP Registry</h1>
        <div style="font-size:13px;color:var(--color-text-muted);">
            Permanent read-only archive of all intellectual property filings granted final office approval.
        </div>
    </div>
    <div class="action-controls-group" style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>admin/export_csv.php?status=approved<?= $typeId ? '&type_id=' . $typeId : '' ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>" class="btn btn-outline btn-sm">
            <i data-lucide="download" style="width:14px;height:14px;"></i> Export CSV
        </a>
        <a href="<?= BASE_URL ?>admin/reports.php" class="btn btn-primary btn-sm">
            <i data-lucide="bar-chart-3" style="width:14px;height:14px;"></i> Analytics &amp; Reports
        </a>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Total Approved Filings</span>
            <span class="info-icon"><i data-lucide="award" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($totalApprovedAll) ?></div>
            <?= render_kpi_sparkline($totalApprovedAll, 'green') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="shield-check" style="width:13px;height:13px;color:var(--color-success);"></i>
            <span>Certified read-only assets</span>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Approved in <?= $currentYear ?></span>
            <span class="info-icon"><i data-lucide="calendar" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular" style="color:var(--color-primary-600);"><?= number_format($approvedThisYear) ?></div>
            <?= render_kpi_sparkline($approvedThisYear, 'primary') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="trending-up" style="width:13px;height:13px;color:var(--color-primary-600);"></i>
            <span>Current filing year</span>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Patents &amp; Utility Models</span>
            <span class="info-icon"><i data-lucide="lightbulb" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($certifiedInventions) ?></div>
            <?= render_kpi_sparkline($certifiedInventions, 'orange') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="cpu" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
            <span>Technical inventions</span>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card-header">
            <span>Copyright, Marks &amp; Design</span>
            <span class="info-icon"><i data-lucide="book-open" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular" style="color:var(--color-info);"><?= number_format($certifiedCreative) ?></div>
            <?= render_kpi_sparkline($certifiedCreative, 'teal') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="sparkles" style="width:13px;height:13px;color:var(--color-info);"></i>
            <span>Creative &amp; brand works</span>
        </div>
    </div>
</div>

<!-- Category Tabs + Live Search (no manual button) -->
<div class="staff-toolbar">
    <div class="staff-toolbar-tabs" role="tablist">
        <a href="<?= qsApp(['type_id' => '', 'page' => 1]) ?>" class="staff-tab-pill <?= $typeId === 0 ? 'active' : '' ?>">
            <i data-lucide="layers" style="width:14px;height:14px;"></i>
            <span>All</span>
            <span class="staff-tab-count"><?= number_format($totalApprovedAll) ?></span>
        </a>
        <?php foreach ($categoryOptions as $cat): ?>
            <a href="<?= qsApp(['type_id' => $cat['type_id'], 'page' => 1]) ?>" class="staff-tab-pill <?= $typeId === (int) $cat['type_id'] ? 'active' : '' ?>">
                <span><?= clean($cat['type_name']) ?></span>
                <span class="staff-tab-count"><?= number_format((int) $cat['approved_count']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <form method="GET" class="staff-search-form" id="approvedSearchForm" data-no-loading>
        <?php if ($typeId > 0): ?>
            <input type="hidden" name="type_id" value="<?= $typeId ?>">
        <?php endif; ?>
        <div class="staff-search-input-wrap">
            <i data-lucide="search" class="staff-search-icon"></i>
            <input type="text" name="q" id="approvedSearchInput" class="staff-search-input" placeholder="Search family name, title, 2026-001, college..." value="<?= clean($search) ?>" autocomplete="off">
            <?php if ($search !== ''): ?>
                <a href="<?= qsApp(['q' => '']) ?>" class="staff-search-clear" title="Clear search">&times;</a>
            <?php endif; ?>
        </div>
        <?php if ($search !== '' || $typeId > 0): ?>
            <a href="<?= BASE_URL ?>admin/approved_applications.php" class="btn btn-outline btn-sm staff-reset-btn">Reset</a>
        <?php endif; ?>
    </form>
</div>

<div class="staff-table-card">
    <div class="card-header">
        <div style="display:flex;align-items:center;gap:10px;">
            <i data-lucide="shield-check" style="width:18px;height:18px;color:var(--color-success);"></i>
            <h3 style="margin:0;font-size:15px;font-weight:700;">Approved Repository</h3>
            <span class="badge badge-secondary tabular" style="font-size:11px;"><?= number_format($totalRows) ?> record<?= $totalRows === 1 ? '' : 's' ?></span>
        </div>
        <div style="font-size:12px;color:var(--color-text-muted);">
            Showing <?= $totalRows === 0 ? 0 : (($p['currentPage'] - 1) * $p['perPage'] + 1) ?>–<?= min($p['currentPage'] * $p['perPage'], $totalRows) ?> of <?= number_format($totalRows) ?>
        </div>
    </div>
    <div class="table-wrap">
        <?php if (mysqli_num_rows($applications) === 0): ?>
            <div class="empty-state" style="padding:48px 24px;text-align:center;">
                <i data-lucide="award" style="width:36px;height:36px;color:var(--color-text-subtle);margin-bottom:8px;"></i>
                <h4 style="margin:0 0 6px;font-size:16px;">No Approved Applications Found</h4>
                <p style="margin:0;font-size:13px;color:var(--color-text-muted);">
                    <?= ($search !== '' || $typeId > 0) ? 'No approved filings match your active filter criteria.' : 'No intellectual property filings have received final approval yet.' ?>
                </p>
            </div>
        <?php else: ?>
            <table class="data-table" aria-label="Approved intellectual property registry">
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
                    <?php while ($app = mysqli_fetch_assoc($applications)):
                        $effectiveDate = $app['approved_at'] ?: $app['updated_at'];
                    ?>
                    <tr>
                        <td>
                            <a href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $app['application_id'] ?>" class="tracking-chip" style="text-decoration:none;" title="<?= clean($app['title']) ?>">
                                <?= clean($app['tracking_code']) ?>
                            </a>
                        </td>
                        <td>
                            <div style="font-weight:700;font-family:var(--font-mono);font-size:12px;color:var(--color-text);white-space:nowrap;"><?= clean(format_user_row_name($app)) ?></div>
                            <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($app['email']) ?></div>
                        </td>
                        <td>
                            <div style="font-size:12.5px;font-weight:600;color:var(--color-text);"><?= clean($app['department_name'] ?: ($app['college_code'] ?: '—')) ?></div>
                            <?php if (!empty($app['college_name']) && !empty($app['department_name'])): ?>
                                <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($app['college_code']) ?></div>
                            <?php elseif (!empty($app['college_name'])): ?>
                                <div style="font-size:11px;color:var(--color-text-muted);max-width:170px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= clean($app['college_name']) ?>"><?= clean($app['college_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-secondary"><?= clean($app['applicant_type'] ?: 'Applicant') ?></span></td>
                        <td>
                            <span class="badge badge-secondary"><?= clean(get_application_category_label($app)) ?></span>
                            <div style="font-size:11px;color:var(--color-text-muted);max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:3px;" title="<?= clean($app['title']) ?>"><?= clean($app['title']) ?></div>
                        </td>
                        <td style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                            <?= !empty($app['eval_last_name']) ? clean(format_user_row_name($app, 'eval_')) : '<span style="font-family:var(--font-body);color:var(--color-text-subtle);">Unassigned</span>' ?>
                        </td>
                        <td>
                            <span class="badge badge-success">Approved</span>
                            <span title="Certified on <?= format_date($effectiveDate, 'M d, Y') ?>" style="margin-left:3px;color:var(--color-success);display:inline-flex;vertical-align:middle;">
                                <i data-lucide="lock" style="width:12px;height:12px;"></i>
                            </span>
                        </td>
                        <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                            <?= format_date($app['submitted_at'], 'M d, Y') ?>
                            <div style="font-size:10.5px;color:var(--color-text-subtle);">Cert. <?= format_date($effectiveDate, 'M d, Y') ?></div>
                        </td>
                        <td style="text-align:right;white-space:nowrap;">
                            <a href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $app['application_id'] ?>" class="btn btn-outline btn-sm">
                                <i data-lucide="eye" style="width:13px;height:13px;"></i> View
                            </a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>

            <?php if ($p['totalPages'] > 1): ?>
            <div class="card-footer" style="display:flex;align-items:center;justify-content:space-between;padding:14px 20px;border-top:1px solid var(--color-border);">
                <div style="font-size:12.5px;color:var(--color-text-muted);">Page <strong><?= $p['currentPage'] ?></strong> of <strong><?= $p['totalPages'] ?></strong></div>
                <div style="display:flex;gap:4px;">
                    <?php if ($p['currentPage'] > 1): ?>
                        <a href="<?= qsApp(['page' => $p['currentPage'] - 1]) ?>" class="btn btn-outline btn-sm">&laquo; Prev</a>
                    <?php endif; ?>
                    <?php for ($i = max(1, $p['currentPage'] - 2); $i <= min($p['totalPages'], $p['currentPage'] + 2); $i++): ?>
                        <a href="<?= qsApp(['page' => $i]) ?>" class="btn btn-sm <?= $i === $p['currentPage'] ? 'btn-primary' : 'btn-outline' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                    <?php if ($p['currentPage'] < $p['totalPages']): ?>
                        <a href="<?= qsApp(['page' => $p['currentPage'] + 1]) ?>" class="btn btn-outline btn-sm">Next &raquo;</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var inp = document.getElementById('approvedSearchInput');
    var frm = document.getElementById('approvedSearchForm');
    if (inp && frm) {
        var timer;
        inp.addEventListener('input', function() {
            clearTimeout(timer);
            timer = setTimeout(function() { frm.submit(); }, 300);
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
