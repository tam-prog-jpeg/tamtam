<?php
/**
 * includes/render_application_form_data.php
 * -----------------------------------------------------------------
 * Shared print-friendly structured renderer for official IPOPHL
 * application filings stored in `applications.form_data` JSON:
 *   - BCRR-2025-1      (Copyright + supplemental BCRR-2025-2)
 *   - IPOPHL-UM-2015   (Utility Model Request, Rev. 01, March 2015)
 *   - IPOPHL-FORM-300  (Industrial Design Registration Request)
 *
 * Expected variable in scope:
 *   - array $ipophlFormData (from ipophl_decode_form_data())
 * -----------------------------------------------------------------
 */

if (!isset($ipophlFormData) || !is_array($ipophlFormData)) {
    return;
}

if (!function_exists('_ipfd_person_name')) {
    function _ipfd_person_name(array $p, string $lastKey = 'surname'): string
    {
        $last = trim((string) ($p[$lastKey] ?? ''));
        $first = trim((string) ($p['first_name'] ?? ''));
        $mid = trim((string) ($p['middle_name'] ?? ''));
        $suf = trim((string) ($p['suffix'] ?? ''));
        if ($mid !== '' && strtoupper($mid) === 'N/A') $mid = '';
        if ($suf !== '' && strtoupper($suf) === 'N/A') $suf = '';
        $name = trim($last . ($last !== '' && $first !== '' ? ', ' : '') . $first);
        if ($mid !== '') $name .= ' ' . $mid;
        if ($suf !== '') $name .= ' ' . $suf;
        return $name !== '' ? $name : '—';
    }

    function _ipfd_val($v, string $fallback = '—'): string
    {
        $s = trim((string) ($v ?? ''));
        return $s !== '' ? $s : $fallback;
    }

    function _ipfd_has_any(array $arr): bool
    {
        foreach ($arr as $v) {
            if (is_array($v)) {
                if (_ipfd_has_any($v)) return true;
            } elseif (trim((string) ($v ?? '')) !== '') {
                return true;
            }
        }
        return false;
    }

    function _ipfd_pill(string $text, string $variant = ''): string
    {
        $cls = 'ipfd-pill' . ($variant !== '' ? ' is-' . $variant : '');
        return '<span class="' . $cls . '">' . clean($text) . '</span>';
    }

    function _ipfd_pill_list(array $items, string $other = '', string $emptyLabel = 'None selected'): string
    {
        $all = [];
        foreach ($items as $it) {
            $s = trim((string) $it);
            if ($s !== '') $all[] = $s;
        }
        if (trim($other) !== '') {
            $all[] = 'Others: ' . trim($other);
        }
        if (empty($all)) {
            return '<span class="ipfd-muted">' . clean($emptyLabel) . '</span>';
        }
        $html = '<div class="ipfd-pill-list">';
        foreach ($all as $label) {
            $html .= '<span class="ipfd-pill">' . clean($label) . '</span>';
        }
        $html .= '</div>';
        return $html;
    }
}

$code = (string) ($ipophlFormData['form_code'] ?? '');
$formTitle = (string) ($ipophlFormData['form_title'] ?? 'Official IPOPHL Filing Form');
$suppNotes = trim((string) ($ipophlFormData['supplemental_notes'] ?? ''));
?>
<div class="ipfd-stack">
<?php if ($code === 'BCRR-2025-1'):
    $filing = (array) ($ipophlFormData['filing'] ?? []);
    $owner = (array) ($ipophlFormData['owner'] ?? []);
    $ownerKind = (string) ($owner['kind'] ?? 'Individual');
    $ownerIsAuthor = (string) ($ipophlFormData['owner_is_author'] ?? 'Yes');
    $author = is_array($ipophlFormData['author'] ?? null) ? $ipophlFormData['author'] : null;
    $work = (array) ($ipophlFormData['work'] ?? []);
    $decl = (array) ($ipophlFormData['declarations'] ?? []);
    $rec = (array) ($ipophlFormData['recordation'] ?? []);
    $parties = is_array($ipophlFormData['supplemental_parties'] ?? null) ? $ipophlFormData['supplemental_parties'] : [];
    $docs = (array) ($ipophlFormData['documents_submitted'] ?? []);
    $consents = (array) ($ipophlFormData['consents'] ?? []);
    $badgeCode = !empty($parties) ? 'BCRR FORM 2025-1 + 2025-2' : 'BCRR FORM 2025-1';
