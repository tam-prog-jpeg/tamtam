<?php
/**
 * admin/assign_evaluator.php
 * -----------------------------------------------------------------
 * Dedicated Technical Evaluator Assignment Page (v3.8):
 *  - Reached from the bottom of admin/application_view.php via
 *    "Ready to Assign Evaluator" after reading the full dossier.
 *  - Blocked if the application is already assigned, approved,
 *    or rejected (enforces post-assignment read-only lock).
 *  - Atomically sets assigned_staff_id, assigned_evaluator_id, and
 *    transitions status -> 'under_review' with audit history.
 *  - Dispatches in-app notifications AND branded emails to BOTH
 *    the assigned Technical Evaluator AND the Applicant.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/email_notifications.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'Assign Technical Evaluator';
$currentPage = 'applications';

$applicationId = (int) ($_GET['id'] ?? $_POST['application_id'] ?? 0);
if ($applicationId <= 0) {
    set_flash('error', 'Invalid application ID.');
    redirect('admin/applications.php');
}

// ---- Load application summary ----
$stmt = mysqli_prepare($conn, "
    SELECT a.*, t.type_name,
           u.user_id AS applicant_user_id, u.first_name, u.middle_initial, u.last_name,
           u.email, u.is_verified,
           ap.applicant_type, c.college_name, c.college_code, d.department_name,
           (SELECT COUNT(*) FROM documents dm WHERE dm.application_id = a.application_id) AS doc_count
    FROM applications a
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    WHERE a.application_id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, 'i', $applicationId);
mysqli_stmt_execute($stmt);
$application = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$application) {
    set_flash('error', 'Application not found.');
    redirect('admin/applications.php');
}

$code = (string) $application['tracking_code'];

// Guard: block re-assignment once assigned, approved, evaluated, or rejected
if (!empty($application['assigned_evaluator_id'])) {
    set_flash('info', "Application {$code} has already been assigned and is now locked in read-only mode.");
    redirect('admin/application_view.php?id=' . $applicationId);
}
if (in_array($application['status'], ['approved', 'rejected', 'evaluated'], true)) {
    set_flash('error', "Application {$code} is currently " . status_label($application['status']) . " and cannot be assigned.");
    redirect('admin/application_view.php?id=' . $applicationId);
}

$evalRoleId = get_role_id($conn, ROLE_EVALUATOR);
$evalSoftDelSql = ensure_user_soft_delete_columns($conn) ? ' AND u.deleted_at IS NULL' : '';
$evaluators = [];
$evRes = mysqli_query($conn, "
    SELECT u.user_id, u.username, u.email, u.first_name, u.middle_initial, u.last_name,
           u.email_notifications,
           (SELECT COUNT(*) FROM applications x WHERE x.assigned_evaluator_id = u.user_id AND x.status = 'under_review') AS active_reviews,
           (SELECT COUNT(*) FROM evaluations ev WHERE ev.evaluator_id = u.user_id) AS completed_reviews
    FROM users u
    WHERE u.role_id = {$evalRoleId} AND u.status = 'active' AND u.is_verified = 1{$evalSoftDelSql}
    ORDER BY active_reviews ASC, u.last_name ASC, u.first_name ASC
");
while ($evRes && ($er = mysqli_fetch_assoc($evRes))) {
    $evaluators[] = $er;
}

$errors = [];
$selectedEvalId = (int) ($_POST['evaluator_id'] ?? 0);
$remarksInput   = sanitize_input($_POST['remarks'] ?? '');

// ---- Handle Assignment POST ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');

    if ($selectedEvalId <= 0) {
        $errors[] = 'Please select a Technical Evaluator to assign to this application.';
    } else {
        // Confirm chosen user is an active, verified Technical Evaluator
        $chosenEval = null;
        foreach ($evaluators as $ev) {
            if ((int) $ev['user_id'] === $selectedEvalId) {
                $chosenEval = $ev;
                break;
            }
        }
        if (!$chosenEval) {
            $errors[] = 'The selected reviewer is not an active, verified Technical Evaluator.';
        }
    }

    if (mb_strlen($remarksInput) > 1000) {
        $errors[] = 'Assignment remarks must be 1,000 characters or fewer.';
    }

    if (empty($errors) && isset($chosenEval)) {
        $staffSelfId   = (int) $_SESSION['user_id'];
        $applicantUid  = (int) $application['applicant_user_id'];
        $prevStatus    = (string) $application['status'];
        $evalFormatted = format_user_row_name($chosenEval);
        $finalRemark   = $remarksInput !== ''
            ? $remarksInput
            : "PDF completeness verified and assigned to Technical Evaluator ({$evalFormatted}) for substantive examination.";
        $historyId = 0;

        mysqli_begin_transaction($conn);
        try {
            // Atomic conditional update prevents concurrent duplicate assignments
            $upd = mysqli_prepare($conn, "
                UPDATE applications
                SET assigned_staff_id = ?,
                    assigned_evaluator_id = ?,
                    status = 'under_review'
                WHERE application_id = ?
                  AND assigned_evaluator_id IS NULL
                  AND status IN ('pending', 'returned', 'under_review')
            ");
            mysqli_stmt_bind_param($upd, 'iii', $staffSelfId, $selectedEvalId, $applicationId);
            mysqli_stmt_execute($upd);
            $affected = mysqli_stmt_affected_rows($upd);
            mysqli_stmt_close($upd);

            if ($affected !== 1) {
                mysqli_rollback($conn);
                set_flash('info', "Application {$code} was already assigned by another administrator and is now read-only.");
                redirect('admin/application_view.php?id=' . $applicationId);
            }

            $historyId = record_status_history(
                $conn,
                $applicationId,
                $prevStatus,
                'under_review',
                $finalRemark,
                $staffSelfId
            );

            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            error_log('[ZPPSU-IPO] assign_evaluator failed: ' . $e->getMessage());
            $errors[] = 'Unable to save assignment due to a database error. Please try again.';
        }

        if (empty($errors)) {
            // In-app notifications for BOTH Evaluator and Applicant
            create_notification(
                $conn,
                $selectedEvalId,
                "New Evaluation Assigned ({$code})",
                "You have been assigned to technically evaluate \"{$application['title']}\".",
                'evaluator/evaluation_view.php?id=' . $applicationId
            );
            create_notification(
                $conn,
                $applicantUid,
                "Evaluator Assigned ({$code})",
                "Your IP application passed screening and was assigned to {$evalFormatted} for technical review.",
                'applicant/application_view.php?id=' . $applicationId
            );

            // Dedicated branded emails to BOTH Evaluator and Applicant (post-commit, non-blocking)
            $assignKey = $historyId > 0 ? ('h' . $historyId) : date('YmdHis');
            $mailSummary = dispatch_application_assigned_email(
                $conn,
                $applicationId,
                $selectedEvalId,
                $staffSelfId,
                $assignKey,
                $finalRemark,
                true
            );

            log_audit(
                $conn,
                $staffSelfId,
                'assign_evaluator',
                "Assigned application #{$applicationId} ({$code}) to evaluator #{$selectedEvalId} ({$evalFormatted}); status {$prevStatus} -> under_review; dossier locked read-only"
            );

            $mailNote = '';
            if (($mailSummary['sent'] ?? 0) >= 2) {
                $mailNote = ' Email notifications were sent to both the evaluator and applicant.';
            } elseif (($mailSummary['sent'] ?? 0) === 1) {
                $mailNote = ' 1 email notification was sent (check Email Logs in Settings for details).';
            } elseif (($mailSummary['failed'] ?? 0) > 0) {
                $mailNote = ' Assignment saved, but email delivery failed (see Settings → Email Logs).';
            } else {
                $mailNote = ' In-app notifications created (outbound SMTP disabled or skipped).';
            }

            set_flash('success', "Assigned {$evalFormatted} to {$code}. This dossier is now read-only while under technical review.{$mailNote}");
            redirect('admin/application_view.php?id=' . $applicationId);
        }
    }
}

$inventorFormatted = format_user_row_name($application);
$categoryLabel     = get_application_category_label($application);
$academicUnit      = ($application['college_name'] ?: '—') . (!empty($application['department_name']) ? ' · ' . $application['department_name'] : '');

require_once __DIR__ . '/../includes/header.php';
?>

<div style="max-width:860px;margin:0 auto;display:flex;flex-direction:column;gap:20px;">

    <!-- Header Card -->
    <section class="dossier-header-card" aria-label="Assignment overview">
        <div class="dossier-header-top">
            <div style="min-width:0;flex:1;">
                <div class="dossier-header-meta-row">
                    <a href="<?= BASE_URL ?>admin/application_view.php?id=<?= $applicationId ?>" class="btn btn-outline btn-sm btn-icon" title="Back to Dossier" aria-label="Back to application dossier">
                        <i data-lucide="arrow-left" aria-hidden="true" style="width:15px;height:15px;"></i>
                    </a>
                    <span class="tracking-chip"><?= clean($code) ?></span>
                    <span class="badge <?= status_badge_class($application['status']) ?>"><?= status_label($application['status']) ?></span>
                </div>
                <h1 class="dossier-title" style="font-size:clamp(1.25rem,2.2vw,1.6rem);">Assign Technical Evaluator</h1>
                <p class="dossier-subtitle">
                    Designate a verified reviewer for <strong><?= clean($application['title']) ?></strong>. Confirming transitions the docket to <em>Under Technical Review</em> and locks the dossier read-only.
                </p>
            </div>
            <div class="dossier-header-actions">
                <a href="<?= BASE_URL ?>admin/application_view.php?id=<?= $applicationId ?>" class="btn btn-outline btn-sm">
                    <i data-lucide="file-text" aria-hidden="true" style="width:14px;height:14px;"></i>
                    Return to Dossier
                </a>
            </div>
        </div>
    </section>

    <?php if (!empty($errors)): ?>
    <div class="modal-callout is-danger" role="alert" style="margin-bottom:0;">
        <strong style="display:block;margin-bottom:4px;">Please resolve the following before assigning:</strong>
        <ul style="margin:0 0 0 18px;padding:0;">
            <?php foreach ($errors as $err): ?>
                <li><?= clean($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <!-- Application Verification Summary -->
    <section class="dossier-sheet" aria-labelledby="assignSummaryHeading">
        <div class="dossier-section-head">
            <div class="dossier-section-title-group">
                <span class="dossier-section-num">01</span>
                <div>
                    <h2 class="dossier-section-title" id="assignSummaryHeading">Dossier Summary</h2>
                    <p class="dossier-section-desc">Verify filing details before dispatching to technical review</p>
                </div>
            </div>
            <span class="badge badge-secondary tabular"><?= (int) $application['doc_count'] ?> PDF <?= (int) $application['doc_count'] === 1 ? 'file' : 'files' ?></span>
        </div>

        <div class="dossier-summary-box">
            <dl class="dossier-summary-list">
                <div class="dossier-summary-row">
                    <dt>Tracking Code</dt>
                    <dd style="font-family:var(--font-mono);font-weight:700;"><?= clean($code) ?></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Title of Work</dt>
                    <dd style="font-weight:600;"><?= clean($application['title']) ?></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>IP Category</dt>
                    <dd><span class="badge badge-secondary"><?= clean($categoryLabel) ?></span></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Primary Author</dt>
                    <dd style="font-family:var(--font-mono);"><?= clean($inventorFormatted) ?> <span style="font-family:var(--font-body);color:var(--color-text-muted);font-size:12.5px;">&middot; <?= clean($application['email']) ?></span></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Office / College</dt>
                    <dd><?= clean($academicUnit) ?></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Filed On</dt>
                    <dd class="tabular" style="font-family:var(--font-mono);font-size:12.5px;"><?= format_date($application['submitted_at'], 'F d, Y · h:i A') ?></dd>
                </div>
            </dl>
        </div>
    </section>

    <!-- Evaluator Selection Form -->
    <section class="dossier-sheet" aria-labelledby="assignFormHeading">
        <div class="dossier-section-head">
            <div class="dossier-section-title-group">
                <span class="dossier-section-num">02</span>
                <div>
                    <h2 class="dossier-section-title" id="assignFormHeading">Select Certified Technical Evaluator</h2>
                    <p class="dossier-section-desc">Active, verified reviewers ordered by lowest current examination queue</p>
                </div>
            </div>
            <span class="required-legend"><span class="required-mark">*</span> Mandatory</span>
        </div>

        <?php if (empty($evaluators)): ?>
            <div class="dash-empty" style="padding:36px 20px;">
                <div class="dash-empty-icon" aria-hidden="true">
                    <i data-lucide="user-x" aria-hidden="true" style="width:22px;height:22px;"></i>
                </div>
                <h3 style="margin:0 0 6px;font-size:15px;">No verified Technical Evaluators available</h3>
                <p style="margin:0 0 14px;font-size:13px;color:var(--color-text-muted);">
                    Provision or approve a Technical Evaluator account in User Management before assigning applications.
                </p>
                <a href="<?= BASE_URL ?>admin/users.php" class="btn btn-primary btn-sm">Open User Management</a>
            </div>
        <?php else: ?>
            <form method="POST" action="<?= BASE_URL ?>admin/assign_evaluator.php?id=<?= $applicationId ?>" id="assignEvaluatorForm">
                <?php csrf_field(); ?>
                <input type="hidden" name="application_id" value="<?= $applicationId ?>">

                <div class="form-group">
                    <label class="form-label" for="evaluator_id" style="font-weight:700;">
                        Technical Evaluator <span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <select name="evaluator_id" id="evaluator_id" class="form-control form-select" required aria-describedby="assignEvalHint" style="height:44px;font-weight:600;">
                        <option value="">&mdash; Select a Technical Evaluator &mdash;</option>
                        <?php foreach ($evaluators as $ev):
                            $evId = (int) $ev['user_id'];
                            $evName = format_user_row_name($ev);
                            $activeQ = (int) $ev['active_reviews'];
                            $doneQ   = (int) $ev['completed_reviews'];
                        ?>
                            <option value="<?= $evId ?>" <?= $selectedEvalId === $evId ? 'selected' : '' ?>>
                                <?= clean($evName) ?> (<?= $activeQ ?> active, <?= $doneQ ?> completed) &mdash; <?= clean($ev['email']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint" id="assignEvalHint">
                        <i data-lucide="info" aria-hidden="true"></i>
                        <span>Only active, verified Technical Evaluator accounts are listed.</span>
                    </div>
                </div>

                <!-- Live Evaluator Workload Reference Table -->
                <div class="dossier-table-box" style="margin-bottom:18px;">
                    <div class="table-wrap">
                        <table class="data-table" aria-label="Available technical evaluators workload">
                            <thead>
                                <tr>
                                    <th scope="col">Evaluator Name</th>
                                    <th scope="col">Email Address</th>
                                    <th scope="col" style="text-align:right;">Active Reviews</th>
                                    <th scope="col" style="text-align:right;">Completed</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($evaluators as $ev): ?>
                                <tr>
                                    <td style="font-family:var(--font-mono);font-size:12.5px;font-weight:600;color:var(--color-text);">
                                        <?= clean(format_user_row_name($ev)) ?>
                                    </td>
                                    <td style="font-size:12.5px;color:var(--color-text-muted);"><?= clean($ev['email']) ?></td>
                                    <td class="tabular" style="text-align:right;font-family:var(--font-mono);font-size:12.5px;font-weight:700;">
                                        <?= (int) $ev['active_reviews'] ?>
                                    </td>
                                    <td class="tabular" style="text-align:right;font-family:var(--font-mono);font-size:12.5px;color:var(--color-text-muted);">
                                        <?= (int) $ev['completed_reviews'] ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="form-group">
                    <div class="form-label-row">
                        <label class="form-label" for="assignRemarks" style="font-weight:700;">Screening &amp; Assignment Notes</label>
                        <span class="field-counter" id="assignRemarksCount" aria-live="polite">0 / 1000</span>
                    </div>
                    <textarea
                        name="remarks"
                        id="assignRemarks"
                        class="form-control"
                        rows="3"
                        maxlength="1000"
                        data-char-counter="#assignRemarksCount"
                        aria-describedby="assignRemarksHint assignRemarksCount"
                        placeholder="Optional screening notes included in the audit trail and email notifications (e.g. PDF completeness verified, claims formatted)…"
                    ><?= clean($remarksInput) ?></textarea>
                    <div class="form-hint" id="assignRemarksHint">
                        <i data-lucide="mail" aria-hidden="true"></i>
                        <span>Leave blank to use the standard formality-verified assignment remark.</span>
                    </div>
                </div>

                <div class="modal-callout" style="margin-bottom:20px;">
                    <strong style="display:block;margin-bottom:4px;">What happens when you confirm assignment:</strong>
                    <ul style="margin:0 0 0 18px;padding:0;line-height:1.6;">
                        <li>Application <strong style="font-family:var(--font-mono);"><?= clean($code) ?></strong> moves to <strong>Under Technical Review</strong>.</li>
                        <li>The assignment button is removed and the dossier becomes <strong>read-only</strong> until the evaluator submits a recommendation.</li>
                        <li>An automated email &amp; in-app notification are sent to <strong>both the Technical Evaluator and the Applicant</strong> (<?= clean($application['email']) ?>).</li>
                    </ul>
                </div>

                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;border-top:1px solid var(--color-border-subtle);padding-top:18px;">
                    <a href="<?= BASE_URL ?>admin/application_view.php?id=<?= $applicationId ?>" class="btn btn-outline">
                        <i data-lucide="arrow-left" aria-hidden="true" style="width:15px;height:15px;"></i>
                        Cancel &amp; Back to Dossier
                    </a>
                    <button
                        type="submit"
                        class="btn btn-primary"
                        id="confirmAssignBtn"
                        style="height:42px;padding:0 22px;"
                        data-confirm="Confirm assignment of <?= clean($code) ?>? The dossier will lock in read-only mode during technical review, and automated emails will be sent to both the evaluator and the applicant."
                        data-confirm-title="Confirm Evaluator Assignment"
                        data-confirm-ok="Assign & Lock Dossier"
                        data-confirm-loading="Assigning…"
                        data-confirm-tone="warning"
                    >
                        <i data-lucide="user-check" aria-hidden="true" style="width:15px;height:15px;"></i>
                        Confirm &amp; Assign Evaluator
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </section>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
