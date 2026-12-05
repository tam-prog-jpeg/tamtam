<?php
/**
 * includes/submit_application_modal.php
 * -----------------------------------------------------------------
 * Reusable 4-Step Editorial IP Application Submission Modal Wizard.
 * Included globally in includes/footer.php for Applicant sessions
 * and hosted directly by applicant/submit_application.php (POST
 * endpoint + progressive-enhancement fallback).
 *
 * Adapted from Stripe / Linear / GOV.UK / IBM Carbon wizard patterns:
 *  - Step 1: Category & Title (+ UPPERCASE Co-Authors)
 *  - Step 2: Dynamic Category-Specific Technical Disclosure
 *  - Step 3: Strict PDF Attachments + Dynamic Checklist
 *  - Step 4: Check Your Answers (GOV.UK Summary Table) & Submit
 * -----------------------------------------------------------------
 */
if (!isset($conn) || normalize_role_name($_SESSION['role_name'] ?? '') !== ROLE_APPLICANT) {
    return;
}

if (!isset($appTypesList) || !is_array($appTypesList)) {
    $appTypesList = [];
    $wizTypeRes = @mysqli_query($conn, "
        SELECT * FROM application_types
        WHERE is_active = 1
        ORDER BY FIELD(type_name, 'Copyright', 'Industrial Design', 'Patent', 'Trademark', 'Utility Model', 'Others'), type_name ASC
    ");
    if ($wizTypeRes) {
        while ($wt = mysqli_fetch_assoc($wizTypeRes)) {
            $appTypesList[] = $wt;
        }
    }
}

$wizUploadCfg = (isset($uploadConfig) && is_array($uploadConfig)) ? $uploadConfig : get_upload_config($conn);
$wizMaxMb     = (int) ($wizUploadCfg['max_mb'] ?? 10);
$wizErrors    = (isset($submitModalErrors) && is_array($submitModalErrors)) ? $submitModalErrors : [];
$wizOld       = (isset($submitModalOldPost) && is_array($submitModalOldPost)) ? $submitModalOldPost : [];
$wizAutoOpen  = !empty($autoOpenSubmitModal) || !empty($wizErrors);
$wizClearDraft = false;
if (!empty($_SESSION['clear_submit_draft'])) {
    $wizClearDraft = true;
    unset($_SESSION['clear_submit_draft']);
}

$wizPrimaryAuthor = format_person_name(
    $_SESSION['last_name'] ?? '',
    $_SESSION['first_name'] ?? '',
    $_SESSION['middle_initial'] ?? ''
);
$wizSelectedTypeId = (int) ($wizOld['type_id'] ?? 0);

$wizCategoryMeta = [
    'Copyright'         => ['icon' => 'book-open',   'short' => 'Literary, software & creative works', 'term' => 'Life + 50 yrs'],
    'Industrial Design' => ['icon' => 'shapes',      'short' => 'Ornamental & 3D aesthetic shapes',    'term' => '5–15 yrs'],
    'Patent'            => ['icon' => 'lightbulb',   'short' => 'Novel inventions & technical methods','term' => '20 yrs'],
    'Trademark'         => ['icon' => 'badge-check', 'short' => 'Brand marks, logos & wordmarks',      'term' => '10 yrs (ren.)'],
    'Utility Model'     => ['icon' => 'wrench',      'short' => 'Practical devices & new assemblies',  'term' => '7 yrs'],
    'Others'            => ['icon' => 'folder-plus', 'short' => 'Custom or emerging IP classification','term' => 'IPO review'],
];
?>
<div
    class="wiz-overlay<?= $wizAutoOpen ? ' open' : '' ?>"
    id="submitAppModal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="wizModalTitle"
    aria-hidden="<?= $wizAutoOpen ? 'false' : 'true' ?>"
    data-user-id="<?= (int) ($_SESSION['user_id'] ?? 0) ?>"
    data-max-mb="<?= $wizMaxMb ?>"
    data-primary-author="<?= clean($wizPrimaryAuthor) ?>"
    data-auto-open="<?= $wizAutoOpen ? '1' : '0' ?>"
    data-has-server-errors="<?= !empty($wizErrors) ? '1' : '0' ?>"
    data-clear-draft="<?= $wizClearDraft ? '1' : '0' ?>"
>
    <div class="wiz-dialog" role="document">
        <!-- Pinned Header + Concrete Step Progress Tracker -->
        <div class="wiz-header">
            <div class="wiz-header-top">
                <div class="wiz-title-group">
                    <div class="wiz-eyebrow-row">
                        <span class="wiz-step-counter" id="wizStepCounter">STEP 1 OF 4</span>
                        <span class="wiz-draft-pill" id="wizDraftBadge" hidden>
                            <i data-lucide="check" style="width:11px;height:11px;"></i>
                            <span>Draft saved</span>
                        </span>
                    </div>
                    <h2 class="wiz-title" id="wizModalTitle">File a New IP Application</h2>
                </div>
                <div class="wiz-header-controls">
                    <button type="button" class="wiz-text-btn" id="wizClearDraftBtn" hidden title="Reset saved draft fields">
                        Clear draft
                    </button>
                    <button type="button" class="wiz-close-btn" id="wizCloseBtn" aria-label="Close application modal" title="Close (Esc)">
                        <i data-lucide="x" style="width:18px;height:18px;"></i>
                    </button>
                </div>
            </div>

            <!-- Numbered Horizontal 4-Step Progress Stepper -->
            <nav class="wiz-stepper-wrap" aria-label="Application filing progress">
                <ol class="wiz-stepper" id="wizStepper">
                    <li class="wiz-step-item is-active" data-step-indicator="1">
                        <button type="button" class="wiz-step-btn" data-goto-step="1" aria-current="step">
                            <span class="wiz-step-dot" aria-hidden="true">
                                <span class="wiz-step-num">1</span>
                                <i data-lucide="check" class="wiz-step-check" style="width:12px;height:12px;"></i>
                            </span>
                            <span class="wiz-step-label">Category &amp; Title</span>
                        </button>
                    </li>
                    <li class="wiz-step-item" data-step-indicator="2">
                        <button type="button" class="wiz-step-btn" data-goto-step="2" disabled>
                            <span class="wiz-step-dot" aria-hidden="true">
                                <span class="wiz-step-num">2</span>
                                <i data-lucide="check" class="wiz-step-check" style="width:12px;height:12px;"></i>
                            </span>
                            <span class="wiz-step-label">Disclosure</span>
                        </button>
                    </li>
                    <li class="wiz-step-item" data-step-indicator="3">
                        <button type="button" class="wiz-step-btn" data-goto-step="3" disabled>
                            <span class="wiz-step-dot" aria-hidden="true">
                                <span class="wiz-step-num">3</span>
                                <i data-lucide="check" class="wiz-step-check" style="width:12px;height:12px;"></i>
                            </span>
                            <span class="wiz-step-label">PDF Files</span>
                        </button>
                    </li>
                    <li class="wiz-step-item" data-step-indicator="4">
                        <button type="button" class="wiz-step-btn" data-goto-step="4" disabled>
                            <span class="wiz-step-dot" aria-hidden="true">
                                <span class="wiz-step-num">4</span>
                                <i data-lucide="check" class="wiz-step-check" style="width:12px;height:12px;"></i>
                            </span>
                            <span class="wiz-step-label">Review &amp; Submit</span>
                        </button>
                    </li>
                </ol>
                <div class="wiz-progress-track" role="progressbar" aria-valuemin="1" aria-valuemax="4" aria-valuenow="1" aria-label="Filing step progress" id="wizProgressBar">
                    <div class="wiz-progress-fill" id="wizProgressFill" style="width:25%;"></div>
                </div>
            </nav>

            <!-- Inline Safe Dismissal Safeguard (replaces native confirm dialog) -->
            <div class="wiz-dismiss-bar" id="wizDismissBar" role="alertdialog" aria-labelledby="wizDismissMsg" hidden>
                <div class="wiz-dismiss-text" id="wizDismissMsg">
                    <i data-lucide="info" style="width:15px;height:15px;flex-shrink:0;"></i>
                    <span>Close this wizard? Your typed inputs stay saved as a draft in this browser tab.</span>
                </div>
                <div class="wiz-dismiss-actions">
                    <button type="button" class="btn btn-outline btn-sm" id="wizKeepEditingBtn">Keep Editing</button>
                    <button type="button" class="btn btn-outline btn-sm" id="wizCloseKeepDraftBtn">Save &amp; Close</button>
                    <button type="button" class="btn btn-sm wiz-btn-discard" id="wizDiscardCloseBtn">Discard</button>
                </div>
            </div>
        </div>

        <!-- Screen-reader live step announcement -->
        <div class="sr-only" aria-live="polite" aria-atomic="true" id="wizLiveRegion"></div>

        <!-- Single Real Form Posting Directly to applicant/submit_application.php -->
        <form
            method="POST"
            action="<?= BASE_URL ?>applicant/submit_application.php"
            enctype="multipart/form-data"
            id="wizApplicationForm"
            class="wiz-form"
            novalidate
        >
            <?php csrf_field(); ?>

            <!-- Scrollable Step Body -->
            <div class="wiz-body" id="wizBody">

                <?php if (!empty($wizErrors)): ?>
                <div class="wiz-alert-box" id="wizServerErrors" role="alert">
                    <div class="wiz-alert-title">
                        <i data-lucide="alert-circle" style="width:15px;height:15px;"></i>
                        <span>Please resolve the following before submitting:</span>
                    </div>
                    <ul>
                        <?php foreach ($wizErrors as $we): ?>
                            <li><?= clean($we) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <!-- Step-level inline validation summary (shown only when Next fails) -->
                <div class="wiz-alert-box" id="wizStepAlert" role="alert" hidden>
                    <div class="wiz-alert-title">
                        <i data-lucide="alert-circle" style="width:15px;height:15px;"></i>
                        <span id="wizStepAlertText">Please complete the highlighted fields to continue.</span>
                    </div>
                    <ul class="wiz-alert-list" id="wizStepAlertList"></ul>
                </div>

                <!-- =========================================================
                     STEP 1: CATEGORY, TITLE & CO-AUTHORS
                     ========================================================= -->
                <section class="wiz-pane is-active" data-wiz-step="1" aria-label="Step 1: Category and Title">
                    <div class="wiz-author-strip">
                        <div>
                            <div class="wiz-author-kicker">Primary Inventor / Author</div>
                            <div class="wiz-author-name"><?= clean($wizPrimaryAuthor ?: 'Applicant') ?></div>
                        </div>
                        <span class="required-legend"><span class="required-mark">*</span> Mandatory</span>
                    </div>

                    <div class="wiz-field-group" id="wizCategoryField">
                        <div class="wiz-section-bar">
                            <span class="wiz-section-tag">1A</span>
                            <div>
                                <div class="wiz-section-heading">Application Category <span class="required-mark">*</span></div>
                                <div class="wiz-section-sub">Select the intellectual property protection category for your filing.</div>
                            </div>
                        </div>

                        <label for="wiz_type_id" class="form-label" style="font-weight:700;">
                            Application Category <span class="required-mark">*</span>
                        </label>
                        <div class="wiz-select-wrap">
                            <select name="type_id" id="wiz_type_id" class="form-control wiz-cat-select" required aria-describedby="wizCatHelp">
                                <option value="">Select an application category</option>
                                <?php foreach ($appTypesList as $t):
                                    $tId   = (int) $t['type_id'];
                                    $tName = $t['type_name'];
                                    $meta  = $wizCategoryMeta[$tName] ?? ['icon' => 'file-text', 'short' => ($t['description'] ?? 'IP classification'), 'term' => 'IPO review'];
                                    $dbDesc = trim((string) ($t['description'] ?? $meta['short']));
                                    $dbReq  = trim((string) ($t['requirements'] ?? ''));
                                ?>
                                    <option
                                        value="<?= $tId ?>"
                                        data-name="<?= clean($tName) ?>"
                                        data-desc="<?= clean($dbDesc) ?>"
                                        data-req="<?= clean($dbReq) ?>"
                                        data-term="<?= clean($meta['term']) ?>"
                                        <?= $wizSelectedTypeId === $tId ? 'selected' : '' ?>
                                    ><?= clean($tName) ?> — <?= clean($dbDesc) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="wiz-field-hint" id="wizCatHelp">Choose from the official ZPPSU-IPO categories to load the matching disclosure questionnaire in Step 2.</div>
                        <div class="wiz-cat-preview" id="wizCatPreview" hidden>
                            <div style="min-width:0;">
                                <div class="wiz-cat-preview-title" id="wizCatPreviewTitle"></div>
                                <div class="wiz-cat-preview-desc" id="wizCatPreviewDesc"></div>
                            </div>
                            <span class="wiz-cat-preview-term" id="wizCatPreviewTerm"></span>
                        </div>
                        <div class="wiz-field-error" data-err-for="wiz_type_id"></div>

                        <!-- Conditional "Others" Custom Category -->
                        <div id="wizOtherCategoryWrap" class="wiz-conditional-box" style="display:none;">
                            <label for="wiz_custom_category" class="form-label">
                                Specify Custom IP Category <span class="required-mark">*</span>
                            </label>
                            <input
                                type="text"
                                name="custom_category"
                                id="wiz_custom_category"
                                class="form-control"
                                maxlength="150"
                                placeholder="e.g. Trade Secret, Plant Variety, Integrated Circuit Layout"
                                value="<?= clean($wizOld['custom_category'] ?? '') ?>"
                            >
                            <div class="wiz-field-error" data-err-for="wiz_custom_category"></div>
                        </div>
                    </div>

                    <div class="wiz-field-group">
                        <div class="form-label-row">
                            <label for="wiz_title" class="form-label" style="font-weight:700;">
                                Title of the Work / Invention <span class="required-mark">*</span>
                            </label>
                            <span class="field-counter" id="wizTitleCounter">0 / 255</span>
                        </div>
                        <input
                            type="text"
                            name="title"
                            id="wiz_title"
                            class="form-control"
                            maxlength="255"
                            placeholder="e.g. Automated Cassava Washing &amp; Slicing Apparatus"
                            value="<?= clean($wizOld['title'] ?? '') ?>"
                        >
                        <div class="wiz-field-error" data-err-for="wiz_title"></div>
                        <div class="wiz-field-hint">Use a clear, formal technical title identifying your creation or invention.</div>
                    </div>

                    <div class="wiz-coauthor-box">
                        <div class="wiz-coauthor-head">
                            <div>
                                <div class="wiz-coauthor-title">Additional Co-Authors / Co-Inventors</div>
                                <div class="wiz-coauthor-sub">Optional &middot; Enforces UPPERCASE indexing (<code>FAMILY NAME, FIRST NAME M.I.</code>)</div>
                            </div>
                            <button type="button" class="btn btn-outline btn-sm" id="wizAddCoAuthorBtn">
                                <i data-lucide="user-plus" style="width:13px;height:13px;"></i> Add Co-Author
                            </button>
                        </div>
                        <div id="wizCoAuthorsContainer" class="wiz-coauthor-list">
                            <?php
                            $oldCoLast  = $wizOld['co_last'] ?? [];
                            $oldCoFirst = $wizOld['co_first'] ?? [];
                            $oldCoMi    = $wizOld['co_mi'] ?? [];
                            if (is_array($oldCoLast)):
                                foreach ($oldCoLast as $i => $cl):
                                    if (trim((string) $cl) === '' && trim((string) ($oldCoFirst[$i] ?? '')) === '') continue;
                            ?>
                            <div class="wiz-coauthor-row">
                                <input type="text" name="co_last[]" data-uppercase class="form-control uppercase-input" placeholder="FAMILY NAME" maxlength="100" value="<?= clean($cl) ?>">
                                <input type="text" name="co_first[]" data-uppercase class="form-control uppercase-input" placeholder="FIRST NAME" maxlength="100" value="<?= clean($oldCoFirst[$i] ?? '') ?>">
                                <input type="text" name="co_mi[]" data-uppercase class="form-control uppercase-input" placeholder="M.I." maxlength="3" value="<?= clean($oldCoMi[$i] ?? '') ?>">
                                <button type="button" class="btn btn-outline btn-sm wiz-remove-coauthor" title="Remove co-author" aria-label="Remove co-author">&times;</button>
                            </div>
                            <?php endforeach; endif; ?>
                        </div>
                        <div class="wiz-field-error" data-err-for="wiz_coauthors"></div>
                    </div>
                </section>

                <!-- =========================================================
                     STEP 2: DYNAMIC CATEGORY-SPECIFIC QUESTIONNAIRE
                     ========================================================= -->
                <section class="wiz-pane" data-wiz-step="2" aria-label="Step 2: Technical Disclosure" hidden>
                    <!-- Active Category Highlight Bar -->
                    <div class="wiz-section-bar" id="wizStep2Banner">
                        <span class="wiz-section-tag" id="wizStep2Tag">02</span>
                        <div style="flex:1;min-width:0;">
                            <div class="wiz-section-heading" id="wizStep2Heading">Technical Disclosure</div>
                            <div class="wiz-section-sub" id="wizStep2Sub">Complete the disclosure fields for your selected IP category.</div>
                        </div>
                        <button type="button" class="wiz-text-btn" data-goto-step="1">Change category</button>
                    </div>

                    <!-- PATENT -->
                    <div class="wiz-cat-panel" data-wiz-panel="Patent" hidden>
                        <div class="wiz-field-group">
                            <label for="wiz_patent_technical_field" class="form-label">Technical Field / Engineering Discipline <span class="required-mark">*</span></label>
                            <input type="text" name="patent_technical_field" id="wiz_patent_technical_field" class="form-control" data-wiz-req="1" data-review-label="Technical Field" placeholder="e.g. Agricultural Mechanization, Embedded IoT Sensors" value="<?= clean($wizOld['patent_technical_field'] ?? '') ?>">
                            <div class="wiz-field-error" data-err-for="wiz_patent_technical_field"></div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_patent_prior_art" class="form-label">Background of the Invention &amp; Prior Art Deficiencies <span class="required-mark">*</span></label>
                            <textarea name="patent_prior_art" id="wiz_patent_prior_art" class="form-control" rows="3" data-wiz-req="1" data-review-label="Prior Art Background" placeholder="Describe existing conventional methods or machines and the technical problems this invention overcomes..."><?= clean($wizOld['patent_prior_art'] ?? '') ?></textarea>
                            <div class="wiz-field-error" data-err-for="wiz_patent_prior_art"></div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_patent_inventive_step" class="form-label">Technical Solution &amp; Inventive Step (Non-Obviousness) <span class="required-mark">*</span></label>
                            <textarea name="patent_inventive_step" id="wiz_patent_inventive_step" class="form-control" rows="3" data-wiz-req="1" data-review-label="Inventive Step" placeholder="Explain how the invention solves the problem through a non-obvious mechanism or process..."><?= clean($wizOld['patent_inventive_step'] ?? '') ?></textarea>
                            <div class="wiz-field-error" data-err-for="wiz_patent_inventive_step"></div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_patent_claims" class="form-label">Primary Claims &amp; Novel Technical Features <span class="required-mark">*</span></label>
                            <textarea name="patent_claims" id="wiz_patent_claims" class="form-control" rows="3" data-wiz-req="1" data-review-label="Primary Claims" placeholder="Claim 1 (Independent): An apparatus comprising...&#10;Claim 2 (Dependent): The apparatus of Claim 1, further characterized by..."><?= clean($wizOld['patent_claims'] ?? '') ?></textarea>
                            <div class="wiz-field-error" data-err-for="wiz_patent_claims"></div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_patent_industrial_applicability" class="form-label">Industrial &amp; Commercial Applicability <span class="required-mark">*</span></label>
                            <input type="text" name="patent_industrial_applicability" id="wiz_patent_industrial_applicability" class="form-control" data-wiz-req="1" data-review-label="Industrial Applicability" placeholder="e.g. Manufacturable via standard PCB fabrication and deployable in farming cooperatives" value="<?= clean($wizOld['patent_industrial_applicability'] ?? '') ?>">
                            <div class="wiz-field-error" data-err-for="wiz_patent_industrial_applicability"></div>
                        </div>
                        <div class="wiz-grid-2">
                            <div class="wiz-field-group">
                                <label for="wiz_patent_prior_disclosure" class="form-label">Prior Public Disclosure <span class="required-mark">*</span></label>
                                <select name="patent_prior_disclosure" id="wiz_patent_prior_disclosure" class="form-control form-select" data-wiz-req="1" data-review-label="Prior Disclosure">
                                    <?php $pdVal = $wizOld['patent_prior_disclosure'] ?? ''; ?>
                                    <option value="No prior public disclosure (Strict Novelty Preserved)" <?= $pdVal === 'No prior public disclosure (Strict Novelty Preserved)' ? 'selected' : '' ?>>No prior public disclosure (Novelty Preserved)</option>
                                    <option value="Disclosed in Academic Thesis / Capstone Defense" <?= $pdVal === 'Disclosed in Academic Thesis / Capstone Defense' ? 'selected' : '' ?>>Disclosed in Academic Thesis / Defense</option>
                                    <option value="Disclosed at a Scientific Conference / Published Journal" <?= $pdVal === 'Disclosed at a Scientific Conference / Published Journal' ? 'selected' : '' ?>>Disclosed in Conference / Journal Paper</option>
                                    <option value="Exhibited in Innovation Competition / Public Expo" <?= $pdVal === 'Exhibited in Innovation Competition / Public Expo' ? 'selected' : '' ?>>Exhibited in Innovation Expo / Contest</option>
                                </select>
                            </div>
                            <div class="wiz-field-group" id="wizPatentDiscDetailsWrap">
                                <label for="wiz_patent_prior_disclosure_details" class="form-label">Disclosure Date &amp; Venue <span class="required-mark" id="wizPatentDiscReq" hidden>*</span></label>
                                <input type="text" name="patent_prior_disclosure_details" id="wiz_patent_prior_disclosure_details" class="form-control" data-review-label="Disclosure Venue" placeholder="e.g. Oct 12, 2026; ZPPSU CET Auditorium" value="<?= clean($wizOld['patent_prior_disclosure_details'] ?? '') ?>">
                                <div class="wiz-field-error" data-err-for="wiz_patent_prior_disclosure_details"></div>
                            </div>
                        </div>
                    </div>

                    <!-- UTILITY MODEL -->
                    <div class="wiz-cat-panel" data-wiz-panel="Utility Model" hidden>
                        <div class="wiz-field-group">
                            <label for="wiz_um_device_field" class="form-label">Field of the Practical Implement / Device <span class="required-mark">*</span></label>
                            <input type="text" name="um_device_field" id="wiz_um_device_field" class="form-control" data-wiz-req="1" data-review-label="Apparatus Field" placeholder="e.g. Ergonomic Cassava Peeling Tool, Solar Dryer Assembly" value="<?= clean($wizOld['um_device_field'] ?? '') ?>">
                            <div class="wiz-field-error" data-err-for="wiz_um_device_field"></div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_um_existing_drawback" class="form-label">Deficiencies of Conventional Devices <span class="required-mark">*</span></label>
                            <textarea name="um_existing_drawback" id="wiz_um_existing_drawback" class="form-control" rows="3" data-wiz-req="1" data-review-label="Conventional Drawbacks" placeholder="Describe operational difficulties, manual fatigue, maintenance costs, or jamming in traditional models..."><?= clean($wizOld['um_existing_drawback'] ?? '') ?></textarea>
                            <div class="wiz-field-error" data-err-for="wiz_um_existing_drawback"></div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_um_technical_construction" class="form-label">New Physical Configuration &amp; Structural Construction <span class="required-mark">*</span></label>
                            <textarea name="um_technical_construction" id="wiz_um_technical_construction" class="form-control" rows="3" data-wiz-req="1" data-review-label="Structural Construction" placeholder="Describe the spatial arrangement, mechanical connections, or modified part shapes producing practical utility..."><?= clean($wizOld['um_technical_construction'] ?? '') ?></textarea>
                            <div class="wiz-field-error" data-err-for="wiz_um_technical_construction"></div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_um_operational_benefit" class="form-label">Practical Advantages &amp; Operational Utility <span class="required-mark">*</span></label>
                            <textarea name="um_operational_benefit" id="wiz_um_operational_benefit" class="form-control" rows="3" data-wiz-req="1" data-review-label="Operational Utility" placeholder="e.g. Increases processing throughput by 40%, requires no electric power, tool-free blade replacement..."><?= clean($wizOld['um_operational_benefit'] ?? '') ?></textarea>
                            <div class="wiz-field-error" data-err-for="wiz_um_operational_benefit"></div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_um_prototype_status" class="form-label">Prototype Readiness &amp; Verification <span class="required-mark">*</span></label>
                            <?php $umProto = $wizOld['um_prototype_status'] ?? ''; ?>
                            <select name="um_prototype_status" id="wiz_um_prototype_status" class="form-control form-select" data-wiz-req="1" data-review-label="Prototype Readiness">
                                <option value="Functional Working Prototype Fabricated & Tested" <?= $umProto === 'Functional Working Prototype Fabricated & Tested' ? 'selected' : '' ?>>Functional Working Prototype Fabricated &amp; Tested</option>
                                <option value="Laboratory Bench-scale Prototype Built" <?= $umProto === 'Laboratory Bench-scale Prototype Built' ? 'selected' : '' ?>>Laboratory Bench-scale Prototype Built</option>
                                <option value="3D CAD Assembly & Complete Technical Drawings" <?= $umProto === '3D CAD Assembly & Complete Technical Drawings' ? 'selected' : '' ?>>3D CAD Assembly &amp; Complete Technical Drawings</option>
                            </select>
                        </div>
                    </div>

                    <!-- INDUSTRIAL DESIGN -->
                    <div class="wiz-cat-panel" data-wiz-panel="Industrial Design" hidden>
                        <div class="wiz-grid-2">
                            <div class="wiz-field-group">
                                <label for="wiz_id_article_name" class="form-label">Article of Manufacture <span class="required-mark">*</span></label>
                                <input type="text" name="id_article_name" id="wiz_id_article_name" class="form-control" data-wiz-req="1" data-review-label="Article of Manufacture" placeholder="e.g. Modular Bamboo Chair, Handheld Enclosure" value="<?= clean($wizOld['id_article_name'] ?? '') ?>">
                                <div class="wiz-field-error" data-err-for="wiz_id_article_name"></div>
                            </div>
                            <div class="wiz-field-group">
                                <label for="wiz_id_locarno_class" class="form-label">Design Classification <span class="required-mark">*</span></label>
                                <?php $locVal = $wizOld['id_locarno_class'] ?? ''; ?>
                                <select name="id_locarno_class" id="wiz_id_locarno_class" class="form-control form-select" data-wiz-req="1" data-review-label="Locarno Class">
                                    <option value="Class 09: Packages, Containers & Closures" <?= $locVal === 'Class 09: Packages, Containers & Closures' ? 'selected' : '' ?>>Class 09: Packages, Containers &amp; Closures</option>
                                    <option value="Class 14: Telecommunications & Data Processing" <?= $locVal === 'Class 14: Telecommunications & Data Processing' ? 'selected' : '' ?>>Class 14: Telecom &amp; Data Processing Equipment</option>
                                    <option value="Class 06: Furnishing & Interior Articles" <?= $locVal === 'Class 06: Furnishing & Interior Articles' ? 'selected' : '' ?>>Class 06: Furnishing &amp; Furniture Articles</option>
                                    <option value="Class 02: Articles of Clothing & Apparel" <?= $locVal === 'Class 02: Articles of Clothing & Apparel' ? 'selected' : '' ?>>Class 02: Articles of Clothing &amp; Apparel</option>
                                    <option value="Class 12: Means of Transport & Vehicles" <?= $locVal === 'Class 12: Means of Transport & Vehicles' ? 'selected' : '' ?>>Class 12: Means of Transport &amp; Vehicles</option>
                                    <option value="Class 23: Sanitary, Heating & Ventilation" <?= $locVal === 'Class 23: Sanitary, Heating & Ventilation' ? 'selected' : '' ?>>Class 23: Sanitary &amp; Heating Equipment</option>
                                    <option value="Class 99: Miscellaneous / Other Industrial Articles" <?= $locVal === 'Class 99: Miscellaneous / Other Industrial Articles' ? 'selected' : '' ?>>Class 99: Miscellaneous / Other Articles</option>
                                </select>
                            </div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_id_visual_features" class="form-label">Distinctive Visual, Aesthetic &amp; Ornamental Features <span class="required-mark">*</span></label>
                            <textarea name="id_visual_features" id="wiz_id_visual_features" class="form-control" rows="3" data-wiz-req="1" data-review-label="Ornamental Features" placeholder="Describe novel 3D contours, surface ribbing, curves, facets, or bevels (appearance only, not internal mechanics)..."><?= clean($wizOld['id_visual_features'] ?? '') ?></textarea>
                            <div class="wiz-field-error" data-err-for="wiz_id_visual_features"></div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_id_orthographic_views" class="form-label">Standard Orthographic Perspectives Uploaded <span class="required-mark">*</span></label>
                            <input type="text" name="id_orthographic_views" id="wiz_id_orthographic_views" class="form-control" data-wiz-req="1" data-review-label="Orthographic Views" value="<?= clean($wizOld['id_orthographic_views'] ?? 'Perspective, Front, Rear, Left Side, Right Side, Top, and Bottom views included in attachment') ?>">
                            <div class="wiz-field-error" data-err-for="wiz_id_orthographic_views"></div>
                            <div class="wiz-field-hint">7 clear views on a neutral background without dimension lines.</div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_id_novelty_statement" class="form-label">Statement of Novelty <span class="required-mark">*</span></label>
                            <textarea name="id_novelty_statement" id="wiz_id_novelty_statement" class="form-control" rows="3" data-wiz-req="1" data-review-label="Statement of Novelty" placeholder="The novelty of this design resides in the unique asymmetrical curvature combined with..."><?= clean($wizOld['id_novelty_statement'] ?? '') ?></textarea>
                            <div class="wiz-field-error" data-err-for="wiz_id_novelty_statement"></div>
                        </div>
                    </div>

                    <!-- TRADEMARK -->
                    <div class="wiz-cat-panel" data-wiz-panel="Trademark" hidden>
                        <div class="wiz-grid-2">
                            <div class="wiz-field-group">
                                <label for="wiz_tm_mark_type" class="form-label">Type of Mark <span class="required-mark">*</span></label>
                                <?php $tmType = $wizOld['tm_mark_type'] ?? ''; ?>
                                <select name="tm_mark_type" id="wiz_tm_mark_type" class="form-control form-select" data-wiz-req="1" data-review-label="Mark Type">
                                    <option value="Combined Mark (Word with Stylized Graphic Logo)" <?= $tmType === 'Combined Mark (Word with Stylized Graphic Logo)' ? 'selected' : '' ?>>Combined Mark (Word + Graphic Logo)</option>
                                    <option value="Figurative Mark (Logo or Graphic Emblem Only)" <?= $tmType === 'Figurative Mark (Logo or Graphic Emblem Only)' ? 'selected' : '' ?>>Figurative Mark (Logo / Emblem Only)</option>
                                    <option value="Word Mark (Plain Text Name without stylized graphics)" <?= $tmType === 'Word Mark (Plain Text Name without stylized graphics)' ? 'selected' : '' ?>>Word Mark (Plain Text Name Only)</option>
                                    <option value="3D Mark / Container Packaging Shape" <?= $tmType === '3D Mark / Container Packaging Shape' ? 'selected' : '' ?>>3D Mark / Container Packaging Shape</option>
                                </select>
                            </div>
                            <div class="wiz-field-group">
                                <label for="wiz_tm_literal_meaning" class="form-label">Literal Meaning or Translation</label>
                                <input type="text" name="tm_literal_meaning" id="wiz_tm_literal_meaning" class="form-control" data-review-label="Literal Meaning" placeholder="e.g. Arbitrary portmanteau; no foreign meaning" value="<?= clean($wizOld['tm_literal_meaning'] ?? '') ?>">
                            </div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_tm_color_claimed" class="form-label">Color Claim &amp; Specification</label>
                            <input type="text" name="tm_color_claimed" id="wiz_tm_color_claimed" class="form-control" data-review-label="Color Claim" placeholder="e.g. ZPPSU Green (#105430) and Terracotta (#B84718) / None" value="<?= clean($wizOld['tm_color_claimed'] ?? '') ?>">
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_tm_nice_classification" class="form-label">Classification &amp; Specification of Goods / Services <span class="required-mark">*</span></label>
                            <textarea name="tm_nice_classification" id="wiz_tm_nice_classification" class="form-control" rows="3" data-wiz-req="1" data-review-label="Goods / Services (Nice)" placeholder="Class 09: Downloadable mobile software for telemetry;&#10;Class 42: Scientific and technological research services."><?= clean($wizOld['tm_nice_classification'] ?? '') ?></textarea>
                            <div class="wiz-field-error" data-err-for="wiz_tm_nice_classification"></div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_tm_commercial_status" class="form-label">Commercial Use Status (DAU) <span class="required-mark">*</span></label>
                            <?php $tmStat = $wizOld['tm_commercial_status'] ?? ''; ?>
                            <select name="tm_commercial_status" id="wiz_tm_commercial_status" class="form-control form-select" data-wiz-req="1" data-review-label="Commercial Status">
                                <option value="Intent to Use (Mark will be commercialized post-filing)" <?= $tmStat === 'Intent to Use (Mark will be commercialized post-filing)' ? 'selected' : '' ?>>Intent to Use (commercialized post-filing)</option>
                                <option value="Active Commercial Use (Currently in market in the Philippines)" <?= $tmStat === 'Active Commercial Use (Currently in market in the Philippines)' ? 'selected' : '' ?>>Active Commercial Use (currently in market)</option>
                            </select>
                            <div class="wiz-field-hint">Philippine trademark rules mandate a Declaration of Actual Use (DAU) within 3 years of filing.</div>
                        </div>
                    </div>

                    <!-- COPYRIGHT -->
                    <div class="wiz-cat-panel" data-wiz-panel="Copyright" hidden>
                        <div class="wiz-grid-2">
                            <div class="wiz-field-group">
                                <label for="wiz_cr_work_classification" class="form-label">Classification of Creative Work <span class="required-mark">*</span></label>
                                <?php $crCls = $wizOld['cr_work_classification'] ?? ''; ?>
                                <select name="cr_work_classification" id="wiz_cr_work_classification" class="form-control form-select" data-wiz-req="1" data-review-label="Work Classification">
                                    <option value="Class A: Books, Pamphlets, Research Theses, Articles & Manuscripts" <?= $crCls === 'Class A: Books, Pamphlets, Research Theses, Articles & Manuscripts' ? 'selected' : '' ?>>Class A: Books, Theses &amp; Manuscripts</option>
                                    <option value="Class G: Computer Programs, Software Applications & Source Code" <?= $crCls === 'Class G: Computer Programs, Software Applications & Source Code' ? 'selected' : '' ?>>Class G: Computer Programs &amp; Source Code</option>
                                    <option value="Class I: Teaching Modules, Lecture Notes, Syllabi & Instructional Guides" <?= $crCls === 'Class I: Teaching Modules, Lecture Notes, Syllabi & Instructional Guides' ? 'selected' : '' ?>>Class I: Teaching Modules &amp; Syllabi</option>
                                    <option value="Class H: Architectural Drawings, Technical Blueprints & Plans" <?= $crCls === 'Class H: Architectural Drawings, Technical Blueprints & Plans' ? 'selected' : '' ?>>Class H: Architectural Plans &amp; Blueprints</option>
                                    <option value="Class D: Musical Compositions, Lyrics & Soundtracks" <?= $crCls === 'Class D: Musical Compositions, Lyrics & Soundtracks' ? 'selected' : '' ?>>Class D: Musical Compositions &amp; Lyrics</option>
                                    <option value="Class O: Audiovisual Works, Films & Multimedia Presentations" <?= $crCls === 'Class O: Audiovisual Works, Films & Multimedia Presentations' ? 'selected' : '' ?>>Class O: Audiovisual &amp; Multimedia</option>
                                    <option value="Class E: Photographic Works & Original Digital Illustrations" <?= $crCls === 'Class E: Photographic Works & Original Digital Illustrations' ? 'selected' : '' ?>>Class E: Photographic &amp; Digital Art</option>
                                </select>
                            </div>
                            <div class="wiz-field-group">
                                <label for="wiz_cr_creation_year" class="form-label">Year / Date of Creation <span class="required-mark">*</span></label>
                                <input type="text" name="cr_creation_year" id="wiz_cr_creation_year" class="form-control" data-wiz-req="1" data-review-label="Creation Date" placeholder="e.g. 2026 (Completed October 2026)" value="<?= clean($wizOld['cr_creation_year'] ?? date('Y')) ?>">
                                <div class="wiz-field-error" data-err-for="wiz_cr_creation_year"></div>
                            </div>
                        </div>
                        <div class="wiz-grid-2">
                            <div class="wiz-field-group">
                                <label for="wiz_cr_publication_status" class="form-label">Publication Status <span class="required-mark">*</span></label>
                                <?php $crPub = $wizOld['cr_publication_status'] ?? ''; ?>
                                <select name="cr_publication_status" id="wiz_cr_publication_status" class="form-control form-select" data-wiz-req="1" data-review-label="Publication Status">
                                    <option value="Unpublished Work (Private / Academic Archive Deposit)" <?= $crPub === 'Unpublished Work (Private / Academic Archive Deposit)' ? 'selected' : '' ?>>Unpublished Work (Academic Deposit)</option>
                                    <option value="Published Work (Publicly circulated, sold, or printed)" <?= $crPub === 'Published Work (Publicly circulated, sold, or printed)' ? 'selected' : '' ?>>Published Work (Publicly circulated)</option>
                                </select>
                            </div>
                            <div class="wiz-field-group" id="wizCrPubDetailsWrap">
                                <label for="wiz_cr_first_publication_details" class="form-label">First Publication Date &amp; Place <span class="required-mark" id="wizCrPubReq" hidden>*</span></label>
                                <input type="text" name="cr_first_publication_details" id="wiz_cr_first_publication_details" class="form-control" data-review-label="Publication Details" placeholder="e.g. March 20, 2026, Zamboanga City" value="<?= clean($wizOld['cr_first_publication_details'] ?? '') ?>">
                                <div class="wiz-field-error" data-err-for="wiz_cr_first_publication_details"></div>
                            </div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="wiz_cr_co_authors" class="form-label">Authors &amp; Academic Contribution Allocation <span class="required-mark">*</span></label>
                            <textarea name="cr_co_authors" id="wiz_cr_co_authors" class="form-control" rows="2" data-wiz-req="1" data-review-label="Contribution Allocation" placeholder="e.g. DELA CRUZ, JUAN A. (Lead - 50%), SANTOS, MARIA B. (Co-Author - 50%)"><?= clean($wizOld['cr_co_authors'] ?? ($wizPrimaryAuthor . ' (Sole Author - 100%)')) ?></textarea>
                            <div class="wiz-field-error" data-err-for="wiz_cr_co_authors"></div>
                        </div>
                        <div class="wiz-grid-2">
                            <div class="wiz-field-group">
                                <label for="wiz_cr_institutional_funding" class="form-label">Institutional Funding Source <span class="required-mark">*</span></label>
                                <?php $crFund = $wizOld['cr_institutional_funding'] ?? ''; ?>
                                <select name="cr_institutional_funding" id="wiz_cr_institutional_funding" class="form-control form-select" data-wiz-req="1" data-review-label="Funding Source">
                                    <option value="Regular University Employment Duties / Institutional Work" <?= $crFund === 'Regular University Employment Duties / Institutional Work' ? 'selected' : '' ?>>Regular University Employment Duties</option>
                                    <option value="Funded by University Institutional R&D Grant" <?= $crFund === 'Funded by University Institutional R&D Grant' ? 'selected' : '' ?>>University Institutional R&amp;D Grant</option>
                                    <option value="Funded by External Agency (DOST / CHED / DA)" <?= $crFund === 'Funded by External Agency (DOST / CHED / DA)' ? 'selected' : '' ?>>External Agency (DOST / CHED / DA)</option>
                                    <option value="Independent Academic Study / Student Capstone" <?= $crFund === 'Independent Academic Study / Student Capstone' ? 'selected' : '' ?>>Independent Study / Student Capstone</option>
                                </select>
                            </div>
                            <div class="wiz-field-group">
                                <label for="wiz_cr_specimen_description" class="form-label">Nature of Deposited Specimen <span class="required-mark">*</span></label>
                                <input type="text" name="cr_specimen_description" id="wiz_cr_specimen_description" class="form-control" data-wiz-req="1" data-review-label="Deposited Specimen" placeholder="e.g. Complete 85-page Thesis Manuscript PDF" value="<?= clean($wizOld['cr_specimen_description'] ?? '') ?>">
                                <div class="wiz-field-error" data-err-for="wiz_cr_specimen_description"></div>
                            </div>
                        </div>
                    </div>

                    <!-- OTHERS -->
                    <div class="wiz-cat-panel" data-wiz-panel="Others" hidden>
                        <div class="wiz-field-group">
                            <label for="wiz_other_ip_summary" class="form-label">Detailed Scope &amp; Technical / Creative Summary <span class="required-mark">*</span></label>
                            <textarea name="other_ip_summary" id="wiz_other_ip_summary" class="form-control" rows="5" data-wiz-req="1" data-review-label="Scope &amp; Summary" placeholder="Explain the key novelty, distinctive characteristics, functional elements, or creative works embodied in this submission..."><?= clean($wizOld['other_ip_summary'] ?? '') ?></textarea>
                            <div class="wiz-field-error" data-err-for="wiz_other_ip_summary"></div>
                        </div>
                    </div>

                    <!-- Supplemental Notes (All Categories, Optional) -->
                    <div class="wiz-field-group wiz-supplemental-wrap">
                        <div class="form-label-row">
                            <label for="wiz_description" class="form-label">Executive Summary &amp; Supplemental Notes</label>
                            <span class="optional-badge">Optional</span>
                        </div>
                        <textarea name="description" id="wiz_description" class="form-control" rows="2" placeholder="Optional extra project context, prior search references, or special notes for the examiner..."><?= clean($wizOld['description'] ?? '') ?></textarea>
                    </div>
                </section>

                <!-- =========================================================
                     STEP 3: STRICT PDF ATTACHMENTS & CHECKLIST
                     ========================================================= -->
                <section class="wiz-pane" data-wiz-step="3" aria-label="Step 3: Supporting PDF Documents" hidden>
                    <div class="wiz-section-bar">
                        <span class="wiz-section-tag">03</span>
                        <div>
                            <div class="wiz-section-heading">Supporting PDF Documents <span class="required-mark">*</span></div>
                            <div class="wiz-section-sub">Attach at least one authentic <code>.pdf</code> document (max <?= $wizMaxMb ?> MB each). Non-PDF files are blocked.</div>
                        </div>
                    </div>

                    <div class="wiz-dropzone" id="wizDropzone" tabindex="0" role="button" aria-label="Upload PDF documents. Press Enter or click to browse.">
                        <input
                            type="file"
                            name="documents[]"
                            id="wiz_documents"
                            class="sr-only"
                            multiple
                            accept=".pdf,application/pdf"
                        >
                        <div class="wiz-dropzone-icon">
                            <i data-lucide="file-up" style="width:22px;height:22px;"></i>
                        </div>
                        <div class="wiz-dropzone-title">Drop PDF files here, or <span class="wiz-dropzone-link">browse files</span></div>
                        <div class="wiz-dropzone-meta">Accepted format: <strong>PDF (.pdf) only</strong> &middot; Up to <?= $wizMaxMb ?> MB per file &middot; Multiple files supported</div>
                    </div>
                    <div class="wiz-field-error" id="wizFileError" data-err-for="wiz_documents" role="alert"></div>

                    <!-- Live Queued PDF List -->
                    <div class="wiz-file-list" id="wizFileList" hidden></div>

                    <!-- Dynamic Category Documentary Checklist (rounded gray section box) -->
                    <div class="wiz-checklist-box">
                        <div class="wiz-checklist-head">
                            <i data-lucide="check-square" style="width:15px;height:15px;color:var(--color-primary-600);"></i>
                            <span id="wizChecklistHeading">Recommended PDF Deliverables</span>
                        </div>

                        <ul class="wiz-checklist-items" data-wiz-checklist="Patent" hidden>
                            <li><strong>Complete Specification (PDF):</strong> Technical Field, Background, Detailed Description, and Abstract.</li>
                            <li><strong>Formal Claims Sheet (PDF):</strong> Numbered independent and dependent claims defining scope.</li>
                            <li><strong>Technical Drawings &amp; Schematics (PDF):</strong> Figures with numerical callouts matching the specification.</li>
                            <li><strong>Deed of Assignment / IP Conforme (PDF):</strong> Validating ownership under ZPPSU IP Policy.</li>
                            <li><strong>Grace Period Evidence (if disclosed):</strong> Thesis defense approval sheet within 12 months of filing.</li>
                        </ul>

                        <ul class="wiz-checklist-items" data-wiz-checklist="Utility Model" hidden>
                            <li><strong>Technical Description (PDF):</strong> Explanation of physical assembly, parts, and practical utility.</li>
                            <li><strong>Assembly Drawings (PDF):</strong> Exploded or sectional views illustrating component connections.</li>
                            <li><strong>Prototype Documentation (PDF):</strong> Compiled photos or 3D renders exported into a clean PDF sheet.</li>
                        </ul>

                        <ul class="wiz-checklist-items" data-wiz-checklist="Industrial Design" hidden>
                            <li><strong>7 Standard Perspectives (PDF):</strong> Perspective, Front, Rear, Top, Bottom, Left, and Right views compiled in PDF.</li>
                            <li><strong>Clean Neutral Background:</strong> No shadows, dimension lines, or technical annotations.</li>
                            <li><strong>Ornamental Focus:</strong> Drawings must depict visual shape and surface aesthetics only.</li>
                        </ul>

                        <ul class="wiz-checklist-items" data-wiz-checklist="Trademark" hidden>
                            <li><strong>High-Resolution Mark Specimen (PDF):</strong> Clear logo or wordmark exported to a clean white PDF sheet.</li>
                            <li><strong>Goods &amp; Services List (PDF):</strong> Explicit Nice Classification product/service listing.</li>
                            <li><strong>DAU Readiness:</strong> Retain commercial packaging or invoice proof for the 3-year DAU filing.</li>
                        </ul>

                        <ul class="wiz-checklist-items" data-wiz-checklist="Copyright" hidden>
                            <li><strong>Official Deposit Specimen (PDF):</strong> Complete manuscript, source code listing, teaching module, or plans.</li>
                            <li><strong>Co-Author Conforme (PDF):</strong> Signed agreement confirming percentage shares among creators.</li>
                            <li><strong>Affiliation Declaration:</strong> Distinguishing institutional work from independent study.</li>
                        </ul>

                        <ul class="wiz-checklist-items" data-wiz-checklist="Others" hidden>
                            <li><strong>Complete Specification (PDF):</strong> Comprehensive description of the work, method, or composition.</li>
                            <li><strong>Supporting Figures / Diagrams (PDF):</strong> Blueprints, renderings, or sample sheets compiled as PDF.</li>
                            <li><strong>Authorship Conforme (PDF):</strong> Documentation of contributing authors and affiliation.</li>
                        </ul>

                        <ul class="wiz-checklist-items" data-wiz-checklist="default">
                            <li>Attach at least one clean <strong>PDF (.pdf)</strong> document — non-PDF files are blocked automatically.</li>
                            <li>Additional revised PDFs can be uploaded later if the IPO requests revisions.</li>
                        </ul>
                    </div>
                </section>

                <!-- =========================================================
                     STEP 4: CHECK YOUR ANSWERS & SUBMIT (GOV.UK PATTERN)
                     ========================================================= -->
                <section class="wiz-pane" data-wiz-step="4" aria-label="Step 4: Review and Submit" hidden>
                    <div class="wiz-section-bar">
                        <span class="wiz-section-tag">04</span>
                        <div>
                            <div class="wiz-section-heading">Review Your Application</div>
                            <div class="wiz-section-sub">Check every detail before submitting for ZPPSU-IPO formality screening.</div>
                        </div>
                    </div>

                    <!-- Summary Card 1: Overview -->
                    <div class="wiz-review-group">
                        <div class="wiz-review-group-head">
                            <span>1. Classification &amp; Authorship</span>
                            <button type="button" class="wiz-text-btn" data-goto-step="1">Edit</button>
                        </div>
                        <div class="dossier-summary-box">
                            <dl class="dossier-summary-list" id="wizReviewOverview"></dl>
                        </div>
                    </div>

                    <!-- Summary Card 2: Disclosure -->
                    <div class="wiz-review-group">
                        <div class="wiz-review-group-head">
                            <span>2. Technical Disclosure</span>
                            <button type="button" class="wiz-text-btn" data-goto-step="2">Edit</button>
                        </div>
                        <div class="dossier-summary-box">
                            <dl class="dossier-summary-list" id="wizReviewDisclosure"></dl>
                        </div>
                    </div>

                    <!-- Summary Card 3: Attachments -->
                    <div class="wiz-review-group">
                        <div class="wiz-review-group-head">
                            <span>3. PDF Attachments</span>
                            <button type="button" class="wiz-text-btn" data-goto-step="3">Edit</button>
                        </div>
                        <div class="dossier-summary-box">
                            <dl class="dossier-summary-list" id="wizReviewFiles"></dl>
                        </div>
                    </div>

                    <!-- Honest Attestation -->
                    <label class="wiz-attest-box" id="wizAttestBox" for="wiz_attestation">
                        <input type="checkbox" id="wiz_attestation" value="1">
                        <span>I confirm that the disclosed information is accurate, original to the listed author(s), and submitted in accordance with ZPPSU Institutional IP guidelines. <span class="required-mark">*</span></span>
                    </label>
                    <div class="wiz-field-error" data-err-for="wiz_attestation"></div>

                    <!-- Compact 3-Stage Pipeline Footnote -->
                    <div class="wiz-pipeline-strip" aria-label="What happens next">
                        <div class="wiz-pipe-step"><strong>1. Verification</strong><span>IPO screens PDFs &amp; assigns evaluator</span></div>
                        <span class="wiz-pipe-arrow" aria-hidden="true">&rarr;</span>
                        <div class="wiz-pipe-step"><strong>2. Technical Review</strong><span>Merit check &amp; recommendation</span></div>
                        <span class="wiz-pipe-arrow" aria-hidden="true">&rarr;</span>
                        <div class="wiz-pipe-step"><strong>3. Final Approval</strong><span>Sequential registry certificate</span></div>
                    </div>
                </section>
            </div><!-- /.wiz-body -->

            <!-- Pinned Footer Controls (never jump vertically between steps) -->
            <div class="wiz-footer">
                <div class="wiz-footer-left">
                    <button type="button" class="btn btn-outline" id="wizBackBtn" hidden style="display:none;">
                        <i data-lucide="arrow-left" style="width:15px;height:15px;"></i>
                        Back
                    </button>
                    <button type="button" class="btn btn-outline" id="wizCancelBtn">
                        Cancel
                    </button>
                </div>
                <div class="wiz-footer-right">
                    <span class="wiz-footer-hint" id="wizFooterHint">Next: Disclosure</span>
                    <button type="button" class="btn btn-primary" id="wizNextBtn">
                        Continue
                        <i data-lucide="arrow-right" style="width:15px;height:15px;"></i>
                    </button>
                    <button type="submit" class="btn btn-primary" id="wizSubmitBtn" hidden style="display:none;">
                        <i data-lucide="send" style="width:15px;height:15px;"></i>
                        Submit Application
                    </button>
                </div>
            </div>
        </form>
    </div><!-- /.wiz-dialog -->
</div><!-- /.wiz-overlay -->