?>
    <div class="ipfd-banner">
        <strong><?= clean($formTitle) ?></strong>
        <span class="ipfd-code-tag"><?= clean($badgeCode) ?></span>
    </div>

    <!-- Filing Metadata -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Filing Metadata</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">Submission Type</th>
                    <td><?= clean(_ipfd_val($filing['submission_type'] ?? '')) ?><?php if (!empty($filing['submission_detail'])): ?> <span class="ipfd-muted">(<?= clean($filing['submission_detail']) ?>)</span><?php endif; ?></td>
                </tr>
                <tr>
                    <th scope="row">Type of Application (Volume)</th>
                    <td>
                        <?= clean(_ipfd_val($filing['application_volume'] ?? '')) ?>
                        <?php if (($filing['application_volume'] ?? '') === 'Bulk Filing'): ?>
                            <span class="ipfd-muted">&middot; <?= (int) ($filing['bulk_count'] ?? 0) ?> works</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Domicile</th>
                    <td><?= clean(_ipfd_val($filing['domicile'] ?? '')) ?></td>
                </tr>
                <tr>
                    <th scope="row">Type of Applicant</th>
                    <td>
                        <?= clean(_ipfd_val($filing['applicant_type'] ?? '')) ?>
                        <?php if (($filing['applicant_type'] ?? '') === 'Other' && !empty($filing['applicant_type_other'])): ?>
                            &mdash; <?= clean($filing['applicant_type_other']) ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php if (!empty($filing['agent_representative'])): ?>
                <tr>
                    <th scope="row">Agent / Representative</th>
                    <td><?= clean($filing['agent_representative']) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Asset Size of Copyright Owner</th>
                    <td><?= clean(_ipfd_val($filing['asset_size'] ?? '')) ?></td>
                </tr>
                <tr>
                    <th scope="row">Hard Copy Certificate</th>
                    <td>
                        <?= ($filing['hard_copy_requested'] ?? 'No') === 'Yes'
                            ? _ipfd_pill('Yes — Qty: ' . (int) ($filing['hard_copy_qty'] ?? 1), 'ok')
                            : _ipfd_pill('No (Electronic copy only)') ?>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Copyright Owner Information -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Copyright Owner Information (<?= clean($ownerKind) ?>)</div>
        <table class="ipfd-table">
            <tbody>
                <?php if ($ownerKind === 'Institutional'): ?>
                <tr>
                    <th scope="row">School / Company / Organization</th>
                    <td><strong><?= clean(_ipfd_val($owner['institution_name'] ?? '')) ?></strong></td>
                </tr>
                <?php if (!empty($owner['isni'])): ?>
                <tr>
                    <th scope="row">ISNI</th>
                    <td class="ipfd-mono"><?= clean($owner['isni']) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Business Registration</th>
                    <td>
                        <?= clean(_ipfd_val($owner['business_reg'] ?? '')) ?>
                        <?php if (($owner['business_reg'] ?? '') === 'Other' && !empty($owner['business_reg_other'])): ?>
                            &mdash; <?= clean($owner['business_reg_other']) ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php else: ?>
                <tr>
                    <th scope="row">Full Name</th>
                    <td class="ipfd-mono"><strong><?= clean(_ipfd_person_name($owner, 'surname')) ?></strong></td>
                </tr>
                <?php if (!empty($owner['isni'])): ?>
                <tr>
                    <th scope="row">ISNI</th>
                    <td class="ipfd-mono"><?= clean($owner['isni']) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Name in IPOPHL Search</th>
                    <td>
                        <?= clean(_ipfd_val($owner['search_name'] ?? 'Original Name')) ?>
                        <?php if (($owner['search_name'] ?? '') === 'Pseudonym' && !empty($owner['pseudonym'])): ?>
                            &mdash; <em><?= clean($owner['pseudonym']) ?></em>
                            <?php if (!empty($owner['pseudo_isni'])): ?>
                                <span class="ipfd-muted">(ISNI: <?= clean($owner['pseudo_isni']) ?>)</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Nationality</th>
                    <td>
                        <?= clean(_ipfd_val($owner['nationality'] ?? '')) ?>
                        <?php if (!empty($owner['acr_no']) && strtoupper((string) $owner['acr_no']) !== 'N/A'): ?>
                            <span class="ipfd-muted">&middot; ACR No.: <?= clean($owner['acr_no']) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php if (!empty($owner['dob'])): ?>
                <tr>
                    <th scope="row">Date of Birth</th>
                    <td class="ipfd-mono"><?= clean(ipophl_format_display_date($owner['dob'])) ?></td>
                </tr>
                <?php endif; ?>
                <?php
                    $demoBits = array_filter([
                        trim((string) ($owner['sex'] ?? '')),
                        trim((string) ($owner['civil_status'] ?? '')),
                    ]);
                    if (!empty($demoBits)):
                ?>
                <tr>
                    <th scope="row">Sex / Civil Status</th>
                    <td><?= clean(implode(' · ', $demoBits)) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Owner is also the Author?</th>
                    <td><?= $ownerIsAuthor === 'Yes' ? _ipfd_pill('Yes', 'ok') : _ipfd_pill('No (see Author section below)') ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Complete Address</th>
                    <td><?= clean(_ipfd_val(ipophl_format_address((array) ($owner['address'] ?? [])))) ?></td>
                </tr>
                <tr>
                    <th scope="row">Email Address</th>
                    <td class="ipfd-mono"><?= clean(_ipfd_val($owner['email'] ?? '')) ?></td>
                </tr>
                <?php if (!empty($owner['contact'])): ?>
                <tr>
                    <th scope="row">Contact Number</th>
                    <td class="ipfd-mono"><?= clean($owner['contact']) ?></td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($author !== null): ?>
    <!-- Conditional Author / Creator / Performer -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Author / Creator / Performer Information</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">Full Name</th>
                    <td class="ipfd-mono"><strong><?= clean(_ipfd_person_name($author, 'surname')) ?></strong></td>
                </tr>
                <?php if (!empty($author['isni'])): ?>
                <tr>
                    <th scope="row">ISNI</th>
                    <td class="ipfd-mono"><?= clean($author['isni']) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Name in IPOPHL Search</th>
                    <td>
                        <?= clean(_ipfd_val($author['search_name'] ?? 'Original Name')) ?>
                        <?php if (($author['search_name'] ?? '') === 'Pseudonym' && !empty($author['pseudonym'])): ?>
                            &mdash; <em><?= clean($author['pseudonym']) ?></em>
                            <?php if (!empty($author['pseudo_isni'])): ?>
                                <span class="ipfd-muted">(ISNI: <?= clean($author['pseudo_isni']) ?>)</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php if (!empty($author['nationality'])): ?>
                <tr>
                    <th scope="row">Nationality</th>
                    <td>
                        <?= clean($author['nationality']) ?>
                        <?php if (!empty($author['acr_no']) && strtoupper((string) $author['acr_no']) !== 'N/A'): ?>
                            <span class="ipfd-muted">&middot; ACR No.: <?= clean($author['acr_no']) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($author['dob'])): ?>
                <tr>
                    <th scope="row">Date of Birth</th>
                    <td class="ipfd-mono"><?= clean(ipophl_format_display_date($author['dob'])) ?></td>
                </tr>
                <?php endif; ?>
                <?php
                    $aDemo = array_filter([
                        trim((string) ($author['sex'] ?? '')),
                        trim((string) ($author['civil_status'] ?? '')),
                    ]);
                    if (!empty($aDemo)):
                ?>
                <tr>
                    <th scope="row">Sex / Civil Status</th>
                    <td><?= clean(implode(' · ', $aDemo)) ?></td>
                </tr>
                <?php endif; ?>
                <?php $aAddr = ipophl_format_address((array) ($author['address'] ?? [])); ?>
                <?php if ($aAddr !== ''): ?>
                <tr>
                    <th scope="row">Address</th>
                    <td><?= clean($aAddr) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($author['email'])): ?>
                <tr>
                    <th scope="row">Email Address</th>
                    <td class="ipfd-mono"><?= clean($author['email']) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($author['contact'])): ?>
                <tr>
                    <th scope="row">Contact Number</th>
                    <td class="ipfd-mono"><?= clean($author['contact']) ?></td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Work / Creation Information -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Work / Creation / Performance / Broadcast Information</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">Title of the Work</th>
                    <td><strong><?= clean(_ipfd_val($work['title'] ?? '')) ?></strong></td>
                </tr>
                <tr>
                    <th scope="row">Classification of the Work</th>
                    <td>
                        <?php if (!empty($work['class_code'])): ?>
                            <span class="ipfd-code-tag" style="margin-right:6px;">Class <?= clean($work['class_code']) ?></span>
                        <?php endif; ?>
                        <?= clean(_ipfd_val($work['class_label'] ?? '')) ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Date of Creation</th>
                    <td class="ipfd-mono"><?= clean(ipophl_format_display_date($work['date_of_creation'] ?? '')) ?></td>
                </tr>
                <tr>
                    <th scope="row">Place of Creation</th>
                    <td><?= clean(_ipfd_val($work['place_of_creation'] ?? '')) ?></td>
                </tr>
                <?php if (!empty($work['standard_number'])): ?>
                <tr>
                    <th scope="row">ISBN / ISSN / ISRC / ISWC / ISAN</th>
                    <td class="ipfd-mono"><?= clean($work['standard_number']) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (($work['class_code'] ?? '') === 'N' || !empty($work['prog_languages'])): ?>
                <tr>
                    <th scope="row">Programming Language(s) (Class N)</th>
                    <td class="ipfd-mono"><?= clean(_ipfd_val($work['prog_languages'] ?? '')) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Authorship Claim</th>
                    <td><?= _ipfd_pill_list((array) ($work['authorship_claims'] ?? []), (string) ($work['claim_other'] ?? '')) ?></td>
                </tr>
                <tr>
                    <th scope="row">Disclaimers</th>
                    <td>
                        <?php if (($work['has_disclaimer'] ?? 'NONE') === 'NONE'): ?>
                            <?= _ipfd_pill('NONE — All parts created by the author/s') ?>
                        <?php else: ?>
                            <?= _ipfd_pill_list((array) ($work['disclaimers'] ?? []), (string) ($work['disclaimer_other'] ?? '')) ?>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Statutory Declarations (Page 2) -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Statutory Declarations (Page 2)</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">Author / Creator Deceased?</th>
                    <td>
                        <?php if (($decl['author_deceased'] ?? 'No') === 'Yes'): ?>
                            <?= _ipfd_pill('Yes', 'warn') ?>
                            <span class="ipfd-muted" style="margin-left:6px;">Date of Death: <?= clean(ipophl_format_display_date($decl['date_of_death'] ?? '')) ?></span>
                        <?php else: ?>
                            <?= _ipfd_pill('No') ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">With Co-Author(s)?</th>
                    <td><?= ($decl['with_coauthors'] ?? 'No') === 'Yes' ? _ipfd_pill('Yes', 'ok') : _ipfd_pill('No') ?></td>
                </tr>
                <tr>
                    <th scope="row">Is the Work Published?</th>
                    <td>
                        <?php if (($decl['is_published'] ?? 'No') === 'Yes'): ?>
                            <?= _ipfd_pill('Yes — Published', 'ok') ?>
                            <div class="ipfd-subline">
                                Publisher: <strong><?= clean(_ipfd_val($decl['publisher_name'] ?? '')) ?></strong>
                                <?php if (!empty($decl['publisher_isni'])): ?> (ISNI: <?= clean($decl['publisher_isni']) ?>)<?php endif; ?>
                                &middot; First Published: <?= clean(ipophl_format_display_date($decl['first_pub_date'] ?? '')) ?>
                                &middot; Country: <?= clean(_ipfd_val($decl['first_pub_country'] ?? '')) ?>
                            </div>
                        <?php else: ?>
                            <?= _ipfd_pill('No — Unpublished') ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Derivative Work?</th>
                    <td>
                        <?php if (($decl['is_derivative'] ?? 'No') === 'Yes'): ?>
                            <?= _ipfd_pill('Yes', 'warn') ?>
                            <div class="ipfd-subline">
                                Original Work: <strong><?= clean(_ipfd_val($decl['original_work_name'] ?? '')) ?></strong>
                                &middot; Type <?= clean((string) ($decl['derivative_code'] ?? '')) ?>: <?= clean(_ipfd_val($decl['derivative_label'] ?? '')) ?>
                            </div>
                        <?php else: ?>
                            <?= _ipfd_pill('No') ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Derived from IKSP?</th>
                    <td>
                        <?php if (($decl['is_iksp'] ?? 'No') === 'Yes'): ?>
                            <?= _ipfd_pill('Yes', 'warn') ?>
                            <div class="ipfd-subline">Source / Indigenous Community: <strong><?= clean(_ipfd_val($decl['iksp_source'] ?? '')) ?></strong></div>
                        <?php else: ?>
                            <?= _ipfd_pill('No') ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Generative AI Used?</th>
                    <td>
                        <?php if (($decl['used_generative_ai'] ?? 'No') === 'Yes'): ?>
                            <?= _ipfd_pill('Yes — AI Assisted', 'warn') ?>
                            <p class="ipfd-pre ipfd-subline"><?= clean(_ipfd_val($decl['ai_details'] ?? '')) ?></p>
                        <?php else: ?>
                            <?= _ipfd_pill('No') ?>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <?php if (_ipfd_has_any($rec)): ?>
    <!-- Optional Recordation -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Recordation Details (Assignment / Exclusive License / Mortgage)</div>
        <table class="ipfd-table">
            <tbody>
                <?php if (!empty($rec['certificate_no'])): ?>
                <tr>
                    <th scope="row">Copyright Certificate No.</th>
                    <td class="ipfd-mono"><?= clean($rec['certificate_no']) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($rec['issuance_date'])): ?>
                <tr>
                    <th scope="row">Certificate Issuance Date</th>
                    <td class="ipfd-mono"><?= clean(ipophl_format_display_date($rec['issuance_date'])) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($rec['issued_by'])): ?>
                <tr>
                    <th scope="row">Issued By</th>
                    <td>
                        <?= clean($rec['issued_by']) ?>
                        <?php if ($rec['issued_by'] === 'Others' && !empty($rec['issued_by_other'])): ?>
                            &mdash; <?= clean($rec['issued_by_other']) ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if (!empty($parties)): ?>
    <!-- Supplemental Parties (BCRR FORM 2025-2) -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Supplemental Parties &mdash; BCRR FORM 2025-2 (<?= count($parties) ?>)</div>
        <div class="table-wrap">
            <table class="ipfd-table is-multi">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Role</th>
                        <th scope="col">Name / Institution</th>
                        <th scope="col">Profile / Registration</th>
                        <th scope="col">Contact &amp; Address</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($parties as $idx => $p):
                        $pk = (string) ($p['kind'] ?? 'Individual');
                        $pDisplay = $pk === 'Institutional'
                            ? _ipfd_val($p['institution_name'] ?? '')
                            : _ipfd_person_name($p, 'surname');
                        $pAddr = ipophl_format_address((array) ($p['address'] ?? []));
                        $pMeta = [];
                        if ($pk === 'Institutional') {
                            $pMeta[] = 'Institutional';
                            if (!empty($p['business_reg'])) {
                                $br = $p['business_reg'] . (($p['business_reg'] === 'Other' && !empty($p['business_reg_other'])) ? ': ' . $p['business_reg_other'] : '');
                                $pMeta[] = $br;
                            }
                            if (!empty($p['isni'])) $pMeta[] = 'ISNI: ' . $p['isni'];
                        } else {
                            if (!empty($p['nationality'])) $pMeta[] = $p['nationality'];
                            if (!empty($p['sex'])) $pMeta[] = $p['sex'];
                            if (!empty($p['civil_status'])) $pMeta[] = $p['civil_status'];
                            if (!empty($p['dob'])) $pMeta[] = 'DOB: ' . ipophl_format_display_date($p['dob']);
                            if (($p['search_name'] ?? '') === 'Pseudonym' && !empty($p['pseudonym'])) $pMeta[] = 'Pseudonym: ' . $p['pseudonym'];
                            elseif (($p['search_name'] ?? '') === 'Anonymous') $pMeta[] = 'Anonymous';
                            if (($p['deceased'] ?? 'No') === 'Yes') $pMeta[] = 'Deceased' . (!empty($p['date_of_death']) ? ' (' . ipophl_format_display_date($p['date_of_death']) . ')' : '');
                        }
                    ?>
                    <tr>
                        <td class="ipfd-mono"><?= $idx + 1 ?></td>
                        <td><?= _ipfd_pill((string) ($p['role'] ?? 'Co-author(s)')) ?></td>
                        <td><strong><?= clean($pDisplay) ?></strong></td>
                        <td><?= clean(!empty($pMeta) ? implode(' · ', $pMeta) : '—') ?></td>
                        <td>
                            <?php if (!empty($p['email'])): ?><div class="ipfd-mono"><?= clean($p['email']) ?></div><?php endif; ?>
                            <?php if (!empty($p['contact'])): ?><div class="ipfd-mono ipfd-muted"><?= clean($p['contact']) ?></div><?php endif; ?>
                            <?php if ($pAddr !== ''): ?><div class="ipfd-muted"><?= clean($pAddr) ?></div><?php endif; ?>
                            <?php if (empty($p['email']) && empty($p['contact']) && $pAddr === ''): ?>—<?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Documents & Consents -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Documents Submitted &amp; Statutory Consents</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">Checked Documents</th>
                    <td><?= _ipfd_pill_list((array) ($docs['items'] ?? []), (string) ($docs['other'] ?? ''), 'No items checked') ?></td>
                </tr>
                <tr>
                    <th scope="row">IPOPHL IP Depot Consent</th>
                    <td><?= ($consents['ip_depot'] ?? '') === 'YES' ? _ipfd_pill('YES — Consented to IP Depot', 'ok') : _ipfd_pill('NO — Declined IP Depot') ?></td>
                </tr>
                <tr>
                    <th scope="row">RA 10173 Data Privacy</th>
                    <td><?= ($consents['data_privacy'] ?? '') === 'AGREE' ? _ipfd_pill('I/WE AGREE', 'ok') : _ipfd_pill(_ipfd_val($consents['data_privacy'] ?? ''), 'warn') ?></td>
                </tr>
            </tbody>
        </table>
    </div>

