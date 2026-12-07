/**
 * assets/js/ipophl_wizard.js
 * -----------------------------------------------------------------
 * Progressive-disclosure controller for official IPOPHL forms inside
 * #submitAppModal (v6.0):
 *   - Copyright         : BCRR FORM 2025-1 + BCRR FORM 2025-2
 *   - Utility Model     : Rev. 01, March 2015 (Boxes I–VII + Supplemental)
 *   - Industrial Design : IPOPHL Form 300 (Pages 1–2)
 * Zero external dependencies. Loaded strictly on Applicant views.
 * -----------------------------------------------------------------
 */
(function () {
    'use strict';

    const overlay = document.getElementById('submitAppModal');
    const form = document.getElementById('wizApplicationForm');
    if (!overlay || !form) return;

    const OFFICIAL_CATS = ['Copyright', 'Utility Model', 'Industrial Design'];
    let uidCounter = 1;

    const byId = (id) => document.getElementById(id);
    const radioVal = (name) => {
        const el = form.querySelector('input[type="radio"][name="' + CSS.escape(name) + '"]:checked');
        return el ? el.value : '';
    };
    const checkedVals = (name) => Array.from(
        form.querySelectorAll('input[type="checkbox"][name="' + CSS.escape(name) + '"]:checked')
    ).map((el) => el.value);
    const setHidden = (idOrEl, hide) => {
        const el = typeof idOrEl === 'string' ? byId(idOrEl) : idOrEl;
        if (el) el.hidden = Boolean(hide);
    };
    const isValidEmail = (s) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(s || '').trim());
    const isValidDate = (s) => /^\d{4}-\d{2}-\d{2}$/.test(String(s || '').trim());

    // Parse Copyright class catalog embedded on the panel
    let crClassMap = {};
    const crPanel = overlay.querySelector('[data-wiz-panel="Copyright"]');
    if (crPanel && crPanel.dataset.ipfClasses) {
        try { crClassMap = JSON.parse(crPanel.dataset.ipfClasses); } catch (_) {}
    }

    // ---- Title Mirroring (Step 1 -> Step 2 read-only header) ----
    function syncTitleMirror() {
        const tIn = byId('wiz_title');
        const txt = (tIn && tIn.value.trim()) ? tIn.value.trim() : '—';
        overlay.querySelectorAll('[data-ipf-mirror-title]').forEach((el) => {
            el.textContent = txt;
        });
    }

    // ---- Repeatable Card Builder ----
    function cloneTemplate(tplId, containerEl, labelPrefix, valuesObj) {
        const tpl = byId(tplId);
        if (!tpl || !containerEl) return null;
        const idx = uidCounter++;
        const num = containerEl.children.length + 1;
        const html = tpl.innerHTML
            .replace(/__I__/g, String(idx))
            .replace(/__N__/g, String(num));
        const wrap = document.createElement('div');
        wrap.innerHTML = html.trim();
        const node = wrap.firstElementChild;
        if (!node) return null;

        if (valuesObj && typeof valuesObj === 'object') {
            Object.keys(valuesObj).forEach((name) => {
                const inp = node.querySelector('[name="' + CSS.escape(name) + '"]');
                if (inp) inp.value = valuesObj[name];
            });
        }

        // Toggle Individual / Institutional inside BCRR 2025-2 card
        const kindSel = node.querySelector('[data-party-kind]');
        if (kindSel) {
            const syncKind = () => {
                const isInst = kindSel.value === 'Institutional';
                setHidden(node.querySelector('[data-party-ind]'), isInst);
                setHidden(node.querySelector('[data-party-inst]'), !isInst);
            };
            kindSel.addEventListener('change', syncKind);
            syncKind();
        }

        node.querySelector('[data-ipf-remove-card]')?.addEventListener('click', () => {
            node.remove();
            renumberCards(containerEl, labelPrefix);
            updateEmptyHints();
            form.dispatchEvent(new Event('change', { bubbles: true }));
        });

        containerEl.appendChild(node);
        renumberCards(containerEl, labelPrefix);
        updateEmptyHints();
        return node;
    }

    function renumberCards(containerEl, prefix) {
        if (!containerEl || !prefix) return;
        Array.from(containerEl.children).forEach((child, i) => {
            const lbl = child.querySelector('.ipf-repeat-idx');
            if (lbl) lbl.textContent = prefix + ' #' + (i + 1);
        });
    }

    function updateEmptyHints() {
        const umList = byId('umMakersList');
        setHidden('umMakersEmptyHint', umList && umList.children.length > 0);
        const idList = byId('idDesignersList');
        setHidden('idDesignersEmptyHint', idList && idList.children.length > 0);
    }

    // ---- Copyright Conditional UI ----
    function syncCopyrightUI() {
        const subType = byId('cr_submission_type')?.value || '';
        setHidden('crSubDetailWrap', subType === 'Electronic filing (email submission)');
        const subDet = byId('cr_submission_detail');
        if (subType === 'Through ITSO' && subDet && !subDet.value.trim()) {
            subDet.value = 'ZPPSU ITSO';
        }

        setHidden('crBulkCountWrap', radioVal('cr_app_volume') !== 'Bulk Filing');
        setHidden('crAppTypeOtherWrap', (byId('cr_applicant_type')?.value || '') !== 'Other');
        setHidden('crHardCopyQtyWrap', radioVal('cr_hard_copy') !== 'Yes');

        const ownerKind = radioVal('cr_owner_kind') || 'Individual';
        const isInst = ownerKind === 'Institutional';
        setHidden('crOwnerIndWrap', isInst);
        setHidden('crOwnerInstWrap', !isInst);
        setHidden('crOwnerIsAuthorRow', isInst);

        const ownerIsAuthor = radioVal('cr_owner_is_author') || 'Yes';
        setHidden('crAuthorCard', !isInst && ownerIsAuthor === 'Yes');

        setHidden('crOwnerPseudoWrap', (byId('cr_owner_search_name')?.value || '') !== 'Pseudonym');
        setHidden('crOwnerBizOtherWrap', (byId('cr_owner_biz_reg')?.value || '') !== 'Other');
        setHidden('crAuthPseudoWrap', (byId('cr_auth_search_name')?.value || '') !== 'Pseudonym');

        // Class A-R smart hint + acceptable claims highlight + Class N prog language
        const clsCode = (byId('cr_class_code')?.value || '').toUpperCase();
        const meta = crClassMap[clsCode] || null;
        setHidden('crClassHint', !meta);
        setHidden('crProgLangWrap', clsCode !== 'N');
        const step3Hint = byId('crStep3DepositHint');
        if (meta) {
            const t = byId('crClassHintTitle');
            const n = byId('crClassHintNote');
            const c = byId('crClassHintClaims');
            const d = byId('crClassHintDeposit');
            if (t) t.textContent = meta.label || ('Class ' + clsCode);
            if (n) n.textContent = meta.note || '';
            if (c) c.textContent = Array.isArray(meta.acceptable_claims) ? meta.acceptable_claims.join(' · ') : '';
            if (d) d.textContent = meta.deposit_format || '';
            if (step3Hint) step3Hint.textContent = 'Class ' + clsCode + ' deposit rule: ' + (meta.deposit_format || '');
        } else if (step3Hint) {
            step3Hint.textContent = 'Tick every supporting document included in your PDF upload(s).';
        }
        const acceptable = (meta && Array.isArray(meta.acceptable_claims)) ? meta.acceptable_claims : [];
        const claimsGrid = byId('crClaimsGrid');
        if (claimsGrid) {
            claimsGrid.querySelectorAll('[data-claim-label]').forEach((lbl) => {
                const val = lbl.getAttribute('data-claim-label') || '';
                lbl.classList.toggle('is-recommended', acceptable.indexOf(val) !== -1);
            });
        }

        setHidden('crDisclaimerItemsWrap', radioVal('cr_has_disclaimer') !== 'YES');
        setHidden('crDeceasedWrap', radioVal('cr_is_deceased') !== 'Yes');

        const withCo = radioVal('cr_with_coauthors') === 'Yes';
        setHidden('crPartiesWrap', !withCo);
        const pList = byId('crPartiesList');
        if (withCo && pList && pList.children.length === 0) {
            cloneTemplate('crPartyTpl', pList, 'Additional Party');
        }

        setHidden('crPubWrap', radioVal('cr_is_published') !== 'Yes');
        setHidden('crDerivWrap', radioVal('cr_is_derivative') !== 'Yes');
        setHidden('crIkspWrap', radioVal('cr_is_iksp') !== 'Yes');
        setHidden('crAiWrap', radioVal('cr_used_ai') !== 'Yes');
        setHidden('crRecOtherWrap', (byId('cr_rec_issued_by')?.value || '') !== 'Others');
    }

    // ---- Utility Model Conditional UI & Sheet Counter ----
    function syncUmUI() {
        const appOnly = radioVal('um_app_role') === 'Applicant only';
        const badge = byId('umMakersReqBadge');
        if (badge) {
            badge.textContent = appOnly ? 'Mandatory' : 'Optional if sole';
            badge.classList.toggle('is-req-pill', appOnly);
        }
        const mList = byId('umMakersList');
        if (appOnly && mList && mList.children.length === 0) {
            cloneTemplate('umMakerTpl', mList, 'Maker');
        }

        const seqPaperChk = byId('um_seq_paper_chk');
        const seqPaperIn = byId('um_sheets_seq_paper');
        if (seqPaperChk && seqPaperIn) {
            seqPaperIn.disabled = !seqPaperChk.checked;
            if (!seqPaperChk.checked) seqPaperIn.value = '0';
        }
        const seqPdfChk = byId('um_seq_pdf_chk');
        const seqPdfIn = byId('um_sheets_seq_pdf');
        if (seqPdfChk && seqPdfIn) {
            seqPdfIn.disabled = !seqPdfChk.checked;
            if (!seqPdfChk.checked) seqPdfIn.value = '0';
        }
        updateSheetTotals();
    }

    // ---- Industrial Design Conditional UI ----
    function syncIdUI() {
        const attrs = checkedVals('id_filing_attrs[]');
        const isDiv = attrs.indexOf('Divisional') !== -1;
        const hasPrio = attrs.indexOf('w/ Claim of Priority') !== -1;
        setHidden('idDivisionalWrap', !isDiv);
        setHidden('idPrioWrap', !hasPrio);
        const pList = byId('idPrioList');
        if (hasPrio && pList && pList.children.length === 0) {
            cloneTemplate('idPrioTpl', pList, '');
        }

        const appType = byId('id_app_type')?.value || 'Individual';
        setHidden('idOrgWrap', appType === 'Individual');

        const isDes = Boolean(byId('id_app_is_designer')?.checked);
        const badge = byId('idDesReqBadge');
        if (badge) {
            badge.textContent = isDes ? 'Optional co-designers' : 'Mandatory';
            badge.classList.toggle('is-req-pill', !isDes);
        }
        const dList = byId('idDesignersList');
        if (!isDes && dList && dList.children.length === 0) {
            cloneTemplate('idDesignerTpl', dList, 'Designer');
        }

        setHidden('idTkWrap', radioVal('id_has_tk') !== 'Yes');
        setHidden('idIkspWrap', radioVal('id_has_iksp') !== 'Yes');
        updateSheetTotals();
    }

    function updateSheetTotals() {
        ['um', 'id'].forEach((grp) => {
            let sum = 0;
            form.querySelectorAll('input[data-sheet-group="' + grp + '"]').forEach((inp) => {
                if (!inp.disabled) {
                    const n = parseInt(inp.value, 10);
                    if (!isNaN(n) && n > 0) sum += n;
                }
            });
            const out = byId(grp === 'um' ? 'umSheetTotal' : 'idSheetTotal');
            if (out) out.textContent = String(sum);
        });
    }

    // ---- Quick-fill ZPPSU Institutional Owner & Copy Owner Address (Copyright) ----
    byId('crFillZppsuOwnerBtn')?.addEventListener('click', () => {
        const setV = (id, v) => { const el = byId(id); if (el) el.value = v; };
        setV('cr_owner_inst_name', 'Zamboanga Peninsula Polytechnic State University');
        setV('cr_owner_biz_reg', 'Not applicable');
        setV('cr_owner_street', 'R.T. Lim Boulevard, Baliwasan');
        setV('cr_owner_city', 'Zamboanga City');
        setV('cr_owner_province', 'Zamboanga del Sur');
        setV('cr_owner_region', 'Region IX');
        setV('cr_owner_country', 'Philippines');
        setV('cr_owner_zip', '7000');
        setV('cr_owner_email', 'ipo@zppsu.edu.ph');
        syncCopyrightUI();
        updateSectionCompletion();
        form.dispatchEvent(new Event('change', { bubbles: true }));
    });

    const copyOwnerAddrBtn = byId('crCopyOwnerAddrBtn');
    copyOwnerAddrBtn?.addEventListener('click', () => {
        const map = [
            ['cr_owner_street', 'cr_auth_street'],
            ['cr_owner_city', 'cr_auth_city'],
            ['cr_owner_province', 'cr_auth_province'],
            ['cr_owner_region', 'cr_auth_region'],
            ['cr_owner_country', 'cr_auth_country'],
            ['cr_owner_zip', 'cr_auth_zip'],
        ];
        map.forEach(([srcId, dstId]) => {
            const src = byId(srcId);
            const dst = byId(dstId);
            if (src && dst) dst.value = src.value;
        });
        const orig = copyOwnerAddrBtn.textContent;
        copyOwnerAddrBtn.textContent = 'Address copied ✓';
        setTimeout(() => { copyOwnerAddrBtn.textContent = orig; }, 1600);
        form.dispatchEvent(new Event('change', { bubbles: true }));
    });

    // ---- Add-Row Buttons ----
    byId('crAddPartyBtn')?.addEventListener('click', () => {
        const node = cloneTemplate('crPartyTpl', byId('crPartiesList'), 'Additional Party');
        node?.querySelector('input, select')?.focus();
    });
    byId('umAddMakerBtn')?.addEventListener('click', () => {
        const node = cloneTemplate('umMakerTpl', byId('umMakersList'), 'Maker');
        node?.querySelector('input, select')?.focus();
    });
    byId('umAddPrioBtn')?.addEventListener('click', () => {
        const node = cloneTemplate('umPrioTpl', byId('umPrioList'), '');
        node?.querySelector('input')?.focus();
    });
    byId('idAddDesignerBtn')?.addEventListener('click', () => {
        const node = cloneTemplate('idDesignerTpl', byId('idDesignersList'), 'Designer');
        node?.querySelector('input')?.focus();
    });
    byId('idAddPrioBtn')?.addEventListener('click', () => {
        const node = cloneTemplate('idPrioTpl', byId('idPrioList'), '');
        node?.querySelector('input')?.focus();
    });

    // ---- Sticky Step 2 Section Jump Rail (#wizSecNav) + Live Completion Status ----
    let activeNavPairs = [];
    let navStatusEl = null;
    let navRafPending = false;
    let currentCatName = '';
    let userTouchedCopyDoc = false;
    const wizBodyEl = byId('wizBody');

    function clearErrKey(key, controlEl) {
        const err = overlay.querySelector('[data-err-for="' + CSS.escape(key) + '"]');
        if (err) err.textContent = '';
        if (controlEl) controlEl.classList.remove('is-invalid');
    }

    function clearGroupErrorsForInput(el) {
        if (!el) return;
        const n = el.name || '';
        if (el.id) clearErrKey(el.id, el);
        if (n === 'cr_claims[]' || n === 'cr_claim_other') clearErrKey('cr_claims');
        if (n === 'cr_disclaimers[]' || n === 'cr_disclaimer_other' || n === 'cr_has_disclaimer') clearErrKey('cr_disclaimers');
        if (n === 'cr_ip_depot_consent') clearErrKey('cr_ip_depot_consent');
        if (n === 'ipophl_privacy_consent') clearErrKey('ipophl_privacy_consent');
        if (n.startsWith('cr_p_') || n === 'cr_with_coauthors') clearErrKey('cr_parties');
        if (n.startsWith('um_maker_') || n === 'um_app_role') clearErrKey('um_makers');
        if (n.startsWith('id_des_') || n === 'id_app_is_designer') clearErrKey('id_designers');
        if (n.startsWith('id_prio_') || n === 'id_filing_attrs[]') clearErrKey('id_priorities');
    }

    function countSectionMissing(cardEl) {
        let missing = 0;
        if (!cardEl || cardEl.hidden) return 0;
        // Count every visible required-star field group in this card that is empty
        cardEl.querySelectorAll('.wiz-field-group').forEach((grp) => {
            if (grp.hidden || grp.closest('[hidden]')) return;
            const reqStar = grp.querySelector('.required-mark:not([hidden])');
            if (!reqStar) return;
            const ctrl = grp.querySelector('input:not([type="hidden"]):not(.ipf-sr-input), select, textarea');
            if (!ctrl) return;
            const v = (ctrl.value || '').trim();
            if (v === '' || (ctrl.type === 'email' && !isValidEmail(v))) missing++;
        });
        // Check special group requirements per section
        if (cardEl.querySelector('input[name="cr_claims[]"]')) {
            if (checkedVals('cr_claims[]').length === 0 && !(byId('cr_claim_other')?.value.trim())) missing++;
        }
        if (cardEl.querySelector('#umMakersList') && radioVal('um_app_role') === 'Applicant only') {
            const hasMaker = Array.from(form.querySelectorAll('#umMakersList input[name="um_maker_name[]"]')).some((i) => i.value.trim() !== '');
            if (!hasMaker) missing++;
        }
        if (cardEl.querySelector('#idDesignersList') && !byId('id_app_is_designer')?.checked) {
            const hasDes = Array.from(form.querySelectorAll('#idDesignersList input[name="id_des_last[]"]')).some((i) => i.value.trim() !== '');
            if (!hasDes) missing++;
        }
        return missing;
    }

    function updateSectionCompletion() {
        if (!activeNavPairs.length) return;
        let totalMissing = 0;
        activeNavPairs.forEach((pair) => {
            if (pair.card.hidden) {
                pair.btn.classList.remove('is-done');
                return;
            }
            const m = countSectionMissing(pair.card);
            totalMissing += m;
            pair.btn.classList.toggle('is-done', m === 0);
        });
        if (navStatusEl) {
            if (totalMissing === 0) {
                navStatusEl.textContent = 'All required ready';
                navStatusEl.classList.add('is-ready');
            } else {
                navStatusEl.textContent = totalMissing + (totalMissing === 1 ? ' required left' : ' required left');
                navStatusEl.classList.remove('is-ready');
            }
        }
    }

    function shortSectionLabel(cardEl) {
        const titleEl = cardEl.querySelector('.ipf-card-title');
        if (!titleEl) return 'Section';
        // Read direct text nodes only so optional badges are excluded
        let txt = '';
        titleEl.childNodes.forEach((n) => {
            if (n.nodeType === 3) txt += n.textContent;
        });
        txt = txt.replace(/\s+/g, ' ').trim();
        txt = txt.replace(/^Box\s+No\.\s+[IVX]+\s*[—–-]\s*/i, '');
        txt = txt.replace(/\s*\([^)]*\)\s*$/g, '').trim();
        if (txt.length > 26) {
            const cut = txt.slice(0, 26).replace(/\s+\S*$/, '');
            txt = (cut || txt.slice(0, 24)) + '…';
        }
        return txt || 'Section';
    }

    function syncSectionNavVisibility() {
        activeNavPairs.forEach((pair) => {
            pair.btn.hidden = Boolean(pair.card.hidden);
        });
        updateActiveSectionPill();
        updateSectionCompletion();
    }

    function updateActiveSectionPill() {
        if (!wizBodyEl || activeNavPairs.length === 0) return;
        const bodyRect = wizBodyEl.getBoundingClientRect();
        const threshold = bodyRect.top + 110;
        let currentPair = null;
        for (let i = 0; i < activeNavPairs.length; i++) {
            const pair = activeNavPairs[i];
            if (pair.card.hidden) continue;
            if (!currentPair) currentPair = pair;
            const top = pair.card.getBoundingClientRect().top;
            if (top <= threshold) currentPair = pair;
        }
        activeNavPairs.forEach((pair) => {
            const isCurr = pair === currentPair;
            pair.btn.classList.toggle('is-current', isCurr);
            if (isCurr) pair.btn.setAttribute('aria-current', 'location');
            else pair.btn.removeAttribute('aria-current');
        });
    }

    function rebuildSectionNav(catName) {
        currentCatName = catName || '';
        const nav = byId('wizSecNav');
        if (!nav) return;
        nav.innerHTML = '';
        activeNavPairs = [];
        navStatusEl = null;
        if (OFFICIAL_CATS.indexOf(catName) === -1) {
            nav.hidden = true;
            return;
        }
        const panel = overlay.querySelector('[data-wiz-panel="' + CSS.escape(catName) + '"]');
        if (!panel) {
            nav.hidden = true;
            return;
        }
        const cards = Array.from(panel.children).filter((el) => el.classList && el.classList.contains('ipf-card'));
        if (cards.length < 2) {
            nav.hidden = true;
            return;
        }
        const reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        cards.forEach((card, i) => {
            const numTxt = (card.querySelector('.ipf-card-num')?.textContent || String(i + 1)).trim();
            const lblTxt = shortSectionLabel(card);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'wiz-sec-pill';
            btn.hidden = Boolean(card.hidden);

            const numSpan = document.createElement('span');
            numSpan.className = 'wiz-sec-pill-num';
            numSpan.textContent = numTxt;

            const txtSpan = document.createElement('span');
            txtSpan.textContent = lblTxt;

            const dotSpan = document.createElement('span');
            dotSpan.className = 'wiz-sec-done-dot';
            dotSpan.setAttribute('aria-hidden', 'true');

            btn.appendChild(numSpan);
            btn.appendChild(txtSpan);
            btn.appendChild(dotSpan);
            btn.addEventListener('click', () => {
                if (card.hidden) return;
                card.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'start' });
                activeNavPairs.forEach((p) => {
                    const hit = p.card === card;
                    p.btn.classList.toggle('is-current', hit);
                    if (hit) p.btn.setAttribute('aria-current', 'location');
                    else p.btn.removeAttribute('aria-current');
                });
            });
            nav.appendChild(btn);
            activeNavPairs.push({ card, btn });
        });

        navStatusEl = document.createElement('span');
        navStatusEl.className = 'wiz-sec-status';
        navStatusEl.setAttribute('aria-live', 'polite');
        nav.appendChild(navStatusEl);

        nav.hidden = false;
        updateActiveSectionPill();
        updateSectionCompletion();
    }

    if (wizBodyEl) {
        wizBodyEl.addEventListener('scroll', () => {
            if (navRafPending || activeNavPairs.length === 0) return;
            navRafPending = true;
            requestAnimationFrame(() => {
                navRafPending = false;
                updateActiveSectionPill();
            });
        }, { passive: true });
    }

    // ---- Live Listeners (Smart Auto-Rows + Instant Error Clearing + Completion Sync) ----
    byId('wiz_title')?.addEventListener('input', syncTitleMirror);
    form.addEventListener('change', (e) => {
        const el = e.target;
        const n = el?.name || '';
        if (n === 'cr_docs[]' && el.value === 'Copy of the Work') {
            userTouchedCopyDoc = true;
        }
        clearGroupErrorsForInput(el);
        if (n.startsWith('cr_')) {
            syncCopyrightUI();
            if (n === 'cr_with_coauthors' && radioVal('cr_with_coauthors') === 'Yes') {
                const list = byId('crPartiesList');
                if (list && list.children.length === 0) {
                    const node = cloneTemplate('crPartyTpl', list, 'Additional Party');
                    node?.querySelector('input, select')?.focus();
                }
            }
            syncSectionNavVisibility();
        } else if (n.startsWith('um_')) {
            syncUmUI();
            if (n === 'um_app_role' && radioVal('um_app_role') === 'Applicant only') {
                const list = byId('umMakersList');
                if (list && list.children.length === 0) {
                    const node = cloneTemplate('umMakerTpl', list, 'Maker');
                    node?.querySelector('input[name="um_maker_name[]"]')?.focus();
                }
            }
            syncSectionNavVisibility();
        } else if (n.startsWith('id_')) {
            syncIdUI();
            if (n === 'id_app_is_designer' && !el.checked) {
                const list = byId('idDesignersList');
                if (list && list.children.length === 0) {
                    const node = cloneTemplate('idDesignerTpl', list, 'Designer');
                    node?.querySelector('input[name="id_des_last[]"]')?.focus();
                }
            }
            if (n === 'id_filing_attrs[]' && el.value === 'w/ Claim of Priority' && el.checked) {
                const list = byId('idPrioList');
                if (list && list.children.length === 0) {
                    const node = cloneTemplate('idPrioTpl', list, '');
                    node?.querySelector('input')?.focus();
                }
            }
            syncSectionNavVisibility();
        }
    });
    form.addEventListener('input', (e) => {
        const el = e.target;
        if (el && el.hasAttribute('data-sheet-group')) {
            updateSheetTotals();
        }
        clearGroupErrorsForInput(el);
        if (activeNavPairs.length) updateSectionCompletion();
    });

    function onFilesChanged(fileCount) {
        if (currentCatName !== 'Copyright' || userTouchedCopyDoc || fileCount <= 0) return;
        const copyChk = form.querySelector('input[type="checkbox"][name="cr_docs[]"][value="Copy of the Work"]');
        if (copyChk && !copyChk.checked) {
            copyChk.checked = true;
        }
    }

    // ---- Public Hook API for main.js ----
    function syncCategory(catName) {
        const isOfficial = OFFICIAL_CATS.indexOf(catName) !== -1;
        setHidden('wizGenericChecklistBox', isOfficial);
        setHidden('ipfDepotConsentBox', catName !== 'Copyright');
        setHidden('ipfPrivacyConsentBox', !isOfficial);
        syncTitleMirror();
        if (catName === 'Copyright') syncCopyrightUI();
        if (catName === 'Utility Model') syncUmUI();
        if (catName === 'Industrial Design') syncIdUI();
        updateEmptyHints();
        updateSheetTotals();
        rebuildSectionNav(catName);
    }

    function validateStep(stepNum, catName, markErr) {
        if (OFFICIAL_CATS.indexOf(catName) === -1) return false; // let default main.js handle

        if (stepNum === 2) {
            if (catName === 'Copyright') {
                if (radioVal('cr_app_volume') === 'Bulk Filing') {
                    const bc = parseInt(byId('cr_bulk_count')?.value || '0', 10);
                    if (isNaN(bc) || bc < 10) markErr('cr_bulk_count', 'Bulk Filing requires at least 10 works.', byId('cr_bulk_count'));
                }
                if ((byId('cr_applicant_type')?.value || '') === 'Other' && !byId('cr_applicant_type_other')?.value.trim()) {
                    markErr('cr_applicant_type_other', 'Please specify the "Other" Type of Applicant.', byId('cr_applicant_type_other'));
                }
                if (radioVal('cr_hard_copy') === 'Yes') {
                    const q = parseInt(byId('cr_hard_copy_qty')?.value || '0', 10);
                    if (isNaN(q) || q < 1) markErr('cr_hard_copy_qty', 'Enter a valid hard copy quantity (min. 1).', byId('cr_hard_copy_qty'));
                }

                const ownerKind = radioVal('cr_owner_kind') || 'Individual';
                if (ownerKind === 'Individual') {
                    if (!byId('cr_owner_first')?.value.trim()) markErr('cr_owner_first', 'Copyright Owner First Name is required.', byId('cr_owner_first'));
                    if (!byId('cr_owner_surname')?.value.trim()) markErr('cr_owner_surname', 'Copyright Owner Surname is required.', byId('cr_owner_surname'));
                    if (!byId('cr_owner_nationality')?.value.trim()) markErr('cr_owner_nationality', 'Copyright Owner Nationality is required.', byId('cr_owner_nationality'));
                    if ((byId('cr_owner_search_name')?.value || '') === 'Pseudonym' && !byId('cr_owner_pseudonym')?.value.trim()) {
                        markErr('cr_owner_pseudonym', 'Please enter the pseudonym for IPOPHL search.', byId('cr_owner_pseudonym'));
                    }
                } else {
                    if (!byId('cr_owner_inst_name')?.value.trim()) markErr('cr_owner_inst_name', 'Institution / School / Company Name is required.', byId('cr_owner_inst_name'));
                    if ((byId('cr_owner_biz_reg')?.value || '') === 'Other' && !byId('cr_owner_biz_reg_other')?.value.trim()) {
                        markErr('cr_owner_biz_reg_other', 'Please specify the business registration.', byId('cr_owner_biz_reg_other'));
                    }
                }
                if (!byId('cr_owner_city')?.value.trim()) markErr('cr_owner_city', 'Owner Municipality / City is required.', byId('cr_owner_city'));
                if (!byId('cr_owner_country')?.value.trim()) markErr('cr_owner_country', 'Owner Country is required.', byId('cr_owner_country'));
                if (!isValidEmail(byId('cr_owner_email')?.value)) markErr('cr_owner_email', 'Enter a valid Copyright Owner Email Address.', byId('cr_owner_email'));

                if (ownerKind === 'Institutional' || radioVal('cr_owner_is_author') === 'No') {
                    if (!byId('cr_auth_first')?.value.trim()) markErr('cr_auth_first', 'Author First Name is required.', byId('cr_auth_first'));
                    if (!byId('cr_auth_surname')?.value.trim()) markErr('cr_auth_surname', 'Author Surname is required.', byId('cr_auth_surname'));
                }

                const cls = (byId('cr_class_code')?.value || '').toUpperCase();
                if (!cls || !crClassMap[cls]) markErr('cr_class_code', 'Select an official Classification of the Work (Classes A–R).', byId('cr_class_code'));
                if (!isValidDate(byId('cr_creation_date')?.value)) markErr('cr_creation_date', 'Enter a valid Date of Creation.', byId('cr_creation_date'));
                if (!byId('cr_place_creation')?.value.trim()) markErr('cr_place_creation', 'Place of Creation (City & Country) is required.', byId('cr_place_creation'));
                if (cls === 'N' && !byId('cr_prog_langs')?.value.trim()) {
                    markErr('cr_prog_langs', 'Class N (Computer Programs): Enter programming language(s) used.', byId('cr_prog_langs'));
                }

                if (checkedVals('cr_claims[]').length === 0 && !byId('cr_claim_other')?.value.trim()) {
                    markErr('cr_claims', 'Select at least one Authorship Claim (or specify other).', byId('cr_claim_0'));
                }
                if (radioVal('cr_has_disclaimer') === 'YES' && checkedVals('cr_disclaimers[]').length === 0 && !byId('cr_disclaimer_other')?.value.trim()) {
                    markErr('cr_disclaimers', 'Select or specify at least one disclaimed element.', byId('cr_disc_item_0'));
                }
                if (radioVal('cr_is_deceased') === 'Yes' && !isValidDate(byId('cr_date_of_death')?.value)) {
                    markErr('cr_date_of_death', 'Enter the Date of Death for a deceased author.', byId('cr_date_of_death'));
                }
                if (radioVal('cr_is_published') === 'Yes') {
                    if (!byId('cr_publisher_name')?.value.trim()) markErr('cr_publisher_name', 'Publisher Name is required for a published work.', byId('cr_publisher_name'));
                    if (!isValidDate(byId('cr_pub_date')?.value)) markErr('cr_pub_date', 'Enter the Date of First Publication.', byId('cr_pub_date'));
                    if (!byId('cr_pub_country')?.value.trim()) markErr('cr_pub_country', 'Country of First Publication is required.', byId('cr_pub_country'));
                }
                if (radioVal('cr_is_derivative') === 'Yes') {
                    if (!byId('cr_orig_work_name')?.value.trim()) markErr('cr_orig_work_name', 'Name of original work is required for derivative works.', byId('cr_orig_work_name'));
                    if (!byId('cr_derivative_type')?.value) markErr('cr_derivative_type', 'Select the Type of Derivative Work (A–F).', byId('cr_derivative_type'));
                }
                if (radioVal('cr_is_iksp') === 'Yes' && !byId('cr_iksp_source')?.value.trim()) {
                    markErr('cr_iksp_source', 'Indicate the IKSP source or Indigenous community.', byId('cr_iksp_source'));
                }
                if (radioVal('cr_used_ai') === 'Yes' && !byId('cr_ai_details')?.value.trim()) {
                    markErr('cr_ai_details', 'Describe the generative AI program(s) and extent of use.', byId('cr_ai_details'));
                }
            } else if (catName === 'Utility Model') {
                if (!byId('um_app_name')?.value.trim()) markErr('um_app_name', 'Box II: Applicant Name is required.', byId('um_app_name'));
                if (!byId('um_app_address')?.value.trim()) markErr('um_app_address', 'Box II: Applicant Address is required.', byId('um_app_address'));
                if (!isValidEmail(byId('um_app_email')?.value)) markErr('um_app_email', 'Box II: Valid E-Mail Address is required.', byId('um_app_email'));
                if (!byId('um_app_nationality')?.value.trim()) markErr('um_app_nationality', 'Box II: Country of Nationality is required.', byId('um_app_nationality'));
                if (!byId('um_app_residence')?.value.trim()) markErr('um_app_residence', 'Box II: Country of Residence is required.', byId('um_app_residence'));
                if (radioVal('um_app_role') === 'Applicant only') {
                    const names = Array.from(form.querySelectorAll('#umMakersList input[name="um_maker_name[]"]')).filter((i) => i.value.trim() !== '');
                    if (names.length === 0) markErr('um_makers', 'Box III: Add at least one Maker when Box II is "Applicant only".', byId('umAddMakerBtn'));
                }
                const agEm = byId('um_agent_email')?.value.trim() || '';
                if (agEm && !isValidEmail(agEm)) markErr('um_agent_email', 'Box IV: Invalid Agent E-Mail Address.', byId('um_agent_email'));
            } else if (catName === 'Industrial Design') {
                const attrs = checkedVals('id_filing_attrs[]');
                if (attrs.indexOf('Divisional') !== -1) {
                    if (!byId('id_div_parent_no')?.value.trim()) markErr('id_div_parent_no', 'Parent Application No. is required for Divisional filings.', byId('id_div_parent_no'));
                    if (!isValidDate(byId('id_div_parent_date')?.value)) markErr('id_div_parent_date', 'Parent Application Filing Date is required.', byId('id_div_parent_date'));
                }
                if (attrs.indexOf('w/ Claim of Priority') !== -1) {
                    const pNos = Array.from(form.querySelectorAll('#idPrioList input[name="id_prio_no[]"]')).filter((i) => i.value.trim() !== '');
                    if (pNos.length === 0) markErr('id_priorities', 'Add at least one Priority Claim entry.', byId('idAddPrioBtn'));
                }
                if ((byId('id_app_type')?.value || '') !== 'Individual' && !byId('id_org_name')?.value.trim()) {
                    markErr('id_org_name', 'Company / School / Agency Name is required.', byId('id_org_name'));
                }
                if (!byId('id_app_last')?.value.trim()) markErr('id_app_last', 'Applicant Last Name is required.', byId('id_app_last'));
                if (!byId('id_app_first')?.value.trim()) markErr('id_app_first', 'Applicant First Name is required.', byId('id_app_first'));
                if (!byId('id_app_city')?.value.trim()) markErr('id_app_city', 'Applicant Town / City is required.', byId('id_app_city'));
                if (!byId('id_app_country')?.value.trim()) markErr('id_app_country', 'Applicant Country of Residence is required.', byId('id_app_country'));
                if (!isValidEmail(byId('id_app_email')?.value)) markErr('id_app_email', 'Valid Applicant Email Address is required.', byId('id_app_email'));
                if (!byId('id_app_nationality')?.value.trim()) markErr('id_app_nationality', 'Applicant Nationality is required.', byId('id_app_nationality'));
                if (!byId('id_app_is_designer')?.checked) {
                    const dLasts = Array.from(form.querySelectorAll('#idDesignersList input[name="id_des_last[]"]')).filter((i) => i.value.trim() !== '');
                    if (dLasts.length === 0) markErr('id_designers', 'Provide at least one Designer or check "Applicant is also the Designer".', byId('idAddDesignerBtn'));
                }
                if (radioVal('id_has_tk') === 'Yes' && !byId('id_tk_details')?.value.trim()) {
                    markErr('id_tk_details', 'Specify the nature and source of Traditional Knowledge (RA 10055).', byId('id_tk_details'));
                }
                if (radioVal('id_has_iksp') === 'Yes' && !byId('id_iksp_details')?.value.trim()) {
                    markErr('id_iksp_details', 'Specify the nature and source of IKSP (RA 10055).', byId('id_iksp_details'));
                }
            }
            return true;
        }

        if (stepNum === 4) {
            if (catName === 'Copyright' && !radioVal('cr_ip_depot_consent')) {
                markErr('cr_ip_depot_consent', 'Select YES or NO for the IPOPHL IP Depot consent.', byId('cr_depot_yes'));
            }
            if (radioVal('ipophl_privacy_consent') !== 'AGREE') {
                markErr('ipophl_privacy_consent', 'You must select "I/WE AGREE" on the R.A. 10173 Data Privacy Statement to submit.', byId('ipf_priv_agree'));
            }
            return false; // still run standard attestation checkbox check
        }
        return false;
    }

    function populateReview(catName, dlEl, appendRow) {
        if (OFFICIAL_CATS.indexOf(catName) === -1 || !dlEl) return false;
        if (catName === 'Copyright') {
            const cls = (byId('cr_class_code')?.value || '').toUpperCase();
            const meta = crClassMap[cls];
            appendRow(dlEl, 'Official Form', 'BCRR FORM 2025-1 (Copyright Registry Enrollment)', false);
            appendRow(dlEl, 'Filing Type', (radioVal('cr_app_volume') || 'Single') + ' · ' + (radioVal('cr_app_domicile') || 'Local') + ' · ' + (byId('cr_submission_type')?.value || ''), false);
            appendRow(dlEl, 'Asset Size', radioVal('cr_asset_size') === 'Big' ? 'Big (> ₱100M)' : 'Small (≤ ₱100M)', false);
            const ok = radioVal('cr_owner_kind') || 'Individual';
            const ownerStr = ok === 'Institutional'
                ? (byId('cr_owner_inst_name')?.value.trim() || '—')
                : ((byId('cr_owner_surname')?.value.trim() || '') + ', ' + (byId('cr_owner_first')?.value.trim() || '')).replace(/^,\s*$/, '—');
            appendRow(dlEl, 'Copyright Owner (' + ok + ')', ownerStr + ' (' + (byId('cr_owner_email')?.value.trim() || '—') + ')', false);
            appendRow(dlEl, 'Work Classification', meta ? meta.label : 'Not selected', !meta);
            appendRow(dlEl, 'Date & Place of Creation', (byId('cr_creation_date')?.value || '—') + ' · ' + (byId('cr_place_creation')?.value.trim() || '—'), false);
            if (cls === 'N') appendRow(dlEl, 'Programming Language(s)', byId('cr_prog_langs')?.value.trim() || '—', false);
            const claims = checkedVals('cr_claims[]');
            if (byId('cr_claim_other')?.value.trim()) claims.push('Other: ' + byId('cr_claim_other').value.trim());
            appendRow(dlEl, 'Authorship Claim', claims.length ? claims.join(', ') : 'None selected', !claims.length);
            appendRow(dlEl, 'Published / Derivative', (radioVal('cr_is_published') === 'Yes' ? 'Published (' + (byId('cr_publisher_name')?.value.trim() || '') + ')' : 'Unpublished') + ' · Derivative: ' + (radioVal('cr_is_derivative') || 'No'), false);
            appendRow(dlEl, 'IKSP / Generative AI', 'IKSP: ' + (radioVal('cr_is_iksp') || 'No') + ' · GenAI: ' + (radioVal('cr_used_ai') || 'No'), false);
            const pCount = byId('crPartiesList')?.children.length || 0;
            if (pCount > 0) appendRow(dlEl, 'BCRR 2025-2 Parties', pCount + ' additional party entry(ies)', false);
            const docs = checkedVals('cr_docs[]');
            if (docs.length) appendRow(dlEl, 'Checked Documents', docs.join(', '), false);
        } else if (catName === 'Utility Model') {
            appendRow(dlEl, 'Official Form', 'Utility Model Registration Request (Rev. 01, March 2015)', false);
            appendRow(dlEl, 'Box II — Applicant', (byId('um_app_name')?.value.trim() || '—') + ' (' + (radioVal('um_app_role') || '') + ')', false);
            appendRow(dlEl, 'Nationality / Residence', (byId('um_app_nationality')?.value.trim() || '—') + ' / ' + (byId('um_app_residence')?.value.trim() || '—'), false);
            const mCnt = byId('umMakersList')?.children.length || 0;
            appendRow(dlEl, 'Box III — Makers', mCnt ? (mCnt + ' maker entry(ies)') : 'Same as Applicant', false);
            const pCnt = byId('umPrioList')?.children.length || 0;
            if (pCnt) appendRow(dlEl, 'Box V — Priority Claims', pCnt + ' claim(s)', false);
            appendRow(dlEl, 'Box VII — Total Sheets', (byId('umSheetTotal')?.textContent || '0') + ' sheet(s)', false);
            if (byId('wiz_um_device_field')?.value.trim()) appendRow(dlEl, 'Apparatus Field', byId('wiz_um_device_field').value.trim(), false);
        } else if (catName === 'Industrial Design') {
            appendRow(dlEl, 'Official Form', 'IPOPHL Form 300 — Industrial Design Request', false);
            appendRow(dlEl, 'Filing Attributes', checkedVals('id_filing_attrs[]').join(', ') || 'Direct', false);
            appendRow(dlEl, 'Applicant', (byId('id_app_last')?.value.trim() || '') + ', ' + (byId('id_app_first')?.value.trim() || '') + ' (' + (byId('id_app_type')?.value || '') + ')', false);
            const dCnt = byId('idDesignersList')?.children.length || 0;
            appendRow(dlEl, 'Designer(s)', (byId('id_app_is_designer')?.checked ? 'Applicant is also Designer' : 'Separate Designer') + (dCnt ? ' (+' + dCnt + ' listed)' : ''), false);
            appendRow(dlEl, 'Total Sheets & Embodiments', (byId('idSheetTotal')?.textContent || '0') + ' sheet(s) · ' + (byId('id_embodiments')?.value || '1') + ' embodiment(s)', false);
            appendRow(dlEl, 'Certificate Delivery', radioVal('id_delivery_method') || 'Pickup at IPOPHL', false);
            appendRow(dlEl, 'RA 10055 (TK / IKSP)', 'Traditional Knowledge: ' + (radioVal('id_has_tk') || 'No') + ' · IKSP: ' + (radioVal('id_has_iksp') || 'No'), false);
        }
        return true;
    }

    // ---- Draft Serialization for Radios, Checkboxes & Repeatable Cards ----
    function readCards(containerId) {
        const box = byId(containerId);
        if (!box) return [];
        return Array.from(box.children).map((card) => {
            const obj = {};
            card.querySelectorAll('input[name], select[name], textarea[name]').forEach((el) => {
                obj[el.name] = el.value;
            });
            return obj;
        });
    }

    function serializeExtra() {
        const radios = {};
        form.querySelectorAll('input[type="radio"][name]:checked').forEach((r) => {
            radios[r.name] = r.value;
        });
        const checks = {};
        form.querySelectorAll('input[type="checkbox"][name]').forEach((c) => {
            if (c.name.endsWith('[]')) {
                if (!checks[c.name]) checks[c.name] = [];
                if (c.checked) checks[c.name].push(c.value);
            } else {
                checks[c.name] = c.checked;
            }
        });
        return {
            radios,
            checks,
            crParties: readCards('crPartiesList'),
            umMakers: readCards('umMakersList'),
            umPrios: readCards('umPrioList'),
            idDesigners: readCards('idDesignersList'),
            idPrios: readCards('idPrioList'),
        };
    }

    function restoreExtra(extra) {
        if (!extra || typeof extra !== 'object') return;
        if (extra.radios) {
            Object.keys(extra.radios).forEach((name) => {
                const match = form.querySelector('input[type="radio"][name="' + CSS.escape(name) + '"][value="' + CSS.escape(extra.radios[name]) + '"]');
                if (match) match.checked = true;
            });
        }
        if (extra.checks) {
            Object.keys(extra.checks).forEach((name) => {
                const val = extra.checks[name];
                if (Array.isArray(val)) {
                    form.querySelectorAll('input[type="checkbox"][name="' + CSS.escape(name) + '"]').forEach((c) => {
                        c.checked = val.indexOf(c.value) !== -1;
                    });
                } else {
                    const c = form.querySelector('input[type="checkbox"][name="' + CSS.escape(name) + '"]');
                    if (c) c.checked = Boolean(val);
                }
            });
        }
        const restoreList = (cid, tplId, prefix, arr) => {
            const box = byId(cid);
            if (!box || !Array.isArray(arr)) return;
            box.innerHTML = '';
            arr.forEach((item) => cloneTemplate(tplId, box, prefix, item));
        };
        restoreList('crPartiesList', 'crPartyTpl', 'Additional Party', extra.crParties);
        restoreList('umMakersList', 'umMakerTpl', 'Maker', extra.umMakers);
        restoreList('umPrioList', 'umPrioTpl', '', extra.umPrios);
        restoreList('idDesignersList', 'idDesignerTpl', 'Designer', extra.idDesigners);
        restoreList('idPrioList', 'idPrioTpl', '', extra.idPrios);
        syncCopyrightUI();
        syncUmUI();
        syncIdUI();
        syncTitleMirror();
        syncSectionNavVisibility();
    }

    function reset() {
        userTouchedCopyDoc = false;
        ['crPartiesList', 'umMakersList', 'umPrioList', 'idDesignersList', 'idPrioList'].forEach((cid) => {
            const el = byId(cid);
            if (el) el.innerHTML = '';
        });
        syncCopyrightUI();
        syncUmUI();
        syncIdUI();
        syncTitleMirror();
        updateEmptyHints();
        updateSheetTotals();
        rebuildSectionNav('');
    }

    window.IPOPHLWizard = {
        OFFICIAL_CATS,
        syncCategory,
        validateStep,
        populateReview,
        serializeExtra,
        restoreExtra,
        reset,
        onFilesChanged,
    };

    // Initial pass
    syncTitleMirror();
    syncCopyrightUI();
    syncUmUI();
    syncIdUI();
    const initCat = byId('wiz_type_id')?.selectedOptions?.[0]?.getAttribute('data-name') || '';
    if (initCat) syncCategory(initCat);
})();
