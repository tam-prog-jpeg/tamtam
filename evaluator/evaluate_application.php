<?php
/**
 * evaluator/evaluate_application.php
 * -----------------------------------------------------------------
 * Dedicated Technical Evaluation Submission Page (v4.6):
 *  - Reached from the bottom of evaluator/evaluation_view.php via
 *    "Ready to Evaluate" after inspecting disclosures & PDFs.
 *  - Mirrors admin/assign_evaluator.php's clean two-step pattern.
 *  - Strictly scoped to the assigned Technical Evaluator (RBAC).
 *  - Blocked if the application is no longer 'under_review'
 *    (enforces post-evaluation read-only lock).
 *  - Atomic conditional UPDATE prevents duplicate evaluations.
 *  - Constrained to EXACTLY three (3) recommendation choices:
 *      1. Recommending Approval -> status = 'evaluated'
 *      2. Return for Revision   -> status = 'returned'
 *      3. Disqualify / Reject   -> status = 'rejected' (legal ref required)
 *  - Dispatches in-app notifications, branded emails, & audit logs.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/email_notifications.php';
require_role(['Technical Evaluator']);

$pageTitle   = 'Submit Technical Evaluation';
$currentPage = 'evaluations';

$applicationId = (int) ($_GET['id'] ?? $_POST['application_id'] ?? 0);
$uid           = (int) $_SESSION['user_id'];

if ($applicationId <= 0) {
    set_flash('error', 'Invalid application ID.');
    redirect('evaluator/evaluations.php');
}

// ---- Load assigned application summary (strict RBAC isolation) ----
$stmt = mysqli_prepare($conn, "
    SELECT a.*, t.type_name,
           u.user_id AS applicant_user_id, u.first_name, u.middle_initial, u.last_name,
           u.email, u.is_verified,
           ap.applicant_type, c.college_name, c.college_code, d.department_name
    FROM applications a
    JOIN applicants ap ON ap.applicant_id = a.applicant_id
    JOIN users u ON u.user_id = ap.user_id
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    WHERE a.application_id = ? AND a.assigned_evaluator_id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, 'ii', $applicationId, $uid);
mysqli_stmt_execute($stmt);
$application = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$application) {
    set_flash('error', 'Application not found or not assigned to you.');
    redirect('evaluator/evaluations.php');
}

$code = (string) $application['tracking_code'];

// Guard: block submission once evaluation stage has concluded (read-only lock)
if ($application['status'] !== 'under_review') {
    set_flash('info', "Application {$code} is currently " . status_label($application['status']) . ' and locked in read-only mode.');
    redirect('evaluator/evaluation_view.php?id=' . $applicationId);
}

// Fetch attached documents for quick reference preview without leaving the page
$docRows = [];
$docsStmt = mysqli_prepare($conn, "SELECT document_id, file_name, file_type, file_size, version FROM documents WHERE application_id = ? ORDER BY uploaded_at DESC");
mysqli_stmt_bind_param($docsStmt, 'i', $applicationId);
mysqli_stmt_execute($docsStmt);
$docRes = mysqli_stmt_get_result($docsStmt);
while ($docRes && ($dr = mysqli_fetch_assoc($docRes))) {
    $docRows[] = $dr;
}
mysqli_stmt_close($docsStmt);

$errors        = [];
$decisionInput = sanitize_input($_POST['decision'] ?? '');
$commentsInput = sanitize_input($_POST['comments'] ?? '');
$legalInput    = sanitize_input($_POST['legal_references'] ?? '');

// ---- Handle decision submission ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');

    if (!in_array($decisionInput, ['approved', 'returned', 'rejected'], true)) {
        $errors[] = 'Please select one of the three recommendation choices.';
    }
    if ($commentsInput === '') {
        $errors[] = 'Please provide your technical examination notes.';
    } elseif (mb_strlen($commentsInput) > 5000) {
        $errors[] = 'Technical examination notes must be 5,000 characters or fewer.';
    }
    if (mb_strlen($legalInput) > 2000) {
        $errors[] = 'Cited legal references must be 2,000 characters or fewer.';
    }
    if ($decisionInput === 'rejected' && $legalInput === '') {
        $errors[] = 'Legal references or prior-art justification are required when disqualifying or rejecting an application.';
    }

    if (empty($errors)) {
        $statusMap = [
            'approved' => 'evaluated',
            'returned' => 'returned',
            'rejected' => 'rejected',
        ];
        $newStatus = $statusMap[$decisionInput];

        $historyRemark = $commentsInput;
        if ($legalInput !== '') {
            $historyRemark .= "\n\nCited Legal References / Prior Art:\n" . $legalInput;
        }

        $prevStatus = (string) $application['status'];
        $historyId  = 0;

        mysqli_begin_transaction($conn);
        try {
            // Atomic conditional update prevents concurrent duplicate evaluations
            $upd = mysqli_prepare($conn, "
                UPDATE applications
                SET status = ?
                WHERE application_id = ?
                  AND assigned_evaluator_id = ?
                  AND status = 'under_review'
            ");
            mysqli_stmt_bind_param($upd, 'sii', $newStatus, $applicationId, $uid);
            mysqli_stmt_execute($upd);
            $affected = mysqli_stmt_affected_rows($upd);
            mysqli_stmt_close($upd);

            if ($affected !== 1) {
                mysqli_rollback($conn);
                set_flash('info', "Application {$code} has already been evaluated or updated and is now read-only.");
                redirect('evaluator/evaluation_view.php?id=' . $applicationId);
            }

            $legalParam = $legalInput !== '' ? $legalInput : null;
            $ins = mysqli_prepare($conn, "
                INSERT INTO evaluations (application_id, evaluator_id, decision, comments, legal_references)
                VALUES (?, ?, ?, ?, ?)
            ");
            mysqli_stmt_bind_param($ins, 'iisss', $applicationId, $uid, $decisionInput, $commentsInput, $legalParam);
            mysqli_stmt_execute($ins);
            mysqli_stmt_close($ins);

            $historyId = record_status_history($conn, $applicationId, $prevStatus, $newStatus, $historyRemark, $uid);

            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            error_log('[ZPPSU-IPO] evaluate_application failed: ' . $e->getMessage());
            $errors[] = 'Something went wrong submitting your evaluation. Please try again.';
        }

        if (empty($errors)) {
            $title = (string) $application['title'];
            $notifTitle = match ($decisionInput) {
                'approved' => "Recommended for Approval ({$code})",
                'returned' => "Revision Requested ({$code})",
                'rejected' => "Application Disqualified / Rejected ({$code})",
            };
            create_notification(
                $conn,
                (int) $application['applicant_user_id'],
                $notifTitle,
                $commentsInput,
                'applicant/application_view.php?id=' . $applicationId
            );

            $evalName = format_person_name($_SESSION['last_name'] ?? '', $_SESSION['first_name'] ?? '', $_SESSION['middle_initial'] ?? '');
            if ($decisionInput === 'approved') {
                notify_role(
                    $conn,
                    ROLE_ADMIN,
                    "Ready for Final Approval ({$code})",
                    "{$evalName} recommended approval for \"{$title}\". Proceed to final executive sign-off.",
                    'admin/application_view.php?id=' . $applicationId
                );
            } elseif ($decisionInput === 'rejected') {
                notify_role(
                    $conn,
                    ROLE_ADMIN,
                    "Application Disqualified ({$code})",
                    "{$evalName} disqualified/rejected \"{$title}\" with legal justification.",
                    'admin/application_view.php?id=' . $applicationId
                );
            }

            log_audit($conn, $uid, 'evaluate_application', "Application #{$applicationId} ({$code}) evaluated: {$decisionInput} ({$prevStatus} -> {$newStatus}); docket locked read-only");
            set_flash('success', "Formal technical evaluation recorded for {$code}. This docket is now locked in read-only mode.");

            // Instant redirect; pooled status emails send asynchronously after flushing the response
            redirect_and_run('evaluator/evaluation_view.php?id=' . $applicationId, static function () use ($conn, $applicationId, $prevStatus, $newStatus, $historyRemark, $uid, $historyId): void {
                dispatch_application_status_changed_emails($conn, $applicationId, $prevStatus, $newStatus, $historyRemark, $uid, $historyId);
            });
        }
    }
}

$inventorFormatted = format_user_row_name($application);
$categoryLabel     = get_application_category_label($application);
$academicUnit      = ($application['college_name'] ?: '—') . (!empty($application['department_name']) ? ' · ' . $application['department_name'] : '');
$isRejectSelected  = ($decisionInput === 'rejected');

require_once __DIR__ . '/../includes/header.php';
?>

<div style="max-width:860px;margin:0 auto;display:flex;flex-direction:column;gap:20px;">

    <!-- Header Card -->
    <section class="dossier-header-card" aria-label="Technical evaluation overview">
        <div class="dossier-header-top">
            <div style="min-width:0;flex:1;">
                <div class="dossier-header-meta-row">
                    <a href="<?= BASE_URL ?>evaluator/evaluation_view.php?id=<?= $applicationId ?>" class="btn btn-outline btn-sm btn-icon" title="Back to Examination Docket" aria-label="Back to examination docket">
                        <i data-lucide="arrow-left" aria-hidden="true" style="width:15px;height:15px;"></i>
                    </a>
                    <span class="tracking-chip"><?= clean($code) ?></span>
                    <span class="badge <?= status_badge_class($application['status']) ?>"><?= status_label($application['status']) ?></span>
                </div>
                <h1 class="dossier-title" style="font-size:clamp(1.25rem,2.2vw,1.6rem);">Submit Technical Evaluation</h1>
                <p class="dossier-subtitle">
                    Record your formal examination determination for <strong><?= clean($application['title']) ?></strong>. Confirming updates the docket status and locks this stage as read-only.
                </p>
            </div>
            <div class="dossier-header-actions">
                <a href="<?= BASE_URL ?>evaluator/evaluation_view.php?id=<?= $applicationId ?>" class="btn btn-outline btn-sm">
                    <i data-lucide="file-text" aria-hidden="true" style="width:14px;height:14px;"></i>
                    Return to Docket
                </a>
            </div>
        </div>
    </section>

    <?php if (!empty($errors)): ?>
    <div class="modal-callout is-danger" role="alert" style="margin-bottom:0;">
        <strong style="display:block;margin-bottom:4px;">Please resolve the following before submitting:</strong>
        <ul style="margin:0 0 0 18px;padding:0;">
            <?php foreach ($errors as $err): ?>
                <li><?= clean($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <!-- 01. Dossier Reference Summary -->
    <section class="dossier-sheet" aria-labelledby="evalSummaryHeading">
        <div class="dossier-section-head">
            <div class="dossier-section-title-group">
                <span class="dossier-section-num">01</span>
                <div>
                    <h2 class="dossier-section-title" id="evalSummaryHeading">Docket Reference Summary</h2>
                    <p class="dossier-section-desc">Confirm filing metadata or re-open any attached PDF inline before recording your decision</p>
                </div>
            </div>
            <span class="badge badge-secondary tabular"><?= count($docRows) ?> PDF <?= count($docRows) === 1 ? 'file' : 'files' ?></span>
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
                    <dt>Primary Inventor</dt>
                    <dd style="font-family:var(--font-mono);"><?= clean($inventorFormatted) ?> <span style="font-family:var(--font-body);color:var(--color-text-muted);font-size:12.5px;">&middot; <?= clean($application['applicant_type']) ?></span></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Academic Unit</dt>
                    <dd><?= clean($academicUnit) ?></dd>
                </div>
                <div class="dossier-summary-row">
                    <dt>Filed On</dt>
                    <dd class="tabular" style="font-family:var(--font-mono);font-size:12.5px;"><?= format_date($application['submitted_at'], 'F d, Y · h:i A') ?></dd>
                </div>
                <?php if (!empty($docRows)): ?>
                <div class="dossier-summary-row">
                    <dt>Quick PDF Preview</dt>
                    <dd>
                        <div style="display:flex;flex-wrap:wrap;gap:6px;">
                            <?php foreach ($docRows as $doc):
                                $fExt         = strtolower($doc['file_type']);
                                $isLegacyDocx = ($fExt === 'docx');
                                $previewType  = ($isLegacyDocx || is_pdf_document($fExt)) ? 'pdf' : $fExt;
                                $displayName  = $isLegacyDocx ? (preg_replace('/\.docx$/i', '', (string) $doc['file_name']) . '.pdf') : (string) $doc['file_name'];
                                $viewUrl      = document_view_url($doc['document_id'], false);
                                $dlUrl        = document_view_url($doc['document_id'], true);
                            ?>
                            <button type="button" class="btn btn-outline btn-xs" style="font-size:11.5px;padding:4px 10px;" data-doc-preview data-doc-group="eval_form_docs" data-doc-url="<?= clean($viewUrl) ?>" data-doc-download="<?= clean($dlUrl) ?>" data-doc-type="<?= clean($previewType) ?>" data-doc-name="<?= clean($displayName) ?>">
                                <i data-lucide="eye" aria-hidden="true" style="width:12px;height:12px;"></i>
                                <span><?= clean($displayName) ?> (v<?= (int) $doc['version'] ?>)</span>
                            </button>
                            <?php endforeach; ?>
                        </div>
                    </dd>
                </div>
                <?php endif; ?>
            </dl>
        </div>
    </section>

    <!-- 02. Formal Technical Determination Form -->
    <section class="dossier-sheet is-action" aria-labelledby="evalFormHeading">
        <div class="dossier-section-head">
            <div class="dossier-section-title-group">
                <span class="dossier-section-num">02</span>
                <div>
                    <h2 class="dossier-section-title" id="evalFormHeading">Formal Technical Determination</h2>
                    <p class="dossier-section-desc">Select exactly one recommendation and record complete examination notes</p>
                </div>
            </div>
            <span class="required-legend"><span class="required-mark">*</span> Mandatory fields</span>
        </div>

        <form method="POST" action="<?= BASE_URL ?>evaluator/evaluate_application.php?id=<?= $applicationId ?>" id="evaluatorDecisionForm">
            <?php csrf_field(); ?>
            <input type="hidden" name="application_id" value="<?= $applicationId ?>">

            <div class="form-group" style="margin-bottom:22px;">
                <span class="form-label" id="decisionGroupLabel" style="font-size:13.5px;font-weight:700;display:block;margin-bottom:8px;">
                    1. Recommendation Decision <span class="required-mark" aria-hidden="true">*</span>
                </span>
                <div class="eval-radio-group" role="radiogroup" aria-labelledby="decisionGroupLabel">
                    <label class="eval-radio-card" data-choice="approved">
                        <input type="radio" name="decision" value="approved" <?= $decisionInput === 'approved' ? 'checked' : '' ?> required>
                        <div class="eval-radio-top">
                            <span class="eval-radio-title">
                                <i data-lucide="check-circle-2" aria-hidden="true" style="width:16px;height:16px;"></i>
                                Recommending Approval
                            </span>
                            <span class="eval-radio-dot" aria-hidden="true"></span>
                        </div>
                        <span class="eval-radio-desc">Meets novelty, utility, or originality merits. Forwards file to Staff / Administrator for final approval.</span>
                    </label>

                    <label class="eval-radio-card" data-choice="returned">
                        <input type="radio" name="decision" value="returned" <?= $decisionInput === 'returned' ? 'checked' : '' ?> required>
                        <div class="eval-radio-top">
                            <span class="eval-radio-title">
                                <i data-lucide="rotate-ccw" aria-hidden="true" style="width:16px;height:16px;"></i>
                                Return for Revision
                            </span>
                            <span class="eval-radio-dot" aria-hidden="true"></span>
                        </div>
                        <span class="eval-radio-desc">Requires clarification, amended claims, or updated PDF drawings from the applicant before approval.</span>
                    </label>

                    <label class="eval-radio-card" data-choice="rejected">
                        <input type="radio" name="decision" value="rejected" <?= $decisionInput === 'rejected' ? 'checked' : '' ?> required>
                        <div class="eval-radio-top">
                            <span class="eval-radio-title">
                                <i data-lucide="x-circle" aria-hidden="true" style="width:16px;height:16px;"></i>
                                Disqualify / Reject
                            </span>
                            <span class="eval-radio-dot" aria-hidden="true"></span>
                        </div>
                        <span class="eval-radio-desc">Concludes review with non-favorable finding due to prior art or statutory disqualification. Requires legal reference.</span>
                    </label>
                </div>
            </div>

            <div class="form-group" style="margin-bottom:20px;">
                <div class="form-label-row" style="margin-bottom:6px;">
                    <label for="eval_comments" class="form-label" style="font-size:13.5px;font-weight:700;margin:0;">
                        2. Technical Examination Notes &amp; Detailed Feedback <span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <span class="field-counter" id="commentsCounter" aria-live="polite"><?= mb_strlen($commentsInput) ?> / 5000</span>
                </div>
                <textarea
                    id="eval_comments"
                    name="comments"
                    class="form-control"
                    rows="7"
                    maxlength="5000"
                    data-char-counter="#commentsCounter"
                    aria-describedby="commentsCounter"
                    required
                    placeholder="Write your complete, unconstrained technical examination feedback, novelty/merit observations, specific revision directives, or disqualifying defects…"
                    style="font-size:14px;line-height:1.68;min-height:170px;resize:vertical;"
                ><?= clean($commentsInput) ?></textarea>
            </div>

            <div class="form-group" style="margin-bottom:22px;">
                <div class="form-label-row" style="margin-bottom:6px;">
                    <label for="eval_legal_refs" class="form-label" style="font-size:13.5px;font-weight:700;margin:0;">
                        3. Cited Legal References &amp; Prior-Art Citations <span class="required-mark" id="legalReqMark" aria-hidden="true" style="display:<?= $isRejectSelected ? 'inline' : 'none' ?>;">*</span>
                    </label>
                    <span class="field-counter" id="legalCounter" aria-live="polite"><?= mb_strlen($legalInput) ?> / 2000</span>
                </div>
                <textarea
                    id="eval_legal_refs"
                    name="legal_references"
                    class="form-control"
                    rows="3"
                    maxlength="2000"
                    data-char-counter="#legalCounter"
                    aria-describedby="legalHint legalCounter"
                    <?= $isRejectSelected ? 'required' : '' ?>
                    placeholder="e.g. RA 8293 Sec. 21–27 (Patentability), Sec. 172 (Original Works), IPOPHL Memorandum Circulars, prior-art patent numbers, or DOI publications…"
                    style="font-size:13.5px;line-height:1.62;resize:vertical;"
                ><?= clean($legalInput) ?></textarea>
                <div id="legalHint" class="form-hint" style="margin-top:6px;">
                    <i data-lucide="book-open" aria-hidden="true"></i>
                    <span>Cite applicable provisions of RA 8293 or prior-art references. Mandatory when selecting <strong>Disqualify / Reject</strong>.</span>
                </div>
            </div>

            <div class="modal-callout" style="margin-bottom:20px;">
                <strong style="display:block;margin-bottom:4px;">What happens when you submit:</strong>
                <span id="decisionPreviewNote" style="display:block;line-height:1.55;">
                    Select a recommendation option above. Submitting archives your technical report, notifies the applicant and Staff / Administrator (including email updates), and locks this docket in read-only mode.
                </span>
            </div>

            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;border-top:1px solid var(--color-border-subtle);padding-top:18px;">
                <a href="<?= BASE_URL ?>evaluator/evaluation_view.php?id=<?= $applicationId ?>" class="btn btn-outline">
                    <i data-lucide="arrow-left" aria-hidden="true" style="width:15px;height:15px;"></i>
                    Cancel &amp; Back to Docket
                </a>
                <button type="button" id="openEvalConfirmBtn" class="btn btn-primary" aria-haspopup="dialog" style="height:42px;padding:0 24px;">
                    <i data-lucide="send" aria-hidden="true" style="width:15px;height:15px;"></i>
                    Review &amp; Submit Evaluation
                </button>
            </div>
        </form>
    </section>

</div>

<!-- Accessible Evaluation Confirmation Modal -->
<div class="modal-overlay" id="confirmEvalModal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="confirmEvalModalTitle" aria-describedby="confirmEvalModalDesc">
    <div class="modal-box modal-md" role="document">
        <div class="modal-head">
            <div class="modal-head-brand">
                <div class="modal-icon-tile" id="confirmEvalIconTile" aria-hidden="true">
                    <i data-lucide="clipboard-check" aria-hidden="true" style="width:18px;height:18px;"></i>
                </div>
                <div>
                    <div class="modal-eyebrow">Formal Determination</div>
                    <h3 id="confirmEvalModalTitle">Confirm Technical Evaluation</h3>
                    <p class="modal-subtitle" id="confirmEvalModalDesc">Review your determination for docket <strong style="font-family:var(--font-mono);"><?= clean($code) ?></strong> before recording.</p>
                </div>
            </div>
            <button type="button" class="modal-close" data-modal-close aria-label="Close modal">
                <i data-lucide="x" aria-hidden="true" style="width:16px;height:16px;"></i>
            </button>
        </div>
        <div class="modal-body">
            <div class="modal-section">
                <div class="modal-section-label">Evaluation Summary</div>
                <div class="dossier-meta-wrap" style="margin-bottom:0;">
                    <table class="dossier-meta-table" aria-label="Evaluation confirmation summary">
                        <tbody>
                            <tr>
                                <th scope="row" style="width:36%;">Tracking Code</th>
                                <td style="font-family:var(--font-mono);font-weight:700;"><?= clean($code) ?></td>
                            </tr>
                            <tr>
                                <th scope="row">Recommendation</th>
                                <td><span id="confirmEvalBadge" class="badge badge-success">Recommending Approval</span></td>
                            </tr>
                            <tr>
                                <th scope="row">Examination Notes</th>
                                <td>
                                    <div id="confirmEvalNotes" style="font-size:13px;line-height:1.55;white-space:pre-wrap;word-break:break-word;"></div>
                                    <div id="confirmEvalNotesMeta" style="font-family:var(--font-mono);font-size:11px;color:var(--color-text-muted);margin-top:4px;"></div>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Legal References</th>
                                <td id="confirmEvalLegal" style="font-size:12.5px;line-height:1.5;white-space:pre-wrap;word-break:break-word;"></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal-callout" id="confirmEvalCallout" style="margin-bottom:0;">
                Submitting updates the application status immediately and sends workflow notifications.
            </div>
        </div>
        <div class="modal-foot">
            <span class="modal-kbd-hint"><kbd>Esc</kbd> to cancel</span>
            <div class="modal-foot-actions">
                <button type="button" class="btn btn-outline btn-sm" data-modal-close>Cancel &amp; Edit</button>
                <button type="button" class="btn btn-primary btn-sm" id="confirmEvalSubmitBtn">Confirm &amp; Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('evaluatorDecisionForm');
    var radios = document.querySelectorAll('input[name="decision"]');
    var legalField = document.getElementById('eval_legal_refs');
    var legalReqMark = document.getElementById('legalReqMark');
    var note = document.getElementById('decisionPreviewNote');
    var commentsField = document.getElementById('eval_comments');
    var openBtn = document.getElementById('openEvalConfirmBtn');
    var modal = document.getElementById('confirmEvalModal');
    var submitBtn = document.getElementById('confirmEvalSubmitBtn');
    var iconTile = document.getElementById('confirmEvalIconTile');
    var badgeEl = document.getElementById('confirmEvalBadge');
    var notesPreview = document.getElementById('confirmEvalNotes');
    var notesMeta = document.getElementById('confirmEvalNotesMeta');
    var legalPreview = document.getElementById('confirmEvalLegal');
    var calloutEl = document.getElementById('confirmEvalCallout');

    var metaMap = {
        approved: {
            label: 'Recommending Approval',
            badge: 'badge badge-success',
            tile: 'modal-icon-tile',
            btn: 'btn btn-primary btn-sm',
            calloutClass: 'modal-callout',
            hint: 'Will advance status to Recommended for Approval, notify Staff / Administrator and the applicant, and lock this docket as read-only.',
            impact: 'Submitting advances this dossier to Recommended for Approval, locks evaluation editing, and notifies Staff / Administrator via in-app alert and email for executive sign-off.'
        },
        returned: {
            label: 'Return for Revision',
            badge: 'badge badge-orange',
            tile: 'modal-icon-tile is-warning',
            btn: 'btn btn-warning btn-sm',
            calloutClass: 'modal-callout',
            hint: 'Will return application to the applicant for revision with your detailed feedback and lock this docket until resubmitted.',
            impact: 'Submitting returns this dossier to Needs Revision, locks evaluation editing, and notifies the applicant with your examination notes so they can upload amended PDFs.'
        },
        rejected: {
            label: 'Disqualify / Reject',
            badge: 'badge badge-danger',
            tile: 'modal-icon-tile is-danger',
            btn: 'btn btn-danger btn-sm',
            calloutClass: 'modal-callout is-danger',
            hint: 'Will conclude review as Disqualified / Rejected and lock this docket read-only. Legal reference justification is mandatory.',
            impact: 'Submitting closes this technical examination as Disqualified / Rejected with your cited legal grounds and notifies both Staff / Administrator and the applicant.'
        }
    };

    var syncDecisionState = function(value, focusCommentsIfReturned) {
        var isReject = value === 'rejected';
        if (legalField) legalField.required = isReject;
        if (legalReqMark) legalReqMark.style.display = isReject ? 'inline' : 'none';
        if (note && metaMap[value]) note.textContent = metaMap[value].hint;
        if (focusCommentsIfReturned && value === 'returned' && commentsField && commentsField.value.trim() === '') {
            commentsField.focus();
        }
    };

    radios.forEach(function(r) {
        if (r.checked) syncDecisionState(r.value, false);
        r.addEventListener('change', function() {
            syncDecisionState(r.value, true);
        });
    });

    var truncate = function(str, max) {
        var s = (str || '').trim();
        if (s.length <= max) return s;
        return s.slice(0, max).trimEnd() + '…';
    };

    if (openBtn && form && modal) {
        openBtn.addEventListener('click', function() {
            var chosen = form.querySelector('input[name="decision"]:checked');
            if (!chosen) {
                form.reportValidity();
                var firstRadio = form.querySelector('input[name="decision"]');
                if (firstRadio) firstRadio.focus();
                return;
            }
            var isReject = chosen.value === 'rejected';
            if (legalField) legalField.required = isReject;

            if (commentsField && commentsField.value.trim() === '') {
                commentsField.setCustomValidity('Please enter your technical examination notes.');
                form.reportValidity();
                commentsField.setCustomValidity('');
                commentsField.focus();
                return;
            }
            if (isReject && legalField && legalField.value.trim() === '') {
                legalField.setCustomValidity('Legal reference or prior-art citation is required when disqualifying an application.');
                form.reportValidity();
                legalField.setCustomValidity('');
                legalField.focus();
                return;
            }
            if (!form.reportValidity()) return;

            var cfg = metaMap[chosen.value] || metaMap.approved;
            var rawNotes = commentsField ? commentsField.value.trim() : '';
            var rawLegal = legalField ? legalField.value.trim() : '';

            if (badgeEl) {
                badgeEl.className = cfg.badge;
                badgeEl.textContent = cfg.label;
            }
            if (iconTile) iconTile.className = cfg.tile;
            if (notesPreview) notesPreview.textContent = truncate(rawNotes, 300);
            if (notesMeta) notesMeta.textContent = rawNotes.length.toLocaleString() + ' characters recorded';
            if (legalPreview) {
                legalPreview.textContent = rawLegal !== '' ? truncate(rawLegal, 220) : 'None cited (optional for this recommendation)';
                legalPreview.style.fontStyle = rawLegal !== '' ? 'normal' : 'italic';
                legalPreview.style.color = rawLegal !== '' ? 'var(--color-text)' : 'var(--color-text-muted)';
            }
            if (calloutEl) {
                calloutEl.className = cfg.calloutClass;
                calloutEl.textContent = cfg.impact;
            }
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.className = cfg.btn;
                submitBtn.textContent = 'Confirm & Submit';
            }

            if (typeof window.openAppModal === 'function') {
                window.openAppModal(modal, openBtn);
            } else {
                modal.classList.add('open');
                modal.setAttribute('aria-hidden', 'false');
            }
        });
    }

    if (submitBtn && form) {
        submitBtn.addEventListener('click', function() {
            if (submitBtn.disabled) return;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting…';
            form.submit();
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