<?php elseif ($code === 'IPOPHL-UM-2015'):
    $applicant = (array) ($ipophlFormData['applicant'] ?? []);
    $makers = is_array($ipophlFormData['makers'] ?? null) ? $ipophlFormData['makers'] : [];
    $agent = (array) ($ipophlFormData['agent'] ?? []);
    $priorities = is_array($ipophlFormData['priority_claims'] ?? null) ? $ipophlFormData['priority_claims'] : [];
    $checklist = (array) ($ipophlFormData['checklist'] ?? []);
    $sheets = (array) ($checklist['sheets'] ?? []);
    $suppBox = trim((string) ($ipophlFormData['supplemental_box'] ?? ''));
    $tech = (array) ($ipophlFormData['technical_summary'] ?? []);
    $consents = (array) ($ipophlFormData['consents'] ?? []);
?>
    <div class="ipfd-banner">
        <strong><?= clean($formTitle) ?></strong>
        <span class="ipfd-code-tag">REV. 01 &middot; MARCH 2015</span>
    </div>

    <!-- Box I & II -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Box No. I &amp; Box No. II &mdash; Title &amp; Applicant</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">Box I &middot; Title of Utility Model</th>
                    <td><strong><?= clean(_ipfd_val($ipophlFormData['title'] ?? '')) ?></strong></td>
                </tr>
                <tr>
                    <th scope="row">Capacity</th>
                    <td><?= _ipfd_pill(_ipfd_val($applicant['role'] ?? ''), 'ok') ?></td>
                </tr>
                <tr>
                    <th scope="row">Applicant Name</th>
                    <td class="ipfd-mono"><strong><?= clean(_ipfd_val($applicant['name'] ?? '')) ?></strong></td>
                </tr>
                <tr>
                    <th scope="row">Address</th>
                    <td><?= clean(_ipfd_val($applicant['address'] ?? '')) ?></td>
                </tr>
                <?php if (!empty($applicant['tel'])): ?>
                <tr>
                    <th scope="row">Telephone No.</th>
                    <td class="ipfd-mono"><?= clean($applicant['tel']) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($applicant['fax'])): ?>
                <tr>
                    <th scope="row">Fax No.</th>
                    <td class="ipfd-mono"><?= clean($applicant['fax']) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">E-Mail Address</th>
                    <td class="ipfd-mono"><?= clean(_ipfd_val($applicant['email'] ?? '')) ?></td>
                </tr>
                <tr>
                    <th scope="row">Nationality / Residence</th>
                    <td><?= clean(_ipfd_val($applicant['nationality'] ?? '')) ?> <span class="ipfd-muted">&middot; Residence:</span> <?= clean(_ipfd_val($applicant['residence'] ?? '')) ?></td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Box III: Maker/s -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Box No. III &mdash; Maker/s<?= !empty($makers) ? ' (' . count($makers) . ')' : '' ?></div>
        <?php if (empty($makers)): ?>
            <table class="ipfd-table">
                <tbody>
                    <tr>
                        <th scope="row">Maker Entry</th>
                        <td><span class="ipfd-muted">Same as Applicant (Box No. II &mdash; Applicant and Maker).</span></td>
                    </tr>
                </tbody>
            </table>
        <?php else: ?>
            <div class="table-wrap">
                <table class="ipfd-table is-multi">
                    <thead>
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col">Role</th>
                            <th scope="col">Full Name</th>
                            <th scope="col">Address</th>
                            <th scope="col">Nationality / Residence</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($makers as $idx => $m): ?>
                        <tr>
                            <td class="ipfd-mono"><?= $idx + 1 ?></td>
                            <td><?= _ipfd_pill(_ipfd_val($m['role'] ?? 'Maker only')) ?></td>
                            <td class="ipfd-mono"><strong><?= clean(_ipfd_val($m['name'] ?? '')) ?></strong></td>
                            <td><?= clean(_ipfd_val($m['address'] ?? '')) ?></td>
                            <td>
                                <?php
                                    $nr = array_filter([
                                        trim((string) ($m['nationality'] ?? '')),
                                        trim((string) ($m['residence'] ?? '')),
                                    ]);
                                    echo clean(!empty($nr) ? implode(' / ', $nr) : '—');
                                ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if (_ipfd_has_any($agent)): ?>
    <!-- Box IV: Agent -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Box No. IV &mdash; Agent or Common Representative</div>
        <table class="ipfd-table">
            <tbody>
                <?php if (!empty($agent['name_address'])): ?>
                <tr>
                    <th scope="row">Name &amp; Address</th>
                    <td><p class="ipfd-pre"><?= clean($agent['name_address']) ?></p></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($agent['tel'])): ?>
                <tr>
                    <th scope="row">Telephone No.</th>
                    <td class="ipfd-mono"><?= clean($agent['tel']) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($agent['fax'])): ?>
                <tr>
                    <th scope="row">Fax No.</th>
                    <td class="ipfd-mono"><?= clean($agent['fax']) ?></td>
                </tr>
                <?php endif; ?>
                <?php if (!empty($agent['email'])): ?>
                <tr>
                    <th scope="row">E-Mail Address</th>
                    <td class="ipfd-mono"><?= clean($agent['email']) ?></td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if (!empty($priorities)): ?>
    <!-- Box V: Priority Claims -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Box No. V &mdash; Priority Claim(s) (<?= count($priorities) ?>)</div>
        <div class="table-wrap">
            <table class="ipfd-table is-multi">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Country</th>
                        <th scope="col">Filing Date</th>
                        <th scope="col">Application No.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($priorities as $idx => $pr): ?>
                    <tr>
                        <td class="ipfd-mono"><?= $idx + 1 ?></td>
                        <td><?= clean(_ipfd_val($pr['country'] ?? '')) ?></td>
                        <td class="ipfd-mono"><?= clean(ipophl_format_display_date($pr['filing_date'] ?? '')) ?></td>
                        <td class="ipfd-mono"><strong><?= clean(_ipfd_val($pr['application_no'] ?? '')) ?></strong></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Box VII: Checklist & Sheet Counts -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Box No. VII &mdash; Checklist &amp; Sheet Counts</div>
        <div class="table-wrap">
            <table class="ipfd-table is-multi">
                <thead>
                    <tr>
                        <th scope="col">Document Component</th>
                        <th scope="col" style="text-align:right;">Sheets</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td>1. Request</td><td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['request'] ?? 0) ?></td></tr>
                    <tr><td>2. Description</td><td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['description'] ?? 0) ?></td></tr>
                    <tr><td>3. Claim(s)</td><td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['claims'] ?? 0) ?></td></tr>
                    <tr><td>4. Abstract</td><td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['abstract'] ?? 0) ?></td></tr>
                    <tr><td>5. Drawing(s)</td><td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['drawings'] ?? 0) ?></td></tr>
                    <?php if (!empty($sheets['seq_paper'])): ?>
                    <tr><td>6a. Sequence Listing (Paper)</td><td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['seq_paper_sheets'] ?? 0) ?></td></tr>
                    <?php endif; ?>
                    <?php if (!empty($sheets['seq_pdf'])): ?>
                    <tr><td>6b. Sequence Listing (PDF OCR)</td><td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['seq_pdf_sheets'] ?? 0) ?></td></tr>
                    <?php endif; ?>
                    <tr class="is-total">
                        <th scope="row">Total Sheets</th>
                        <td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['total'] ?? 0) ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <table class="ipfd-table ipfd-table-split">
            <tbody>
                <?php if (!empty($checklist['abstract_figure'])): ?>
                <tr>
                    <th scope="row">Suggested Abstract Figure</th>
                    <td class="ipfd-mono">Figure <?= clean($checklist['abstract_figure']) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Accompanying Items</th>
                    <td><?= _ipfd_pill_list((array) ($checklist['items'] ?? []), (string) ($checklist['other'] ?? ''), 'No additional items checked') ?></td>
                </tr>
            </tbody>
        </table>
    </div>

    <?php if ($suppBox !== ''): ?>
    <div class="ipfd-group">
        <div class="ipfd-group-head">Sheet 3 &mdash; Supplemental Box Continuation</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">Continuation Text</th>
                    <td><p class="ipfd-pre"><?= clean($suppBox) ?></p></td>
                </tr>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if (_ipfd_has_any($tech)): ?>
    <div class="ipfd-group">
        <div class="ipfd-group-head">Technical Summary (Optional Evaluator Preview)</div>
        <table class="ipfd-table">
            <tbody>
                <?php if (!empty($tech['device_field'])): ?>
                <tr><th scope="row">Apparatus / Device Field</th><td><?= clean($tech['device_field']) ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($tech['existing_drawback'])): ?>
                <tr><th scope="row">Deficiencies of Conventional Devices</th><td><p class="ipfd-pre"><?= clean($tech['existing_drawback']) ?></p></td></tr>
                <?php endif; ?>
                <?php if (!empty($tech['construction'])): ?>
                <tr><th scope="row">Structural Construction</th><td><p class="ipfd-pre"><?= clean($tech['construction']) ?></p></td></tr>
                <?php endif; ?>
                <?php if (!empty($tech['operational_gain'])): ?>
                <tr><th scope="row">Operational Benefit / Utility</th><td><p class="ipfd-pre"><?= clean($tech['operational_gain']) ?></p></td></tr>
                <?php endif; ?>
                <?php if (!empty($tech['prototype_status'])): ?>
                <tr><th scope="row">Prototype Readiness</th><td><?= clean($tech['prototype_status']) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <div class="ipfd-group">
        <div class="ipfd-group-head">Data Privacy Consent</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">RA 10173 Data Privacy</th>
                    <td><?= ($consents['data_privacy'] ?? '') === 'AGREE' ? _ipfd_pill('I/WE AGREE', 'ok') : _ipfd_pill(_ipfd_val($consents['data_privacy'] ?? ''), 'warn') ?></td>
                </tr>
            </tbody>
        </table>
    </div>

