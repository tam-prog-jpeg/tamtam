<?php
/**
 * admin/application_view.php
 * -----------------------------------------------------------------
 * Consolidated Staff / Administrator Editorial Application Dossier (v3.1)
 *  - Header summary card with 1-click Copy Code & semantic <dl> facts
 *  - 2-column split layout: Main Reading Sheet | Sticky Scroll-Spy Rail
 *  - Preserves panel-mandated high-contrast .disclosure-table (§4.4)
 *    + humanized 66ch editorial reading blocks for long narratives
 *  - Strict READ-ONLY lockdown when status = 'approved'
 *  - Inline Gmail-style PDF Preview Modal (includes/view_document.php)
 *  - Streamlined Assign Technical Evaluator & Final Executive Sign-Off
 *  - Clean vertical hairline audit timeline & print-optimized sheet
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/email_notifications.php';
require_once __DIR__ . '/../includes/ipophl_forms.php';
require_role(['Staff / Administrator']);

$pageTitle   = 'Application Dossier';
$currentPage = 'applications';

$applicationId = (int) ($_GET['id'] ?? 0);
if ($applicationId <= 0) {
    set_flash('error', 'Invalid application ID.');
    redirect('admin/applications.php');
}

// ---- Fetch current application details ----
$initStmt = mysqli_prepare($conn, "
    SELECT a.*, t.type_name,
           u.user_id AS applicant_user_id, u.first_name, u.middle_initial, u.last_name,
           u.email, u.contact_number, u.is_verified,
           ap.applicant_type, c.college_name, c.college_code, d.department_name,
           eu.first_name AS eval_first_name, eu.middle_initial AS eval_middle_initial, eu.last_name AS eval_last_name
    FROM applications a
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    LEFT JOIN users eu ON eu.user_id = a.assigned_evaluator_id
    WHERE a.application_id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($initStmt, 'i', $applicationId);
mysqli_stmt_execute($initStmt);
$application = mysqli_fetch_assoc(mysqli_stmt_get_result($initStmt));
mysqli_stmt_close($initStmt);

if (!$application) {
    set_flash('error', 'Application not found.');
    redirect('admin/applications.php');
}

$isApproved           = ($application['status'] === 'approved');
$isRejected           = ($application['status'] === 'rejected');
$isEvaluated          = ($application['status'] === 'evaluated');
$hasAssignedEvaluator = !empty($application['assigned_evaluator_id']);
$canAssign            = (!$hasAssignedEvaluator && in_array($application['status'], ['pending', 'returned'], true));
$isAssignedReadOnly   = ($hasAssignedEvaluator && !$isApproved && !$isRejected && !$isEvaluated);
$isStatusReadOnly     = ($isApproved || $isRejected || $hasAssignedEvaluator);
$applicantUserId      = (int) $application['applicant_user_id'];
$code                 = $application['tracking_code'];

// ---- Handle POST actions (strictly guarded when assigned / finalized) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    $action = $_POST['action'] ?? '';

    if ($isApproved || $isRejected) {
        set_flash('error', 'This application is finalized and permanently locked in read-only mode.');
        redirect('admin/application_view.php?id=' . $applicationId);
    }

    // 1. Evaluator Assignment now occurs exclusively on admin/assign_evaluator.php
    if ($action === 'assign_evaluator') {
        if ($hasAssignedEvaluator) {
            set_flash('error', 'This application is already assigned and locked in read-only mode.');
            redirect('admin/application_view.php?id=' . $applicationId);
        }
        redirect('admin/assign_evaluator.php?id=' . $applicationId);
    }

    // 2. One-Click Final Executive Sign-Off (when evaluated) or Pre-Assignment Status Update
    if ($action === 'final_decision' || $action === 'update_status') {
        if ($action === 'update_status' && $hasAssignedEvaluator) {
            set_flash('error', 'This application has already been assigned to a Technical Evaluator and is locked in read-only mode.');
            redirect('admin/application_view.php?id=' . $applicationId);
        }
        if ($action === 'final_decision' && !$isEvaluated) {
            set_flash('error', 'Final executive sign-off is only available once the Technical Evaluator submits a recommendation.');
            redirect('admin/application_view.php?id=' . $applicationId);
        }
        $prevStatus = (string) $application['status'];
        $newStatus  = sanitize_input($_POST['decision_status'] ?? ($_POST['status'] ?? ''));
        $remarks    = sanitize_input($_POST['remarks'] ?? '');
        $validStatuses = ['pending', 'under_review', 'evaluated', 'returned', 'approved', 'rejected'];

        if (!in_array($newStatus, $validStatuses, true)) {
            set_flash('error', 'Invalid status selected.');
            redirect('admin/application_view.php?id=' . $applicationId);
        }

        // Strict guard: never record duplicate transitions or send emails if status didn't change
        if ($newStatus === $prevStatus) {
            set_flash('info', 'Application status is already ' . status_label($newStatus) . '. No duplicate notification was sent.');
            redirect('admin/application_view.php?id=' . $applicationId);
        }

        if ($action === 'final_decision' && $remarks === '') {
            $remarks = match ($newStatus) {
                'approved' => 'Final approval granted by IPO Staff / Administrator. Record certified and locked.',
                'returned' => 'Returned to applicant for additional clarification or revised PDF documents.',
                'rejected' => 'Application disqualified/rejected upon final administrative review.',
                default    => 'Status updated by Staff / Administrator.',
            };
        }

        $uid = (int) $_SESSION['user_id'];
        $historyId = 0;

        mysqli_begin_transaction($conn);
        try {
            // Atomic conditional update prevents concurrent duplicate status transitions & emails
            $assignGuard = ($action === 'update_status') ? ' AND assigned_evaluator_id IS NULL' : '';
            $stmt = mysqli_prepare($conn, "UPDATE applications SET status = ?, assigned_staff_id = COALESCE(assigned_staff_id, ?) WHERE application_id = ? AND status = ?{$assignGuard}");
            mysqli_stmt_bind_param($stmt, 'siis', $newStatus, $uid, $applicationId, $prevStatus);
            mysqli_stmt_execute($stmt);
            $affected = mysqli_stmt_affected_rows($stmt);
            mysqli_stmt_close($stmt);

            if ($affected !== 1) {
                mysqli_rollback($conn);
                set_flash('info', 'This application status was already updated by another session. No duplicate notification was sent.');
                redirect('admin/application_view.php?id=' . $applicationId);
            }

            $historyId = record_status_history($conn, $applicationId, $prevStatus, $newStatus, $remarks, $uid);

            mysqli_commit($conn);

            $notifTitle = $newStatus === 'approved'
                ? "IP Application Approved ({$code})"
                : "Application Status Updated ({$code})";
            $notifBody = 'Status changed to ' . status_label($newStatus) . ($remarks !== '' ? ': ' . $remarks : '.');
            create_notification($conn, $applicantUserId, $notifTitle, $notifBody, 'applicant/application_view.php?id=' . $applicationId);

            log_audit($conn, $uid, 'update_status', "Application #{$applicationId} ({$code}) {$prevStatus} -> {$newStatus}");
            set_flash('success', $newStatus === 'approved'
                ? "Application {$code} granted final approval and locked as read-only."
                : 'Status updated to ' . status_label($newStatus) . '.');

            // Instant redirect; pooled status emails send asynchronously after flushing the response
            redirect_and_run('admin/application_view.php?id=' . $applicationId, static function () use ($conn, $applicationId, $prevStatus, $newStatus, $remarks, $uid, $historyId): void {
                dispatch_application_status_changed_emails($conn, $applicationId, $prevStatus, $newStatus, $remarks, $uid, $historyId);
            });
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            error_log('Status update failed: ' . $e->getMessage());
            set_flash('error', 'Failed to update status. Please try again.');
        }
        redirect('admin/application_view.php?id=' . $applicationId);
    }
}

// ---- Documents ----
$docsStmt = mysqli_prepare($conn, "SELECT * FROM documents WHERE application_id = ? ORDER BY uploaded_at DESC");
mysqli_stmt_bind_param($docsStmt, 'i', $applicationId);
mysqli_stmt_execute($docsStmt);
$docRes = mysqli_stmt_get_result($docsStmt);
$docRows = [];
while ($d = mysqli_fetch_assoc($docRes)) $docRows[] = $d;
mysqli_stmt_close($docsStmt);

// ---- Evaluator Findings & Legal References ----
$evalStmt = mysqli_prepare($conn, "
    SELECT e.*, u.first_name, u.middle_initial, u.last_name
    FROM evaluations e
    LEFT JOIN users u ON u.user_id = e.evaluator_id
    WHERE e.application_id = ?
    ORDER BY e.evaluated_at DESC
");
mysqli_stmt_bind_param($evalStmt, 'i', $applicationId);
mysqli_stmt_execute($evalStmt);
$evalRes = mysqli_stmt_get_result($evalStmt);
$evalRows = [];
while ($ev = mysqli_fetch_assoc($evalRes)) $evalRows[] = $ev;
mysqli_stmt_close($evalStmt);

// ---- Audit History ----
$histStmt = mysqli_prepare($conn, "
    SELECT h.*, u.first_name, u.middle_initial, u.last_name, r.role_name
    FROM application_status_history h
    LEFT JOIN users u ON u.user_id = h.changed_by
    LEFT JOIN roles r ON r.role_id = u.role_id
    WHERE h.application_id = ?
    ORDER BY h.changed_at DESC
");
mysqli_stmt_bind_param($histStmt, 'i', $applicationId);
mysqli_stmt_execute($histStmt);
$histRes = mysqli_stmt_get_result($histStmt);
$histRows = [];
while ($hr = mysqli_fetch_assoc($histRes)) $histRows[] = $hr;
mysqli_stmt_close($histStmt);

$inventorFormatted  = format_user_row_name($application);
$coAuthors          = parse_co_authors($application['co_authors'] ?? '');
$disclosureSections = parse_disclosure_sections($application['description'] ?? '');
$categoryLabel      = get_application_category_label($application);
$academicUnit       = ($application['college_name'] ?: '—') . (!empty($application['department_name']) ? ' · ' . $application['department_name'] : '');
$assignedEvalName   = !empty($application['eval_last_name']) ? format_user_row_name($application, 'eval_') : 'Unassigned';

require_once __DIR__ . '/../includes/header.php';
?>

<!-- 1. Editorial Dossier Header Sheet -->
<section class="dossier-header-card" aria-label="Dossier overview">
    <div class="dossier-header-top">
        <div style="min-width:0;flex:1;">
            <div class="dossier-header-meta-row">
                <a href="<?= BASE_URL ?>admin/applications.php" class="btn btn-outline btn-sm btn-icon no-print" title="Back to Applications" aria-label="Back to Applications">
                    <i data-lucide="arrow-left" style="width:15px;height:15px;"></i>
                </a>
                <button type="button" class="copy-code-btn" data-copy-text="<?= clean($code) ?>" title="Copy tracking code">
                    <span data-copy-label><?= clean($code) ?></span>
                    <i data-lucide="copy" style="width:12px;height:12px;opacity:0.7;"></i>
                </button>
                <span class="badge <?= status_badge_class($application['status']) ?>">
                    <?= status_label($application['status']) ?>
                </span>
                <?php if ($isApproved): ?>
                    <span class="verified-pill"><i data-lucide="lock" aria-hidden="true" style="width:12px;height:12px;"></i> Read-Only Finalized</span>
                <?php elseif ($isRejected): ?>
                    <span class="verified-pill"><i data-lucide="lock" aria-hidden="true" style="width:12px;height:12px;"></i> Read-Only Closed</span>
                <?php elseif ($isAssignedReadOnly): ?>
                    <span class="verified-pill"><i data-lucide="lock" aria-hidden="true" style="width:12px;height:12px;"></i> Read-Only &middot; Assigned</span>
                <?php endif; ?>
            </div>
            <h1 class="dossier-title"><?= clean($application['title']) ?></h1>
            <p class="dossier-subtitle">
                Official IP application file wrapper &middot; Last updated <?= format_date($application['updated_at'] ?? $application['submitted_at'], 'M d, Y · h:i A') ?>
            </p>
        </div>

        <div class="dossier-header-actions no-print">
            <?php if ($application['status'] === 'evaluated'): ?>
                <a href="#final-signoff" class="btn btn-primary btn-sm">
                    <i data-lucide="stamp" style="width:14px;height:14px;"></i> Final Sign-Off
                </a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>applicant/receipt.php?id=<?= (int) $applicationId ?>" class="btn btn-outline btn-sm" target="_blank">
                <i data-lucide="file-text" style="width:14px;height:14px;"></i> Application Form
            </a>
            <button type="button" onclick="window.print()" class="btn btn-outline btn-sm">
                <i data-lucide="printer" style="width:14px;height:14px;"></i> Print Dossier
            </button>
            <a href="<?= BASE_URL ?>admin/applications.php" class="btn btn-outline btn-sm">
                <i data-lucide="list" style="width:14px;height:14px;"></i> Directory
            </a>
        </div>
    </div>

    <!-- 4-Column Quick Facts Strip (semantic <dl>) -->
    <dl class="dossier-facts-strip">
        <div class="dossier-fact-item">
            <dt>Primary Inventor / Author</dt>
            <dd class="mono"><?= clean($inventorFormatted) ?></dd>
        </div>
        <div class="dossier-fact-item">
            <dt>IP Category</dt>
            <dd><span class="badge badge-secondary"><?= clean($categoryLabel) ?></span></dd>
        </div>
        <div class="dossier-fact-item">
            <dt>Office / Department</dt>
            <dd><?= clean($application['department_name'] ?: ($application['college_code'] ?: '—')) ?></dd>
        </div>
        <div class="dossier-fact-item">
            <dt>Date Filed</dt>
            <dd class="mono tabular"><?= format_date($application['submitted_at'], 'M d, Y') ?></dd>
        </div>
    </dl>
</section>

<?= render_ipophl_workflow_tracker((string) ($application['status'] ?? 'pending')) ?>

<!-- Mobile / Tablet Horizontal Section Jump Bar -->
<nav class="dossier-mobile-toc no-print" data-dossier-toc aria-label="Dossier sections">
    <?php if ($application['status'] === 'evaluated'): ?>
        <a href="#final-signoff">Sign-Off</a>
    <?php endif; ?>
    <a href="#sec-overview">01 Record</a>
    <a href="#sec-narrative">02 Disclosure</a>
    <a href="#sec-documents">03 Documents (<?= count($docRows) ?>)</a>
    <a href="#sec-findings">04 Findings (<?= count($evalRows) ?>)</a>
    <a href="#sec-history">05 History (<?= count($histRows) ?>)</a>
    <a href="#sec-evaluator">06 <?= $canAssign ? 'Ready to Assign' : 'Assignment' ?></a>
</nav>

<!-- 2. Two-Column Split Layout: Reading Sheet | Sticky Wayfinding Rail -->
<div class="dossier-layout">
    <div class="dossier-main">

        <?php if ($isApproved): ?>
        <div class="dossier-notice is-approved" role="status">
            <i data-lucide="shield-check" aria-hidden="true" style="width:20px;height:20px;color:var(--color-primary-600);flex-shrink:0;margin-top:2px;"></i>
            <div>
                <strong style="display:block;color:var(--color-text);margin-bottom:2px;">Official Record Approved &amp; Registered &mdash; Read-Only Mode</strong>
                <span style="color:var(--color-text-muted);">
                    All fields, evaluator assignments, documents, and decisions on this approved filing are permanently locked to preserve institutional registry integrity.
                </span>
            </div>
        </div>
        <?php elseif ($isRejected): ?>
        <div class="dossier-notice" role="status">
            <i data-lucide="lock" aria-hidden="true" style="width:20px;height:20px;color:var(--color-danger);flex-shrink:0;margin-top:2px;"></i>
            <div>
                <strong style="display:block;color:var(--color-text);margin-bottom:2px;">Application Closed (Disqualified / Rejected) &mdash; Read-Only Mode</strong>
                <span style="color:var(--color-text-muted);">
                    This docket is finalized and locked in read-only mode. All evaluation notes and audit trail entries remain archived below.
                </span>
            </div>
        </div>
        <?php elseif ($isAssignedReadOnly): ?>
        <div class="dossier-notice is-approved" role="status">
            <i data-lucide="lock" aria-hidden="true" style="width:20px;height:20px;color:var(--color-primary-600);flex-shrink:0;margin-top:2px;"></i>
            <div>
                <strong style="display:block;color:var(--color-text);margin-bottom:2px;">Assigned to Technical Evaluator &mdash; Read-Only Mode</strong>
                <span style="color:var(--color-text-muted);">
                    Assigned to <strong style="font-family:var(--font-mono);color:var(--color-text);"><?= clean($assignedEvalName) ?></strong>. Assignment controls and manual edits are locked while technical examination is in progress. Both the evaluator and applicant have been notified.
                </span>
            </div>
        </div>
        <?php endif; ?>

        <!-- Final Executive Sign-Off Desk (when Evaluator recommended approval) -->
        <?php if ($application['status'] === 'evaluated'): ?>
        <section id="final-signoff" class="dossier-sheet is-signoff no-print">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num" style="background:var(--color-accent-50);border-color:var(--color-accent-100);color:var(--color-accent-600);">
                        <i data-lucide="stamp" style="width:14px;height:14px;"></i>
                    </span>
                    <div>
                        <h2 class="dossier-section-title">Final Executive Sign-Off Required</h2>
                        <p class="dossier-section-desc">Technical Evaluator recommended approval. Issue the final office determination below.</p>
                    </div>
                </div>
                <span class="badge badge-primary">Recommended</span>
            </div>
            <form method="POST">
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="final_decision">
                <div class="form-group" style="margin-bottom:14px;">
                    <label for="finalRemarks" class="form-label" style="font-weight:600;font-size:13px;">Final Decision Remarks / Approval Note</label>
                    <textarea name="remarks" id="finalRemarks" class="form-control" rows="2" placeholder="Optional executive approval note, revision request, or disqualification rationale..." maxlength="1000"></textarea>
                </div>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <button type="submit" name="decision_status" value="approved" class="btn btn-primary" data-confirm="Grant FINAL APPROVAL to <?= clean($code) ?>? The record will immediately lock as read-only and notify the applicant." data-confirm-title="Grant Final Approval" data-confirm-ok="Approve & Certify" data-confirm-loading="Certifying…">
                        <i data-lucide="check-circle-2" aria-hidden="true" style="width:15px;height:15px;"></i> Final Approve &amp; Certify
                    </button>
                    <button type="submit" name="decision_status" value="returned" class="btn btn-outline" data-confirm="Return <?= clean($code) ?> to the applicant for revision? They will be notified with your remarks." data-confirm-title="Return for Revision" data-confirm-ok="Return Dossier" data-confirm-loading="Returning…" data-confirm-tone="warning">
                        <i data-lucide="rotate-ccw" aria-hidden="true" style="width:15px;height:15px;"></i> Return for Revision
                    </button>
                    <button type="submit" name="decision_status" value="rejected" class="btn btn-outline-danger" data-confirm="Disqualify and REJECT <?= clean($code) ?>? This closes the docket as rejected and notifies the applicant." data-confirm-title="Disqualify / Reject Dossier" data-confirm-ok="Reject Dossier" data-confirm-loading="Rejecting…" data-confirm-tone="danger">
                        <i data-lucide="x-circle" aria-hidden="true" style="width:15px;height:15px;"></i> Disqualify / Reject
                    </button>
                </div>
            </form>
        </section>
        <?php endif; ?>

        <!-- SECTION 01: BIBLIOGRAPHIC RECORD (Tabular Matrix — §4.4) -->
        <section id="sec-overview" class="dossier-sheet">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">01</span>
                    <div>
                        <h2 class="dossier-section-title">Bibliographic Disclosure Record</h2>
                        <p class="dossier-section-desc">Standardized surname-first authorship and institutional metadata</p>
                    </div>
                </div>
                <a href="<?= BASE_URL ?>admin/applicant_view.php?id=<?= (int) $application['applicant_id'] ?>" class="btn btn-outline btn-sm no-print">
                    <i data-lucide="user" style="width:13px;height:13px;"></i> Applicant Profile
                </a>
            </div>

            <div class="dossier-table-box">
            <div class="disclosure-table-wrap">
                <table class="disclosure-table">
                    <tbody>
                        <tr>
                            <th scope="row">Tracking Code</th>
                            <td><strong style="font-family:var(--font-mono);color:var(--color-primary-600);"><?= clean($code) ?></strong></td>
                            <th scope="row">IP Category</th>
                            <td><span class="badge badge-secondary"><?= clean($categoryLabel) ?></span></td>
                        </tr>
                        <tr>
                            <th scope="row">Title of Work</th>
                            <td colspan="3" style="font-weight:700;font-size:15px;line-height:1.4;"><?= clean($application['title']) ?></td>
                        </tr>
                        <tr>
                            <th scope="row">Primary Inventor</th>
                            <td colspan="3">
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                    <strong style="font-family:var(--font-mono);font-size:13.5px;"><?= clean($inventorFormatted) ?></strong>
                                    <span class="badge badge-secondary"><?= clean($application['applicant_type']) ?></span>
                                    <?php if (!empty($application['is_verified'])): ?>
                                        <span class="verified-pill"><i data-lucide="check-circle-2" style="width:11px;height:11px;"></i> Verified Account</span>
                                    <?php else: ?>
                                        <span class="unverified-pill"><i data-lucide="clock" style="width:11px;height:11px;"></i> Pending Verification</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php if (!empty($coAuthors)): ?>
                        <tr>
                            <th scope="row">Co-Authors</th>
                            <td colspan="3">
                                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                                    <?php foreach ($coAuthors as $ca): ?>
                                        <span class="tracking-chip" style="font-size:11.5px;"><?= clean($ca) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th scope="row">Office / Department</th>
                            <td colspan="3"><?= clean($academicUnit) ?></td>
                        </tr>
                        <tr>
                            <th scope="row">Email Address</th>
                            <td><?= clean($application['email']) ?></td>
                            <th scope="row">Contact Number</th>
                            <td style="font-family:var(--font-mono);font-size:13px;"><?= clean($application['contact_number'] ?: '—') ?></td>
                        </tr>
                        <tr>
                            <th scope="row">Date Submitted</th>
                            <td class="tabular" style="font-family:var(--font-mono);font-size:12.5px;"><?= format_date($application['submitted_at'], 'F d, Y · h:i A') ?></td>
                            <th scope="row">Assigned Evaluator</th>
                            <td style="font-family:var(--font-mono);font-size:12.5px;"><?= clean($assignedEvalName) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            </div>
        </section>

        <!-- SECTION 02: TECHNICAL DISCLOSURE / OFFICIAL IPOPHL FILING SHEET -->
        <?php $ipophlFormData = ipophl_decode_form_data($application['form_data'] ?? null); ?>
        <section id="sec-narrative" class="dossier-sheet">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">02</span>
                    <div>
                        <h2 class="dossier-section-title"><?= $ipophlFormData !== null ? 'Official IPOPHL Filing Details' : 'Technical Disclosure Narrative' ?></h2>
                        <p class="dossier-section-desc"><?= $ipophlFormData !== null ? 'Structured enrollment fields mapped to the official IPOPHL filing form' : 'Structured specification and claims formatted inside a highlighted reading table' ?></p>
                    </div>
                </div>
                <?php if ($ipophlFormData !== null): ?>
                    <span class="badge badge-secondary tabular"><?= clean($ipophlFormData['form_code']) ?></span>
                <?php else: ?>
                    <span class="badge badge-secondary tabular"><?= count($disclosureSections) ?> <?= count($disclosureSections) === 1 ? 'section' : 'sections' ?></span>
                <?php endif; ?>
            </div>

            <?php if ($ipophlFormData !== null): ?>
                <?php include __DIR__ . '/../includes/render_application_form_data.php'; ?>
            <?php elseif (empty($disclosureSections)): ?>
                <div class="dossier-table-box" style="padding:28px;text-align:center;">
                    <p style="margin:0;color:var(--color-text-muted);font-size:13.5px;">No technical disclosure narrative submitted.</p>
                </div>
            <?php else: ?>
                <div class="dossier-table-box">
                    <table class="dossier-narrative-table">
                        <tbody>
                            <?php foreach ($disclosureSections as $sIdx => $sec): ?>
                            <tr class="narr-head-row">
                                <th scope="row">
                                    <span class="narr-title-inner">
                                        <span class="dossier-prose-idx"><?= str_pad((string)($sIdx + 1), 2, '0', STR_PAD_LEFT) ?></span>
                                        <span><?= clean($sec['label']) ?></span>
                                    </span>
                                </th>
                            </tr>
                            <tr class="narr-body-row">
                                <td><p class="dossier-prose-body"><?= clean($sec['value']) ?></p></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- SECTION 03: ATTACHED DOCUMENTS (Inline Gmail-Style PDF Preview) -->
        <section id="sec-documents" class="dossier-sheet">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">03</span>
                    <div>
                        <h2 class="dossier-section-title">Submitted Documents &amp; PDF Inspection</h2>
                        <p class="dossier-section-desc">Click any document title or Preview to read inline without downloading</p>
                    </div>
                </div>
                <span class="badge badge-secondary tabular"><?= count($docRows) ?> <?= count($docRows) === 1 ? 'file' : 'files' ?></span>
            </div>

            <div class="dossier-table-box">
            <div class="table-wrap">
                <?php if (empty($docRows)): ?>
                    <div class="empty-state" style="padding:30px;text-align:center;">
                        <p style="font-size:13.5px;color:var(--color-text-muted);margin:0;">No documents attached to this filing.</p>
                    </div>
                <?php else: ?>
                    <table class="data-table" aria-label="Application documents and records">
                        <thead>
                            <tr>
                                <th scope="col">Document Filename</th>
                                <th scope="col" style="width:115px;">Format</th>
                                <th scope="col" style="width:85px;">Size</th>
                                <th scope="col" style="width:60px;">Ver</th>
                                <th scope="col" style="width:140px;">Uploaded</th>
                                <th scope="col" style="width:165px;text-align:right;" class="no-print">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($docRows as $doc):
                                $fExt = strtolower($doc['file_type']);
                                $isLegacyDocx = ($fExt === 'docx');
                                $isPdf = is_pdf_document($fExt) || $isLegacyDocx;
                                $previewType = $isPdf ? 'pdf' : $fExt;
                                $displayName = $isLegacyDocx ? (preg_replace('/\.docx$/i', '', (string) $doc['file_name']) . '.pdf') : (string) $doc['file_name'];
                                $viewUrl = document_view_url($doc['document_id'], false);
                                $dlUrl   = document_view_url($doc['document_id'], true);
                            ?>
                            <tr>
                                <td>
                                    <button type="button" class="doc-preview-link" data-doc-preview data-doc-group="admin_docs" data-doc-url="<?= clean($viewUrl) ?>" data-doc-download="<?= clean($dlUrl) ?>" data-doc-type="<?= clean($previewType) ?>" data-doc-name="<?= clean($displayName) ?>">
                                        <i data-lucide="<?= $isPdf ? 'file-text' : 'file-warning' ?>" style="width:15px;height:15px;flex-shrink:0;"></i>
                                        <span><?= clean($displayName) ?></span>
                                    </button>
                                </td>
                                <td>
                                    <?php if ($isPdf): ?>
                                        <span class="badge-pdf">PDF</span>
                                    <?php else: ?>
                                        <span class="badge-legacy"><?= strtoupper(clean($fExt)) ?> &middot; Legacy</span>
                                    <?php endif; ?>
                                </td>
                                <td class="tabular" style="font-size:12px;color:var(--color-text-muted);"><?= format_file_size($doc['file_size'] ?? 0) ?></td>
                                <td style="font-family:var(--font-mono);font-size:12px;">v<?= (int) $doc['version'] ?></td>
                                <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);"><?= format_date($doc['uploaded_at'], 'M d, Y') ?></td>
                                <td style="text-align:right;" class="no-print">
                                    <div style="display:inline-flex;gap:6px;">
                                        <button type="button" class="btn btn-primary btn-sm" data-doc-preview data-doc-group="admin_docs" data-doc-url="<?= clean($viewUrl) ?>" data-doc-download="<?= clean($dlUrl) ?>" data-doc-type="<?= clean($previewType) ?>" data-doc-name="<?= clean($displayName) ?>" title="Preview Inline">
                                            <i data-lucide="eye" style="width:13px;height:13px;"></i> Preview
                                        </button>
                                        <a class="btn btn-outline btn-sm" href="<?= clean($dlUrl) ?>" download title="Download File" aria-label="Download <?= clean($displayName) ?>">
                                            <i data-lucide="download" style="width:13px;height:13px;"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            </div>
        </section>

        <!-- SECTION 04: TECHNICAL EVALUATOR FINDINGS & LEGAL CITATIONS -->
        <section id="sec-findings" class="dossier-sheet">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">04</span>
                    <div>
                        <h2 class="dossier-section-title">Examiner Findings &amp; Legal Citations</h2>
                        <p class="dossier-section-desc">Formal recommendations, examination notes, and RA 8293 references</p>
                    </div>
                </div>
                <span class="badge badge-secondary tabular"><?= count($evalRows) ?> <?= count($evalRows) === 1 ? 'record' : 'records' ?></span>
            </div>

            <?php if (empty($evalRows)): ?>
                <div style="padding:22px;background:var(--color-surface-subtle);border:1px dashed var(--color-border-strong);border-radius:12px;font-size:13.5px;color:var(--color-text-muted);text-align:center;">
                    No technical evaluator findings have been submitted yet.
                </div>
            <?php else: ?>
                <div style="display:flex;flex-direction:column;gap:14px;">
                    <?php foreach ($evalRows as $ev):
                        $decLabel = match ($ev['decision']) {
                            'approved' => 'Recommending Approval',
                            'returned' => 'Return for Revision',
                            'rejected' => 'Disqualify / Reject',
                            default    => ucfirst($ev['decision']),
                        };
                        $decBadge = match ($ev['decision']) {
                            'approved' => 'badge-success',
                            'returned' => 'badge-orange',
                            'rejected' => 'badge-danger',
                            default    => 'badge-secondary',
                        };
                    ?>
                    <article class="dossier-prose-block">
                        <div class="dossier-finding-head">
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <span class="badge <?= $decBadge ?>"><?= clean($decLabel) ?></span>
                                <span style="font-family:var(--font-mono);font-size:12.5px;font-weight:700;color:var(--color-text);"><?= clean(format_user_row_name($ev)) ?></span>
                            </div>
                            <time class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);"><?= format_date($ev['evaluated_at'], 'M d, Y · h:i A') ?></time>
                        </div>
                        <div class="dossier-finding-body">
                            <p class="dossier-prose-body"><?= clean($ev['comments']) ?></p>
                            <?php if (!empty($ev['legal_references'])): ?>
                            <div class="dossier-citation-box">
                                <div class="dossier-citation-head">
                                    <i data-lucide="book-open" aria-hidden="true" style="width:12px;height:12px;"></i>
                                    Cited Legal References &amp; Prior Art
                                </div>
                                <div class="dossier-citation-body"><?= clean($ev['legal_references']) ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- SECTION 05: AUDIT TRAIL TIMELINE -->
        <section id="sec-history" class="dossier-sheet">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">05</span>
                    <div>
                        <h2 class="dossier-section-title">Complete Audit Trail &amp; History</h2>
                        <p class="dossier-section-desc">Chronological prosecution record of every status change and remark</p>
                    </div>
                </div>
                <span class="badge badge-secondary tabular"><?= count($histRows) ?> <?= count($histRows) === 1 ? 'event' : 'events' ?></span>
            </div>

            <?php if (empty($histRows)): ?>
                <p style="color:var(--color-text-muted);font-size:13.5px;margin:0;">No history recorded yet.</p>
            <?php else: ?>
                <ol class="dossier-timeline">
                    <?php foreach ($histRows as $h): ?>
                    <li class="dossier-timeline-item" data-status="<?= clean($h['status']) ?>">
                        <span class="dossier-timeline-dot" aria-hidden="true"></span>
                        <div class="dossier-timeline-head">
                            <div class="dossier-timeline-who">
                                <?php if (!empty($h['previous_status']) && $h['previous_status'] !== $h['status']): ?>
                                    <span style="font-size:11.5px;color:var(--color-text-muted);"><?= status_label($h['previous_status']) ?> &rarr;</span>
                                <?php endif; ?>
                                <span class="badge <?= status_badge_class($h['status']) ?>"><?= status_label($h['status']) ?></span>
                                <?php if (!empty($h['last_name']) || !empty($h['first_name'])): ?>
                                    <span>
                                        by <strong style="font-family:var(--font-mono);color:var(--color-text);font-size:12px;"><?= clean(format_user_row_name($h)) ?></strong>
                                        <?= !empty($h['role_name']) ? ' &middot; ' . clean($h['role_name']) : '' ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <time class="dossier-timeline-time tabular"><?= format_date($h['changed_at'], 'M d, Y · h:i A') ?></time>
                        </div>
                        <?php if (!empty($h['remarks'])): ?>
                            <div class="dossier-timeline-body"><?= clean($h['remarks']) ?></div>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>

        <!-- SECTION 06 (LOWER PART): READY TO ASSIGN CTA OR READ-ONLY LOCKED SUMMARY -->
        <section id="sec-evaluator" class="dossier-sheet <?= $canAssign ? 'is-action' : '' ?> no-print">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">06</span>
                    <div>
                        <h2 class="dossier-section-title"><?= $canAssign ? 'Intake Review &amp; Ready to Assign' : 'Technical Evaluator Assignment' ?></h2>
                        <p class="dossier-section-desc">
                            <?= $canAssign
                                ? 'Finished reading the dossier and PDFs? Proceed to the assignment page to designate a Technical Evaluator.'
                                : 'Assignment record locked in read-only mode.' ?>
                        </p>
                    </div>
                </div>
                <?php if (!$canAssign): ?>
                    <span class="verified-pill"><i data-lucide="lock" aria-hidden="true" style="width:11px;height:11px;"></i> Read-Only</span>
                <?php endif; ?>
            </div>

            <?php if ($canAssign): ?>
                <div class="filing-cta-band" style="margin-bottom:18px;">
                    <div style="max-width:480px;">
                        <strong style="display:block;font-size:14.5px;color:var(--color-text);margin-bottom:3px;">
                            Completed screening all disclosures &amp; PDF attachments?
                        </strong>
                        <span style="font-size:12.5px;color:var(--color-text-muted);line-height:1.5;display:block;">
                            Proceed to select a verified Technical Evaluator. Assigning notifies both the <strong>evaluator</strong> and the <strong>applicant</strong> by email and locks this dossier as read-only.
                        </span>
                    </div>
                    <a href="<?= BASE_URL ?>admin/assign_evaluator.php?id=<?= $applicationId ?>" class="btn btn-primary" id="readyToAssignBtn" style="height:42px;padding:0 20px;white-space:nowrap;">
                        <i data-lucide="user-check" aria-hidden="true" style="width:16px;height:16px;"></i>
                        Ready to Assign Evaluator
                        <i data-lucide="arrow-right" aria-hidden="true" style="width:15px;height:15px;"></i>
                    </a>
                </div>

                <!-- Pre-assignment intake screening action (if documents are incomplete or disqualified before assigning) -->
                <details style="border:1px solid var(--color-border);border-radius:12px;background:var(--color-surface-subtle);padding:14px 18px;">
                    <summary style="cursor:pointer;font-size:13px;font-weight:700;color:var(--color-text);list-style:none;display:flex;align-items:center;justify-content:space-between;">
                        <span>Need to return for revision or update status before assigning?</span>
                        <span style="font-size:11.5px;font-weight:600;color:var(--color-text-muted);">Toggle intake controls</span>
                    </summary>
                    <form method="POST" style="margin-top:16px;padding-top:16px;border-top:1px solid var(--color-border-subtle);">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="action" value="update_status">
                        <div class="dossier-decision-grid">
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label" for="status_select">Intake Status Stage <span class="required-mark">*</span></label>
                                <select name="status" id="status_select" class="form-control form-select" required>
                                    <?php foreach (['pending', 'returned', 'rejected'] as $s): ?>
                                        <option value="<?= $s ?>" <?= $application['status'] === $s ? 'selected' : '' ?>>
                                            <?= status_label($s) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-hint" style="margin-top:6px;">Use <strong>Ready to Assign Evaluator</strong> above to advance to <em>Under Technical Review</em>.</div>
                            </div>
                            <div class="form-group" style="margin-bottom:0;">
                                <div class="form-label-row">
                                    <label class="form-label" for="statusRemarks">Official Screening Remarks</label>
                                    <span class="field-counter" id="statusRemarksCount" aria-live="polite">0 / 1000</span>
                                </div>
                                <textarea name="remarks" id="statusRemarks" class="form-control" rows="3" maxlength="1000" data-char-counter="#statusRemarksCount" placeholder="Explain missing formalities, required PDF revisions, or screening rationale…"></textarea>
                                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:8px;">
                                    <span style="font-size:10.5px;font-family:var(--font-mono);font-weight:600;color:var(--color-text-subtle);text-transform:uppercase;">Quick Insert:</span>
                                    <button type="button" class="btn btn-outline btn-xs" style="font-size:11px;padding:3px 9px;" onclick="setStatusRemark('Formality deficiencies identified. Please upload a revised PDF addressing missing technical details.')">Needs Revision</button>
                                    <button type="button" class="btn btn-outline btn-xs" style="font-size:11px;padding:3px 9px;" onclick="setStatusRemark('PDF disclosure verified non-compliant with institutional intake criteria.')">Disqualified</button>
                                </div>
                            </div>
                        </div>
                        <div style="display:flex;justify-content:flex-end;margin-top:12px;">
                            <button type="submit" class="btn btn-outline" data-confirm="Commit this intake status change? The applicant will be notified immediately by email." data-confirm-title="Commit Intake Status" data-confirm-ok="Commit Change" data-confirm-loading="Updating…" data-confirm-tone="warning">
                                <i data-lucide="check" aria-hidden="true" style="width:15px;height:15px;"></i> Commit Status Update
                            </button>
                        </div>
                    </form>
                    <script>
                    function setStatusRemark(txt) {
                        var el = document.getElementById('statusRemarks');
                        if (el) { el.value = txt; el.dispatchEvent(new Event('input')); }
                    }
                    </script>
                </details>
            <?php else: ?>
                <div class="dossier-summary-box">
                    <dl class="dossier-summary-list">
                        <div class="dossier-summary-row">
                            <dt>Assigned Technical Evaluator</dt>
                            <dd style="font-family:var(--font-mono);font-weight:600;"><?= clean($assignedEvalName) ?></dd>
                        </div>
                        <div class="dossier-summary-row">
                            <dt>Current Workflow Status</dt>
                            <dd><span class="badge <?= status_badge_class($application['status']) ?>"><?= status_label($application['status']) ?></span></dd>
                        </div>
                        <div class="dossier-summary-row">
                            <dt>Record Access Mode</dt>
                            <dd style="font-size:13px;color:var(--color-text-muted);">
                                <?php if ($isApproved): ?>
                                    Locked read-only &middot; Archived in the <a href="<?= BASE_URL ?>admin/approved_applications.php" style="font-weight:600;color:var(--color-primary-600);">Approved Registry</a>.
                                <?php elseif ($isRejected): ?>
                                    Locked read-only &middot; Closed upon disqualification / rejection.
                                <?php elseif ($isEvaluated): ?>
                                    Assignment locked &middot; Technical review complete. Issue final determination in <a href="#final-signoff" style="font-weight:600;color:var(--color-primary-600);">Final Executive Sign-Off</a> above.
                                <?php else: ?>
                                    Locked read-only &middot; Awaiting Technical Evaluator determination.
                                <?php endif; ?>
                            </dd>
                        </div>
                    </dl>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <!-- Sticky Right Wayfinding & Metadata Rail -->
    <aside class="dossier-rail no-print" aria-label="Dossier navigation and metadata">
        <div class="dossier-rail-card toc-card">
            <h3 class="dossier-rail-title">On This Dossier</h3>
            <ul class="dossier-toc" data-dossier-toc>
                <?php if ($application['status'] === 'evaluated'): ?>
                <li><a href="#final-signoff"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num" style="color:var(--color-accent-600);">&bull;</span>Final Sign-Off</span></a></li>
                <?php endif; ?>
                <li><a href="#sec-overview"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">01</span>Bibliographic Record</span></a></li>
                <li><a href="#sec-narrative"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">02</span>Disclosure Narrative</span><span class="dossier-toc-count"><?= count($disclosureSections) ?></span></a></li>
                <li><a href="#sec-documents"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">03</span>PDF Documents</span><span class="dossier-toc-count"><?= count($docRows) ?></span></a></li>
                <li><a href="#sec-findings"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">04</span>Examiner Findings</span><span class="dossier-toc-count"><?= count($evalRows) ?></span></a></li>
                <li><a href="#sec-history"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">05</span>Audit Trail</span><span class="dossier-toc-count"><?= count($histRows) ?></span></a></li>
                <li><a href="#sec-evaluator"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">06</span><?= $canAssign ? 'Ready to Assign' : 'Assignment (Locked)' ?></span></a></li>
            </ul>
        </div>

        <div class="dossier-rail-card">
            <h3 class="dossier-rail-title">File Summary</h3>
            <dl class="dossier-dl-compact">
                <div>
                    <dt>Tracking Code</dt>
                    <dd style="font-family:var(--font-mono);"><?= clean($code) ?></dd>
                </div>
                <div>
                    <dt>Workflow Status</dt>
                    <dd><span class="badge <?= status_badge_class($application['status']) ?>" style="margin-top:2px;"><?= status_label($application['status']) ?></span></dd>
                </div>
                <div>
                    <dt>Assigned Evaluator</dt>
                    <dd style="font-family:var(--font-mono);font-size:12px;"><?= clean($assignedEvalName) ?></dd>
                </div>
                <div>
                    <dt>Applicant Legitimacy</dt>
                    <dd><?= !empty($application['is_verified']) ? 'Verified account' : 'Pending verification' ?></dd>
                </div>
                <div>
                    <dt>Attachments</dt>
                    <dd class="tabular"><?= count($docRows) ?> document<?= count($docRows) === 1 ? '' : 's' ?></dd>
                </div>
                <div>
                    <dt>Filed On</dt>
                    <dd class="tabular" style="font-family:var(--font-mono);font-size:12px;"><?= format_date($application['submitted_at'], 'M d, Y') ?></dd>
                </div>
            </dl>
        </div>
    </aside>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
