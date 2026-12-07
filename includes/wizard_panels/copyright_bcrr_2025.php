<?php
/**
 * includes/wizard_panels/copyright_bcrr_2025.php
 * Official IPOPHL BCRR FORM 2025-1 (Pages 1–3) + BCRR FORM 2025-2 (Supplemental Parties)
 * Rendered inside Step 2 of includes/submit_application_modal.php.
 */
$crClasses     = ipophl_copyright_classes();
$crDisclaimers = ipophl_copyright_disclaimers();
$crClaims      = ipophl_copyright_claims();
$crDerivTypes  = ipophl_copyright_derivative_types();
$crAppTypes    = ipophl_copyright_applicant_types();
$crPartyRoles  = ipophl_copyright_party_roles();

$crSubType     = $wizOld['cr_submission_type'] ?? 'Through ITSO';
$crSubDetail   = $wizOld['cr_submission_detail'] ?? ($crSubType === 'Through ITSO' ? 'ZPPSU ITSO' : '');
$crVolume      = $wizOld['cr_app_volume'] ?? 'Single Filing';
$crDomicile    = $wizOld['cr_app_domicile'] ?? 'Local Filing';
$crAppTypeVal  = $wizOld['cr_applicant_type'] ?? 'Author/Creator/Related Rights Holder';
$crAssetSize   = $wizOld['cr_asset_size'] ?? 'Small';
$crHardCopy    = $wizOld['cr_hard_copy'] ?? 'No';
$crOwnerKind   = $wizOld['cr_owner_kind'] ?? 'Individual';
$crOwnerIsAuth = $wizOld['cr_owner_is_author'] ?? 'Yes';
$crOwnerSearch = $wizOld['cr_owner_search_name'] ?? 'Original Name';
$crOwnerBiz    = $wizOld['cr_owner_biz_reg'] ?? 'Not applicable';
$crAuthSearch  = $wizOld['cr_auth_search_name'] ?? 'Original Name';
$crClassVal    = strtoupper((string) ($wizOld['cr_class_code'] ?? ''));
$crHasDisc     = $wizOld['cr_has_disclaimer'] ?? 'NONE';
$crOldDisc     = is_array($wizOld['cr_disclaimers'] ?? null) ? $wizOld['cr_disclaimers'] : [];
$crOldClaims   = is_array($wizOld['cr_claims'] ?? null) ? $wizOld['cr_claims'] : [];
$crDeceased    = $wizOld['cr_is_deceased'] ?? 'No';
$crWithCo      = $wizOld['cr_with_coauthors'] ?? 'No';
$crPublished   = $wizOld['cr_is_published'] ?? 'No';
$crDerivative  = $wizOld['cr_is_derivative'] ?? 'No';
$crIksp        = $wizOld['cr_is_iksp'] ?? 'No';
$crUsedAi      = $wizOld['cr_used_ai'] ?? 'No';
$crRecIssuedBy = $wizOld['cr_rec_issued_by'] ?? '';

$pfFirst   = $wizPrefill['first_name'] ?? '';
$pfMiddle  = $wizPrefill['middle_name'] ?? '';
$pfLast    = $wizPrefill['last_name'] ?? '';
$pfEmail   = $wizPrefill['email'] ?? '';
$pfContact = $wizPrefill['contact_number'] ?? '';
$pfStreet  = $wizPrefill['address'] ?? '';

