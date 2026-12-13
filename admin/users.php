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
require_once __DIR__ . '/../includes/rate_limiter.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'User Management';
$currentPage = 'users';
$errors = [];
$hasSoftDel = ensure_user_soft_delete_columns($conn);

// ---- Handle POST actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $action = $_POST['action'] ?? '';
    $adminRoleId     = get_role_id($conn, ROLE_ADMIN);
    $evalRoleId      = get_role_id($conn, ROLE_EVALUATOR);
    $applicantRoleId = get_role_id($conn, ROLE_APPLICANT);

    if ($action === 'create') {
        $parts           = normalize_person_name_parts($_POST['last_name'] ?? '', $_POST['first_name'] ?? '', $_POST['middle_initial'] ?? '');
        $first_name      = $parts['first_name'];
        $middle_initial  = $parts['middle_initial'];
        $last_name       = $parts['last_name'];
        $username        = sanitize_input($_POST['username'] ?? '');
        $email           = strtolower(sanitize_input($_POST['email'] ?? ''));
        $roleId          = (int) ($_POST['role_id'] ?? 0);
        $password        = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($first_name === '' || $last_name === '') $errors[] = 'Family name and first name are required.';
        if (!preg_match('/^[A-Za-z0-9._-]{4,50}$/', $username)) $errors[] = 'Username must be 4–50 characters using letters, numbers, dots, hyphens, or underscores (no spaces).';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid institutional email address.';
        if (!in_array($roleId, [$adminRoleId, $evalRoleId], true)) $errors[] = 'Please select Staff / Administrator or Technical Evaluator (Applicants self-register).';
        $pwErrs = validate_strong_password($password);
        if (!empty($pwErrs)) {
            $errors = array_merge($errors, $pwErrs);
        } elseif ($password !== $confirmPassword) {
            $errors[] = 'Password and password confirmation do not match.';
        }

        if (empty($errors)) {
            $delWhere = $hasSoftDel ? ' AND deleted_at IS NULL' : '';
            $dupe = mysqli_prepare($conn, "SELECT user_id FROM users WHERE (username = ? OR email = ?){$delWhere} LIMIT 1");
            mysqli_stmt_bind_param($dupe, 'ss', $username, $email);
            mysqli_stmt_execute($dupe);
            $dupeRow = mysqli_fetch_assoc(mysqli_stmt_get_result($dupe));
            mysqli_stmt_close($dupe);
            if ($dupeRow) {
                $errors[] = 'That username or email is already in use by an active account.';
            }
        }

        if (empty($errors)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $createVerified = !empty($_POST['is_verified']) ? 1 : 0;
            $stmt = mysqli_prepare($conn, "INSERT INTO users (role_id, username, email, password_hash, first_name, middle_initial, last_name, status, is_verified) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?)");
            mysqli_stmt_bind_param($stmt, 'issssssi', $roleId, $username, $email, $hash, $first_name, $middle_initial, $last_name, $createVerified);
            mysqli_stmt_execute($stmt);
            $newId = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            $fmtCreated = format_person_name($last_name, $first_name, $middle_initial ?? '');
            log_audit($conn, $_SESSION['user_id'], 'create_user', "Created user #{$newId} (@{$username}, role_id={$roleId}, is_verified={$createVerified}) with admin-set password");
            $verNote = $createVerified ? 'Account is verified and ready for sign-in.' : 'Account is pending verification before sign-in.';
            set_flash('success', "Account created for {$fmtCreated} (@{$username}) with your configured password. {$verNote} Share the password securely — it is stored hashed and will not be shown again.");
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

        $allowedEditRoles = array_values(array_filter([$adminRoleId, $evalRoleId, $applicantRoleId], static fn($r) => $r > 0));
        if (!in_array($roleId, $allowedEditRoles, true)) {
            set_flash('error', 'Invalid role selected.');
            redirect('admin/users.php');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Please enter a valid email address.');
            redirect('admin/users.php');
        }

        if ($userId === (int) $_SESSION['user_id'] && $roleId !== $adminRoleId) {
            set_flash('error', 'You cannot change your own role away from Staff / Administrator.');
            redirect('admin/users.php');
        }

        $prevRoleId = 0;
        $chkArc = mysqli_prepare($conn, "SELECT role_id" . ($hasSoftDel ? ", deleted_at" : ", NULL AS deleted_at") . " FROM users WHERE user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($chkArc, 'i', $userId);
        mysqli_stmt_execute($chkArc);
        $arcRow = mysqli_fetch_assoc(mysqli_stmt_get_result($chkArc));
        mysqli_stmt_close($chkArc);
        if (!$arcRow || ($hasSoftDel && !empty($arcRow['deleted_at']))) {
            set_flash('error', 'Archived accounts cannot be edited until restored.');
            redirect('admin/users.php?archived=1');
        }
        $prevRoleId = (int) ($arcRow['role_id'] ?? 0);

        $delWhere = $hasSoftDel ? ' AND deleted_at IS NULL' : '';
        $emChk = mysqli_prepare($conn, "SELECT user_id FROM users WHERE email = ? AND user_id <> ?{$delWhere} LIMIT 1");
        mysqli_stmt_bind_param($emChk, 'si', $email, $userId);
        mysqli_stmt_execute($emChk);
        $emTaken = (mysqli_num_rows(mysqli_stmt_get_result($emChk)) > 0);
        mysqli_stmt_close($emChk);
        if ($emTaken) {
            set_flash('error', 'That email address is already used by another active account.');
            redirect('admin/users.php');
        }

        $stmt = mysqli_prepare($conn, "UPDATE users SET first_name = ?, middle_initial = ?, last_name = ?, email = ?, role_id = ? WHERE user_id = ?{$delWhere}");
        mysqli_stmt_bind_param($stmt, 'ssssii', $first_name, $middle_initial, $last_name, $email, $roleId, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if ($prevRoleId !== $roleId && $userId !== (int) $_SESSION['user_id']) {
            bump_user_session_version($conn, $userId);
        }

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

        // Deactivate action has been removed — only reactivation of legacy inactive rows is permitted
        if ($newStatus !== 'active') {
            set_flash('error', 'Account deactivation is disabled. Use Delete to revoke access and archive an account.');
            redirect('admin/users.php');
        }

        if ($userId === (int) $_SESSION['user_id']) {
            set_flash('error', 'You cannot change your own account status.');
            redirect('admin/users.php');
        }

        $delWhere = $hasSoftDel ? ' AND deleted_at IS NULL' : '';
        $uMetaStmt = mysqli_prepare($conn, "SELECT username, email FROM users WHERE user_id = ?{$delWhere} LIMIT 1");
        mysqli_stmt_bind_param($uMetaStmt, 'i', $userId);
        mysqli_stmt_execute($uMetaStmt);
        $uMeta = mysqli_fetch_assoc(mysqli_stmt_get_result($uMetaStmt));
        mysqli_stmt_close($uMetaStmt);

        if (!$uMeta) {
            set_flash('error', 'Account could not be activated (account may be in Deleted / Archived — restore it from the Deleted / Archived tab instead).');
            redirect('admin/users.php');
        }

        $stmt = mysqli_prepare($conn, "UPDATE users SET status = 'active', is_verified = 1 WHERE user_id = ?{$delWhere}");
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        // Clear any stale login lockouts so the activated account can sign in immediately
        if (!empty($uMeta['username'])) {
            rl_clear($conn, 'login_acct', rl_hash_key('acct', (string) $uMeta['username']));
        }
        if (!empty($uMeta['email'])) {
            rl_clear($conn, 'login_acct', rl_hash_key('acct', (string) $uMeta['email']));
        }

        log_audit($conn, $_SESSION['user_id'], 'toggle_status', "Activated and verified user #$userId (@{$uMeta['username']})");
        set_flash('success', "Activated @{$uMeta['username']}. They may now sign in immediately.");
        redirect('admin/users.php');
    }

    if ($action === 'toggle_verify') {
        $userId      = (int) ($_POST['user_id'] ?? 0);
        $targetState = (int) ($_POST['verify_state'] ?? 1) === 1 ? 1 : 0;

        if ($userId === (int) $_SESSION['user_id'] && $targetState === 0) {
            set_flash('error', 'You cannot revoke your own account verification.');
            redirect('admin/users.php');
        }

        $delWhereU = $hasSoftDel ? ' AND u.deleted_at IS NULL' : '';
        $uStmt = mysqli_prepare($conn, "SELECT u.user_id, u.username, u.email, u.first_name, u.middle_initial, u.last_name, u.is_verified, r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ?{$delWhereU} LIMIT 1");
        mysqli_stmt_bind_param($uStmt, 'i', $userId);
        mysqli_stmt_execute($uStmt);
        $uRow = mysqli_fetch_assoc(mysqli_stmt_get_result($uStmt));
        mysqli_stmt_close($uStmt);

        if (!$uRow) {
            set_flash('error', 'Active user account not found.');
            redirect('admin/users.php');
        }

        $prevState = (int) ($uRow['is_verified'] ?? 0);
        $fmtName   = format_user_row_name($uRow);
        if ($prevState === $targetState) {
            set_flash('info', $targetState ? "{$fmtName} is already verified and approved." : "{$fmtName} is already pending verification.");
            redirect('admin/users.php');
        }

        $delWhere = $hasSoftDel ? ' AND deleted_at IS NULL' : '';
        $updSql = $targetState === 1
            ? "UPDATE users SET is_verified = ?, status = 'active' WHERE user_id = ? AND is_verified = ?{$delWhere}"
            : "UPDATE users SET is_verified = ? WHERE user_id = ? AND is_verified = ?{$delWhere}";
        $upd = mysqli_prepare($conn, $updSql);
        mysqli_stmt_bind_param($upd, 'iii', $targetState, $userId, $prevState);
        mysqli_stmt_execute($upd);
        $changedRows = mysqli_stmt_affected_rows($upd);
        mysqli_stmt_close($upd);

        if ($changedRows !== 1) {
            set_flash('info', $targetState ? "{$fmtName} is already verified and approved." : "{$fmtName} is already pending verification.");
            redirect('admin/users.php');
        }

        if ($targetState === 1) {
            rl_clear($conn, 'login_acct', rl_hash_key('acct', (string) $uRow['username']));
            rl_clear($conn, 'login_acct', rl_hash_key('acct', (string) $uRow['email']));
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
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirm     = (string) ($_POST['confirm_password'] ?? '');

        $pwErrs = validate_strong_password($newPassword);
        if (!empty($pwErrs)) {
            set_flash('error', implode(' ', $pwErrs));
        } elseif ($newPassword !== $confirm) {
            set_flash('error', 'New password and confirmation do not match.');
        } else {
            $delWhere = $hasSoftDel ? ' AND deleted_at IS NULL' : '';
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "UPDATE users SET password_hash = ? WHERE user_id = ?{$delWhere}");
            mysqli_stmt_bind_param($stmt, 'si', $hash, $userId);
            mysqli_stmt_execute($stmt);
            $changed = mysqli_stmt_affected_rows($stmt);
            mysqli_stmt_close($stmt);

            if ($changed !== 1 && $hasSoftDel) {
                set_flash('error', 'Password could not be updated because the account is archived or missing.');
            } else {
                $newVer = bump_user_session_version($conn, $userId);
                if ($userId === (int) $_SESSION['user_id']) {
                    session_regenerate_id(true);
                    $_SESSION['session_version'] = $newVer;
                }
                log_audit($conn, $_SESSION['user_id'], 'reset_password', "Reset password and revoked sessions for user #$userId");
                set_flash('success', 'Password updated and active sessions revoked. Share the new password securely with the user.');
            }
        }
        redirect('admin/users.php');
    }

    if ($action === 'soft_delete') {
        $userId  = (int) ($_POST['user_id'] ?? 0);
        $actorId = (int) $_SESSION['user_id'];

        if (!$hasSoftDel) {
            set_flash('error', 'Soft-delete columns are unavailable on this database.');
            redirect('admin/users.php');
        }
        if ($userId <= 0) {
            set_flash('error', 'Invalid user account.');
            redirect('admin/users.php');
        }
        if ($userId === $actorId) {
            set_flash('error', 'You cannot delete your own account while signed in.');
            redirect('admin/users.php');
        }

        $tStmt = mysqli_prepare($conn, "SELECT user_id, role_id, username, email, first_name, middle_initial, last_name, status, deleted_at FROM users WHERE user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($tStmt, 'i', $userId);
        mysqli_stmt_execute($tStmt);
        $tRow = mysqli_fetch_assoc(mysqli_stmt_get_result($tStmt));
        mysqli_stmt_close($tStmt);

        if (!$tRow) {
            set_flash('error', 'User account not found.');
            redirect('admin/users.php');
        }
        if (!empty($tRow['deleted_at'])) {
            set_flash('info', 'Account @' . user_display_username($tRow) . ' is already in Deleted / Archived.');
            redirect('admin/users.php?archived=1');
        }

        // Prevent removing the last active, verified Staff / Administrator
        if ((int) $tRow['role_id'] === $adminRoleId) {
            $cntStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM users WHERE role_id = ? AND status = 'active' AND is_verified = 1 AND deleted_at IS NULL AND user_id <> ?");
            mysqli_stmt_bind_param($cntStmt, 'ii', $adminRoleId, $userId);
            mysqli_stmt_execute($cntStmt);
            $otherAdmins = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cntStmt))['c'] ?? 0);
            mysqli_stmt_close($cntStmt);
            if ($otherAdmins < 1) {
                set_flash('error', 'Cannot delete the last active Staff / Administrator account. Keep at least one active administrator to prevent lockout.');
                redirect('admin/users.php');
            }
        }

        // Archive original email & username and free the UNIQUE slots for immediate reuse
        $tsSuffix       = time();
        $releasedEmail  = "archived_{$userId}_{$tsSuffix}@deleted.local";
        $releasedUser   = "del_{$userId}_{$tsSuffix}";
        $origEmail      = (string) ($tRow['email'] ?? '');
        $origUsername   = (string) ($tRow['username'] ?? '');

        $delStmt = mysqli_prepare(
            $conn,
            "UPDATE users
             SET archived_email = ?, archived_username = ?,
                 email = ?, username = ?,
                 deleted_at = NOW(), deleted_by = ?, status = 'inactive'
             WHERE user_id = ? AND deleted_at IS NULL LIMIT 1"
        );
        mysqli_stmt_bind_param($delStmt, 'ssssii', $origEmail, $origUsername, $releasedEmail, $releasedUser, $actorId, $userId);
        mysqli_stmt_execute($delStmt);
        $delAffected = mysqli_stmt_affected_rows($delStmt);
        mysqli_stmt_close($delStmt);

        if ($delAffected === 1) {
            $fmtDel = format_user_row_name($tRow);
            log_audit($conn, $actorId, 'soft_delete_user', "Soft-deleted user #{$userId} (@{$origUsername}, {$origEmail}); email/username released and historical records preserved");
            set_flash('success', "Deleted {$fmtDel} (@{$origUsername}). Their email ({$origEmail}) and username are now freed for new registrations while historical IP records stay preserved in Deleted / Archived.");
        } else {
            set_flash('info', 'Account was already archived.');
        }
        redirect('admin/users.php');
    }

    if ($action === 'restore') {
        $userId  = (int) ($_POST['user_id'] ?? 0);
        $actorId = (int) $_SESSION['user_id'];

        if (!$hasSoftDel || $userId <= 0) {
            set_flash('error', 'Unable to restore account.');
            redirect('admin/users.php?archived=1');
        }

        $rStmt = mysqli_prepare($conn, "SELECT user_id, username, email, archived_username, archived_email, first_name, middle_initial, last_name, is_verified FROM users WHERE user_id = ? AND deleted_at IS NOT NULL LIMIT 1");
        mysqli_stmt_bind_param($rStmt, 'i', $userId);
        mysqli_stmt_execute($rStmt);
        $rRow = mysqli_fetch_assoc(mysqli_stmt_get_result($rStmt));
        mysqli_stmt_close($rStmt);

        if (!$rRow) {
            set_flash('error', 'Archived account not found.');
            redirect('admin/users.php?archived=1');
        }

        $restoreEmail = !empty($rRow['archived_email']) ? (string) $rRow['archived_email'] : (string) $rRow['email'];
        $restoreUser  = !empty($rRow['archived_username']) ? (string) $rRow['archived_username'] : (string) $rRow['username'];

        // Verify original email/username weren't registered by a newer active account
        $clashStmt = mysqli_prepare($conn, "SELECT user_id, username, email FROM users WHERE (LOWER(email) = LOWER(?) OR LOWER(username) = LOWER(?)) AND user_id <> ? AND deleted_at IS NULL LIMIT 1");
        mysqli_stmt_bind_param($clashStmt, 'ssi', $restoreEmail, $restoreUser, $userId);
        mysqli_stmt_execute($clashStmt);
        $clashRow = mysqli_fetch_assoc(mysqli_stmt_get_result($clashStmt));
        mysqli_stmt_close($clashStmt);

        if ($clashRow) {
            set_flash('error', "Cannot restore @{$restoreUser} ({$restoreEmail}) because that email or username is already registered to another active account.");
            redirect('admin/users.php?archived=1');
        }

        $resStmt = mysqli_prepare(
            $conn,
            "UPDATE users
             SET email = ?, username = ?,
                 archived_email = NULL, archived_username = NULL,
                 deleted_at = NULL, deleted_by = NULL,
                 status = 'active', is_verified = 1
             WHERE user_id = ? AND deleted_at IS NOT NULL LIMIT 1"
        );
        mysqli_stmt_bind_param($resStmt, 'ssi', $restoreEmail, $restoreUser, $userId);
        mysqli_stmt_execute($resStmt);
        $resAffected = mysqli_stmt_affected_rows($resStmt);
        mysqli_stmt_close($resStmt);

        if ($resAffected === 1) {
            // Clear any stale login lockouts so the restored account can sign in immediately
            rl_clear($conn, 'login_acct', rl_hash_key('acct', $restoreUser));
            rl_clear($conn, 'login_acct', rl_hash_key('acct', $restoreEmail));
            $fmtRes = format_user_row_name($rRow);
            log_audit($conn, $actorId, 'restore_user', "Restored soft-deleted user #{$userId} (@{$restoreUser}, {$restoreEmail}) as active & verified");
            set_flash('success', "Restored {$fmtRes} (@{$restoreUser}) as active and verified. They may now sign in immediately.");
        } else {
            set_flash('info', 'Account is already active.');
        }
        redirect('admin/users.php?archived=1');
    }
}

