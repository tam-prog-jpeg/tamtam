<?php
/**
 * admin/applicants.php
 * -----------------------------------------------------------------
 * Directory of every applicant profile (users with role Applicant,
 * joined to their extended applicants record). Search + filter by
 * applicant type / college / department, with pagination.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/email_notifications.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'Applicants';
$currentPage = 'applicants';
$hasSoftDel  = ensure_user_soft_delete_columns($conn);

// ---- Handle soft-delete / clear-all ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $applicantId = (int) ($_POST['applicant_id'] ?? 0);
        $delCond = $hasSoftDel ? ' AND u.deleted_at IS NULL' : '';
        $userStmt = mysqli_prepare($conn, "SELECT ap.user_id, u.username, u.first_name, u.middle_initial, u.last_name FROM applicants ap JOIN users u ON u.user_id = ap.user_id WHERE ap.applicant_id = ?{$delCond} LIMIT 1");
        mysqli_stmt_bind_param($userStmt, 'i', $applicantId);
        mysqli_stmt_execute($userStmt);
        $apRow = mysqli_fetch_assoc(mysqli_stmt_get_result($userStmt));
        mysqli_stmt_close($userStmt);

        if ($apRow && $hasSoftDel) {
            $userId = (int) $apRow['user_id'];
            $actorId = (int) $_SESSION['user_id'];
            $del = mysqli_prepare($conn, "UPDATE users SET deleted_at = NOW(), deleted_by = ?, status = 'inactive' WHERE user_id = ? AND deleted_at IS NULL LIMIT 1");
            mysqli_stmt_bind_param($del, 'ii', $actorId, $userId);
            mysqli_stmt_execute($del);
            $affected = mysqli_stmt_affected_rows($del);
            mysqli_stmt_close($del);
            if ($affected === 1) {
                $fmt = format_user_row_name($apRow);
                log_audit($conn, $actorId, 'soft_delete_applicant', "Soft-deleted applicant #{$applicantId} (user #{$userId}, @{$apRow['username']}) — filings preserved");
                set_flash('success', "Moved {$fmt} (@{$apRow['username']}) to Deleted / Archived. All filed IP applications and PDF disclosures remain preserved; restore anytime under User Accounts → Deleted / Archived.");
            } else {
                set_flash('info', 'Applicant account is already archived.');
            }
        } else {
            set_flash('error', 'Active applicant not found.');
        }
    }

    if ($action === 'toggle_verify') {
        $applicantId = (int) ($_POST['applicant_id'] ?? 0);
        $targetState = (int) ($_POST['verify_state'] ?? 1) === 1 ? 1 : 0;
        $delCond = $hasSoftDel ? ' AND u.deleted_at IS NULL' : '';
        $uStmt = mysqli_prepare($conn, "SELECT u.user_id, u.first_name, u.middle_initial, u.last_name, u.is_verified FROM applicants ap JOIN users u ON u.user_id = ap.user_id WHERE ap.applicant_id = ?{$delCond} LIMIT 1");
        mysqli_stmt_bind_param($uStmt, 'i', $applicantId);
        mysqli_stmt_execute($uStmt);
        $uRow = mysqli_fetch_assoc(mysqli_stmt_get_result($uStmt));
        mysqli_stmt_close($uStmt);
        if ($uRow) {
            $prevState = (int) ($uRow['is_verified'] ?? 0);
            $fmt = format_user_row_name($uRow);
            if ($prevState === $targetState) {
                set_flash('info', $targetState ? "{$fmt} is already verified." : "{$fmt} is already pending verification.");
            } else {
                $upd = mysqli_prepare($conn, "UPDATE users SET is_verified = ? WHERE user_id = ? AND is_verified = ?");
                mysqli_stmt_bind_param($upd, 'iii', $targetState, $uRow['user_id'], $prevState);
                mysqli_stmt_execute($upd);
                $changedRows = mysqli_stmt_affected_rows($upd);
                mysqli_stmt_close($upd);
                if ($changedRows !== 1) {
                    set_flash('info', $targetState ? "{$fmt} is already verified." : "{$fmt} is already pending verification.");
                    redirect('admin/applicants.php');
                }
                log_audit($conn, $_SESSION['user_id'], $targetState ? 'verify_applicant' : 'unverify_applicant', "Applicant #{$applicantId} ({$fmt}) is_verified={$targetState}");
                create_notification(
                    $conn,
                    (int) $uRow['user_id'],
                    $targetState ? 'Account Verified & Approved' : 'Account Verification Pending',
                    $targetState ? 'Your ZPPSU-IPO applicant account has been verified and approved. You may now sign in.' : 'Your account verification status was reset to pending review.',
                    'applicant/profile.php'
                );
                if ($targetState === 1) {
                    $mailRes = dispatch_account_verified_email($conn, (int) $uRow['user_id'], (int) $_SESSION['user_id']);
                    $mailHint = ($mailRes['sent'] ?? 0) > 0
                        ? ' Approval email sent.'
                        : (($mailRes['failed'] ?? 0) > 0 ? ' (Email delivery failed — see Settings → Email Logs.)' : '');
                    set_flash('success', "Verified and approved account for {$fmt}.{$mailHint}");
                } else {
                    set_flash('success', "Verification revoked for {$fmt}. They cannot log in until approved again.");
                }
            }
        }
    }

    if ($action === 'clear_all') {
        $confirmPhrase = trim((string) ($_POST['confirm_phrase'] ?? ''));
        $adminPassword = (string) ($_POST['admin_password'] ?? '');
        if ($confirmPhrase !== 'DELETE' || !verify_actor_password($conn, (int) $_SESSION['user_id'], $adminPassword)) {
            log_audit($conn, $_SESSION['user_id'], 'soft_delete_all_applicants_denied', 'Blocked bulk applicant archive due to failed confirmation or password re-authentication');
            set_flash('error', 'Archive aborted: you must type DELETE and confirm your administrator password.');
            redirect('admin/applicants.php');
        }
        $appRoleId = get_role_id($conn, ROLE_APPLICANT);
        $actorId   = (int) $_SESSION['user_id'];
        if ($hasSoftDel && $appRoleId > 0) {
            $arc = mysqli_prepare($conn, "UPDATE users SET deleted_at = NOW(), deleted_by = ?, status = 'inactive' WHERE role_id = ? AND deleted_at IS NULL");
            mysqli_stmt_bind_param($arc, 'ii', $actorId, $appRoleId);
            mysqli_stmt_execute($arc);
            $arcCount = mysqli_stmt_affected_rows($arc);
            mysqli_stmt_close($arc);
            log_audit($conn, $actorId, 'soft_delete_all_applicants', "Archived {$arcCount} active applicant account(s) via soft deletion (password re-authenticated); IP filings preserved");
            set_flash('success', "Archived {$arcCount} applicant account(s) via soft deletion. All filed IP applications and PDF disclosures remain preserved; restore individual accounts under User Accounts → Deleted / Archived.");
        }
    }
    redirect('admin/applicants.php');
}

$search    = sanitize_input($_GET['q'] ?? '');
$type      = sanitize_input($_GET['applicant_type'] ?? '');
$verifiedF = isset($_GET['verified']) && $_GET['verified'] !== '' ? sanitize_input($_GET['verified']) : '';
$unitParam = sanitize_input($_GET['unit'] ?? '');
if ($unitParam === '' && !empty($_GET['department_id'])) {
    $unitParam = 'd:' . (int) $_GET['department_id'];
}
$page      = max(1, (int) ($_GET['page'] ?? 1));
$perPage   = 10;

// ---- Overall Stats for KPI cards ----
$kpiWhere = $hasSoftDel ? 'WHERE u.deleted_at IS NULL' : '';
$kpiRes = mysqli_query($conn, "
    SELECT 
        COUNT(*) AS total_all,
        COALESCE(SUM(ap.applicant_type = 'Student'), 0) AS total_students,
        COALESCE(SUM(ap.applicant_type IN ('Faculty', 'Staff')), 0) AS total_faculty_staff,
        COALESCE(SUM(u.is_verified = 0), 0) AS total_unverified
    FROM applicants ap
    JOIN users u ON u.user_id = ap.user_id
    {$kpiWhere}
");
$kpiStats = mysqli_fetch_assoc($kpiRes) ?: [
    'total_all' => 0,
    'total_students' => 0,
    'total_faculty_staff' => 0,
    'total_unverified' => 0
];

$where = []; $types = ''; $params = [];
if ($hasSoftDel) {
    $where[] = "u.deleted_at IS NULL";
}

if ($search !== '') {
    $where[] = "(u.last_name LIKE ? OR u.first_name LIKE ? OR CONCAT(u.last_name, ', ', u.first_name) LIKE ? OR CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ? OR u.username LIKE ? OR c.college_name LIKE ? OR c.college_code LIKE ?)";
    $like = "%$search%";
    $types .= 'ssssssss';
    array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
}
if ($type !== '') {
    $where[] = "ap.applicant_type = ?";
    $types .= 's'; $params[] = $type;
}
if ($verifiedF === '0' || $verifiedF === '1') {
    $where[] = "u.is_verified = ?";
    $types .= 'i'; $params[] = (int) $verifiedF;
}
apply_unit_filter($unitParam, 'ap', $where, $types, $params);
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS total FROM applicants ap JOIN users u ON u.user_id = ap.user_id LEFT JOIN colleges c ON c.college_id = ap.college_id $whereSql
");
$countResult = bind_execute($countStmt, $types, $params);
$totalRows = mysqli_fetch_assoc($countResult)['total'] ?? 0;
mysqli_stmt_close($countStmt);

$p = paginate($totalRows, $perPage, $page);

$listStmt = mysqli_prepare($conn, "
    SELECT ap.applicant_id, ap.applicant_type, u.user_id, u.first_name, u.middle_initial, u.last_name, u.email, u.contact_number, u.status, u.is_verified, u.avatar,
           c.college_name, c.college_code, d.department_name,
           (SELECT COUNT(*) FROM applications a WHERE a.applicant_id = ap.applicant_id) AS total_applications
    FROM applicants ap
    JOIN users u ON u.user_id = ap.user_id
    LEFT JOIN colleges c ON c.college_id = ap.college_id
    LEFT JOIN departments d ON d.department_id = ap.department_id
    $whereSql
    ORDER BY u.is_verified ASC, u.last_name ASC, u.first_name ASC
    LIMIT {$p['perPage']} OFFSET {$p['offset']}
");
$applicants = bind_execute($listStmt, $types, $params);

$unitOptions = load_unit_filter_options($conn);

function qs2($overrides = [])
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
        <h1>Applicant Registry</h1>
        <p>Directory of student, faculty, and external innovators registered within ZPPSU-IPO.</p>
    </div>
    <div class="sub-header-actions">
        <?php if ($kpiStats['total_all'] > 0): ?>
        <button type="button" class="btn btn-danger btn-sm" data-modal-target="#clearAllApplicantsModal" aria-haspopup="dialog">
            <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
            Archive All Applicants
        </button>
        <?php endif; ?>
    </div>
</div>

<!-- 2. KPI Summary Grid with ZPPSU Sparklines -->
<div class="kpi-grid" style="margin-bottom:20px;">
    <div class="kpi-card">
        <div class="kpi-card-header"><span>Total Applicants</span></div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format((int)$kpiStats['total_all']) ?></div>
            <?= render_kpi_sparkline((int)$kpiStats['total_all'], 'primary') ?>
        </div>
        <div class="kpi-card-footer"><span>Registered profiles</span></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card-header"><span>Student Creators</span></div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular" style="color:var(--color-primary-600);"><?= number_format((int)$kpiStats['total_students']) ?></div>
            <?= render_kpi_sparkline((int)$kpiStats['total_students'], 'teal') ?>
        </div>
        <div class="kpi-card-footer"><span>University students</span></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card-header"><span>Faculty &amp; Staff</span></div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular" style="color:var(--color-success-text);"><?= number_format((int)$kpiStats['total_faculty_staff']) ?></div>
            <?= render_kpi_sparkline((int)$kpiStats['total_faculty_staff'], 'green') ?>
        </div>
        <div class="kpi-card-footer"><span>Institutional personnel</span></div>
    </div>
    <a href="<?= qs2(['verified' => '0', 'page' => 1]) ?>" class="kpi-card" style="text-decoration:none;color:inherit;">
        <div class="kpi-card-header"><span>Pending Verification</span></div>
        <div class="kpi-card-main">
            <div class="kpi-card-value tabular"><?= number_format((int)$kpiStats['total_unverified']) ?></div>
            <?= render_kpi_sparkline((int)$kpiStats['total_unverified'], 'orange') ?>
        </div>
        <div class="kpi-card-footer"><span>Awaiting legitimacy check</span></div>
    </a>
</div>

<!-- 3. Category & Verification Filter Tabs -->
<div class="category-tabs" style="margin-bottom:16px;">
    <a href="<?= qs2(['applicant_type' => '', 'verified' => '', 'page' => 1]) ?>" class="tab-pill <?= ($type === '' && $verifiedF === '') ? 'active' : '' ?>">
        All Applicants <span class="tab-count"><?= (int)$kpiStats['total_all'] ?></span>
    </a>
    <a href="<?= qs2(['verified' => '0', 'page' => 1]) ?>" class="tab-pill <?= $verifiedF === '0' ? 'active' : '' ?>">
        Unverified <span class="tab-count"><?= (int)$kpiStats['total_unverified'] ?></span>
    </a>
    <a href="<?= qs2(['applicant_type' => 'Student', 'verified' => '', 'page' => 1]) ?>" class="tab-pill <?= $type === 'Student' ? 'active' : '' ?>">
        Students <span class="tab-count"><?= (int)$kpiStats['total_students'] ?></span>
    </a>
    <a href="<?= qs2(['applicant_type' => 'Faculty', 'verified' => '', 'page' => 1]) ?>" class="tab-pill <?= $type === 'Faculty' ? 'active' : '' ?>">
        Faculty
    </a>
    <a href="<?= qs2(['applicant_type' => 'Staff', 'verified' => '', 'page' => 1]) ?>" class="tab-pill <?= $type === 'Staff' ? 'active' : '' ?>">
        Staff
    </a>
</div>

<!-- 4. Search & Filter Bar (Live Search without Filter button) -->
<div class="card" style="margin-bottom:20px;border-radius:var(--radius-lg);">
    <div class="card-body" style="padding:16px 20px;">
        <form method="GET" action="<?= BASE_URL ?>admin/applicants.php" id="applicantsFilterForm" style="display:grid;grid-template-columns:2fr 1.5fr auto;gap:12px;align-items:end;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label-eyebrow" for="applicantSearchInput">Real-time Search Applicants</label>
                <div class="input-icon-wrap has-left-icon">
                    <i data-lucide="search" class="input-icon-left"></i>
                    <input type="text" name="q" id="applicantSearchInput" class="form-control" placeholder="Type name, email, or username…" value="<?= clean($search) ?>" autocomplete="off">
                </div>
            </div>

            <?php if (!empty($type)): ?>
                <input type="hidden" name="applicant_type" value="<?= clean($type) ?>">
            <?php endif; ?>

            <?php if ($verifiedF !== ''): ?>
                <input type="hidden" name="verified" value="<?= clean($verifiedF) ?>">
            <?php endif; ?>

            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label-eyebrow" for="filterDeptSelect">Office / College / Department</label>
                <select name="unit" id="filterDeptSelect" class="form-control form-select">
                    <option value="">All Colleges &amp; Offices</option>
                    <optgroup label="Colleges &amp; University Offices">
                        <?php foreach ($unitOptions['colleges'] as $cItem): $val = 'c:' . $cItem['college_id']; ?>
                            <option value="<?= $val ?>" <?= $unitParam === $val ? 'selected' : '' ?>>
                                <?= clean($cItem['college_code'] . ' — ' . $cItem['college_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php if (!empty($unitOptions['departments'])): ?>
                    <optgroup label="Academic Departments">
                        <?php foreach ($unitOptions['departments'] as $dItem): $val = 'd:' . $dItem['department_id']; ?>
                            <option value="<?= $val ?>" <?= $unitParam === $val ? 'selected' : '' ?>>
                                <?= clean($dItem['department_name'] . ' (' . $dItem['college_code'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endif; ?>
                </select>
            </div>

            <?php if ($search !== '' || $unitParam !== '' || !empty($type) || $verifiedF !== ''): ?>
                <div>
                    <a href="<?= BASE_URL ?>admin/applicants.php" class="btn btn-outline btn-sm" style="height:42px;display:inline-flex;align-items:center;padding:0 14px;">Reset</a>
                </div>
            <?php else: ?>
                <div></div>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- 5. Applicants Data Table -->
<div class="card">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
        <div style="display:flex;align-items:center;gap:10px;">
            <h3>Applicant Profiles</h3>
            <span class="badge badge-secondary" style="font-size:11px;"><?= (int) $totalRows ?> Registered</span>
        </div>
        <div style="font-size:12px;color:var(--color-text-muted);">
            Page <?= (int)$p['currentPage'] ?> of <?= (int)$p['totalPages'] ?>
        </div>
    </div>
    <div class="table-wrap">
        <?php if (mysqli_num_rows($applicants) === 0): ?>
            <div class="empty-state">
                <div class="empty-state-icon">
                    <svg class="lucide-icon" aria-hidden="true" style="width:32px;height:32px;stroke-width:1.5;" viewBox="0 0 24 24"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                </div>
                <h4>No applicants found</h4>
                <p>No applicant records match your search criteria or chosen filter options.</p>
                <a href="<?= BASE_URL ?>admin/applicants.php" class="btn btn-outline btn-sm" style="margin-top:10px;">Clear Filter</a>
            </div>
        <?php else: ?>
        <table class="data-table" aria-label="Registered applicants directory">
            <thead>
                <tr>
                    <th scope="col">Applicant Details</th>
                    <th scope="col">Type</th>
                    <th scope="col">Office / Department</th>
                    <th scope="col">Contact</th>
                    <th scope="col">Filings</th>
                    <th scope="col">Status</th>
                    <th scope="col" style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($a = mysqli_fetch_assoc($applicants)): 
                    $initials = person_initials($a['first_name'] ?? '', $a['last_name'] ?? '');
                    $aHasImg  = user_avatar_url($a['avatar'] ?? null) !== null;
                    $aFmtName = format_user_row_name($a);
                ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div class="table-avatar-circle<?= $aHasImg ? ' has-avatar-img' : '' ?>">
                                <?= render_avatar_inner($a['avatar'] ?? null, $initials, 34, $aHasImg ? $aFmtName : '') ?>
                            </div>
                            <div>
                                <div style="font-weight:700;font-family:var(--font-mono);font-size:12px;color:var(--color-text);"><?= clean($aFmtName) ?></div>
                                <div style="font-size:11.5px;color:var(--color-text-muted);"><?= clean($a['email']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="badge badge-info" style="font-size:11px;">
                            <?= clean($a['applicant_type']) ?>
                        </span>
                    </td>
                    <td>
                        <div style="font-size:12.5px;font-weight:600;color:var(--color-text);">
                            <?= clean($a['department_name'] ?: ($a['college_name'] ?? '—')) ?>
                        </div>
                        <?php if ($a['department_name'] && $a['college_name']): ?>
                            <div style="font-size:11px;color:var(--color-text-muted);"><?= clean($a['college_name']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="font-family:var(--font-mono);font-size:12px;color:var(--color-text-muted);">
                        <?= clean($a['contact_number'] ?: '—') ?>
                    </td>
                    <td>
                        <span class="badge badge-secondary" style="font-size:11px;font-weight:600;">
                            <?= (int) $a['total_applications'] ?> <?= ((int)$a['total_applications'] === 1) ? 'app' : 'apps' ?>
                        </span>
                    </td>
                    <td>
                        <?php if (!empty($a['is_verified'])): ?>
                            <span class="verified-pill"><i data-lucide="check-circle-2" style="width:11px;height:11px;"></i> Verified</span>
                        <?php else: ?>
                            <span class="unverified-pill"><i data-lucide="clock" style="width:11px;height:11px;"></i> Unverified</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right;">
                        <div style="display:inline-flex;gap:6px;justify-content:flex-end;align-items:center;">
                            <form method="POST" style="margin:0;display:inline-flex;">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="action" value="toggle_verify">
                                <input type="hidden" name="applicant_id" value="<?= (int) $a['applicant_id'] ?>">
                                <input type="hidden" name="verify_state" value="<?= !empty($a['is_verified']) ? 0 : 1 ?>">
                                <?php if (empty($a['is_verified'])): ?>
                                    <button type="submit" class="btn btn-primary btn-sm" title="Verify account legitimacy">Verify</button>
                                <?php else: ?>
                                    <button type="submit" class="btn btn-outline btn-sm" title="Revoke verification">Unverify</button>
                                <?php endif; ?>
                            </form>
                            <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>admin/applicant_view.php?id=<?= $a['applicant_id'] ?>" title="View Profile & Submissions">
                                <i data-lucide="eye" style="width:13px;height:13px;"></i> View
                            </a>
                            <form method="POST" data-confirm="Move this applicant account to Deleted / Archived? They will immediately lose login access, while all filed IP applications, PDF documents, and RA 8293 status histories remain preserved. You can restore the account anytime in User Accounts." data-confirm-title="Archive / Soft-Delete Applicant" data-confirm-ok="Move to Deleted" data-confirm-loading="Archiving…" data-confirm-tone="danger" style="margin:0;display:inline-flex;">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="applicant_id" value="<?= $a['applicant_id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Soft-delete Applicant Account">
                                    <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
                                    Delete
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
        <a href="<?= qs2(['page' => $p['currentPage'] - 1]) ?>" class="page-link" title="Previous Page" aria-label="Previous page">&laquo;</a>
    <?php endif; ?>
    <?php for ($i = 1; $i <= $p['totalPages']; $i++): ?>
        <a href="<?= qs2(['page' => $i]) ?>" class="<?= $i === $p['currentPage'] ? 'active' : '' ?>"<?= $i === $p['currentPage'] ? ' aria-current="page"' : '' ?>><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($p['currentPage'] < $p['totalPages']): ?>
        <a href="<?= qs2(['page' => $p['currentPage'] + 1]) ?>" class="page-link" title="Next Page" aria-label="Next page">&raquo;</a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<!-- 7. Clear All confirmation modal -->
<div class="modal-overlay" id="clearAllApplicantsModal" role="alertdialog" aria-modal="true" aria-hidden="true" aria-labelledby="clearAllApplicantsTitle" aria-describedby="clearAllApplicantsDesc">
    <div class="modal-box modal-sm" role="document">
        <form method="POST">
            <div class="modal-head">
                <div class="modal-head-brand">
                    <div class="modal-icon-tile is-danger" aria-hidden="true">
                        <i data-lucide="alert-triangle" aria-hidden="true" style="width:18px;height:18px;"></i>
                    </div>
                    <div>
                        <div class="modal-eyebrow">Bulk Soft-Delete</div>
                        <h3 id="clearAllApplicantsTitle">Archive All Applicant Accounts</h3>
                        <p class="modal-subtitle">Reversible soft deletion — IP filings stay preserved.</p>
                    </div>
                </div>
                <button type="button" class="modal-close" data-modal-close aria-label="Close modal">
                    <i data-lucide="x" aria-hidden="true" style="width:16px;height:16px;"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="modal-callout is-danger" id="clearAllApplicantsDesc">
                    This operation will soft-delete <strong>every active applicant user account</strong> and immediately disable their sign-in access. Submitted IP applications, uploaded PDF disclosures, evaluations, and audit logs remain <strong>preserved</strong>, and accounts can be restored individually in <strong>User Accounts &rarr; Deleted / Archived</strong>.
                </div>
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="clear_all">
                <div class="form-group">
                    <label class="form-label" for="clearAllApplicantsConfirmInput">
                        Type <strong style="color:var(--color-danger);font-family:var(--font-mono);">DELETE</strong> to authorize archive <span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <div class="input-icon-wrap has-left-icon">
                        <i data-lucide="shield-alert" aria-hidden="true" class="input-icon-left" style="color:var(--color-danger);"></i>
                        <input type="text" name="confirm_phrase" id="clearAllApplicantsConfirmInput" class="form-control" autocomplete="off" spellcheck="false" autocapitalize="characters" data-reset-on-close required
                               placeholder="Type DELETE in uppercase" aria-describedby="clearAllApplicantsDesc" style="font-family:var(--font-mono);font-weight:700;letter-spacing:0.05em;">
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="clearAllApplicantsPasswordInput">
                        Confirm Administrator Password <span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <div class="input-icon-wrap has-left-icon">
                        <i data-lucide="lock" aria-hidden="true" class="input-icon-left"></i>
                        <input type="password" name="admin_password" id="clearAllApplicantsPasswordInput" class="form-control" autocomplete="current-password" data-reset-on-close required placeholder="Enter your current password">
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <span class="modal-kbd-hint" aria-hidden="true"><kbd>Esc</kbd> cancel</span>
                <div class="modal-foot-actions">
                    <button type="button" class="btn btn-outline btn-sm" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm" id="clearAllApplicantsSubmitBtn" disabled data-loading-text="Archiving…">
                        <i data-lucide="archive" aria-hidden="true" style="width:14px;height:14px;"></i>
                        Confirm Archive
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    function syncApplicantsPurgeBtn() {
        const phraseOk = (document.getElementById('clearAllApplicantsConfirmInput')?.value.trim() || '') === 'DELETE';
        const pwOk     = (document.getElementById('clearAllApplicantsPasswordInput')?.value || '').length > 0;
        const btn      = document.getElementById('clearAllApplicantsSubmitBtn');
        if (btn) btn.disabled = !(phraseOk && pwOk);
    }
    document.getElementById('clearAllApplicantsConfirmInput')?.addEventListener('input', syncApplicantsPurgeBtn);
    document.getElementById('clearAllApplicantsPasswordInput')?.addEventListener('input', syncApplicantsPurgeBtn);

    // Real-time live debounce search
    const appSearchInput = document.getElementById('applicantSearchInput');
    const appFilterForm = document.getElementById('applicantsFilterForm');
    let appSearchTimer = null;

    if (appSearchInput && appFilterForm) {
        appSearchInput.addEventListener('input', function () {
            clearTimeout(appSearchTimer);
            appSearchTimer = setTimeout(function () {
                appFilterForm.submit();
            }, 300);
        });
    }

    document.getElementById('filterDeptSelect')?.addEventListener('change', function () {
        appFilterForm?.submit();
    });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