$crClassesJson = htmlspecialchars(json_encode($crClasses, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
?>
<div class="wiz-cat-panel ipf-panel" data-wiz-panel="Copyright" data-ipf-classes="<?= $crClassesJson ?>" hidden>
    <div class="ipf-form-badge-row">
        <span class="ipf-form-code">BCRR FORM 2025-1</span>
        <span class="ipf-form-caption">IPOPHL Bureau of Copyright &amp; Related Rights &middot; Profile details pre-filled automatically.</span>
    </div>

    <!-- 2A. FILING METADATA -->
    <div class="ipf-card">
        <div class="ipf-card-head">
            <span class="ipf-card-num">2A</span>
            <div>
                <div class="ipf-card-title">Enrollment &amp; Filing Type</div>
                <div class="ipf-card-sub">Submission channel, number of works, domicile, applicant role, and asset size.</div>
            </div>
        </div>
        <div class="ipf-card-body">
            <div class="ipf-grid-2">
                <div class="wiz-field-group">
                    <label for="cr_submission_type" class="form-label">Submission Type <span class="required-mark">*</span></label>
                    <select name="cr_submission_type" id="cr_submission_type" class="form-control form-select" data-ipf-review="Submission Type">
                        <option value="Through ITSO" <?= $crSubType === 'Through ITSO' ? 'selected' : '' ?>>Through ITSO (ZPPSU ITSO)</option>
                        <option value="Through IPSO" <?= $crSubType === 'Through IPSO' ? 'selected' : '' ?>>Through IPSO (Region)</option>
                        <option value="Electronic filing (email submission)" <?= $crSubType === 'Electronic filing (email submission)' ? 'selected' : '' ?>>Electronic filing (email submission)</option>
                    </select>
                </div>
                <div class="wiz-field-group" id="crSubDetailWrap" <?= $crSubType === 'Electronic filing (email submission)' ? 'hidden' : '' ?>>
                    <label for="cr_submission_detail" class="form-label">IPSO Region / ITSO Office</label>
                    <input type="text" name="cr_submission_detail" id="cr_submission_detail" class="form-control" maxlength="120" value="<?= clean($crSubDetail) ?>" placeholder="e.g. ZPPSU ITSO / Region IX" data-ipf-review="ITSO / IPSO Office">
                </div>
            </div>

            <div class="ipf-grid-2">
                <fieldset class="ipf-fieldset">
                    <legend class="form-label">Type of Application (Volume) <span class="required-mark">*</span></legend>
                    <div class="ipf-chip-group">
                        <input type="radio" name="cr_app_volume" id="cr_vol_single" value="Single Filing" class="ipf-sr-input" <?= $crVolume === 'Single Filing' ? 'checked' : '' ?>>
                        <label for="cr_vol_single" class="ipf-chip">Single Filing (1 work)</label>
                        <input type="radio" name="cr_app_volume" id="cr_vol_bulk" value="Bulk Filing" class="ipf-sr-input" <?= $crVolume === 'Bulk Filing' ? 'checked' : '' ?>>
                        <label for="cr_vol_bulk" class="ipf-chip">Bulk Filing (10+ works)</label>
                    </div>
                </fieldset>
                <fieldset class="ipf-fieldset">
                    <legend class="form-label">Type of Application (Domicile) <span class="required-mark">*</span></legend>
                    <div class="ipf-chip-group">
                        <input type="radio" name="cr_app_domicile" id="cr_dom_local" value="Local Filing" class="ipf-sr-input" <?= $crDomicile === 'Local Filing' ? 'checked' : '' ?>>
                        <label for="cr_dom_local" class="ipf-chip">Local Filing</label>
                        <input type="radio" name="cr_app_domicile" id="cr_dom_intl" value="International Filing" class="ipf-sr-input" <?= $crDomicile === 'International Filing' ? 'checked' : '' ?>>
                        <label for="cr_dom_intl" class="ipf-chip">International Filing</label>
                    </div>
                </fieldset>
            </div>

            <div class="ipf-cond-box" id="crBulkCountWrap" <?= $crVolume === 'Bulk Filing' ? '' : 'hidden' ?>>
                <label for="cr_bulk_count" class="form-label">Number of Works in Bulk Filing <span class="required-mark">*</span></label>
                <input type="number" name="cr_bulk_count" id="cr_bulk_count" class="form-control" min="10" max="5000" value="<?= clean($wizOld['cr_bulk_count'] ?? '10') ?>" placeholder="Minimum 10 works" style="max-width:220px;">
                <div class="wiz-field-hint">Minimum of 10 works of the exact same class and by the same author(s) only.</div>
                <div class="wiz-field-error" data-err-for="cr_bulk_count"></div>
            </div>

            <div class="ipf-grid-2">
                <div class="wiz-field-group">
                    <label for="cr_applicant_type" class="form-label">Type of Applicant (Filed by) <span class="required-mark">*</span></label>
                    <select name="cr_applicant_type" id="cr_applicant_type" class="form-control form-select" data-ipf-review="Type of Applicant">
                        <?php foreach ($crAppTypes as $at): ?>
                            <option value="<?= clean($at) ?>" <?= $crAppTypeVal === $at ? 'selected' : '' ?>><?= clean($at) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="wiz-field-group">
                    <label for="cr_agent_rep" class="form-label">Agent / Representative <span class="optional-badge">Optional</span></label>
                    <input type="text" name="cr_agent_rep" id="cr_agent_rep" class="form-control" maxlength="180" value="<?= clean($wizOld['cr_agent_rep'] ?? '') ?>" placeholder="First Name, Middle Name, and Surname" data-ipf-review="Agent / Representative">
                </div>
            </div>

            <div class="ipf-cond-box" id="crAppTypeOtherWrap" <?= $crAppTypeVal === 'Other' ? '' : 'hidden' ?>>
                <label for="cr_applicant_type_other" class="form-label">Specify Other Applicant Type <span class="required-mark">*</span></label>
                <input type="text" name="cr_applicant_type_other" id="cr_applicant_type_other" class="form-control" maxlength="120" value="<?= clean($wizOld['cr_applicant_type_other'] ?? '') ?>" placeholder="e.g. Authorized Legal Counsel">
                <div class="wiz-field-error" data-err-for="cr_applicant_type_other"></div>
            </div>

            <div class="ipf-grid-2">
                <fieldset class="ipf-fieldset">
                    <legend class="form-label">Asset Size of Copyright Owner <span class="required-mark">*</span></legend>
                    <div class="ipf-chip-group">
                        <input type="radio" name="cr_asset_size" id="cr_asset_small" value="Small" class="ipf-sr-input" <?= $crAssetSize === 'Small' ? 'checked' : '' ?>>
                        <label for="cr_asset_small" class="ipf-chip">Small (&le; &#8369;100M)</label>
                        <input type="radio" name="cr_asset_size" id="cr_asset_big" value="Big" class="ipf-sr-input" <?= $crAssetSize === 'Big' ? 'checked' : '' ?>>
                        <label for="cr_asset_big" class="ipf-chip">Big (&gt; &#8369;100M)</label>
                    </div>
                </fieldset>
                <fieldset class="ipf-fieldset">
                    <legend class="form-label">Hard Copy Certificate Requested?</legend>
                    <div class="ipf-chip-group">
                        <input type="radio" name="cr_hard_copy" id="cr_hc_no" value="No" class="ipf-sr-input" <?= $crHardCopy === 'No' ? 'checked' : '' ?>>
                        <label for="cr_hc_no" class="ipf-chip">No (Digital)</label>
                        <input type="radio" name="cr_hard_copy" id="cr_hc_yes" value="Yes" class="ipf-sr-input" <?= $crHardCopy === 'Yes' ? 'checked' : '' ?>>
                        <label for="cr_hc_yes" class="ipf-chip">Yes (Extra fee)</label>
                    </div>
                </fieldset>
            </div>
            <div class="ipf-cond-box" id="crHardCopyQtyWrap" <?= $crHardCopy === 'Yes' ? '' : 'hidden' ?>>
                <label for="cr_hard_copy_qty" class="form-label">Hard Copy Certificate Quantity <span class="required-mark">*</span></label>
                <input type="number" name="cr_hard_copy_qty" id="cr_hard_copy_qty" class="form-control" min="1" max="500" value="<?= clean($wizOld['cr_hard_copy_qty'] ?? '1') ?>" style="max-width:160px;">
                <div class="wiz-field-error" data-err-for="cr_hard_copy_qty"></div>
            </div>
        </div>
    </div>

    <!-- 2B. COPYRIGHT OWNER INFORMATION -->
    <div class="ipf-card">
        <div class="ipf-card-head">
            <span class="ipf-card-num">2B</span>
            <div>
                <div class="ipf-card-title">Copyright Owner Information</div>
                <div class="ipf-card-sub">Fill out either Individual or Institutional copyright owner details.</div>
            </div>
        </div>
        <div class="ipf-card-body">
            <fieldset class="ipf-fieldset" style="margin-bottom:12px;">
                <legend class="form-label">Copyright Owner Entity <span class="required-mark">*</span></legend>
                <div class="ipf-chip-group">
                    <input type="radio" name="cr_owner_kind" id="cr_ok_ind" value="Individual" class="ipf-sr-input" <?= $crOwnerKind === 'Individual' ? 'checked' : '' ?>>
                    <label for="cr_ok_ind" class="ipf-chip">Individual Owner</label>
                    <input type="radio" name="cr_owner_kind" id="cr_ok_inst" value="Institutional" class="ipf-sr-input" <?= $crOwnerKind === 'Institutional' ? 'checked' : '' ?>>
                    <label for="cr_ok_inst" class="ipf-chip">School / Company / Organization</label>
                </div>
            </fieldset>

            <!-- Individual Owner Block -->
            <div id="crOwnerIndWrap" <?= $crOwnerKind === 'Individual' ? '' : 'hidden' ?>>
                <div class="ipf-grid-4">
                    <div class="wiz-field-group">
                        <label for="cr_owner_first" class="form-label">First Name <span class="required-mark">*</span></label>
                        <input type="text" name="cr_owner_first" id="cr_owner_first" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['cr_owner_first'] ?? $pfFirst) ?>" autocomplete="given-name">
                        <div class="wiz-field-error" data-err-for="cr_owner_first"></div>
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_owner_middle" class="form-label">Middle Name / N/A</label>
                        <input type="text" name="cr_owner_middle" id="cr_owner_middle" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['cr_owner_middle'] ?? $pfMiddle) ?>" placeholder="Put N/A if none">
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_owner_surname" class="form-label">Surname <span class="required-mark">*</span></label>
                        <input type="text" name="cr_owner_surname" id="cr_owner_surname" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['cr_owner_surname'] ?? $pfLast) ?>" autocomplete="family-name">
                        <div class="wiz-field-error" data-err-for="cr_owner_surname"></div>
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_owner_suffix" class="form-label">Suffix / N/A</label>
                        <input type="text" name="cr_owner_suffix" id="cr_owner_suffix" data-uppercase class="form-control uppercase-input" maxlength="20" value="<?= clean($wizOld['cr_owner_suffix'] ?? '') ?>" placeholder="Jr., III, N/A">
                    </div>
                </div>

                <div class="ipf-grid-3">
                    <div class="wiz-field-group">
                        <label for="cr_owner_nationality" class="form-label">Nationality <span class="required-mark">*</span></label>
                        <input type="text" name="cr_owner_nationality" id="cr_owner_nationality" class="form-control" maxlength="60" value="<?= clean($wizOld['cr_owner_nationality'] ?? 'Filipino') ?>">
                        <div class="wiz-field-error" data-err-for="cr_owner_nationality"></div>
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_owner_dob" class="form-label">Date of Birth</label>
                        <input type="date" name="cr_owner_dob" id="cr_owner_dob" class="form-control" value="<?= clean($wizOld['cr_owner_dob'] ?? '') ?>">
                        <div class="wiz-field-error" data-err-for="cr_owner_dob"></div>
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_owner_sex" class="form-label">Sex</label>
                        <?php $oSex = $wizOld['cr_owner_sex'] ?? ''; ?>
                        <select name="cr_owner_sex" id="cr_owner_sex" class="form-control form-select">
                            <option value="">Select</option>
                            <option value="Male" <?= $oSex === 'Male' ? 'selected' : '' ?>>Male</option>
                            <option value="Female" <?= $oSex === 'Female' ? 'selected' : '' ?>>Female</option>
                        </select>
                    </div>
                </div>

                <div class="ipf-grid-3">
                    <div class="wiz-field-group">
                        <label for="cr_owner_civil" class="form-label">Civil Status</label>
                        <?php $oCiv = $wizOld['cr_owner_civil'] ?? ''; ?>
                        <select name="cr_owner_civil" id="cr_owner_civil" class="form-control form-select">
                            <option value="">Select</option>
                            <?php foreach (['Single','Married','Widow','Separated/Divorced'] as $cs): ?>
                                <option value="<?= $cs ?>" <?= $oCiv === $cs ? 'selected' : '' ?>><?= $cs ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_owner_search_name" class="form-label">Name in IPOPHL Search</label>
                        <select name="cr_owner_search_name" id="cr_owner_search_name" class="form-control form-select">
                            <option value="Original Name" <?= $crOwnerSearch === 'Original Name' ? 'selected' : '' ?>>Original Name</option>
                            <option value="Anonymous" <?= $crOwnerSearch === 'Anonymous' ? 'selected' : '' ?>>Anonymous</option>
                            <option value="Pseudonym" <?= $crOwnerSearch === 'Pseudonym' ? 'selected' : '' ?>>Pseudonym</option>
                        </select>
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_owner_isni" class="form-label">ISNI No. <span class="optional-badge">Optional</span></label>
                        <input type="text" name="cr_owner_isni" id="cr_owner_isni" class="form-control" maxlength="40" value="<?= clean($wizOld['cr_owner_isni'] ?? '') ?>" placeholder="16-digit ISNI if any">
                    </div>
                </div>

                <div class="ipf-cond-box" id="crOwnerPseudoWrap" <?= $crOwnerSearch === 'Pseudonym' ? '' : 'hidden' ?>>
                    <div class="ipf-grid-2">
                        <div class="wiz-field-group" style="margin-bottom:0;">
                            <label for="cr_owner_pseudonym" class="form-label">Pseudonym <span class="required-mark">*</span></label>
                            <input type="text" name="cr_owner_pseudonym" id="cr_owner_pseudonym" class="form-control" maxlength="120" value="<?= clean($wizOld['cr_owner_pseudonym'] ?? '') ?>">
                            <div class="wiz-field-error" data-err-for="cr_owner_pseudonym"></div>
                        </div>
                        <div class="wiz-field-group" style="margin-bottom:0;">
                            <label for="cr_owner_pseudo_isni" class="form-label">Pseudonym's ISNI Number</label>
                            <input type="text" name="cr_owner_pseudo_isni" id="cr_owner_pseudo_isni" class="form-control" maxlength="40" value="<?= clean($wizOld['cr_owner_pseudo_isni'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <div class="wiz-field-group">
                    <label for="cr_owner_acr" class="form-label">Alien Certificate of Reg. (ACR) No. <span class="optional-badge">Non-Filipino only</span></label>
                    <input type="text" name="cr_owner_acr" id="cr_owner_acr" class="form-control" maxlength="60" value="<?= clean($wizOld['cr_owner_acr'] ?? '') ?>" placeholder="Leave blank or N/A if Filipino citizen">
                </div>
            </div>

            <!-- Institutional Owner Block -->
            <div id="crOwnerInstWrap" <?= $crOwnerKind === 'Institutional' ? '' : 'hidden' ?>>
                <div class="wiz-field-group">
                    <div class="form-label-row" style="margin-bottom:7px;align-items:center;gap:10px;flex-wrap:wrap;">
                        <label for="cr_owner_inst_name" class="form-label" style="margin-bottom:0;">Name of School / Company / Organization / Broadcaster <span class="required-mark">*</span></label>
                        <button type="button" class="btn btn-outline btn-sm" id="crFillZppsuOwnerBtn">Use ZPPSU Official Details</button>
                    </div>
                    <input type="text" name="cr_owner_inst_name" id="cr_owner_inst_name" class="form-control" maxlength="200" value="<?= clean($wizOld['cr_owner_inst_name'] ?? '') ?>" placeholder="e.g. Zamboanga Peninsula Polytechnic State University">
                    <div class="wiz-field-error" data-err-for="cr_owner_inst_name"></div>
                </div>
                <div class="ipf-grid-2">
                    <div class="wiz-field-group">
                        <label for="cr_owner_biz_reg" class="form-label">Business Registration</label>
                        <select name="cr_owner_biz_reg" id="cr_owner_biz_reg" class="form-control form-select">
                            <option value="Not applicable" <?= $crOwnerBiz === 'Not applicable' ? 'selected' : '' ?>>Not applicable (e.g. SUC / Gov't)</option>
                            <option value="Registered with DTI" <?= $crOwnerBiz === 'Registered with DTI' ? 'selected' : '' ?>>Registered with DTI</option>
                            <option value="Registered with SEC" <?= $crOwnerBiz === 'Registered with SEC' ? 'selected' : '' ?>>Registered with SEC</option>
                            <option value="Other" <?= $crOwnerBiz === 'Other' ? 'selected' : '' ?>>Other (specify)</option>
                        </select>
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_owner_inst_isni" class="form-label">Institutional ISNI No. <span class="optional-badge">Optional</span></label>
                        <input type="text" name="cr_owner_inst_isni" id="cr_owner_inst_isni" class="form-control" maxlength="40" value="<?= clean($wizOld['cr_owner_inst_isni'] ?? '') ?>" placeholder="Leave blank if none">
                    </div>
                </div>
                <div class="wiz-field-group" id="crOwnerBizOtherWrap" <?= $crOwnerBiz === 'Other' ? '' : 'hidden' ?>>
                    <label for="cr_owner_biz_reg_other" class="form-label">Specify Business Registration <span class="required-mark">*</span></label>
                    <input type="text" name="cr_owner_biz_reg_other" id="cr_owner_biz_reg_other" class="form-control" maxlength="120" value="<?= clean($wizOld['cr_owner_biz_reg_other'] ?? '') ?>">
                    <div class="wiz-field-error" data-err-for="cr_owner_biz_reg_other"></div>
                </div>
            </div>

            <!-- Owner Contact & Address -->
            <div class="ipf-subhead">Copyright Owner's Contact &amp; Address</div>
            <div class="ipf-grid-2">
                <div class="wiz-field-group">
                    <label for="cr_owner_street" class="form-label">Street / Village / Subdivision / Barangay</label>
                    <input type="text" name="cr_owner_street" id="cr_owner_street" class="form-control" maxlength="180" value="<?= clean($wizOld['cr_owner_street'] ?? $pfStreet) ?>" placeholder="e.g. R.T. Lim Boulevard, Baliwasan">
                </div>
                <div class="wiz-field-group">
                    <label for="cr_owner_city" class="form-label">Municipality / City <span class="required-mark">*</span></label>
                    <input type="text" name="cr_owner_city" id="cr_owner_city" class="form-control" maxlength="100" value="<?= clean($wizOld['cr_owner_city'] ?? 'Zamboanga City') ?>">
                    <div class="wiz-field-error" data-err-for="cr_owner_city"></div>
                </div>
            </div>
            <div class="ipf-grid-4">
                <div class="wiz-field-group">
                    <label for="cr_owner_province" class="form-label">Province / State</label>
                    <input type="text" name="cr_owner_province" id="cr_owner_province" class="form-control" maxlength="100" value="<?= clean($wizOld['cr_owner_province'] ?? 'Zamboanga del Sur') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="cr_owner_region" class="form-label">Region</label>
                    <input type="text" name="cr_owner_region" id="cr_owner_region" class="form-control" maxlength="100" value="<?= clean($wizOld['cr_owner_region'] ?? 'Region IX') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="cr_owner_country" class="form-label">Country <span class="required-mark">*</span></label>
                    <input type="text" name="cr_owner_country" id="cr_owner_country" class="form-control" maxlength="80" value="<?= clean($wizOld['cr_owner_country'] ?? 'Philippines') ?>">
                    <div class="wiz-field-error" data-err-for="cr_owner_country"></div>
                </div>
                <div class="wiz-field-group">
                    <label for="cr_owner_zip" class="form-label">ZIP Code</label>
                    <input type="text" name="cr_owner_zip" id="cr_owner_zip" class="form-control" maxlength="20" value="<?= clean($wizOld['cr_owner_zip'] ?? '7000') ?>">
                </div>
            </div>
            <div class="ipf-grid-2">
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_owner_email" class="form-label">Email Address <span class="required-mark">*</span></label>
                    <input type="email" name="cr_owner_email" id="cr_owner_email" class="form-control" maxlength="150" autocomplete="email" value="<?= clean($wizOld['cr_owner_email'] ?? $pfEmail) ?>">
                    <div class="wiz-field-error" data-err-for="cr_owner_email"></div>
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_owner_contact" class="form-label">Contact Number</label>
                    <input type="text" name="cr_owner_contact" id="cr_owner_contact" class="form-control" maxlength="40" value="<?= clean($wizOld['cr_owner_contact'] ?? $pfContact) ?>" placeholder="09XXXXXXXXX">
                </div>
            </div>

            <div class="ipf-toggle-row" id="crOwnerIsAuthorRow" <?= $crOwnerKind === 'Individual' ? '' : 'hidden' ?>>
                <fieldset class="ipf-fieldset" style="width:100%;">
                    <legend class="form-label">Is the copyright owner also the author / creator / performer?</legend>
                    <div class="ipf-chip-group">
                        <input type="radio" name="cr_owner_is_author" id="cr_oia_yes" value="Yes" class="ipf-sr-input" <?= $crOwnerIsAuth === 'Yes' ? 'checked' : '' ?>>
                        <label for="cr_oia_yes" class="ipf-chip">Yes (Skip Section 2C)</label>
                        <input type="radio" name="cr_owner_is_author" id="cr_oia_no" value="No" class="ipf-sr-input" <?= $crOwnerIsAuth === 'No' ? 'checked' : '' ?>>
                        <label for="cr_oia_no" class="ipf-chip">No (Fill Author Info below)</label>
                    </div>
                </fieldset>
            </div>
        </div>
    </div>

    <!-- 2C. AUTHOR / CREATOR / PERFORMER (Conditional) -->
    <div class="ipf-card" id="crAuthorCard" <?= ($crOwnerKind === 'Institutional' || $crOwnerIsAuth === 'No') ? '' : 'hidden' ?>>
        <div class="ipf-card-head">
            <span class="ipf-card-num">2C</span>
            <div>
                <div class="ipf-card-title">Author / Creator / Performer Information</div>
                <div class="ipf-card-sub">Required when the Copyright Owner is an institution or a different person.</div>
            </div>
        </div>
        <div class="ipf-card-body">
            <div class="ipf-grid-4">
                <div class="wiz-field-group">
                    <label for="cr_auth_first" class="form-label">First Name <span class="required-mark">*</span></label>
                    <input type="text" name="cr_auth_first" id="cr_auth_first" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['cr_auth_first'] ?? $pfFirst) ?>">
                    <div class="wiz-field-error" data-err-for="cr_auth_first"></div>
                </div>
                <div class="wiz-field-group">
                    <label for="cr_auth_middle" class="form-label">Middle Name / N/A</label>
                    <input type="text" name="cr_auth_middle" id="cr_auth_middle" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['cr_auth_middle'] ?? $pfMiddle) ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="cr_auth_surname" class="form-label">Surname <span class="required-mark">*</span></label>
                    <input type="text" name="cr_auth_surname" id="cr_auth_surname" data-uppercase class="form-control uppercase-input" maxlength="100" value="<?= clean($wizOld['cr_auth_surname'] ?? $pfLast) ?>">
                    <div class="wiz-field-error" data-err-for="cr_auth_surname"></div>
                </div>
                <div class="wiz-field-group">
                    <label for="cr_auth_suffix" class="form-label">Suffix / N/A</label>
                    <input type="text" name="cr_auth_suffix" id="cr_auth_suffix" data-uppercase class="form-control uppercase-input" maxlength="20" value="<?= clean($wizOld['cr_auth_suffix'] ?? '') ?>">
                </div>
            </div>
            <div class="ipf-grid-4">
                <div class="wiz-field-group">
                    <label for="cr_auth_nationality" class="form-label">Nationality</label>
                    <input type="text" name="cr_auth_nationality" id="cr_auth_nationality" class="form-control" maxlength="60" value="<?= clean($wizOld['cr_auth_nationality'] ?? 'Filipino') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="cr_auth_dob" class="form-label">Date of Birth</label>
                    <input type="date" name="cr_auth_dob" id="cr_auth_dob" class="form-control" value="<?= clean($wizOld['cr_auth_dob'] ?? '') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="cr_auth_sex" class="form-label">Sex</label>
                    <?php $aSex = $wizOld['cr_auth_sex'] ?? ''; ?>
                    <select name="cr_auth_sex" id="cr_auth_sex" class="form-control form-select">
                        <option value="">Select</option>
                        <option value="Male" <?= $aSex === 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= $aSex === 'Female' ? 'selected' : '' ?>>Female</option>
                    </select>
                </div>
                <div class="wiz-field-group">
                    <label for="cr_auth_civil" class="form-label">Civil Status</label>
                    <?php $aCiv = $wizOld['cr_auth_civil'] ?? ''; ?>
                    <select name="cr_auth_civil" id="cr_auth_civil" class="form-control form-select">
                        <option value="">Select</option>
                        <?php foreach (['Single','Married','Widow','Separated/Divorced'] as $cs): ?>
                            <option value="<?= $cs ?>" <?= $aCiv === $cs ? 'selected' : '' ?>><?= $cs ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="ipf-grid-3">
                <div class="wiz-field-group">
                    <label for="cr_auth_search_name" class="form-label">Name in IPOPHL Search</label>
                    <select name="cr_auth_search_name" id="cr_auth_search_name" class="form-control form-select">
                        <option value="Original Name" <?= $crAuthSearch === 'Original Name' ? 'selected' : '' ?>>Original Name</option>
                        <option value="Anonymous" <?= $crAuthSearch === 'Anonymous' ? 'selected' : '' ?>>Anonymous</option>
                        <option value="Pseudonym" <?= $crAuthSearch === 'Pseudonym' ? 'selected' : '' ?>>Pseudonym</option>
                    </select>
                </div>
                <div class="wiz-field-group">
                    <label for="cr_auth_isni" class="form-label">ISNI No.</label>
                    <input type="text" name="cr_auth_isni" id="cr_auth_isni" class="form-control" maxlength="40" value="<?= clean($wizOld['cr_auth_isni'] ?? '') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="cr_auth_acr" class="form-label">ACR No. (if non-Filipino)</label>
                    <input type="text" name="cr_auth_acr" id="cr_auth_acr" class="form-control" maxlength="60" value="<?= clean($wizOld['cr_auth_acr'] ?? '') ?>">
                </div>
            </div>
            <div class="ipf-cond-box" id="crAuthPseudoWrap" <?= $crAuthSearch === 'Pseudonym' ? '' : 'hidden' ?>>
                <div class="ipf-grid-2">
                    <div class="wiz-field-group" style="margin-bottom:0;">
                        <label for="cr_auth_pseudonym" class="form-label">Pseudonym <span class="required-mark">*</span></label>
                        <input type="text" name="cr_auth_pseudonym" id="cr_auth_pseudonym" class="form-control" maxlength="120" value="<?= clean($wizOld['cr_auth_pseudonym'] ?? '') ?>">
                    </div>
                    <div class="wiz-field-group" style="margin-bottom:0;">
                        <label for="cr_auth_pseudo_isni" class="form-label">Pseudonym's ISNI</label>
                        <input type="text" name="cr_auth_pseudo_isni" id="cr_auth_pseudo_isni" class="form-control" maxlength="40" value="<?= clean($wizOld['cr_auth_pseudo_isni'] ?? '') ?>">
                    </div>
                </div>
            </div>
            <div class="ipf-subhead-row">
                <span class="ipf-subhead">Author's Contact &amp; Address</span>
                <button type="button" class="btn btn-outline btn-sm" id="crCopyOwnerAddrBtn">Copy address from Owner</button>
            </div>
            <div class="ipf-grid-3">
                <div class="wiz-field-group">
                    <label for="cr_auth_street" class="form-label">Address (Street / Barangay)</label>
                    <input type="text" name="cr_auth_street" id="cr_auth_street" class="form-control" maxlength="180" value="<?= clean($wizOld['cr_auth_street'] ?? $pfStreet) ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="cr_auth_city" class="form-label">Municipality / City</label>
                    <input type="text" name="cr_auth_city" id="cr_auth_city" class="form-control" maxlength="100" value="<?= clean($wizOld['cr_auth_city'] ?? 'Zamboanga City') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="cr_auth_province" class="form-label">Province / State</label>
                    <input type="text" name="cr_auth_province" id="cr_auth_province" class="form-control" maxlength="100" value="<?= clean($wizOld['cr_auth_province'] ?? 'Zamboanga del Sur') ?>">
                </div>
            </div>
            <div class="ipf-grid-4">
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_auth_region" class="form-label">Region</label>
                    <input type="text" name="cr_auth_region" id="cr_auth_region" class="form-control" maxlength="100" value="<?= clean($wizOld['cr_auth_region'] ?? 'Region IX') ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_auth_country" class="form-label">Country</label>
                    <input type="text" name="cr_auth_country" id="cr_auth_country" class="form-control" maxlength="80" value="<?= clean($wizOld['cr_auth_country'] ?? 'Philippines') ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_auth_zip" class="form-label">ZIP Code</label>
                    <input type="text" name="cr_auth_zip" id="cr_auth_zip" class="form-control" maxlength="20" value="<?= clean($wizOld['cr_auth_zip'] ?? '7000') ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_auth_contact" class="form-label">Contact No.</label>
                    <input type="text" name="cr_auth_contact" id="cr_auth_contact" class="form-control" maxlength="40" value="<?= clean($wizOld['cr_auth_contact'] ?? $pfContact) ?>">
                </div>
            </div>
            <div class="wiz-field-group" style="margin-top:10px;margin-bottom:0;">
                <label for="cr_auth_email" class="form-label">Author Email Address</label>
                <input type="email" name="cr_auth_email" id="cr_auth_email" class="form-control" maxlength="150" autocomplete="email" value="<?= clean($wizOld['cr_auth_email'] ?? $pfEmail) ?>">
            </div>
        </div>
    </div>

    <!-- 2D. WORK / CREATION / PERFORMANCE / BROADCAST INFO (Page 2) -->
    <div class="ipf-card">
        <div class="ipf-card-head">
            <span class="ipf-card-num">2D</span>
            <div>
                <div class="ipf-card-title">Work / Creation / Performance / Broadcast Information</div>
                <div class="ipf-card-sub">Official 18-class IPOPHL Classification (A&ndash;R), Disclaimers, and Authorship Claim.</div>
            </div>
        </div>
        <div class="ipf-card-body">
            <div class="ipf-linked-title">
                <span class="ipf-linked-kicker">Title (from Step 1)</span>
                <strong data-ipf-mirror-title>&mdash;</strong>
            </div>

            <div class="wiz-field-group">
                <label for="cr_class_code" class="form-label">Classification of the Work (Classes A&ndash;R) <span class="required-mark">*</span></label>
                <select name="cr_class_code" id="cr_class_code" class="form-control form-select">
                    <option value="">&mdash; Select official copyright class (A&ndash;R) &mdash;</option>
                    <?php foreach ($crClasses as $code => $cm): ?>
                        <option value="<?= $code ?>" <?= $crClassVal === $code ? 'selected' : '' ?>>
                            Class <?= $code ?>: <?= clean($cm['short']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="wiz-field-error" data-err-for="cr_class_code"></div>
                <div class="ipf-class-hint" id="crClassHint" hidden aria-live="polite">
                    <div class="ipf-class-hint-row"><strong id="crClassHintTitle"></strong></div>
                    <div class="ipf-class-hint-note" id="crClassHintNote"></div>
                    <div class="ipf-class-hint-meta">
                        <span><strong>Acceptable Claims:</strong> <span id="crClassHintClaims"></span></span>
                        <span><strong>Deposit Format:</strong> <span id="crClassHintDeposit"></span></span>
                    </div>
                </div>
            </div>

            <div class="ipf-grid-3">
                <div class="wiz-field-group">
                    <label for="cr_creation_date" class="form-label">Date of Creation <span class="required-mark">*</span></label>
                    <input type="date" name="cr_creation_date" id="cr_creation_date" class="form-control" value="<?= clean($wizOld['cr_creation_date'] ?? '') ?>">
                    <div class="wiz-field-error" data-err-for="cr_creation_date"></div>
                </div>
                <div class="wiz-field-group">
                    <label for="cr_place_creation" class="form-label">Place of Creation (City &amp; Country) <span class="required-mark">*</span></label>
                    <input type="text" name="cr_place_creation" id="cr_place_creation" class="form-control" maxlength="150" value="<?= clean($wizOld['cr_place_creation'] ?? 'Zamboanga City, Philippines') ?>">
                    <div class="wiz-field-error" data-err-for="cr_place_creation"></div>
                </div>
                <div class="wiz-field-group">
                    <label for="cr_std_number" class="form-label">ISBN / ISSN / ISRC / ISWC / ISAN</label>
                    <input type="text" name="cr_std_number" id="cr_std_number" class="form-control" maxlength="80" value="<?= clean($wizOld['cr_std_number'] ?? '') ?>" placeholder="If applicable">
                </div>
            </div>

            <!-- Class N Programming Languages (auto-shown on Class N) -->
            <div class="ipf-cond-box is-highlight" id="crProgLangWrap" <?= $crClassVal === 'N' ? '' : 'hidden' ?>>
                <label for="cr_prog_langs" class="form-label">Class N &mdash; Programming Language(s) Used <span class="required-mark">*</span></label>
                <input type="text" name="cr_prog_langs" id="cr_prog_langs" class="form-control" maxlength="250" value="<?= clean($wizOld['cr_prog_langs'] ?? '') ?>" placeholder="e.g. PHP 8, JavaScript, HTML/CSS, SQL, Python, Kotlin">
                <div class="wiz-field-hint">Required for Class N (Computer Programs). Upload manually-coded source code in PDF text format in Step 3.</div>
                <div class="wiz-field-error" data-err-for="cr_prog_langs"></div>
            </div>

            <!-- Authorship Claim -->
            <fieldset class="ipf-fieldset" style="margin-top:12px;">
                <legend class="form-label">Authorship Claim <span class="required-mark">*</span> <small style="font-weight:400;color:var(--color-text-muted);">(Check all that apply for your chosen class)</small></legend>
                <div class="ipf-check-grid" id="crClaimsGrid">
                    <?php foreach ($crClaims as $ci => $claimLbl):
                        $cid = 'cr_claim_' . $ci;
                    ?>
                        <label for="<?= $cid ?>" class="ipf-check-item" data-claim-label="<?= clean($claimLbl) ?>">
                            <input type="checkbox" id="<?= $cid ?>" name="cr_claims[]" value="<?= clean($claimLbl) ?>" <?= in_array($claimLbl, $crOldClaims, true) ? 'checked' : '' ?>>
                            <span><?= clean($claimLbl) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="wiz-field-group" style="margin-top:8px;margin-bottom:0;">
                    <label for="cr_claim_other" class="form-label" style="font-size:12px;">Other Authorship Claim (specify if not listed)</label>
                    <input type="text" name="cr_claim_other" id="cr_claim_other" class="form-control" maxlength="150" value="<?= clean($wizOld['cr_claim_other'] ?? '') ?>" placeholder="Optional other claim">
                </div>
                <div class="wiz-field-error" data-err-for="cr_claims"></div>
            </fieldset>

            <!-- Disclaimers -->
            <fieldset class="ipf-fieldset" style="margin-top:14px;">
                <legend class="form-label">Disclaimers &mdash; Are you disclaiming authorship of any part/element?</legend>
                <div class="ipf-chip-group">
                    <input type="radio" name="cr_has_disclaimer" id="cr_disc_none" value="NONE" class="ipf-sr-input" <?= $crHasDisc === 'NONE' ? 'checked' : '' ?>>
                    <label for="cr_disc_none" class="ipf-chip">NONE (All elements created by author/s)</label>
                    <input type="radio" name="cr_has_disclaimer" id="cr_disc_yes" value="YES" class="ipf-sr-input" <?= $crHasDisc === 'YES' ? 'checked' : '' ?>>
                    <label for="cr_disc_yes" class="ipf-chip">YES (Select pre-existing / excluded parts)</label>
                </div>
            </fieldset>
            <div class="ipf-cond-box" id="crDisclaimerItemsWrap" <?= $crHasDisc === 'YES' ? '' : 'hidden' ?>>
                <div class="ipf-check-grid">
                    <?php foreach ($crDisclaimers as $di => $dLbl):
                        $did = 'cr_disc_item_' . $di;
                    ?>
                        <label for="<?= $did ?>" class="ipf-check-item">
                            <input type="checkbox" id="<?= $did ?>" name="cr_disclaimers[]" value="<?= clean($dLbl) ?>" <?= in_array($dLbl, $crOldDisc, true) ? 'checked' : '' ?>>
                            <span><?= clean($dLbl) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="wiz-field-group" style="margin-top:8px;margin-bottom:0;">
                    <label for="cr_disclaimer_other" class="form-label" style="font-size:12px;">Others (specify)</label>
                    <input type="text" name="cr_disclaimer_other" id="cr_disclaimer_other" class="form-control" maxlength="150" value="<?= clean($wizOld['cr_disclaimer_other'] ?? '') ?>">
                </div>
                <div class="wiz-field-error" data-err-for="cr_disclaimers"></div>
            </div>
        </div>
    </div>

    <!-- 2E. STATUTORY QUESTIONS (Page 2 Middle) -->
    <div class="ipf-card">
        <div class="ipf-card-head">
            <span class="ipf-card-num">2E</span>
            <div>
                <div class="ipf-card-title">Statutory Questions &amp; Declarations</div>
                <div class="ipf-card-sub">Answer each Yes/No question accurately; details appear only when needed.</div>
            </div>
        </div>
        <div class="ipf-card-body ipf-qa-stack">
            <!-- Deceased -->
            <div class="ipf-qa-row">
                <div class="ipf-qa-top">
                    <span class="ipf-qa-label">Is the author / creator / performer deceased?</span>
                    <div class="ipf-chip-group is-compact">
                        <input type="radio" name="cr_is_deceased" id="cr_dec_no" value="No" class="ipf-sr-input" <?= $crDeceased === 'No' ? 'checked' : '' ?>>
                        <label for="cr_dec_no" class="ipf-chip">No</label>
                        <input type="radio" name="cr_is_deceased" id="cr_dec_yes" value="Yes" class="ipf-sr-input" <?= $crDeceased === 'Yes' ? 'checked' : '' ?>>
                        <label for="cr_dec_yes" class="ipf-chip">Yes</label>
                    </div>
                </div>
                <div class="ipf-cond-box" id="crDeceasedWrap" <?= $crDeceased === 'Yes' ? '' : 'hidden' ?>>
                    <label for="cr_date_of_death" class="form-label">Date of Death <span class="required-mark">*</span></label>
                    <input type="date" name="cr_date_of_death" id="cr_date_of_death" class="form-control" style="max-width:220px;" value="<?= clean($wizOld['cr_date_of_death'] ?? '') ?>">
                    <div class="wiz-field-error" data-err-for="cr_date_of_death"></div>
                </div>
            </div>

            <!-- Co-authors / Additional Parties -->
            <div class="ipf-qa-row">
                <div class="ipf-qa-top">
                    <span class="ipf-qa-label">With co-author(s) or additional copyright owners / licensees / mortgagees?</span>
                    <div class="ipf-chip-group is-compact">
                        <input type="radio" name="cr_with_coauthors" id="cr_co_no" value="No" class="ipf-sr-input" <?= $crWithCo === 'No' ? 'checked' : '' ?>>
                        <label for="cr_co_no" class="ipf-chip">No</label>
                        <input type="radio" name="cr_with_coauthors" id="cr_co_yes" value="Yes" class="ipf-sr-input" <?= $crWithCo === 'Yes' ? 'checked' : '' ?>>
                        <label for="cr_co_yes" class="ipf-chip">Yes (BCRR 2025-2)</label>
                    </div>
                </div>
                <div class="ipf-cond-box" id="crPartiesWrap" <?= $crWithCo === 'Yes' ? '' : 'hidden' ?>>
                    <div class="ipf-repeat-head">
                        <div>
                            <strong>BCRR FORM 2025-2 &mdash; Supplemental Parties</strong>
                            <div class="wiz-field-hint" style="margin-top:2px;">Add co-authors, additional owners, licensees, or mortgagees. Co-authors auto-sync to index.</div>
                        </div>
                        <button type="button" class="btn btn-outline btn-sm" id="crAddPartyBtn">+ Add Party</button>
                    </div>
                    <div id="crPartiesList" class="ipf-repeat-list"></div>
                    <div class="wiz-field-error" data-err-for="cr_parties"></div>
                </div>
            </div>

            <!-- Published -->
            <div class="ipf-qa-row">
                <div class="ipf-qa-top">
                    <span class="ipf-qa-label">Is the work published?</span>
                    <div class="ipf-chip-group is-compact">
                        <input type="radio" name="cr_is_published" id="cr_pub_no" value="No" class="ipf-sr-input" <?= $crPublished === 'No' ? 'checked' : '' ?>>
                        <label for="cr_pub_no" class="ipf-chip">No</label>
                        <input type="radio" name="cr_is_published" id="cr_pub_yes" value="Yes" class="ipf-sr-input" <?= $crPublished === 'Yes' ? 'checked' : '' ?>>
                        <label for="cr_pub_yes" class="ipf-chip">Yes</label>
                    </div>
                </div>
                <div class="ipf-cond-box" id="crPubWrap" <?= $crPublished === 'Yes' ? '' : 'hidden' ?>>
                    <div class="ipf-grid-2">
                        <div class="wiz-field-group">
                            <label for="cr_publisher_name" class="form-label">Name of Publisher <span class="required-mark">*</span></label>
                            <input type="text" name="cr_publisher_name" id="cr_publisher_name" class="form-control" maxlength="180" value="<?= clean($wizOld['cr_publisher_name'] ?? '') ?>">
                            <div class="wiz-field-error" data-err-for="cr_publisher_name"></div>
                        </div>
                        <div class="wiz-field-group">
                            <label for="cr_publisher_isni" class="form-label">Publisher ISNI No. <span class="optional-badge">Optional</span></label>
                            <input type="text" name="cr_publisher_isni" id="cr_publisher_isni" class="form-control" maxlength="40" value="<?= clean($wizOld['cr_publisher_isni'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="ipf-grid-2">
                        <div class="wiz-field-group" style="margin-bottom:0;">
                            <label for="cr_pub_date" class="form-label">Date of First Publication <span class="required-mark">*</span></label>
                            <input type="date" name="cr_pub_date" id="cr_pub_date" class="form-control" value="<?= clean($wizOld['cr_pub_date'] ?? '') ?>">
                            <div class="wiz-field-error" data-err-for="cr_pub_date"></div>
                        </div>
                        <div class="wiz-field-group" style="margin-bottom:0;">
                            <label for="cr_pub_country" class="form-label">Country of First Publication <span class="required-mark">*</span></label>
                            <input type="text" name="cr_pub_country" id="cr_pub_country" class="form-control" maxlength="100" value="<?= clean($wizOld['cr_pub_country'] ?? 'Philippines') ?>">
                            <div class="wiz-field-error" data-err-for="cr_pub_country"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Derivative Work -->
            <div class="ipf-qa-row">
                <div class="ipf-qa-top">
                    <span class="ipf-qa-label">Is the work a derivative work?</span>
                    <div class="ipf-chip-group is-compact">
                        <input type="radio" name="cr_is_derivative" id="cr_der_no" value="No" class="ipf-sr-input" <?= $crDerivative === 'No' ? 'checked' : '' ?>>
                        <label for="cr_der_no" class="ipf-chip">No</label>
                        <input type="radio" name="cr_is_derivative" id="cr_der_yes" value="Yes" class="ipf-sr-input" <?= $crDerivative === 'Yes' ? 'checked' : '' ?>>
                        <label for="cr_der_yes" class="ipf-chip">Yes</label>
                    </div>
                </div>
                <div class="ipf-cond-box" id="crDerivWrap" <?= $crDerivative === 'Yes' ? '' : 'hidden' ?>>
                    <div class="ipf-grid-2">
                        <div class="wiz-field-group" style="margin-bottom:0;">
                            <label for="cr_orig_work_name" class="form-label">Name of the Original Work <span class="required-mark">*</span></label>
                            <input type="text" name="cr_orig_work_name" id="cr_orig_work_name" class="form-control" maxlength="200" value="<?= clean($wizOld['cr_orig_work_name'] ?? '') ?>">
                            <div class="wiz-field-error" data-err-for="cr_orig_work_name"></div>
                        </div>
                        <div class="wiz-field-group" style="margin-bottom:0;">
                            <label for="cr_derivative_type" class="form-label">Type of Derivative Work (A&ndash;F) <span class="required-mark">*</span></label>
                            <?php $dtVal = strtoupper((string) ($wizOld['cr_derivative_type'] ?? '')); ?>
                            <select name="cr_derivative_type" id="cr_derivative_type" class="form-control form-select">
                                <option value="">&mdash; Select type &mdash;</option>
                                <?php foreach ($crDerivTypes as $dk => $dl): ?>
                                    <option value="<?= $dk ?>" <?= $dtVal === $dk ? 'selected' : '' ?>><?= clean($dl) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="wiz-field-error" data-err-for="cr_derivative_type"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- IKSP -->
            <div class="ipf-qa-row">
                <div class="ipf-qa-top">
                    <span class="ipf-qa-label">Is the work derived from an Indigenous Knowledge, System, and Practice (IKSP)?</span>
                    <div class="ipf-chip-group is-compact">
                        <input type="radio" name="cr_is_iksp" id="cr_iksp_no" value="No" class="ipf-sr-input" <?= $crIksp === 'No' ? 'checked' : '' ?>>
                        <label for="cr_iksp_no" class="ipf-chip">No</label>
                        <input type="radio" name="cr_is_iksp" id="cr_iksp_yes" value="Yes" class="ipf-sr-input" <?= $crIksp === 'Yes' ? 'checked' : '' ?>>
                        <label for="cr_iksp_yes" class="ipf-chip">Yes</label>
                    </div>
                </div>
                <div class="ipf-cond-box" id="crIkspWrap" <?= $crIksp === 'Yes' ? '' : 'hidden' ?>>
                    <label for="cr_iksp_source" class="form-label">Name of IKSP Source / Indigenous Community <span class="required-mark">*</span></label>
                    <input type="text" name="cr_iksp_source" id="cr_iksp_source" class="form-control" maxlength="200" value="<?= clean($wizOld['cr_iksp_source'] ?? '') ?>" placeholder="Attach NCIP / community certification in Step 3">
                    <div class="wiz-field-error" data-err-for="cr_iksp_source"></div>
                </div>
            </div>

            <!-- Generative AI (New 2025 Disclosure) -->
            <div class="ipf-qa-row">
                <div class="ipf-qa-top">
                    <span class="ipf-qa-label">Was generative artificial intelligence (AI) used in making the work?</span>
                    <div class="ipf-chip-group is-compact">
                        <input type="radio" name="cr_used_ai" id="cr_ai_no" value="No" class="ipf-sr-input" <?= $crUsedAi === 'No' ? 'checked' : '' ?>>
                        <label for="cr_ai_no" class="ipf-chip">No</label>
                        <input type="radio" name="cr_used_ai" id="cr_ai_yes" value="Yes" class="ipf-sr-input" <?= $crUsedAi === 'Yes' ? 'checked' : '' ?>>
                        <label for="cr_ai_yes" class="ipf-chip">Yes</label>
                    </div>
                </div>
                <div class="ipf-cond-box" id="crAiWrap" <?= $crUsedAi === 'Yes' ? '' : 'hidden' ?>>
                    <label for="cr_ai_details" class="form-label">AI Program(s) &amp; Extent of AI Use <span class="required-mark">*</span></label>
                    <textarea name="cr_ai_details" id="cr_ai_details" class="form-control" rows="2" maxlength="600" placeholder="Indicate exact AI tool(s) used and describe which portions were AI-assisted vs. human-authored..."><?= clean($wizOld['cr_ai_details'] ?? '') ?></textarea>
                    <div class="wiz-field-error" data-err-for="cr_ai_details"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Optional Recordation (Collapsible) -->
    <details class="ipf-details" <?= !empty($wizOld['cr_rec_cert_no']) ? 'open' : '' ?>>
        <summary class="ipf-details-summary">
            <span>Optional &mdash; Recordation of Assignment, Exclusive License, or Mortgage Agreement</span>
            <span class="ipf-details-tag">Expand if applicable</span>
        </summary>
        <div class="ipf-details-body">
            <div class="ipf-grid-3">
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_rec_cert_no" class="form-label">Copyright Certificate Number</label>
                    <input type="text" name="cr_rec_cert_no" id="cr_rec_cert_no" class="form-control" maxlength="80" value="<?= clean($wizOld['cr_rec_cert_no'] ?? '') ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_rec_issue_date" class="form-label">Certificate Issuance Date</label>
                    <input type="date" name="cr_rec_issue_date" id="cr_rec_issue_date" class="form-control" value="<?= clean($wizOld['cr_rec_issue_date'] ?? '') ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_rec_issued_by" class="form-label">Issued by</label>
                    <select name="cr_rec_issued_by" id="cr_rec_issued_by" class="form-control form-select">
                        <option value="">&mdash; Select &mdash;</option>
                        <option value="IPOPHL" <?= $crRecIssuedBy === 'IPOPHL' ? 'selected' : '' ?>>IPOPHL</option>
                        <option value="NLP" <?= $crRecIssuedBy === 'NLP' ? 'selected' : '' ?>>NLP (National Library)</option>
                        <option value="Others" <?= $crRecIssuedBy === 'Others' ? 'selected' : '' ?>>Others (specify)</option>
                    </select>
                </div>
            </div>
            <div class="wiz-field-group" id="crRecOtherWrap" style="margin-top:8px;margin-bottom:0;" <?= $crRecIssuedBy === 'Others' ? '' : 'hidden' ?>>
                <label for="cr_rec_issued_by_other" class="form-label">Specify Issuing Agency</label>
                <input type="text" name="cr_rec_issued_by_other" id="cr_rec_issued_by_other" class="form-control" maxlength="120" value="<?= clean($wizOld['cr_rec_issued_by_other'] ?? '') ?>">
            </div>
        </div>
    </details>

    <!-- Repeatable BCRR 2025-2 Party Card Template -->
    <template id="crPartyTpl">
        <div class="ipf-repeat-card" data-party-card>
            <div class="ipf-repeat-card-bar">
                <strong class="ipf-repeat-idx">Additional Party #__N__</strong>
                <button type="button" class="btn btn-outline btn-sm" data-ipf-remove-card aria-label="Remove additional party">Remove</button>
            </div>
            <div class="ipf-grid-2">
                <div class="wiz-field-group">
                    <label for="cr_p_role___I__" class="form-label">Role <span class="required-mark">*</span></label>
                    <select name="cr_p_role[]" id="cr_p_role___I__" class="form-control form-select">
                        <?php foreach ($crPartyRoles as $pr): ?>
                            <option value="<?= clean($pr) ?>"><?= clean($pr) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="wiz-field-group">
                    <label for="cr_p_kind___I__" class="form-label">Entity Type <span class="required-mark">*</span></label>
                    <select name="cr_p_kind[]" id="cr_p_kind___I__" class="form-control form-select" data-party-kind>
                        <option value="Individual">Individual</option>
                        <option value="Institutional">School / Company / Organization</option>
                    </select>
                </div>
            </div>
            <div data-party-ind>
                <div class="ipf-grid-4">
                    <div class="wiz-field-group">
                        <label for="cr_p_first___I__" class="form-label">First Name <span class="required-mark">*</span></label>
                        <input type="text" name="cr_p_first[]" id="cr_p_first___I__" data-uppercase class="form-control uppercase-input" maxlength="100">
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_p_middle___I__" class="form-label">Middle Name</label>
                        <input type="text" name="cr_p_middle[]" id="cr_p_middle___I__" data-uppercase class="form-control uppercase-input" maxlength="100" placeholder="N/A if none">
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_p_surname___I__" class="form-label">Surname <span class="required-mark">*</span></label>
                        <input type="text" name="cr_p_surname[]" id="cr_p_surname___I__" data-uppercase class="form-control uppercase-input" maxlength="100">
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_p_suffix___I__" class="form-label">Suffix</label>
                        <input type="text" name="cr_p_suffix[]" id="cr_p_suffix___I__" data-uppercase class="form-control uppercase-input" maxlength="20">
                    </div>
                </div>
                <div class="ipf-grid-4">
                    <div class="wiz-field-group">
                        <label for="cr_p_nationality___I__" class="form-label">Nationality</label>
                        <input type="text" name="cr_p_nationality[]" id="cr_p_nationality___I__" class="form-control" maxlength="60" value="Filipino">
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_p_dob___I__" class="form-label">Date of Birth</label>
                        <input type="date" name="cr_p_dob[]" id="cr_p_dob___I__" class="form-control">
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_p_sex___I__" class="form-label">Sex</label>
                        <select name="cr_p_sex[]" id="cr_p_sex___I__" class="form-control form-select">
                            <option value="">Select</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_p_civil___I__" class="form-label">Civil Status</label>
                        <select name="cr_p_civil[]" id="cr_p_civil___I__" class="form-control form-select">
                            <option value="">Select</option>
                            <option value="Single">Single</option>
                            <option value="Married">Married</option>
                            <option value="Widow">Widow</option>
                            <option value="Separated/Divorced">Separated/Divorced</option>
                        </select>
                    </div>
                </div>
                <div class="ipf-grid-4">
                    <div class="wiz-field-group">
                        <label for="cr_p_search___I__" class="form-label">Search Name</label>
                        <select name="cr_p_search_name[]" id="cr_p_search___I__" class="form-control form-select">
                            <option value="Original Name">Original Name</option>
                            <option value="Anonymous">Anonymous</option>
                            <option value="Pseudonym">Pseudonym</option>
                        </select>
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_p_pseudo___I__" class="form-label">Pseudonym</label>
                        <input type="text" name="cr_p_pseudonym[]" id="cr_p_pseudo___I__" class="form-control" maxlength="120" placeholder="If pseudonym">
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_p_isni___I__" class="form-label">ISNI No.</label>
                        <input type="text" name="cr_p_isni[]" id="cr_p_isni___I__" class="form-control" maxlength="40">
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_p_acr___I__" class="form-label">ACR No.</label>
                        <input type="text" name="cr_p_acr[]" id="cr_p_acr___I__" class="form-control" maxlength="60" placeholder="N/A if Filipino">
                    </div>
                </div>
                <input type="hidden" name="cr_p_pseudo_isni[]" value="">
                <div class="ipf-grid-2">
                    <div class="wiz-field-group">
                        <label for="cr_p_dec___I__" class="form-label">Deceased?</label>
                        <select name="cr_p_deceased[]" id="cr_p_dec___I__" class="form-control form-select">
                            <option value="No">No</option>
                            <option value="Yes">Yes</option>
                        </select>
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_p_dod___I__" class="form-label">Date of Death (if Yes)</label>
                        <input type="date" name="cr_p_dod[]" id="cr_p_dod___I__" class="form-control">
                    </div>
                </div>
            </div>
            <div data-party-inst hidden>
                <div class="wiz-field-group">
                    <label for="cr_p_inst___I__" class="form-label">Name of School / Company / Organization <span class="required-mark">*</span></label>
                    <input type="text" name="cr_p_inst[]" id="cr_p_inst___I__" class="form-control" maxlength="200">
                </div>
                <div class="ipf-grid-2">
                    <div class="wiz-field-group">
                        <label for="cr_p_biz___I__" class="form-label">Business Registration</label>
                        <select name="cr_p_biz_reg[]" id="cr_p_biz___I__" class="form-control form-select">
                            <option value="Not applicable">Not applicable</option>
                            <option value="Registered with DTI">Registered with DTI</option>
                            <option value="Registered with SEC">Registered with SEC</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="wiz-field-group">
                        <label for="cr_p_inst_isni___I__" class="form-label">Institutional ISNI No.</label>
                        <input type="text" name="cr_p_inst_isni[]" id="cr_p_inst_isni___I__" class="form-control" maxlength="40">
                    </div>
                </div>
                <input type="hidden" name="cr_p_biz_other[]" value="">
            </div>
            <div class="ipf-grid-3">
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_p_street___I__" class="form-label">Address (Street/Brgy)</label>
                    <input type="text" name="cr_p_street[]" id="cr_p_street___I__" class="form-control" maxlength="180">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_p_city___I__" class="form-label">City / Municipality</label>
                    <input type="text" name="cr_p_city[]" id="cr_p_city___I__" class="form-control" maxlength="100" value="Zamboanga City">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_p_email___I__" class="form-label">Email Address</label>
                    <input type="email" name="cr_p_email[]" id="cr_p_email___I__" class="form-control" maxlength="150" autocomplete="off">
                </div>
            </div>
            <div class="ipf-grid-4" style="margin-top:8px;">
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_p_prov___I__" class="form-label">Province</label>
                    <input type="text" name="cr_p_province[]" id="cr_p_prov___I__" class="form-control" maxlength="100">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_p_reg___I__" class="form-label">Region</label>
                    <input type="text" name="cr_p_region[]" id="cr_p_reg___I__" class="form-control" maxlength="100">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_p_ctry___I__" class="form-label">Country</label>
                    <input type="text" name="cr_p_country[]" id="cr_p_ctry___I__" class="form-control" maxlength="80" value="Philippines">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="cr_p_contact___I__" class="form-label">Contact No.</label>
                    <input type="text" name="cr_p_contact[]" id="cr_p_contact___I__" class="form-control" maxlength="40">
                </div>
            </div>
            <input type="hidden" name="cr_p_zip[]" value="">
        </div>
    </template>
</div>

