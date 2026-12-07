<?php
/**
 * includes/wizard_panels/utility_model_request.php
 * Official IPOPHL Request for the Registration of a Utility Model
 * (Revision 01, March 2015 — Sheets 1, 2 & Supplemental Box).
 */
$umAppRole = $wizOld['um_app_role'] ?? 'Applicant and Maker';
$umDefaultName = $wizPrimaryAuthor;
$umDefaultAddr = trim(($wizPrefill['address'] ?? '') !== '' ? $wizPrefill['address'] . ', Zamboanga City, Philippines' : 'R.T. Lim Boulevard, Baliwasan, Zamboanga City, Philippines');
?>
<div class="wiz-cat-panel ipf-panel" data-wiz-panel="Utility Model" hidden>
    <div class="ipf-form-badge-row">
        <span class="ipf-form-code">UM REQUEST &middot; REV. 01</span>
        <span class="ipf-form-caption">Request for the Registration of a Utility Model (March 2015) &middot; Box VII checklist appears in Step 3.</span>
    </div>

    <div class="ipf-linked-title">
        <span class="ipf-linked-kicker">Box No. I &mdash; Title of the Utility Model (from Step 1)</span>
        <strong data-ipf-mirror-title>&mdash;</strong>
    </div>

    <!-- BOX II: APPLICANT -->
    <div class="ipf-card">
        <div class="ipf-card-head">
            <span class="ipf-card-num">II</span>
            <div>
                <div class="ipf-card-title">Box No. II &mdash; Applicant (Whether or Not Also Maker)</div>
                <div class="ipf-card-sub">Pre-filled from your account. Change if filing for a legal entity or separate applicant.</div>
            </div>
        </div>
        <div class="ipf-card-body">
            <fieldset class="ipf-fieldset" style="margin-bottom:12px;">
                <legend class="form-label">The person in this box is <span class="required-mark">*</span></legend>
                <div class="ipf-chip-group">
                    <input type="radio" name="um_app_role" id="um_ar_both" value="Applicant and Maker" class="ipf-sr-input" <?= $umAppRole === 'Applicant and Maker' ? 'checked' : '' ?>>
                    <label for="um_ar_both" class="ipf-chip">Applicant and Maker</label>
                    <input type="radio" name="um_app_role" id="um_ar_only" value="Applicant only" class="ipf-sr-input" <?= $umAppRole === 'Applicant only' ? 'checked' : '' ?>>
                    <label for="um_ar_only" class="ipf-chip">Applicant only</label>
                </div>
            </fieldset>

            <div class="ipf-grid-2">
                <div class="wiz-field-group">
                    <label for="um_app_name" class="form-label">Full Name / Legal Entity Name <span class="required-mark">*</span></label>
                    <input type="text" name="um_app_name" id="um_app_name" data-uppercase class="form-control uppercase-input" maxlength="200" value="<?= clean($wizOld['um_app_name'] ?? $umDefaultName) ?>">
                    <div class="wiz-field-error" data-err-for="um_app_name"></div>
                </div>
                <div class="wiz-field-group">
                    <label for="um_app_email" class="form-label">E-Mail Address <span class="required-mark">*</span></label>
                    <input type="email" name="um_app_email" id="um_app_email" class="form-control" maxlength="150" autocomplete="email" value="<?= clean($wizOld['um_app_email'] ?? ($wizPrefill['email'] ?? '')) ?>">
                    <div class="wiz-field-error" data-err-for="um_app_email"></div>
                </div>
            </div>

            <div class="wiz-field-group">
                <label for="um_app_address" class="form-label">Complete Address <span class="required-mark">*</span></label>
                <input type="text" name="um_app_address" id="um_app_address" class="form-control" maxlength="300" value="<?= clean($wizOld['um_app_address'] ?? $umDefaultAddr) ?>">
                <div class="wiz-field-error" data-err-for="um_app_address"></div>
            </div>

            <div class="ipf-grid-4">
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="um_app_tel" class="form-label">Telephone (incl. area code)</label>
                    <input type="text" name="um_app_tel" id="um_app_tel" class="form-control" maxlength="50" value="<?= clean($wizOld['um_app_tel'] ?? ($wizPrefill['contact_number'] ?? '')) ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="um_app_fax" class="form-label">Fax No. <span class="optional-badge">Opt.</span></label>
                    <input type="text" name="um_app_fax" id="um_app_fax" class="form-control" maxlength="50" value="<?= clean($wizOld['um_app_fax'] ?? '') ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="um_app_nationality" class="form-label">Country of Nationality <span class="required-mark">*</span></label>
                    <input type="text" name="um_app_nationality" id="um_app_nationality" class="form-control" maxlength="80" value="<?= clean($wizOld['um_app_nationality'] ?? 'Philippines') ?>">
                    <div class="wiz-field-error" data-err-for="um_app_nationality"></div>
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="um_app_residence" class="form-label">Country of Residence <span class="required-mark">*</span></label>
                    <input type="text" name="um_app_residence" id="um_app_residence" class="form-control" maxlength="80" value="<?= clean($wizOld['um_app_residence'] ?? 'Philippines') ?>">
                    <div class="wiz-field-error" data-err-for="um_app_residence"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- BOX III: MAKER/S (Repeatable — supports >3 via Supplemental Box automatically) -->
    <div class="ipf-card">
        <div class="ipf-card-head">
            <span class="ipf-card-num">III</span>
            <div style="flex:1;min-width:0;">
                <div class="ipf-card-title">Box No. III &mdash; Maker/s <span id="umMakersReqBadge" class="optional-badge">Optional if sole</span></div>
                <div class="ipf-card-sub">Add co-makers or the primary maker if Box II is &ldquo;Applicant only&rdquo;. Supports unlimited rows (auto-handles Supplemental Box).</div>
            </div>
            <button type="button" class="btn btn-outline btn-sm" id="umAddMakerBtn">+ Add Maker</button>
        </div>
        <div class="ipf-card-body">
            <div id="umMakersList" class="ipf-repeat-list"></div>
            <div class="wiz-field-hint" id="umMakersEmptyHint">No additional makers listed. Click <strong>+ Add Maker</strong> to add co-makers.</div>
            <div class="wiz-field-error" data-err-for="um_makers"></div>
        </div>
    </div>

    <!-- BOX IV: AGENT / COMMON REPRESENTATIVE (Collapsible) -->
    <details class="ipf-details" <?= !empty($wizOld['um_agent_name_address']) ? 'open' : '' ?>>
        <summary class="ipf-details-summary">
            <span>Box No. IV &mdash; Agent or Common Representative (if any)</span>
            <span class="ipf-details-tag">Optional</span>
        </summary>
        <div class="ipf-details-body">
            <div class="wiz-field-group">
                <label for="um_agent_name_address" class="form-label">Name &amp; Address (including postal code)</label>
                <textarea name="um_agent_name_address" id="um_agent_name_address" class="form-control" rows="2" maxlength="400" placeholder="Legal entity or common representative appointed to act on behalf of applicant(s)..."><?= clean($wizOld['um_agent_name_address'] ?? '') ?></textarea>
            </div>
            <div class="ipf-grid-3">
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="um_agent_tel" class="form-label">Telephone (incl. area code)</label>
                    <input type="text" name="um_agent_tel" id="um_agent_tel" class="form-control" maxlength="50" value="<?= clean($wizOld['um_agent_tel'] ?? '') ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="um_agent_fax" class="form-label">Fax No.</label>
                    <input type="text" name="um_agent_fax" id="um_agent_fax" class="form-control" maxlength="50" value="<?= clean($wizOld['um_agent_fax'] ?? '') ?>">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="um_agent_email" class="form-label">E-Mail Address</label>
                    <input type="email" name="um_agent_email" id="um_agent_email" class="form-control" maxlength="150" autocomplete="off" value="<?= clean($wizOld['um_agent_email'] ?? '') ?>">
                    <div class="wiz-field-error" data-err-for="um_agent_email"></div>
                </div>
            </div>
        </div>
    </details>

    <!-- BOX V: PRIORITY CLAIMS (Collapsible + Repeatable) -->
    <details class="ipf-details">
        <summary class="ipf-details-summary">
            <span>Box No. V &mdash; Priority Claim (earlier applications, if any)</span>
            <span class="ipf-details-tag">Optional</span>
        </summary>
        <div class="ipf-details-body">
            <div class="ipf-repeat-head">
                <span class="wiz-field-hint" style="margin:0;">Claim priority from earlier foreign/local filings (supports 1&ndash;3+ rows).</span>
                <button type="button" class="btn btn-outline btn-sm" id="umAddPrioBtn">+ Add Priority Claim</button>
            </div>
            <div id="umPrioList" class="ipf-repeat-list" style="margin-top:8px;"></div>
            <div class="wiz-field-error" data-err-for="um_priorities"></div>
        </div>
    </details>

    <!-- SUPPLEMENTAL BOX (Sheet 3 Continuation) -->
    <details class="ipf-details" <?= !empty($wizOld['um_supplemental_box']) ? 'open' : '' ?>>
        <summary class="ipf-details-summary">
            <span>Sheet 3 &mdash; Supplemental Box (Continuation notes, if space insufficient)</span>
            <span class="ipf-details-tag">Optional</span>
        </summary>
        <div class="ipf-details-body">
            <div class="wiz-field-group" style="margin-bottom:0;">
                <label for="um_supplemental_box" class="form-label">Continuation Text (indicate Box No.)</label>
                <textarea name="um_supplemental_box" id="um_supplemental_box" class="form-control" rows="3" maxlength="3000" placeholder="e.g. Continuation of Box No. III — additional details if needed..."><?= clean($wizOld['um_supplemental_box'] ?? '') ?></textarea>
            </div>
        </div>
    </details>

    <!-- OPTIONAL INLINE TECHNICAL SUMMARY FOR EVALUATOR PREVIEW -->
    <details class="ipf-details" open>
        <summary class="ipf-details-summary">
            <span>Technical Summary for Quick Evaluator Preview</span>
            <span class="ipf-details-tag">Optional &middot; PDF holds full spec</span>
        </summary>
        <div class="ipf-details-body">
            <div class="ipf-grid-2">
                <div class="wiz-field-group">
                    <label for="wiz_um_device_field" class="form-label">Apparatus / Implement Field</label>
                    <input type="text" name="um_device_field" id="wiz_um_device_field" class="form-control" maxlength="250" placeholder="e.g. Ergonomic Cassava Peeling Tool, Solar Dryer" value="<?= clean($wizOld['um_device_field'] ?? '') ?>">
                </div>
                <div class="wiz-field-group">
                    <label for="wiz_um_prototype_status" class="form-label">Prototype Readiness</label>
                    <?php $umProto = $wizOld['um_prototype_status'] ?? ''; ?>
                    <select name="um_prototype_status" id="wiz_um_prototype_status" class="form-control form-select">
                        <option value="">&mdash; Select if applicable &mdash;</option>
                        <option value="Functional Working Prototype Fabricated & Tested" <?= $umProto === 'Functional Working Prototype Fabricated & Tested' ? 'selected' : '' ?>>Functional Working Prototype Fabricated &amp; Tested</option>
                        <option value="Laboratory Bench-scale Prototype Built" <?= $umProto === 'Laboratory Bench-scale Prototype Built' ? 'selected' : '' ?>>Laboratory Bench-scale Prototype Built</option>
                        <option value="3D CAD Assembly & Complete Technical Drawings" <?= $umProto === '3D CAD Assembly & Complete Technical Drawings' ? 'selected' : '' ?>>3D CAD Assembly &amp; Complete Technical Drawings</option>
                    </select>
                </div>
            </div>
            <div class="wiz-field-group">
                <label for="wiz_um_existing_drawback" class="form-label">Deficiencies of Conventional Devices</label>
                <textarea name="um_existing_drawback" id="wiz_um_existing_drawback" class="form-control" rows="2" placeholder="Brief problem summary (optional if covered in uploaded PDF description)..."><?= clean($wizOld['um_existing_drawback'] ?? '') ?></textarea>
            </div>
            <div class="wiz-field-group">
                <label for="wiz_um_technical_construction" class="form-label">New Physical Configuration &amp; Construction</label>
                <textarea name="um_technical_construction" id="wiz_um_technical_construction" class="form-control" rows="2" placeholder="Key structural arrangement and connections..."><?= clean($wizOld['um_technical_construction'] ?? '') ?></textarea>
            </div>
            <div class="wiz-field-group" style="margin-bottom:0;">
                <label for="wiz_um_operational_benefit" class="form-label">Practical Advantages &amp; Operational Utility</label>
                <textarea name="um_operational_benefit" id="wiz_um_operational_benefit" class="form-control" rows="2" placeholder="Measurable throughput, cost, or ergonomic improvement..."><?= clean($wizOld['um_operational_benefit'] ?? '') ?></textarea>
            </div>
        </div>
    </details>

    <!-- Templates -->
    <template id="umMakerTpl">
        <div class="ipf-repeat-card" data-maker-card>
            <div class="ipf-repeat-card-bar">
                <strong class="ipf-repeat-idx">Maker #__N__</strong>
                <button type="button" class="btn btn-outline btn-sm" data-ipf-remove-card aria-label="Remove maker">Remove</button>
            </div>
            <div class="ipf-grid-2">
                <div class="wiz-field-group">
                    <label for="um_m_role___I__" class="form-label">Role <span class="required-mark">*</span></label>
                    <select name="um_maker_role[]" id="um_m_role___I__" class="form-control form-select">
                        <option value="Maker only">Maker only</option>
                        <option value="Applicant and Maker">Applicant and Maker</option>
                    </select>
                </div>
                <div class="wiz-field-group">
                    <label for="um_m_name___I__" class="form-label">Full Name (SURNAME, FIRST NAME M.I.) <span class="required-mark">*</span></label>
                    <input type="text" name="um_maker_name[]" id="um_m_name___I__" data-uppercase class="form-control uppercase-input" maxlength="200" placeholder="DELA CRUZ, JUAN A.">
                </div>
            </div>
            <div class="wiz-field-group">
                <label for="um_m_addr___I__" class="form-label">Complete Address</label>
                <input type="text" name="um_maker_address[]" id="um_m_addr___I__" class="form-control" maxlength="300" placeholder="Street, Barangay, City, Province, Postal Code">
            </div>
            <div class="ipf-grid-2">
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="um_m_nat___I__" class="form-label">Country of Nationality <small>(req. if Applicant &amp; Maker)</small></label>
                    <input type="text" name="um_maker_nationality[]" id="um_m_nat___I__" class="form-control" maxlength="80" value="Philippines">
                </div>
                <div class="wiz-field-group" style="margin-bottom:0;">
                    <label for="um_m_res___I__" class="form-label">Country of Residence <small>(req. if Applicant &amp; Maker)</small></label>
                    <input type="text" name="um_maker_residence[]" id="um_m_res___I__" class="form-control" maxlength="80" value="Philippines">
                </div>
            </div>
        </div>
    </template>

    <template id="umPrioTpl">
        <div class="ipf-repeat-row" data-prio-card>
            <div class="wiz-field-group" style="margin-bottom:0;">
                <label for="um_pc___I__" class="form-label">Country Filed <span class="required-mark">*</span></label>
                <input type="text" name="um_prio_country[]" id="um_pc___I__" class="form-control" maxlength="100" placeholder="e.g. Philippines / Japan">
            </div>
            <div class="wiz-field-group" style="margin-bottom:0;">
                <label for="um_pd___I__" class="form-label">Filing Date <span class="required-mark">*</span></label>
                <input type="date" name="um_prio_date[]" id="um_pd___I__" class="form-control">
            </div>
            <div class="wiz-field-group" style="margin-bottom:0;">
                <label for="um_pn___I__" class="form-label">Application No. <span class="required-mark">*</span></label>
                <input type="text" name="um_prio_no[]" id="um_pn___I__" class="form-control" maxlength="80">
            </div>
            <button type="button" class="btn btn-outline btn-sm ipf-row-rm" data-ipf-remove-card aria-label="Remove priority claim">&times;</button>
        </div>
    </template>
</div>