// ---- Overall Stats for KPI cards (active non-deleted accounts + archived count) ----
$adminRoleId = get_role_id($conn, ROLE_ADMIN);
$evalRoleId  = get_role_id($conn, ROLE_EVALUATOR);
$kpiSql = $hasSoftDel
    ? "SELECT
            COALESCE(SUM(deleted_at IS NULL), 0) AS total_all,
            COALESCE(SUM(deleted_at IS NULL AND role_id = {$adminRoleId} AND status = 'active'), 0) AS total_admin_staff,
            COALESCE(SUM(deleted_at IS NULL AND role_id = {$evalRoleId} AND status = 'active'), 0) AS total_evaluators,
            COALESCE(SUM(deleted_at IS NULL AND status IN ('inactive', 'suspended')), 0) AS total_inactive,
            COALESCE(SUM(deleted_at IS NULL AND is_verified = 0), 0) AS total_pending_verify,
            COALESCE(SUM(deleted_at IS NOT NULL), 0) AS total_deleted
       FROM users"
    : "SELECT
            COUNT(*) AS total_all,
            COALESCE(SUM(role_id = {$adminRoleId} AND status = 'active'), 0) AS total_admin_staff,
            COALESCE(SUM(role_id = {$evalRoleId} AND status = 'active'), 0) AS total_evaluators,
            COALESCE(SUM(status IN ('inactive', 'suspended')), 0) AS total_inactive,
            COALESCE(SUM(is_verified = 0), 0) AS total_pending_verify,
            0 AS total_deleted
       FROM users";
