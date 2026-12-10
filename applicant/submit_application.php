<?php
/**
 * applicant/submit_application.php
 * -----------------------------------------------------------------
 * POST endpoint & direct-entry launcher for IP application filings.
 * Launches the shared 4-step editorial modal wizard with progress
 * tracking (includes/submit_application_modal.php).
 *
 * Dynamically compiles the statutory technical questionnaire for:
 *  - Patent (RA 8293 Part II Ch. II)
 *  - Utility Model (RA 8293 Part II Ch. XII)
 *  - Industrial Design (RA 8293 Part II Ch. XIII)
 *  - Trademark (RA 8293 Part III)
 *  - Copyright (RA 8293 Part IV)
 *  - Others (Custom IP classification)
 * -----------------------------------------------------------------
 */
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rate_limiter.php';
require_once __DIR__ . '/../includes/email_notifications.php';
require_once __DIR__ . '/../includes/ipophl_forms.php';
require_role(['Applicant']);

$pageTitle   = 'Submit Application';
$currentPage = 'submit';

// ---- Resolve applicant profile ----
$stmt = mysqli_prepare($conn, "SELECT * FROM applicants WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
mysqli_stmt_execute($stmt);
$profile = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$profile) {
    set_flash('error', 'Your applicant profile could not be found. Please contact the IPO.');
    redirect('applicant/dashboard.php');
}
$applicantId = $profile['applicant_id'];

// Ensure schema has custom_category in applications and 'Others' in application_types
ensure_application_schema($conn);

