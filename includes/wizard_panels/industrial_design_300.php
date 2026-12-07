<?php
/**
 * includes/wizard_panels/industrial_design_300.php
 * Official IPOPHL Form 300 — Industrial Design Registration Request (Pages 1–2).
 */
$idOldAttrs = is_array($wizOld['id_filing_attrs'] ?? null) ? $wizOld['id_filing_attrs'] : ['Direct'];
$idIsDiv    = in_array('Divisional', $idOldAttrs, true);
$idHasPrio  = in_array('w/ Claim of Priority', $idOldAttrs, true);
$idAppType  = $wizOld['id_app_type'] ?? 'Individual';
$idEntSize  = $wizOld['id_entity_size'] ?? 'Small';
$idIsDes    = array_key_exists('id_app_is_designer', $wizOld) ? !empty($wizOld['id_app_is_designer']) : true;
$idHasTk    = $wizOld['id_has_tk'] ?? 'No';
$idHasIksp  = $wizOld['id_has_iksp'] ?? 'No';

$pfFirst   = $wizPrefill['first_name'] ?? '';
$pfMiddle  = $wizPrefill['middle_name'] ?? '';
$pfLast    = $wizPrefill['last_name'] ?? '';
$pfEmail   = $wizPrefill['email'] ?? '';
$pfContact = $wizPrefill['contact_number'] ?? '';
$pfStreet  = $wizPrefill['address'] ?? '';
?>
<div class="wiz-cat-panel ipf-panel" data-wiz-panel="Industrial Design" hidden>
    <div class="ipf-form-badge-row">
        <span class="ipf-form-code">IPOPHL FORM 300</span>
        <span class="ipf-form-caption">Industrial Design Registration Request (Pages 1&ndash;2) &middot; Checklist &amp; embodiments in Step 3.</span>
    </div>

    <div class="ipf-linked-title">
        <span class="ipf-linked-kicker">Title of Industrial Design (from Step 1)</span>
        <strong data-ipf-mirror-title>&mdash;</strong>
    </div>

    <!-- FILING ATTRIBUTES + CONDITIONAL DIVISIONAL / PRIORITY -->
    <div class="ipf-card">
        <div class="ipf-card-head">
            <span class="ipf-card-num">1</span>
            <div>
                <div class="ipf-card-title">Filing Classification</div>
                <div class="ipf-card-sub">Select applicable request attributes from the Form 300 header.</div>
            </div>
        </div>
        <div class="ipf-card-body">
            <fieldset class="ipf-fieldset">
                <legend class="form-label">Request Type <span class="required-mark">*</span></legend>
                <div class="ipf-chip-group">
                    <?php foreach (['Direct' => 'id_fa_direct', 'Divisional' => 'id_fa_div', 'w/ Claim of Priority' => 'id_fa_prio', 'Embodiment/s' => 'id_fa_emb'] as $lbl => $cid): ?>
                        <input type="checkbox" name="id_filing_attrs[]" id="<?= $cid ?>" value="<?= clean($lbl) ?>" class="ipf-sr-input" <?= in_array($lbl, $idOldAttrs, true) ? 'checked' : '' ?>>
                        <label for="<?= $cid ?>" class="ipf-chip"><?= clean($lbl) ?></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <div class="ipf-cond-box" id="idDivisionalWrap" <?= $idIsDiv ? '' : 'hidden' ?>>
                <div class="ipf-subhead" style="margin-top:0;">Divisional Information</div>
                <div class="ipf-grid-2">
                    <div class="wiz-field-group" style="margin-bottom:0;">
                        <label for="id_div_parent_no" class="form-label">Parent Application No. <span class="required-mark">*</span></label>
                        <input type="text" name="id_div_parent_no" id="id_div_parent_no" class="form-control" maxlength="80" value="<?= clean($wizOld['id_div_parent_no'] ?? '') ?>">
                        <div class="wiz-field-error" data-err-for="id_div_parent_no"></div>
                    </div>
                    <div class="wiz-field-group" style="margin-bottom:0;">
                        <label for="id_div_parent_date" class="form-label">Parent Application Filing Date <span class="required-mark">*</span></label>
                        <input type="date" name="id_div_parent_date" id="id_div_parent_date" class="form-control" value="<?= clean($wizOld['id_div_parent_date'] ?? '') ?>">
                        <div class="wiz-field-error" data-err-for="id_div_parent_date"></div>
                    </div>
                </div>
            </div>

            <div class="ipf-cond-box" id="idPrioWrap" <?= $idHasPrio ? '' : 'hidden' ?>>
                <div class="ipf-repeat-head">
                    <strong>Priority Claim/s (Foreign Filing)</strong>
                    <button type="button" class="btn btn-outline btn-sm" id="idAddPrioBtn">+ Add Priority Claim</button>
                </div>
                <div id="idPrioList" class="ipf-repeat-list" style="margin-top:8px;"></div>
                <div class="wiz-field-error" data-err-for="id_priorities"></div>
            </div>
        </div>
    </div>

    <!-- APPLICANT INFORMATION -->
    <div class="ipf-card">
        <div class="ipf-card-head">
            <span class="ipf-card-num">2</span>
            <div>
                <div class="ipf-card-title">Applicant Information</div>
                <div class="ipf-card-sub">At least one applicant is mandatory. Auto-filled from your ZPPSU profile.</div>
            </div>
        </div>
        <div class="ipf-card-body">
            <div class="ipf-grid-2">
                <div class="wiz-field-group">
                    <label for="id_app_type" class="form-label">Type of Applicant <span class="required-mark">*</span></label>
                    <select name="id_app_type" id="id_app_type" class="form-control form-select">
                        <?php foreach (['Individual','Company / Corporation','School','Government'] as $at): ?>
                            <option value="<?= clean($at) ?>" <?= $idAppType === $at ? 'selected' : '' ?>><?= clean($at) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <fieldset class="ipf-fieldset">
                    <legend class="form-label">Entity Size <span class="required-mark">*</span></legend>
                    <div class="ipf-chip-group">
                        <input type="radio" name="id_entity_size" id="id_ent_small" value="Small" class="ipf-sr-input" <?= $idEntSize === 'Small' ? 'checked' : '' ?>>
                        <label for="id_ent_small" class="ipf-chip">Small (&le; &#8369;100M)</label>
                        <input type="radio" name="id_entity_size" id="id_ent_big" value="Big" class="ipf-sr-input" <?= $idEntSize === 'Big' ? 'checked' : '' ?>>
                        <label for="id_ent_big" class="ipf-chip">Big (&gt; &#8369;100M)</label>
                    </div>
                </fieldset>
            </div>

            <div class="ipf-cond-box" id="idOrgWrap" <?= $idAppType !== 'Individual' ? '' : 'hidden' ?>>
                <div class="ipf-grid-2">
                    <div class="wiz-field-group" style="margin-bottom:0;">
                        <label for="id_org_name" class="form-label">Name of Company / Corp. / Gov't Agency / School <span class="required-mark">*</span></label>
                        <input type="text" name="id_org_name" id="id_org_name" class="form-control" maxlength="200" value="<?= clean($wizOld['id_org_name'] ?? '') ?>" placeholder="e.g. Zamboanga Peninsula Polytechnic State University">
                        <div class="wiz-field-error" data-err-for="id_org_name"></div>
                    </div>
                    <div class="wiz-field-group" style="margin-bottom:0;">
                        <label for="id_position" class="form-label">Position / Title</label>
                        <input type="text" name="id_position" id="id_position" class="form-control" maxlength="120" value="<?= clean($wizOld['id_position'] ?? '') ?>" placeholder="e.g. Faculty Researcher / President">
                    </div>
                </div>
            </div>

            <div class="ipf-grid-4">
                <div class="wiz-field-group">
                    <label for="id_app_last" class="form-label">Last Name <span class="required-mark">*</span></label>
                    <input type="text" name="id_app_last" id="id_app_last" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['id_app_last'] ?? $pfLast) ?>">
                    <div class="wiz-field-error" data-err-for="id_app_last"></div>
                </div>
                <div class="wiz-field-group">
                    <label for="id_app_first" class="form-label">First Name <span class="required-mark">*</span></label>
                    <input type="text" name="id_app_first" id="id_app_first" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['id_app_first'] ?? $pfFirst) ?>">
                    <div class="wiz-field-error" data-err-for="id_app_first"></div>
                </div>
                <div class="wiz-field-group">
                    <label for="id_app_middle" class="form-label">Middle Name</label>
                    <input type="text" name="id_app_middle" id="id_app_middle" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['id_app_middle'] ?? $pfMiddle) ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="id_app_sex" class="form-label">Sex</label>
                    <?php $iSex = $wizOld['id_app_sex'] ?? ''; ?>
                    <select name="id_app_sex" id="id_app_sex" class="form-control form-select">
                        <option value="">Select</option>
                        <option value="Male" <?= $iSex === 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= $iSex === 'Female' ? 'selected' : '' ?>>Female</option>
                    </select>
                </div>
            </div>

            <div class="ipf-grid-2">
                <div class="wiz-field-group">
                    <label for="id_app_street" class="form-label">Address (Street, Village, Subdivision, Barangay)</label>
                    <input type="text" name="id_app_street" id="id_app_street" class="form-control" maxlength="200" value="<?= clean($wizOld['id_app_street'] ?? $pfStreet) ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="id_app_city" class="form-label">Town / City <span class="required-mark">*</span></label>
                    <input type="text" name="id_app_city" id="id_app_city" class="form-control" maxlength="100" value="<?= clean($wizOld['id_app_city'] ?? 'Zamboanga City') ?>">
                    <div class="wiz-field-error" data-err-for="id_app_city"></div>
                </div>
            </div>

            <div class="ipf-grid-3">
                <div class="wiz-field-group">
                    <label for="id_app_province" class="form-label">Province / State</label>
                    <input type="text" name="id_app_province" id="id_app_province" class="form-control" maxlength="100" value="<?= clean($wizOld['id_app_province'] ?? 'Zamboanga del Sur') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="id_app_zip" class="form-label">Zip Code</label>
                    <input type="text" name="id_app_zip" id="id_app_zip" class="form-control" maxlength="20" value="<?= clean($wizOld['id_app_zip'] ?? '7000') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="id_app_country" class="form-label">Country of Residence <span class="required-mark">*</span></label>
                    <input type="text" name="id_app_country" id="id_app_country" class="form-control" maxlength="80" value="<?= clean($wizOld['id_app_country'] ?? 'Philippines') ?>">
                    <div class="wiz-field-error" data-err-for="id_app_country"></div>
                </div>
            </div>

            <div class="ipf-grid-3">
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="id_app_contact" class="form-label">Contact No.</label>
                    <input type="text" name="id_app_contact" id="id_app_contact" class="form-control" maxlength="40" value="<?= clean($wizOld['id_app_contact'] ?? $pfContact) ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="id_app_email" class="form-label">Email Address <span class="required-mark">*</span></label>
                    <input type="email" name="id_app_email" id="id_app_email" class="form-control" maxlength="150" autocomplete="email" value="<?= clean($wizOld['id_app_email'] ?? $pfEmail) ?>">
                    <div class="wiz-field-error" data-err-for="id_app_email"></div>
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="id_app_nationality" class="form-label">Nationality <span class="required-mark">*</span></label>
                    <input type="text" name="id_app_nationality" id="id_app_nationality" class="form-control" maxlength="60" value="<?= clean($wizOld['id_app_nationality'] ?? 'Filipino') ?>">
                    <div class="wiz-field-error" data-err-for="id_app_nationality"></div>
                </div>
            </div>

            <div class="ipf-toggle-row">
                <label for="id_app_is_designer" class="ipf-inline-check">
                    <input type="checkbox" name="id_app_is_designer" id="id_app_is_designer" value="1" <?= $idIsDes ? 'checked' : '' ?>>
                    <span><strong>The Applicant is also the Designer</strong> &mdash; uncheck if the designer is a different person</span>
                </label>
            </div>
        </div>
    </div>

    <!-- DESIGNER INFORMATION (Always supports co-designers; required if !is_designer) -->
    <div class="ipf-card" id="idDesignersCard">
        <div class="ipf-card-head">
            <span class="ipf-card-num">3</span>
            <div style="flex:1;min-width:0;">
                <div class="ipf-card-title">Designer Information <span id="idDesReqBadge" class="optional-badge"><?= $idIsDes ? 'Optional co-designers' : 'Mandatory' ?></span></div>
                <div class="ipf-card-sub">Required when the Designer differs from the Applicant; add co-designers for Form 110 continuation.</div>
            </div>
            <button type="button" class="btn btn-outline btn-sm" id="idAddDesignerBtn">+ Add Designer</button>
        </div>
        <div class="ipf-card-body">
            <div id="idDesignersList" class="ipf-repeat-list"></div>
            <div class="wiz-field-hint" id="idDesignersEmptyHint">No additional designers added yet.</div>
            <div class="wiz-field-error" data-err-for="id_designers"></div>
        </div>
    </div>

    <!-- RESIDENT AGENT / AUTHORIZED REPRESENTATIVE (Optional collapsible) -->
    <details class="ipf-details" <?= !empty($wizOld['id_agent_last']) ? 'open' : '' ?>>
        <summary class="ipf-details-summary">
            <span>Resident Agent / Authorized Representative (if supplied)</span>
            <span class="ipf-details-tag">Optional</span>
        </summary>
        <div class="ipf-details-body">
            <div class="ipf-grid-3">
                <div class="wiz-field-group">
                    <label for="id_agent_no" class="form-label">Agent Number</label>
                    <input type="text" name="id_agent_no" id="id_agent_no" class="form-control" maxlength="60" value="<?= clean($wizOld['id_agent_no'] ?? '') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="id_agent_company" class="form-label">Company / Law Firm Name</label>
                    <input type="text" name="id_agent_company" id="id_agent_company" class="form-control" maxlength="180" value="<?= clean($wizOld['id_agent_company'] ?? '') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="id_agent_position" class="form-label">Position</label>
                    <input type="text" name="id_agent_position" id="id_agent_position" class="form-control" maxlength="100" value="<?= clean($wizOld['id_agent_position'] ?? '') ?>">
                </div>
            </div>
            <div class="ipf-grid-4">
                <div class="wiz-field-group">
                    <label for="id_agent_last" class="form-label">Last Name</label>
                    <input type="text" name="id_agent_last" id="id_agent_last" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['id_agent_last'] ?? '') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="id_agent_first" class="form-label">First Name</label>
                    <input type="text" name="id_agent_first" id="id_agent_first" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['id_agent_first'] ?? '') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="id_agent_middle" class="form-label">Middle Name</label>
                    <input type="text" name="id_agent_middle" id="id_agent_middle" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['id_agent_middle'] ?? '') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="id_agent_sex" class="form-label">Sex</label>
                    <?php $agSex = $wizOld['id_agent_sex'] ?? ''; ?>
                    <select name="id_agent_sex" id="id_agent_sex" class="form-control form-select">
                        <option value="">Select</option>
                        <option value="Male" <?= $agSex === 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= $agSex === 'Female' ? 'selected' : '' ?>>Female</option>
                    </select>
                </div>
            </div>
            <div class="ipf-grid-3">
                <div class="wiz-field-group">
                    <label for="id_agent_street" class="form-label">Address</label>
                    <input type="text" name="id_agent_street" id="id_agent_street" class="form-control" maxlength="200" value="<?= clean($wizOld['id_agent_street'] ?? '') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="id_agent_city" class="form-label">Town / City</label>
                    <input type="text" name="id_agent_city" id="id_agent_city" class="form-control" maxlength="100" value="<?= clean($wizOld['id_agent_city'] ?? '') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="id_agent_province" class="form-label">Province / State</label>
                    <input type="text" name="id_agent_province" id="id_agent_province" class="form-control" maxlength="100" value="<?= clean($wizOld['id_agent_province'] ?? '') ?>">
                </div>
            </div>
            <div class="ipf-grid-4">
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="id_agent_zip" class="form-label">Zip Code</label>
                    <input type="text" name="id_agent_zip" id="id_agent_zip" class="form-control" maxlength="20" value="<?= clean($wizOld['id_agent_zip'] ?? '') ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="id_agent_country" class="form-label">Country</label>
                    <input type="text" name="id_agent_country" id="id_agent_country" class="form-control" maxlength="80" value="<?= clean($wizOld['id_agent_country'] ?? '') ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="id_agent_contact" class="form-label">Contact No.</label>
                    <input type="text" name="id_agent_contact" id="id_agent_contact" class="form-control" maxlength="40" value="<?= clean($wizOld['id_agent_contact'] ?? '') ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="id_agent_email" class="form-label">Email Address</label>
                    <input type="email" name="id_agent_email" id="id_agent_email" class="form-control" maxlength="150" autocomplete="off" value="<?= clean($wizOld['id_agent_email'] ?? '') ?>">
                </div>
            </div>
            <div class="wiz-field-group" style="margin-top:8px;margin-bottom:0;">
                <label for="id_agent_nationality" class="form-label">Nationality</label>
                <input type="text" name="id_agent_nationality" id="id_agent_nationality" class="form-control" maxlength="60" value="<?= clean($wizOld['id_agent_nationality'] ?? '') ?>">
            </div>
        </div>
    </details>

    <!-- MANDATORY ADDITIONAL INFORMATION (Page 2 — RA 10055) -->
    <div class="ipf-card">
        <div class="ipf-card-head">
            <span class="ipf-card-num">4</span>
            <div>
                <div class="ipf-card-title">Additional Information <span class="required-mark">*</span></div>
                <div class="ipf-card-sub">Mandatory declarations under R.A. 10055 and IPOPHL&ndash;NCIP J.A.O. No. 1, 2016.</div>
            </div>
        </div>
        <div class="ipf-card-body ipf-qa-stack">
            <div class="ipf-qa-row">
                <div class="ipf-qa-top">
                    <span class="ipf-qa-label">1. Consists of, or relates to, <strong>traditional knowledge</strong> (R.A. 10055)?</span>
                    <div class="ipf-chip-group is-compact">
                        <input type="radio" name="id_has_tk" id="id_tk_no" value="No" class="ipf-sr-input" <?= $idHasTk === 'No' ? 'checked' : '' ?>>
                        <label for="id_tk_no" class="ipf-chip">No</label>
                        <input type="radio" name="id_has_tk" id="id_tk_yes" value="Yes" class="ipf-sr-input" <?= $idHasTk === 'Yes' ? 'checked' : '' ?>>
                        <label for="id_tk_yes" class="ipf-chip">Yes</label>
                    </div>
                </div>
                <div class="ipf-cond-box" id="idTkWrap" <?= $idHasTk === 'Yes' ? '' : 'hidden' ?>>
                    <label for="id_tk_details" class="form-label">Specify nature and source of origin of Traditional Knowledge <span class="required-mark">*</span></label>
                    <textarea name="id_tk_details" id="id_tk_details" class="form-control" rows="2" maxlength="400"><?= clean($wizOld['id_tk_details'] ?? '') ?></textarea>
                    <div class="wiz-field-error" data-err-for="id_tk_details"></div>
                </div>
            </div>

            <div class="ipf-qa-row">
                <div class="ipf-qa-top">
                    <span class="ipf-qa-label">2. Consists of, or relates to, <strong>Indigenous Knowledge Systems and Practices (IKSP)</strong>?</span>
                    <div class="ipf-chip-group is-compact">
                        <input type="radio" name="id_has_iksp" id="id_iksp_no" value="No" class="ipf-sr-input" <?= $idHasIksp === 'No' ? 'checked' : '' ?>>
                        <label for="id_iksp_no" class="ipf-chip">No</label>
                        <input type="radio" name="id_has_iksp" id="id_iksp_yes" value="Yes" class="ipf-sr-input" <?= $idHasIksp === 'Yes' ? 'checked' : '' ?>>
                        <label for="id_iksp_yes" class="ipf-chip">Yes</label>
                    </div>
                </div>
                <div class="ipf-cond-box" id="idIkspWrap" <?= $idHasIksp === 'Yes' ? '' : 'hidden' ?>>
                    <label for="id_iksp_details" class="form-label">Specify nature and source of origin of IKSP <span class="required-mark">*</span></label>
                    <textarea name="id_iksp_details" id="id_iksp_details" class="form-control" rows="2" maxlength="400"><?= clean($wizOld['id_iksp_details'] ?? '') ?></textarea>
                    <div class="wiz-field-error" data-err-for="id_iksp_details"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- OPTIONAL INLINE TECHNICAL SUMMARY FOR EVALUATOR PREVIEW -->
    <details class="ipf-details" open>
        <summary class="ipf-details-summary">
            <span>Design Summary for Quick Evaluator Preview</span>
            <span class="ipf-details-tag">Optional &middot; PDF holds 7-view plates</span>
        </summary>
        <div class="ipf-details-body">
            <div class="ipf-grid-2">
                <div class="wiz-field-group">
                    <label for="wiz_id_article_name" class="form-label">Article of Manufacture</label>
                    <input type="text" name="id_article_name" id="wiz_id_article_name" class="form-control" maxlength="200" placeholder="e.g. Modular Bamboo Chair, Handheld Enclosure" value="<?= clean($wizOld['id_article_name'] ?? '') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="wiz_id_locarno_class" class="form-label">Locarno Design Classification</label>
                    <?php $locVal = $wizOld['id_locarno_class'] ?? ''; ?>
                    <select name="id_locarno_class" id="wiz_id_locarno_class" class="form-control form-select">
                        <option value="">&mdash; Select if known &mdash;</option>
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
                <label for="wiz_id_visual_features" class="form-label">Distinctive Visual, Aesthetic &amp; Ornamental Features</label>
                <textarea name="id_visual_features" id="wiz_id_visual_features" class="form-control" rows="2" placeholder="Describe 3D contours, ribbing, curves, facets, or bevels (appearance only)..."><?= clean($wizOld['id_visual_features'] ?? '') ?></textarea>
            </div>
            <div class="wiz-field-group" style="margin-bottom:0;">
                <label for="wiz_id_novelty_statement" class="form-label">Statement of Novelty</label>
                <textarea name="id_novelty_statement" id="wiz_id_novelty_statement" class="form-control" rows="2" placeholder="Optional brief novelty summary..."><?= clean($wizOld['id_novelty_statement'] ?? '') ?></textarea>
            </div>
        </div>
    </details>

    <!-- Templates -->
    <template id="idDesignerTpl">
        <div class="ipf-repeat-card" data-designer-card>
            <div class="ipf-repeat-card-bar">
                <strong class="ipf-repeat-idx">Designer #__N__</strong>
                <button type="button" class="btn btn-outline btn-sm" data-ipf-remove-card aria-label="Remove designer">Remove</button>
            </div>
            <div class="ipf-grid-4">
                <div class="wiz-field-group">
                    <label for="id_dl___I__" class="form-label">Last Name <span class="required-mark">*</span></label>
                    <input type="text" name="id_des_last[]" id="id_dl___I__" data-uppercase class="form-control uppercase-input" maxlength="100">
                </div>
                <div class="wiz-field-group">
                    <label for="id_df___I__" class="form-label">First Name <span class="required-mark">*</span></label>
                    <input type="text" name="id_des_first[]" id="id_df___I__" data-uppercase class="form-control uppercase-input" maxlength="100">
                </div>
                <div class="wiz-field-group">
                    <label for="id_dm___I__" class="form-label">Middle Name</label>
                    <input type="text" name="id_des_middle[]" id="id_dm___I__" data-uppercase class="form-control uppercase-input" maxlength="100">
                </div>
                <div class="wiz-field-group">
                    <label for="id_ds___I__" class="form-label">Sex</label>
                    <select name="id_des_sex[]" id="id_ds___I__" class="form-control form-select">
                        <option value="">Select</option>
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                    </select>
                </div>
            </div>
            <div class="ipf-grid-3">
                <div class="wiz-field-group">
                    <label for="id_dst___I__" class="form-label">Address (Street/Brgy)</label>
                    <input type="text" name="id_des_street[]" id="id_dst___I__" class="form-control" maxlength="200">
                </div>
                <div class="wiz-field-group">
                    <label for="id_dc___I__" class="form-label">Town / City</label>
                    <input type="text" name="id_des_city[]" id="id_dc___I__" class="form-control" maxlength="100" value="Zamboanga City">
                </div>
                <div class="wiz-field-group">
                    <label for="id_dp___I__" class="form-label">Province / State</label>
                    <input type="text" name="id_des_province[]" id="id_dp___I__" class="form-control" maxlength="100">
                </div>
            </div>
            <div class="ipf-grid-4">
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="id_dct___I__" class="form-label">Country</label>
                    <input type="text" name="id_des_country[]" id="id_dct___I__" class="form-control" maxlength="80" value="Philippines">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="id_dnat___I__" class="form-label">Nationality</label>
                    <input type="text" name="id_des_nationality[]" id="id_dnat___I__" class="form-control" maxlength="60" value="Filipino">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="id_dco___I__" class="form-label">Contact No.</label>
                    <input type="text" name="id_des_contact[]" id="id_dco___I__" class="form-control" maxlength="40">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="id_de___I__" class="form-label">Email Address</label>
                    <input type="email" name="id_des_email[]" id="id_de___I__" class="form-control" maxlength="150" autocomplete="off">
                </div>
            </div>
            <input type="hidden" name="id_des_zip[]" value="">
        </div>
    </template>

    <template id="idPrioTpl">
        <div class="ipf-repeat-row is-4col" data-id-prio-card>
            <div class="wiz-field-group" style="margin-bottom:0;">
                <label for="id_pn___I__" class="form-label">Prior Foreign App. No. <span class="required-mark">*</span></label>
                <input type="text" name="id_prio_no[]" id="id_pn___I__" class="form-control" maxlength="80">
            </div>
            <div class="wiz-field-group" style="margin-bottom:0;">
                <label for="id_pd___I__" class="form-label">Filing Date <span class="required-mark">*</span></label>
                <input type="date" name="id_prio_date[]" id="id_pd___I__" class="form-control">
            </div>
            <div class="wiz-field-group" style="margin-bottom:0;">
                <label for="id_pc___I__" class="form-label">Country <span class="required-mark">*</span></label>
                <input type="text" name="id_prio_country[]" id="id_pc___I__" class="form-control" maxlength="100">
            </div>
            <div class="wiz-field-group" style="margin-bottom:0;">
                <label for="id_pcert___I__" class="form-label">Cert. Copy?</label>
                <select name="id_prio_cert[]" id="id_pcert___I__" class="form-control form-select">
                    <option value="No">No</option>
                    <option value="Yes">Yes</option>
                </select>
            </div>
            <button type="button" class="btn btn-outline btn-sm ipf-row-rm" data-ipf-remove-card aria-label="Remove priority claim">&times;</button>
        </div>
    </template>
</div>

