<?php
/**
 * applicant/application_view.php
 * -----------------------------------------------------------------
 * Applicant Editorial Application Dossier (v3.1):
 *  - Ownership-verified tracking view for one IP application
 *  - Header summary sheet with 1-click Copy Code, semantic <dl> facts,
 *    Print Dossier, and Certificate of Approval link when approved
 *  - Clean horizontal 4-stage processing pipeline stepper
 *  - 2-column split layout: Main Reading Sheet | Sticky Scroll-Spy Rail
 *  - Parsed, humanized 66ch technical disclosure narrative blocks
 *  - Supports revision editing, document deletion/upload (strict PDF),
 *    and resubmission when status = 'returned'
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rate_limiter.php';
require_once __DIR__ . '/../includes/email_notifications.php';
require_once __DIR__ . '/../includes/ipophl_forms.php';
require_role(['Applicant']);

$pageTitle   = 'Application Dossier';
$currentPage = 'my_applications';

$applicationId = (int) ($_GET['id'] ?? 0);

$stmt = mysqli_prepare($conn, "SELECT applicant_id FROM applicants WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$applicantId = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['applicant_id'] ?? 0);
mysqli_stmt_close($stmt);

// ---- Handle POST mutations (ownership re-verified) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');

    // Single combined ownership + status lookup (avoids duplicate SELECT per action)
    $own = mysqli_prepare($conn, "SELECT application_id, status, tracking_code FROM applications WHERE application_id = ? AND applicant_id = ? LIMIT 1");
    mysqli_stmt_bind_param($own, 'ii', $applicationId, $applicantId);
    mysqli_stmt_execute($own);
    $ownedRow = mysqli_fetch_assoc(mysqli_stmt_get_result($own));
    mysqli_stmt_close($own);

    if (!$ownedRow) {
        set_flash('error', 'You do not have access to that application.');
        redirect('applicant/my_applications.php');
    }

    $currentStatus = (string) ($ownedRow['status'] ?? '');
    $actorUid      = (int) $_SESSION['user_id'];
    $postAction    = $_POST['action'] ?? 'upload';

    if ($postAction === 'edit_details') {
        if ($currentStatus !== 'returned') {
            set_flash('error', 'This application can only be edited while it is "Needs Revision".');
            redirect('applicant/application_view.php?id=' . $applicationId);
        }

        $newTitle = sanitize_input($_POST['title'] ?? '');
        $newDescription = sanitize_input($_POST['description'] ?? '');

        if ($newTitle === '' || mb_strlen($newTitle) < 5) {
            set_flash('error', 'Title must be at least 5 characters long.');
            redirect('applicant/application_view.php?id=' . $applicationId);
        }
        if (mb_strlen($newTitle) > 255) {
            set_flash('error', 'Title is too long (max 255 characters).');
            redirect('applicant/application_view.php?id=' . $applicationId);
        }

        $upd = mysqli_prepare($conn, "UPDATE applications SET title = ?, description = ? WHERE application_id = ? AND applicant_id = ? AND status = 'returned'");
        mysqli_stmt_bind_param($upd, 'ssii', $newTitle, $newDescription, $applicationId, $applicantId);
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);

        log_audit($conn, $actorUid, 'edit_application', "Applicant edited application #{$applicationId} while revising");
        set_flash('success', 'Application details updated. You can now upload/replace PDF documents and resubmit when ready.');
        redirect('applicant/application_view.php?id=' . $applicationId);
    }

    if ($postAction === 'delete_document') {
        if ($currentStatus !== 'returned') {
            set_flash('error', 'Documents can only be removed while the application is "Needs Revision".');
            redirect('applicant/application_view.php?id=' . $applicationId);
        }

        $docId = (int) ($_POST['document_id'] ?? 0);
        $docStmt = mysqli_prepare($conn, "SELECT file_path FROM documents WHERE document_id = ? AND application_id = ? LIMIT 1");
        mysqli_stmt_bind_param($docStmt, 'ii', $docId, $applicationId);
        mysqli_stmt_execute($docStmt);
        $doc = mysqli_fetch_assoc(mysqli_stmt_get_result($docStmt));
        mysqli_stmt_close($docStmt);

        if ($doc) {
            $del = mysqli_prepare($conn, "DELETE FROM documents WHERE document_id = ? AND application_id = ? LIMIT 1");
            mysqli_stmt_bind_param($del, 'ii', $docId, $applicationId);
            mysqli_stmt_execute($del);
            $deleted = mysqli_stmt_affected_rows($del);
            mysqli_stmt_close($del);

            if ($deleted === 1) {
                safe_unlink_in_uploads($doc['file_path'] ?? '', 'documents');
                log_audit($conn, $actorUid, 'delete_document', "Applicant removed document #{$docId} from application #{$applicationId} while revising");
                set_flash('success', 'Document removed.');
            }
        }
        redirect('applicant/application_view.php?id=' . $applicationId);
    }

    if ($postAction === 'resubmit') {
        if ($currentStatus !== 'returned') {
            set_flash('error', 'Only applications marked "Needs Revision" can be resubmitted.');
            redirect('applicant/application_view.php?id=' . $applicationId);
        }

        $resubmitRemark = 'Resubmitted by applicant after revision.';
        $historyId = 0;
        mysqli_begin_transaction($conn);
        try {
            // Atomic conditional guard prevents duplicate resubmissions on double-click
            $upd = mysqli_prepare($conn, "UPDATE applications SET status = 'pending' WHERE application_id = ? AND applicant_id = ? AND status = 'returned'");
            mysqli_stmt_bind_param($upd, 'ii', $applicationId, $applicantId);
            mysqli_stmt_execute($upd);
            $affected = mysqli_stmt_affected_rows($upd);
            mysqli_stmt_close($upd);

            if ($affected !== 1) {
                mysqli_rollback($conn);
                set_flash('info', 'This application has already been resubmitted.');
                redirect('applicant/application_view.php?id=' . $applicationId);
            }

            $historyId = record_status_history($conn, $applicationId, 'returned', 'pending', $resubmitRemark, $actorUid);
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            error_log('Resubmission failed: ' . $e->getMessage());
            set_flash('error', 'Failed to resubmit application. Please try again.');
            redirect('applicant/application_view.php?id=' . $applicationId);
        }

        $tCode = (string) ($ownedRow['tracking_code'] ?? ('#' . $applicationId));
        notify_role(
            $conn,
            ROLE_ADMIN,
            "Application Resubmitted ({$tCode})",
            "An applicant resubmitted revised application {$tCode} for re-verification.",
            'admin/application_view.php?id=' . $applicationId
        );
        log_audit($conn, $actorUid, 'resubmit_application', "Application #{$applicationId} ({$tCode}) resubmitted after revision (returned -> pending)");
        set_flash('success', 'Your application has been resubmitted for review.');

        redirect_and_run('applicant/application_view.php?id=' . $applicationId, static function () use ($conn, $applicationId, $resubmitRemark, $actorUid, $historyId): void {
            dispatch_application_status_changed_emails($conn, $applicationId, 'returned', 'pending', $resubmitRemark, $actorUid, $historyId);
        });
    }

    if ($postAction === 'upload' && !empty($_FILES['documents']['name'][0])) {
        if (in_array($currentStatus, ['approved', 'rejected'], true)) {
            set_flash('error', 'Documents cannot be uploaded to a finalized application.');
            redirect('applicant/application_view.php?id=' . $applicationId);
        }

        // Sliding-window rate limit on revision document uploads
        $upBucket = 'uid:' . $actorUid;
        $upCheck  = rl_check($conn, 'doc_upload', $upBucket, env_int('UPLOAD_MAX_PER_10M', 20, 5, 100), 600);
        if (!$upCheck['allowed']) {
            set_flash('error', 'Too many document uploads. Please wait ' . rl_format_wait($upCheck['retry_after']) . ' before uploading again.');
            redirect('applicant/application_view.php?id=' . $applicationId);
        }

        $uploadConfig = get_upload_config($conn);
        $validBatch = [];
        $uploadErrs = [];
        $fileCount  = 0;
        foreach ($_FILES['documents']['name'] as $i => $name) {
            if ($_FILES['documents']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
            $fileCount++;
            if ($fileCount > 10) {
                $uploadErrs[] = 'At most 10 documents may be uploaded at once.';
                break;
            }
            $file = [
                'name'     => $name,
                'type'     => $_FILES['documents']['type'][$i],
                'tmp_name' => $_FILES['documents']['tmp_name'][$i],
                'error'    => $_FILES['documents']['error'][$i],
                'size'     => $_FILES['documents']['size'][$i],
            ];
            $check = validate_upload($file, $uploadConfig['allowed_types'], $uploadConfig['max_mb']);
            if ($check['ok']) {
                $validBatch[] = ['file' => $file, 'ext' => $check['ext']];
            } else {
                $uploadErrs[] = $file['name'] . ': ' . $check['error'];
            }
        }

        if (!empty($validBatch)) {
            rl_record($conn, 'doc_upload', $upBucket);
            $storedDiskPaths = [];
            mysqli_begin_transaction($conn);
            try {
                // Pre-fetch existing max version per filename in 1 query
                $verMap = [];
                $vStmt = mysqli_prepare($conn, "SELECT file_name, MAX(version) AS max_v FROM documents WHERE application_id = ? GROUP BY file_name");
                mysqli_stmt_bind_param($vStmt, 'i', $applicationId);
                mysqli_stmt_execute($vStmt);
                $vRes = mysqli_stmt_get_result($vStmt);
                while ($vr = mysqli_fetch_assoc($vRes)) {
                    $verMap[$vr['file_name']] = (int) $vr['max_v'];
                }
                mysqli_stmt_close($vStmt);

                $docIns = mysqli_prepare($conn, "INSERT INTO documents (application_id, uploaded_by, file_name, stored_name, file_path, file_type, file_size, version) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $convertedDocxCount = 0;
                try {
                    foreach ($validBatch as $item) {
                        $stored = store_document_as_pdf($item['file'], $item['ext'], 'documents');
                        if (empty($stored['ok'])) {
                            throw new RuntimeException($stored['error'] ?: ('Could not save ' . $item['file']['name']));
                        }
                        $storedDiskPaths[] = __DIR__ . '/../' . $stored['file_path'];
                        $fn  = (string) $stored['file_name'];
                        $ft  = (string) $stored['file_type'];
                        $fsz = (int) $stored['file_size'];
                        if (!empty($stored['converted_from_docx'])) {
                            $convertedDocxCount++;
                        }
                        $verMap[$fn] = ($verMap[$fn] ?? 0) + 1;
                        $ver = $verMap[$fn];
                        mysqli_stmt_bind_param($docIns, 'iissssii', $applicationId, $actorUid, $fn, $stored['stored_name'], $stored['file_path'], $ft, $fsz, $ver);
                        mysqli_stmt_execute($docIns);
                    }
                } finally {
                    mysqli_stmt_close($docIns);
                }

                mysqli_commit($conn);
                $cnt = count($validBatch);
                $auditConvNote = $convertedDocxCount > 0 ? " ({$convertedDocxCount} Word .docx auto-converted to PDF)" : '';
                log_audit($conn, $actorUid, 'upload_document', "Applicant uploaded {$cnt} document(s) to application #{$applicationId}{$auditConvNote}");
                $convNote = $convertedDocxCount > 0
                    ? (' ' . ($convertedDocxCount === 1 ? 'Word (.docx) file was automatically converted to PDF for Admin & Evaluator review.' : "{$convertedDocxCount} Word (.docx) files were automatically converted to PDF for Admin & Evaluator review."))
                    : '';
                if (!empty($uploadErrs)) {
                    set_flash('warning', "{$cnt} PDF document(s) uploaded.{$convNote} Skipped: " . implode(' ', $uploadErrs));
                } else {
                    set_flash('success', ($cnt === 1 ? 'Document uploaded successfully.' : "{$cnt} documents uploaded successfully.") . $convNote);
                }
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                foreach ($storedDiskPaths as $orphan) {
                    if (is_file($orphan)) { @unlink($orphan); }
                }
                error_log('[ZPPSU-IPO] Document upload failed: ' . $e->getMessage());
                set_flash('error', 'Failed to save uploaded document(s). Please try again.');
            }
        } elseif (!empty($uploadErrs)) {
            set_flash('error', implode(' ', $uploadErrs));
        }
    }
    redirect('applicant/application_view.php?id=' . $applicationId);
}

// ---- Fetch application, verifying ownership ----
$stmt = mysqli_prepare($conn, "
    SELECT a.*, t.type_name, c.college_code, c.college_name, d.department_name
    FROM applications a
    JOIN application_types t ON t.type_id = a.type_id
    LEFT JOIN colleges c ON c.college_id = a.college_id
    LEFT JOIN departments d ON d.department_id = a.department_id
    WHERE a.application_id = ? AND a.applicant_id = ?
");
mysqli_stmt_bind_param($stmt, 'ii', $applicationId, $applicantId);
mysqli_stmt_execute($stmt);
$application = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$application) {
    set_flash('error', 'Application not found or you do not have access to it.');
    redirect('applicant/my_applications.php');
}

$docsStmt = mysqli_prepare($conn, "SELECT * FROM documents WHERE application_id = ? ORDER BY uploaded_at DESC");
mysqli_stmt_bind_param($docsStmt, 'i', $applicationId);
mysqli_stmt_execute($docsStmt);
$docRes = mysqli_stmt_get_result($docsStmt);
$docRows = [];
while ($d = mysqli_fetch_assoc($docRes)) $docRows[] = $d;
mysqli_stmt_close($docsStmt);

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

$st                 = $application['status'];
$code               = $application['tracking_code'];
$categoryLabel      = get_application_category_label($application);
$coAuthorsList      = parse_co_authors($application['co_authors'] ?? '');
$disclosureSections = parse_disclosure_sections($application['description'] ?? '');
$ownerName          = format_person_name($_SESSION['last_name'] ?? '', $_SESSION['first_name'] ?? '', $_SESSION['middle_initial'] ?? '');
$academicUnit       = ($application['college_name'] ?: '—') . (!empty($application['department_name']) ? ' · ' . $application['department_name'] : '');

// Pipeline step classes
$step1Class = 'completed';
$step2Class = 'upcoming';
$step3Class = 'upcoming';
$step4Class = 'upcoming';
if ($st === 'pending') {
    $step1Class = 'active';
} elseif ($st === 'returned') {
    $step1Class = 'warning';
} elseif ($st === 'under_review') {
    $step2Class = 'active';
} elseif ($st === 'evaluated') {
    $step2Class = 'completed';
    $step3Class = 'active';
} elseif ($st === 'approved') {
    $step2Class = 'completed';
    $step3Class = 'completed';
    $step4Class = 'success';
} elseif ($st === 'rejected') {
    $step2Class = 'completed';
    $step3Class = 'completed';
    $step4Class = 'danger';
}

require_once __DIR__ . '/../includes/header.php';
?>

<!-- 1. Editorial Dossier Header Sheet -->
<section class="dossier-header-card" aria-label="Application overview">
    <div class="dossier-header-top">
        <div style="min-width:0;flex:1;">
            <div class="dossier-header-meta-row">
                <a href="<?= BASE_URL ?>applicant/my_applications.php" class="btn btn-outline btn-sm btn-icon no-print" title="Back to My Applications" aria-label="Back to My Applications">
                    <i data-lucide="arrow-left" style="width:15px;height:15px;"></i>
                </a>
                <button type="button" class="copy-code-btn" data-copy-text="<?= clean($code) ?>" title="Copy tracking code">
                    <span data-copy-label><?= clean($code) ?></span>
                    <i data-lucide="copy" style="width:12px;height:12px;opacity:0.7;"></i>
                </button>
                <span class="badge <?= status_badge_class($st) ?>"><?= status_label($st) ?></span>
                <?php if ($st === 'approved'): ?>
                    <span class="verified-pill"><i data-lucide="award" style="width:12px;height:12px;"></i> Certified</span>
                <?php endif; ?>
            </div>
            <h1 class="dossier-title"><?= clean($application['title']) ?></h1>
            <p class="dossier-subtitle">
                Personal IP filing dossier &middot; Last updated <?= format_date($application['updated_at'] ?? $application['submitted_at'], 'M d, Y · h:i A') ?>
            </p>
        </div>

        <div class="dossier-header-actions no-print">
            <?php if ($st === 'approved'): ?>
                <a href="<?= BASE_URL ?>applicant/certificate.php?id=<?= (int) $applicationId ?>" class="btn btn-primary btn-sm" target="_blank">
                    <i data-lucide="award" style="width:14px;height:14px;"></i> View Certificate
                </a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>applicant/receipt.php?id=<?= (int) $applicationId ?>" class="btn btn-outline btn-sm" target="_blank">
                <i data-lucide="receipt-text" style="width:14px;height:14px;"></i> Official Receipt
            </a>
            <button type="button" onclick="window.print()" class="btn btn-outline btn-sm">
                <i data-lucide="printer" style="width:14px;height:14px;"></i> Print Dossier
            </button>
            <a href="<?= BASE_URL ?>applicant/my_applications.php" class="btn btn-outline btn-sm">
                <i data-lucide="list" style="width:14px;height:14px;"></i> My Filings
            </a>
        </div>
    </div>

    <dl class="dossier-facts-strip">
        <div class="dossier-fact-item">
            <dt>Primary Author</dt>
            <dd class="mono"><?= clean($ownerName) ?></dd>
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
            <dt>Date Submitted</dt>
            <dd class="mono tabular"><?= format_date($application['submitted_at'], 'M d, Y') ?></dd>
        </div>
    </dl>
</section>

<!-- 2. Clean 4-Stage Processing Pipeline Stepper -->
<section class="pipeline-card" id="sec-pipeline" style="margin-bottom:20px;">
    <div class="pipeline-header">
        <div class="pipeline-title-group">
            <i data-lucide="git-branch" style="width:16px;height:16px;color:var(--color-primary-600);"></i>
            <div>
                <h3>Application Processing Pipeline</h3>
                <div style="font-size:12px;color:var(--color-text-muted);">Live milestone progress from intake to final registration</div>
            </div>
        </div>
        <span class="badge <?= status_badge_class($st) ?>"><?= status_label($st) ?></span>
    </div>

    <div class="pipeline-track">
        <!-- Stage 1 -->
        <div class="pipeline-step <?= $step1Class ?>">
            <div class="pipeline-step-top">
                <div class="pipeline-node">
                    <?php if ($st === 'returned'): ?>
                        <i data-lucide="rotate-ccw" style="width:15px;height:15px;"></i>
                    <?php elseif ($step1Class === 'completed'): ?>
                        <i data-lucide="check" style="width:15px;height:15px;"></i>
                    <?php else: ?>
                        <span>1</span>
                    <?php endif; ?>
                </div>
                <div class="pipeline-connector"></div>
            </div>
            <div class="pipeline-step-body">
                <div class="pipeline-step-title">Intake Screening</div>
                <div class="pipeline-step-desc">
                    <?= $st === 'returned' ? 'Returned for revision — update below & resubmit' : ($st === 'pending' ? 'Awaiting Staff / Administrator PDF check' : 'Initial PDF package screened') ?>
                </div>
            </div>
        </div>

        <!-- Stage 2 -->
        <div class="pipeline-step <?= $step2Class ?>">
            <div class="pipeline-step-top">
                <div class="pipeline-node">
                    <?php if (in_array($step2Class, ['completed', 'success', 'danger'], true)): ?>
                        <i data-lucide="check" style="width:15px;height:15px;"></i>
                    <?php elseif ($step2Class === 'active'): ?>
                        <i data-lucide="flask-conical" style="width:15px;height:15px;"></i>
                    <?php else: ?>
                        <span>2</span>
                    <?php endif; ?>
                </div>
                <div class="pipeline-connector"></div>
            </div>
            <div class="pipeline-step-body">
                <div class="pipeline-step-title">Technical Evaluation</div>
                <div class="pipeline-step-desc">
                    <?= $st === 'under_review' ? 'Examiner reviewing claims and prior art' : ($step2Class === 'upcoming' ? 'Awaiting evaluator assignment' : 'Substantive examination complete') ?>
                </div>
            </div>
        </div>

        <!-- Stage 3 -->
        <div class="pipeline-step <?= $step3Class ?>">
            <div class="pipeline-step-top">
                <div class="pipeline-node">
                    <?php if (in_array($step3Class, ['completed', 'success', 'danger'], true)): ?>
                        <i data-lucide="check" style="width:15px;height:15px;"></i>
                    <?php elseif ($step3Class === 'active'): ?>
                        <i data-lucide="stamp" style="width:15px;height:15px;"></i>
                    <?php else: ?>
                        <span>3</span>
                    <?php endif; ?>
                </div>
                <div class="pipeline-connector"></div>
            </div>
            <div class="pipeline-step-body">
                <div class="pipeline-step-title">Final Sign-Off</div>
                <div class="pipeline-step-desc">
                    <?= $st === 'evaluated' ? 'Recommended for final executive approval' : ($step3Class === 'upcoming' ? 'Awaiting examiner recommendation' : 'Executive review completed') ?>
                </div>
            </div>
        </div>

        <!-- Stage 4 -->
        <div class="pipeline-step <?= $step4Class ?>">
            <div class="pipeline-step-top">
                <div class="pipeline-node">
                    <?php if ($st === 'approved'): ?>
                        <i data-lucide="award" style="width:15px;height:15px;"></i>
                    <?php elseif ($st === 'rejected'): ?>
                        <i data-lucide="x" style="width:15px;height:15px;"></i>
                    <?php else: ?>
                        <span>4</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="pipeline-step-body">
                <div class="pipeline-step-title">Final Determination</div>
                <div class="pipeline-step-desc">
                    <?= $st === 'approved' ? 'Approved &amp; officially registered' : ($st === 'rejected' ? 'Concluded as disqualified / rejected' : 'Official determination pending') ?>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Mobile / Tablet Section Jump Bar -->
<nav class="dossier-mobile-toc no-print" data-dossier-toc aria-label="Dossier sections">
    <a href="#sec-disclosure">01 Summary</a>
    <?php if ($st !== 'returned'): ?>
        <a href="#sec-narrative">02 Disclosure</a>
    <?php endif; ?>
    <a href="#sec-documents">Documents (<?= count($docRows) ?>)</a>
    <a href="#sec-history">Remarks (<?= count($histRows) ?>)</a>
</nav>

<!-- 3. Two-Column Split Layout -->
<div class="dossier-layout">
    <div class="dossier-main">

        <?php if ($st === 'returned'): ?>
        <div class="dossier-notice is-warning" role="alert">
            <i data-lucide="rotate-ccw" style="width:19px;height:19px;color:var(--color-accent-600);flex-shrink:0;margin-top:2px;"></i>
            <div>
                <strong style="display:block;color:var(--color-text);margin-bottom:2px;">Revision Requested by the IPO Office</strong>
                <span style="color:var(--color-text-muted);">
                    Review the examiner's notes in <strong>Remarks &amp; Audit Trail</strong> below, update your title, technical disclosure, or PDF attachments, then click <strong>Resubmit Application for Review</strong>.
                </span>
            </div>
        </div>
        <?php endif; ?>

        <!-- SECTION 01: SUMMARY & REVISION FORM -->
        <section id="sec-disclosure" class="dossier-sheet <?= $st === 'returned' ? 'is-action' : '' ?>">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">01</span>
                    <div>
                        <h2 class="dossier-section-title"><?= $st === 'returned' ? 'Revise Application Details' : 'Filing Summary' ?></h2>
                        <p class="dossier-section-desc"><?= $st === 'returned' ? 'Edit title or disclosure narrative, save, and resubmit for review' : 'Official bibliographic summary for this submission' ?></p>
                    </div>
                </div>
                <span class="tracking-chip"><?= clean($code) ?></span>
            </div>

            <?php if ($st === 'returned'): ?>
                <form method="POST">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" value="edit_details">
                    <div class="form-group">
                        <label for="rev_title" class="form-label">Invention Title <span class="required-mark">*</span></label>
                        <input type="text" id="rev_title" name="title" class="form-control" maxlength="255" value="<?= clean($application['title']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="rev_description" class="form-label">Technical Description &amp; Claims</label>
                        <textarea id="rev_description" name="description" class="form-control" rows="10" style="font-size:14px;line-height:1.68;resize:vertical;"><?= clean($application['description']) ?></textarea>
                    </div>
                    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-top:16px;">
                        <button type="submit" class="btn btn-outline btn-sm" style="height:38px;padding:0 18px;">
                            <i data-lucide="save" style="width:14px;height:14px;"></i> Save Draft Changes
                        </button>
                    </div>
                </form>
                <div style="margin-top:18px;border-top:1px solid var(--color-border-subtle);padding-top:16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
                    <span style="font-size:12.5px;color:var(--color-text-muted);">Finished updating details and PDFs?</span>
                    <form method="POST" style="margin:0;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="action" value="resubmit">
                        <button type="submit" class="btn btn-primary btn-sm" style="height:38px;padding:0 20px;" data-confirm="Resubmit this revised application to IPO Staff / Administrator for re-screening?">
                            <i data-lucide="send" style="width:14px;height:14px;"></i> Resubmit Application for Review
                        </button>
                    </form>
                </div>
            <?php else: ?>
                <div class="dossier-summary-box">
                <dl class="dossier-summary-list">
                    <div class="dossier-summary-row">
                        <dt>Tracking Code</dt>
                        <dd style="font-family:var(--font-mono);font-weight:700;color:var(--color-primary-600);"><?= clean($code) ?></dd>
                    </div>
                    <div class="dossier-summary-row">
                        <dt>Title of Work</dt>
                        <dd style="font-weight:700;"><?= clean($application['title']) ?></dd>
                    </div>
                    <div class="dossier-summary-row">
                        <dt>IP Category</dt>
                        <dd><span class="badge badge-secondary"><?= clean($categoryLabel) ?></span></dd>
                    </div>
                    <div class="dossier-summary-row">
                        <dt>Primary Inventor / Author</dt>
                        <dd style="font-family:var(--font-mono);font-weight:600;"><?= clean($ownerName) ?></dd>
                    </div>
                    <?php if (!empty($coAuthorsList)): ?>
                    <div class="dossier-summary-row">
                        <dt>Co-Authors / Co-Inventors</dt>
                        <dd>
                            <div style="display:flex;flex-wrap:wrap;gap:6px;">
                                <?php foreach ($coAuthorsList as $ca): ?>
                                    <span class="tracking-chip" style="font-size:11.5px;"><?= clean($ca) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </dd>
                    </div>
                    <?php endif; ?>
                    <div class="dossier-summary-row">
                        <dt>Office / Department</dt>
                        <dd><?= clean($academicUnit) ?></dd>
                    </div>
                    <div class="dossier-summary-row">
                        <dt>Date Submitted</dt>
                        <dd class="tabular" style="font-family:var(--font-mono);font-size:13px;"><?= format_date($application['submitted_at'], 'F d, Y · h:i A') ?></dd>
                    </div>
                </dl>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($st !== 'returned'): ?>
        <!-- SECTION 02: TECHNICAL DISCLOSURE / OFFICIAL IPOPHL FILING SHEET -->
        <?php $ipophlFormData = ipophl_decode_form_data($application['form_data'] ?? null); ?>
        <section id="sec-narrative" class="dossier-sheet">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">02</span>
                    <div>
                        <h2 class="dossier-section-title"><?= $ipophlFormData !== null ? 'Official IPOPHL Filing Details' : 'Technical Disclosure Narrative' ?></h2>
                        <p class="dossier-section-desc"><?= $ipophlFormData !== null ? 'Structured copy of your submitted official IPOPHL form fields' : 'Structured copy of your submitted specification and claims' ?></p>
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
                    <p style="margin:0;font-size:13.5px;color:var(--color-text-muted);">No technical description provided.</p>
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
        <?php endif; ?>

        <!-- DOCUMENTS SECTION -->
        <section id="sec-documents" class="dossier-sheet">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num"><?= $st === 'returned' ? '02' : '03' ?></span>
                    <div>
                        <h2 class="dossier-section-title">Supporting PDF Documents</h2>
                        <p class="dossier-section-desc">Click any document to inspect inline or download a copy</p>
                    </div>
                </div>
                <span class="badge badge-secondary tabular"><?= count($docRows) ?> <?= count($docRows) === 1 ? 'file' : 'files' ?></span>
            </div>

            <div class="dossier-table-box">
            <div class="table-wrap">
                <?php if (empty($docRows)): ?>
                    <div class="empty-state" style="padding:32px 20px;text-align:center;">
                        <i data-lucide="file-question" style="width:32px;height:32px;color:var(--color-text-subtle);margin-bottom:8px;"></i>
                        <p style="margin:0;font-size:13px;color:var(--color-text-muted);">No documents uploaded yet.</p>
                    </div>
                <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Document Title</th>
                            <th style="width:110px;">Format</th>
                            <th style="width:65px;">Ver</th>
                            <th style="width:120px;">Uploaded</th>
                            <th style="text-align:right;" class="no-print">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($docRows as $doc):
                            $fExt = strtolower($doc['file_type']);
                            $isPdf = is_pdf_document($fExt);
                            $viewUrl = document_view_url($doc['document_id'], false);
                            $dlUrl   = document_view_url($doc['document_id'], true);
                        ?>
                        <tr>
                            <td>
                                <button type="button" class="doc-preview-link" data-doc-preview data-doc-group="app_docs" data-doc-url="<?= clean($viewUrl) ?>" data-doc-download="<?= clean($dlUrl) ?>" data-doc-type="<?= clean($fExt) ?>" data-doc-name="<?= clean($doc['file_name']) ?>">
                                    <i data-lucide="<?= $isPdf ? 'file-text' : 'file-warning' ?>" style="width:14px;height:14px;flex-shrink:0;"></i>
                                    <span><?= clean($doc['file_name']) ?></span>
                                </button>
                            </td>
                            <td>
                                <?php if ($isPdf): ?>
                                    <span class="badge-pdf">PDF</span>
                                <?php else: ?>
                                    <span class="badge-legacy"><?= strtoupper(clean($fExt)) ?> &middot; Legacy</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-family:var(--font-mono);font-size:12px;color:var(--color-text-muted);">v<?= (int) $doc['version'] ?></td>
                            <td class="tabular" style="font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);"><?= format_date($doc['uploaded_at'], 'M d, Y') ?></td>
                            <td style="text-align:right;" class="no-print">
                                <div style="display:inline-flex;gap:6px;justify-content:flex-end;">
                                    <button type="button" class="btn btn-primary btn-sm" data-doc-preview data-doc-group="app_docs" data-doc-url="<?= clean($viewUrl) ?>" data-doc-download="<?= clean($dlUrl) ?>" data-doc-type="<?= clean($fExt) ?>" data-doc-name="<?= clean($doc['file_name']) ?>" title="Preview Document Inline">
                                        <i data-lucide="eye" style="width:13px;height:13px;"></i> Preview
                                    </button>
                                    <a class="btn btn-outline btn-sm" href="<?= clean($dlUrl) ?>" download title="Download File" aria-label="Download <?= clean($doc['file_name']) ?>">
                                        <i data-lucide="download" style="width:13px;height:13px;"></i>
                                    </a>
                                    <?php if ($st === 'returned'): ?>
                                    <form method="POST" onsubmit="return confirm('Permanently remove this document attachment?');" style="margin:0;display:inline-flex;">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="action" value="delete_document">
                                        <input type="hidden" name="document_id" value="<?= (int) $doc['document_id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Remove Document" aria-label="Remove document">
                                            <i data-lucide="trash-2" style="width:13px;height:13px;"></i>
                                        </button>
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

            <?php if (!in_array($st, ['approved', 'rejected'], true)):
                $appUploadConfig = get_upload_config($conn);
            ?>
            <div class="no-print" style="margin-top:18px;padding:18px 20px;border-radius:12px;background:var(--color-surface-subtle);border:1px solid var(--color-border-subtle);">
                <form method="POST" enctype="multipart/form-data">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" value="upload">
                    <div class="form-group" style="margin-bottom:12px;">
                        <div class="form-label-row">
                            <label for="extra_docs" class="form-label" style="font-weight:600;">Upload Additional Document (PDF or Word .docx)</label>
                            <span class="optional-badge">Max <?= (int) $appUploadConfig['max_mb'] ?>MB</span>
                        </div>
                        <input type="file" id="extra_docs" name="documents[]" class="form-control" multiple accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" data-pdf-only style="padding-top:8px;">
                        <div class="form-hint" style="margin-top:6px;">
                            <i data-lucide="shield-check"></i>
                            <span>Accepted formats: <strong>PDF (.pdf) or Word (.docx)</strong>. Word <code>.docx</code> files are automatically converted to PDF for Admin &amp; Evaluator review.</span>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm" style="height:36px;padding:0 16px;">
                        <i data-lucide="upload" style="width:14px;height:14px;"></i> Upload Files
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </section>

        <!-- REMARKS & AUDIT TRAIL TIMELINE -->
        <section id="sec-history" class="dossier-sheet">
            <div class="dossier-section-head">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num"><?= $st === 'returned' ? '03' : '04' ?></span>
                    <div>
                        <h2 class="dossier-section-title">Remarks &amp; Audit Trail</h2>
                        <p class="dossier-section-desc">Official IPO office updates, examiner feedback, and stage history</p>
                    </div>
                </div>
                <span class="badge badge-secondary tabular"><?= count($histRows) ?> <?= count($histRows) === 1 ? 'log' : 'logs' ?></span>
            </div>

            <?php if (empty($histRows)): ?>
                <p style="color:var(--color-text-muted);font-size:13.5px;margin:0;">No official remarks or stage transitions logged yet.</p>
            <?php else: ?>
                <ol class="dossier-timeline">
                    <?php foreach ($histRows as $h):
                        $author = format_user_row_name($h);
                        if ($author === '—') $author = 'IPO OFFICE';
                    ?>
                    <li class="dossier-timeline-item" data-status="<?= clean($h['status']) ?>">
                        <span class="dossier-timeline-dot" aria-hidden="true"></span>
                        <div class="dossier-timeline-head">
                            <div class="dossier-timeline-who">
                                <?php if (!empty($h['previous_status']) && $h['previous_status'] !== $h['status']): ?>
                                    <span style="font-size:11.5px;color:var(--color-text-muted);"><?= status_label($h['previous_status']) ?> &rarr;</span>
                                <?php endif; ?>
                                <span class="badge <?= status_badge_class($h['status']) ?>"><?= status_label($h['status']) ?></span>
                                <span>
                                    by <strong style="font-family:var(--font-mono);color:var(--color-text);font-size:12px;"><?= clean($author) ?></strong>
                                    <?= !empty($h['role_name']) ? ' &middot; ' . clean($h['role_name']) : '' ?>
                                </span>
                            </div>
                            <time class="dossier-timeline-time tabular"><?= format_date($h['changed_at'], 'M d, Y · h:i A') ?></time>
                        </div>
                        <?php if (!empty($h['remarks'])): ?>
                            <div class="dossier-timeline-body"><?= clean($h['remarks']) ?></div>
                        <?php else: ?>
                            <div style="font-size:12.5px;color:var(--color-text-subtle);font-style:italic;">Status updated to <?= status_label($h['status']) ?>.</div>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
    </div>

    <!-- Sticky Right Rail -->
    <aside class="dossier-rail no-print" aria-label="Dossier navigation and metadata">
        <div class="dossier-rail-card toc-card">
            <h3 class="dossier-rail-title">On This Dossier</h3>
            <ul class="dossier-toc" data-dossier-toc>
                <li><a href="#sec-disclosure"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">01</span><?= $st === 'returned' ? 'Revise Details' : 'Filing Summary' ?></span></a></li>
                <?php if ($st !== 'returned'): ?>
                <li><a href="#sec-narrative"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num">02</span>Disclosure Narrative</span><span class="dossier-toc-count"><?= count($disclosureSections) ?></span></a></li>
                <?php endif; ?>
                <li><a href="#sec-documents"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num"><?= $st === 'returned' ? '02' : '03' ?></span>PDF Documents</span><span class="dossier-toc-count"><?= count($docRows) ?></span></a></li>
                <li><a href="#sec-history"><span style="display:inline-flex;align-items:center;gap:6px;"><span class="dossier-toc-num"><?= $st === 'returned' ? '03' : '04' ?></span>Remarks &amp; Trail</span><span class="dossier-toc-count"><?= count($histRows) ?></span></a></li>
            </ul>
        </div>

        <div class="dossier-rail-card">
            <h3 class="dossier-rail-title">Filing Facts</h3>
            <dl class="dossier-dl-compact">
                <div>
                    <dt>Tracking Code</dt>
                    <dd style="font-family:var(--font-mono);"><?= clean($code) ?></dd>
                </div>
                <div>
                    <dt>Current Status</dt>
                    <dd><span class="badge <?= status_badge_class($st) ?>" style="margin-top:2px;"><?= status_label($st) ?></span></dd>
                </div>
                <div>
                    <dt>IP Category</dt>
                    <dd><?= clean($categoryLabel) ?></dd>
                </div>
                <div>
                    <dt>Documents Attached</dt>
                    <dd class="tabular"><?= count($docRows) ?> PDF / file<?= count($docRows) === 1 ? '' : 's' ?></dd>
                </div>
                <div>
                    <dt>Submitted</dt>
                    <dd class="tabular" style="font-family:var(--font-mono);font-size:12px;"><?= format_date($application['submitted_at'], 'M d, Y') ?></dd>
                </div>
            </dl>
            <?php if ($st === 'approved'): ?>
            <a href="<?= BASE_URL ?>applicant/certificate.php?id=<?= (int) $applicationId ?>" class="btn btn-primary btn-sm" target="_blank" style="width:100%;margin-top:14px;justify-content:center;">
                <i data-lucide="award" style="width:14px;height:14px;"></i> Printable Certificate
            </a>
            <?php endif; ?>
        </div>
    </aside>
</div>

<!-- Official Applicant Filing Receipt (print-only) -->
<section id="applicationReceipt" class="ipo-filing-receipt" aria-label="Official application filing receipt">
    <div class="ipo-receipt-head">
        <img src="<?= BASE_URL ?>assets/images/zppsu_ipo_logo.png" alt="ZPPSU IPO seal" width="72" height="72">
        <div>
            <p>ZAMBOANGA PENINSULA POLYTECHNIC STATE UNIVERSITY</p>
            <h2>Intellectual Property Office</h2>
            <span>OFFICIAL APPLICATION FILING RECEIPT</span>
        </div>
    </div>

    <div class="ipo-receipt-code-row">
        <div>
            <span>Application Tracking Code</span>
            <strong><?= clean($code) ?></strong>
        </div>
        <div>
            <span>Date Submitted</span>
            <strong><?= format_date($application['submitted_at'], 'F d, Y') ?></strong>
        </div>
        <div>
            <span>Current Status</span>
            <strong><?= clean(status_label($st)) ?></strong>
        </div>
    </div>

    <table class="ipo-receipt-table">
        <tbody>
            <tr><th>Applicant</th><td><?= clean($ownerName) ?></td></tr>
            <tr><th>Office / Department</th><td><?= clean($academicUnit) ?></td></tr>
            <tr><th>IP Category</th><td><?= clean($categoryLabel) ?></td></tr>
            <tr><th>Application Title</th><td><?= clean($application['title']) ?></td></tr>
            <?php if (!empty($coAuthorsList)): ?>
            <tr><th>Co-Author(s)</th><td><?= clean(is_array($coAuthorsList) ? implode(', ', $coAuthorsList) : (string) $coAuthorsList) ?></td></tr>
            <?php endif; ?>
            <tr><th>Submitted Documents</th><td><?= count($docRows) ?> <?= count($docRows) === 1 ? 'file' : 'files' ?> attached</td></tr>
        </tbody>
    </table>

    <div class="ipo-receipt-progress" aria-label="Application filing status">
        <?php
        $receiptSteps = [
            ['Submitted', $step1Class !== 'upcoming'],
            ['Technical Review', in_array($step2Class, ['completed', 'active', 'success', 'danger'], true)],
            ['Final Sign-Off', in_array($step3Class, ['completed', 'active', 'success', 'danger'], true)],
            ['Determination', in_array($step4Class, ['success', 'danger'], true)],
        ];
        foreach ($receiptSteps as $index => $step):
            $done = (bool) $step[1];
        ?>
        <div class="ipo-receipt-step <?= $done ? 'is-complete' : '' ?>">
            <span><?= $index + 1 ?></span>
            <strong><?= clean($step[0]) ?></strong>
        </div>
        <?php endforeach; ?>
    </div>

    <p class="ipo-receipt-note">
        This receipt acknowledges filing with the ZPPSU Intellectual Property Office. It is not a certificate of registration or a determination of protectability.
        Keep this document and use the tracking code for follow-up and portal inquiries.
    </p>
    <div class="ipo-receipt-foot">
        <span>Receipt generated: <?= format_date(date('Y-m-d H:i:s'), 'F d, Y · h:i A') ?></span>
        <span>System Ref: <?= clean($code) ?></span>
    </div>
</section>

<script>
function printApplicationReceipt() {
    window.open('<?= BASE_URL ?>applicant/receipt.php?id=<?= (int) $applicationId ?>&print=1', '_blank');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
