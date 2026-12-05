<?php
/**
 * admin/users.php
 * -----------------------------------------------------------------
 * Full user management for the Administrator:
 *  - list every account with search + filter by role/status
 *  - KPI summary metric cards with sparklines
 *  - role category tabs
 *  - create new Staff / Evaluator / Manager / Administrator accounts
 *  - edit name/email/role
 *  - activate / deactivate / suspend
 *  - reset a user's password (generates a new temp password or sets custom)
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/email_notifications.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'User Management';
$currentPage = 'users';
$errors = [];

// ---- Handle POST actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $parts          = normalize_person_name_parts($_POST['last_name'] ?? '', $_POST['first_name'] ?? '', $_POST['middle_initial'] ?? '');
        $first_name     = $parts['first_name'];
        $middle_initial = $parts['middle_initial'];
        $last_name      = $parts['last_name'];
        $username       = sanitize_input($_POST['username'] ?? '');
        $email          = strtolower(sanitize_input($_POST['email'] ?? ''));
        $roleId         = (int) ($_POST['role_id'] ?? 0);
        $tempPass       = bin2hex(random_bytes(5));

        $adminRoleId = get_role_id($conn, ROLE_ADMIN);
        $evalRoleId  = get_role_id($conn, ROLE_EVALUATOR);

        if ($first_name === '' || $last_name === '') $errors[] = 'Family name and first name are required.';
        if (strlen($username) < 4) $errors[] = 'Username must be at least 4 characters.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email.';
        if (!in_array($roleId, [$adminRoleId, $evalRoleId], true)) $errors[] = 'Please select Staff / Administrator or Technical Evaluator (Applicants self-register).';

        if (empty($errors)) {
            $dupe = mysqli_prepare($conn, "SELECT user_id FROM users WHERE username = ? OR email = ?");
            mysqli_stmt_bind_param($dupe, 'ss', $username, $email);
            mysqli_stmt_execute($dupe);
            if (mysqli_num_rows(mysqli_stmt_get_result($dupe)) > 0) $errors[] = 'That username or email is already in use.';
            mysqli_stmt_close($dupe);
        }

        if (empty($errors)) {
            $hash = password_hash($tempPass, PASSWORD_DEFAULT);
            $createVerified = !empty($_POST['is_verified']) ? 1 : 0;
            $stmt = mysqli_prepare($conn, "INSERT INTO users (role_id, username, email, password_hash, first_name, middle_initial, last_name, status, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?)");
            mysqli_stmt_bind_param($stmt, 'issssssi', $roleId, $username, $email, $hash, $first_name, $middle_initial, $last_name, $createVerified);
            mysqli_stmt_execute($stmt);
            $newId = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            log_audit($conn, $_SESSION['user_id'], 'create_user', "Created user #$newId ($username, is_verified=$createVerified)");
            $verNote = $createVerified ? 'Account is verified and ready for login.' : 'Account is pending verification before login.';
            set_flash('success', "Account created for $username. Temporary password: $tempPass (share this securely — it will not be shown again). $verNote");
        } else {
            set_flash('error', implode(' ', $errors));
        }
        redirect('admin/users.php');
    }

    if ($action === 'edit') {
        $userId         = (int) ($_POST['user_id'] ?? 0);
        $parts          = normalize_person_name_parts($_POST['last_name'] ?? '', $_POST['first_name'] ?? '', $_POST['middle_initial'] ?? '');
        $first_name     = $parts['first_name'];
        $middle_initial = $parts['middle_initial'];
        $last_name      = $parts['last_name'];
        $email          = strtolower(sanitize_input($_POST['email'] ?? ''));
        $roleId         = (int) ($_POST['role_id'] ?? 0);
        $adminRoleId    = get_role_id($conn, ROLE_ADMIN);

        if ($userId === (int) $_SESSION['user_id'] && $roleId !== $adminRoleId) {
            set_flash('error', 'You cannot change your own role away from Staff / Administrator.');
            redirect('admin/users.php');
        }

        $stmt = mysqli_prepare($conn, "UPDATE users SET first_name = ?, middle_initial = ?, last_name = ?, email = ?, role_id = ? WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, 'ssssii', $first_name, $middle_initial, $last_name, $email, $roleId, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if ($userId === (int) $_SESSION['user_id']) {
            $_SESSION['first_name']     = $first_name;
            $_SESSION['middle_initial'] = $middle_initial ?? '';
            $_SESSION['last_name']      = $last_name;
            $_SESSION['full_name']      = format_person_name($last_name, $first_name, $middle_initial ?? '');
        }

        log_audit($conn, $_SESSION['user_id'], 'edit_user', "Edited user #$userId");
        set_flash('success', 'User updated successfully.');
        redirect('admin/users.php');
    }

    if ($action === 'toggle_status') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $newStatus = sanitize_input($_POST['new_status'] ?? 'active');

        if ($userId === (int) $_SESSION['user_id']) {
            set_flash('error', 'You cannot change your own account status.');
            redirect('admin/users.php');
        }

        $stmt = mysqli_prepare($conn, "UPDATE users SET status = ? WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, 'si', $newStatus, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        log_audit($conn, $_SESSION['user_id'], 'toggle_status', "Set user #$userId status to $newStatus");
        set_flash('success', 'Account status updated.');
        redirect('admin/users.php');
    }

    if ($action === 'toggle_verify') {
        $userId      = (int) ($_POST['user_id'] ?? 0);
        $targetState = (int) ($_POST['verify_state'] ?? 1) === 1 ? 1 : 0;

        if ($userId === (int) $_SESSION['user_id'] && $targetState === 0) {
            set_flash('error', 'You cannot revoke your own account verification.');
            redirect('admin/users.php');
        }

        $uStmt = mysqli_prepare($conn, "SELECT u.user_id, u.username, u.email, u.first_name, u.middle_initial, u.last_name, u.is_verified, r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($uStmt, 'i', $userId);
        mysqli_stmt_execute($uStmt);
        $uRow = mysqli_fetch_assoc(mysqli_stmt_get_result($uStmt));
        mysqli_stmt_close($uStmt);

        if (!$uRow) {
            set_flash('error', 'User account not found.');
            redirect('admin/users.php');
        }

        $prevState = (int) ($uRow['is_verified'] ?? 0);
        $fmtName   = format_user_row_name($uRow);
        if ($prevState === $targetState) {
            set_flash('info', $targetState ? "{$fmtName} is already verified and approved." : "{$fmtName} is already pending verification.");
            redirect('admin/users.php');
        }

        $upd = mysqli_prepare($conn, "UPDATE users SET is_verified = ? WHERE user_id = ? AND is_verified = ?");
        mysqli_stmt_bind_param($upd, 'iii', $targetState, $userId, $prevState);
        mysqli_stmt_execute($upd);
        $changedRows = mysqli_stmt_affected_rows($upd);
        mysqli_stmt_close($upd);

        if ($changedRows !== 1) {
            set_flash('info', $targetState ? "{$fmtName} is already verified and approved." : "{$fmtName} is already pending verification.");
            redirect('admin/users.php');
        }

        $roleNorm = normalize_role_name($uRow['role_name']);
        $profLink = match ($roleNorm) {
            ROLE_ADMIN     => 'admin/profile.php',
            ROLE_EVALUATOR => 'evaluator/profile.php',
            default        => 'applicant/profile.php',
        };

        log_audit($conn, $_SESSION['user_id'], $targetState ? 'verify_user' : 'unverify_user', "Set user #{$userId} (@{$uRow['username']}) is_verified={$targetState}");
        create_notification(
            $conn,
            $userId,
            $targetState ? 'Account Verified & Approved' : 'Account Verification Pending',
            $targetState
                ? 'Your ZPPSU-IPO account has been verified and approved by the Administrator. You may now sign in.'
                : 'Your account verification was revoked. Please contact the IPO office.',
            $profLink
        );

        if ($targetState === 1) {
            $mailRes = dispatch_account_verified_email($conn, $userId, (int) $_SESSION['user_id']);
            if (($mailRes['sent'] ?? 0) > 0) {
                set_flash('success', "Approved and verified {$fmtName} (@{$uRow['username']}). Approval email sent to {$uRow['email']}.");
            } elseif (($mailRes['failed'] ?? 0) > 0) {
                set_flash('success', "Approved and verified {$fmtName} (@{$uRow['username']}), but email delivery failed (check Settings → Email Logs).");
            } else {
                set_flash('success', "Approved and verified {$fmtName} (@{$uRow['username']}). They may now sign in.");
            }
        } else {
            set_flash('success', "Revoked verification for {$fmtName} (@{$uRow['username']}). They cannot log in until approved again.");
        }
        redirect('admin/users.php');
    }

    if ($action === 'reset_password') {
        $userId      = (int) ($_POST['user_id'] ?? 0);
        $newPassword = $_POST['new_password'] ?? '';
        $confirm     = $_POST['confirm_password'] ?? '';

        if (strlen($newPassword) < 8) {
            set_flash('error', 'New password must be at least 8 characters.');
        } elseif ($newPassword !== $confirm) {
            set_flash('error', 'New password and confirmation do not match.');
        } else {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "UPDATE users SET password_hash = ? WHERE user_id = ?");
            mysqli_stmt_bind_param($stmt, 'si', $hash, $userId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            log_audit($conn, $_SESSION['user_id'], 'reset_password', "Reset password for user #$userId");
            set_flash('success', 'Password updated successfully. Share it securely with the user.');
        }
        redirect('admin/users.php');
    }
}

// ---- Overall Stats for KPI cards (dynamic canonical role IDs) ----
$adminRoleId = get_role_id($conn, ROLE_ADMIN);
$evalRoleId  = get_role_id($conn, ROLE_EVALUATOR);
$kpiRes = mysqli_query($conn, "
    SELECT 
        COUNT(*) AS total_all,
        COALESCE(SUM(role_id = {$adminRoleId} AND status = 'active'), 0) AS total_admin_staff,
        COALESCE(SUM(role_id = {$evalRoleId} AND status = 'active'), 0) AS total_evaluators,
        COALESCE(SUM(status IN ('inactive', 'suspended')), 0) AS total_inactive,
        COALESCE(SUM(is_verified = 0), 0) AS total_pending_verify
    FROM users
");
$kpiStats = mysqli_fetch_assoc($kpiRes) ?: [
    'total_all' => 0,
    'total_admin_staff' => 0,
    'total_evaluators' => 0,
    'total_inactive' => 0,
    'total_pending_verify' => 0
];

// ---- List with search/filter ----
$search    = sanitize_input($_GET['q'] ?? '');
$roleF     = (int) ($_GET['role_id'] ?? 0);
$statusF   = sanitize_input($_GET['status'] ?? '');
$verifiedF = isset($_GET['verified']) && $_GET['verified'] !== '' ? sanitize_input($_GET['verified']) : '';
$page      = max(1, (int) ($_GET['page'] ?? 1));
$perPage   = 10;

$where = []; $types = ''; $params = [];
if ($search !== '') {
    $where[] = "(u.last_name LIKE ? OR u.first_name LIKE ? OR CONCAT(u.last_name, ', ', u.first_name) LIKE ? OR CONCAT(u.first_name,' ',u.last_name) LIKE ? OR u.username LIKE ? OR u.email LIKE ?)";
    $like = "%$search%"; $types .= 'ssssss'; array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($roleF > 0) { $where[] = "u.role_id = ?"; $types .= 'i'; $params[] = $roleF; }
if ($statusF !== '') { $where[] = "u.status = ?"; $types .= 's'; $params[] = $statusF; }
if ($verifiedF === '0' || $verifiedF === '1') { $where[] = "u.is_verified = ?"; $types .= 'i'; $params[] = (int) $verifiedF; }
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = mysqli_prepare($conn, "SELECT COUNT(*) total FROM users u $whereSql");
$countResult = bind_execute($countStmt, $types, $params);
$totalRows = mysqli_fetch_assoc($countResult)['total'] ?? 0;
mysqli_stmt_close($countStmt);
$p = paginate($totalRows, $perPage, $page);

$listSql = "
    SELECT u.*, r.role_name
    FROM users u JOIN roles r ON r.role_id = u.role_id
    $whereSql
    ORDER BY (u.is_verified = 0) DESC, u.created_at DESC
    LIMIT {$p['perPage']} OFFSET {$p['offset']}
";
$listStmt = mysqli_prepare($conn, $listSql);
$usersRes = bind_execute($listStmt, $types, $params);

// Buffer all users to allow rendering clean modals OUTSIDE the table!
$userList = [];
while ($u = mysqli_fetch_assoc($usersRes)) {
    $userList[] = $u;
}

$rolesRes = mysqli_query($conn, "SELECT * FROM roles ORDER BY role_id");
$allRoles = [];
while ($r = mysqli_fetch_assoc($rolesRes)) {
    $allRoles[] = $r;
}

function qsU($overrides = [])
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
        <h1>User &amp; Role Management</h1>
        <p>Manage administrative personnel, evaluators, staff members, and applicant access privileges.</p>
    </div>
    <div class="sub-header-actions">
        <button type="button" class="btn btn-primary btn-sm" data-modal-target="#addUserModal" aria-haspopup="dialog">
            <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
            + New Account
        </button>
    </div>
</div>

<!-- 2. KPI Summary Grid with Sparklines -->
<div class="kpi-grid" style="margin-bottom:20px;">
    <!-- Total Accounts -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">System Accounts</span>
            <span class="kpi-info-tip" title="All-time registered users across all roles">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_all']) ?></div>
            <div class="kpi-spark">
                <?= render_kpi_sparkline((int)$kpiStats['total_all'], 'primary', null, 'sparkline-svg') ?>
            </div>
        </div>
        <div class="kpi-bottom">
            <span class="kpi-trend trend-neutral">Total registered accounts</span>
        </div>
    </div>

    <!-- Active Admin & Staff -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Active Admin & Staff</span>
            <span class="kpi-info-tip" title="Active administrative and operations personnel">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_admin_staff']) ?></div>
            <div class="kpi-spark">
                <?= render_kpi_sparkline((int)$kpiStats['total_admin_staff'], 'teal', null, 'sparkline-svg') ?>
            </div>
        </div>
        <div class="kpi-bottom">
            <span class="kpi-trend trend-up">Operations team</span>
        </div>
    </div>

    <!-- Active Evaluators -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Technical Evaluators</span>
            <span class="kpi-info-tip" title="Active patent and copyright evaluators">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_evaluators']) ?></div>
            <div class="kpi-spark">
                <?= render_kpi_sparkline((int)$kpiStats['total_evaluators'], 'teal', null, 'sparkline-svg') ?>
            </div>
        </div>
        <div class="kpi-bottom">
            <span class="kpi-trend trend-neutral">Review committee</span>
        </div>
    </div>

    <!-- Inactive or Suspended -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Inactive / Suspended</span>
            <span class="kpi-info-tip" title="Deactivated or suspended user logins">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_inactive']) ?></div>
            <div class="kpi-spark">
                <?= render_kpi_sparkline((int)$kpiStats['total_inactive'], 'accent', null, 'sparkline-svg') ?>
            </div>
        </div>
        <div class="kpi-bottom">
            <?php if ((int)$kpiStats['total_inactive'] === 0): ?>
                <span class="kpi-trend trend-up" style="color:var(--color-success);"><i data-lucide="shield-check" style="width:13px;height:13px;"></i> 0 locked • All active</span>
            <?php else: ?>
                <span class="kpi-trend trend-down" style="color:var(--color-danger);"><i data-lucide="alert-triangle" style="width:13px;height:13px;"></i> <?= (int)$kpiStats['total_inactive'] ?> accounts restricted</span>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- 3. Role Category Tabs -->
<div class="category-tabs" style="margin-bottom:16px;">
    <a href="<?= qsU(['role_id' => 0, 'verified' => '', 'page' => 1]) ?>" class="tab-pill <?= $roleF === 0 && $verifiedF === '' ? 'active' : '' ?>">
        All Roles
        <span class="tab-count"><?= (int)$kpiStats['total_all'] ?></span>
    </a>
    <?php foreach ($allRoles as $r): ?>
        <a href="<?= qsU(['role_id' => $r['role_id'], 'verified' => '', 'page' => 1]) ?>" class="tab-pill <?= $roleF === (int)$r['role_id'] && $verifiedF === '' ? 'active' : '' ?>">
            <?= clean($r['role_name']) ?>
        </a>
    <?php endforeach; ?>
    <a href="<?= qsU(['role_id' => 0, 'verified' => '0', 'page' => 1]) ?>" class="tab-pill <?= $verifiedF === '0' ? 'active' : '' ?>">
        Pending Approval
        <span class="tab-count"><?= (int) $kpiStats['total_pending_verify'] ?></span>
    </a>
</div>

<!-- 4. Live Search & Filter Bar Card (No manual Filter button) -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:16px;">
        <form method="GET" id="usersFilterForm" data-no-loading style="display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:12px;align-items:end;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label-eyebrow" for="usersSearchInput">Search Personnel</label>
                <div class="input-icon-wrap has-left-icon">
                    <i data-lucide="search" class="input-icon-left"></i>
                    <input type="text" name="q" id="usersSearchInput" class="form-control" value="<?= clean($search) ?>" placeholder="Family name, first name, username, email…" autocomplete="off">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label-eyebrow" for="usersRoleSelect">Assigned Role</label>
                <select name="role_id" id="usersRoleSelect" class="form-control form-select">
                    <option value="0">All 3 Roles</option>
                    <?php foreach ($allRoles as $r): ?>
                        <option value="<?= $r['role_id'] ?>" <?= $roleF === (int)$r['role_id'] ? 'selected' : '' ?>><?= clean($r['role_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label-eyebrow" for="usersStatusSelect">Account Status</label>
                <select name="status" id="usersStatusSelect" class="form-control form-select">
                    <option value="">All Statuses</option>
                    <?php foreach (['active','inactive','suspended'] as $s): ?>
                        <option value="<?= $s ?>" <?= $statusF === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label-eyebrow" for="usersVerifySelect">Verification</label>
                <select name="verified" id="usersVerifySelect" class="form-control form-select">
                    <option value="">All Accounts</option>
                    <option value="0" <?= $verifiedF === '0' ? 'selected' : '' ?>>Pending Approval (<?= (int) $kpiStats['total_pending_verify'] ?>)</option>
                    <option value="1" <?= $verifiedF === '1' ? 'selected' : '' ?>>Verified &amp; Approved</option>
                </select>
            </div>

            <div>
                <?php if ($search !== '' || $roleF > 0 || $statusF !== '' || $verifiedF !== ''): ?>
                    <a href="<?= BASE_URL ?>admin/users.php" class="btn btn-outline btn-sm" style="height:42px;display:inline-flex;align-items:center;padding:0 14px;">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var frm = document.getElementById('usersFilterForm');
    var inp = document.getElementById('usersSearchInput');
    if (inp && frm) {
        var t;
        inp.addEventListener('input', function() { clearTimeout(t); t = setTimeout(function() { frm.submit(); }, 300); });
    }
    ['usersRoleSelect', 'usersStatusSelect', 'usersVerifySelect'].forEach(function(id) {
        document.getElementById(id)?.addEventListener('change', function() { frm?.submit(); });
    });
});
</script>

<!-- 5. Users Data Table -->
<div class="card">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
        <div style="display:flex;align-items:center;gap:10px;">
            <h3>User Accounts</h3>
            <span class="badge badge-secondary" style="font-size:11px;"><?= (int) $totalRows ?> Total</span>
        </div>
        <div style="font-size:12px;color:var(--color-text-muted);">
            Page <?= (int)$p['currentPage'] ?> of <?= (int)$p['totalPages'] ?>
        </div>
    </div>
    <div class="table-wrap">
        <?php if (empty($userList)): ?>
            <div class="empty-state">
                <div class="empty-state-icon">
                    <svg class="lucide-icon" aria-hidden="true" style="width:32px;height:32px;stroke-width:1.5;" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                </div>
                <h4>No user accounts found</h4>
                <p>No user accounts match your specified filter options or search term.</p>
                <a href="<?= BASE_URL ?>admin/users.php" class="btn btn-outline btn-sm" style="margin-top:10px;">Reset Filters</a>
            </div>
        <?php else: ?>
        <table class="data-table" aria-label="System user accounts">
            <thead>
                <tr>
                    <th scope="col">User & Identity</th>
                    <th scope="col">Email Address</th>
                    <th scope="col">Assigned Role</th>
                    <th scope="col">Verification</th>
                    <th scope="col">Account Status</th>
                    <th scope="col">Joined</th>
                    <th scope="col" style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($userList as $u): 
                    $initials = strtoupper(substr($u['first_name'] ?? 'U', 0, 1) . substr($u['last_name'] ?? '', 0, 1));
                    $isSelf = (int)$u['user_id'] === (int)$_SESSION['user_id'];
                    $roleBadgeClass = match ($u['role_name']) {
                        ROLE_ADMIN     => 'badge-primary',
                        ROLE_EVALUATOR => 'badge-orange',
                        ROLE_APPLICANT => 'badge-info',
                        default        => 'badge-secondary',
                    };
                ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div style="width:34px;height:34px;border-radius:50%;background:var(--color-primary-50);color:var(--color-primary-600);font-weight:700;font-size:12px;display:flex;align-items:center;justify-content:center;border:1px solid var(--color-border);flex-shrink:0;">
                                <?= $initials ?>
                            </div>
                            <div>
                                <div style="font-weight:700;font-family:var(--font-mono);font-size:12px;color:var(--color-text);">
                                    <?= clean(format_user_row_name($u)) ?>
                                    <?php if ($isSelf): ?>
                                        <span class="badge badge-primary" style="font-size:10px;margin-left:4px;">You</span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-family:var(--font-mono);font-size:11px;color:var(--color-text-muted);">@<?= clean($u['username']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span style="font-size:13px;color:var(--color-text);"><?= clean($u['email']) ?></span>
                    </td>
                    <td>
                        <span class="badge <?= $roleBadgeClass ?>" style="font-size:11px;">
                            <?= clean($u['role_name']) ?>
                        </span>
                    </td>
                    <td>
                        <?php if (!empty($u['is_verified'])): ?>
                            <span class="verified-pill"><i data-lucide="check-circle-2" aria-hidden="true" style="width:12px;height:12px;"></i> Verified</span>
                        <?php else: ?>
                            <span class="unverified-pill"><i data-lucide="clock" aria-hidden="true" style="width:12px;height:12px;"></i> Pending</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge <?= $u['status'] === 'active' ? 'badge-success' : ($u['status'] === 'suspended' ? 'badge-danger' : 'badge-secondary') ?>">
                            <?= ucfirst($u['status']) ?>
                        </span>
                    </td>
                    <td style="font-family:var(--font-mono);font-size:12px;color:var(--color-text-muted);white-space:nowrap;">
                        <?= format_date($u['created_at'], 'M d, Y') ?>
                    </td>
                    <td style="text-align:right;">
                        <div style="display:inline-flex;gap:6px;justify-content:flex-end;align-items:center;flex-wrap:wrap;">
                            <?php if (!$isSelf): ?>
                                <form method="POST" style="margin:0;display:inline-flex;"
                                      data-confirm="<?= empty($u['is_verified'])
                                          ? 'Approve and verify account @' . clean($u['username']) . '? They will immediately receive an approval email and be allowed to sign in.'
                                          : 'Revoke verification for @' . clean($u['username']) . '? They will be blocked from signing in until approved again.' ?>"
                                      data-confirm-title="<?= empty($u['is_verified']) ? 'Approve & Verify Account' : 'Revoke Verification' ?>"
                                      data-confirm-ok="<?= empty($u['is_verified']) ? 'Approve & Email' : 'Revoke' ?>"
                                      data-confirm-loading="<?= empty($u['is_verified']) ? 'Approving…' : 'Revoking…' ?>"
                                      data-confirm-tone="<?= empty($u['is_verified']) ? 'primary' : 'warning' ?>">
                                    <?php csrf_field(); ?>
                                    <input type="hidden" name="action" value="toggle_verify">
                                    <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                    <input type="hidden" name="verify_state" value="<?= empty($u['is_verified']) ? 1 : 0 ?>">
                                    <?php if (empty($u['is_verified'])): ?>
                                        <button type="submit" class="btn btn-primary btn-sm" title="Approve verification and send email">
                                            <i data-lucide="check-circle-2" aria-hidden="true" style="width:13px;height:13px;"></i>
                                            Approve
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" class="btn btn-outline btn-sm" title="Revoke verification">
                                            <i data-lucide="shield-off" aria-hidden="true" style="width:13px;height:13px;"></i>
                                            Revoke
                                        </button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                            <button type="button" class="btn btn-outline btn-sm" data-modal-target="#editModal<?= $u['user_id'] ?>" aria-haspopup="dialog" title="Edit User Details">
                                <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                Edit
                            </button>
                            <button type="button" class="btn btn-outline btn-sm" data-modal-target="#resetPwModal<?= $u['user_id'] ?>" aria-haspopup="dialog" title="Reset User Password">
                                <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg>
                                Reset PW
                            </button>
                            <?php if (!$isSelf): ?>
                                <form method="POST" style="margin:0;display:inline-flex;"
                                      data-confirm="<?= $u['status'] === 'active' ? 'Deactivate account @' . clean($u['username']) . '? They will immediately lose portal sign-in access.' : 'Reactivate account @' . clean($u['username']) . ' and restore portal sign-in access?' ?>"
                                      data-confirm-title="<?= $u['status'] === 'active' ? 'Deactivate User Account' : 'Reactivate User Account' ?>"
                                      data-confirm-ok="<?= $u['status'] === 'active' ? 'Deactivate' : 'Activate' ?>"
                                      data-confirm-loading="<?= $u['status'] === 'active' ? 'Deactivating…' : 'Activating…' ?>"
                                      data-confirm-tone="<?= $u['status'] === 'active' ? 'danger' : 'warning' ?>">
                                    <?php csrf_field(); ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                                    <input type="hidden" name="new_status" value="<?= $u['status'] === 'active' ? 'inactive' : 'active' ?>">
                                    <?php if ($u['status'] === 'active'): ?>
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Deactivate User Account">
                                            <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
                                            Deactivate
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" class="btn btn-outline-success btn-sm" title="Activate User Account">
                                            <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                            Activate
                                        </button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- 6. Pagination -->
<?php if ($p['totalPages'] > 1): ?>
<nav class="pagination" style="margin-top:20px;" aria-label="Pagination">
    <?php if ($p['currentPage'] > 1): ?>
        <a href="<?= qsU(['page' => $p['currentPage'] - 1]) ?>" class="page-link" title="Previous Page" aria-label="Previous page">&laquo;</a>
    <?php endif; ?>
    <?php for ($i = 1; $i <= $p['totalPages']; $i++): ?>
        <a href="<?= qsU(['page' => $i]) ?>" class="<?= $i === $p['currentPage'] ? 'active' : '' ?>"<?= $i === $p['currentPage'] ? ' aria-current="page"' : '' ?>><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($p['currentPage'] < $p['totalPages']): ?>
        <a href="<?= qsU(['page' => $p['currentPage'] + 1]) ?>" class="page-link" title="Next Page" aria-label="Next page">&raquo;</a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<!-- ================= MODALS (CLEANLY LOCATED OUTSIDE THE TABLE) ================= -->

<!-- Add User Modal -->
<div class="modal-overlay" id="addUserModal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="addUserModalTitle" aria-describedby="addUserModalDesc">
    <div class="modal-box modal-md" role="document">
        <form method="POST" data-guard-dirty>
            <div class="modal-head">
                <div class="modal-head-brand">
                    <div class="modal-icon-tile" aria-hidden="true">
                        <i data-lucide="user-plus" aria-hidden="true" style="width:18px;height:18px;"></i>
                    </div>
                    <div>
                        <div class="modal-eyebrow">Account Provisioning</div>
                        <h3 id="addUserModalTitle">Create Institutional Account</h3>
                        <p class="modal-subtitle" id="addUserModalDesc">Provision internal access for Staff / Administrators or Technical Evaluators.</p>
                    </div>
                </div>
                <button type="button" class="modal-close" data-modal-close aria-label="Close modal">
                    <i data-lucide="x" aria-hidden="true" style="width:16px;height:16px;"></i>
                </button>
            </div>
            <div class="modal-body">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="create">

                <div class="modal-section">
                    <div class="modal-section-label">1. Standardized Identity</div>
                    <div class="modal-name-grid">
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="addUserLast">Family Name <span class="required-mark" aria-hidden="true">*</span></label>
                            <input type="text" id="addUserLast" name="last_name" data-uppercase class="form-control uppercase-input" placeholder="ALVAREZ" autocomplete="family-name" spellcheck="false" required>
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="addUserFirst">First Name <span class="required-mark" aria-hidden="true">*</span></label>
                            <input type="text" id="addUserFirst" name="first_name" data-uppercase class="form-control uppercase-input" placeholder="ANGELYN" autocomplete="given-name" spellcheck="false" required>
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="addUserMI">M.I.</label>
                            <input type="text" id="addUserMI" name="middle_initial" data-uppercase class="form-control uppercase-input" maxlength="3" placeholder="S." autocomplete="additional-name" spellcheck="false">
                        </div>
                    </div>
                </div>

                <div class="modal-section">
                    <div class="modal-section-label">2. Credentials &amp; Role</div>
                    <div class="form-group">
                        <label class="form-label" for="addUserUsername">
                            Username
                            <span class="required-mark" aria-hidden="true">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text" aria-hidden="true" style="font-family:var(--font-mono);font-weight:600;">@</span>
                            <input type="text" id="addUserUsername" name="username" class="form-control" placeholder="jdelacruz" minlength="4" pattern="[A-Za-z0-9._-]{4,}" autocomplete="off" spellcheck="false" autocapitalize="none" aria-describedby="addUserUsernameHint" required style="font-family:var(--font-mono);">
                        </div>
                        <div class="form-hint" id="addUserUsernameHint">
                            <i data-lucide="info" aria-hidden="true"></i>
                            <span>At least 4 alphanumeric characters (no spaces). Letters, numbers, dots, hyphens, or underscores.</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="addUserEmail">
                            Institutional Email Address
                            <span class="required-mark" aria-hidden="true">*</span>
                        </label>
                        <div class="input-icon-wrap has-left-icon">
                            <i data-lucide="mail" aria-hidden="true" class="input-icon-left"></i>
                            <input type="email" id="addUserEmail" name="email" class="form-control" placeholder="juan.delacruz@zppsu.edu.ph" autocomplete="off" spellcheck="false" autocapitalize="none" inputmode="email" aria-describedby="addUserEmailHint" required>
                        </div>
                        <div class="form-hint" id="addUserEmailHint">
                            <i data-lucide="info" aria-hidden="true"></i>
                            <span>University email address used for login and workflow notifications.</span>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="addUserRole">
                            Assigned Institutional Role
                            <span class="required-mark" aria-hidden="true">*</span>
                        </label>
                        <select id="addUserRole" name="role_id" class="form-control form-select" aria-describedby="addUserRoleHint" required>
                            <option value="" selected>— Select Institutional Role —</option>
                            <option value="<?= (int) $adminRoleId ?>">Staff / Administrator (Verification, Assignment, Reports &amp; Final Approval)</option>
                            <option value="<?= (int) $evalRoleId ?>">Technical Evaluator (Technical Review, Legal Citations &amp; Recommendations)</option>
                        </select>
                        <div class="form-hint" id="addUserRoleHint">
                            <i data-lucide="shield" aria-hidden="true"></i>
                            <span>Applicant accounts register independently via the public registration portal.</span>
                        </div>
                    </div>

                    <div class="form-group" style="margin:14px 0 0;padding:10px 12px;border-radius:10px;background:var(--color-surface-subtle);border:1px solid var(--color-border);">
                        <label for="addUserVerified" style="display:flex;align-items:center;gap:8px;font-size:12.5px;font-weight:500;cursor:pointer;margin:0;color:var(--color-text);">
                            <input type="checkbox" id="addUserVerified" name="is_verified" value="1" checked style="width:15px;height:15px;accent-color:#105430;">
                            <span>Approve &amp; verify account immediately (allow sign-in right away)</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <span class="modal-kbd-hint" aria-hidden="true"><kbd>Esc</kbd> close</span>
                <div class="modal-foot-actions">
                    <button type="button" class="btn btn-outline btn-sm" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Creating…">
                        <i data-lucide="plus" aria-hidden="true" style="width:14px;height:14px;"></i>
                        Create User Account
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Edit & Password Modals for each rendered user -->
<?php foreach ($userList as $u): $muid = (int)$u['user_id']; ?>
    <!-- Edit Modal -->
    <div class="modal-overlay" id="editModal<?= $muid ?>" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="editUserModalTitle<?= $muid ?>" aria-describedby="editUserModalDesc<?= $muid ?>">
        <div class="modal-box modal-md" role="document">
            <form method="POST" data-guard-dirty>
                <div class="modal-head">
                    <div class="modal-head-brand">
                        <div class="modal-icon-tile" aria-hidden="true">
                            <i data-lucide="edit-3" aria-hidden="true" style="width:18px;height:18px;"></i>
                        </div>
                        <div>
                            <div class="modal-eyebrow">Edit Account</div>
                            <h3 id="editUserModalTitle<?= $muid ?>">Edit User: @<?= clean($u['username']) ?></h3>
                            <p class="modal-subtitle" id="editUserModalDesc<?= $muid ?>" style="font-family:var(--font-mono);">ID #<?= $muid ?> &bull; <?= clean($u['email']) ?></p>
                        </div>
                    </div>
                    <button type="button" class="modal-close" data-modal-close aria-label="Close modal">
                        <i data-lucide="x" aria-hidden="true" style="width:16px;height:16px;"></i>
                    </button>
                </div>
                <div class="modal-body">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="user_id" value="<?= $muid ?>">

                    <div class="modal-section">
                        <div class="modal-section-label">1. Standardized Identity</div>
                        <div class="modal-name-grid">
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label" for="editUserLast<?= $muid ?>">Family Name <span class="required-mark" aria-hidden="true">*</span></label>
                                <input type="text" id="editUserLast<?= $muid ?>" name="last_name" data-uppercase class="form-control uppercase-input" value="<?= clean($u['last_name']) ?>" autocomplete="family-name" spellcheck="false" required>
                            </div>
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label" for="editUserFirst<?= $muid ?>">First Name <span class="required-mark" aria-hidden="true">*</span></label>
                                <input type="text" id="editUserFirst<?= $muid ?>" name="first_name" data-uppercase class="form-control uppercase-input" value="<?= clean($u['first_name']) ?>" autocomplete="given-name" spellcheck="false" required>
                            </div>
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label" for="editUserMI<?= $muid ?>">M.I.</label>
                                <input type="text" id="editUserMI<?= $muid ?>" name="middle_initial" data-uppercase class="form-control uppercase-input" maxlength="3" value="<?= clean($u['middle_initial'] ?? '') ?>" autocomplete="additional-name" spellcheck="false">
                            </div>
                        </div>
                    </div>

                    <div class="modal-section">
                        <div class="modal-section-label">2. Contact &amp; Role</div>
                        <div class="form-group">
                            <label class="form-label" for="editUserEmail<?= $muid ?>">Email Address <span class="required-mark" aria-hidden="true">*</span></label>
                            <div class="input-icon-wrap has-left-icon">
                                <i data-lucide="mail" aria-hidden="true" class="input-icon-left"></i>
                                <input type="email" id="editUserEmail<?= $muid ?>" name="email" class="form-control" value="<?= clean($u['email']) ?>" autocomplete="email" spellcheck="false" autocapitalize="none" inputmode="email" required>
                            </div>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="editUserRole<?= $muid ?>">Institutional Role <span class="required-mark" aria-hidden="true">*</span></label>
                            <select id="editUserRole<?= $muid ?>" name="role_id" class="form-control form-select" required <?= ($muid === (int)$_SESSION['user_id']) ? 'disabled aria-describedby="editUserSelfHint' . $muid . '" title="Cannot change your own role"' : '' ?>>
                                <?php foreach ($allRoles as $r): ?>
                                    <option value="<?= (int)$r['role_id'] ?>" <?= (int)$u['role_id'] === (int)$r['role_id'] ? 'selected' : '' ?>><?= clean($r['role_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($muid === (int)$_SESSION['user_id']): ?>
                                <input type="hidden" name="role_id" value="<?= (int)$u['role_id'] ?>">
                                <div class="form-hint" id="editUserSelfHint<?= $muid ?>" style="color:var(--color-warning);">
                                    <i data-lucide="alert-circle" aria-hidden="true"></i>
                                    <span>You cannot reassign your own role away from Staff / Administrator.</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="modal-foot">
                    <span class="modal-kbd-hint" aria-hidden="true"><kbd>Esc</kbd> close</span>
                    <div class="modal-foot-actions">
                        <button type="button" class="btn btn-outline btn-sm" data-modal-close>Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm" data-loading-text="Saving…">
                            <i data-lucide="check" aria-hidden="true" style="width:14px;height:14px;"></i>
                            Save Changes
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Reset Password Modal -->
    <div class="modal-overlay" id="resetPwModal<?= $muid ?>" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="resetPwModalTitle<?= $muid ?>" aria-describedby="resetPwModalDesc<?= $muid ?>">
        <div class="modal-box modal-sm" role="document">
            <form method="POST" data-guard-dirty>
                <div class="modal-head">
                    <div class="modal-head-brand">
                        <div class="modal-icon-tile is-warning" aria-hidden="true">
                            <i data-lucide="key-round" aria-hidden="true" style="width:18px;height:18px;"></i>
                        </div>
                        <div>
                            <div class="modal-eyebrow">Security Action</div>
                            <h3 id="resetPwModalTitle<?= $muid ?>">Reset Password</h3>
                            <p class="modal-subtitle"><strong style="font-family:var(--font-mono);"><?= clean(format_user_row_name($u)) ?></strong> (@<?= clean($u['username']) ?>)</p>
                        </div>
                    </div>
                    <button type="button" class="modal-close" data-modal-close aria-label="Close modal">
                        <i data-lucide="x" aria-hidden="true" style="width:16px;height:16px;"></i>
                    </button>
                </div>
                <div class="modal-body">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="user_id" value="<?= $muid ?>">

                    <div class="modal-callout" id="resetPwModalDesc<?= $muid ?>">
                        Setting a new password replaces the current credential immediately. Share the reset password securely with the account holder.
                    </div>

                    <div class="modal-section">
                        <div class="modal-section-label">New Credentials</div>
                        <div class="form-group">
                            <label class="form-label" for="newPass<?= $muid ?>">New Password <span class="required-mark" aria-hidden="true">*</span></label>
                            <div class="input-icon-wrap has-left-icon has-right-icon">
                                <i data-lucide="lock" aria-hidden="true" class="input-icon-left"></i>
                                <input type="password" id="newPass<?= $muid ?>" name="new_password" class="form-control"
                                       minlength="8" autocomplete="new-password" spellcheck="false" required placeholder="Minimum 8 characters"
                                       data-strength-meter="#userStrength<?= $muid ?>" aria-describedby="userStrength<?= $muid ?>">
                                <button type="button" class="password-toggle-btn" data-password-target="#newPass<?= $muid ?>" aria-label="Show or hide new password">
                                    <i data-lucide="eye" aria-hidden="true"></i>
                                </button>
                            </div>

                            <!-- Live Password Strength Indicator -->
                            <div class="password-strength-wrap" id="userStrength<?= $muid ?>" aria-live="polite">
                                <div class="password-strength-track">
                                    <span class="password-strength-segment"></span>
                                    <span class="password-strength-segment"></span>
                                    <span class="password-strength-segment"></span>
                                    <span class="password-strength-segment"></span>
                                </div>
                                <div class="password-strength-status">
                                    <span>Strength: <strong class="strength-text">Enter password</strong></span>
                                    <span>Min. 8 characters</span>
                                </div>
                            </div>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="confirmPass<?= $muid ?>">Confirm New Password <span class="required-mark" aria-hidden="true">*</span></label>
                            <div class="input-icon-wrap has-left-icon has-right-icon">
                                <i data-lucide="lock" aria-hidden="true" class="input-icon-left"></i>
                                <input type="password" id="confirmPass<?= $muid ?>" name="confirm_password" class="form-control"
                                       minlength="8" autocomplete="new-password" spellcheck="false" required placeholder="Re-enter new password"
                                       data-match-target="#newPass<?= $muid ?>" aria-describedby="confirmPassErr<?= $muid ?>">
                                <button type="button" class="password-toggle-btn" data-password-target="#confirmPass<?= $muid ?>" aria-label="Show or hide password confirmation">
                                    <i data-lucide="eye" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="invalid-feedback" id="confirmPassErr<?= $muid ?>" role="alert">
                                <i data-lucide="alert-circle" aria-hidden="true"></i>
                                <span>Passwords do not match.</span>
                            </div>
                            <div class="valid-feedback">
                                <i data-lucide="check-circle-2" aria-hidden="true"></i>
                                <span>Passwords match!</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-foot">
                    <span class="modal-kbd-hint" aria-hidden="true"><kbd>Esc</kbd> close</span>
                    <div class="modal-foot-actions">
                        <button type="button" class="btn btn-outline btn-sm" data-modal-close>Cancel</button>
                        <button type="submit" class="btn btn-warning btn-sm" data-loading-text="Updating…">
                            <i data-lucide="key" aria-hidden="true" style="width:14px;height:14px;"></i>
                            Update Password
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
