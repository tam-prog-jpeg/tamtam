<?php
/**
 * applicant/dashboard.php
 * -----------------------------------------------------------------
 * Applicant Applications Dashboard (v3.1):
 *  - Default view displays KPI cards + filterable My Applications
 *    table (with recessed status pill tabs) + latest announcements.
 *  - Personal portfolio graphs are housed cleanly under the
 *    ?tab=analytics switch so the main dashboard stays table-first.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['Applicant']);

$pageTitle   = 'Dashboard';
$currentPage = 'dashboard';

$stmt = mysqli_prepare($conn, "SELECT applicant_id FROM applicants WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$applicantRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
$applicantId = (int) ($applicantRow['applicant_id'] ?? 0);

function count_my($conn, $applicantId, $extraWhere = '')
{
    $sql = "SELECT COUNT(*) c FROM applications WHERE applicant_id = ? $extraWhere";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $applicantId);
    mysqli_stmt_execute($stmt);
    $c = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'] ?? 0;
    mysqli_stmt_close($stmt);
    return (int) $c;
}

$total       = count_my($conn, $applicantId);
$pendingOnly = count_my($conn, $applicantId, "AND status = 'pending'");
$inReview    = count_my($conn, $applicantId, "AND status = 'under_review'");
$evaluated   = count_my($conn, $applicantId, "AND status = 'evaluated'");
$approved    = count_my($conn, $applicantId, "AND status = 'approved'");
$rejected    = count_my($conn, $applicantId, "AND status = 'rejected'");
$returned    = count_my($conn, $applicantId, "AND status = 'returned'");
$pending     = $pendingOnly + $inReview + $evaluated;

$activeTab = (($_GET['tab'] ?? '') === 'analytics') ? 'analytics' : 'applications';
$filterStatus = sanitize_input($_GET['status'] ?? '');
$allowedStatuses = ['pending', 'under_review', 'evaluated', 'returned', 'approved', 'rejected'];
if (!in_array($filterStatus, $allowedStatuses, true)) {
    $filterStatus = '';
}

// Scoped applications list
$where = ['a.applicant_id = ?'];
$types = 'i';
$params = [$applicantId];
if ($filterStatus !== '') {
    $where[] = 'a.status = ?';
    $types .= 's';
    $params[] = $filterStatus;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);
$recentStmt = mysqli_prepare($conn, "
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
    ORDER BY a.submitted_at DESC
    LIMIT 15
");
$recentApps = bind_execute($recentStmt, $types, $params);

// Charts data (loaded only when ?tab=analytics is active)
$myStatusBreakdown = [
    'Approved & Certified'   => $approved,
    'Under Technical Review' => $inReview + $evaluated,
    'Pending Intake Review'  => $pendingOnly,
    'Needs Revision'         => $returned,
    'Rejected'               => $rejected,
];
$myCategories = [];
if ($activeTab === 'analytics') {
    $myCatRes = mysqli_query($conn, "
        SELECT t.type_name, COUNT(a.application_id) AS total_count
        FROM application_types t
        LEFT JOIN applications a ON a.type_id = t.type_id AND a.applicant_id = $applicantId
        WHERE t.is_active = 1
        GROUP BY t.type_id, t.type_name
        ORDER BY t.type_id ASC
    ");
    while ($myCatRes && ($row = mysqli_fetch_assoc($myCatRes))) {
        $myCategories[$row['type_name']] = (int) $row['total_count'];
    }
}

$announcements = mysqli_query($conn, "SELECT * FROM announcements WHERE is_active = 1 ORDER BY posted_at DESC LIMIT 3");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="sub-header-bar">
    <div>
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.07em;color:var(--color-accent-600);margin-bottom:2px;">
            Applicant Portal
        </div>
        <h1 style="font-size:21px;margin:0 0 4px;">
            Welcome, <?= clean(format_person_name($_SESSION['last_name'] ?? '', $_SESSION['first_name'] ?? '', $_SESSION['middle_initial'] ?? '')) ?>
        </h1>
        <div style="font-size:13px;color:var(--color-text-muted);">Track your submitted IP disclosures, PDF attachments, and official determinations.</div>
    </div>
    <div class="action-controls-group" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <?php if (isset($_SESSION['is_verified']) && (int) $_SESSION['is_verified'] === 0): ?>
            <span class="unverified-pill" title="Your account is active and awaiting legitimacy check by IPO Staff / Administrator">
                <i data-lucide="clock" style="width:13px;height:13px;"></i> Pending Verification
            </span>
        <?php endif; ?>
        <div class="category-tabs" style="margin:0;">
            <a href="<?= BASE_URL ?>applicant/dashboard.php" class="tab-pill <?= $activeTab === 'applications' ? 'active' : '' ?>">Applications</a>
            <a href="<?= BASE_URL ?>applicant/dashboard.php?tab=analytics" class="tab-pill <?= $activeTab === 'analytics' ? 'active' : '' ?>">Analytics</a>
        </div>
        <a href="<?= BASE_URL ?>applicant/submit_application.php" class="btn btn-primary btn-sm" data-open-submit-modal title="File a new IP application">
            <i data-lucide="file-plus-2" style="width:14px;height:14px;"></i>
            Submit Application
        </a>
    </div>
</div>

<!-- 4 KPI Cards -->
<div class="kpi-grid" style="margin-bottom:20px;">
    <a href="<?= BASE_URL ?>applicant/dashboard.php" class="kpi-card" style="text-decoration:none;color:inherit;">
        <div class="kpi-card-header">
            <span>My Applications</span>
            <span class="info-icon"><i data-lucide="layers" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($total) ?></div>
            <?= render_kpi_sparkline($total, 'primary') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="folder-check" style="width:13px;height:13px;"></i>
            <span>Total submitted filings</span>
        </div>
    </a>

    <a href="<?= BASE_URL ?>applicant/dashboard.php?status=pending" class="kpi-card" style="text-decoration:none;color:inherit;">
        <div class="kpi-card-header">
            <span>In Processing</span>
            <span class="info-icon"><i data-lucide="clock" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($pending) ?></div>
            <?= render_kpi_sparkline($pending, 'amber') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="clock" style="width:13px;height:13px;color:var(--color-text-subtle);"></i>
            <span>Screening &amp; examination</span>
        </div>
    </a>

    <a href="<?= BASE_URL ?>applicant/dashboard.php?status=approved" class="kpi-card" style="text-decoration:none;color:inherit;">
        <div class="kpi-card-header">
            <span>Approved Applications</span>
            <span class="info-icon"><i data-lucide="award" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($approved) ?></div>
            <?= render_kpi_sparkline($approved, 'green') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="check-circle" style="width:13px;height:13px;color:var(--color-success);"></i>
            <span>Certified in IP registry</span>
        </div>
    </a>

    <a href="<?= BASE_URL ?>applicant/dashboard.php?status=returned" class="kpi-card" style="text-decoration:none;color:inherit;">
        <div class="kpi-card-header">
            <span>Returned / Rejected</span>
            <span class="info-icon"><i data-lucide="alert-circle" style="width:14px;height:14px;"></i></span>
        </div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format($returned + $rejected) ?></div>
            <?= render_kpi_sparkline($returned + $rejected, 'red') ?>
        </div>
        <div class="kpi-card-footer">
            <i data-lucide="rotate-ccw" style="width:13px;height:13px;color:var(--color-accent-600);"></i>
            <span><?= $returned ?> needing revision</span>
        </div>
    </a>
</div>

<?php if ($activeTab === 'analytics'): ?>
    <!-- Analytics View (Dedicated Tab) -->
    <div class="grid-2" style="margin-bottom:24px;">
        <div class="card">
            <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
                <div>
                    <h3 style="margin:0 0 2px;font-size:15px;font-weight:700;">My Application Status Overview</h3>
                    <span style="font-size:12px;color:var(--color-text-muted);">Current progress across all your filings</span>
                </div>
                <span class="badge badge-secondary tabular" style="font-size:11px;"><?= $total ?> Total</span>
            </div>
            <div class="card-body" style="display:flex;flex-direction:column;align-items:center;justify-content:center;padding:18px 20px;">
                <div style="position:relative;height:210px;width:100%;max-width:260px;">
                    <canvas id="applicantStatusDoughnut" aria-label="Doughnut chart of your application statuses"></canvas>
                </div>
                <div style="margin-top:12px;display:flex;flex-wrap:wrap;gap:8px 12px;justify-content:center;font-size:11.5px;color:var(--color-text-muted);">
                    <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:7px;height:7px;border-radius:50%;background:#105430;"></span> Approved (<?= $myStatusBreakdown['Approved & Certified'] ?>)</span>
                    <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:7px;height:7px;border-radius:50%;background:#648B76;"></span> In Review (<?= $myStatusBreakdown['Under Technical Review'] ?>)</span>
                    <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:7px;height:7px;border-radius:50%;background:#A3ABA6;"></span> Pending (<?= $myStatusBreakdown['Pending Intake Review'] ?>)</span>
                    <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:7px;height:7px;border-radius:50%;background:#D9622B;"></span> Revision (<?= $myStatusBreakdown['Needs Revision'] ?>)</span>
                    <span style="display:inline-flex;align-items:center;gap:5px;"><span style="width:7px;height:7px;border-radius:50%;background:#9E534B;"></span> Rejected (<?= $myStatusBreakdown['Rejected'] ?>)</span>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
                <div>
                    <h3 style="margin:0 0 2px;font-size:15px;font-weight:700;">My Portfolio by IP Category</h3>
                    <span style="font-size:12px;color:var(--color-text-muted);">Classification distribution of your submissions</span>
                </div>
                <span class="badge badge-secondary" style="font-size:11px;">RA 8293</span>
            </div>
            <div class="card-body" style="padding:18px 20px;">
                <div style="position:relative;height:245px;width:100%;">
                    <canvas id="applicantCategoryChart" aria-label="Bar chart of your applications by IP category"></canvas>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        function appTheme() {
            const dark = document.documentElement.getAttribute('data-theme') === 'dark';
            return {
                tick: dark ? '#8B949E' : '#5A605C',
                grid: dark ? '#21262D' : '#F0F0EE',
                ring: dark ? '#161B22' : '#FFFFFF',
                tipBg: dark ? '#1C2128' : '#FFFFFF',
                tipTitle: dark ? '#F0F6FC' : '#161816',
                tipBody: dark ? '#8B949E' : '#5A605C',
                tipBorder: dark ? '#30363D' : '#E7E8E5',
                green: dark ? '#3FB950' : '#105430',
                sage: dark ? '#58A6FF' : '#8FA99A',
                hover: dark ? '#FFA657' : '#B84718',
                doughnut: dark
                    ? ['#3FB950', '#58A6FF', '#6E7681', '#F0883E', '#FF7B72']
                    : ['#105430', '#648B76', '#A3ABA6', '#D9622B', '#9E534B']
            };
        }
        const tc0 = appTheme();
        const catVals = <?= json_encode(array_values($myCategories), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const monoCols = function (vals, tc) {
            const m = Math.max(0, ...vals);
            return vals.map(function (v) { return (m > 0 && v === m) ? tc.green : tc.sage; });
        };
        let statusChart = null;
        let catChart = null;

        const sEl = document.getElementById('applicantStatusDoughnut');
        if (sEl) {
            statusChart = new Chart(sEl, {
                type: 'doughnut',
                data: { labels: <?= json_encode(array_keys($myStatusBreakdown), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, datasets: [{ data: <?= json_encode(array_values($myStatusBreakdown), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, backgroundColor: tc0.doughnut, borderWidth: 2, borderColor: tc0.ring, hoverOffset: 5 }] },
                options: { responsive: true, maintainAspectRatio: false, cutout: '70%', plugins: { legend: { display: false }, tooltip: { backgroundColor: tc0.tipBg, titleColor: tc0.tipTitle, bodyColor: tc0.tipBody, borderColor: tc0.tipBorder, borderWidth: 1, padding: 10, cornerRadius: 8 } } }
            });
        }
        const cEl = document.getElementById('applicantCategoryChart');
        if (cEl) {
            catChart = new Chart(cEl, {
                type: 'bar',
                data: { labels: <?= json_encode(array_keys($myCategories), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, datasets: [{ label: 'Applications', data: catVals, backgroundColor: monoCols(catVals, tc0), hoverBackgroundColor: tc0.hover, borderRadius: 6, maxBarThickness: 30 }] },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: { backgroundColor: tc0.tipBg, titleColor: tc0.tipTitle, bodyColor: tc0.tipBody, borderColor: tc0.tipBorder, borderWidth: 1, padding: 10, cornerRadius: 8 } },
                    scales: { x: { grid: { display: false }, ticks: { color: tc0.tick, font: { family: 'Public Sans', size: 11 } } }, y: { beginAtZero: true, grid: { color: tc0.grid }, ticks: { precision: 0, color: tc0.tick, font: { family: 'Public Sans', size: 11 } } } }
                }
            });
        }
        window.addEventListener('zppsu:themechange', function () {
            const tc = appTheme();
            if (statusChart) {
                statusChart.data.datasets[0].backgroundColor = tc.doughnut;
                statusChart.data.datasets[0].borderColor = tc.ring;
                Object.assign(statusChart.options.plugins.tooltip, { backgroundColor: tc.tipBg, titleColor: tc.tipTitle, bodyColor: tc.tipBody, borderColor: tc.tipBorder });
                statusChart.update();
            }
            if (catChart) {
                catChart.data.datasets[0].backgroundColor = monoCols(catVals, tc);
                catChart.data.datasets[0].hoverBackgroundColor = tc.hover;
                catChart.options.scales.x.ticks.color = tc.tick;
                catChart.options.scales.y.ticks.color = tc.tick;
                catChart.options.scales.y.grid.color = tc.grid;
                Object.assign(catChart.options.plugins.tooltip, { backgroundColor: tc.tipBg, titleColor: tc.tipTitle, bodyColor: tc.tipBody, borderColor: tc.tipBorder });
                catChart.update();
            }
        });
    });
    </script>
<?php else: ?>
    <!-- Default Applications View -->
    <div style="margin-bottom:14px;">
        <div class="category-pill-tabs">
            <a href="<?= BASE_URL ?>applicant/dashboard.php" class="category-pill <?= $filterStatus === '' ? 'active' : '' ?>"><span>All</span><span class="count"><?= $total ?></span></a>
            <a href="<?= BASE_URL ?>applicant/dashboard.php?status=pending" class="category-pill <?= $filterStatus === 'pending' ? 'active' : '' ?>"><span>Pending</span><span class="count"><?= $pendingOnly ?></span></a>
            <a href="<?= BASE_URL ?>applicant/dashboard.php?status=under_review" class="category-pill <?= $filterStatus === 'under_review' ? 'active' : '' ?>"><span>In Review</span><span class="count"><?= $inReview ?></span></a>
            <a href="<?= BASE_URL ?>applicant/dashboard.php?status=evaluated" class="category-pill <?= $filterStatus === 'evaluated' ? 'active' : '' ?>"><span>Recommended</span><span class="count"><?= $evaluated ?></span></a>
            <a href="<?= BASE_URL ?>applicant/dashboard.php?status=returned" class="category-pill <?= $filterStatus === 'returned' ? 'active' : '' ?>"><span>Revision</span><span class="count"><?= $returned ?></span></a>
            <a href="<?= BASE_URL ?>applicant/dashboard.php?status=approved" class="category-pill <?= $filterStatus === 'approved' ? 'active' : '' ?>"><span>Approved</span><span class="count"><?= $approved ?></span></a>
            <a href="<?= BASE_URL ?>applicant/dashboard.php?status=rejected" class="category-pill <?= $filterStatus === 'rejected' ? 'active' : '' ?>"><span>Rejected</span><span class="count"><?= $rejected ?></span></a>
        </div>
    </div>

    <div class="card" style="margin-bottom:20px;">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;padding:15px 20px;">
            <div style="display:flex;align-items:center;gap:8px;">
                <h3 style="margin:0;font-size:15px;font-weight:700;">My IP Applications</h3>
                <span class="badge badge-secondary tabular" style="font-size:11px;"><?= mysqli_num_rows($recentApps) ?></span>
            </div>
            <a href="<?= BASE_URL ?>applicant/my_applications.php" class="btn btn-outline btn-sm">View Full List</a>
        </div>
        <div class="table-wrap">
            <?php if (mysqli_num_rows($recentApps) === 0): ?>
                <div class="empty-state" style="padding:44px 20px;text-align:center;">
                    <i data-lucide="file-question" style="width:34px;height:34px;color:var(--color-text-subtle);margin-bottom:8px;"></i>
                    <p style="margin:0;color:var(--color-text-muted);font-size:13.5px;">
                        <?= $filterStatus !== '' ? 'No filings with this status.' : "You haven't submitted any applications yet." ?>
                    </p>
                    <?php if ($filterStatus !== ''): ?>
                        <a href="<?= BASE_URL ?>applicant/dashboard.php" class="btn btn-outline btn-sm" style="margin-top:12px;">Show All</a>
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
                    <?php while ($a = mysqli_fetch_assoc($recentApps)): ?>
                    <tr>
                        <td><a href="<?= BASE_URL ?>applicant/application_view.php?id=<?= (int) $a['application_id'] ?>" class="tracking-chip" style="text-decoration:none;" title="<?= clean($a['title']) ?>"><?= clean($a['tracking_code']) ?></a></td>
                        <td>
                            <div style="font-family:var(--font-mono);font-size:12px;font-weight:700;color:var(--color-text);white-space:nowrap;"><?= clean(format_user_row_name($a)) ?></div>
                            <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($a['email']) ?></div>
                        </td>
                        <td>
                            <div style="font-size:12.5px;font-weight:600;color:var(--color-text);"><?= clean($a['department_name'] ?: ($a['college_code'] ?: '—')) ?></div>
                            <?php if (!empty($a['college_name']) && !empty($a['department_name'])): ?>
                                <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($a['college_code']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-role-applicant">Applicant</span></td>
                        <td>
                            <span class="badge badge-secondary"><?= clean(get_application_category_label($a)) ?></span>
                            <div style="font-size:11px;color:var(--color-text-muted);max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:3px;" title="<?= clean($a['title']) ?>"><?= clean($a['title']) ?></div>
                        </td>
                        <td style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                            <?= !empty($a['eval_last_name']) ? clean(format_user_row_name($a, 'eval_')) : '<span style="font-family:var(--font-body);color:var(--color-text-subtle);">Unassigned</span>' ?>
                        </td>
                        <td><span class="badge <?= status_badge_class($a['status']) ?>"><?= status_label($a['status']) ?></span></td>
                        <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;"><?= format_date($a['submitted_at'], 'M d, Y') ?></td>
                        <td style="text-align:right;white-space:nowrap;">
                            <div style="display:inline-flex;gap:6px;">
                                <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>applicant/receipt.php?id=<?= (int) $a['application_id'] ?>" target="_blank" title="Official Filing Receipt">
                                    <i data-lucide="receipt-text" style="width:13px;height:13px;"></i> Receipt
                                </a>
                                <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>applicant/application_view.php?id=<?= (int) $a['application_id'] ?>">
                                    <i data-lucide="eye" style="width:13px;height:13px;"></i> View
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;padding:15px 20px;">
            <h3 style="margin:0;font-size:15px;font-weight:700;">Latest Announcements</h3>
            <span style="font-size:11.5px;color:var(--color-text-subtle);">ZPPSU-IPO</span>
        </div>
        <div class="card-body" style="padding:18px 20px;">
            <?php if (!$announcements || mysqli_num_rows($announcements) === 0): ?>
                <div class="empty-state" style="padding:20px;text-align:center;">
                    <i data-lucide="megaphone" style="width:24px;height:24px;color:var(--color-text-subtle);margin-bottom:6px;"></i>
                    <p style="margin:0;font-size:13px;color:var(--color-text-muted);">No active announcements at this time.</p>
                </div>
            <?php else: ?>
                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));gap:16px;">
                    <?php while ($an = mysqli_fetch_assoc($announcements)): ?>
                    <div style="padding:14px 16px;border-radius:11px;background:var(--color-surface-subtle);border:1px solid var(--color-border-subtle);">
                        <strong style="font-family:var(--font-serif);font-size:13.5px;font-weight:700;letter-spacing:-0.01em;color:var(--color-text);display:block;margin-bottom:4px;"><?= clean($an['title']) ?></strong>
                        <p style="font-size:12.5px;color:var(--color-text-muted);margin:0 0 8px;line-height:1.55;"><?= clean($an['content']) ?></p>
                        <span style="font-family:var(--font-mono);font-size:11px;color:var(--color-text-subtle);"><?= format_date($an['posted_at'], 'M d, Y') ?></span>
                    </div>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