$kpiRes = mysqli_query($conn, $kpiSql);
$kpiStats = mysqli_fetch_assoc($kpiRes) ?: [
    'total_all' => 0,
    'total_admin_staff' => 0,
    'total_evaluators' => 0,
    'total_inactive' => 0,
    'total_pending_verify' => 0,
    'total_deleted' => 0,
];

// ---- List with search/filter ----
$showArchived = $hasSoftDel && (($_GET['archived'] ?? '') === '1');
$search       = sanitize_input($_GET['q'] ?? '');
$roleF        = (int) ($_GET['role_id'] ?? 0);
$statusF      = $showArchived ? '' : sanitize_input($_GET['status'] ?? '');
$verifiedF    = isset($_GET['verified']) && $_GET['verified'] !== '' ? sanitize_input($_GET['verified']) : '';
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 10;

$where = []; $types = ''; $params = [];
if ($hasSoftDel) {
    $where[] = $showArchived ? 'u.deleted_at IS NOT NULL' : 'u.deleted_at IS NULL';
}
if ($search !== '') {
    if ($hasSoftDel) {
        $where[] = "(u.last_name LIKE ? OR u.first_name LIKE ? OR CONCAT(u.last_name, ', ', u.first_name) LIKE ? OR CONCAT(u.first_name,' ',u.last_name) LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR u.archived_username LIKE ? OR u.archived_email LIKE ?)";
        $like = "%$search%"; $types .= 'ssssssss'; array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
    } else {
        $where[] = "(u.last_name LIKE ? OR u.first_name LIKE ? OR CONCAT(u.last_name, ', ', u.first_name) LIKE ? OR CONCAT(u.first_name,' ',u.last_name) LIKE ? OR u.username LIKE ? OR u.email LIKE ?)";
        $like = "%$search%"; $types .= 'ssssss'; array_push($params, $like, $like, $like, $like, $like, $like);
    }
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

$delBySelect = $hasSoftDel ? ', du.username AS deleted_by_username' : ', NULL AS deleted_by_username';
$delByJoin   = $hasSoftDel ? 'LEFT JOIN users du ON du.user_id = u.deleted_by' : '';
$orderSql    = $showArchived ? 'u.deleted_at DESC, u.user_id DESC' : '(u.is_verified = 0) DESC, u.created_at DESC';

$listSql = "
    SELECT u.*, r.role_name{$delBySelect}
    FROM users u
    JOIN roles r ON r.role_id = u.role_id
    {$delByJoin}
    $whereSql
    ORDER BY {$orderSql}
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
    foreach ($overrides as $k => $v) {
        if ($v === null || ($k === 'archived' && $v === '')) {
            unset($current[$k]);
        } else {
            $current[$k] = $v;
        }
    }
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

    <!-- Pending Verification -->
    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Pending Approval</span>
            <span class="kpi-info-tip" title="New registrations awaiting administrator verification before login">i</span>
        </div>
        <div class="kpi-middle">
            <div class="kpi-value"><?= number_format((int)$kpiStats['total_pending_verify']) ?></div>
            <div class="kpi-spark">
                <?= render_kpi_sparkline((int)$kpiStats['total_pending_verify'], 'accent', null, 'sparkline-svg') ?>
            </div>
        </div>
        <div class="kpi-bottom">
            <?php if ((int)$kpiStats['total_pending_verify'] === 0): ?>
                <span class="kpi-trend trend-up" style="color:var(--color-success);"><i data-lucide="shield-check" style="width:13px;height:13px;"></i> 0 pending • All verified</span>
            <?php else: ?>
                <span class="kpi-trend trend-down" style="color:var(--color-accent-600);"><i data-lucide="clock" style="width:13px;height:13px;"></i> <?= (int)$kpiStats['total_pending_verify'] ?> awaiting approval</span>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- 3. Role Category Tabs -->
<div class="category-tabs" style="margin-bottom:16px;">
    <a href="<?= qsU(['role_id' => 0, 'verified' => '', 'archived' => '', 'page' => 1]) ?>" class="tab-pill <?= $roleF === 0 && $verifiedF === '' && !$showArchived ? 'active' : '' ?>">
        All Roles
        <span class="tab-count"><?= (int)$kpiStats['total_all'] ?></span>
    </a>
    <?php foreach ($allRoles as $r): ?>
        <a href="<?= qsU(['role_id' => $r['role_id'], 'verified' => '', 'archived' => '', 'page' => 1]) ?>" class="tab-pill <?= $roleF === (int)$r['role_id'] && $verifiedF === '' && !$showArchived ? 'active' : '' ?>">
            <?= clean($r['role_name']) ?>
        </a>
    <?php endforeach; ?>
    <a href="<?= qsU(['role_id' => 0, 'verified' => '0', 'archived' => '', 'page' => 1]) ?>" class="tab-pill <?= $verifiedF === '0' && !$showArchived ? 'active' : '' ?>">
        Pending Approval
        <span class="tab-count"><?= (int) $kpiStats['total_pending_verify'] ?></span>
    </a>
    <?php if ($hasSoftDel): ?>
    <a href="<?= qsU(['role_id' => 0, 'verified' => '', 'status' => '', 'archived' => '1', 'page' => 1]) ?>" class="tab-pill is-archived-tab <?= $showArchived ? 'active' : '' ?>">
        <i data-lucide="archive" aria-hidden="true" style="width:13px;height:13px;"></i>
        Deleted / Archived
        <span class="tab-count"><?= (int) $kpiStats['total_deleted'] ?></span>
    </a>
    <?php endif; ?>
</div>

<!-- 4. Live Search & Filter Bar Card (No manual Filter button) -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:16px;">
        <form method="GET" id="usersFilterForm" data-no-loading style="display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:12px;align-items:end;">
            <?php if ($showArchived): ?>
                <input type="hidden" name="archived" value="1">
            <?php endif; ?>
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
                <select name="status" id="usersStatusSelect" class="form-control form-select"<?= $showArchived ? ' disabled' : '' ?>>
                    <?php if ($showArchived): ?>
                        <option value="" selected>Deleted / Archived</option>
                    <?php else: ?>
                        <option value="">All Statuses</option>
                        <?php foreach (['active','inactive','suspended'] as $s): ?>
                            <option value="<?= $s ?>" <?= $statusF === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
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
                    <a href="<?= BASE_URL ?>admin/users.php<?= $showArchived ? '?archived=1' : '' ?>" class="btn btn-outline btn-sm" style="height:42px;display:inline-flex;align-items:center;padding:0 14px;">Reset</a>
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
            <h3><?= $showArchived ? 'Deleted / Archived Accounts' : 'User Accounts' ?></h3>
            <span class="badge <?= $showArchived ? 'badge-danger' : 'badge-secondary' ?>" style="font-size:11px;"><?= (int) $totalRows ?> <?= $showArchived ? 'Archived' : 'Total' ?></span>
        </div>
        <div style="font-size:12px;color:var(--color-text-muted);">
            Page <?= (int)$p['currentPage'] ?> of <?= (int)$p['totalPages'] ?>
        </div>
    </div>
    <?php if ($showArchived): ?>
    <div class="prov-archived-strip" role="note">
        <i data-lucide="archive" aria-hidden="true" style="width:15px;height:15px;flex-shrink:0;"></i>
        <span>Soft-deleted accounts cannot sign in or receive notifications, while their usernames, emails, filed IP applications, evaluations, and audit trails stay preserved. Restore any account below to reinstate access.</span>
    </div>
    <?php endif; ?>
    <div class="table-wrap">
        <?php if (empty($userList)): ?>
            <div class="empty-state">
                <div class="empty-state-icon">
                    <svg class="lucide-icon" aria-hidden="true" style="width:32px;height:32px;stroke-width:1.5;" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                </div>
                <h4><?= $showArchived ? 'No deleted accounts' : 'No user accounts found' ?></h4>
                <p><?= $showArchived ? 'Soft-deleted staff, evaluator, or applicant accounts will appear here so you can restore them anytime.' : 'No user accounts match your specified filter options or search term.' ?></p>
                <a href="<?= BASE_URL ?>admin/users.php" class="btn btn-outline btn-sm" style="margin-top:10px;"><?= $showArchived ? 'Back to Active Accounts' : 'Reset Filters' ?></a>
            </div>
        <?php else: ?>
        <table class="data-table" aria-label="<?= $showArchived ? 'Deleted and archived user accounts' : 'System user accounts' ?>">
            <thead>
                <tr>
                    <th scope="col">User &amp; Identity</th>
                    <th scope="col">Email Address</th>
                    <th scope="col">Assigned Role</th>
                    <th scope="col">Verification</th>
                    <th scope="col">Account Status</th>
                    <th scope="col"><?= $showArchived ? 'Deleted' : 'Joined' ?></th>
                    <th scope="col" style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($userList as $u): 
                    $initials = person_initials($u['first_name'] ?? '', $u['last_name'] ?? '');
                    $uHasImg  = user_avatar_url($u['avatar'] ?? null) !== null;
                    $uFmtName = format_user_row_name($u);
                    $isSelf = (int)$u['user_id'] === (int)$_SESSION['user_id'];
                    $isDeletedRow = !empty($u['deleted_at']);
                    $roleBadgeClass = match (normalize_role_name($u['role_name'] ?? '')) {
                        ROLE_ADMIN     => 'badge-role-admin',
                        ROLE_EVALUATOR => 'badge-role-evaluator',
                        ROLE_APPLICANT => 'badge-role-applicant',
                        default        => 'badge-secondary',
                    };
                ?>
                <tr<?= $isDeletedRow ? ' class="is-archived-row"' : '' ?>>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div class="table-avatar-circle<?= $uHasImg ? ' has-avatar-img' : '' ?>">
                                <?= render_avatar_inner($u['avatar'] ?? null, $initials, 34, $uHasImg ? $uFmtName : '') ?>
                            </div>
                            <div>
                                <div style="font-weight:700;font-family:var(--font-mono);font-size:12px;color:var(--color-text);">
                                    <?= clean($uFmtName) ?>
                                    <?php if ($isSelf): ?>
                                        <span class="badge badge-primary" style="font-size:10px;margin-left:4px;">You</span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-family:var(--font-mono);font-size:11px;color:var(--color-text-muted);">@<?= clean(user_display_username($u)) ?></div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span style="font-size:13px;color:var(--color-text);"><?= clean(user_display_email($u)) ?></span>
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
                        <?php if ($isDeletedRow): ?>
                            <span class="badge badge-danger" style="display:inline-flex;align-items:center;gap:4px;">
                                <i data-lucide="archive" aria-hidden="true" style="width:11px;height:11px;"></i>
                                Deleted
                            </span>
                        <?php else: ?>
                            <span class="badge <?= $u['status'] === 'active' ? 'badge-success' : ($u['status'] === 'suspended' ? 'badge-danger' : 'badge-secondary') ?>">
                                <?= ucfirst($u['status']) ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td style="font-family:var(--font-mono);font-size:12px;color:var(--color-text-muted);white-space:nowrap;">
                        <?php if ($isDeletedRow): ?>
                            <div><?= format_date($u['deleted_at'], 'M d, Y') ?></div>
                            <?php if (!empty($u['deleted_by_username'])): ?>
                                <div style="font-size:10.5px;opacity:0.85;">by @<?= clean($u['deleted_by_username']) ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <?= format_date($u['created_at'], 'M d, Y') ?>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right;">
                        <div style="display:inline-flex;gap:6px;justify-content:flex-end;align-items:center;flex-wrap:wrap;">
                            <?php if ($isDeletedRow): ?>
                                <?php $uDispUser = user_display_username($u); ?>
                                <form method="POST" style="margin:0;display:inline-flex;"
                                      data-confirm="Restore account @<?= clean($uDispUser) ?> (<?= clean($uFmtName) ?>)? Their account will return to active and verified status immediately if the email and username are still available."
                                      data-confirm-title="Restore Account"
                                      data-confirm-ok="Restore Account"
                                      data-confirm-loading="Restoring…"
                                      data-confirm-tone="warning">
                                    <?php csrf_field(); ?>
                                    <input type="hidden" name="action" value="restore">
                                    <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                    <button type="submit" class="btn btn-outline-success btn-sm" title="Restore Archived Account">
                                        <i data-lucide="rotate-ccw" aria-hidden="true" style="width:13px;height:13px;"></i>
                                        Restore
                                    </button>
                                </form>
                            <?php else: ?>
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
                                    <?php if ($u['status'] !== 'active'): ?>
                                    <form method="POST" style="margin:0;display:inline-flex;"
                                          data-confirm="Reactivate account @<?= clean($u['username']) ?> and restore portal sign-in access?"
                                          data-confirm-title="Reactivate User Account"
                                          data-confirm-ok="Activate"
                                          data-confirm-loading="Activating…"
                                          data-confirm-tone="primary">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                                        <input type="hidden" name="new_status" value="active">
                                        <button type="submit" class="btn btn-outline-success btn-sm" title="Activate User Account">
                                            <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                            Activate
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <?php if ($hasSoftDel): ?>
                                    <form method="POST" style="margin:0;display:inline-flex;"
                                          data-confirm="Delete @<?= clean($u['username']) ?>? They will immediately lose login access and their email and username will be freed for new registrations, while historical IP applications and audit records remain preserved in Deleted / Archived."
                                          data-confirm-title="Delete Account"
                                          data-confirm-ok="Delete Account"
                                          data-confirm-loading="Deleting…"
                                          data-confirm-tone="danger">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="action" value="soft_delete">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Soft-delete Account">
                                            <svg class="lucide-icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
                                            Delete
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                <?php endif; ?>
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

<!-- Add User Modal (3-Step Guided Provisioning with Password Setup) -->
<div class="modal-overlay" id="addUserModal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="addUserModalTitle" aria-describedby="addUserModalDesc">
    <div class="modal-box prov-modal-box" role="document">
        <form method="POST" id="addUserForm" data-guard-dirty novalidate>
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

            <!-- Thin hairline step progress tracking bar + clickable completed stepper -->
            <div class="prov-progress-header">
                <div class="prov-progress-meta">
                    <span class="prov-step-pill" id="provStepPill" aria-live="polite">STEP 1 OF 3</span>
                    <span class="prov-step-caption" id="provStepCaption">Standardized identity &amp; username</span>
                </div>
                <div class="prov-progress-track" role="progressbar" id="provStepProgress" aria-label="Account creation progress" aria-valuemin="1" aria-valuemax="3" aria-valuenow="1" aria-valuetext="Step 1 of 3: Identity">
                    <div class="prov-progress-fill" id="provProgressFill"></div>
                </div>
                <ol class="prov-stepper" aria-label="Account creation steps">
                    <li class="prov-stepper-item is-active" data-prov-indicator="1">
                        <button type="button" class="prov-stepper-btn" data-prov-jump="1" aria-current="step">
                            <span class="prov-stepper-num" aria-hidden="true">
                                <span>1</span>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                            </span>
                            <span class="prov-stepper-label">Identity</span>
                        </button>
                    </li>
                    <li class="prov-stepper-item" data-prov-indicator="2">
                        <button type="button" class="prov-stepper-btn" data-prov-jump="2" disabled>
                            <span class="prov-stepper-num" aria-hidden="true">
                                <span>2</span>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                            </span>
                            <span class="prov-stepper-label">Role &amp; Email</span>
                        </button>
                    </li>
                    <li class="prov-stepper-item" data-prov-indicator="3">
                        <button type="button" class="prov-stepper-btn" data-prov-jump="3" disabled>
                            <span class="prov-stepper-num" aria-hidden="true">
                                <span>3</span>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                            </span>
                            <span class="prov-stepper-label">Password</span>
                        </button>
                    </li>
                </ol>
            </div>

            <div class="modal-body">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="create">

                <div class="prov-step-alert" id="provStepErr" role="alert" hidden>
                    <svg class="lucide-icon" aria-hidden="true" style="width:15px;height:15px;flex-shrink:0;margin-top:1px;" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <span id="provStepErrText"></span>
                </div>

                <!-- STEP 1: Identity -->
                <div class="prov-step-panel" data-prov-step="1">
                    <div class="modal-section" style="margin-bottom:0;">
                        <div class="modal-section-label">1. Standardized Name &amp; Username</div>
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

                        <div class="prov-index-preview" aria-live="polite">
                            <span class="prov-index-preview-lbl">Indexed Name</span>
                            <span class="prov-index-preview-val is-placeholder" id="provIndexPreview">FAMILY NAME, FIRST NAME M.I.</span>
                        </div>

                        <div class="form-group" style="margin:14px 0 0;">
                            <label class="form-label" for="addUserUsername">
                                Username
                                <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text" aria-hidden="true" style="font-family:var(--font-mono);font-weight:600;">@</span>
                                <input type="text" id="addUserUsername" name="username" class="form-control" placeholder="jdelacruz" minlength="4" maxlength="50" pattern="[A-Za-z0-9._-]{4,50}" autocomplete="off" spellcheck="false" autocapitalize="none" aria-describedby="addUserUsernameHint" required style="font-family:var(--font-mono);">
                            </div>
                            <div class="form-hint" id="addUserUsernameHint">
                                <i data-lucide="info" aria-hidden="true"></i>
                                <span>4–50 characters, no spaces. Letters, numbers, dots, hyphens, or underscores.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- STEP 2: Role & Email -->
                <div class="prov-step-panel" data-prov-step="2" hidden>
                    <div class="modal-section" style="margin-bottom:0;">
                        <div class="modal-section-label">2. Institutional Email &amp; Role</div>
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
                                <span>University email used for login and workflow notifications.</span>
                            </div>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <span class="form-label" id="addUserRoleLegend" style="display:block;">
                                Assigned Institutional Role
                                <span class="required-mark" aria-hidden="true">*</span>
                            </span>
                            <div class="prov-role-grid" role="radiogroup" aria-labelledby="addUserRoleLegend" aria-describedby="addUserRoleHint">
                                <div class="prov-role-option">
                                    <input type="radio" id="addUserRoleAdmin" name="role_id" value="<?= (int) $adminRoleId ?>" class="prov-sr-radio" data-role-label="Staff / Administrator" required>
                                    <label for="addUserRoleAdmin" class="prov-role-card">
                                        <span class="prov-role-card-top">
                                            <span class="prov-role-card-title">Staff / Administrator</span>
                                            <span class="prov-role-radio-dot" aria-hidden="true"></span>
                                        </span>
                                        <span class="prov-role-card-desc">Account verification, evaluator assignment, announcements, reports, and final sign-off.</span>
                                        <span class="prov-role-card-tag">Full office privileges</span>
                                    </label>
                                </div>
                                <div class="prov-role-option">
                                    <input type="radio" id="addUserRoleEval" name="role_id" value="<?= (int) $evalRoleId ?>" class="prov-sr-radio" data-role-label="Technical Evaluator" required>
                                    <label for="addUserRoleEval" class="prov-role-card">
                                        <span class="prov-role-card-top">
                                            <span class="prov-role-card-title">Technical Evaluator</span>
                                            <span class="prov-role-radio-dot" aria-hidden="true"></span>
                                        </span>
                                        <span class="prov-role-card-desc">Substantive technical review, RA 8293 legal citations, and formal examination recommendations.</span>
                                        <span class="prov-role-card-tag">Assigned docket only</span>
                                    </label>
                                </div>
                            </div>
                            <div class="form-hint" id="addUserRoleHint">
                                <i data-lucide="shield" aria-hidden="true"></i>
                                <span>Applicant accounts register independently via the public registration portal.</span>
                            </div>
                        </div>

                        <div class="prov-verify-box">
                            <label for="addUserVerified" class="prov-verify-label">
                                <input type="checkbox" id="addUserVerified" name="is_verified" value="1" checked style="width:16px;height:16px;margin-top:1px;flex-shrink:0;accent-color:#105430;">
                                <span>
                                    Approve &amp; verify account immediately
                                    <small>Allows this staff member or evaluator to sign in right away using the password you configure next.</small>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- STEP 3: Password Setup & Review -->
                <div class="prov-step-panel" data-prov-step="3" hidden>
                    <div class="modal-section" style="margin-bottom:0;">
                        <div class="modal-section-label">3. Password Setup &amp; Review</div>

                        <div class="form-group">
                            <div class="prov-pw-head">
                                <label class="form-label" for="addUserPassword">
                                    Account Password
                                    <span class="required-mark" aria-hidden="true">*</span>
                                </label>
                                <div class="prov-pw-tools">
                                    <button type="button" class="prov-pw-tool-btn" id="provGeneratePwBtn" title="Generate a strong random 14-character password">
                                        <svg class="lucide-icon" aria-hidden="true" style="width:12px;height:12px;" viewBox="0 0 24 24"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg>
                                        Generate strong
                                    </button>
                                    <button type="button" class="prov-pw-tool-btn" id="provCopyPwBtn" disabled title="Copy password to clipboard">
                                        <svg class="lucide-icon" aria-hidden="true" style="width:12px;height:12px;" viewBox="0 0 24 24"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
                                        <span id="provCopyPwText">Copy</span>
                                    </button>
                                </div>
                            </div>
                            <div class="input-icon-wrap has-left-icon has-right-icon">
                                <i data-lucide="lock" aria-hidden="true" class="input-icon-left"></i>
                                <input type="password" id="addUserPassword" name="password" class="form-control"
                                       minlength="8" maxlength="128" autocomplete="new-password" spellcheck="false" required
                                       placeholder="Enter at least 8 characters"
                                       aria-describedby="provPwStrengthLabel provPwChecklist"
                                       style="font-family:var(--font-mono);">
                                <button type="button" class="password-toggle-btn" data-password-target="#addUserPassword" aria-label="Show or hide password">
                                    <i data-lucide="eye" aria-hidden="true"></i>
                                </button>
                            </div>

                            <!-- Live horizontal single-color password strength progress bar -->
                            <div class="prov-pw-meter" id="provPwMeter" data-level="0">
                                <div class="prov-pw-bar-track" role="progressbar" id="provPwBar" aria-label="Password strength" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-labelledby="provPwStrengthLabel">
                                    <div class="prov-pw-bar-fill" id="provPwBarFill"></div>
                                </div>
                                <div class="prov-pw-meter-row">
                                    <span>Strength: <strong class="prov-pw-strength-label" id="provPwStrengthLabel" aria-live="polite">Enter password</strong></span>
                                    <span id="provPwScoreText" style="font-family:var(--font-mono);font-size:10.5px;">0 / 4 checks</span>
                                </div>
                            </div>

                            <!-- 4-item requirement checklist (icon + text, never color alone) -->
                            <ul class="prov-pw-checklist" id="provPwChecklist" aria-label="Password requirements">
                                <li class="prov-pw-req" data-pw-req="len">
                                    <span class="prov-pw-req-icon" aria-hidden="true">
                                        <svg class="icon-unmet" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13"><circle cx="12" cy="12" r="9"/></svg>
                                        <svg class="icon-met" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" width="13" height="13"><circle cx="12" cy="12" r="9"/><polyline points="8.5 12.5 11 15 15.5 9.5"/></svg>
                                    </span>
                                    <span>8+ characters (required)</span>
                                </li>
                                <li class="prov-pw-req" data-pw-req="case">
                                    <span class="prov-pw-req-icon" aria-hidden="true">
                                        <svg class="icon-unmet" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13"><circle cx="12" cy="12" r="9"/></svg>
                                        <svg class="icon-met" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" width="13" height="13"><circle cx="12" cy="12" r="9"/><polyline points="8.5 12.5 11 15 15.5 9.5"/></svg>
                                    </span>
                                    <span>Upper &amp; lowercase letters</span>
                                </li>
                                <li class="prov-pw-req" data-pw-req="num">
                                    <span class="prov-pw-req-icon" aria-hidden="true">
                                        <svg class="icon-unmet" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13"><circle cx="12" cy="12" r="9"/></svg>
                                        <svg class="icon-met" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" width="13" height="13"><circle cx="12" cy="12" r="9"/><polyline points="8.5 12.5 11 15 15.5 9.5"/></svg>
                                    </span>
                                    <span>At least one number</span>
                                </li>
                                <li class="prov-pw-req" data-pw-req="sym">
                                    <span class="prov-pw-req-icon" aria-hidden="true">
                                        <svg class="icon-unmet" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13"><circle cx="12" cy="12" r="9"/></svg>
                                        <svg class="icon-met" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" width="13" height="13"><circle cx="12" cy="12" r="9"/><polyline points="8.5 12.5 11 15 15.5 9.5"/></svg>
                                    </span>
                                    <span>At least one symbol</span>
                                </li>
                            </ul>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="addUserConfirmPassword">
                                Confirm Password
                                <span class="required-mark" aria-hidden="true">*</span>
                            </label>
                            <div class="input-icon-wrap has-left-icon has-right-icon">
                                <i data-lucide="lock" aria-hidden="true" class="input-icon-left"></i>
                                <input type="password" id="addUserConfirmPassword" name="confirm_password" class="form-control"
                                       minlength="8" maxlength="128" autocomplete="new-password" spellcheck="false" required
                                       placeholder="Re-enter password to confirm"
                                       aria-describedby="provPwMatchStatus"
                                       style="font-family:var(--font-mono);">
                                <button type="button" class="password-toggle-btn" data-password-target="#addUserConfirmPassword" aria-label="Show or hide password confirmation">
                                    <i data-lucide="eye" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="prov-match-status" id="provPwMatchStatus" aria-live="polite" hidden></div>
                        </div>

                        <!-- Compact pre-submit review summary -->
                        <div class="prov-summary-card" aria-label="Account summary before creation">
                            <div class="prov-summary-head">
                                <span class="prov-summary-title">Review Summary</span>
                                <button type="button" class="prov-summary-edit" data-prov-jump="1">Edit details</button>
                            </div>
                            <dl class="prov-summary-dl">
                                <div>
                                    <dt>Indexed Name</dt>
                                    <dd id="provSumName">&mdash;</dd>
                                </div>
                                <div>
                                    <dt>Username</dt>
                                    <dd id="provSumUser">&mdash;</dd>
                                </div>
                                <div>
                                    <dt>Email</dt>
                                    <dd id="provSumEmail">&mdash;</dd>
                                </div>
                                <div>
                                    <dt>Role &amp; Access</dt>
                                    <dd id="provSumRole">&mdash;</dd>
                                </div>
                            </dl>
                        </div>

                        <div class="prov-hash-note">
                            <svg class="lucide-icon" aria-hidden="true" style="width:13px;height:13px;flex-shrink:0;" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>
                            <span>Stored hashed (bcrypt) — copy now if handing off. Plaintext password is never logged or echoed.</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <span class="modal-kbd-hint" aria-hidden="true"><kbd>Esc</kbd> close</span>
                <div class="modal-foot-actions">
                    <button type="button" class="btn btn-outline btn-sm" id="provCancelBtn" data-modal-close>Cancel</button>
                    <button type="button" class="btn btn-outline btn-sm" id="provBackBtn" hidden>&larr; Back</button>
                    <button type="button" class="btn btn-primary btn-sm" id="provNextBtn">Continue &rarr;</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="provSubmitBtn" data-loading-text="Creating…" hidden>
                        <i data-lucide="user-check" aria-hidden="true" style="width:14px;height:14px;"></i>
                        Create User Account
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    'use strict';
    var modal = document.getElementById('addUserModal');
    var form = document.getElementById('addUserForm');
    if (!modal || !form) return;

    var TOTAL_STEPS = 3;
    var stepCaptions = {
        1: 'Standardized identity & username',
        2: 'Institutional email, role & verification',
        3: 'Password setup & final review'
    };
    var stepNames = { 1: 'Identity', 2: 'Role & Email', 3: 'Password' };
    var currentStep = 1;
    var highestStep = 1;
    var copyTimer = null;

    var panels = modal.querySelectorAll('[data-prov-step]');
    var indicators = modal.querySelectorAll('[data-prov-indicator]');
    var pill = document.getElementById('provStepPill');
    var caption = document.getElementById('provStepCaption');
    var progTrack = document.getElementById('provStepProgress');
    var progFill = document.getElementById('provProgressFill');
    var errBox = document.getElementById('provStepErr');
    var errText = document.getElementById('provStepErrText');

    var cancelBtn = document.getElementById('provCancelBtn');
    var backBtn = document.getElementById('provBackBtn');
    var nextBtn = document.getElementById('provNextBtn');
    var submitBtn = document.getElementById('provSubmitBtn');

    var lastIn = document.getElementById('addUserLast');
    var firstIn = document.getElementById('addUserFirst');
    var miIn = document.getElementById('addUserMI');
    var userIn = document.getElementById('addUserUsername');
    var emailIn = document.getElementById('addUserEmail');
    var verifyIn = document.getElementById('addUserVerified');
    var pwIn = document.getElementById('addUserPassword');
    var pwConfIn = document.getElementById('addUserConfirmPassword');
    var genBtn = document.getElementById('provGeneratePwBtn');
    var copyBtn = document.getElementById('provCopyPwBtn');
    var copyText = document.getElementById('provCopyPwText');

    var idxPrev = document.getElementById('provIndexPreview');
    var pwMeter = document.getElementById('provPwMeter');
    var pwBar = document.getElementById('provPwBar');
    var pwStrengthLbl = document.getElementById('provPwStrengthLabel');
    var pwScoreText = document.getElementById('provPwScoreText');
    var pwMatchEl = document.getElementById('provPwMatchStatus');

    var sumName = document.getElementById('provSumName');
    var sumUser = document.getElementById('provSumUser');
    var sumEmail = document.getElementById('provSumEmail');
    var sumRole = document.getElementById('provSumRole');

    function normMI(raw) {
        var letters = String(raw || '').replace(/[^A-Za-z]/g, '').slice(0, 2).toUpperCase();
        return letters ? letters + '.' : '';
    }

    function formattedName() {
        var ln = String(lastIn.value || '').trim().replace(/\s+/g, ' ').toUpperCase();
        var fn = String(firstIn.value || '').trim().replace(/\s+/g, ' ').toUpperCase();
        var mi = normMI(miIn.value);
        if (!ln && !fn) return '';
        var base = (ln || 'FAMILY NAME') + ', ' + (fn || 'FIRST NAME');
        return mi ? (base + ' ' + mi) : base;
    }

    function updateNamePreview() {
        var full = formattedName();
        if (!full) {
            idxPrev.textContent = 'FAMILY NAME, FIRST NAME M.I.';
            idxPrev.classList.add('is-placeholder');
        } else {
            idxPrev.textContent = full;
            idxPrev.classList.remove('is-placeholder');
        }
    }

    function selectedRoleRadio() {
        return form.querySelector('input[name="role_id"]:checked');
    }

    function updateSummary() {
        sumName.textContent = formattedName() || '—';
        var uname = String(userIn.value || '').trim();
        sumUser.textContent = uname ? '@' + uname : '—';
        sumEmail.textContent = String(emailIn.value || '').trim().toLowerCase() || '—';
        var rr = selectedRoleRadio();
        var rLbl = rr ? (rr.getAttribute('data-role-label') || 'Selected') : 'Not selected';
        var vLbl = verifyIn && verifyIn.checked ? 'Verified' : 'Pending';
        sumRole.textContent = rLbl + ' · ' + vLbl;
    }

    function showErr(msg, focusEl) {
        errText.textContent = msg;
        errBox.hidden = false;
        if (focusEl && typeof focusEl.focus === 'function') {
            focusEl.focus();
        }
    }

    function clearErr() {
        errBox.hidden = true;
        errText.textContent = '';
    }

    function evaluatePassword() {
        var val = pwIn.value || '';
        var checks = {
            len: val.length >= 8,
            case: /[a-z]/.test(val) && /[A-Z]/.test(val),
            num: /[0-9]/.test(val),
            sym: /[^A-Za-z0-9]/.test(val)
        };
        var metCount = 0;
        Object.keys(checks).forEach(function (k) {
            if (checks[k]) metCount++;
            var li = modal.querySelector('[data-pw-req="' + k + '"]');
            if (li) li.classList.toggle('is-met', checks[k]);
        });

        var level = 0;
        var label = 'Enter password';
        if (val.length > 0) {
            if (!checks.len || metCount <= 1) {
                level = 1; label = 'Weak';
            } else if (metCount === 2) {
                level = 2; label = 'Fair';
            } else if (metCount === 3 || val.length < 10) {
                level = 3; label = 'Good';
            } else {
                level = 4; label = 'Strong';
            }
        }

        pwMeter.setAttribute('data-level', String(level));
        pwBar.setAttribute('aria-valuenow', String(level * 25));
        pwStrengthLbl.textContent = label;
        pwScoreText.textContent = metCount + ' / 4 checks';
        copyBtn.disabled = val.length === 0;
        evaluateMatch();
    }

    function evaluateMatch() {
        var a = pwIn.value || '';
        var b = pwConfIn.value || '';
        if (!b.length) {
            pwMatchEl.hidden = true;
            pwMatchEl.textContent = '';
            pwMatchEl.className = 'prov-match-status';
            return;
        }
        pwMatchEl.hidden = false;
        if (a === b && a.length >= 8) {
            pwMatchEl.className = 'prov-match-status is-match';
            pwMatchEl.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" width="13" height="13" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="8.5 12.5 11 15 15.5 9.5"/></svg><span>Passwords match.</span>';
        } else if (a === b) {
            pwMatchEl.className = 'prov-match-status is-mismatch';
            pwMatchEl.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" width="13" height="13" aria-hidden="true"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg><span>Passwords match, but minimum length is 8 characters.</span>';
        } else {
            pwMatchEl.className = 'prov-match-status is-mismatch';
            pwMatchEl.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" width="13" height="13" aria-hidden="true"><circle cx="12" cy="12" r="9"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg><span>Passwords do not match.</span>';
        }
    }

    function validateStep(step) {
        clearErr();
        if (step === 1) {
            var ln = String(lastIn.value || '').trim();
            var fn = String(firstIn.value || '').trim();
            var un = String(userIn.value || '').trim();
            if (!ln) { showErr('Please enter the user\'s family name.', lastIn); return false; }
            if (!fn) { showErr('Please enter the user\'s first name.', firstIn); return false; }
            if (!/^[A-Za-z0-9._-]{4,50}$/.test(un)) {
                showErr('Username must be 4–50 characters with no spaces (letters, numbers, dots, hyphens, or underscores).', userIn);
                return false;
            }
            return true;
        }
        if (step === 2) {
            var em = String(emailIn.value || '').trim();
            if (!em || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) {
                showErr('Please enter a valid institutional email address.', emailIn);
                return false;
            }
            if (!selectedRoleRadio()) {
                var firstRadio = document.getElementById('addUserRoleAdmin');
                showErr('Please select either Staff / Administrator or Technical Evaluator.', firstRadio);
                return false;
            }
            return true;
        }
        if (step === 3) {
            var p1 = pwIn.value || '';
            var p2 = pwConfIn.value || '';
            if (p1.length < 8) {
                showErr('Password must be at least 8 characters long.', pwIn);
                return false;
            }
            if (p1.length > 128) {
                showErr('Password must be 128 characters or fewer.', pwIn);
                return false;
            }
            if (p1 !== p2) {
                showErr('Password and confirmation do not match.', pwConfIn);
                return false;
            }
            return true;
        }
        return true;
    }

    function goToStep(step, focusFirst) {
        currentStep = Math.max(1, Math.min(TOTAL_STEPS, step));
        if (currentStep > highestStep) highestStep = currentStep;
        clearErr();

        panels.forEach(function (panel) {
            var s = parseInt(panel.getAttribute('data-prov-step'), 10);
            panel.hidden = (s !== currentStep);
        });

        indicators.forEach(function (li) {
            var s = parseInt(li.getAttribute('data-prov-indicator'), 10);
            var btn = li.querySelector('button');
            li.classList.toggle('is-active', s === currentStep);
            li.classList.toggle('is-done', s < currentStep);
            if (btn) {
                if (s === currentStep) btn.setAttribute('aria-current', 'step');
                else btn.removeAttribute('aria-current');
                btn.disabled = s > currentStep && s > highestStep;
            }
        });

        var pct = (currentStep / TOTAL_STEPS) * 100;
        progFill.style.width = pct.toFixed(4) + '%';
        progTrack.setAttribute('aria-valuenow', String(currentStep));
        progTrack.setAttribute('aria-valuetext', 'Step ' + currentStep + ' of ' + TOTAL_STEPS + ': ' + (stepNames[currentStep] || ''));
        pill.textContent = 'STEP ' + currentStep + ' OF ' + TOTAL_STEPS;
        caption.textContent = stepCaptions[currentStep] || '';

        cancelBtn.hidden = currentStep > 1;
        backBtn.hidden = currentStep === 1;
        nextBtn.hidden = currentStep === TOTAL_STEPS;
        submitBtn.hidden = currentStep !== TOTAL_STEPS;

        if (currentStep === 3) {
            updateSummary();
        }
        if (focusFirst) {
            var activePanel = modal.querySelector('[data-prov-step="' + currentStep + '"]');
            var target = activePanel ? activePanel.querySelector('input:not([type="hidden"]):not([disabled])') : null;
            if (target) target.focus();
        }
    }

    function cryptoInt(max) {
        var arr = new Uint32Array(1);
        var limit = Math.floor(0x100000000 / max) * max;
        do {
            window.crypto.getRandomValues(arr);
        } while (arr[0] >= limit);
        return arr[0] % max;
    }

    function generateStrongPassword() {
        var upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        var lower = 'abcdefghijkmnopqrstuvwxyz';
        var digits = '23456789';
        var symbols = '!@#$%&*-_?';
        var all = upper + lower + digits + symbols;
        var chars = [
            upper[cryptoInt(upper.length)],
            upper[cryptoInt(upper.length)],
            lower[cryptoInt(lower.length)],
            lower[cryptoInt(lower.length)],
            digits[cryptoInt(digits.length)],
            digits[cryptoInt(digits.length)],
            symbols[cryptoInt(symbols.length)],
            symbols[cryptoInt(symbols.length)]
        ];
        while (chars.length < 14) {
            chars.push(all[cryptoInt(all.length)]);
        }
        for (var i = chars.length - 1; i > 0; i--) {
            var j = cryptoInt(i + 1);
            var tmp = chars[i]; chars[i] = chars[j]; chars[j] = tmp;
        }
        return chars.join('');
    }

    function setCopyFeedback(label, copied) {
        copyText.textContent = label;
        copyBtn.classList.toggle('is-copied', !!copied);
        clearTimeout(copyTimer);
        if (copied) {
            copyTimer = setTimeout(function () {
                copyText.textContent = 'Copy';
                copyBtn.classList.remove('is-copied');
            }, 2200);
        }
    }

    function resetModalState() {
        form.reset();
        pwIn.value = '';
        pwConfIn.value = '';
        pwIn.type = 'password';
        pwConfIn.type = 'password';
        highestStep = 1;
        setCopyFeedback('Copy', false);
        updateNamePreview();
        evaluatePassword();
        goToStep(1, false);
    }

    nextBtn.addEventListener('click', function () {
        if (validateStep(currentStep)) {
            goToStep(currentStep + 1, true);
        }
    });

    backBtn.addEventListener('click', function () {
        if (currentStep > 1) {
            goToStep(currentStep - 1, true);
        }
    });

    modal.querySelectorAll('[data-prov-jump]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = parseInt(btn.getAttribute('data-prov-jump'), 10);
            if (isNaN(target) || target === currentStep) return;
            if (target < currentStep) {
                goToStep(target, true);
            } else if (target <= highestStep) {
                for (var s = currentStep; s < target; s++) {
                    if (!validateStep(s)) return;
                }
                goToStep(target, true);
            }
        });
    });

    [lastIn, firstIn, miIn].forEach(function (el) {
        el.addEventListener('input', updateNamePreview);
    });
    pwIn.addEventListener('input', evaluatePassword);
    pwConfIn.addEventListener('input', evaluateMatch);

    genBtn.addEventListener('click', function () {
        var pw = generateStrongPassword();
        pwIn.value = pw;
        pwConfIn.value = pw;
        pwIn.type = 'text';
        clearErr();
        evaluatePassword();
        pwIn.dispatchEvent(new Event('change', { bubbles: true }));
    });

    copyBtn.addEventListener('click', function () {
        var val = pwIn.value || '';
        if (!val) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(val).then(function () {
                setCopyFeedback('Copied', true);
            }).catch(function () {
                setCopyFeedback('Select & copy', false);
            });
        } else {
            var prevType = pwIn.type;
            pwIn.type = 'text';
            pwIn.select();
            try { document.execCommand('copy'); setCopyFeedback('Copied', true); }
            catch (e) { setCopyFeedback('Select & copy', false); }
            pwIn.type = prevType;
        }
    });

    form.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && currentStep < TOTAL_STEPS && e.target && e.target.tagName === 'INPUT') {
            e.preventDefault();
            if (validateStep(currentStep)) {
                goToStep(currentStep + 1, true);
            }
        }
    });

    form.addEventListener('submit', function (e) {
        for (var s = 1; s <= TOTAL_STEPS; s++) {
            if (!validateStep(s)) {
                e.preventDefault();
                if (s !== currentStep) goToStep(s, false);
                validateStep(s);
                return;
            }
        }
    });

    // Reset wizard cleanly & clear passwords whenever modal closes
    var wasOpen = modal.classList.contains('open');
    var mo = new MutationObserver(function () {
        var isOpen = modal.classList.contains('open');
        if (wasOpen && !isOpen) {
            resetModalState();
        }
        wasOpen = isOpen;
    });
    mo.observe(modal, { attributes: true, attributeFilter: ['class'] });

    updateNamePreview();
    evaluatePassword();
})();
</script>

<!-- Edit & Password Modals for each rendered active user -->
<?php foreach ($userList as $u): if (!empty($u['deleted_at'])) continue; $muid = (int)$u['user_id']; ?>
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