<?php elseif ($code === 'IPOPHL-FORM-300'):
    $attrs = is_array($ipophlFormData['filing_attributes'] ?? null) ? $ipophlFormData['filing_attributes'] : [];
    $div = is_array($ipophlFormData['divisional'] ?? null) ? $ipophlFormData['divisional'] : null;
    $priorities = is_array($ipophlFormData['priority_claims'] ?? null) ? $ipophlFormData['priority_claims'] : [];
    $applicant = (array) ($ipophlFormData['applicant'] ?? []);
    $designers = is_array($ipophlFormData['designers'] ?? null) ? $ipophlFormData['designers'] : [];
    $agent = (array) ($ipophlFormData['agent'] ?? []);
    $checklist = (array) ($ipophlFormData['checklist'] ?? []);
    $sheets = (array) ($checklist['sheets'] ?? []);
    $addInfo = (array) ($ipophlFormData['additional_info'] ?? []);
    $tech = (array) ($ipophlFormData['technical_summary'] ?? []);
    $consents = (array) ($ipophlFormData['consents'] ?? []);
    $appIsDesigner = !empty($applicant['is_designer']);
?>
    <div class="ipfd-banner">
        <strong><?= clean($formTitle) ?></strong>
        <span class="ipfd-code-tag">IPOPHL FORM 300</span>
    </div>

    <!-- Filing Attributes & Title -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Filing Attributes &amp; Title</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">Title of Industrial Design</th>
                    <td><strong><?= clean(_ipfd_val($ipophlFormData['title'] ?? '')) ?></strong></td>
                </tr>
                <tr>
                    <th scope="row">Filing Attributes</th>
                    <td><?= _ipfd_pill_list($attrs, '', 'Direct') ?></td>
                </tr>
                <?php if ($div !== null): ?>
                <tr>
                    <th scope="row">Divisional Parent Application</th>
                    <td class="ipfd-mono">
                        <strong><?= clean(_ipfd_val($div['parent_no'] ?? '')) ?></strong>
                        &middot; Filed <?= clean(ipophl_format_display_date($div['parent_date'] ?? '')) ?>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if (!empty($priorities)): ?>
    <div class="ipfd-group">
        <div class="ipfd-group-head">Priority Claim/s (<?= count($priorities) ?>)</div>
        <div class="table-wrap">
            <table class="ipfd-table is-multi">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Prior Foreign Application No.</th>
                        <th scope="col">Foreign Filing Date</th>
                        <th scope="col">Country</th>
                        <th scope="col">Certified Copy</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($priorities as $idx => $pr): ?>
                    <tr>
                        <td class="ipfd-mono"><?= $idx + 1 ?></td>
                        <td class="ipfd-mono"><strong><?= clean(_ipfd_val($pr['application_no'] ?? '')) ?></strong></td>
                        <td class="ipfd-mono"><?= clean(ipophl_format_display_date($pr['filing_date'] ?? '')) ?></td>
                        <td><?= clean(_ipfd_val($pr['country'] ?? '')) ?></td>
                        <td><?= ($pr['certified_copy'] ?? 'No') === 'Yes' ? _ipfd_pill('Yes', 'ok') : _ipfd_pill('No') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Applicant Information -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Applicant Information</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">Type of Applicant</th>
                    <td><?= clean(_ipfd_val($applicant['type'] ?? '')) ?> &middot; <span class="ipfd-muted"><?= clean(_ipfd_val($applicant['entity_size'] ?? '')) ?></span></td>
                </tr>
                <?php if (!empty($applicant['org_name'])): ?>
                <tr>
                    <th scope="row">Company / School / Agency</th>
                    <td><strong><?= clean($applicant['org_name']) ?></strong><?php if (!empty($applicant['position'])): ?> <span class="ipfd-muted">(<?= clean($applicant['position']) ?>)</span><?php endif; ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Applicant Name</th>
                    <td class="ipfd-mono"><strong><?= clean(_ipfd_person_name($applicant, 'last_name')) ?></strong></td>
                </tr>
                <?php if (!empty($applicant['sex'])): ?>
                <tr>
                    <th scope="row">Sex</th>
                    <td><?= clean($applicant['sex']) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Applicant is also Designer?</th>
                    <td><?= $appIsDesigner ? _ipfd_pill('Yes', 'ok') : _ipfd_pill('No') ?></td>
                </tr>
                <tr>
                    <th scope="row">Address</th>
                    <td><?= clean(_ipfd_val(ipophl_format_address((array) ($applicant['address'] ?? [])))) ?></td>
                </tr>
                <?php if (!empty($applicant['contact'])): ?>
                <tr>
                    <th scope="row">Contact No.</th>
                    <td class="ipfd-mono"><?= clean($applicant['contact']) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Email Address</th>
                    <td class="ipfd-mono"><?= clean(_ipfd_val($applicant['email'] ?? '')) ?></td>
                </tr>
                <tr>
                    <th scope="row">Nationality</th>
                    <td><?= clean(_ipfd_val($applicant['nationality'] ?? '')) ?></td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Designer(s) Information -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Designer(s) Information<?= !empty($designers) ? ' (' . count($designers) . ')' : '' ?></div>
        <?php if (empty($designers)): ?>
            <table class="ipfd-table">
                <tbody>
                    <tr>
                        <th scope="row">Designer Entry</th>
                        <td><span class="ipfd-muted"><?= $appIsDesigner ? 'Same as Applicant (Applicant is also the Designer).' : 'None listed.' ?></span></td>
                    </tr>
                </tbody>
            </table>
        <?php else: ?>
            <?php if ($appIsDesigner): ?>
            <table class="ipfd-table">
                <tbody>
                    <tr>
                        <th scope="row">Primary Designer</th>
                        <td><span class="ipfd-muted">Applicant is also a Designer; additional co-designer(s) listed below.</span></td>
                    </tr>
                </tbody>
            </table>
            <?php endif; ?>
            <div class="table-wrap">
                <table class="ipfd-table is-multi<?= $appIsDesigner ? ' ipfd-table-split' : '' ?>">
                    <thead>
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col">Full Name</th>
                            <th scope="col">Sex</th>
                            <th scope="col">Address</th>
                            <th scope="col">Contact &amp; Email</th>
                            <th scope="col">Nationality</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($designers as $idx => $d):
                            $dAddr = ipophl_format_address((array) ($d['address'] ?? []));
                        ?>
                        <tr>
                            <td class="ipfd-mono"><?= $idx + 1 ?></td>
                            <td class="ipfd-mono"><strong><?= clean(_ipfd_person_name($d, 'last_name')) ?></strong></td>
                            <td><?= clean(_ipfd_val($d['sex'] ?? '')) ?></td>
                            <td><?= clean(_ipfd_val($dAddr)) ?></td>
                            <td>
                                <?php if (!empty($d['email'])): ?><div class="ipfd-mono"><?= clean($d['email']) ?></div><?php endif; ?>
                                <?php if (!empty($d['contact'])): ?><div class="ipfd-mono ipfd-muted"><?= clean($d['contact']) ?></div><?php endif; ?>
                                <?php if (empty($d['email']) && empty($d['contact'])): ?>—<?php endif; ?>
                            </td>
                            <td><?= clean(_ipfd_val($d['nationality'] ?? '')) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if (_ipfd_has_any($agent)): ?>
    <!-- Resident Agent -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Resident Agent / Authorized Representative</div>
        <table class="ipfd-table">
            <tbody>
                <?php if (!empty($agent['agent_no'])): ?>
                <tr><th scope="row">Agent Number</th><td class="ipfd-mono"><?= clean($agent['agent_no']) ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($agent['company'])): ?>
                <tr><th scope="row">Company / Law Firm</th><td><?= clean($agent['company']) ?><?php if (!empty($agent['position'])): ?> <span class="ipfd-muted">(<?= clean($agent['position']) ?>)</span><?php endif; ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($agent['last_name']) || !empty($agent['first_name'])): ?>
                <tr><th scope="row">Full Name</th><td class="ipfd-mono"><?= clean(_ipfd_person_name($agent, 'last_name')) ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($agent['sex'])): ?>
                <tr><th scope="row">Sex</th><td><?= clean($agent['sex']) ?></td></tr>
                <?php endif; ?>
                <?php $agAddr = ipophl_format_address((array) ($agent['address'] ?? [])); ?>
                <?php if ($agAddr !== ''): ?>
                <tr><th scope="row">Address</th><td><?= clean($agAddr) ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($agent['contact'])): ?>
                <tr><th scope="row">Contact No.</th><td class="ipfd-mono"><?= clean($agent['contact']) ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($agent['email'])): ?>
                <tr><th scope="row">Email Address</th><td class="ipfd-mono"><?= clean($agent['email']) ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($agent['nationality'])): ?>
                <tr><th scope="row">Nationality</th><td><?= clean($agent['nationality']) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Page 2 Checklist & Delivery -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Checklist &amp; Certificate Delivery (Page 2)</div>
        <div class="table-wrap">
            <table class="ipfd-table is-multi">
                <thead>
                    <tr>
                        <th scope="col">Document Component</th>
                        <th scope="col" style="text-align:right;">Sheets</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td>1. Request</td><td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['request'] ?? 0) ?></td></tr>
                    <tr><td>2. Description</td><td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['description'] ?? 0) ?></td></tr>
                    <tr><td>3. Claims</td><td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['claims'] ?? 0) ?></td></tr>
                    <tr><td>4. Drawing/s</td><td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['drawings'] ?? 0) ?></td></tr>
                    <tr class="is-total">
                        <th scope="row">TOTAL Sheets</th>
                        <td class="ipfd-mono" style="text-align:right;"><?= (int) ($sheets['total'] ?? 0) ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <table class="ipfd-table ipfd-table-split">
            <tbody>
                <?php if (!empty($checklist['abstract_figure'])): ?>
                <tr>
                    <th scope="row">Suggested Abstract Figure</th>
                    <td class="ipfd-mono">Figure <?= clean($checklist['abstract_figure']) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row">Total Design Embodiments</th>
                    <td class="ipfd-mono"><?= (int) ($checklist['embodiments'] ?? 1) ?></td>
                </tr>
                <tr>
                    <th scope="row">Certificate Delivery Method</th>
                    <td><?= clean(_ipfd_val($checklist['delivery_method'] ?? 'Pickup at IPOPHL')) ?></td>
                </tr>
                <tr>
                    <th scope="row">Accompanying Items</th>
                    <td><?= _ipfd_pill_list((array) ($checklist['items'] ?? []), (string) ($checklist['other'] ?? ''), 'No additional items checked') ?></td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Mandatory RA 10055 Additional Info -->
    <div class="ipfd-group">
        <div class="ipfd-group-head">Additional Information &mdash; Mandatory (RA 10055)</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">Traditional Knowledge (RA 10055)</th>
                    <td>
                        <?php if (($addInfo['traditional_knowledge'] ?? 'No') === 'Yes'): ?>
                            <?= _ipfd_pill('Yes', 'warn') ?>
                            <p class="ipfd-pre ipfd-subline"><?= clean(_ipfd_val($addInfo['tk_details'] ?? '')) ?></p>
                        <?php else: ?>
                            <?= _ipfd_pill('No') ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">IKSP (RA 10055 / NCIP JAO)</th>
                    <td>
                        <?php if (($addInfo['iksp'] ?? 'No') === 'Yes'): ?>
                            <?= _ipfd_pill('Yes', 'warn') ?>
                            <p class="ipfd-pre ipfd-subline"><?= clean(_ipfd_val($addInfo['iksp_details'] ?? '')) ?></p>
                        <?php else: ?>
                            <?= _ipfd_pill('No') ?>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <?php if (_ipfd_has_any($tech)): ?>
    <div class="ipfd-group">
        <div class="ipfd-group-head">Design Summary (Optional Evaluator Preview)</div>
        <table class="ipfd-table">
            <tbody>
                <?php if (!empty($tech['article_name'])): ?>
                <tr><th scope="row">Article of Manufacture</th><td><?= clean($tech['article_name']) ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($tech['locarno_class'])): ?>
                <tr><th scope="row">Locarno Classification</th><td><?= clean($tech['locarno_class']) ?></td></tr>
                <?php endif; ?>
                <?php if (!empty($tech['visual_features'])): ?>
                <tr><th scope="row">Visual / Ornamental Features</th><td><p class="ipfd-pre"><?= clean($tech['visual_features']) ?></p></td></tr>
                <?php endif; ?>
                <?php if (!empty($tech['novelty_stmt'])): ?>
                <tr><th scope="row">Statement of Novelty</th><td><p class="ipfd-pre"><?= clean($tech['novelty_stmt']) ?></p></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <div class="ipfd-group">
        <div class="ipfd-group-head">Data Privacy Consent</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">RA 10173 Data Privacy</th>
                    <td><?= ($consents['data_privacy'] ?? '') === 'AGREE' ? _ipfd_pill('I/WE AGREE', 'ok') : _ipfd_pill(_ipfd_val($consents['data_privacy'] ?? ''), 'warn') ?></td>
                </tr>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php if ($suppNotes !== ''): ?>
    <div class="ipfd-group">
        <div class="ipfd-group-head">Supplemental Technical Notes</div>
        <table class="ipfd-table">
            <tbody>
                <tr>
                    <th scope="row">Additional Notes</th>
                    <td><p class="ipfd-pre"><?= clean($suppNotes) ?></p></td>
                </tr>
            </tbody>
        </table>
    </div>
<?php endif; ?>
</div>

