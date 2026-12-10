<?php
/**
 * evaluator/evaluation_view.php
 * -----------------------------------------------------------------
 * Technical Evaluator Editorial Examination Docket (§4.4 & v4.6):
 *  - Header summary card with 1-click Copy Code & semantic <dl> facts
 *  - 2-column split layout: Examination Sheet | Sticky Scroll-Spy Rail
 *  - Preserves high-contrast bordered .disclosure-table (§4.4)
 *    + humanized 66ch sustained-reading blocks for technical claims
 *  - In-browser Gmail-style PDF preview modal via includes/view_document.php
 *  - Two-step workflow (matching admin/application_view.php): after
 *    reading sections 01–03 up to the PDFs, Section 04 displays
 *    "Ready to Evaluate" -> evaluator/evaluate_application.php?id=...
 *  - Once evaluated (status !== 'under_review'), button is removed and
 *    the entire docket displays in read-only mode.
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ipophl_forms.php';
require_role(['Technical Evaluator']);

$pageTitle   = 'Examination Docket';
$currentPage = 'evaluations';

$applicationId = (int) ($_GET['id'] ?? 0);
$uid = (int) $_SESSION['user_id'];

// Evaluations are submitted on the dedicated evaluator/evaluate_application.php page (v4.6)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');
    set_flash('info', 'Please submit your formal technical evaluation from the dedicated evaluation page.');
    redirect('evaluator/evaluate_application.php?id=' . $applicationId);
}

// ---- Fetch application (must be assigned to this evaluator) ----
$stmt = mysqli_prepare($conn, "
    SELECT a.*, t.type_name,
           u.first_name, u.middle_initial, u.last_name, u.email, u.contact_number, u.is_verified,
           ap.applicant_type,
           c.college_name, c.college_code, d.department_name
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

$docsStmt = mysqli_prepare($conn, "SELECT * FROM documents WHERE application_id = ? ORDER BY uploaded_at DESC");
mysqli_stmt_bind_param($docsStmt, 'i', $applicationId);
mysqli_stmt_execute($docsStmt);
$documents = mysqli_stmt_get_result($docsStmt);
$docRows = [];
while ($d = mysqli_fetch_assoc($documents)) {
    $docRows[] = $d;
}
mysqli_stmt_close($docsStmt);

$evalStmt = mysqli_prepare($conn, "
    SELECT e.*, u.first_name, u.middle_initial, u.last_name
    FROM evaluations e
    LEFT JOIN users u ON u.user_id = e.evaluator_id
    WHERE e.application_id = ?
    ORDER BY e.evaluated_at DESC
");
mysqli_stmt_bind_param($evalStmt, 'i', $applicationId);
mysqli_stmt_execute($evalStmt);
$pastEvalRes = mysqli_stmt_get_result($evalStmt);
$pastEvalRows = [];
while ($pr = mysqli_fetch_assoc($pastEvalRes)) {
    $pastEvalRows[] = $pr;
}
mysqli_stmt_close($evalStmt);

$canEvaluate        = ($application['status'] === 'under_review');
$code               = $application['tracking_code'];
$inventorFormatted  = format_user_row_name($application);
$coAuthors          = parse_co_authors($application['co_authors'] ?? '');
$disclosureSections = parse_disclosure_sections($application['description'] ?? '');
$academicUnit       = ($application['college_name'] ?: '—') . (!empty($application['department_name']) ? ' · ' . $application['department_name'] : '');
$categoryLabel      = get_application_category_label($application);

require_once __DIR__ . '/../includes/header.php';
?>

<!-- 1. Editorial Docket Header Sheet -->
<section class="dossier-header-card" aria-label="Examination docket overview">
    <div class="dossier-header-top">
        <div style="min-width:0;flex:1;">
            <div class="dossier-header-meta-row">
                <a href="<?= BASE_URL ?>evaluator/evaluations.php" class="btn btn-outline btn-sm btn-icon no-print" title="Return to Evaluations Queue" aria-label="Back to Evaluations">
                    <i data-lucide="arrow-left" style="width:15px;height:15px;"></i>
                </a>
                <button type="button" class="copy-code-btn" data-copy-text="<?= clean($code) ?>" title="Copy tracking code">
                    <span data-copy-label><?= clean($code) ?></span>
                    <i data-lucide="copy" style="width:12px;height:12px;opacity:0.7;"></i>
                </button>
                <span class="badge <?= status_badge_class($application['status']) ?>"><?= status_label($application['status']) ?></span>
                <span class="badge badge-secondary"><?= clean($categoryLabel) ?></span>
            </div>
            <h1 class="dossier-title"><?= clean($application['title']) ?></h1>
            <p class="dossier-subtitle">
                Technical examination docket &middot; Filed <?= format_date($application['submitted_at'], 'F d, Y · h:i A') ?>
            </p>
        </div>

        <div class="dossier-header-actions no-print">
            <button type="button" onclick="window.print()" class="btn btn-outline btn-sm">
                <i data-lucide="printer" aria-hidden="true" style="width:14px;height:14px;"></i> Print Docket
            </button>
            <a href="<?= BASE_URL ?>evaluator/evaluations.php" class="btn btn-outline btn-sm">
                <i data-lucide="list" aria-hidden="true" style="width:14px;height:14px;"></i> Queue
            </a>
        </div>
    </div>

    <dl class="dossier-facts-strip">
        <div class="dossier-fact-item">
            <dt>Primary Inventor</dt>
            <dd class="mono"><?= clean($inventorFormatted) ?></dd>
        </div>
        <div class="dossier-fact-item">
            <dt>Discipline / Category</dt>
            <dd><?= clean($categoryLabel) ?></dd>
        </div>
        <div class="dossier-fact-item">
            <dt>Academic Unit</dt>
            <dd><?= clean($application['department_name'] ?: ($application['college_code'] ?: '—')) ?></dd>
        </div>
        <div class="dossier-fact-item">
            <dt>PDF Attachments</dt>
            <dd class="tabular"><?= count($docRows) ?> <?= count($docRows) === 1 ? 'document' : 'documents' ?></dd>
        </div>
    </dl>
</section>

<!-- Mobile / Tablet Jump Bar -->
<nav class="dossier-mobile-toc no-print" data-dossier-toc aria-label="Docket sections">
    <a href="#sec-disclosure">01 Disclosure</a>
    <a href="#sec-narrative">02 Narrative</a>
    <a href="#sec-documents">03 PDFs (<?= count($docRows) ?>)</a>
    <a href="#sec-evaluate">04 <?= $canEvaluate ? 'Ready to Evaluate' : 'Status' ?></a>
    <a href="#sec-findings">05 Findings (<?= count($pastEvalRows) ?>)</a>
</nav>

<!-- 2. Two-Column Split Layout -->
<div class="dossier-layout">
    <div class="dossier-main">
        <?php if (!$canEvaluate): ?>
        <div class="dossier-notice <?= $application['status'] === 'rejected' ? '' : 'is-approved' ?>" role="status">
            <i data-lucide="lock" aria-hidden="true" style="width:20px;height:20px;color:<?= $application['status'] === 'rejected' ? 'var(--color-danger)' : 'var(--color-primary-600)' ?>;flex-shrink:0;margin-top:2px;"></i>
            <div>
                <strong style="display:block;color:var(--color-text);margin-bottom:2px;">Evaluation Stage Concluded &mdash; Read-Only Mode</strong>
                <span style="color:var(--color-text-muted);">
                    This docket is currently <strong><?= status_label($application['status']) ?></strong>. Evaluation controls are locked unless returned to <em>Under Technical Review</em> by Staff / Administrator.
                </span>
            </div>
        </div>
        <?php endif; ?>

        <!-- SECTION 01: HIGH-CONTRAST TABULAR DISCLOSURE MATRIX (§4.4) -->
        <section id="sec-disclosure" class="dossier-sheet">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">01</span>
                    <div>
                        <h2 class="dossier-section-title">Official Tabular Disclosure Record</h2>
                        <p class="dossier-section-desc">Standardized high-contrast applicant and bibliographic fields</p>
                    </div>
                </div>
                <span class="badge badge-secondary">RA 8293</span>
            </div>

            <div class="dossier-table-box">
            <div class="disclosure-table-wrap">
                <table class="disclosure-table">
                    <caption>
                        <span style="display:inline-flex;align-items:center;gap:8px;">
                            <i data-lucide="table-2" style="width:14px;height:14px;"></i>
                            IP Submission Disclosure Record &mdash; <?= clean($code) ?>
                        </span>
                    </caption>
                    <tbody>
                        <tr>
                            <th scope="row">Tracking Code</th>
                            <td><strong style="font-family:var(--font-mono);color:var(--color-primary-600);"><?= clean($code) ?></strong></td>
                            <th scope="row">Filing Date</th>
                            <td class="tabular" style="font-family:var(--font-mono);font-size:12.5px;"><?= format_date($application['submitted_at'], 'F d, Y · h:i A') ?></td>
                        </tr>
                        <tr>
                            <th scope="row">Title of Invention</th>
                            <td colspan="3" style="font-weight:700;font-size:15px;line-height:1.4;"><?= clean($application['title']) ?></td>
                        </tr>
                        <tr>
                            <th scope="row">Primary Inventor</th>
                            <td colspan="3">
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                    <strong style="font-family:var(--font-mono);letter-spacing:0.02em;"><?= clean($inventorFormatted) ?></strong>
                                    <span class="badge badge-secondary"><?= clean($application['applicant_type']) ?></span>
                                    <?php if (!empty($application['is_verified'])): ?>
                                        <span class="verified-pill"><i data-lucide="check-circle-2" style="width:11px;height:11px;"></i> Verified</span>
                                    <?php else: ?>
                                        <span class="unverified-pill"><i data-lucide="clock" style="width:11px;height:11px;"></i> Unverified</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">IP Category</th>
                            <td><strong><?= clean($categoryLabel) ?></strong></td>
                            <th scope="row">Contact Email</th>
                            <td>
                                <div><?= clean($application['email']) ?></div>
                                <?php if (!empty($application['contact_number'])): ?>
                                    <div style="font-family:var(--font-mono);font-size:12px;color:var(--color-text-muted);"><?= clean($application['contact_number']) ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Academic Unit</th>
                            <td colspan="3"><?= clean($academicUnit) ?></td>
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
                        <h2 class="dossier-section-title"><?= $ipophlFormData !== null ? 'Official IPOPHL Filing Details' : 'Technical Disclosure Details &amp; Abstract' ?></h2>
                        <p class="dossier-section-desc"><?= $ipophlFormData !== null ? 'Structured enrollment fields mapped to the official IPOPHL filing form' : 'Parsed claims, background, and specifications inside a highlighted reading table' ?></p>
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
                <div class="dossier-table-box" style="padding:26px;text-align:center;">
                    <p style="margin:0;color:var(--color-text-muted);font-size:13.5px;font-style:italic;">No technical disclosure narrative provided.</p>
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

        <!-- SECTION 03: SUBMITTED PDF ATTACHMENTS (Inline Gmail-Style Preview) -->
        <section id="sec-documents" class="dossier-sheet">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">03</span>
                    <div>
                        <h2 class="dossier-section-title">Submitted Documents &amp; Technical PDFs</h2>
                        <p class="dossier-section-desc">Inspect drawings and specifications inline using the modal viewer</p>
                    </div>
                </div>
                <span class="badge badge-secondary tabular"><?= count($docRows) ?> <?= count($docRows) === 1 ? 'file' : 'files' ?></span>
            </div>

            <div class="dossier-table-box">
            <div class="table-wrap">
                <?php if (empty($docRows)): ?>
                    <div class="empty-state" style="padding:32px 20px;text-align:center;">
                        <i data-lucide="folder-open" style="width:32px;height:32px;color:var(--color-text-subtle);margin-bottom:8px;"></i>
                        <div style="font-weight:600;font-size:14px;color:var(--color-text);">No documents attached</div>
                        <div style="font-size:12.5px;color:var(--color-text-muted);">The applicant has not uploaded any PDF attachments for this filing yet.</div>
                    </div>
                <?php else: ?>
                <table class="data-table" aria-label="Submitted documents and technical PDFs">
                    <thead>
                        <tr>
                            <th scope="col">Document Name</th>
                            <th scope="col" style="width:115px;">Format</th>
                            <th scope="col" style="width:85px;">Size</th>
                            <th scope="col" style="width:60px;">Ver</th>
                            <th scope="col" style="width:120px;">Uploaded</th>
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
                                <button type="button" class="doc-preview-link" data-doc-preview data-doc-group="eval_docs" data-doc-url="<?= clean($viewUrl) ?>" data-doc-download="<?= clean($dlUrl) ?>" data-doc-type="<?= clean($previewType) ?>" data-doc-name="<?= clean($displayName) ?>">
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
                            <td class="tabular" style="font-family:var(--font-mono);font-size:12px;">v<?= (int) $doc['version'] ?></td>
                            <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);"><?= format_date($doc['uploaded_at'], 'M d, Y') ?></td>
                            <td style="text-align:right;" class="no-print">
                                <div style="display:inline-flex;gap:6px;">
                                    <button type="button" class="btn btn-primary btn-sm" data-doc-preview data-doc-group="eval_docs" data-doc-url="<?= clean($viewUrl) ?>" data-doc-download="<?= clean($dlUrl) ?>" data-doc-type="<?= clean($previewType) ?>" data-doc-name="<?= clean($displayName) ?>" title="Read inline without downloading">
                                        <i data-lucide="eye" style="width:13px;height:13px;"></i> Preview
                                    </button>
                                    <a class="btn btn-outline btn-sm" href="<?= clean($dlUrl) ?>" download title="Download File" aria-label="Download <?= clean($doc['file_name']) ?>">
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

        <!-- SECTION 04 (AFTER PDFs): READY TO EVALUATE CTA OR READ-ONLY LOCKED SUMMARY -->
        <section id="sec-evaluate" class="dossier-sheet <?= $canEvaluate ? 'is-action' : '' ?> no-print">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">04</span>
                    <div>
                        <h2 class="dossier-section-title"><?= $canEvaluate ? 'Technical Examination &amp; Ready to Evaluate' : 'Technical Evaluation Status' ?></h2>
                        <p class="dossier-section-desc">
                            <?= $canEvaluate
                                ? 'Finished reading the disclosure and PDFs? Proceed to the evaluation page to record your formal recommendation.'
                                : 'Evaluation record locked in read-only mode.' ?>
                        </p>
                    </div>
                </div>
                <?php if (!$canEvaluate): ?>
                    <span class="verified-pill"><i data-lucide="lock" aria-hidden="true" style="width:11px;height:11px;"></i> Read-Only</span>
                <?php endif; ?>
            </div>

            <?php if ($canEvaluate): ?>
                <div class="filing-cta-band">
                    <div style="max-width:480px;">
                        <strong style="display:block;font-size:14.5px;color:var(--color-text);margin-bottom:3px;">
                            Completed reviewing all disclosures &amp; PDF attachments?
                        </strong>
                        <span style="font-size:12.5px;color:var(--color-text-muted);line-height:1.5;display:block;">
                            Proceed to submit your formal recommendation (<em>Recommend Approval</em>, <em>Return for Revision</em>, or <em>Disqualify / Reject</em>), examination notes, and RA 8293 legal citations. Submitting notifies the <strong>applicant</strong> and <strong>Staff / Administrator</strong> and locks this docket as read-only.
                        </span>
                    </div>
                    <a href="<?= BASE_URL ?>evaluator/evaluate_application.php?id=<?= $applicationId ?>" class="btn btn-primary" id="readyToEvaluateBtn" style="height:42px;padding:0 20px;white-space:nowrap;">
                        <i data-lucide="clipboard-check" aria-hidden="true" style="width:16px;height:16px;"></i>
                        Ready to Evaluate
                        <i data-lucide="arrow-right" aria-hidden="true" style="width:15px;height:15px;"></i>
                    </a>
                </div>
            <?php else:
                $latestEval = $pastEvalRows[0] ?? null;
                $latestLabel = $latestEval ? match ($latestEval['decision']) {
                    'approved' => 'Recommending Approval',
                    'returned' => 'Return for Revision',
                    'rejected' => 'Disqualify / Reject',
                    default    => ucfirst((string) $latestEval['decision']),
                } : '—';
                $latestBadge = $latestEval ? match ($latestEval['decision']) {
                    'approved' => 'badge-success',
                    'returned' => 'badge-orange',
                    'rejected' => 'badge-danger',
                    default    => 'badge-secondary',
                } : 'badge-secondary';
            ?>
                <div class="dossier-summary-box">
                    <dl class="dossier-summary-list">
                        <div class="dossier-summary-row">
                            <dt>Current Workflow Status</dt>
                            <dd><span class="badge <?= status_badge_class($application['status']) ?>"><?= status_label($application['status']) ?></span></dd>
                        </div>
                        <?php if ($latestEval): ?>
                        <div class="dossier-summary-row">
                            <dt>Latest Recommendation</dt>
                            <dd>
                                <span class="badge <?= $latestBadge ?>"><?= clean($latestLabel) ?></span>
                                <span class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);margin-left:8px;"><?= format_date($latestEval['evaluated_at'], 'M d, Y · h:i A') ?></span>
                            </dd>
                        </div>
                        <?php endif; ?>
                        <div class="dossier-summary-row">
                            <dt>Record Access Mode</dt>
                            <dd style="font-size:13px;color:var(--color-text-muted);">
                                Locked read-only &middot; Evaluation editing is disabled unless returned to <em>Under Technical Review</em> by Staff / Administrator. See full notes in <a href="#sec-findings" style="font-weight:600;color:var(--color-primary-600);">Recorded Technical Findings</a> below.
                            </dd>
                        </div>
                    </dl>
                </div>
            <?php endif; ?>
        </section>

        <!-- SECTION 05: RECORDED TECHNICAL FINDINGS -->
        <section id="sec-findings" class="dossier-sheet">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">05</span>
                    <div>
                        <h2 class="dossier-section-title">Recorded Technical Findings</h2>
                        <p class="dossier-section-desc">Prior examination reports and legal citations logged on this docket</p>
                    </div>
                </div>
                <span class="badge badge-secondary tabular"><?= count($pastEvalRows) ?> <?= count($pastEvalRows) === 1 ? 'record' : 'records' ?></span>
            </div>

            <?php if (empty($pastEvalRows)): ?>
                <p style="color:var(--color-text-muted);font-size:13.5px;margin:0;">No technical evaluation records logged for this application yet.</p>
            <?php else: ?>
                <div style="display:flex;flex-direction:column;gap:14px;">
                    <?php foreach ($pastEvalRows as $e):
                        $decLabel = match ($e['decision']) {
                            'approved' => 'Recommending Approval',
                            'returned' => 'Return for Revision',
                            'rejected' => 'Disqualify / Reject',
                            default    => ucfirst($e['decision']),
                        };
                        $decBadge = match ($e['decision']) {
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
                                <span style="font-size:12.5px;font-weight:700;font-family:var(--font-mono);color:var(--color-text);"><?= clean(format_user_row_name($e)) ?></span>
                            </div>
                            <time class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);"><?= format_date($e['evaluated_at'], 'M d, Y · h:i A') ?></time>
                        </div>
                        <div class="dossier-finding-body">
                            <p class="dossier-prose-body"><?= clean($e['comments']) ?></p>
                            <?php if (!empty($e['legal_references'])): ?>
                            <div class="dossier-citation-box">
                                <div class="dossier-citation-head">
                                    <i data-lucide="book-open" style="width:12px;height:12px;"></i>
                                    Cited Legal References &amp; Prior Art
                                </div>
                                <div class="dossier-citation-body"><?= clean($e['legal_references']) ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <!-- Sticky Right Rail -->
    <aside class="dossier-rail no-print" aria-label="Docket navigation and metadata">
        <div class="dossier-rail-card toc-card">
            <h3 class="dossier-rail-title">On This Docket</h3>
            <ul class="dossier-toc" data-dossier-toc>
                <li><a href="#sec-disclosure"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">01</span>Disclosure Table</span></a></li>
                <li><a href="#sec-narrative"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">02</span>Technical Narrative</span><span class="dossier-toc-count"><?= count($disclosureSections) ?></span></a></li>
                <li><a href="#sec-documents"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">03</span>PDF Attachments</span><span class="dossier-toc-count"><?= count($docRows) ?></span></a></li>
                <li><a href="#sec-evaluate"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">04</span><?= $canEvaluate ? 'Ready to Evaluate' : 'Evaluation (Locked)' ?></span></a></li>
                <li><a href="#sec-findings"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">05</span>Past Findings</span><span class="dossier-toc-count"><?= count($pastEvalRows) ?></span></a></li>
            </ul>
        </div>

        <div class="dossier-rail-card">
            <h3 class="dossier-rail-title">Docket Summary</h3>
            <dl class="dossier-dl-compact">
                <div>
                    <dt>Tracking Code</dt>
                    <dd style="font-family:var(--font-mono);"><?= clean($code) ?></dd>
                </div>
                <div>
                    <dt>Status</dt>
                    <dd><span class="badge <?= status_badge_class($application['status']) ?>" style="margin-top:2px;"><?= status_label($application['status']) ?></span></dd>
                </div>
                <div>
                    <dt>Category</dt>
                    <dd><?= clean($categoryLabel) ?></dd>
                </div>
                <div>
                    <dt>Applicant Verification</dt>
                    <dd><?= !empty($application['is_verified']) ? 'Verified account' : 'Pending verification' ?></dd>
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