// Load active application types ordered: Copyright, Industrial Design, Patent, Trademark, Utility Model, Others
$applicationTypesResult = mysqli_query($conn, "
    SELECT * FROM application_types 
    WHERE is_active = 1 
    ORDER BY FIELD(type_name, 'Copyright', 'Industrial Design', 'Patent', 'Trademark', 'Utility Model', 'Others'), type_name ASC
");
$appTypesList = [];
while ($t = mysqli_fetch_assoc($applicationTypesResult)) {
    $appTypesList[] = $t;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($_POST['csrf_token'] ?? '');

    // Sliding-window rate limit on new application filings (prevents upload/storage flood)
    $subBucket = 'uid:' . (int) $_SESSION['user_id'];
    $subCheck  = rl_check($conn, 'submit_application', $subBucket, env_int('SUBMIT_MAX_PER_HOUR', 10, 3, 60), 3600);
    if (!$subCheck['allowed']) {
        $errors[] = 'Too many application submissions in a short period. Please wait ' . rl_format_wait($subCheck['retry_after']) . ' before submitting again.';
    }

    $typeId         = (int) ($_POST['type_id'] ?? 0);
    $customCategory = sanitize_input($_POST['custom_category'] ?? '');
    $title          = sanitize_input($_POST['title'] ?? '');
    $description    = sanitize_input($_POST['description'] ?? '');

    if ($typeId <= 0) $errors[] = 'Please select an intellectual property category.';
    if ($title === '') {
        $errors[] = 'Please enter a title for your application.';
    } elseif (mb_strlen($title) < 5) {
        $errors[] = 'Title must be at least 5 characters long.';
    } elseif (mb_strlen($title) > 255) {
        $errors[] = 'Title is too long (max 255 characters).';
    }

    // Resolve category name
    $selectedTypeName = '';
    foreach ($appTypesList as $at) {
        if ((int)$at['type_id'] === $typeId) {
            $selectedTypeName = $at['type_name'];
            break;
        }
    }

    if ($selectedTypeName === 'Others') {
        if ($customCategory === '') {
            $errors[] = 'Please specify your custom intellectual property category.';
        } elseif (mb_strlen($customCategory) < 3) {
            $errors[] = 'Custom category must be at least 3 characters long.';
        } elseif (mb_strlen($customCategory) > 150) {
            $errors[] = 'Custom category is too long (max 150 characters).';
        }
    } else {
        $customCategory = null;
    }

    // Compile Category-Specific Questionnaire (Official IPOPHL sheets + legacy forms)
    $compiledParts  = [];
    $formDataJson   = null;
    $extraCoAuthors = [];

    if ($selectedTypeName === 'Patent') {
        $techField       = sanitize_input($_POST['patent_technical_field'] ?? '');
        $priorArt        = sanitize_input($_POST['patent_prior_art'] ?? '');
        $inventiveStep   = sanitize_input($_POST['patent_inventive_step'] ?? '');
        $claims          = sanitize_input($_POST['patent_claims'] ?? '');
        $industrialApp   = sanitize_input($_POST['patent_industrial_applicability'] ?? '');
        $priorDisclosure = sanitize_input($_POST['patent_prior_disclosure'] ?? '');
        $priorDetails    = sanitize_input($_POST['patent_prior_disclosure_details'] ?? '');

        if ($techField === '') $errors[] = 'Patent: Please specify the Technical Field / Discipline.';
        if ($priorArt === '') $errors[] = 'Patent: Please describe the Background of the Invention & Prior Art Deficiencies.';
        if ($inventiveStep === '') $errors[] = 'Patent: Please explain the Technical Solution & Inventive Step.';
        if ($claims === '') $errors[] = 'Patent: Please enumerate the Primary Claims & Novel Technical Features.';
        if ($industrialApp === '') $errors[] = 'Patent: Please state the Industrial & Commercial Applicability.';
        if ($priorDisclosure !== '' && stripos($priorDisclosure, 'No prior') === false && $priorDetails === '') {
            $errors[] = 'Patent: Please enter the Disclosure Date & Venue for your prior public disclosure.';
        }

        $compiledParts[] = "=== TECHNICAL DISCLOSURE: INVENTION PATENT ===";
        $compiledParts[] = "1. TECHNICAL FIELD & DISCIPLINE:\n" . $techField;
        $compiledParts[] = "\n2. BACKGROUND & DEFICIENCIES OF PRIOR ART:\n" . $priorArt;
        $compiledParts[] = "\n3. TECHNICAL SOLUTION & INVENTIVE STEP (NON-OBVIOUSNESS):\n" . $inventiveStep;
        $compiledParts[] = "\n4. PRIMARY CLAIMS & NOVEL TECHNICAL FEATURES:\n" . $claims;
        $compiledParts[] = "\n5. INDUSTRIAL & COMMERCIAL APPLICABILITY:\n" . $industrialApp;
        $disclosureFull  = $priorDisclosure . ($priorDetails !== '' ? " — $priorDetails" : "");
        $compiledParts[] = "\n6. PRIOR PUBLIC DISCLOSURE DECLARATION:\n" . $disclosureFull;

    } elseif ($selectedTypeName === 'Utility Model') {
        $parsed = ipophl_parse_utility_model_post($_POST, $title);
        $errors = array_merge($errors, $parsed['errors']);
        $extraCoAuthors = $parsed['extra_co_authors'];
        if ($description !== '') {
            $parsed['form_data']['supplemental_notes'] = $description;
        }
        $encoded = json_encode($parsed['form_data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $formDataJson = $encoded !== false ? $encoded : null;
        $compiledParts[] = $parsed['compiled_text'];

    } elseif ($selectedTypeName === 'Industrial Design') {
        $parsed = ipophl_parse_industrial_design_post($_POST, $title);
        $errors = array_merge($errors, $parsed['errors']);
        $extraCoAuthors = $parsed['extra_co_authors'];
        if ($description !== '') {
            $parsed['form_data']['supplemental_notes'] = $description;
        }
        $encoded = json_encode($parsed['form_data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $formDataJson = $encoded !== false ? $encoded : null;
        $compiledParts[] = $parsed['compiled_text'];

    } elseif ($selectedTypeName === 'Trademark') {
        $markType        = sanitize_input($_POST['tm_mark_type'] ?? '');
        $literalMeaning  = sanitize_input($_POST['tm_literal_meaning'] ?? '');
        $colorClaimed    = sanitize_input($_POST['tm_color_claimed'] ?? '');
        $niceClass       = sanitize_input($_POST['tm_nice_classification'] ?? '');
        $commercialStat  = sanitize_input($_POST['tm_commercial_status'] ?? '');

        if ($markType === '') $errors[] = 'Trademark: Please select the Mark Type.';
        if ($niceClass === '') $errors[] = 'Trademark: Please provide the Specification of Goods/Services.';

        $compiledParts[] = "=== TECHNICAL DISCLOSURE: TRADEMARK ===";
        $compiledParts[] = "1. TYPE OF TRADEMARK:\n" . $markType;
        $compiledParts[] = "\n2. LITERAL MEANING, ACRONYM, OR TRANSLATION:\n" . ($literalMeaning ?: 'None / Arbitrary Mark');
        $compiledParts[] = "\n3. COLOR CLAIM & SPECIFICATION:\n" . ($colorClaimed ?: 'None (All colors / Black & White)');
        $compiledParts[] = "\n4. SPECIFICATION OF GOODS / SERVICES:\n" . $niceClass;
        $compiledParts[] = "\n5. COMMERCIAL USE STATUS:\n" . $commercialStat;

    } elseif ($selectedTypeName === 'Copyright') {
        $parsed = ipophl_parse_copyright_post($_POST, $title);
        $errors = array_merge($errors, $parsed['errors']);
        $extraCoAuthors = $parsed['extra_co_authors'];
        if ($description !== '') {
            $parsed['form_data']['supplemental_notes'] = $description;
        }
        $encoded = json_encode($parsed['form_data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $formDataJson = $encoded !== false ? $encoded : null;
        $compiledParts[] = $parsed['compiled_text'];

    } elseif ($selectedTypeName === 'Others') {
        $otherNature  = sanitize_input($_POST['other_nature'] ?? '');
        $otherDesc    = sanitize_input($_POST['other_description'] ?? '');
        $otherSummary = sanitize_input($_POST['other_ip_summary'] ?? '');

        if ($otherSummary === '' && $otherDesc === '' && $otherNature === '') {
            $errors[] = 'Others: Please provide a detailed scope & technical/creative summary.';
        }

        $compiledParts[] = "=== TECHNICAL DISCLOSURE: " . strtoupper($customCategory ?: 'CUSTOM IP') . " ===";
        $compiledParts[] = "1. CUSTOM IP CLASSIFICATION:\n" . ($customCategory ?: 'Others');
        if ($otherNature !== '') {
            $compiledParts[] = "\n2. NATURE OF THE CREATION / INNOVATION:\n" . $otherNature;
        }
        $compiledParts[] = "\n3. DETAILED SCOPE & DISTINCTIVE FEATURES:\n" . ($otherSummary !== '' ? $otherSummary : $otherDesc);
    }

    // ---- Compile Standardized UPPERCASE Co-Authors (§4.2) ----
    $coAuthorsList = [];
    $coLasts  = $_POST['co_last'] ?? [];
    $coFirsts = $_POST['co_first'] ?? [];
    $coMis    = $_POST['co_mi'] ?? [];
    if (is_array($coLasts)) {
        foreach ($coLasts as $idx => $rawLast) {
            $parts = normalize_person_name_parts($rawLast, $coFirsts[$idx] ?? '', $coMis[$idx] ?? '');
            if ($parts['last_name'] !== '' && $parts['first_name'] !== '') {
                $coAuthorsList[] = format_person_name($parts['last_name'], $parts['first_name'], $parts['middle_initial'] ?? '');
            } elseif ($parts['last_name'] !== '' || $parts['first_name'] !== '' || ($parts['middle_initial'] ?? '') !== '') {
                $errors[] = 'Co-Author row #' . ($idx + 1) . ': Both Family Name and First Name are required.';
            }
        }
    }
    if (!empty($extraCoAuthors)) {
        $coAuthorsList = array_merge($coAuthorsList, $extraCoAuthors);
    }
    $coAuthorsList = array_values(array_unique(array_filter(array_map('trim', $coAuthorsList), static fn($v) => $v !== '')));
    $coAuthorsJson = !empty($coAuthorsList) ? json_encode($coAuthorsList, JSON_UNESCAPED_UNICODE) : null;

    if (!empty($description)) {
        $compiledParts[] = "\n---------------------------------------------------------------------";
        $compiledParts[] = "EXECUTIVE SUMMARY / SUPPLEMENTAL TECHNICAL NOTES:\n" . $description;
    }

    $finalDescription = !empty($compiledParts) ? implode("\n", $compiledParts) : $description;

    // ---- Reshape $_FILES['documents'] into a simple list of file arrays ----
    $uploadedFiles = [];
    if (!empty($_FILES['documents']['name'][0])) {
        foreach ($_FILES['documents']['name'] as $i => $name) {
            if ($_FILES['documents']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
            $uploadedFiles[] = [
                'name'     => $_FILES['documents']['name'][$i],
                'type'     => $_FILES['documents']['type'][$i],
                'tmp_name' => $_FILES['documents']['tmp_name'][$i],
                'error'    => $_FILES['documents']['error'][$i],
                'size'     => $_FILES['documents']['size'][$i],
            ];
        }
    }

    $uploadConfig = get_upload_config($conn);
    if (empty($uploadedFiles)) {
        $errors[] = 'Supporting Document: Please attach at least one valid PDF (.pdf) or Word (.docx) file.';
    } elseif (count($uploadedFiles) > 10) {
        $errors[] = 'You may attach at most 10 documents per submission.';
    }
    // Validate each file up front so we fail before touching the database.
    $validatedFiles = [];
    foreach ($uploadedFiles as $file) {
        $check = validate_upload($file, $uploadConfig['allowed_types'], $uploadConfig['max_mb']);
        if (!$check['ok']) {
            $errors[] = $file['name'] . ': ' . $check['error'];
        } else {
            $validatedFiles[] = ['file' => $file, 'ext' => $check['ext']];
        }
    }

    if (empty($errors)) {
        rl_record($conn, 'submit_application', $subBucket);
        $storedDiskPaths = [];
        $submitUid = (int) $_SESSION['user_id'];
        $trackingCode = '';
        $newAppId = 0;

        mysqli_begin_transaction($conn);
        try {
            // Retry briefly if two concurrent submissions ever generate the same tracking code (MySQL 1062)
            $inserted = false;
            $ins = mysqli_prepare($conn, "
                INSERT INTO applications (tracking_code, applicant_id, type_id, custom_category, title, description, co_authors, form_data, college_id, department_id, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
            ");
            try {
                for ($attempt = 0; $attempt < 3; $attempt++) {
                    $trackingCode = generate_tracking_code($conn);
                    mysqli_stmt_bind_param($ins, 'siisssssii', $trackingCode, $applicantId, $typeId, $customCategory, $title, $finalDescription, $coAuthorsJson, $formDataJson, $profile['college_id'], $profile['department_id']);
                    if (@mysqli_stmt_execute($ins)) {
                        $newAppId = (int) mysqli_insert_id($conn);
                        $inserted = true;
                        break;
                    }
                    if (mysqli_stmt_errno($ins) !== 1062) {
                        throw new RuntimeException('Application insert failed: ' . mysqli_stmt_error($ins));
                    }
                }
            } finally {
                mysqli_stmt_close($ins);
            }
            if (!$inserted || $newAppId <= 0) {
                throw new RuntimeException('Unable to allocate a unique tracking code.');
            }

            record_status_history(
                $conn,
                $newAppId,
                null,
                'pending',
                'Application submitted with technical disclosure.',
                $submitUid
            );

            // Reuse one prepared statement & compute version in-memory for a brand-new application
            $docIns = mysqli_prepare($conn, "
                INSERT INTO documents (application_id, uploaded_by, file_name, stored_name, file_path, file_type, file_size, version)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $seenNames = [];
            $convertedDocxCount = 0;
            try {
                foreach ($validatedFiles as $vf) {
                    $stored = store_document_as_pdf($vf['file'], $vf['ext'], 'documents');
                    if (empty($stored['ok'])) {
                        throw new RuntimeException($stored['error'] ?: ('Failed to store uploaded document: ' . $vf['file']['name']));
                    }
                    $storedDiskPaths[] = __DIR__ . '/../' . $stored['file_path'];
                    $fname = (string) $stored['file_name'];
                    $ftype = (string) $stored['file_type'];
                    $fsize = (int) $stored['file_size'];
                    if (!empty($stored['converted_from_docx'])) {
                        $convertedDocxCount++;
                    }
                    $seenNames[$fname] = ($seenNames[$fname] ?? 0) + 1;
                    $version = $seenNames[$fname];
                    mysqli_stmt_bind_param($docIns, 'iissssii', $newAppId, $submitUid, $fname, $stored['stored_name'], $stored['file_path'], $ftype, $fsize, $version);
                    if (!mysqli_stmt_execute($docIns)) {
                        throw new RuntimeException('Document insert failed: ' . mysqli_stmt_error($docIns));
                    }
                }
            } finally {
                mysqli_stmt_close($docIns);
            }

            mysqli_commit($conn);

            $notificationCat = ($selectedTypeName === 'Others' && $customCategory !== '') ? $customCategory : $selectedTypeName;
            $submitterFormatted = format_person_name($_SESSION['last_name'] ?? '', $_SESSION['first_name'] ?? '', $_SESSION['middle_initial'] ?? '');

            // Single-query bulk notification for all active Staff / Administrators + audit log
            notify_role(
                $conn,
                ROLE_ADMIN,
                'New IP Application Submitted',
                "New {$notificationCat} filing ({$trackingCode}) by {$submitterFormatted}: \"{$title}\".",
                'admin/application_view.php?id=' . $newAppId
            );
            $auditConvNote = $convertedDocxCount > 0 ? " ({$convertedDocxCount} Word .docx auto-converted to PDF)" : '';
            log_audit($conn, $submitUid, 'submit_application', "Submitted application #{$newAppId} ({$trackingCode}) under {$selectedTypeName}{$auditConvNote}");

            $_SESSION['clear_submit_draft'] = 1;
            $convFlash = $convertedDocxCount > 0
                ? ' ' . ($convertedDocxCount === 1 ? 'Your Word (.docx) file was automatically converted to PDF for Admin & Evaluator review.' : "{$convertedDocxCount} Word (.docx) files were automatically converted to PDF for Admin & Evaluator review.")
                : '';
            set_flash('success', "Application {$trackingCode} ({$selectedTypeName}) submitted successfully!{$convFlash} You will receive updates as it progresses through formality verification.");

            // Redirect immediately; dispatch pooled confirmation/admin emails right after response flush
            redirect_and_run('applicant/application_view.php?id=' . $newAppId, static function () use ($conn, $newAppId, $submitUid): void {
                dispatch_application_submitted_emails($conn, $newAppId, $submitUid);
            });
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            foreach ($storedDiskPaths as $orphan) {
                if (is_file($orphan)) {
                    @unlink($orphan);
                }
            }
            error_log('[ZPPSU-IPO] submit_application failed: ' . $e->getMessage());
            $errors[] = 'Something went wrong while submitting your application. Please try again.';
        }
    }
}

$uploadConfig        = get_upload_config($conn);
$maxMb               = (int) ($uploadConfig['max_mb'] ?? 10);
// Dedicated informational landing page by default; auto-open wizard ONLY after a failed POST or ?start=1
$autoOpenSubmitModal = !empty($errors) || (($_GET['start'] ?? '') === '1');
$submitModalErrors   = $errors;
$submitModalOldPost  = $_POST;

// Real personal portfolio summary stats (zero hardcoded figures)
$myStats = ['total' => 0, 'active' => 0, 'approved' => 0];
$msStmt = mysqli_prepare($conn, "
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status IN ('pending','under_review','evaluated','returned')), 0) AS active,
        COALESCE(SUM(status = 'approved'), 0) AS approved
    FROM applications
    WHERE applicant_id = ?
");
if ($msStmt) {
    mysqli_stmt_bind_param($msStmt, 'i', $applicantId);
    mysqli_stmt_execute($msStmt);
    $msr = mysqli_fetch_assoc(mysqli_stmt_get_result($msStmt));
    mysqli_stmt_close($msStmt);
    if ($msr) {
        $myStats = [
            'total'    => (int) ($msr['total'] ?? 0),
            'active'   => (int) ($msr['active'] ?? 0),
            'approved' => (int) ($msr['approved'] ?? 0),
        ];
    }
}

$termMap = [
    'Copyright'         => 'Lifetime + 50 yrs',
    'Industrial Design' => '5–15 yrs',
    'Patent'            => '20 yrs',
    'Trademark'         => '10 yrs (renewable)',
    'Utility Model'     => '7 yrs',
    'Others'            => 'Per IPO review',
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="filing-page">

    <!-- A. PAGE INTRODUCTION HERO -->
    <section class="filing-hero" aria-labelledby="submitPageHeading">
        <div class="filing-hero-copy">
            <div class="dash-eyebrow">Intellectual Property Filing Center</div>
            <h1 id="submitPageHeading">Submit an Application</h1>
            <p>
                Prepare and file your official ZPPSU intellectual property disclosure online. Through this guided portal,
                you can classify your innovation or creative work, attach required PDF specifications, receive a sequential
                tracking code (e.g. <code><?= date('Y') ?>-001</code>), and follow automated email updates through review and approval.
            </p>
            <div class="filing-hero-stats">
                <span class="filing-stat-chip">
                    <i data-lucide="files" style="width:13px;height:13px;color:var(--color-primary-600);"></i>
                    <strong><?= number_format($myStats['total']) ?></strong> submitted
                </span>
                <span class="filing-stat-chip">
                    <i data-lucide="clock" style="width:13px;height:13px;color:var(--color-accent-600);"></i>
                    <strong><?= number_format($myStats['active']) ?></strong> in progress
                </span>
                <span class="filing-stat-chip">
                    <i data-lucide="award" style="width:13px;height:13px;color:var(--color-primary-600);"></i>
                    <strong><?= number_format($myStats['approved']) ?></strong> approved
                </span>
            </div>
        </div>

        <!-- D. PROMINENT PRIMARY CTA -->
        <div class="filing-hero-cta">
            <button type="button" class="btn btn-primary filing-start-btn" data-open-submit-modal id="startApplicationBtn">
                <i data-lucide="file-plus-2" style="width:17px;height:17px;"></i>
                <span>Start Application</span>
            </button>
            <span style="font-size:11.5px;color:var(--color-text-muted);">
                Draft entries save automatically in this browser tab.
            </span>
        </div>
    </section>

    <?php if (!empty($errors)): ?>
    <div class="wiz-alert-box" role="alert" style="margin:0;">
        <div class="wiz-alert-title">
            <i data-lucide="alert-circle" style="width:15px;height:15px;"></i>
            <span>Submission could not be completed. Click <strong>Start Application</strong> to review and fix these items:</span>
        </div>
        <ul>
            <?php foreach ($errors as $e): ?><li><?= clean($e) ?></li><?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <noscript>
        <div class="wiz-alert-box" style="margin:0;">
            JavaScript is required to launch the guided multi-step filing modal. Please enable JavaScript and refresh this page.
        </div>
    </noscript>

    <!-- B. HOW IT WORKS (5-STEP WORKFLOW) -->
    <section class="card" aria-labelledby="howItWorksHeading">
        <div class="card-header" style="padding:16px 20px;">
            <div class="dossier-section-head" style="width:100%;margin-bottom:0;">
                <div class="dossier-section-title-group">
                    <span class="dossier-section-num">01</span>
                    <div>
                        <h2 class="dossier-section-title" id="howItWorksHeading" style="font-size:15px;">How It Works</h2>
                        <p class="dossier-section-desc">Follow five straightforward steps from classification to approval</p>
                    </div>
                </div>
                <span class="badge badge-secondary">Est. 5–10 min</span>
            </div>
        </div>
        <div class="card-body" style="padding:18px 20px 22px;">
            <div class="filing-steps-grid">
                <article class="filing-step-card">
                    <span class="filing-step-num">1</span>
                    <h3>Select Application Category</h3>
                    <p>Choose your protection category from the official dropdown and enter your formal work title and co-authors.</p>
                </article>
                <article class="filing-step-card">
                    <span class="filing-step-num">2</span>
                    <h3>Complete Required Information</h3>
                    <p>Answer the tailored technical disclosure questionnaire corresponding to your selected IP category.</p>
                </article>
                <article class="filing-step-card">
                    <span class="filing-step-num">3</span>
                    <h3>Attach PDF Documents</h3>
                    <p>Upload clean <code>.pdf</code> specifications, claims, figures, or deposit specimens (up to <?= $maxMb ?> MB each).</p>
                </article>
                <article class="filing-step-card">
                    <span class="filing-step-num">4</span>
                    <h3>Review &amp; Submit</h3>
                    <p>Check every answer in the structured summary table, confirm originality, and submit to generate your tracking code.</p>
                </article>
                <article class="filing-step-card">
                    <span class="filing-step-num">5</span>
                    <h3>Track Application Status</h3>
                    <p>Monitor screening, technical evaluation, and final approval on your dashboard with automated email updates.</p>
                </article>
            </div>
        </div>
    </section>

    <!-- C. REQUIREMENTS & REMINDERS -->
    <div class="filing-two-col">
        <!-- Live Available Categories & Deliverables (pulled straight from DB) -->
        <section class="card" aria-labelledby="categoriesPrepHeading">
            <div class="card-header" style="padding:16px 20px;">
                <div class="dossier-section-head" style="width:100%;margin-bottom:0;">
                    <div class="dossier-section-title-group">
                        <span class="dossier-section-num">02</span>
                        <div>
                            <h2 class="dossier-section-title" id="categoriesPrepHeading" style="font-size:15px;">Available Categories &amp; What to Prepare</h2>
                            <p class="dossier-section-desc">Active classifications registered in the ZPPSU-IPO system</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body" style="padding:16px 20px 20px;">
                <div class="dossier-table-box">
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Category</th>
                                    <th>Prepare Before Filing</th>
                                    <th style="text-align:right;">Term</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($appTypesList as $cat):
                                    $cName = $cat['type_name'];
                                    $term = $termMap[$cName] ?? 'Per IPO review';
                                ?>
                                <tr>
                                    <td style="font-weight:700;color:var(--color-text);white-space:nowrap;">
                                        <?= clean($cName) ?>
                                        <?php if (!empty($cat['description'])): ?>
                                            <div style="font-size:11px;font-weight:400;color:var(--color-text-muted);white-space:normal;max-width:190px;margin-top:2px;">
                                                <?= clean($cat['description']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size:12.5px;color:var(--color-text-muted);line-height:1.45;">
                                        <?= clean($cat['requirements'] ?: 'Complete technical disclosure and supporting PDF files.') ?>
                                    </td>
                                    <td style="text-align:right;font-family:var(--font-mono);font-size:11.5px;color:var(--color-text-muted);white-space:nowrap;">
                                        <?= clean($term) ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

        <!-- Reminders & Evaluation Notice -->
        <section class="card" aria-labelledby="remindersHeading">
            <div class="card-header" style="padding:16px 20px;">
                <div class="dossier-section-head" style="width:100%;margin-bottom:0;">
                    <div class="dossier-section-title-group">
                        <span class="dossier-section-num">03</span>
                        <div>
                            <h2 class="dossier-section-title" id="remindersHeading" style="font-size:15px;">Requirements &amp; Reminders</h2>
                            <p class="dossier-section-desc">Read carefully before starting</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body" style="padding:18px 20px 20px;">
                <ul class="filing-reminder-list">
                    <li>
                        <span class="filing-rem-icon"><i data-lucide="file-check-2" style="width:15px;height:15px;"></i></span>
                        <div>
                            <strong>PDF or Word (.docx) Attachments</strong>
                            Attach authentic <code>.pdf</code> or Word <code>.docx</code> manuscripts, claims, and disclosures (max <?= $maxMb ?> MB each). Word <code>.docx</code> files are automatically converted to PDF for Admin &amp; Evaluator review.
                        </div>
                    </li>
                    <li>
                        <span class="filing-rem-icon"><i data-lucide="users" style="width:15px;height:15px;"></i></span>
                        <div>
                            <strong>Standardized Author Names</strong>
                            Have complete names ready for all contributing co-authors or co-inventors. Names are indexed automatically in UPPERCASE (<code>LAST, FIRST M.I.</code>).
                        </div>
                    </li>
                    <li>
                        <span class="filing-rem-icon"><i data-lucide="clipboard-check" style="width:15px;height:15px;"></i></span>
                        <div>
                            <strong>Staff Screening &amp; Technical Review</strong>
                            Submitted filings undergo completeness screening by IPO Staff / Administrators and substantive review by an assigned Technical Evaluator before final sign-off.
                        </div>
                    </li>
                    <li>
                        <span class="filing-rem-icon"><i data-lucide="shield-alert" style="width:15px;height:15px;"></i></span>
                        <div>
                            <strong>Prior Public Disclosures</strong>
                            If your invention was presented in a thesis defense or expo within the past 12 months, prepare the date and venue for the grace-period declaration.
                        </div>
                    </li>
                    <li>
                        <span class="filing-rem-icon"><i data-lucide="mail-check" style="width:15px;height:15px;"></i></span>
                        <div>
                            <strong>Automated Email Notifications</strong>
                            Confirmation and status-change alerts (Under Review, Needs Revision, Approved, or Rejected) are emailed automatically to your verified address.
                        </div>
                    </li>
                </ul>
            </div>
        </section>
    </div>

    <!-- D + E. BOTTOM ACTION BAND & APPLICATION TRACKING GUIDE -->
    <section class="filing-cta-band" id="filingBottomAction" aria-label="Application tracking and launch">
        <div style="max-width:580px;">
            <div style="font-family:var(--font-mono);font-size:10.5px;font-weight:700;letter-spacing:0.07em;text-transform:uppercase;color:var(--color-primary-600);margin-bottom:4px;">
                Ready to File
            </div>
            <h2 style="margin:0 0 4px;font-size:16px;font-weight:700;color:var(--color-text);">
                Submit your application or track existing filings
            </h2>
            <p style="margin:0;font-size:13px;color:var(--color-text-muted);line-height:1.5;">
                Once submitted, monitor real-time review stages (<em>Pending</em> &rarr; <em>Under Technical Review</em> &rarr; <em>Recommended</em> &rarr; <em>Approved</em>),
                upload requested revisions, and download approved certificates anytime from <strong>My Applications</strong>.
            </p>
        </div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <a href="<?= BASE_URL ?>applicant/my_applications.php" class="btn btn-outline" style="height:42px;">
                <i data-lucide="files" style="width:15px;height:15px;"></i>
                Track My Applications
            </a>
            <button type="button" class="btn btn-primary" id="bottomSubmitAppBtn" data-open-submit-modal style="height:42px;padding:0 22px;">
                <i data-lucide="send" style="width:15px;height:15px;"></i>
                Submit Application
            </button>
        </div>
    </section>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
