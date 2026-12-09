/**
 * assets/js/quick_tour.js
 * -----------------------------------------------------------------
 * ZPPSU-IPO v7.3 — Borderless Floating Conversational Quick Tour
 *
 * Features:
 *   - First-time account auto-start only (replay via Topbar Account Menu)
 *   - Borderless floating conversational intro & completion guided by
 *     Edgar Coronel with sequential pop-up animation & typing dots
 *   - Original ZPPSU botanical-emerald / GitHub-slate floating chat
 *     bubbles (distinct visual language, no modal card wrapper)
 *   - 4-pane blurred high-contrast backdrop + smooth target focus zoom
 *   - Live 4-step "Applying a Request" walkthrough inside Applicant's
 *     real #submitAppModal filing sheet
 *   - Automatic sidebar drawer handling, capture-phase scroll sync,
 *     keyboard navigation, and account-scoped DB persistence
 * -----------------------------------------------------------------
 */
(function () {
    'use strict';

    var cfg = window.ZPPSU_QUICK_TOUR || null;
    if (!cfg || !cfg.userId) return;

    var guideConfig = Object.assign({
        guideName: cfg.guideName || 'Edgar Coronel',
        guideRole: cfg.guideRole || 'ZPPSU-IPO',
        guideAvatarUrl: cfg.guideAvatarUrl || ''
    }, window.ZPPSU_QUICK_TOUR_CONFIG || {});

    var storageKey = 'zppsu_qt_seen_u' + String(cfg.userId);
    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var state = {
        active: false,
        phase: 'idle', // 'intro' | 'steps' | 'complete'
        steps: [],
        index: 0,
        drawerOpenedByTour: false,
        sidebarExpandedByTour: null,
        modalOpenedByTour: false,
        activeTargetEl: null,
        activeNavClass: false,
        cam: {
            stageEl: null,
            ox: 0,
            oy: 0,
            tx: 0,
            ty: 0,
            scale: 1
        },
        camCleanupTimer: null,
        glide: {
            raf: null,
            hasBox: false,
            isTweening: false,
            top: 0,
            left: 0,
            right: 0,
            bottom: 0,
            radius: 14,
            fx: 0,
            fy: 0
        },
        camResetRaf: null,
        stepToken: 0,
        seqTimers: [],
        hideTimers: [],
        rafId: null,
        root: null,
        veilEl: null,
        panes: null,
        spotlightEl: null,
        floatEl: null,
        copyEl: null,
        prevBtn: null,
        skipBtn: null,
        nextBtn: null
    };

    function formatFirstName(raw) {
        var clean = String(raw || '').trim();
        if (!clean) return '';
        var firstWord = clean.split(/\s+/)[0];
        return firstWord.charAt(0).toUpperCase() + firstWord.slice(1).toLowerCase();
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function clearSeqTimers() {
        while (state.seqTimers.length) {
            clearTimeout(state.seqTimers.pop());
        }
    }

    function clearHideTimers() {
        while (state.hideTimers.length) {
            clearTimeout(state.hideTimers.pop());
        }
    }

    function addHideTimer(fn, ms) {
        var id = setTimeout(fn, ms);
        state.hideTimers.push(id);
        return id;
    }

    function addSeqTimer(fn, ms) {
        var id = setTimeout(fn, ms);
        state.seqTimers.push(id);
        return id;
    }

    function applyGuideIdentity(container) {
        if (!container) return;
        container.querySelectorAll('[data-tour-guide-avatar]').forEach(function (slot) {
            slot.innerHTML = '';
            if (guideConfig.guideAvatarUrl) {
                var img = document.createElement('img');
                img.src = guideConfig.guideAvatarUrl;
                img.alt = guideConfig.guideName || 'Guide';
                slot.appendChild(img);
            }
        });

        container.querySelectorAll('[data-tour-guide-name]').forEach(function (slot) {
            slot.textContent = guideConfig.guideName || '';
        });

        container.querySelectorAll('[data-tour-guide-role]').forEach(function (slot) {
            slot.textContent = guideConfig.guideRole ? ('· ' + guideConfig.guideRole) : '';
        });
    }

    function persistTourState(action) {
        try {
            if (action === 'complete' || action === 'skip') {
                localStorage.setItem(storageKey, '1');
            } else if (action === 'reset') {
                localStorage.removeItem(storageKey);
            }
        } catch (e) { /* storage unavailable */ }

        if (!cfg.endpoint || !cfg.csrf) return;
        var fd = new FormData();
        fd.append('csrf_token', cfg.csrf);
        fd.append('action', action);

        fetch(cfg.endpoint, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).catch(function () { /* silent fallback */ });
    }

    function isElementRenderable(el) {
        if (!el) return false;
        var style = window.getComputedStyle(el);
        return style.display !== 'none' && style.visibility !== 'hidden' && style.opacity !== '0';
    }

    function isSidebarHiddenOffCanvas() {
        var sidebar = document.getElementById('sidebar') || document.querySelector('.sidebar');
        if (!sidebar) return false;
        var appShell = document.getElementById('appShell') || document.querySelector('.app-shell');
        if (appShell && appShell.classList.contains('sidebar-drawer-mode')) {
            return !appShell.classList.contains('drawer-open');
        }
        // Admin responsive slide-over drawer at <= 960px
        if (window.matchMedia && window.matchMedia('(max-width: 960px)').matches) {
            return !sidebar.classList.contains('open') && !(appShell && appShell.classList.contains('drawer-open'));
        }
        return sidebar.getBoundingClientRect().right <= 20;
    }

    function ensureSidebarState(needsSidebar) {
        return new Promise(function (resolve) {
            var sidebar = document.getElementById('sidebar') || document.querySelector('.sidebar');
            var appShell = document.getElementById('appShell') || document.querySelector('.app-shell');
            var toggleBtn = document.getElementById('sidebarToggle') || document.querySelector('.sidebar-toggle');
            if (!sidebar) {
                resolve();
                return;
            }

            if (needsSidebar) {
                // Temporarily expand collapsed/compact desktop sidebar so nav labels are readable
                var hadCompact = document.body.classList.contains('sidebar-compact');
                var hadCollapsed = document.body.classList.contains('sidebar-collapsed');
                if ((hadCompact || hadCollapsed) && !state.sidebarExpandedByTour) {
                    state.sidebarExpandedByTour = { compact: hadCompact, collapsed: hadCollapsed };
                    document.body.classList.remove('sidebar-compact', 'sidebar-collapsed');
                }

                var hidden = isSidebarHiddenOffCanvas();
                if (hidden) {
                    var openDrawerNow = function () {
                        state.drawerOpenedByTour = true;
                        if (typeof window.openAppSidebarDrawer === 'function') {
                            window.openAppSidebarDrawer();
                        } else {
                            sidebar.classList.add('open');
                            sidebar.removeAttribute('inert');
                            sidebar.setAttribute('aria-hidden', 'false');
                            if (appShell) appShell.classList.add('drawer-open');
                            if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'true');
                        }
                        setTimeout(resolve, reducedMotion ? 20 : 280);
                    };

                    // Smoothly ease camera & scroll back to (0,0) before locking body overflow so fixed sidebar opens cleanly with zero jump
                    if ((window.scrollY || window.pageYOffset || 0) > 4) {
                        resetScreenZoom(false, reducedMotion ? 0 : 220, true);
                        setTimeout(openDrawerNow, reducedMotion ? 0 : 230);
                    } else {
                        resetScreenZoom(false, reducedMotion ? 0 : 240, false);
                        openDrawerNow();
                    }
                    return;
                }
                if (hadCompact || hadCollapsed) {
                    setTimeout(resolve, reducedMotion ? 20 : 220);
                    return;
                }
                resolve();
                return;
            }

            var closedSomething = false;
            if (state.drawerOpenedByTour) {
                state.drawerOpenedByTour = false;
                closedSomething = true;
                if (typeof window.closeAppSidebarDrawer === 'function') {
                    window.closeAppSidebarDrawer(false);
                } else {
                    sidebar.classList.remove('open');
                    if (appShell) appShell.classList.remove('drawer-open');
                    if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'false');
                }
            }
            if (state.sidebarExpandedByTour) {
                if (state.sidebarExpandedByTour.compact) document.body.classList.add('sidebar-compact');
                if (state.sidebarExpandedByTour.collapsed) document.body.classList.add('sidebar-collapsed');
                state.sidebarExpandedByTour = null;
                closedSomething = true;
            }
            if (closedSomething) {
                setTimeout(resolve, reducedMotion ? 20 : 240);
                return;
            }
            resolve();
        });
    }

    function ensureRequestModalState(needsModal) {
        return new Promise(function (resolve) {
            var modal = document.getElementById('submitAppModal');
            if (!modal) {
                resolve();
                return;
            }
            var isOpen = modal.classList.contains('open');
            if (needsModal && !isOpen) {
                // Smoothly unzoom #appShell in parallel as the modal opens (zero abrupt background snap)
                resetScreenZoom(false, reducedMotion ? 0 : 260, false);
                state.modalOpenedByTour = true;
                if (typeof window.openSubmitApplicationModal === 'function') {
                    window.openSubmitApplicationModal(null);
                } else {
                    var trig = document.querySelector('[data-open-submit-modal]');
                    if (trig) trig.click();
                }
                setTimeout(resolve, reducedMotion ? 25 : 280);
                return;
            }
            if (!needsModal && state.modalOpenedByTour) {
                resetScreenZoom(false, reducedMotion ? 0 : 220, false);
                state.modalOpenedByTour = false;
                if (typeof window.closeSubmitApplicationModal === 'function') {
                    window.closeSubmitApplicationModal();
                } else {
                    var closeBtn = document.getElementById('wizCloseBtn');
                    if (closeBtn) closeBtn.click();
                }
                setTimeout(resolve, reducedMotion ? 20 : 220);
                return;
            }
            resolve();
        });
    }

    function getRoleSteps() {
        var role = String(cfg.role || '').toLowerCase();
        var candidates = [];

        if (role.indexOf('admin') !== -1 || role.indexOf('staff') !== -1) {
            candidates = [
                {
                    selector: '.dash-hero, .sub-header-bar',
                    kicker: 'Registry Home',
                    text: 'This is your Registry Home. Monitor campus IP filings, verification queues, and executive approvals right from here.',
                    pad: 10,
                    radius: 14,
                    zoomSize: 'lg'
                },
                {
                    selector: '.kpi-grid',
                    kicker: 'Live Counters',
                    text: 'Click any status counter to immediately filter the registry below — from pending PDF verification to filings awaiting final sign-off.',
                    pad: 10,
                    radius: 14,
                    zoomSize: 'lg'
                },
                {
                    selector: '.sidebar-nav a[href*="applications.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    kicker: 'Core Workflow',
                    text: 'Applications is your main workflow hub for verifying submitted PDFs, assigning Technical Evaluators, and granting official approvals.',
                    pad: 6,
                    radius: 12,
                    zoomSize: 'sm'
                },
                {
                    selector: '.sidebar-nav a[href*="approved_applications.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    kicker: 'Official Registry',
                    text: 'Approved Registry lists all certified university IP records in one searchable directory for lookup and reporting.',
                    pad: 6,
                    radius: 12,
                    zoomSize: 'sm'
                },
                {
                    selector: '.sidebar-nav a[href*="reports.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    kicker: 'Insights',
                    text: 'Analytics & Reports gives you live filing charts, top contributing colleges, and printable or CSV summaries.',
                    pad: 6,
                    radius: 12,
                    zoomSize: 'sm'
                },
                {
                    selector: '.sidebar-nav a[href*="users.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    kicker: 'Administration',
                    text: 'User Management lets you provision staff or evaluator accounts, verify new applicants, and manage access safely.',
                    pad: 6,
                    radius: 12,
                    zoomSize: 'sm'
                },
                {
                    selector: '#notifBellBtn',
                    inTopbar: true,
                    kicker: 'Alerts & Replay',
                    text: 'Check notifications here for new filings and evaluator recommendations — and replay this tour anytime from your account menu.',
                    pad: 8,
                    radius: 999,
                    zoomSize: 'sm'
                }
            ];
        } else if (role.indexOf('evaluator') !== -1) {
            candidates = [
                {
                    selector: '.dash-hero, .sub-header-bar',
                    kicker: 'Evaluator Home',
                    text: 'This is your Examination Home. Track assigned IP disclosures and jump straight to your full docket or reports.',
                    pad: 10,
                    radius: 14,
                    zoomSize: 'lg'
                },
                {
                    selector: '.kpi-grid',
                    kicker: 'Workload Summary',
                    text: 'These counters show dossiers awaiting review, recommended approvals, returned revisions, and rejections — click any card to filter.',
                    pad: 10,
                    radius: 14,
                    zoomSize: 'lg'
                },
                {
                    selector: '.dash-toolbar',
                    kicker: 'Quick Lookup',
                    text: 'Filter your examination queue by status, IP category, sort order, or keyword to find any dossier in seconds.',
                    pad: 10,
                    radius: 12,
                    zoomSize: 'lg'
                },
                {
                    selector: '.sidebar-nav a[href*="evaluations.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    kicker: 'Examination',
                    text: 'Evaluations opens your full assigned docket where you inspect disclosures, preview attached PDFs, and submit technical recommendations.',
                    pad: 6,
                    radius: 12,
                    zoomSize: 'sm'
                },
                {
                    selector: '.sidebar-nav a[href*="reports.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    kicker: 'Insights',
                    text: 'Analytics & Reports summarizes your reviewed filings by IP category and provides exportable summaries.',
                    pad: 6,
                    radius: 12,
                    zoomSize: 'sm'
                },
                {
                    selector: '#notifBellBtn',
                    inTopbar: true,
                    kicker: 'Alerts & Replay',
                    text: 'Watch the bell for newly assigned dossiers and resubmissions — and replay this tour anytime from your account menu.',
                    pad: 8,
                    radius: 999,
                    zoomSize: 'sm'
                }
            ];
        } else {
            // Applicant — includes live 4-step "Applying a Request" walkthrough inside #submitAppModal
            candidates = [
                {
                    selector: '.sub-header-bar',
                    kicker: 'Applicant Home',
                    text: 'This is your Applicant Portal Home. Switch between your Applications list and Analytics, or start a new IP filing request here.',
                    pad: 10,
                    radius: 14,
                    zoomSize: 'lg'
                },
                {
                    selector: '.kpi-grid',
                    kicker: 'Request Status',
                    text: 'Track total submissions, requests in processing, approved records, and returned revisions at a glance — click any card to filter.',
                    pad: 10,
                    radius: 14,
                    zoomSize: 'lg'
                },
                {
                    selector: '[data-open-submit-modal]',
                    kicker: 'Applying a Request',
                    text: 'Click Submit Application whenever you want to file a new IP request. Click Next now and I will show you how applying works.',
                    pad: 8,
                    radius: 12,
                    zoomSize: 'sm'
                },
                {
                    selector: '#wizStepper',
                    inRequestModal: true,
                    kicker: 'Applying a Request · 1/4',
                    text: 'Applying for a request follows 4 guided steps: pick Category & Title, fill out the Official Filing Form, upload PDF Files, then Review & Submit.',
                    pad: 8,
                    radius: 12,
                    zoomSize: 'lg'
                },
                {
                    selector: '#wizCategoryField',
                    inRequestModal: true,
                    kicker: 'Applying a Request · 2/4',
                    text: 'Select Copyright, Utility Model, Industrial Design, Patent, Trademark, or Others here — Step 2 automatically loads the matching official IPOPHL form.',
                    pad: 10,
                    radius: 12,
                    zoomSize: 'lg'
                },
                {
                    selector: '#wiz_title',
                    inRequestModal: true,
                    kicker: 'Applying a Request · 3/4',
                    text: 'Enter the formal title of your work or invention here, and use Add Co-Author right below if your request has co-inventors or co-authors.',
                    pad: 8,
                    radius: 10,
                    zoomSize: 'sm'
                },
                {
                    selector: '#submitAppModal .wiz-footer',
                    inRequestModal: true,
                    kicker: 'Applying a Request · 4/4',
                    text: 'Click Continue to complete the official disclosure form, attach your supporting PDF documents, and submit. Your progress saves automatically as a draft.',
                    pad: 6,
                    radius: 12,
                    zoomSize: 'lg'
                },
                {
                    selector: '.sidebar-nav a[href*="my_applications.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    kicker: 'My Applications',
                    text: 'My Applications keeps your full filing history, evaluator feedback, revision resubmissions, and printable approval certificates.',
                    pad: 6,
                    radius: 12,
                    zoomSize: 'sm'
                },
                {
                    selector: '#notifBellBtn',
                    inTopbar: true,
                    kicker: 'Alerts & Replay',
                    text: 'Notifications alert you as soon as your request is reviewed or approved. Replay this tour anytime from Quick Tour in your account menu.',
                    pad: 8,
                    radius: 999,
                    zoomSize: 'sm'
                }
            ];
        }

        return candidates.filter(function (step) {
            if (step.inRequestModal) {
                return !!document.getElementById('submitAppModal');
            }
            var el = document.querySelector(step.selector);
            if (!el) return false;
            if (step.inSidebar) return true;
            return isElementRenderable(el);
        });
    }

    function closeAllDropdowns() {
        if (typeof window.closeAllTopbarMenus === 'function') {
            window.closeAllTopbarMenus();
        }
        var userMenu = document.getElementById('userMenuDropdown');
        if (userMenu) {
            userMenu.style.display = 'none';
            userMenu.style.transform = '';
            userMenu.classList.remove('open');
        }
        var userToggle = document.getElementById('userMenuToggle');
        if (userToggle) {
            userToggle.setAttribute('aria-expanded', 'false');
        }
        var notifMenu = document.getElementById('notifDropdown');
        if (notifMenu) {
            notifMenu.style.display = 'none';
            notifMenu.style.transform = '';
            notifMenu.classList.remove('open');
        }
        var notifBtn = document.getElementById('notifBellBtn');
        if (notifBtn) {
            notifBtn.setAttribute('aria-expanded', 'false');
        }
        document.querySelectorAll('.pub-nav-item.is-open').forEach(function (item) {
            item.classList.remove('is-open');
            var t = item.querySelector('.pub-nav-trigger');
            if (t) t.setAttribute('aria-expanded', 'false');
        });
    }

    function ensureRootDom() {
        if (state.root) return state.root;

        var root = document.createElement('div');
        root.className = 'qt-root';
        root.id = 'quickTourRoot';
        root.setAttribute('aria-live', 'polite');
        root.hidden = true;
        root.innerHTML = [
            '<div class="qt-veil" id="qtVeil" role="dialog" aria-modal="true" aria-label="Quick Tour Introduction" hidden></div>',
            '<div class="qt-blur-pane" id="qtPaneTop" aria-hidden="true" hidden></div>',
            '<div class="qt-blur-pane" id="qtPaneRight" aria-hidden="true" hidden></div>',
            '<div class="qt-blur-pane" id="qtPaneBottom" aria-hidden="true" hidden></div>',
            '<div class="qt-blur-pane" id="qtPaneLeft" aria-hidden="true" hidden></div>',
            '<div class="qt-spotlight" id="qtSpotlight" aria-hidden="true" hidden></div>',
            '<div class="qt-guide-float" id="qtGuideFloat" role="dialog" aria-modal="false" aria-label="Guided Tour Step" data-place="bottom-right" hidden>',
            '  <div class="qt-guide-bubble">',
            '    <span class="qt-bubble-pointer" aria-hidden="true"></span>',
            '    <div class="qt-bubble-head">',
            '      <span class="qt-avatar-slot qt-bubble-avatar" data-tour-guide-avatar aria-hidden="true"></span>',
            '      <span class="qt-guide-name" data-tour-guide-name></span>',
            '    </div>',
            '    <p class="qt-bubble-copy" id="qtBubbleCopy"></p>',
            '  </div>',
            '  <div class="qt-float-controls">',
            '    <div class="qt-foot-left">',
            '      <button type="button" class="qt-ctrl-ghost" id="qtPrevBtn">Back</button>',
            '      <button type="button" class="qt-ctrl-ghost" id="qtSkipBtn">Skip</button>',
            '    </div>',
            '    <div class="qt-foot-right">',
            '      <button type="button" class="qt-ctrl-next" id="qtNextBtn">Next</button>',
            '    </div>',
            '  </div>',
            '</div>'
        ].join('');

        document.body.appendChild(root);

        state.root = root;
        state.veilEl = root.querySelector('#qtVeil');
        state.panes = {
            top: root.querySelector('#qtPaneTop'),
            right: root.querySelector('#qtPaneRight'),
            bottom: root.querySelector('#qtPaneBottom'),
            left: root.querySelector('#qtPaneLeft')
        };
        state.spotlightEl = root.querySelector('#qtSpotlight');
        state.floatEl = root.querySelector('#qtGuideFloat');
        state.copyEl = root.querySelector('#qtBubbleCopy');
        state.prevBtn = root.querySelector('#qtPrevBtn');
        state.skipBtn = root.querySelector('#qtSkipBtn');
        state.nextBtn = root.querySelector('#qtNextBtn');

        applyGuideIdentity(state.floatEl);

        root.addEventListener('click', function (e) { e.stopPropagation(); });
        state.prevBtn.addEventListener('click', function (e) { e.stopPropagation(); prevStep(); });
        state.skipBtn.addEventListener('click', function (e) { e.stopPropagation(); endTour('skip'); });
        state.nextBtn.addEventListener('click', function (e) { e.stopPropagation(); nextStep(); });

        return root;
    }

    function setPanesVisible(show, immediate) {
        if (!state.panes) return;
        ['top', 'right', 'bottom', 'left'].forEach(function (k) {
            var p = state.panes[k];
            if (!p) return;
            if (show) {
                p.hidden = false;
            } else {
                p.classList.remove('is-visible');
                if (immediate || reducedMotion) {
                    p.hidden = true;
                }
            }
        });
        if (show) {
            requestAnimationFrame(function () {
                if (!state.active || state.phase !== 'steps') return;
                ['top', 'right', 'bottom', 'left'].forEach(function (k) {
                    var p = state.panes[k];
                    if (p && !p.hidden) p.classList.add('is-visible');
                });
            });
        } else if (!immediate && !reducedMotion) {
            addHideTimer(function () {
                if (state.active && state.phase === 'steps') return;
                ['top', 'right', 'bottom', 'left'].forEach(function (k) {
                    var p = state.panes[k];
                    if (p) p.hidden = true;
                });
            }, 310);
        }
    }

    function clearTargetHighlight() {
        if (state.activeTargetEl) {
            if (state.activeNavClass) {
                state.activeTargetEl.classList.remove('qt-nav-spotlight-target');
            }
            state.activeTargetEl = null;
            state.activeNavClass = false;
        }
    }

    function getStageElement(step) {
        if (step && step.inRequestModal) {
            return document.querySelector('#submitAppModal .wiz-dialog') || document.getElementById('submitAppModal');
        }
        return document.getElementById('appShell') || document.querySelector('.app-shell');
    }

    function easeInOutCubic(t) {
        return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
    }

    function lerp(a, b, t) {
        return a + (b - a) * t;
    }

    function cancelGlide() {
        if (state.glide.raf) {
            cancelAnimationFrame(state.glide.raf);
            state.glide.raf = null;
        }
        state.glide.isTweening = false;
    }

    function cancelCamReset() {
        if (state.camResetRaf) {
            cancelAnimationFrame(state.camResetRaf);
            state.camResetRaf = null;
        }
    }

    function resetScreenZoom(immediate, durationMs, scrollToTop) {
        cancelCamReset();
        if (state.camCleanupTimer) {
            clearTimeout(state.camCleanupTimer);
            state.camCleanupTimer = null;
        }
        var stage = state.cam.stageEl;
        var startScrollY = window.scrollY || window.pageYOffset || 0;
        var shouldResetScroll = !!(scrollToTop && startScrollY > 2);

        if (!stage && !shouldResetScroll) {
            document.body.classList.remove('qt-zoom-lock');
            return;
        }

        if (immediate || reducedMotion) {
            if (shouldResetScroll) {
                window.scrollTo(0, 0);
            }
            if (stage) {
                state.cam.tx = 0;
                state.cam.ty = 0;
                state.cam.scale = 1;
                stage.style.transform = '';
                stage.classList.remove('qt-screen-zoom-stage');
                state.cam.stageEl = null;
            }
            document.body.classList.remove('qt-zoom-lock');
            return;
        }

        var startTx = stage ? (state.cam.tx || 0) : 0;
        var startTy = stage ? (state.cam.ty || 0) : 0;
        var startScale = stage ? (state.cam.scale || 1) : 1;
        var needsCamTween = !!(stage && (Math.abs(startTx) >= 0.5 || Math.abs(startTy) >= 0.5 || Math.abs(startScale - 1) >= 0.002));
        if (!needsCamTween && !shouldResetScroll) {
            if (stage) {
                stage.style.transform = '';
                stage.classList.remove('qt-screen-zoom-stage');
                state.cam.stageEl = null;
            }
            document.body.classList.remove('qt-zoom-lock');
            return;
        }

        var dur = (typeof durationMs === 'number' && durationMs > 0) ? durationMs : 360;
        var t0 = performance.now();
        function stepReset(now) {
            var p = Math.min(1, (now - t0) / dur);
            var e = easeInOutCubic(p);
            if (shouldResetScroll) {
                window.scrollTo(0, Math.round(lerp(startScrollY, 0, e)));
            }
            if (stage && needsCamTween) {
                var cx = lerp(startTx, 0, e);
                var cy = lerp(startTy, 0, e);
                var cs = lerp(startScale, 1, e);
                state.cam.tx = cx;
                state.cam.ty = cy;
                state.cam.scale = cs;
                stage.style.transform = 'translate3d(' + cx.toFixed(2) + 'px, ' + cy.toFixed(2) + 'px, 0px) scale(' + cs.toFixed(5) + ')';
            }
            if (p < 1) {
                state.camResetRaf = requestAnimationFrame(stepReset);
            } else {
                state.camResetRaf = null;
                if (stage) {
                    state.cam.tx = 0;
                    state.cam.ty = 0;
                    state.cam.scale = 1;
                    stage.style.transform = '';
                    stage.classList.remove('qt-screen-zoom-stage');
                    if (state.cam.stageEl === stage) {
                        state.cam.stageEl = null;
                    }
                }
                document.body.classList.remove('qt-zoom-lock');
            }
        }
        state.camResetRaf = requestAnimationFrame(stepReset);
    }

    function computeCameraPlan(step, el, navDeltaY) {
        var curRect = el.getBoundingClientRect();
        var vw = window.innerWidth;
        var vh = window.innerHeight;
        var curScrollY = window.scrollY || window.pageYOffset || 0;

        var stage = getStageElement(step);
        var ox = 0, oy = 0, tx0 = 0, ty0 = 0, s0 = 1;
        if (stage && state.cam.stageEl === stage) {
            tx0 = state.cam.tx || 0;
            ty0 = state.cam.ty || 0;
            s0 = state.cam.scale || 1;
            var liveStageRect = stage.getBoundingClientRect();
            ox = liveStageRect.left - tx0;
            oy = liveStageRect.top - ty0;
            state.cam.ox = ox;
            state.cam.oy = oy;
        } else if (stage) {
            var sRect = stage.getBoundingClientRect();
            ox = sRect.left;
            oy = sRect.top;
        }

        // Recover exact unzoomed element viewport rect right now
        var nx = ox + (curRect.left - ox - tx0) / s0;
        var nyNow = oy + (curRect.top - oy - ty0) / s0 - (navDeltaY || 0);
        var nw = curRect.width / s0;
        var nh = curRect.height / s0;

        // Compute ideal target scrollY smoothly (zero abrupt reset+jump!)
        var targetScrollY = curScrollY;
        if (step.inSidebar || step.inTopbar) {
            targetScrollY = 0;
        } else if (!step.inRequestModal) {
            if (nyNow < 82 || (nyNow + nh) > (vh - 175)) {
                var docTop = nyNow + curScrollY;
                var maxScroll = Math.max(0, (document.documentElement.scrollHeight || document.body.scrollHeight) - vh);
                targetScrollY = Math.max(0, Math.min(maxScroll, Math.round(docTop + nh * 0.5 - vh * 0.42)));
            }
        }

        // Unzoomed element viewport Y once smooth scroll completes
        // When #appShell is already transformed, fixed .sidebar/.topbar live inside #appShell's containing block
        // so scrolling #appShell moves them by -scrollDelta too.
        var scrollDelta = targetScrollY - curScrollY;
        var isFixedToViewportNow = (step.inSidebar || step.inTopbar) && state.cam.stageEl !== stage;
        var ny = (isFixedToViewportNow || step.inRequestModal) ? nyNow : (nyNow - scrollDelta);
        // For non-modal stage (#appShell), oy shifts by -scrollDelta after scrolling
        var targetOy = (!step.inRequestModal) ? (oy - scrollDelta) : oy;

        if (reducedMotion || !stage) {
            return {
                stage: stage,
                ox: ox,
                oy: targetOy,
                tx: 0,
                ty: 0,
                scale: 1,
                scrollY: targetScrollY,
                rect: {
                    top: ny,
                    left: nx,
                    right: nx + nw,
                    bottom: ny + nh,
                    width: nw,
                    height: nh
                }
            };
        }

        var desiredScale = step.zoomScale || (step.zoomSize === 'lg' ? 1.13 : 1.24);
        if (step.inRequestModal) {
            desiredScale = step.zoomSize === 'lg' ? 1.09 : 1.16;
        }
        if (vw < 640) {
            desiredScale = Math.min(desiredScale, 1.12);
        }

        var maxFitW = (vw * 0.84) / Math.max(nw + 28, 1);
        var maxFitH = (vh * 0.56) / Math.max(nh + 28, 1);
        var scale = Math.min(desiredScale, maxFitW, maxFitH);
        scale = Math.max(1.05, Math.min(scale, 1.28));

        var targetX = vw * 0.50;
        var targetY = step.inTopbar ? Math.max(58, vh * 0.16) : (vh * 0.42);
        if (step.isNavPill && vw >= 760) {
            targetX = Math.min(vw * 0.24, Math.max(160, nw * scale * 0.65));
        }

        var ncx = nx + nw * 0.5;
        var ncy = ny + nh * 0.5;

        var tx = targetX - ox - (ncx - ox) * scale;
        var ty = targetY - targetOy - (ncy - targetOy) * scale;

        var stageW = stage.offsetWidth || vw;
        var stageH = stage.scrollHeight || vh;
        var minTx = Math.min(0, vw - ox - stageW * scale);
        var maxTx = Math.max(0, -ox);
        var minTy = Math.min(0, vh - targetOy - stageH * scale);
        var maxTy = Math.max(0, -targetOy);

        if (!step.inRequestModal) {
            tx = Math.max(minTx, Math.min(maxTx, tx));
            ty = Math.max(minTy, Math.min(maxTy, ty));
        } else {
            var maxPanX = (stageW * (scale - 1)) * 0.6 + 24;
            var maxPanY = (stageH * (scale - 1)) * 0.6 + 24;
            tx = Math.max(-maxPanX, Math.min(maxPanX, tx));
            ty = Math.max(-maxPanY, Math.min(maxPanY, ty));
        }

        var pLeft = ox + tx + (nx - ox) * scale;
        var pTop = targetOy + ty + (ny - targetOy) * scale;
        var pW = nw * scale;
        var pH = nh * scale;

        return {
            stage: stage,
            ox: ox,
            oy: targetOy,
            tx: tx,
            ty: ty,
            scale: scale,
            scrollY: targetScrollY,
            rect: {
                top: pTop,
                left: pLeft,
                right: pLeft + pW,
                bottom: pTop + pH,
                width: pW,
                height: pH
            }
        };
    }

    function applyScreenZoomToElement(step, el) {
        var plan = computeCameraPlan(step, el, 0);
        if (!reducedMotion && plan.stage) {
            if (state.cam.stageEl && state.cam.stageEl !== plan.stage) {
                resetScreenZoom(true);
            }
            state.cam = { stageEl: plan.stage, ox: plan.ox, oy: plan.oy, tx: plan.tx, ty: plan.ty, scale: plan.scale };
            plan.stage.classList.add('qt-screen-zoom-stage');
            document.body.classList.add('qt-zoom-lock');
            plan.stage.style.transform = 'translate3d(' + plan.tx.toFixed(2) + 'px, ' + plan.ty.toFixed(2) + 'px, 0px) scale(' + plan.scale.toFixed(5) + ')';
        }
        return plan.rect;
    }

    function runSequentialChat(messages, actionsHtml, onReady) {
        clearSeqTimers();

        var bubblesMarkup = messages.map(function (msg, idx) {
            return '<div class="qt-chat-pill" id="qtSeqMsg' + idx + '" hidden>' + msg + '</div>';
        }).join('');

        state.veilEl.innerHTML = [
            '<div class="qt-chat-stage">',
            '  <div class="qt-chat-meta" id="qtSeqMeta">',
            '    <span data-tour-guide-name></span>',
            '    <span class="qt-chat-meta-role" data-tour-guide-role></span>',
            '  </div>',
            '  <div class="qt-chat-row">',
            '    <div class="qt-avatar-wrap" id="qtSeqAvatar" aria-hidden="true">',
            '      <span class="qt-avatar-slot qt-intro-avatar" data-tour-guide-avatar></span>',
            '    </div>',
            '    <div class="qt-chat-bubbles">',
            bubblesMarkup,
            '      <div class="qt-typing-pill" id="qtSeqTyping" aria-hidden="true" hidden>',
            '        <span class="qt-typing-dot"></span><span class="qt-typing-dot"></span><span class="qt-typing-dot"></span>',
            '      </div>',
            '    </div>',
            '  </div>',
            '  <div class="qt-chat-actions" id="qtSeqActions">' + actionsHtml + '</div>',
            '</div>'
        ].join('');

        applyGuideIdentity(state.veilEl);

        var metaEl = state.veilEl.querySelector('#qtSeqMeta');
        var avatarEl = state.veilEl.querySelector('#qtSeqAvatar');
        var typingEl = state.veilEl.querySelector('#qtSeqTyping');
        var actionsEl = state.veilEl.querySelector('#qtSeqActions');

        if (typeof onReady === 'function') {
            onReady(state.veilEl);
        }

        if (reducedMotion) {
            if (metaEl) metaEl.classList.add('is-shown');
            if (avatarEl) avatarEl.classList.add('is-shown');
            messages.forEach(function (_, idx) {
                var b = state.veilEl.querySelector('#qtSeqMsg' + idx);
                if (b) { b.hidden = false; b.classList.add('is-shown'); }
            });
            if (actionsEl) actionsEl.classList.add('is-shown');
            return;
        }

        // Sequential pop-up choreography
        addSeqTimer(function () {
            if (metaEl) metaEl.classList.add('is-shown');
            if (avatarEl) avatarEl.classList.add('is-shown');
        }, 90);

        // Message 1 pops up
        addSeqTimer(function () {
            var b0 = state.veilEl.querySelector('#qtSeqMsg0');
            if (b0) { b0.hidden = false; b0.classList.add('is-shown'); }
        }, 240);

        if (messages.length > 1) {
            // Brief 3-dot typing cue before Message 2 pops up
            addSeqTimer(function () {
                if (typingEl) typingEl.hidden = false;
            }, 520);

            addSeqTimer(function () {
                if (typingEl) typingEl.hidden = true;
                var b1 = state.veilEl.querySelector('#qtSeqMsg1');
                if (b1) { b1.hidden = false; b1.classList.add('is-shown'); }
            }, 900);

            addSeqTimer(function () {
                if (actionsEl) actionsEl.classList.add('is-shown');
                var focusEl = state.veilEl.querySelector('.qt-btn-accept');
                if (focusEl) focusEl.focus();
            }, 1220);
        } else {
            addSeqTimer(function () {
                if (actionsEl) actionsEl.classList.add('is-shown');
                var focusEl = state.veilEl.querySelector('.qt-btn-accept');
                if (focusEl) focusEl.focus();
            }, 560);
        }
    }

    function renderVeilChat(mode) {
        var firstName = formatFirstName(cfg.firstName);
        var role = String(cfg.role || '').toLowerCase();
        var isApplicant = role.indexOf('applicant') !== -1;

        if (mode === 'intro') {
            var line1 = firstName ? ('Welcome to ZPPSU-IPO, ' + escapeHtml(firstName) + '!') : 'Welcome to ZPPSU-IPO!';
            var line2 = isApplicant
                ? 'Would you like a quick tour — including how to apply for an IP request?'
                : 'Would you like a quick tour of your workspace?';

            var btns = '<button type="button" class="qt-btn-decline" id="qtIntroNoBtn">No thanks</button>'
                     + '<button type="button" class="qt-btn-accept" id="qtIntroYesBtn">Yes, show me</button>';

            runSequentialChat([line1, line2], btns, function (container) {
                container.querySelector('#qtIntroNoBtn').addEventListener('click', function () {
                    endTour('skip');
                });
                container.querySelector('#qtIntroYesBtn').addEventListener('click', function () {
                    beginSteps();
                });
            });
        } else {
            var done1 = 'That wraps up your quick tour!';
            var done2 = 'You can replay this anytime from Quick Tour in your top-right account menu.';
            var doneBtn = '<button type="button" class="qt-btn-accept" id="qtFinishDoneBtn">Finish tour</button>';

            runSequentialChat([done1, done2], doneBtn, function (container) {
                container.querySelector('#qtFinishDoneBtn').addEventListener('click', function () {
                    endTour('complete');
                });
            });
        }
    }

    function computeSpotlightAndGuideTarget(step, rect) {
        var pad = typeof step.pad === 'number' ? step.pad : 8;
        var vw = window.innerWidth;
        var vh = window.innerHeight;

        var boxTop = Math.max(4, Math.round(rect.top - pad));
        var boxLeft = Math.max(4, Math.round(rect.left - pad));
        var boxRight = Math.min(vw - 4, Math.round(rect.right + pad));
        var boxBottom = Math.min(vh - 4, Math.round(rect.bottom + pad));
        var boxWidth = Math.max(24, boxRight - boxLeft);
        var boxHeight = Math.max(24, boxBottom - boxTop);

        var bRect = state.floatEl.getBoundingClientRect();
        var bw = bRect.width || Math.min(322, vw - 24);
        var bh = bRect.height || 148;
        var margin = vh < 520 ? 8 : 14;

        var placeV = 'bottom';
        var placeH = 'right';
        var floatX = step.isNavPill
            ? Math.min(boxRight + 16, vw - bw - margin)
            : Math.min(boxLeft + Math.min(28, boxWidth * 0.2), vw - bw - margin);
        var floatY = boxBottom + 16;

        if (step.isNavPill && boxRight + bw + 26 < vw) {
            floatX = boxRight + 16;
            floatY = Math.max(margin, Math.min(boxTop - 8, vh - bh - margin));
            placeV = 'bottom';
            placeH = 'right';
        } else {
            if (floatY + bh > vh - margin && boxTop - bh - 18 > margin) {
                placeV = 'top';
                floatY = boxTop - bh - 16;
            } else if (floatY + bh > vh - margin) {
                floatY = Math.max(margin, vh - bh - margin);
            }
            if (boxLeft + bw > vw - margin) {
                placeH = 'left';
                floatX = Math.max(margin, boxRight - bw);
            }
        }

        floatX = Math.max(margin, Math.min(floatX, vw - bw - margin));
        floatY = Math.max(margin, Math.min(floatY, vh - bh - margin));

        return {
            top: boxTop,
            left: boxLeft,
            right: boxRight,
            bottom: boxBottom,
            radius: step.radius || 14,
            fx: Math.round(floatX),
            fy: Math.round(floatY),
            place: placeV + '-' + placeH
        };
    }

    function renderGeometryFrame(g) {
        if (!state.spotlightEl || !state.floatEl || !state.panes) return;
        var vw = window.innerWidth;
        var vh = window.innerHeight;

        var bTop = Math.max(0, Math.round(g.top));
        var bLeft = Math.max(0, Math.round(g.left));
        var bRight = Math.min(vw, Math.round(g.right));
        var bBottom = Math.min(vh, Math.round(g.bottom));
        var bWidth = Math.max(24, bRight - bLeft);
        var bHeight = Math.max(24, bBottom - bTop);

        state.panes.top.style.top = '0px';
        state.panes.top.style.left = '0px';
        state.panes.top.style.width = vw + 'px';
        state.panes.top.style.height = bTop + 'px';

        state.panes.bottom.style.top = bBottom + 'px';
        state.panes.bottom.style.left = '0px';
        state.panes.bottom.style.width = vw + 'px';
        state.panes.bottom.style.height = Math.max(0, vh - bBottom) + 'px';

        state.panes.left.style.top = bTop + 'px';
        state.panes.left.style.left = '0px';
        state.panes.left.style.width = bLeft + 'px';
        state.panes.left.style.height = bHeight + 'px';

        state.panes.right.style.top = bTop + 'px';
        state.panes.right.style.left = bRight + 'px';
        state.panes.right.style.width = Math.max(0, vw - bRight) + 'px';
        state.panes.right.style.height = bHeight + 'px';

        state.spotlightEl.style.transform = 'translate3d(' + bLeft + 'px, ' + bTop + 'px, 0)';
        state.spotlightEl.style.width = bWidth + 'px';
        state.spotlightEl.style.height = bHeight + 'px';
        state.spotlightEl.style.borderRadius = Math.round(g.radius) + 'px';

        state.floatEl.style.transform = 'translate3d(' + Math.round(g.fx) + 'px, ' + Math.round(g.fy) + 'px, 0)';

        state.glide.top = g.top;
        state.glide.left = g.left;
        state.glide.right = g.right;
        state.glide.bottom = g.bottom;
        state.glide.radius = g.radius;
        state.glide.fx = g.fx;
        state.glide.fy = g.fy;
        state.glide.hasBox = true;
    }

    function positionSpotlightAndGuide(step, rect) {
        if (!rect || !state.spotlightEl || !state.floatEl || !state.panes) return;
        var tgt = computeSpotlightAndGuideTarget(step, rect);
        state.floatEl.setAttribute('data-place', tgt.place);
        renderGeometryFrame(tgt);
    }

    function runContinuousGlide(step, el, plan, navBox, startNavTop, targetNavTop, duration) {
        cancelGlide();
        cancelCamReset();

        var endGeom = computeSpotlightAndGuideTarget(step, plan.rect);
        state.floatEl.setAttribute('data-place', endGeom.place);

        var startScrollY = window.scrollY || window.pageYOffset || 0;
        var endScrollY = plan.scrollY;
        var shouldScroll = Math.abs(endScrollY - startScrollY) > 2;
        var shouldNavScroll = !!(navBox && Math.abs(targetNavTop - startNavTop) > 2);

        // Prepare stage for lockstep camera glide
        var stage = plan.stage;
        var startTx = 0, startTy = 0, startScale = 1;
        if (!reducedMotion && stage) {
            if (state.cam.stageEl && state.cam.stageEl !== stage) {
                resetScreenZoom(true);
            }
            if (state.cam.stageEl === stage) {
                startTx = state.cam.tx || 0;
                startTy = state.cam.ty || 0;
                startScale = state.cam.scale || 1;
            } else {
                state.cam = { stageEl: stage, ox: plan.ox, oy: plan.oy, tx: 0, ty: 0, scale: 1 };
                stage.classList.add('qt-screen-zoom-stage');
                document.body.classList.add('qt-zoom-lock');
            }
        }

        if (reducedMotion || duration <= 0) {
            if (shouldScroll) window.scrollTo(0, Math.round(endScrollY));
            if (shouldNavScroll) navBox.scrollTop = Math.round(targetNavTop);
            if (!reducedMotion && stage) {
                state.cam.tx = plan.tx;
                state.cam.ty = plan.ty;
                state.cam.scale = plan.scale;
                stage.style.transform = 'translate3d(' + plan.tx.toFixed(2) + 'px, ' + plan.ty.toFixed(2) + 'px, 0px) scale(' + plan.scale.toFixed(5) + ')';
            }
            renderGeometryFrame(endGeom);
            return;
        }

        // Start from live current position (or gently expanded frame on Step 0) — zero jump, zero blink!
        var startGeom = state.glide.hasBox ? {
            top: state.glide.top,
            left: state.glide.left,
            right: state.glide.right,
            bottom: state.glide.bottom,
            radius: state.glide.radius,
            fx: state.glide.fx,
            fy: state.glide.fy
        } : {
            top: Math.max(4, endGeom.top - 18),
            left: Math.max(4, endGeom.left - 18),
            right: Math.min(window.innerWidth - 4, endGeom.right + 18),
            bottom: Math.min(window.innerHeight - 4, endGeom.bottom + 18),
            radius: endGeom.radius,
            fx: endGeom.fx,
            fy: endGeom.fy + 12
        };

        state.glide.isTweening = true;
        var t0 = performance.now();

        function tick(now) {
            if (!state.active || state.phase !== 'steps') {
                state.glide.raf = null;
                state.glide.isTweening = false;
                return;
            }
            var p = Math.min(1, (now - t0) / duration);
            var e = easeInOutCubic(p);

            if (shouldScroll) {
                window.scrollTo(0, Math.round(lerp(startScrollY, endScrollY, e)));
            }
            if (shouldNavScroll) {
                navBox.scrollTop = Math.round(lerp(startNavTop, targetNavTop, e));
            }
            if (stage) {
                var cx = lerp(startTx, plan.tx, e);
                var cy = lerp(startTy, plan.ty, e);
                var cs = lerp(startScale, plan.scale, e);
                state.cam.tx = cx;
                state.cam.ty = cy;
                state.cam.scale = cs;
                stage.style.transform = 'translate3d(' + cx.toFixed(2) + 'px, ' + cy.toFixed(2) + 'px, 0px) scale(' + cs.toFixed(5) + ')';
            }

            renderGeometryFrame({
                top: lerp(startGeom.top, endGeom.top, e),
                left: lerp(startGeom.left, endGeom.left, e),
                right: lerp(startGeom.right, endGeom.right, e),
                bottom: lerp(startGeom.bottom, endGeom.bottom, e),
                radius: lerp(startGeom.radius, endGeom.radius, e),
                fx: lerp(startGeom.fx, endGeom.fx, e),
                fy: lerp(startGeom.fy, endGeom.fy, e)
            });

            if (p < 1) {
                state.glide.raf = requestAnimationFrame(tick);
            } else {
                state.glide.raf = null;
                state.glide.isTweening = false;
                // Smooth precision micro-settle only if layout drifted > 3px (zero blink, zero abrupt jump!)
                var finalRect = el.getBoundingClientRect();
                var settled = computeSpotlightAndGuideTarget(step, finalRect);
                var drift = Math.max(
                    Math.abs(settled.top - endGeom.top),
                    Math.abs(settled.left - endGeom.left),
                    Math.abs(settled.right - endGeom.right),
                    Math.abs(settled.bottom - endGeom.bottom)
                );
                if (drift > 3) {
                    var sFrom = {
                        top: state.glide.top,
                        left: state.glide.left,
                        right: state.glide.right,
                        bottom: state.glide.bottom,
                        radius: state.glide.radius,
                        fx: state.glide.fx,
                        fy: state.glide.fy
                    };
                    var settleT0 = performance.now();
                    var settleDur = 140;
                    state.glide.isTweening = true;
                    var settleTick = function (ts) {
                        if (!state.active || state.phase !== 'steps') {
                            state.glide.raf = null;
                            state.glide.isTweening = false;
                            return;
                        }
                        var sp = Math.min(1, (ts - settleT0) / settleDur);
                        var se = easeInOutCubic(sp);
                        renderGeometryFrame({
                            top: lerp(sFrom.top, settled.top, se),
                            left: lerp(sFrom.left, settled.left, se),
                            right: lerp(sFrom.right, settled.right, se),
                            bottom: lerp(sFrom.bottom, settled.bottom, se),
                            radius: lerp(sFrom.radius, settled.radius, se),
                            fx: lerp(sFrom.fx, settled.fx, se),
                            fy: lerp(sFrom.fy, settled.fy, se)
                        });
                        if (sp < 1) {
                            state.glide.raf = requestAnimationFrame(settleTick);
                        } else {
                            state.glide.raf = null;
                            state.glide.isTweening = false;
                        }
                    };
                    state.glide.raf = requestAnimationFrame(settleTick);
                }
            }
        }

        // Paint frame 0 immediately so initial layout is rock-solid before fade-in
        renderGeometryFrame(startGeom);
        state.glide.raf = requestAnimationFrame(tick);
    }

    function showStep(idx, dir) {
        if (idx < 0) idx = 0;
        if (idx >= state.steps.length) {
            showCompletion();
            return;
        }

        var stepDir = dir === -1 ? -1 : 1;
        state.stepToken = (state.stepToken || 0) + 1;
        var myToken = state.stepToken;

        state.index = idx;
        state.phase = 'steps';
        clearTargetHighlight();
        closeAllDropdowns();

        var step = state.steps[idx];

        ensureRequestModalState(!!step.inRequestModal)
            .then(function () {
                if (!state.active || state.phase !== 'steps' || myToken !== state.stepToken) return;
                return ensureSidebarState(!!step.inSidebar);
            })
            .then(function () {
                if (!state.active || state.phase !== 'steps' || myToken !== state.stepToken) return;

                var el = document.querySelector(step.selector);
                if (!el || !isElementRenderable(el)) {
                    var nextIdx = idx + stepDir;
                    if (nextIdx >= 0 && nextIdx < state.steps.length) {
                        showStep(nextIdx, stepDir);
                    } else if (stepDir === 1) {
                        showCompletion();
                    }
                    return;
                }

                if (step.isNavPill) {
                    el.classList.add('qt-nav-spotlight-target');
                    state.activeTargetEl = el;
                    state.activeNavClass = true;
                }

                // Update copy cleanly without hiding or blinking the bubble
                state.copyEl.textContent = step.text || '';
                state.prevBtn.hidden = (idx === 0);
                state.nextBtn.textContent = (idx === state.steps.length - 1) ? 'Finish' : 'Next';

                // Prepare smooth scroll inside tall Admin .sidebar-nav if needed
                var navBox = null;
                var startNavTop = 0;
                var targetNavTop = 0;
                var navDeltaY = 0;
                if (step.inSidebar) {
                    navBox = el.closest('.sidebar-nav');
                    if (navBox && navBox.scrollHeight > navBox.clientHeight + 4) {
                        startNavTop = navBox.scrollTop;
                        var maxNavScroll = navBox.scrollHeight - navBox.clientHeight;
                        var desiredTop = el.offsetTop - Math.max(24, (navBox.clientHeight - el.offsetHeight) * 0.45);
                        targetNavTop = Math.max(0, Math.min(maxNavScroll, Math.round(desiredTop)));
                        navDeltaY = targetNavTop - startNavTop;
                    }
                }

                clearHideTimers();
                state.spotlightEl.hidden = false;
                state.floatEl.hidden = false;
                setPanesVisible(true);

                // Compute unified camera + scroll + spotlight plan and glide continuously at 60fps
                var plan = computeCameraPlan(step, el, navDeltaY);
                var glideDur = state.glide.hasBox ? 520 : 380;
                runContinuousGlide(step, el, plan, navBox, startNavTop, targetNavTop, glideDur);

                requestAnimationFrame(function () {
                    if (!state.active || state.phase !== 'steps') return;
                    state.spotlightEl.classList.add('is-visible');
                    state.floatEl.classList.add('is-visible');
                    if (state.nextBtn && typeof state.nextBtn.focus === 'function') {
                        try { state.nextBtn.focus({ preventScroll: true }); } catch (e) { state.nextBtn.focus(); }
                    }
                });
            });
    }

    function beginSteps() {
        clearSeqTimers();
        clearHideTimers();
        closeAllDropdowns();
        state.steps = getRoleSteps();
        if (!state.steps.length) {
            showCompletion();
            return;
        }
        // Cross-fade veil directly into Step 0 with zero blank gap!
        state.glide.hasBox = false;
        state.veilEl.classList.remove('is-visible');
        showStep(0);
        addHideTimer(function () {
            if (state.phase === 'steps') {
                state.veilEl.hidden = true;
            }
        }, reducedMotion ? 0 : 300);
    }

    function showCompletion() {
        state.stepToken = (state.stepToken || 0) + 1;
        cancelGlide();
        clearTargetHighlight();
        clearHideTimers();
        resetScreenZoom(false);
        state.phase = 'complete';
        state.glide.hasBox = false;

        setPanesVisible(false);
        state.spotlightEl.classList.remove('is-visible');
        state.floatEl.classList.remove('is-visible');

        addHideTimer(function () {
            if (state.active && state.phase === 'steps') return;
            state.spotlightEl.hidden = true;
            state.floatEl.hidden = true;
        }, reducedMotion ? 0 : 280);

        new Promise(function (resolve) {
            setTimeout(resolve, reducedMotion ? 10 : 260);
        })
            .then(function () { return ensureRequestModalState(false); })
            .then(function () { return ensureSidebarState(false); })
            .then(function () {
                if (!state.active || state.phase !== 'complete') return;
                renderVeilChat('complete');
                state.veilEl.hidden = false;
                requestAnimationFrame(function () {
                    requestAnimationFrame(function () {
                        if (state.active && state.phase === 'complete') {
                            state.veilEl.classList.add('is-visible');
                        }
                    });
                });
            });
    }

    function nextStep() {
        if (state.phase !== 'steps') return;
        showStep(state.index + 1, 1);
    }

    function prevStep() {
        if (state.phase !== 'steps' || state.index <= 0) return;
        showStep(state.index - 1, -1);
    }

    function startTour(options) {
        var opts = options || {};
        closeAllDropdowns();
        if (opts.forceFromTrigger && !cfg.isDashboard && cfg.dashboardUrl) {
            var sep = cfg.dashboardUrl.indexOf('?') === -1 ? '?' : '&';
            window.location.href = cfg.dashboardUrl + sep + 'tour=1';
            return;
        }

        cancelGlide();
        cancelCamReset();
        clearSeqTimers();
        clearHideTimers();
        state.glide.hasBox = false;

        if (typeof window.closeAppSidebarDrawer === 'function' && !isSidebarHiddenOffCanvas()) {
            window.closeAppSidebarDrawer(false);
        }

        ensureRootDom();
        state.active = true;
        state.phase = 'intro';
        state.root.hidden = false;
        setPanesVisible(false, true);
        state.spotlightEl.classList.remove('is-visible');
        state.spotlightEl.hidden = true;
        state.floatEl.classList.remove('is-visible');
        state.floatEl.hidden = true;

        renderVeilChat('intro');
        state.veilEl.classList.remove('is-visible');
        state.veilEl.hidden = false;
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                if (state.active && state.phase === 'intro') {
                    state.veilEl.classList.add('is-visible');
                }
            });
        });
    }

    function endTour(outcome) {
        state.stepToken = (state.stepToken || 0) + 1;
        cancelGlide();
        clearSeqTimers();
        clearHideTimers();
        clearTargetHighlight();
        resetScreenZoom(false);
        state.active = false;
        state.phase = 'idle';
        state.glide.hasBox = false;

        if (state.veilEl) {
            state.veilEl.classList.remove('is-visible');
        }
        setPanesVisible(false);
        if (state.spotlightEl) {
            state.spotlightEl.classList.remove('is-visible');
        }
        if (state.floatEl) {
            state.floatEl.classList.remove('is-visible');
        }

        addHideTimer(function () {
            if (state.active) return;
            if (state.veilEl) state.veilEl.hidden = true;
            if (state.spotlightEl) state.spotlightEl.hidden = true;
            if (state.floatEl) state.floatEl.hidden = true;
            if (state.root) state.root.hidden = true;
        }, reducedMotion ? 0 : 300);

        ensureRequestModalState(false).then(function () {
            ensureSidebarState(false);
        });

        if (outcome === 'complete' || outcome === 'skip') {
            persistTourState(outcome);
        }

        try {
            var url = new URL(window.location.href);
            if (url.searchParams.has('tour')) {
                url.searchParams.delete('tour');
                window.history.replaceState({}, '', url.pathname + url.search + url.hash);
            }
        } catch (e) { /* ignore */ }
    }

    function scheduleReposition() {
        if (!state.active || state.phase !== 'steps' || state.glide.isTweening) return;
        if (state.rafId) return;
        state.rafId = requestAnimationFrame(function () {
            state.rafId = null;
            if (state.glide.isTweening) return;
            var step = state.steps[state.index];
            if (!step) return;
            var el = document.querySelector(step.selector);
            if (el && isElementRenderable(el)) {
                positionSpotlightAndGuide(step, el.getBoundingClientRect());
            }
        });
    }

    function onViewportResize() {
        if (!state.active || state.phase !== 'steps') return;
        cancelGlide();
        var step = state.steps[state.index];
        if (!step) return;
        var el = document.querySelector(step.selector);
        if (el && isElementRenderable(el)) {
            resetScreenZoom(true);
            var pred = applyScreenZoomToElement(step, el);
            positionSpotlightAndGuide(step, pred);
        }
    }

    document.addEventListener('keydown', function (e) {
        if (!state.active) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopImmediatePropagation();
            endTour(state.phase === 'complete' ? 'complete' : 'skip');
        } else if (state.phase === 'steps') {
            if (e.key === 'ArrowRight') {
                e.preventDefault();
                nextStep();
            } else if (e.key === 'ArrowLeft') {
                e.preventDefault();
                prevStep();
            }
        }
    }, true);

    window.addEventListener('resize', onViewportResize, { passive: true });
    window.addEventListener('orientationchange', function () {
        setTimeout(onViewportResize, 180);
    }, { passive: true });
    window.addEventListener('scroll', scheduleReposition, { passive: true, capture: true });

    window.ZPPSUQuickTour = {
        start: function () { startTour({ forceFromTrigger: true }); },
        startHere: function () { startTour({ forceFromTrigger: false }); },
        stop: function () { endTour('skip'); },
        configureGuide: function (nextCfg) {
            Object.assign(guideConfig, nextCfg || {});
            if (state.root) applyGuideIdentity(state.root);
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-start-quick-tour]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                startTour({ forceFromTrigger: true });
            });
        });

        var urlParams = new URLSearchParams(window.location.search);
        var forcedByQuery = urlParams.get('tour') === '1';

        var localSeen = false;
        try { localSeen = localStorage.getItem(storageKey) === '1'; } catch (e) {}

        var shouldAutoStart = forcedByQuery || (!!cfg.autoStart && !!cfg.isDashboard && !localSeen);
        if (!shouldAutoStart) return;

        var avatarModal = document.getElementById('avatarOnboardingModal');
        if (avatarModal) {
            var mo = new MutationObserver(function () {
                if (!document.getElementById('avatarOnboardingModal')) {
                    mo.disconnect();
                    setTimeout(function () { startTour({ forceFromTrigger: false }); }, 320);
                }
            });
            mo.observe(document.body, { childList: true, subtree: true });
        } else {
            setTimeout(function () { startTour({ forceFromTrigger: false }); }, forcedByQuery ? 180 : 420);
        }
    });
})();
