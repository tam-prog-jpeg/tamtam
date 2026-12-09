/**
 * assets/js/quick_tour.js
 * -----------------------------------------------------------------
 * ZPPSU-IPO v7.0 — Interactive Spotlight Quick Tour
 *
 * Recreates the Larpr onboarding experience:
 *   1. Softly veiled conversational two-bubble Welcome Introduction
 *      ("No thanks" / "Yes, show me").
 *   2. Spotlight cutout with prominent dark outline (and high-contrast
 *      light outline in Dark Mode) smoothly tracking live UI elements.
 *   3. Gliding blue cursor pointer + bright blue floating speech
 *      bubble with triangular tail, live typewriter reveal, blank
 *      future-configurable avatar & guide name slots, and compact
 *      Back / Skip / Next / Finish controls + keyboard navigation.
 *   4. Automatic sidebar drawer open/close when spotlighting nav items,
 *      auto-scroll for offscreen targets, responsive viewport clamping,
 *      and account-scoped DB persistence via includes/quick_tour.php.
 * -----------------------------------------------------------------
 */
(function () {
    'use strict';

    var cfg = window.ZPPSU_QUICK_TOUR || null;
    if (!cfg || !cfg.userId) return;

    // Guide identity slots intentionally left BLANK for future configuration
    var guideConfig = Object.assign({
        guideName: '',
        guideRole: '',
        guideAvatarUrl: ''
    }, window.ZPPSU_QUICK_TOUR_CONFIG || {});

    var storageKey = 'zppsu_qt_seen_u' + String(cfg.userId);
    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var state = {
        active: false,
        phase: 'idle', // 'intro' | 'steps' | 'complete'
        steps: [],
        index: 0,
        drawerOpenedByTour: false,
        activeTargetEl: null,
        typeTimer: null,
        fullStepText: '',
        rafId: null,
        root: null,
        veilEl: null,
        shieldEl: null,
        spotlightEl: null,
        floatEl: null,
        bubbleCopyEl: null,
        bubbleSizerEl: null,
        bubbleCaretEl: null,
        counterEl: null,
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

    function applyGuideIdentity(container) {
        if (!container) return;
        var avatarSlots = container.querySelectorAll('[data-tour-guide-avatar]');
        avatarSlots.forEach(function (slot) {
            slot.innerHTML = '';
            if (guideConfig.guideAvatarUrl) {
                var img = document.createElement('img');
                img.src = guideConfig.guideAvatarUrl;
                img.alt = guideConfig.guideName || '';
                slot.appendChild(img);
            }
        });

        var nameSlots = container.querySelectorAll('[data-tour-guide-name]');
        nameSlots.forEach(function (slot) {
            slot.textContent = guideConfig.guideName || '';
        });

        var metaSlots = container.querySelectorAll('[data-tour-guide-meta]');
        metaSlots.forEach(function (slot) {
            if (guideConfig.guideName && guideConfig.guideRole) {
                slot.textContent = guideConfig.guideName + ' · ' + guideConfig.guideRole;
            } else {
                slot.textContent = guideConfig.guideName || guideConfig.guideRole || '';
            }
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
        if (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') {
            return false;
        }
        return true;
    }

    function isSidebarHiddenOffCanvas() {
        var sidebar = document.getElementById('sidebar') || document.querySelector('.sidebar');
        if (!sidebar) return false;
        var appShell = document.getElementById('appShell') || document.querySelector('.app-shell');
        if (appShell && appShell.classList.contains('sidebar-drawer-mode')) {
            return !appShell.classList.contains('drawer-open');
        }
        var rect = sidebar.getBoundingClientRect();
        return rect.right <= 20;
    }

    function ensureSidebarState(needsSidebar) {
        return new Promise(function (resolve) {
            var sidebar = document.getElementById('sidebar') || document.querySelector('.sidebar');
            var toggleBtn = document.getElementById('sidebarToggle') || document.querySelector('.sidebar-toggle');
            if (!sidebar || !toggleBtn) {
                resolve();
                return;
            }
            var hidden = isSidebarHiddenOffCanvas();
            if (needsSidebar && hidden) {
                state.drawerOpenedByTour = true;
                toggleBtn.click();
                setTimeout(resolve, reducedMotion ? 20 : 270);
                return;
            }
            if (!needsSidebar && state.drawerOpenedByTour) {
                state.drawerOpenedByTour = false;
                if (typeof window.closeAppSidebarDrawer === 'function') {
                    window.closeAppSidebarDrawer(false);
                } else if (!isSidebarHiddenOffCanvas()) {
                    toggleBtn.click();
                }
                setTimeout(resolve, reducedMotion ? 20 : 250);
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
                    text: 'This is your Registry Home. Monitor university IP filings, verification queues, and executive sign-offs from one place.',
                    pad: 8,
                    radius: 14
                },
                {
                    selector: '.kpi-grid',
                    text: 'Click any status counter to immediately filter the registry — from pending PDF verification to filings awaiting final approval.',
                    pad: 8,
                    radius: 14
                },
                {
                    selector: '.sidebar-nav a[href*="applications.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    text: 'Applications is your main workflow hub for verifying submitted PDFs, assigning Technical Evaluators, and granting final approvals.',
                    pad: 4,
                    radius: 999
                },
                {
                    selector: '.sidebar-nav a[href*="approved_applications.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    text: 'Approved Registry holds every certified university IP record for fast lookup and official reference.',
                    pad: 4,
                    radius: 999
                },
                {
                    selector: '.sidebar-nav a[href*="reports.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    text: 'Analytics & Reports gives you live campus filing charts, top filing colleges, and exportable reports.',
                    pad: 4,
                    radius: 999
                },
                {
                    selector: '.sidebar-nav a[href*="users.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    text: 'User Management lets you provision staff or evaluator accounts, verify new applicants, and manage access.',
                    pad: 4,
                    radius: 999
                },
                {
                    selector: '#notifBellBtn',
                    text: 'Check notifications here for new filings and evaluator recommendations — and open your account menu anytime to replay this tour.',
                    pad: 6,
                    radius: 999
                }
            ];
        } else if (role.indexOf('evaluator') !== -1) {
            candidates = [
                {
                    selector: '.dash-hero, .sub-header-bar',
                    text: 'This is your Evaluator Home. Track assigned IP disclosures and jump straight to your full docket or reports.',
                    pad: 8,
                    radius: 14
                },
                {
                    selector: '.kpi-grid',
                    text: 'These live counters show dossiers awaiting examination, recommended approvals, revisions, and rejections — click any card to filter.',
                    pad: 8,
                    radius: 14
                },
                {
                    selector: '.dash-toolbar',
                    text: 'Filter your examination queue by status, IP category, sort order, or keyword to find any dossier in seconds.',
                    pad: 8,
                    radius: 12
                },
                {
                    selector: '.sidebar-nav a[href*="evaluations.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    text: 'Evaluations opens your full assigned docket where you inspect disclosures, preview PDFs, and submit technical recommendations.',
                    pad: 4,
                    radius: 999
                },
                {
                    selector: '.sidebar-nav a[href*="reports.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    text: 'Analytics & Reports summarizes your examination output, IP categories reviewed, and downloadable reports.',
                    pad: 4,
                    radius: 999
                },
                {
                    selector: '#notifBellBtn',
                    text: 'Watch the bell for newly assigned dossiers and resubmissions — and replay this Quick Tour anytime from your menu.',
                    pad: 6,
                    radius: 999
                }
            ];
        } else {
            // Applicant
            candidates = [
                {
                    selector: '.sub-header-bar',
                    text: 'This is your Applicant Portal Home. Switch between your Applications list and Analytics, or start a new IP filing from here.',
                    pad: 8,
                    radius: 14
                },
                {
                    selector: '.kpi-grid',
                    text: 'Track every submission at a glance — click any counter card to filter by in-processing, approved, or returned applications.',
                    pad: 8,
                    radius: 14
                },
                {
                    selector: '[data-open-submit-modal]',
                    text: 'Ready to file a Copyright, Utility Model, Industrial Design, Patent, or Trademark? Click Submit Application to open the guided IPOPHL form.',
                    pad: 6,
                    radius: 12
                },
                {
                    selector: '.sidebar-nav a[href*="my_applications.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    text: 'My Applications keeps your full filing history, review status, revision notes, and printable approval certificates.',
                    pad: 4,
                    radius: 999
                },
                {
                    selector: '.sidebar-nav a[href*="profile.php"]',
                    inSidebar: true,
                    isNavPill: true,
                    text: 'My Profile lets you update your inventor details, college affiliation, profile photo, and password anytime.',
                    pad: 4,
                    radius: 999
                },
                {
                    selector: '#notifBellBtn',
                    text: 'Notifications alert you the moment an evaluator comments or your IP filing is approved — replay this tour anytime from your menu.',
                    pad: 6,
                    radius: 999
                }
            ];
        }

        return candidates.filter(function (step) {
            var el = document.querySelector(step.selector);
            if (!el) return false;
            if (step.inSidebar) return true;
            return isElementRenderable(el);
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
            '<div class="qt-veil" id="qtVeil" role="dialog" aria-modal="true" aria-label="Quick Tour" hidden></div>',
            '<div class="qt-click-shield" id="qtClickShield" hidden></div>',
            '<div class="qt-spotlight" id="qtSpotlight" aria-hidden="true" hidden></div>',
            '<div class="qt-guide-float" id="qtGuideFloat" role="dialog" aria-modal="false" aria-label="Interactive Quick Tour Step" data-place="bottom-right" hidden>',
            '  <div class="qt-cursor-wrap" aria-hidden="true">',
            '    <svg width="26" height="26" viewBox="0 0 28 28" fill="none">',
            '      <path d="M5.2 3.8L22.6 11.4C23.7 11.9 23.6 13.5 22.4 13.8L15.1 15.8L12.7 23.0C12.3 24.2 10.7 24.3 10.2 23.1L3.6 5.5C3.2 4.4 4.2 3.4 5.2 3.8Z" fill="#006CE6" stroke="#FFFFFF" stroke-width="2.2" stroke-linejoin="round"/>',
            '    </svg>',
            '  </div>',
            '  <div class="qt-bubble">',
            '    <span class="qt-bubble-tail" aria-hidden="true"></span>',
            '    <div class="qt-bubble-head">',
            '      <span class="qt-avatar-slot qt-bubble-avatar" data-tour-guide-avatar aria-hidden="true"></span>',
            '      <span class="qt-guide-name" data-tour-guide-name></span>',
            '    </div>',
            '    <p class="qt-bubble-copy" id="qtBubbleCopy" title="Click to show full message"><span class="qt-bubble-sizer" id="qtBubbleSizer" aria-hidden="true"></span><span class="qt-bubble-live"><span id="qtBubbleTyped"></span><span class="qt-caret" id="qtBubbleCaret" aria-hidden="true"></span></span></p>',
            '    <div class="qt-bubble-foot">',
            '      <div class="qt-foot-left">',
            '        <button type="button" class="qt-ctrl-ghost" id="qtPrevBtn">Back</button>',
            '        <button type="button" class="qt-ctrl-ghost" id="qtSkipBtn">Skip</button>',
            '      </div>',
            '      <div class="qt-foot-right">',
            '        <span class="qt-step-counter" id="qtStepCounter"></span>',
            '        <button type="button" class="qt-ctrl-next" id="qtNextBtn">Next</button>',
            '      </div>',
            '    </div>',
            '  </div>',
            '</div>'
        ].join('');

        document.body.appendChild(root);

        state.root = root;
        state.veilEl = root.querySelector('#qtVeil');
        state.shieldEl = root.querySelector('#qtClickShield');
        state.spotlightEl = root.querySelector('#qtSpotlight');
        state.floatEl = root.querySelector('#qtGuideFloat');
        state.bubbleCopyEl = root.querySelector('#qtBubbleTyped');
        state.bubbleSizerEl = root.querySelector('#qtBubbleSizer');
        state.bubbleCaretEl = root.querySelector('#qtBubbleCaret');
        state.counterEl = root.querySelector('#qtStepCounter');
        state.prevBtn = root.querySelector('#qtPrevBtn');
        state.skipBtn = root.querySelector('#qtSkipBtn');
        state.nextBtn = root.querySelector('#qtNextBtn');

        applyGuideIdentity(state.floatEl);

        root.querySelector('#qtBubbleCopy').addEventListener('click', finishTypingNow);
        state.prevBtn.addEventListener('click', prevStep);
        state.skipBtn.addEventListener('click', function () { endTour('skip'); });
        state.nextBtn.addEventListener('click', nextStep);

        return root;
    }

    function clearTyping() {
        if (state.typeTimer) {
            clearInterval(state.typeTimer);
            state.typeTimer = null;
        }
    }

    function finishTypingNow() {
        clearTyping();
        if (state.bubbleCopyEl) state.bubbleCopyEl.textContent = state.fullStepText;
        if (state.bubbleCaretEl) state.bubbleCaretEl.classList.add('is-done');
    }

    function typeMessage(text) {
        clearTyping();
        state.fullStepText = text;
        if (!state.bubbleCopyEl || !state.bubbleCaretEl) return;
        if (state.bubbleSizerEl) state.bubbleSizerEl.textContent = text;

        if (reducedMotion) {
            state.bubbleCopyEl.textContent = text;
            state.bubbleCaretEl.classList.add('is-done');
            return;
        }

        state.bubbleCopyEl.textContent = '';
        state.bubbleCaretEl.classList.remove('is-done');
        var i = 0;
        state.typeTimer = setInterval(function () {
            i += 1;
            state.bubbleCopyEl.textContent = text.slice(0, i);
            if (i >= text.length) {
                clearTyping();
                setTimeout(function () {
                    if (state.bubbleCaretEl) state.bubbleCaretEl.classList.add('is-done');
                }, 700);
            }
        }, 16);
    }

    function clearTargetClass() {
        if (state.activeTargetEl) {
            state.activeTargetEl.classList.remove('qt-nav-spotlight-target');
            state.activeTargetEl = null;
        }
    }

    function renderVeilCard(mode) {
        var firstName = formatFirstName(cfg.firstName);
        var greeting = firstName ? ('welcome to ZPPSU-IPO, ' + escapeHtml(firstName) + '!') : 'welcome to ZPPSU-IPO!';

        if (mode === 'intro') {
            state.veilEl.innerHTML = [
                '<div class="qt-intro-cluster">',
                '  <div class="qt-intro-meta" data-tour-guide-meta></div>',
                '  <div class="qt-intro-row">',
                '    <div class="qt-avatar-slot qt-intro-avatar" data-tour-guide-avatar aria-hidden="true"></div>',
                '    <div class="qt-intro-bubbles">',
                '      <div class="qt-chat-pill">' + greeting + '</div>',
                '      <div class="qt-chat-pill has-tail">would you like a quick tour?</div>',
                '    </div>',
                '  </div>',
                '  <div class="qt-intro-actions">',
                '    <button type="button" class="qt-btn-decline" id="qtIntroNoBtn">No thanks</button>',
                '    <button type="button" class="qt-btn-accept" id="qtIntroYesBtn">Yes, show me</button>',
                '  </div>',
                '</div>'
            ].join('');
            applyGuideIdentity(state.veilEl);
            state.veilEl.querySelector('#qtIntroNoBtn').addEventListener('click', function () {
                endTour('skip');
            });
            state.veilEl.querySelector('#qtIntroYesBtn').addEventListener('click', function () {
                beginSteps();
            });
            setTimeout(function () {
                var yesBtn = state.veilEl.querySelector('#qtIntroYesBtn');
                if (yesBtn) yesBtn.focus();
            }, 60);
        } else {
            state.veilEl.innerHTML = [
                '<div class="qt-intro-cluster">',
                '  <div class="qt-intro-meta" data-tour-guide-meta></div>',
                '  <div class="qt-intro-row">',
                '    <div class="qt-avatar-slot qt-intro-avatar" data-tour-guide-avatar aria-hidden="true"></div>',
                '    <div class="qt-intro-bubbles">',
                '      <div class="qt-chat-pill">that\'s the quick tour!</div>',
                '      <div class="qt-chat-pill has-tail">you can replay this anytime from Quick Tour in your menu.</div>',
                '    </div>',
                '  </div>',
                '  <div class="qt-intro-actions">',
                '    <button type="button" class="qt-btn-accept" id="qtFinishDoneBtn">Finish tour</button>',
                '  </div>',
                '</div>'
            ].join('');
            applyGuideIdentity(state.veilEl);
            state.veilEl.querySelector('#qtFinishDoneBtn').addEventListener('click', function () {
                endTour('complete');
            });
            setTimeout(function () {
                var doneBtn = state.veilEl.querySelector('#qtFinishDoneBtn');
                if (doneBtn) doneBtn.focus();
            }, 60);
        }
    }

    function positionSpotlightAndGuide(step, el, animateNudge) {
        if (!el || !state.spotlightEl || !state.floatEl) return;

        var rect = el.getBoundingClientRect();
        var pad = typeof step.pad === 'number' ? step.pad : 6;
        var vw = window.innerWidth;
        var vh = window.innerHeight;

        var boxTop = Math.max(4, rect.top - pad);
        var boxLeft = Math.max(4, rect.left - pad);
        var boxWidth = Math.min(vw - 8, rect.width + pad * 2);
        var boxHeight = Math.min(vh - 8, rect.height + pad * 2);

        state.spotlightEl.style.top = boxTop + 'px';
        state.spotlightEl.style.left = boxLeft + 'px';
        state.spotlightEl.style.width = Math.max(24, boxWidth) + 'px';
        state.spotlightEl.style.height = Math.max(24, boxHeight) + 'px';
        state.spotlightEl.style.borderRadius = (step.radius || 14) + 'px';

        // Measure floating bubble size for exact edge-safe placement
        var bRect = state.floatEl.getBoundingClientRect();
        var bw = bRect.width || Math.min(332, vw - 28);
        var bh = bRect.height || 148;
        var margin = 14;

        // Default Larpr placement: cursor lands near bottom-center/right of spotlight, bubble sits below-right
        var anchorX = step.isNavPill
            ? Math.min(boxLeft + boxWidth * 0.64, vw - margin - 40)
            : Math.min(boxLeft + Math.min(boxWidth * 0.44, 240), vw - margin - 40);
        var anchorY = boxTop + boxHeight - 6;

        var placeV = 'bottom';
        var placeH = 'right';
        var floatX = anchorX + 12;
        var floatY = anchorY + 14;

        // Flip above target if insufficient space below
        if (floatY + bh > vh - margin && boxTop - bh - 22 > margin) {
            placeV = 'top';
            floatY = boxTop - bh - 18;
        } else if (floatY + bh > vh - margin) {
            floatY = Math.max(margin, vh - bh - margin);
        }

        // Flip horizontally if overflowing right edge
        if (floatX + bw > vw - margin) {
            placeH = 'left';
            floatX = Math.max(margin, Math.min(boxLeft + boxWidth - bw - 6, vw - bw - margin));
        }
        floatX = Math.max(margin, Math.min(floatX, vw - bw - margin));
        floatY = Math.max(margin, Math.min(floatY, vh - bh - margin));

        state.floatEl.setAttribute('data-place', placeV + '-' + placeH);
        state.floatEl.style.transform = 'translate3d(' + Math.round(floatX) + 'px, ' + Math.round(floatY) + 'px, 0)';

        if (animateNudge && !reducedMotion) {
            state.floatEl.classList.remove('is-nudging');
            void state.floatEl.offsetWidth;
            state.floatEl.classList.add('is-nudging');
        }
    }

    function showStep(idx) {
        if (idx < 0) idx = 0;
        if (idx >= state.steps.length) {
            showCompletion();
            return;
        }

        state.index = idx;
        state.phase = 'steps';
        clearTargetClass();

        var step = state.steps[idx];
        ensureSidebarState(!!step.inSidebar).then(function () {
            if (!state.active || state.phase !== 'steps') return;

            var el = document.querySelector(step.selector);
            if (!el || !isElementRenderable(el)) {
                if (idx + 1 < state.steps.length) {
                    showStep(idx + 1);
                } else {
                    showCompletion();
                }
                return;
            }

            if (step.isNavPill) {
                el.classList.add('qt-nav-spotlight-target');
                state.activeTargetEl = el;
            }

            var rect = el.getBoundingClientRect();
            var needsScroll = !step.inSidebar && (rect.top < 76 || rect.bottom > window.innerHeight - 170);
            if (needsScroll) {
                el.scrollIntoView({
                    behavior: reducedMotion ? 'auto' : 'smooth',
                    block: 'center',
                    inline: 'nearest'
                });
            }

            setTimeout(function () {
                if (!state.active || state.phase !== 'steps') return;

                state.shieldEl.hidden = false;
                state.spotlightEl.hidden = false;
                state.floatEl.hidden = false;

                state.prevBtn.hidden = (idx === 0);
                state.counterEl.textContent = (idx + 1) + ' / ' + state.steps.length;
                state.nextBtn.textContent = (idx === state.steps.length - 1) ? 'Finish' : 'Next';

                typeMessage(step.text);
                positionSpotlightAndGuide(step, el, true);

                requestAnimationFrame(function () {
                    state.spotlightEl.classList.add('is-visible');
                    state.floatEl.classList.add('is-visible');
                    positionSpotlightAndGuide(step, el, false);
                    if (state.nextBtn && typeof state.nextBtn.focus === 'function') {
                        try { state.nextBtn.focus({ preventScroll: true }); } catch (e) { state.nextBtn.focus(); }
                    }
                });
            }, needsScroll && !reducedMotion ? 340 : 25);
        });
    }

    function beginSteps() {
        state.steps = getRoleSteps();
        if (!state.steps.length) {
            showCompletion();
            return;
        }
        state.veilEl.classList.remove('is-visible');
        setTimeout(function () {
            state.veilEl.hidden = true;
            showStep(0);
        }, reducedMotion ? 10 : 190);
    }

    function showCompletion() {
        clearTyping();
        clearTargetClass();
        state.phase = 'complete';

        state.spotlightEl.classList.remove('is-visible');
        state.floatEl.classList.remove('is-visible');
        state.spotlightEl.hidden = true;
        state.floatEl.hidden = true;
        state.shieldEl.hidden = true;

        ensureSidebarState(false).then(function () {
            if (!state.active) return;
            renderVeilCard('complete');
            state.veilEl.hidden = false;
            requestAnimationFrame(function () {
                state.veilEl.classList.add('is-visible');
            });
        });
    }

    function nextStep() {
        if (state.phase !== 'steps') return;
        showStep(state.index + 1);
    }

    function prevStep() {
        if (state.phase !== 'steps' || state.index <= 0) return;
        showStep(state.index - 1);
    }

    function startTour(options) {
        var opts = options || {};
        // If user clicked "Quick Tour" from a non-dashboard page, navigate to their home dashboard with ?tour=1
        if (opts.forceFromTrigger && !cfg.isDashboard && cfg.dashboardUrl) {
            var sep = cfg.dashboardUrl.indexOf('?') === -1 ? '?' : '&';
            window.location.href = cfg.dashboardUrl + sep + 'tour=1';
            return;
        }

        // Close open topbar dropdowns or drawer before starting intro
        var userMenu = document.getElementById('userMenuDropdown');
        if (userMenu) userMenu.classList.remove('open');
        var notifMenu = document.getElementById('notifDropdown');
        if (notifMenu) notifMenu.classList.remove('open');
        if (typeof window.closeAppSidebarDrawer === 'function' && !isSidebarHiddenOffCanvas()) {
            window.closeAppSidebarDrawer(false);
        }

        ensureRootDom();
        state.active = true;
        state.phase = 'intro';
        state.root.hidden = false;
        state.shieldEl.hidden = true;
        state.spotlightEl.hidden = true;
        state.floatEl.hidden = true;

        renderVeilCard('intro');
        state.veilEl.hidden = false;
        requestAnimationFrame(function () {
            state.veilEl.classList.add('is-visible');
        });
    }

    function endTour(outcome) {
        clearTyping();
        clearTargetClass();
        state.active = false;
        state.phase = 'idle';

        if (state.veilEl) {
            state.veilEl.classList.remove('is-visible');
            state.veilEl.hidden = true;
        }
        if (state.spotlightEl) {
            state.spotlightEl.classList.remove('is-visible');
            state.spotlightEl.hidden = true;
        }
        if (state.floatEl) {
            state.floatEl.classList.remove('is-visible');
            state.floatEl.hidden = true;
        }
        if (state.shieldEl) state.shieldEl.hidden = true;
        if (state.root) state.root.hidden = true;

        ensureSidebarState(false);

        if (outcome === 'complete' || outcome === 'skip') {
            persistTourState(outcome);
        }

        // Remove ?tour=1 from address bar cleanly without reload
        try {
            var url = new URL(window.location.href);
            if (url.searchParams.has('tour')) {
                url.searchParams.delete('tour');
                window.history.replaceState({}, '', url.pathname + url.search + url.hash);
            }
        } catch (e) { /* ignore */ }
    }

    function scheduleReposition() {
        if (!state.active || state.phase !== 'steps') return;
        if (state.rafId) return;
        state.rafId = requestAnimationFrame(function () {
            state.rafId = null;
            var step = state.steps[state.index];
            if (!step) return;
            var el = document.querySelector(step.selector);
            if (el && isElementRenderable(el)) {
                positionSpotlightAndGuide(step, el, false);
            }
        });
    }

    document.addEventListener('keydown', function (e) {
        if (!state.active) return;
        if (e.key === 'Escape') {
            e.preventDefault();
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
    });

    window.addEventListener('resize', scheduleReposition, { passive: true });
    window.addEventListener('scroll', scheduleReposition, { passive: true });

    // Expose public API for programmatic triggers or future guide config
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
        // Bind all "Quick Tour" restart buttons (sidebar + topbar account menu)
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

        // Never collide with the first-login Profile Photo Onboarding modal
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
