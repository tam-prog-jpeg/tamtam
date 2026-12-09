<?php
/**
 * admin/applicant_view.php
 * -----------------------------------------------------------------
 * Read-only profile view of a single applicant for the Administrator:
 *  - contact + affiliation details
 *  - full list of every application they have ever submitted
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/email_notifications.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'Applicant Profile';
$currentPage = 'applicants';

$applicantId = (int) ($_GET['id'] ?? 0);
if ($applicantId <= 0) {
    set_flash('error', 'Invalid applicant.');
    redirect('admin/applicants.php');
}

$hasSoftDel = ensure_user_soft_delete_columns($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_verify') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $targetState = (int) ($_POST['verify_state'] ?? 1) === 1 ? 1 : 0;
    $delColSql = $hasSoftDel ? ', u.deleted_at' : ', NULL AS deleted_at';
    $uLookup = mysqli_prepare($conn, "SELECT u.user_id, u.first_name, u.middle_initial, u.last_name, u.is_verified{$delColSql} FROM applicants ap JOIN users u ON u.user_id = ap.user_id WHERE ap.applicant_id = ? LIMIT 1");
    mysqli_stmt_bind_param($uLookup, 'i', $applicantId);
    mysqli_stmt_execute($uLookup);
    $ur = mysqli_fetch_assoc(mysqli_stmt_get_result($uLookup));
    mysqli_stmt_close($uLookup);
    if ($ur && !empty($ur['deleted_at'])) {
        set_flash('error', 'This applicant account is archived. Restore it in User Accounts before changing verification.');
    } elseif ($ur) {
        $prevState = (int) ($ur['is_verified'] ?? 0);
        $fmt = format_user_row_name($ur);
        if ($prevState === $targetState) {
            set_flash('info', $targetState ? "{$fmt} is already verified." : "{$fmt} is already pending verification.");
        } else {
            $upd = mysqli_prepare($conn, "UPDATE users SET is_verified = ? WHERE user_id = ? AND is_verified = ?");
            mysqli_stmt_bind_param($upd, 'iii', $targetState, $ur['user_id'], $prevState);
            mysqli_stmt_execute($upd);
            $changedRows = mysqli_stmt_affected_rows($upd);
            mysqli_stmt_close($upd);
            if ($changedRows !== 1) {
                set_flash('info', $targetState ? "{$fmt} is already verified." : "{$fmt} is already pending verification.");
                redirect('admin/applicant_view.php?id=' . $applicantId);
            }
            log_audit($conn, $_SESSION['user_id'], $targetState ? 'verify_applicant' : 'unverify_applicant', "Applicant #{$applicantId} ({$fmt}) is_verified={$targetState}");
            create_notification(
                $conn,
                (int) $ur['user_id'],
                $targetState ? 'Account Verified & Approved' : 'Account Verification Pending',
                $targetState ? 'Your ZPPSU-IPO applicant account has been verified and approved. You may now sign in.' : 'Your account verification status was updated to pending.',
                'applicant/profile.php'
            );
            if ($targetState === 1) {
                $mailRes = dispatch_account_verified_email($conn, (int) $ur['user_id'], (int) $_SESSION['user_id']);
                $mailHint = ($mailRes['sent'] ?? 0) > 0
                    ? ' Approval email sent.'
                    : (($mailRes['failed'] ?? 0) > 0 ? ' (Email delivery failed — see Settings → Email Logs.)' : '');
                set_flash('success', "Verified and approved account for {$fmt}.{$mailHint}");
            } else {
                set_flash('success', "Verification revoked for {$fmt}. They cannot log in until approved again.");
            }
        }
    }
    redirect('admin/applicant_view.php?id=' . $applicantId);
}

$delSelectView = $hasSoftDel ? ', u.deleted_at, u.archived_email, u.archived_username, du.username AS deleted_by_username' : ', NULL AS deleted_at, NULL AS archived_email, NULL AS archived_username, NULL AS deleted_by_username';
$delJoinView   = $hasSoftDel ? 'LEFT JOIN users du ON du.user_id = u.deleted_by' : '';
$stmt = mysqli_prepare($conn, "
    SELECT ap.*, u.first_name, u.middle_initial, u.last_name, u.email, u.contact_number, u.status, u.is_verified, u.avatar, u.username, u.created_at{$delSelectView},
           c.college_name, d.department_name
    FROM applicants ap
    JOIN users u ON u.user_id = ap.user_id
    {$delJoinView}
    LEFT JOIN colleges c ON c.college_id = ap.college_id
    LEFT JOIN departments d ON d.department_id = ap.department_id
    WHERE ap.applicant_id = ?
");
mysqli_stmt_bind_param($stmt, 'i', $applicantId);
mysqli_stmt_execute($stmt);
$applicant = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$applicant) {
    set_flash('error', 'Applicant not found.');
    redirect('admin/applicants.php');
}

$appsStmt = mysqli_prepare($conn, "
    SELECT a.application_id, a.tracking_code, a.title, a.status, a.submitted_at, t.type_name
    FROM applications a
    JOIN application_types t ON t.type_id = a.type_id
    WHERE a.applicant_id = ?
    ORDER BY a.submitted_at DESC
");
mysqli_stmt_bind_param($appsStmt, 'i', $applicantId);
mysqli_stmt_execute($appsStmt);
$applications = mysqli_stmt_get_result($appsStmt);

$initials = strtoupper(substr($applicant['first_name'] ?? 'U', 0, 1) . substr($applicant['last_name'] ?? '', 0, 1));
$isArchivedApplicant = !empty($applicant['deleted_at']);

require_once __DIR__ . '/../includes/header.php';
?>

<!-- 1. Applicant Profile Header -->
<section class="dossier-header-card">
    <div class="dossier-header-top">
        <div style="min-width:0;flex:1;">
            <div class="dossier-header-meta-row">
                <a href="<?= BASE_URL ?>admin/applicants.php" class="btn btn-outline btn-sm btn-icon" title="Back to directory" aria-label="Back to applicants directory">
                    <i data-lucide="arrow-left" style="width:15px;height:15px;"></i>
                </a>
                <span class="badge badge-secondary"><?= clean($applicant['applicant_type']) ?></span>
                <?php if ($isArchivedApplicant): ?>
                    <span class="badge badge-danger"><i data-lucide="archive" style="width:12px;height:12px;" aria-hidden="true"></i> Deleted / Archived</span>
                <?php elseif (!empty($applicant['is_verified'])): ?>
                    <span class="verified-pill"><i data-lucide="check-circle-2" style="width:12px;height:12px;"></i> Verified Account</span>
                <?php else: ?>
                    <span class="unverified-pill"><i data-lucide="clock" style="width:12px;height:12px;"></i> Pending Verification</span>
                <?php endif; ?>
            </div>
            <h1 class="dossier-title" style="font-family:var(--font-mono);font-size:clamp(1.2rem,2vw,1.5rem);"><?= clean(format_user_row_name($applicant)) ?></h1>
            <p class="dossier-subtitle">
                Registered on <?= format_date($applicant['created_at'], 'F d, Y') ?> &middot; Username: <code style="font-family:var(--font-mono);font-size:12px;background:var(--color-surface-subtle);padding:2px 6px;border-radius:5px;border:1px solid var(--color-border);"><?= clean($applicant['username']) ?></code>
            </p>
        </div>
        <div class="dossier-header-actions">
            <?php if ($isArchivedApplicant): ?>
            <a href="<?= BASE_URL ?>admin/users.php?archived=1" class="btn btn-outline btn-sm">
                <i data-lucide="rotate-ccw" style="width:14px;height:14px;" aria-hidden="true"></i> Restore in User Accounts
            </a>
            <?php else: ?>
            <form method="POST" style="margin:0;">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="toggle_verify">
                <input type="hidden" name="verify_state" value="<?= !empty($applicant['is_verified']) ? 0 : 1 ?>">
                <?php if (empty($applicant['is_verified'])): ?>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i data-lucide="check-circle-2" style="width:14px;height:14px;"></i> Verify Account
                    </button>
                <?php else: ?>
                    <button type="submit" class="btn btn-outline btn-sm">Revoke Verification</button>
                <?php endif; ?>
            </form>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>admin/applicants.php" class="btn btn-outline btn-sm">
                <i data-lucide="users" style="width:14px;height:14px;"></i> All Applicants
            </a>
        </div>
    </div>
</section>

<?php if ($isArchivedApplicant): ?>
<div class="prov-archived-banner" role="status">
    <div class="prov-archived-banner-icon" aria-hidden="true">
        <i data-lucide="archive" style="width:16px;height:16px;" aria-hidden="true"></i>
    </div>
    <div class="prov-archived-banner-body">
        <strong>Archived Account (Read-Only):</strong>
        Soft-deleted on <?= format_date($applicant['deleted_at'], 'M d, Y g:i A') ?><?php if (!empty($applicant['deleted_by_username'])): ?> by <code style="font-family:var(--font-mono);font-size:12px;">@<?= clean($applicant['deleted_by_username']) ?></code><?php endif; ?>.
        Login access is disabled while historical IP applications, PDF disclosures, and RA 8293 records remain preserved.
    </div>
    <a href="<?= BASE_URL ?>admin/users.php?archived=1" class="btn btn-outline btn-sm">Manage Archived</a>
</div>
<?php endif; ?>

<!-- 2. Two-Column Layout (GOV.UK Summary List + Submitted Filings) -->
<div class="dossier-layout" style="grid-template-columns:minmax(290px, 1fr) minmax(0, 1.55fr);">
    
    <!-- LEFT: Applicant Profile Dossier -->
    <div class="card">
        <div class="card-header" style="padding:14px 18px;">
            <div class="dossier-section-head" style="width:100%;margin-bottom:0;">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num"><i data-lucide="user" style="width:14px;height:14px;"></i></span>
                    <h3 class="dossier-section-title" style="font-size:14.5px;">Profile &amp; Affiliation</h3>
                </div>
            </div>
        </div>
        <div class="card-body" style="padding:20px;">
            <?php $apHasAvatar = user_avatar_url($applicant['avatar'] ?? null) !== null; ?>
            <div style="display:flex;align-items:center;gap:14px;padding-bottom:16px;margin-bottom:14px;border-bottom:1px solid var(--color-border-subtle);">
                <div class="table-avatar-circle is-lg<?= $apHasAvatar ? ' has-avatar-img' : '' ?>">
                    <?= render_avatar_inner($applicant['avatar'] ?? null, $initials, 56, $apHasAvatar ? format_user_row_name($applicant) : '') ?>
                </div>
                <div style="min-width:0;">
                    <div style="font-weight:700;font-family:var(--font-mono);font-size:13.5px;color:var(--color-text);word-break:break-word;"><?= clean(format_user_row_name($applicant)) ?></div>
                    <div style="font-size:12.5px;color:var(--color-text-muted);word-break:break-word;"><?= clean(user_display_email($applicant)) ?></div>
                </div>
            </div>

            <div class="dossier-summary-box">
            <dl class="dossier-summary-list">
                <div class="dossier-summary-row">
                    <dt>Username</dt>
                    <dd style="font-family:var(--font-mono);font-size:13px;font-weight:600;"><?= clean(user_display_username($applicant)) ?></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Primary Email</dt>
                    <dd style="font-size:13px;"><?= clean(user_display_email($applicant)) ?></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Contact Number</dt>
                    <dd style="font-family:var(--font-mono);font-size:13px;"><?= clean($applicant['contact_number'] ?: '—') ?></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Category</dt>
                    <dd><span class="badge badge-secondary"><?= clean($applicant['applicant_type']) ?></span></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Office / Dept</dt>
                    <dd style="font-size:13px;">
                        <?= clean($applicant['department_name'] ?: ($applicant['college_name'] ?? '—')) ?>
                        <?php if ($applicant['department_name'] && $applicant['college_name']): ?>
                            <div style="font-size:11.5px;color:var(--color-text-muted);margin-top:2px;"><?= clean($applicant['college_name']) ?></div>
                        <?php endif; ?>
                    </dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Mailing Address</dt>
                    <dd style="font-size:13px;"><?= clean($applicant['address'] ?: '—') ?></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Account Status</dt>
                    <dd><span class="badge <?= $applicant['status'] === 'active' ? 'badge-success' : 'badge-secondary' ?>"><?= ucfirst($applicant['status']) ?></span></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Registered</dt>
                    <dd class="tabular" style="font-family:var(--font-mono);font-size:12.5px;color:var(--color-text-muted);"><?= format_date($applicant['created_at'], 'M d, Y') ?></dd>
                </div>
            </dl>
            </div>
        </div>
    </div>

    <!-- RIGHT: Submitted Applications History -->
    <div class="card">
        <div class="card-header" style="padding:14px 18px;">
            <div class="dossier-section-head" style="width:100%;margin-bottom:0;">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num"><i data-lucide="files" style="width:14px;height:14px;"></i></span>
                    <h3 class="dossier-section-title" style="font-size:14.5px;">Submitted IP Applications</h3>
                </div>
                <span class="badge badge-secondary tabular"><?= mysqli_num_rows($applications) ?> Total</span>
            </div>
        </div>
        <div class="card-body" style="padding:14px 18px 18px;">
        <div class="dossier-table-box">
        <div class="table-wrap">
            <?php if (mysqli_num_rows($applications) === 0): ?>
                <div class="empty-state" style="padding:40px 20px;text-align:center;">
                    <i data-lucide="file-text" style="width:32px;height:32px;color:var(--color-text-subtle);margin-bottom:8px;"></i>
                    <h4 style="margin:0 0 4px;">No applications submitted yet</h4>
                    <p style="margin:0;font-size:13px;color:var(--color-text-muted);">This applicant has not filed any intellectual property submissions in the system.</p>
                </div>
            <?php else: ?>
            <table class="data-table" aria-label="Applicant submitted applications">
                <thead>
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Invention Title</th>
                        <th scope="col">Category</th>
                        <th scope="col">Status</th>
                        <th scope="col">Submitted</th>
                        <th scope="col" style="text-align:right;">Dossier</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($a = mysqli_fetch_assoc($applications)): ?>
                    <tr>
                        <td>
                            <a href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $a['application_id'] ?>" class="tracking-chip" style="text-decoration:none;">
                                <?= clean($a['tracking_code']) ?>
                            </a>
                        </td>
                        <td>
                            <div style="font-weight:600;color:var(--color-text);max-width:260px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= clean($a['title']) ?>">
                                <?= clean($a['title']) ?>
                            </div>
                        </td>
                        <td><span class="badge badge-secondary"><?= clean($a['type_name']) ?></span></td>
                        <td><span class="badge <?= status_badge_class($a['status']) ?>"><?= status_label($a['status']) ?></span></td>
                        <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                            <?= format_date($a['submitted_at'], 'M d, Y') ?>
                        </td>
                        <td style="text-align:right;">
                            <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>admin/application_view.php?id=<?= (int) $a['application_id'] ?>" title="View Dossier">
                                <i data-lucide="eye" style="width:13px;height:13px;"></i> View
                            </a>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        </div>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
