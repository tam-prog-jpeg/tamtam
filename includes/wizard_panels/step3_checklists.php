<?php
/**
 * includes/wizard_panels/step3_checklists.php
 * Interactive official IPOPHL Step 3 checklists & live auto-sum sheet counters
 * for Copyright (BCRR 2025-1), Utility Model (Box VII), and Industrial Design (Form 300).
 */
$crDocsList   = ipophl_copyright_docs();
$crOldDocs    = is_array($wizOld['cr_docs'] ?? null) ? $wizOld['cr_docs'] : ['Copy of the Work'];
$crFees       = ipophl_copyright_fees();
$umDocsList   = ipophl_um_docs();
$umOldDocs    = is_array($wizOld['um_docs'] ?? null) ? $wizOld['um_docs'] : [];
$idDocsList   = ipophl_id_docs();
$idOldDocs    = is_array($wizOld['id_docs'] ?? null) ? $wizOld['id_docs'] : [];
$idDelivery   = $wizOld['id_delivery_method'] ?? 'Pickup at IPOPHL';
?>

<!-- COPYRIGHT OFFICIAL CHECKLIST (BCRR FORM 2025-1 Page 2) -->
<div class="ipf-step3-panel" data-wiz-checklist="Copyright" hidden>
    <div class="ipf-card" style="margin-top:14px;">
        <div class="ipf-card-head">
            <span class="ipf-card-num">CHK</span>
            <div>
                <div class="ipf-card-title">Documents Submitted (BCRR FORM 2025-1)</div>
                <div class="ipf-card-sub" id="crStep3DepositHint">Tick every supporting document included in your PDF upload(s).</div>
            </div>
        </div>
        <div class="ipf-card-body">
            <div class="ipf-check-grid">
                <?php foreach ($crDocsList as $i => $dLbl): $did = 'cr_doc_' . $i; ?>
                    <label for="<?= $did ?>" class="ipf-check-item">
                        <input type="checkbox" id="<?= $did ?>" name="cr_docs[]" value="<?= clean($dLbl) ?>" <?= in_array($dLbl, $crOldDocs, true) ? 'checked' : '' ?>>
                        <span><?= clean($dLbl) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="wiz-field-group" style="margin-top:10px;margin-bottom:0;">
                <label for="cr_docs_other" class="form-label" style="font-size:12px;">Other Document(s) Submitted (specify)</label>
                <input type="text" name="cr_docs_other" id="cr_docs_other" class="form-control" maxlength="200" value="<?= clean($wizOld['cr_docs_other'] ?? '') ?>" placeholder="e.g. NCIP certification, PSA Death Certificate, Co-author conforme">
            </div>

            <details class="ipf-details" style="margin-top:12px;">
                <summary class="ipf-details-summary">
                    <span>Reference &mdash; Official IPOPHL Schedule of Copyright Fees</span>
                    <span class="ipf-details-tag">MC 2017-02 / 2021-029</span>
                </summary>
                <div class="ipf-details-body" style="padding:10px;">
                    <div class="table-wrap">
                        <table class="ipf-fee-table" aria-label="Official IPOPHL Schedule of Fees">
                            <thead>
                                <tr>
                                    <th scope="col">Type of Fee</th>
                                    <th scope="col">Small Entity</th>
                                    <th scope="col">Big Entity</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($crFees as [$feeLbl, $sm, $bg]): ?>
                                <tr>
                                    <td><?= clean($feeLbl) ?></td>
                                    <td class="tabular" style="font-family:var(--font-mono);white-space:nowrap;"><?= clean($sm) ?></td>
                                    <td class="tabular" style="font-family:var(--font-mono);white-space:nowrap;"><?= clean($bg) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="wiz-field-hint" style="margin-top:6px;">Exclusive of 1% Legal Research Fee (min. &#8369;10.00, RA 3870 as amended).</div>
                </div>
            </details>
        </div>
    </div>
</div>

<!-- UTILITY MODEL OFFICIAL BOX VII CHECKLIST & SHEET COUNTER -->
<div class="ipf-step3-panel" data-wiz-checklist="Utility Model" hidden>
    <div class="ipf-card" style="margin-top:14px;">
        <div class="ipf-card-head">
            <span class="ipf-card-num">VII</span>
            <div>
                <div class="ipf-card-title">Box No. VII &mdash; Checklist &amp; Sheet Counts</div>
                <div class="ipf-card-sub">Enter the sheet count per section inside your uploaded PDF(s); total calculates automatically.</div>
            </div>
        </div>
        <div class="ipf-card-body">
            <div class="ipf-checklist-split">
                <div>
                    <div class="ipf-subhead" style="margin-top:0;">Number of Sheets</div>
                    <table class="ipf-sheet-table" aria-label="Utility Model sheet counts">
                        <tbody>
                            <tr>
                                <td><label for="um_sheets_request">1. Request</label></td>
                                <td><input type="number" id="um_sheets_request" name="um_sheets_request" min="0" max="9999" value="<?= (int) ($wizOld['um_sheets_request'] ?? 0) ?>" class="form-control ipf-sheet-in" data-sheet-group="um"></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                            <tr>
                                <td><label for="um_sheets_description">2. Description</label></td>
                                <td><input type="number" id="um_sheets_description" name="um_sheets_description" min="0" max="9999" value="<?= (int) ($wizOld['um_sheets_description'] ?? 0) ?>" class="form-control ipf-sheet-in" data-sheet-group="um"></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                            <tr>
                                <td><label for="um_sheets_claims">3. Claim(s)</label></td>
                                <td><input type="number" id="um_sheets_claims" name="um_sheets_claims" min="0" max="9999" value="<?= (int) ($wizOld['um_sheets_claims'] ?? 0) ?>" class="form-control ipf-sheet-in" data-sheet-group="um"></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                            <tr>
                                <td><label for="um_sheets_abstract">4. Abstract</label></td>
                                <td><input type="number" id="um_sheets_abstract" name="um_sheets_abstract" min="0" max="9999" value="<?= (int) ($wizOld['um_sheets_abstract'] ?? 0) ?>" class="form-control ipf-sheet-in" data-sheet-group="um"></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                            <tr>
                                <td><label for="um_sheets_drawings">5. Drawing(s)</label></td>
                                <td><input type="number" id="um_sheets_drawings" name="um_sheets_drawings" min="0" max="9999" value="<?= (int) ($wizOld['um_sheets_drawings'] ?? 0) ?>" class="form-control ipf-sheet-in" data-sheet-group="um"></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                            <tr>
                                <td>
                                    <label for="um_seq_paper_chk" class="ipf-inline-check" style="font-size:12px;">
                                        <input type="checkbox" id="um_seq_paper_chk" name="um_seq_paper_chk" value="1" <?= !empty($wizOld['um_seq_paper_chk']) ? 'checked' : '' ?>>
                                        <span>6a. Sequence Listing (Paper)</span>
                                    </label>
                                </td>
                                <td><input type="number" id="um_sheets_seq_paper" name="um_sheets_seq_paper" min="0" max="9999" value="<?= (int) ($wizOld['um_sheets_seq_paper'] ?? 0) ?>" class="form-control ipf-sheet-in" data-sheet-group="um" aria-label="Sequence listing paper sheets" <?= !empty($wizOld['um_seq_paper_chk']) ? '' : 'disabled' ?>></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                            <tr>
                                <td>
                                    <label for="um_seq_pdf_chk" class="ipf-inline-check" style="font-size:12px;">
                                        <input type="checkbox" id="um_seq_pdf_chk" name="um_seq_pdf_chk" value="1" <?= !empty($wizOld['um_seq_pdf_chk']) ? 'checked' : '' ?>>
                                        <span>6b. Sequence Listing (PDF OCR)</span>
                                    </label>
                                </td>
                                <td><input type="number" id="um_sheets_seq_pdf" name="um_sheets_seq_pdf" min="0" max="9999" value="<?= (int) ($wizOld['um_sheets_seq_pdf'] ?? 0) ?>" class="form-control ipf-sheet-in" data-sheet-group="um" aria-label="Sequence listing PDF OCR sheets" <?= !empty($wizOld['um_seq_pdf_chk']) ? '' : 'disabled' ?>></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                            <tr class="ipf-sheet-total-row">
                                <td><strong>Total</strong></td>
                                <td><strong id="umSheetTotal" class="tabular" style="font-family:var(--font-mono);">0</strong></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="wiz-field-group" style="margin-top:10px;margin-bottom:0;">
                        <label for="um_abstract_figure" class="form-label" style="font-size:12px;">Suggested Figure No.(s) for Abstract</label>
                        <input type="text" name="um_abstract_figure" id="um_abstract_figure" class="form-control" maxlength="40" value="<?= clean($wizOld['um_abstract_figure'] ?? '') ?>" placeholder="e.g. Fig. 1">
                    </div>
                </div>
                <div>
                    <div class="ipf-subhead" style="margin-top:0;">Accompanied by</div>
                    <div class="ipf-check-stack">
                        <?php foreach ($umDocsList as $i => $dLbl): $did = 'um_doc_' . $i; ?>
                            <label for="<?= $did ?>" class="ipf-check-item">
                                <input type="checkbox" id="<?= $did ?>" name="um_docs[]" value="<?= clean($dLbl) ?>" <?= in_array($dLbl, $umOldDocs, true) ? 'checked' : '' ?>>
                                <span><?= clean($dLbl) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="wiz-field-group" style="margin-top:10px;margin-bottom:0;">
                        <label for="um_docs_other" class="form-label" style="font-size:12px;">Other documents (specify)</label>
                        <input type="text" name="um_docs_other" id="um_docs_other" class="form-control" maxlength="200" value="<?= clean($wizOld['um_docs_other'] ?? '') ?>">
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- INDUSTRIAL DESIGN FORM 300 OFFICIAL CHECKLIST & SHEET COUNTER -->
<div class="ipf-step3-panel" data-wiz-checklist="Industrial Design" hidden>
    <div class="ipf-card" style="margin-top:14px;">
        <div class="ipf-card-head">
            <span class="ipf-card-num">CHK</span>
            <div>
                <div class="ipf-card-title">Form 300 Checklist, Embodiments &amp; Delivery</div>
                <div class="ipf-card-sub">Include 7 clear orthographic perspectives on a neutral background (no dimension lines).</div>
            </div>
        </div>
        <div class="ipf-card-body">
            <div class="ipf-checklist-split">
                <div>
                    <div class="ipf-subhead" style="margin-top:0;">Number of Sheets</div>
                    <table class="ipf-sheet-table" aria-label="Industrial Design sheet counts">
                        <tbody>
                            <tr>
                                <td><label for="id_sheets_request">1. Request</label></td>
                                <td><input type="number" id="id_sheets_request" name="id_sheets_request" min="0" max="9999" value="<?= (int) ($wizOld['id_sheets_request'] ?? 0) ?>" class="form-control ipf-sheet-in" data-sheet-group="id"></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                            <tr>
                                <td><label for="id_sheets_description">2. Description</label></td>
                                <td><input type="number" id="id_sheets_description" name="id_sheets_description" min="0" max="9999" value="<?= (int) ($wizOld['id_sheets_description'] ?? 0) ?>" class="form-control ipf-sheet-in" data-sheet-group="id"></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                            <tr>
                                <td><label for="id_sheets_claims">3. Claims</label></td>
                                <td><input type="number" id="id_sheets_claims" name="id_sheets_claims" min="0" max="9999" value="<?= (int) ($wizOld['id_sheets_claims'] ?? 0) ?>" class="form-control ipf-sheet-in" data-sheet-group="id"></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                            <tr>
                                <td><label for="id_sheets_drawings">4. Drawing/s</label></td>
                                <td><input type="number" id="id_sheets_drawings" name="id_sheets_drawings" min="0" max="9999" value="<?= (int) ($wizOld['id_sheets_drawings'] ?? 0) ?>" class="form-control ipf-sheet-in" data-sheet-group="id"></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                            <tr class="ipf-sheet-total-row">
                                <td><strong>TOTAL</strong></td>
                                <td><strong id="idSheetTotal" class="tabular" style="font-family:var(--font-mono);">0</strong></td>
                                <td class="ipf-sheet-unit">sheets</td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="ipf-grid-2" style="margin-top:10px;">
                        <div class="wiz-field-group" style="margin-bottom:0;">
                            <label for="id_abstract_figure" class="form-label" style="font-size:12px;">Figure No. for Abstract</label>
                            <input type="text" name="id_abstract_figure" id="id_abstract_figure" class="form-control" maxlength="40" value="<?= clean($wizOld['id_abstract_figure'] ?? '') ?>" placeholder="e.g. Fig. 1">
                        </div>
                        <div class="wiz-field-group" style="margin-bottom:0;">
                            <label for="id_embodiments" class="form-label" style="font-size:12px;">Total Embodiments <span class="required-mark">*</span></label>
                            <input type="number" name="id_embodiments" id="id_embodiments" class="form-control" min="1" max="500" value="<?= (int) ($wizOld['id_embodiments'] ?? 1) ?>">
                        </div>
                    </div>
                </div>
                <div>
                    <div class="ipf-subhead" style="margin-top:0;">Accompanied by</div>
                    <div class="ipf-check-stack">
                        <?php foreach ($idDocsList as $i => $dLbl): $did = 'id_doc_' . $i; ?>
                            <label for="<?= $did ?>" class="ipf-check-item">
                                <input type="checkbox" id="<?= $did ?>" name="id_docs[]" value="<?= clean($dLbl) ?>" <?= in_array($dLbl, $idOldDocs, true) ? 'checked' : '' ?>>
                                <span><?= clean($dLbl) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="wiz-field-group" style="margin-top:10px;margin-bottom:0;">
                        <label for="id_docs_other" class="form-label" style="font-size:12px;">Other document/s (specify)</label>
                        <input type="text" name="id_docs_other" id="id_docs_other" class="form-control" maxlength="200" value="<?= clean($wizOld['id_docs_other'] ?? '') ?>">
                    </div>
                </div>
            </div>

            <fieldset class="ipf-fieldset" style="margin-top:14px;">
                <legend class="form-label">Certificate of Registration Delivery Method (if granted) <span class="required-mark">*</span></legend>
                <div class="ipf-chip-group">
                    <?php foreach (['Pickup at IPOPHL' => 'id_del_pick', 'Mail to Applicant' => 'id_del_app', 'Mail to Agent / Authorized Representative' => 'id_del_agent'] as $dl => $did): ?>
                        <input type="radio" name="id_delivery_method" id="<?= $did ?>" value="<?= clean($dl) ?>" class="ipf-sr-input" <?= $idDelivery === $dl ? 'checked' : '' ?>>
                        <label for="<?= $did ?>" class="ipf-chip"><?= clean($dl) ?></label>
                    <?php endforeach; ?>
                </div>
                <div class="wiz-field-hint">Mailings may be subject to additional IPOPHL mailing fees.</div>
            </fieldset>
        </div>
    </div>
</div>

