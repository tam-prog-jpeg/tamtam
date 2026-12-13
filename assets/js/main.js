/**
 * assets/js/main.js
 * -----------------------------------------------------------------
 * Shared front-end behaviour for the ZPPSU-IPO Portal (v2):
 *  - Lucide icons renderer
 *  - Mobile & desktop sidebar collapse toggling
 *  - Global topbar search keyboard shortcut ('/')
 *  - Notification & profile dropdown popovers
 *  - Dark mode toggle (dispatches custom 'zppsu:themechange' event)
 *  - Live UPPERCASE indexing enforcement for [data-uppercase] inputs
 *  - Toast notifications (bottom-left)
 *  - Generic modal & confirm helpers
 *  - Gmail-style Full-Viewport In-Browser PDF Preview Modal (§4.3)
 * -----------------------------------------------------------------
 */

document.addEventListener('DOMContentLoaded', function () {
    // ---- 1. Initialize Lucide Icons -------------------------------
    if (typeof lucide !== 'undefined') {
        lucide.createIcons({ attrs: { 'stroke-width': 1.8 } });
    }

    // ---- 2. Sidebar Toggle (Drawer for Applicant/Evaluator; Mobile for Admin) ----
    const appShell = document.getElementById('appShell') || document.querySelector('.app-shell');
    const toggleBtn = document.getElementById('sidebarToggle') || document.querySelector('.sidebar-toggle');
    const sidebar = document.getElementById('sidebar') || document.querySelector('.sidebar');
    const sidebarScrim = document.getElementById('sidebarScrim');
    const drawerCloseBtn = document.getElementById('sidebarDrawerClose');
    const isDrawerMode = !!(appShell && appShell.classList.contains('sidebar-drawer-mode'));

    if (toggleBtn && sidebar) {
        if (isDrawerMode) {
            const getDrawerFocusables = () => Array.from(
                sidebar.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])')
            ).filter((el) => el.offsetParent !== null);

            const isAnyModalOpen = () => {
                const sm = document.getElementById('submitAppModal');
                const pv = document.getElementById('pdfViewerOverlay');
                return (sm && sm.classList.contains('open')) || (pv && pv.classList.contains('open'));
            };

            const openDrawer = () => {
                appShell.classList.add('drawer-open');
                sidebar.classList.add('open');
                sidebar.removeAttribute('inert');
                sidebar.setAttribute('aria-hidden', 'false');
                sidebar.setAttribute('role', 'dialog');
                sidebar.setAttribute('aria-modal', 'true');
                toggleBtn.setAttribute('aria-expanded', 'true');
                toggleBtn.setAttribute('aria-label', 'Close navigation menu');
                toggleBtn.setAttribute('title', 'Close navigation menu');
                const hbLblOpen = toggleBtn.querySelector('.hamburger-label');
                if (hbLblOpen) hbLblOpen.textContent = 'Close';
                document.body.style.overflow = 'hidden';
                requestAnimationFrame(() => {
                    const target = drawerCloseBtn || getDrawerFocusables()[0];
                    if (target && typeof target.focus === 'function') target.focus();
                });
            };

            const closeDrawer = (restoreFocus = true) => {
                if (!appShell.classList.contains('drawer-open')) return;
                appShell.classList.remove('drawer-open');
                sidebar.classList.remove('open');
                sidebar.setAttribute('aria-hidden', 'true');
                sidebar.setAttribute('inert', '');
                sidebar.removeAttribute('role');
                sidebar.removeAttribute('aria-modal');
                toggleBtn.setAttribute('aria-expanded', 'false');
                toggleBtn.setAttribute('aria-label', 'Open navigation menu');
                toggleBtn.setAttribute('title', 'Open navigation menu');
                const hbLblClose = toggleBtn.querySelector('.hamburger-label');
                if (hbLblClose) hbLblClose.textContent = 'Menu';
                if (!isAnyModalOpen()) {
                    document.body.style.overflow = '';
                }
                if (restoreFocus && typeof toggleBtn.focus === 'function') {
                    toggleBtn.focus();
                }
            };

            window.openAppSidebarDrawer = openDrawer;
            window.closeAppSidebarDrawer = closeDrawer;

            toggleBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (appShell.classList.contains('drawer-open')) {
                    closeDrawer(true);
                } else {
                    openDrawer();
                }
            });

            if (drawerCloseBtn) {
                drawerCloseBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    closeDrawer(true);
                });
            }

            if (sidebarScrim) {
                sidebarScrim.addEventListener('click', () => closeDrawer(true));
            }

            document.addEventListener('keydown', (e) => {
                if (!appShell.classList.contains('drawer-open')) return;
                if (isAnyModalOpen()) return;
                if (e.key === 'Escape') {
                    e.preventDefault();
                    closeDrawer(true);
                } else if (e.key === 'Tab') {
                    const focusables = getDrawerFocusables();
                    if (!focusables.length) return;
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            });
        } else {
            const closeMobileSidebar = (restoreFocus = false) => {
                if (!sidebar.classList.contains('open')) return;
                sidebar.classList.remove('open');
                if (appShell) appShell.classList.remove('drawer-open');
                toggleBtn.setAttribute('aria-expanded', 'false');
                toggleBtn.setAttribute('aria-label', 'Open navigation menu');
                toggleBtn.setAttribute('title', 'Open navigation menu');
                const hbLblMob = toggleBtn.querySelector('.hamburger-label');
                if (hbLblMob) hbLblMob.textContent = 'Menu';
                document.body.style.overflow = '';
                if (restoreFocus && typeof toggleBtn.focus === 'function') {
                    toggleBtn.focus();
                }
            };

            const openMobileSidebar = () => {
                sidebar.classList.add('open');
                sidebar.removeAttribute('inert');
                sidebar.setAttribute('aria-hidden', 'false');
                if (appShell) appShell.classList.add('drawer-open');
                toggleBtn.setAttribute('aria-expanded', 'true');
                toggleBtn.setAttribute('aria-label', 'Close navigation menu');
                toggleBtn.setAttribute('title', 'Close navigation menu');
                const hbLblMob = toggleBtn.querySelector('.hamburger-label');
                if (hbLblMob) hbLblMob.textContent = 'Close';
                if (window.innerWidth <= 960) {
                    document.body.style.overflow = 'hidden';
                }
            };

            window.openAppSidebarDrawer = openMobileSidebar;
            window.closeAppSidebarDrawer = closeMobileSidebar;

            toggleBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (sidebar.classList.contains('open')) {
                    closeMobileSidebar(true);
                } else {
                    openMobileSidebar();
                }
            });

            if (sidebarScrim) {
                sidebarScrim.addEventListener('click', () => closeMobileSidebar(true));
            }

            document.addEventListener('click', (e) => {
                if (e.target && e.target.closest && e.target.closest('#quickTourRoot')) return;
                if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && !toggleBtn.contains(e.target)) {
                    closeMobileSidebar(false);
                }
            });

            document.addEventListener('keydown', (e) => {
                const qt = document.getElementById('quickTourRoot');
                if (qt && !qt.hidden) return;
                if (e.key === 'Escape' && sidebar.classList.contains('open')) {
                    e.preventDefault();
                    closeMobileSidebar(true);
                }
            });

            window.addEventListener('resize', () => {
                if (window.innerWidth > 960 && sidebar.classList.contains('open')) {
                    closeMobileSidebar(false);
                }
            });
        }
    }

    // ---- 3. Desktop Sidebar Collapse Toggle -----------------------
    const collapseBtn = document.getElementById('sidebarCollapseBtn');
    if (collapseBtn && sidebar) {
        collapseBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (window.innerWidth <= 960 && sidebar.classList.contains('open')) {
                if (typeof window.closeAppSidebarDrawer === 'function') {
                    window.closeAppSidebarDrawer(true);
                }
                return;
            }
            document.body.classList.toggle('sidebar-compact');
        });
    }

    // ---- 4. In-Page Search Shortcut ('/') -------------------------
    const pageSearchInput = document.querySelector('.page-body input[type="search"], .page-body input[name="q"]');
    if (pageSearchInput) {
        document.addEventListener('keydown', (e) => {
            if (e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey) {
                const tag = (document.activeElement && document.activeElement.tagName || '').toLowerCase();
                if (['input', 'textarea', 'select'].includes(tag) || document.activeElement?.isContentEditable) return;
                e.preventDefault();
                pageSearchInput.focus();
                pageSearchInput.select();
            }
        });
    }

    // ---- 5. Topbar Notification & Profile Dropdowns ---------------
    const notifBtn = document.getElementById('notifBellBtn');
    const notifDropdown = document.getElementById('notifDropdown');
    const userToggle = document.getElementById('userMenuToggle');
    const userMenu = document.getElementById('userMenuDropdown');

    const clampPopoverToViewport = (panel) => {
        if (!panel) return;
        panel.style.transform = '';
        const rect = panel.getBoundingClientRect();
        const pad = 10;
        let shiftX = 0;
        if (rect.right > window.innerWidth - pad) {
            shiftX = (window.innerWidth - pad) - rect.right;
        }
        if (rect.left + shiftX < pad) {
            shiftX += pad - (rect.left + shiftX);
        }
        if (shiftX !== 0) {
            panel.style.transform = 'translateX(' + Math.round(shiftX) + 'px)';
        }
    };

    const closeNotifMenu = (restoreFocus = false) => {
        if (!notifDropdown || notifDropdown.style.display !== 'block') return;
        notifDropdown.style.display = 'none';
        notifDropdown.style.transform = '';
        if (notifBtn) {
            notifBtn.setAttribute('aria-expanded', 'false');
            if (restoreFocus) notifBtn.focus();
        }
    };

    const closeUserMenu = (restoreFocus = false) => {
        if (!userMenu || userMenu.style.display !== 'block') return;
        userMenu.style.display = 'none';
        userMenu.style.transform = '';
        if (userToggle) {
            userToggle.setAttribute('aria-expanded', 'false');
            if (restoreFocus) userToggle.focus();
        }
    };

    window.closeAllTopbarMenus = () => {
        closeUserMenu(false);
        closeNotifMenu(false);
    };

    if (notifBtn && notifDropdown) {
        notifBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            closeUserMenu(false);
            const isOpen = notifDropdown.style.display === 'block';
            if (isOpen) {
                closeNotifMenu(false);
            } else {
                notifDropdown.style.display = 'block';
                notifBtn.setAttribute('aria-expanded', 'true');
                requestAnimationFrame(() => clampPopoverToViewport(notifDropdown));
            }
        });
    }

    if (userToggle && userMenu) {
        const getMenuItems = () => Array.from(userMenu.querySelectorAll('[role="menuitem"]'));
        userToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            closeNotifMenu(false);
            const isOpen = userMenu.style.display === 'block';
            if (isOpen) {
                closeUserMenu(false);
            } else {
                userMenu.style.display = 'block';
                userToggle.setAttribute('aria-expanded', 'true');
                requestAnimationFrame(() => clampPopoverToViewport(userMenu));
            }
        });
        userToggle.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                closeNotifMenu(false);
                userMenu.style.display = 'block';
                userToggle.setAttribute('aria-expanded', 'true');
                requestAnimationFrame(() => {
                    clampPopoverToViewport(userMenu);
                    const items = getMenuItems();
                    if (items.length) (e.key === 'ArrowUp' ? items[items.length - 1] : items[0]).focus();
                });
            }
        });
        userMenu.addEventListener('keydown', (e) => {
            const items = getMenuItems();
            if (!items.length) return;
            const idx = items.indexOf(document.activeElement);
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                items[(idx + 1) % items.length].focus();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                items[(idx - 1 + items.length) % items.length].focus();
            } else if (e.key === 'Home') {
                e.preventDefault();
                items[0].focus();
            } else if (e.key === 'End') {
                e.preventDefault();
                items[items.length - 1].focus();
            }
        });
    }

    document.addEventListener('click', (e) => {
        if (notifDropdown && notifDropdown.style.display === 'block' && (!notifBtn || !notifBtn.contains(e.target)) && !notifDropdown.contains(e.target)) {
            closeNotifMenu(false);
        }
        if (userMenu && userMenu.style.display === 'block' && (!userToggle || !userToggle.contains(e.target)) && !userMenu.contains(e.target)) {
            closeUserMenu(false);
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (notifDropdown && notifDropdown.style.display === 'block') {
                e.preventDefault();
                closeNotifMenu(true);
            } else if (userMenu && userMenu.style.display === 'block') {
                e.preventDefault();
                closeUserMenu(true);
            }
        }
    });

    window.addEventListener('resize', () => {
        if (notifDropdown && notifDropdown.style.display === 'block') clampPopoverToViewport(notifDropdown);
        if (userMenu && userMenu.style.display === 'block') clampPopoverToViewport(userMenu);
    });

    // ---- 6. Dark Mode Switch Toggle -------------------------------
    const themeSwitch = document.getElementById('themeSwitch');
    if (themeSwitch) {
        const currentTheme = localStorage.getItem('theme') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        themeSwitch.checked = currentTheme === 'dark';
        if (currentTheme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
            document.body.classList.add('dark');
        }

        themeSwitch.addEventListener('change', () => {
            const nextTheme = themeSwitch.checked ? 'dark' : 'light';
            if (nextTheme === 'dark') {
                document.documentElement.setAttribute('data-theme', 'dark');
                document.body.classList.add('dark');
            } else {
                document.documentElement.removeAttribute('data-theme');
                document.body.classList.remove('dark');
            }
            localStorage.setItem('theme', nextTheme);
            window.dispatchEvent(new CustomEvent('zppsu:themechange', { detail: { theme: nextTheme } }));
            showToast('info', nextTheme === 'dark' ? 'Dark mode enabled' : 'Light mode enabled');
        });
    }

    // ---- 7. Global Live UPPERCASE Name Inputs (§4.2) --------------
    document.addEventListener('input', (e) => {
        const el = e.target;
        if (el && el.matches && el.matches('[data-uppercase]')) {
            const pos = el.selectionStart;
            const upper = el.value.toUpperCase();
            if (el.value !== upper) {
                el.value = upper;
                if (pos !== null) {
                    try { el.setSelectionRange(pos, pos); } catch (_) {}
                }
            }
        }
    });

    // ---- 8. View Switcher (Cards vs Table) ------------------------
    document.querySelectorAll('.view-switch-btn').forEach((btn) => {
        btn.addEventListener('click', function () {
            const targetView = this.dataset.view;
            const container = this.closest('.card') || document;
            container.querySelectorAll('.view-switch-btn').forEach((b) => b.classList.remove('active'));
            this.classList.add('active');
            const cardsView = container.querySelector('.project-card-grid');
            const tableView = container.querySelector('.table-wrap');
            if (targetView === 'cards') {
                if (cardsView) cardsView.style.display = 'grid';
                if (tableView) tableView.style.display = 'none';
            } else {
                if (cardsView) cardsView.style.display = 'none';
                if (tableView) tableView.style.display = 'block';
            }
        });
    });

    // ---- 9. Unified Accessible Modal System (WAI-ARIA APG) --------
    const _modalStack = [];
    const getDialogFocusables = (container) => Array.from(
        container.querySelectorAll('a[href], button:not([disabled]):not([hidden]), input:not([disabled]):not([type="hidden"]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])')
    ).filter((el) => !el.closest('[hidden]') && el.offsetParent !== null && !el.classList.contains('sr-only'));

    const isModalFormDirty = (overlay) => {
        const frm = overlay.querySelector('form[data-guard-dirty]');
        if (!frm) return false;
        const fields = frm.querySelectorAll('input:not([type="hidden"]):not([type="file"]), textarea, select');
        for (let i = 0; i < fields.length; i++) {
            const f = fields[i];
            if (f.type === 'checkbox' || f.type === 'radio') {
                if (f.checked !== f.defaultChecked) return true;
            } else if (f.tagName === 'SELECT') {
                const defOpt = Array.from(f.options).find((o) => o.defaultSelected) || f.options[0];
                if (defOpt && f.value !== defOpt.value) return true;
            } else if (f.value !== f.defaultValue) {
                return true;
            }
        }
        const files = frm.querySelectorAll('input[type="file"]');
        for (let i = 0; i < files.length; i++) {
            if (files[i].files && files[i].files.length > 0) return true;
        }
        return false;
    };

    const ensureModalAria = (overlay) => {
        if (!overlay.hasAttribute('role')) overlay.setAttribute('role', 'dialog');
        if (!overlay.hasAttribute('aria-modal')) overlay.setAttribute('aria-modal', 'true');
        if (!overlay.hasAttribute('aria-hidden')) overlay.setAttribute('aria-hidden', overlay.classList.contains('open') ? 'false' : 'true');
        const box = overlay.querySelector('.modal-box');
        if (box && !box.hasAttribute('role')) box.setAttribute('role', 'document');
        if (!overlay.hasAttribute('aria-labelledby')) {
            const heading = overlay.querySelector('.modal-head h3, .modal-head h2');
            if (heading) {
                if (!heading.id) heading.id = (overlay.id || ('modal_' + Math.random().toString(36).slice(2, 7))) + '_title';
                overlay.setAttribute('aria-labelledby', heading.id);
            }
        }
        if (!overlay.hasAttribute('aria-describedby')) {
            const desc = overlay.querySelector('.modal-callout, .modal-subtitle');
            if (desc) {
                if (!desc.id) desc.id = (overlay.id || ('modal_' + Math.random().toString(36).slice(2, 7))) + '_desc';
                overlay.setAttribute('aria-describedby', desc.id);
            }
        }
    };

    const forceCloseAppModal = (overlay, restoreFocus = true) => {
        if (!overlay || !overlay.classList.contains('open')) return;
        const dirtyBar = overlay.querySelector('.modal-dirty-bar');
        if (dirtyBar) dirtyBar.hidden = true;
        // Reset destructive confirmation inputs so re-opening always starts locked
        overlay.querySelectorAll('[data-reset-on-close]').forEach((inp) => {
            inp.value = '';
            inp.dispatchEvent(new Event('input', { bubbles: true }));
        });
        overlay.classList.remove('open');
        overlay.setAttribute('aria-hidden', 'true');
        const idx = _modalStack.findIndex((entry) => entry.overlay === overlay);
        let opener = null;
        if (idx >= 0) {
            opener = _modalStack[idx].opener;
            _modalStack.splice(idx, 1);
        }
        const wizOpen = document.getElementById('submitAppModal')?.classList.contains('open');
        const pdfOpen = document.getElementById('pdfViewerOverlay')?.classList.contains('open');
        const drawerOpen = document.getElementById('appShell')?.classList.contains('drawer-open');
        if (_modalStack.length === 0 && !wizOpen && !pdfOpen && !drawerOpen) {
            document.body.style.overflow = '';
        }
        if (restoreFocus && opener && typeof opener.focus === 'function') {
            try { opener.focus(); } catch (_) {}
        }
    };

    const requestCloseAppModal = (overlay, restoreFocus = true) => {
        if (!overlay || !overlay.classList.contains('open')) return;
        if (isModalFormDirty(overlay)) {
            let dirtyBar = overlay.querySelector('.modal-dirty-bar');
            if (!dirtyBar) {
                dirtyBar = document.createElement('div');
                dirtyBar.className = 'modal-dirty-bar';
                dirtyBar.setAttribute('role', 'alert');
                dirtyBar.innerHTML = '<span>Discard unsaved changes?</span>'
                    + '<div style="display:flex;gap:6px;">'
                    + '<button type="button" class="btn btn-outline btn-sm" data-dirty-keep>Keep Editing</button>'
                    + '<button type="button" class="btn btn-sm wiz-btn-discard" data-dirty-discard>Discard</button>'
                    + '</div>';
                const head = overlay.querySelector('.modal-head');
                if (head && head.parentNode) head.parentNode.insertBefore(dirtyBar, head.nextSibling);
                dirtyBar.querySelector('[data-dirty-keep]')?.addEventListener('click', () => { dirtyBar.hidden = true; });
                dirtyBar.querySelector('[data-dirty-discard]')?.addEventListener('click', () => {
                    overlay.querySelector('form')?.reset();
                    forceCloseAppModal(overlay, restoreFocus);
                });
            }
            dirtyBar.hidden = false;
            dirtyBar.querySelector('[data-dirty-keep]')?.focus();
            return;
        }
        forceCloseAppModal(overlay, restoreFocus);
    };

    const openAppModal = (overlay, triggerEl = null) => {
        if (!overlay) return;
        ensureModalAria(overlay);
        const dirtyBar = overlay.querySelector('.modal-dirty-bar');
        if (dirtyBar) dirtyBar.hidden = true;
        overlay.classList.add('open');
        overlay.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        const opener = triggerEl || document.activeElement;
        if (!_modalStack.some((e) => e.overlay === overlay)) {
            _modalStack.push({ overlay, opener });
        }
        if (typeof lucide !== 'undefined') {
            lucide.createIcons({ attrs: { 'stroke-width': 1.8, 'aria-hidden': 'true' } });
        }
        requestAnimationFrame(() => {
            const isAlert = overlay.getAttribute('role') === 'alertdialog';
            const firstInput = overlay.querySelector('.modal-body input:not([type="hidden"]):not([disabled]), .modal-body select:not([disabled]), .modal-body textarea:not([disabled])');
            // WAI-ARIA APG: destructive alertdialogs without a text confirmation gate focus Cancel first (never the destructive button)
            const cancelSafe = isAlert ? overlay.querySelector('.modal-foot [data-modal-close]') : null;
            const target = firstInput || cancelSafe || getDialogFocusables(overlay)[0];
            if (target && typeof target.focus === 'function') target.focus();
        });
    };

    window.openAppModal = openAppModal;
    window.closeAppModal = forceCloseAppModal;

    document.querySelectorAll('[data-modal-target]').forEach((trig) => {
        if (!trig.hasAttribute('aria-haspopup')) trig.setAttribute('aria-haspopup', 'dialog');
    });

    document.querySelectorAll('.modal-overlay').forEach((overlay) => {
        ensureModalAria(overlay);
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) requestCloseAppModal(overlay, true);
        });
        // Prevent mismatched password submits & double-submit loading state inside modals
        const frm = overlay.querySelector('form');
        if (frm && !frm.hasAttribute('data-no-modal-loading')) {
            frm.addEventListener('submit', (e) => {
                const matchInputs = frm.querySelectorAll('[data-match-target]');
                for (let i = 0; i < matchInputs.length; i++) {
                    const mi = matchInputs[i];
                    const ref = document.querySelector(mi.dataset.matchTarget);
                    if (ref && mi.value !== ref.value) {
                        e.preventDefault();
                        mi.classList.add('is-invalid');
                        mi.classList.remove('is-valid');
                        mi.focus();
                        return;
                    }
                }
                setTimeout(() => {
                    if (e.defaultPrevented) return;
                    const sub = frm.querySelector('button[type="submit"]:not([disabled])');
                    if (sub) {
                        sub.disabled = true;
                        sub.dataset.origLabel = sub.textContent.trim();
                        sub.textContent = sub.dataset.loadingText || 'Processing…';
                    }
                }, 0);
            });
        }
    });

    // Live image preview & size/type validation inside admin modals
    document.querySelectorAll('input[type="file"][data-img-preview]').forEach((inp) => {
        const previewSel = inp.dataset.imgPreview;
        const maxMb = parseFloat(inp.dataset.maxMb || '5');
        const allowed = ['image/jpeg', 'image/png', 'image/webp'];
        inp.addEventListener('change', () => {
            const box = previewSel ? document.querySelector(previewSel) : null;
            const errEl = inp.dataset.errTarget ? document.querySelector(inp.dataset.errTarget) : null;
            if (errEl) errEl.textContent = '';
            inp.classList.remove('is-invalid');
            const f = inp.files && inp.files[0];
            if (!f) {
                if (box) box.hidden = true;
                return;
            }
            if (!allowed.includes(f.type)) {
                inp.value = '';
                inp.classList.add('is-invalid');
                if (errEl) errEl.textContent = 'Unsupported image format. Please select a JPG, PNG, or WEBP file.';
                if (box) box.hidden = true;
                return;
            }
            if (f.size > maxMb * 1024 * 1024) {
                inp.value = '';
                inp.classList.add('is-invalid');
                if (errEl) errEl.textContent = 'Image exceeds the ' + maxMb + ' MB limit. Choose a smaller file.';
                if (box) box.hidden = true;
                return;
            }
            if (box) {
                const img = box.querySelector('img');
                const meta = box.querySelector('[data-preview-meta]');
                const reader = new FileReader();
                reader.onload = (ev) => {
                    if (img && typeof ev.target?.result === 'string') img.src = ev.target.result;
                    if (meta) meta.textContent = f.name + ' (' + (f.size / 1024 / 1024 >= 1 ? (f.size / 1024 / 1024).toFixed(2) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB') + ')';
                    box.hidden = false;
                };
                reader.readAsDataURL(f);
            }
        });
    });

    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-modal-target]');
        if (trigger) {
            const modal = document.querySelector(trigger.dataset.modalTarget);
            if (modal) {
                e.preventDefault();
                openAppModal(modal, trigger);
            }
            return;
        }
        const closeBtnEl = e.target.closest('[data-modal-close]');
        if (closeBtnEl) {
            const ov = closeBtnEl.closest('.modal-overlay');
            if (ov) requestCloseAppModal(ov, true);
        }
    });

    document.addEventListener('keydown', (e) => {
        if (_modalStack.length === 0) return;
        const top = _modalStack[_modalStack.length - 1].overlay;
        if (!top || !top.classList.contains('open')) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            const dirtyBar = top.querySelector('.modal-dirty-bar');
            if (dirtyBar && !dirtyBar.hidden) dirtyBar.hidden = true;
            else requestCloseAppModal(top, true);
        } else if (e.key === 'Tab') {
            const focusables = getDialogFocusables(top);
            if (!focusables.length) return;
            const first = focusables[0];
            const last = focusables[focusables.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        }
    });

    // ---- 10. Accessible Confirm Dialogs ([data-confirm]) ----------
    const _ensureGlobalConfirmModal = () => {
        let ov = document.getElementById('appGlobalConfirmModal');
        if (ov) return ov;
        ov = document.createElement('div');
        ov.id = 'appGlobalConfirmModal';
        ov.className = 'modal-overlay';
        ov.setAttribute('role', 'alertdialog');
        ov.setAttribute('aria-modal', 'true');
        ov.setAttribute('aria-hidden', 'true');
        ov.setAttribute('aria-labelledby', 'appGlobalConfirmTitle');
        ov.setAttribute('aria-describedby', 'appGlobalConfirmMsg');
        ov.innerHTML = ''
            + '<div class="modal-box modal-sm" role="document">'
            + '  <div class="modal-head">'
            + '    <div class="modal-head-brand">'
            + '      <div class="modal-icon-tile" id="appGlobalConfirmTile" aria-hidden="true">'
            + '        <i data-lucide="help-circle" aria-hidden="true" style="width:18px;height:18px;"></i>'
            + '      </div>'
            + '      <div>'
            + '        <div class="modal-eyebrow" id="appGlobalConfirmEyebrow">Confirm Action</div>'
            + '        <h3 id="appGlobalConfirmTitle">Please Confirm</h3>'
            + '      </div>'
            + '    </div>'
            + '    <button type="button" class="modal-close" data-modal-close aria-label="Close modal">'
            + '      <i data-lucide="x" aria-hidden="true" style="width:16px;height:16px;"></i>'
            + '    </button>'
            + '  </div>'
            + '  <div class="modal-body">'
            + '    <div class="modal-callout" id="appGlobalConfirmMsg" style="margin-bottom:0;"></div>'
            + '  </div>'
            + '  <div class="modal-foot">'
            + '    <span class="modal-kbd-hint" aria-hidden="true"><kbd>Esc</kbd> cancel</span>'
            + '    <div class="modal-foot-actions">'
            + '      <button type="button" class="btn btn-outline btn-sm" id="appGlobalConfirmCancel" data-modal-close>Cancel</button>'
            + '      <button type="button" class="btn btn-primary btn-sm" id="appGlobalConfirmOk">Confirm</button>'
            + '    </div>'
            + '  </div>'
            + '</div>';
        document.body.appendChild(ov);
        ov.addEventListener('click', (ev) => {
            if (ev.target === ov) forceCloseAppModal(ov, true);
        });
        return ov;
    };

    const _openConfirmFor = (el, onConfirm, triggerEl) => {
        const msg = el.dataset.confirm || 'Are you sure you want to continue?';
        const isDanger = el.classList.contains('btn-danger')
            || el.classList.contains('btn-outline-danger')
            || el.dataset.confirmTone === 'danger'
            || /\b(reject|disqualify|delete|purge|permanently)\b/i.test(msg);
        const isWarn = !isDanger && (
            el.classList.contains('btn-warning')
            || el.dataset.confirmTone === 'warning'
            || /\b(return|revision|reset|deactivate|status|suspend)\b/i.test(msg)
        );

        const ov = _ensureGlobalConfirmModal();
        ov.setAttribute('role', (isDanger || isWarn) ? 'alertdialog' : 'dialog');
        const tile = ov.querySelector('#appGlobalConfirmTile');
        const eyebrow = ov.querySelector('#appGlobalConfirmEyebrow');
        const titleEl = ov.querySelector('#appGlobalConfirmTitle');
        const msgEl = ov.querySelector('#appGlobalConfirmMsg');
        const okBtn = ov.querySelector('#appGlobalConfirmOk');

        if (tile) {
            tile.className = isDanger ? 'modal-icon-tile is-danger' : (isWarn ? 'modal-icon-tile is-warning' : 'modal-icon-tile');
            tile.innerHTML = '<i data-lucide="' + (isDanger ? 'alert-triangle' : (isWarn ? 'alert-circle' : 'help-circle')) + '" aria-hidden="true" style="width:18px;height:18px;"></i>';
        }
        if (eyebrow) eyebrow.textContent = isDanger ? 'Destructive Action' : (isWarn ? 'Confirmation Required' : 'Confirm Action');
        if (titleEl) titleEl.textContent = el.dataset.confirmTitle || (el.getAttribute('aria-label') || el.textContent.trim() || 'Please Confirm');
        if (msgEl) {
            msgEl.className = isDanger ? 'modal-callout is-danger' : 'modal-callout';
            msgEl.textContent = msg;
        }
        if (okBtn) {
            okBtn.disabled = false;
            okBtn.className = isDanger ? 'btn btn-danger btn-sm' : (isWarn ? 'btn btn-warning btn-sm' : 'btn btn-primary btn-sm');
            okBtn.textContent = el.dataset.confirmOk || (isDanger ? 'Delete' : 'Confirm');
            okBtn.onclick = () => {
                okBtn.disabled = true;
                okBtn.textContent = el.dataset.confirmLoading || 'Processing…';
                forceCloseAppModal(ov, false);
                onConfirm();
            };
        }
        openAppModal(ov, triggerEl || el);
    };

    document.querySelectorAll('[data-confirm]').forEach((el) => {
        if (el.tagName === 'FORM') {
            el.addEventListener('submit', function (e) {
                if (el.dataset.confirmed === '1') {
                    delete el.dataset.confirmed;
                    return;
                }
                if (typeof el.reportValidity === 'function' && !el.reportValidity()) {
                    e.preventDefault();
                    return;
                }
                e.preventDefault();
                e.stopPropagation();
                const opener = e.submitter || el.querySelector('button[type="submit"]') || el;
                _openConfirmFor(el, () => {
                    el.dataset.confirmed = '1';
                    el.submit();
                }, opener);
            });
            return;
        }
        el.addEventListener('click', function (e) {
            if (el.dataset.confirmed === '1') {
                delete el.dataset.confirmed;
                return;
            }
            const parentForm = el.closest('form');
            if (el.tagName === 'BUTTON' && el.type === 'submit' && parentForm && typeof parentForm.reportValidity === 'function' && !parentForm.reportValidity()) {
                e.preventDefault();
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            _openConfirmFor(el, () => {
                el.dataset.confirmed = '1';
                el.click();
            }, el);
        });
    });

    // ---- 11. Flash Toast ------------------------------------------
    if (window.FLASH && window.FLASH.message) {
        showToast(window.FLASH.type || 'info', window.FLASH.message);
    }

    // ---- 12. Password Visibility Toggle ---------------------------
    document.querySelectorAll('.password-toggle-btn, [data-password-toggle]').forEach((btn) => {
        if (btn.hasAttribute('onclick')) return; // avoid double toggle on inline handlers
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const targetId = this.dataset.passwordTarget;
            const input = targetId ? document.querySelector(targetId) : this.closest('.input-icon-wrap')?.querySelector('input');
            if (!input) return;
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            this.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
            const icon = this.querySelector('i, svg');
            if (icon && icon.hasAttribute('data-lucide')) {
                icon.setAttribute('data-lucide', isPassword ? 'eye-off' : 'eye');
                if (typeof lucide !== 'undefined') lucide.createIcons();
            }
        });
    });

    // ---- 13. Password Strength Meter ------------------------------
    document.querySelectorAll('[data-strength-meter]').forEach((input) => {
        const targetWrap = document.querySelector(input.dataset.strengthMeter);
        if (!targetWrap) return;
        const segments = targetWrap.querySelectorAll('.password-strength-segment');
        const statusText = targetWrap.querySelector('.strength-text');
        input.addEventListener('input', function () {
            const val = this.value;
            let score = 0;
            if (val.length >= 8) score++;
            if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
            if (/\d/.test(val)) score++;
            if (/[^A-Za-z0-9]/.test(val)) score++;
            const colors = ['#9E534B', '#D9622B', '#648B76', '#105430'];
            const labels = ['Too Weak', 'Fair', 'Good', 'Strong'];
            segments.forEach((seg, idx) => {
                seg.style.backgroundColor = (val.length > 0 && idx < score) ? colors[score - 1] : 'var(--color-border)';
            });
            if (statusText) {
                statusText.textContent = val.length === 0 ? 'Enter password' : (labels[score - 1] || 'Too Weak');
                statusText.style.color = val.length === 0 ? 'var(--color-text-muted)' : (colors[score - 1] || colors[0]);
            }
        });
    });

    // ---- 14. Live Password Match Validator ------------------------
    document.querySelectorAll('[data-match-target]').forEach((confirmInput) => {
        const mainInput = document.querySelector(confirmInput.dataset.matchTarget);
        if (!mainInput) return;
        function checkMatch() {
            if (!confirmInput.value) {
                confirmInput.classList.remove('is-valid', 'is-invalid');
                return;
            }
            const ok = confirmInput.value === mainInput.value;
            confirmInput.classList.toggle('is-valid', ok);
            confirmInput.classList.toggle('is-invalid', !ok);
        }
        confirmInput.addEventListener('input', checkMatch);
        mainInput.addEventListener('input', () => { if (confirmInput.value) checkMatch(); });
    });

    // ---- 15. Live Character Counters ------------------------------
    document.querySelectorAll('[data-char-counter]').forEach((field) => {
        const counterEl = document.querySelector(field.dataset.charCounter);
        const max = parseInt(field.getAttribute('maxlength') || field.dataset.maxChars || 0, 10);
        if (!counterEl || !max) return;
        function updateCounter() {
            const current = field.value.length;
            counterEl.textContent = `${current} / ${max}`;
            counterEl.classList.remove('warning', 'danger');
            if (current >= max) counterEl.classList.add('danger');
            else if (current >= max * 0.85) counterEl.classList.add('warning');
        }
        field.addEventListener('input', updateCounter);
        updateCounter();
    });

    // ---- 16. Strict Document Client Check ([data-pdf-only]: PDF or Word .docx -> PDF) -------
    document.querySelectorAll('input[type="file"][data-pdf-only]').forEach((input) => {
        input.addEventListener('change', function () {
            const invalid = [];
            let docxCount = 0;
            Array.from(this.files || []).forEach((f) => {
                const nameLower = (f.name || '').toLowerCase();
                if (nameLower.endsWith('.docx')) {
                    docxCount++;
                } else if (!nameLower.endsWith('.pdf')) {
                    invalid.push(f.name);
                }
            });
            if (invalid.length > 0) {
                showToast('error', `Only PDF (.pdf) and Word (.docx) documents are accepted. Blocked: ${invalid.join(', ')}`, 6000);
                this.value = '';
            } else if (docxCount > 0) {
                showToast('info', `${docxCount} Word (.docx) file${docxCount === 1 ? '' : 's'} selected — will be automatically converted to PDF on upload.`, 5000);
            }
        });
    });

    // ---- 17. Form Submit Loading State ----------------------------
    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', function () {
            if (form.hasAttribute('data-no-loading')) return;
            if ((form.method || '').toLowerCase() === 'get') return;
            if (form.checkValidity && !form.checkValidity()) return;
            const submitBtn = form.querySelector('button[type="submit"]:not([data-no-loading])');
            if (submitBtn && !submitBtn.disabled) {
                submitBtn.style.minWidth = submitBtn.offsetWidth + 'px';
                submitBtn.classList.add('btn-loading');
                setTimeout(() => submitBtn.classList.remove('btn-loading'), 8000);
            }
        });
    });

    // ---- 18. Copy to Clipboard ------------------------------------
    document.querySelectorAll('[data-copy]').forEach((btn) => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const textToCopy = this.dataset.copy || (this.dataset.copyTarget ? document.querySelector(this.dataset.copyTarget)?.value : '');
            if (!textToCopy) return;
            navigator.clipboard.writeText(textToCopy).then(() => {
                const orig = this.innerHTML;
                this.innerHTML = '<i data-lucide="check" style="width:14px;height:14px;"></i> Copied';
                if (typeof lucide !== 'undefined') lucide.createIcons();
                showToast('success', 'Copied to clipboard');
                setTimeout(() => {
                    this.innerHTML = orig;
                    if (typeof lucide !== 'undefined') lucide.createIcons();
                }, 1800);
            }).catch(() => showToast('error', 'Unable to copy to clipboard'));
        });
    });

    // ---- 19. Auto-bind declarative [data-doc-preview] triggers ----
    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-doc-preview]');
        if (!trigger) return;
        e.preventDefault();
        const url = trigger.dataset.docUrl || '';
        const type = trigger.dataset.docType || 'pdf';
        const name = trigger.dataset.docName || 'Document';
        const downloadUrl = trigger.dataset.docDownload || '';
        const groupName = trigger.dataset.docGroup || '';

        let gallery = null;
        let startIdx = 0;
        if (groupName) {
            const nodes = Array.from(document.querySelectorAll(`[data-doc-preview][data-doc-group="${CSS.escape(groupName)}"]`));
            // Deduplicate by URL in case both filename link and Preview button share a group
            const seen = new Set();
            gallery = [];
            nodes.forEach((n) => {
                const u = n.dataset.docUrl || '';
                if (!u || seen.has(u)) return;
                seen.add(u);
                gallery.push({
                    url: u,
                    type: n.dataset.docType || 'pdf',
                    name: n.dataset.docName || 'Document',
                    downloadUrl: n.dataset.docDownload || ''
                });
            });
            startIdx = Math.max(0, gallery.findIndex((item) => item.url === url));
        }

        openDocPreview(url, type, name, {
            downloadUrl,
            gallery,
            index: startIdx,
            triggerEl: trigger
        });
    });
});

/** Escape plain text for safe HTML interpolation inside JS templates */
function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/** Floating bottom-left toast notification. type: success|error|warning|info */
function showToast(type, message, timeout = 4200) {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        document.body.appendChild(container);
    }
    const icons = { success: '✔', error: '✕', warning: '!', info: 'ℹ' };
    const toast = document.createElement('div');
    toast.className = 'toast ' + type;
    toast.setAttribute('role', 'status');
    toast.innerHTML = `<strong style="font-size:15px;line-height:1;">${icons[type] || 'ℹ'}</strong><span>${escapeHtml(message)}</span>`;
    container.appendChild(toast);
    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateX(-30px)';
        toast.style.transition = 'all 0.25s cubic-bezier(0.16, 1, 0.3, 1)';
        setTimeout(() => toast.remove(), 250);
    }, timeout);
}

/** Helper for AJAX JSON POSTs */
async function postJSON(url, data) {
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data),
    });
    return res.json();
}

/**
 * Gmail-Style Full-Viewport In-Browser PDF Preview Modal (§4.3)
 * Backward-compatible signature: openDocPreview(url, fileType, fileName, options?)
 * Supports keyboard navigation (Escape, ArrowLeft, ArrowRight), Print,
 * Open in New Tab, Download, and graceful fallback for legacy non-PDF files.
 */
const _pdfViewerState = {
    gallery: [],
    index: 0,
    lastFocus: null,
    keyBound: false
};

function _ensurePdfViewerModal() {
    let overlay = document.getElementById('pdfViewerOverlay');
    if (overlay) return overlay;

    overlay = document.createElement('div');
    overlay.id = 'pdfViewerOverlay';
    overlay.className = 'pdf-viewer-overlay';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-labelledby', 'pdfViewerFilename');
    overlay.innerHTML = `
        <div class="pdf-viewer-toolbar">
            <div class="pdf-viewer-title-group">
                <span class="pdf-viewer-type-pill" id="pdfViewerTypePill">PDF</span>
                <span class="pdf-viewer-filename" id="pdfViewerFilename">Document Preview</span>
                <span class="pdf-viewer-counter" id="pdfViewerCounter" hidden>1 / 1</span>
            </div>
            <div class="pdf-viewer-actions">
                <a class="pdf-viewer-btn" id="pdfViewerNewTab" target="_blank" rel="noopener" title="Open in new browser tab">
                    <i data-lucide="external-link" style="width:15px;height:15px;"></i>
                    <span class="btn-text">Open Tab</span>
                </a>
                <button type="button" class="pdf-viewer-btn" id="pdfViewerPrint" title="Print PDF document">
                    <i data-lucide="printer" style="width:15px;height:15px;"></i>
                    <span class="btn-text">Print</span>
                </button>
                <a class="pdf-viewer-btn primary" id="pdfViewerDownload" download title="Download document">
                    <i data-lucide="download" style="width:15px;height:15px;"></i>
                    <span class="btn-text">Download</span>
                </a>
                <button type="button" class="pdf-viewer-btn icon-only" id="pdfViewerClose" aria-label="Close document preview" title="Close (Esc)">
                    <i data-lucide="x" style="width:18px;height:18px;"></i>
                </button>
            </div>
        </div>
        <div class="pdf-viewer-stage" id="pdfViewerStage">
            <button type="button" class="pdf-viewer-nav prev" id="pdfViewerPrev" aria-label="Previous document" title="Previous (Left Arrow)" hidden>
                <i data-lucide="chevron-left" style="width:22px;height:22px;"></i>
            </button>
            <div class="pdf-viewer-frame-wrap" id="pdfViewerFrameWrap"></div>
            <button type="button" class="pdf-viewer-nav next" id="pdfViewerNext" aria-label="Next document" title="Next (Right Arrow)" hidden>
                <i data-lucide="chevron-right" style="width:22px;height:22px;"></i>
            </button>
        </div>
    `;
    document.body.appendChild(overlay);

    document.getElementById('pdfViewerClose').addEventListener('click', closeDocPreview);
    document.getElementById('pdfViewerStage').addEventListener('click', (e) => {
        if (e.target.id === 'pdfViewerStage') closeDocPreview();
    });
    document.getElementById('pdfViewerPrev').addEventListener('click', () => _stepPdfViewer(-1));
    document.getElementById('pdfViewerNext').addEventListener('click', () => _stepPdfViewer(1));
    document.getElementById('pdfViewerPrint').addEventListener('click', () => {
        const iframe = document.getElementById('pdfViewerIframe');
        if (iframe && iframe.contentWindow) {
            try {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
                return;
            } catch (_) {}
        }
        const cur = _pdfViewerState.gallery[_pdfViewerState.index];
        if (cur && cur.url) window.open(cur.url, '_blank', 'noopener');
    });

    if (!_pdfViewerState.keyBound) {
        _pdfViewerState.keyBound = true;
        document.addEventListener('keydown', (e) => {
            const ov = document.getElementById('pdfViewerOverlay');
            if (!ov || !ov.classList.contains('open')) return;
            if (e.key === 'Escape') {
                e.preventDefault();
                closeDocPreview();
            } else if (e.key === 'ArrowLeft' && _pdfViewerState.gallery.length > 1) {
                e.preventDefault();
                _stepPdfViewer(-1);
            } else if (e.key === 'ArrowRight' && _pdfViewerState.gallery.length > 1) {
                e.preventDefault();
                _stepPdfViewer(1);
            }
        });
    }

    if (typeof lucide !== 'undefined') lucide.createIcons();
    return overlay;
}

function _buildDownloadUrl(url, explicitDownload) {
    if (explicitDownload) return explicitDownload;
    if (url.includes('view_document.php')) {
        return url + (url.includes('?') ? '&' : '?') + 'download=1';
    }
    return url;
}

function _renderPdfViewerItem() {
    const item = _pdfViewerState.gallery[_pdfViewerState.index];
    if (!item) return;

    const cleanTitle = item.name || 'Document Preview';
    const ext = (item.type || (cleanTitle.split('.').pop() || '')).toLowerCase().replace(/[^a-z0-9]/g, '');
    const dlUrl = _buildDownloadUrl(item.url, item.downloadUrl);

    document.getElementById('pdfViewerFilename').textContent = cleanTitle;
    const pill = document.getElementById('pdfViewerTypePill');
    pill.textContent = (ext || 'DOC').toUpperCase();
    pill.style.background = ext === 'pdf' ? '#105430' : '#B84718';

    const isEvaluator = (document.body.dataset.appRole === 'Technical Evaluator');

    const newTabBtn = document.getElementById('pdfViewerNewTab');
    if (isEvaluator) {
        newTabBtn.style.display = 'none';
        newTabBtn.removeAttribute('href');
    } else {
        newTabBtn.style.display = 'inline-flex';
        newTabBtn.href = item.url;
    }

    const dlBtn = document.getElementById('pdfViewerDownload');
    if (isEvaluator) {
        dlBtn.style.display = 'none';
        dlBtn.removeAttribute('href');
        dlBtn.removeAttribute('download');
    } else {
        dlBtn.style.display = 'inline-flex';
        dlBtn.href = dlUrl;
        dlBtn.setAttribute('download', cleanTitle);
    }

    const printBtn = document.getElementById('pdfViewerPrint');
    printBtn.style.display = (!isEvaluator && ext === 'pdf') ? 'inline-flex' : 'none';

    const overlayEl = document.getElementById('pdfViewerOverlay');
    if (overlayEl) {
        overlayEl.oncontextmenu = isEvaluator ? (ev) => { ev.preventDefault(); return false; } : null;
    }

    const total = _pdfViewerState.gallery.length;
    const counter = document.getElementById('pdfViewerCounter');
    const prevBtn = document.getElementById('pdfViewerPrev');
    const nextBtn = document.getElementById('pdfViewerNext');
    if (total > 1) {
        counter.textContent = `${_pdfViewerState.index + 1} of ${total}`;
        counter.hidden = false;
        prevBtn.hidden = false;
        nextBtn.hidden = false;
    } else {
        counter.hidden = true;
        prevBtn.hidden = true;
        nextBtn.hidden = true;
    }

    const wrap = document.getElementById('pdfViewerFrameWrap');
    wrap.innerHTML = `
        <div class="pdf-viewer-loader" id="pdfViewerLoader">
            <div class="pdf-viewer-spinner"></div>
            <span>Rendering ${escapeHtml(cleanTitle)}...</span>
        </div>
    `;
    const hideLoader = () => {
        const l = document.getElementById('pdfViewerLoader');
        if (l) l.remove();
    };

    if (ext === 'pdf') {
        const iframe = document.createElement('iframe');
        iframe.id = 'pdfViewerIframe';
        iframe.title = cleanTitle;
        const hashSuffix = item.url.includes('#')
            ? ''
            : (isEvaluator ? '#view=FitH&toolbar=0&navpanes=0' : '#view=FitH&toolbar=1');
        iframe.src = item.url + hashSuffix;
        iframe.onload = hideLoader;
        wrap.appendChild(iframe);
        setTimeout(hideLoader, 1600);
    } else if (['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(ext)) {
        const img = document.createElement('img');
        img.alt = cleanTitle;
        img.src = item.url;
        img.onload = hideLoader;
        img.onerror = () => {
            hideLoader();
            wrap.innerHTML = `
                <div class="pdf-viewer-fallback">
                    <i data-lucide="alert-circle" style="width:42px;height:42px;color:#FDBA74;"></i>
                    <h3>Unable to Load Image</h3>
                    <p>This legacy image attachment could not be rendered inline.${isEvaluator ? '' : ' Download it to inspect locally.'}</p>
                    ${isEvaluator ? '' : `<a class="pdf-viewer-btn primary" href="${escapeHtml(dlUrl)}" download="${escapeHtml(cleanTitle)}">Download File</a>`}
                </div>`;
            if (typeof lucide !== 'undefined') lucide.createIcons();
        };
        wrap.appendChild(img);
    } else {
        hideLoader();
        wrap.innerHTML = `
            <div class="pdf-viewer-fallback">
                <i data-lucide="file-warning" style="width:44px;height:44px;color:#FDBA74;"></i>
                <h3>Legacy .${escapeHtml(ext.toUpperCase() || 'FILE')} Attachment</h3>
                <p>
                    Uploaded before the ZPPSU-IPO <strong>PDF-only</strong> document standard took effect.
                    ${isEvaluator ? 'Downloads are disabled for Technical Evaluators to protect applicant copyright.' : 'In-browser preview is only available for PDF files and images; download this legacy file to inspect it locally.'}
                </p>
                ${isEvaluator ? '' : `<a class="pdf-viewer-btn primary" href="${escapeHtml(dlUrl)}" download="${escapeHtml(cleanTitle)}" style="display:inline-flex;">
                    <i data-lucide="download" style="width:15px;height:15px;"></i>
                    Download Legacy File
                </a>`}
            </div>`;
        if (typeof lucide !== 'undefined') lucide.createIcons();
    }
}

function _stepPdfViewer(delta) {
    const len = _pdfViewerState.gallery.length;
    if (len <= 1) return;
    _pdfViewerState.index = (_pdfViewerState.index + delta + len) % len;
    _renderPdfViewerItem();
}

function openDocPreview(url, fileType, fileName, options = {}) {
    const overlay = _ensurePdfViewerModal();
    _pdfViewerState.lastFocus = options.triggerEl || document.activeElement;

    if (Array.isArray(options.gallery) && options.gallery.length > 0) {
        _pdfViewerState.gallery = options.gallery;
        _pdfViewerState.index = Math.max(0, Math.min(options.index || 0, options.gallery.length - 1));
    } else {
        _pdfViewerState.gallery = [{
            url: url,
            type: fileType || '',
            name: fileName || 'Document Preview',
            downloadUrl: options.downloadUrl || ''
        }];
        _pdfViewerState.index = 0;
    }

    document.body.style.overflow = 'hidden';
    overlay.classList.add('open');
    _renderPdfViewerItem();

    const closeBtn = document.getElementById('pdfViewerClose');
    if (closeBtn) closeBtn.focus();
}

function closeDocPreview() {
    const overlay = document.getElementById('pdfViewerOverlay');
    if (!overlay) return;
    overlay.classList.remove('open');
    document.body.style.overflow = '';
    const wrap = document.getElementById('pdfViewerFrameWrap');
    if (wrap) wrap.innerHTML = '';
    if (_pdfViewerState.lastFocus && typeof _pdfViewerState.lastFocus.focus === 'function') {
        try { _pdfViewerState.lastFocus.focus(); } catch (_) {}
    }
    _pdfViewerState.lastFocus = null;
}

// ---- 18. Dossier Scroll-Spy TOC & 1-Click Copy Tracking Code ----
document.addEventListener('DOMContentLoaded', function () {
    // 1-click copy tracking code
    document.querySelectorAll('[data-copy-text]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const text = btn.getAttribute('data-copy-text') || '';
            if (!text) return;
            const finish = function () {
                const labelEl = btn.querySelector('[data-copy-label]');
                const orig = labelEl ? labelEl.textContent : text;
                btn.classList.add('copied');
                if (labelEl) labelEl.textContent = 'Copied ' + text;
                setTimeout(function () {
                    btn.classList.remove('copied');
                    if (labelEl) labelEl.textContent = orig;
                }, 1600);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(finish).catch(finish);
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); } catch (_) {}
                document.body.removeChild(ta);
                finish();
            }
        });
    });

    // Scroll-spy for dossier sticky TOC & mobile jump pills
    const tocLinks = Array.from(document.querySelectorAll('[data-dossier-toc] a[href^="#"]'));
    if (!tocLinks.length) return;
    const sectionMap = new Map();
    tocLinks.forEach(function (a) {
        const id = a.getAttribute('href').slice(1);
        const sec = document.getElementById(id);
        if (sec) {
            if (!sectionMap.has(id)) sectionMap.set(id, { el: sec, links: [] });
            sectionMap.get(id).links.push(a);
        }
    });
    const setActive = function (activeId) {
        sectionMap.forEach(function (entry, id) {
            entry.links.forEach(function (a) {
                a.classList.toggle('is-active', id === activeId);
                if (id === activeId) a.setAttribute('aria-current', 'location');
                else a.removeAttribute('aria-current');
            });
        });
    };
    const firstKey = sectionMap.keys().next().value;
    if (firstKey) setActive(firstKey);

    if ('IntersectionObserver' in window) {
        const io = new IntersectionObserver(function (entries) {
            const visible = entries.filter(function (e) { return e.isIntersecting; });
            if (visible.length) {
                visible.sort(function (a, b) { return a.boundingClientRect.top - b.boundingClientRect.top; });
                setActive(visible[0].target.id);
            }
        }, { rootMargin: '-90px 0px -58% 0px', threshold: 0.01 });
        sectionMap.forEach(function (entry) { io.observe(entry.el); });
    }
});

// ---- 19. 4-Step Submit Application Modal Wizard (Applicant) ----
document.addEventListener('DOMContentLoaded', function () {
    const overlay = document.getElementById('submitAppModal');
    if (!overlay) return;

    const form = document.getElementById('wizApplicationForm');
    const bodyEl = document.getElementById('wizBody');
    const stepCounterEl = document.getElementById('wizStepCounter');
    const progressBarEl = document.getElementById('wizProgressBar');
    const progressFillEl = document.getElementById('wizProgressFill');
    const liveRegionEl = document.getElementById('wizLiveRegion');
    const draftBadgeEl = document.getElementById('wizDraftBadge');
    const clearDraftBtn = document.getElementById('wizClearDraftBtn');
    const closeBtn = document.getElementById('wizCloseBtn');
    const cancelBtn = document.getElementById('wizCancelBtn');
    const backBtn = document.getElementById('wizBackBtn');
    const nextBtn = document.getElementById('wizNextBtn');
    const submitBtn = document.getElementById('wizSubmitBtn');
    const footerHintEl = document.getElementById('wizFooterHint');
    const stepAlertEl = document.getElementById('wizStepAlert');
    const stepAlertTextEl = document.getElementById('wizStepAlertText');
    const dismissBarEl = document.getElementById('wizDismissBar');
    const keepEditingBtn = document.getElementById('wizKeepEditingBtn');
    const closeKeepDraftBtn = document.getElementById('wizCloseKeepDraftBtn');
    const discardCloseBtn = document.getElementById('wizDiscardCloseBtn');

    const typeSelect = document.getElementById('wiz_type_id');
    const catCards = Array.from(overlay.querySelectorAll('.wiz-cat-card'));
    const otherWrap = document.getElementById('wizOtherCategoryWrap');
    const customCatInput = document.getElementById('wiz_custom_category');
    const titleInput = document.getElementById('wiz_title');
    const titleCounter = document.getElementById('wizTitleCounter');
    const addCoAuthorBtn = document.getElementById('wizAddCoAuthorBtn');
    const coAuthorsContainer = document.getElementById('wizCoAuthorsContainer');

    const step2TagEl = document.getElementById('wizStep2Tag');
    const step2HeadingEl = document.getElementById('wizStep2Heading');
    const step2SubEl = document.getElementById('wizStep2Sub');
    const catPanels = Array.from(overlay.querySelectorAll('.wiz-cat-panel'));
    const patentDiscSelect = document.getElementById('wiz_patent_prior_disclosure');
    const patentDiscWrap = document.getElementById('wizPatentDiscDetailsWrap');

    const dropzone = document.getElementById('wizDropzone');
    const fileInput = document.getElementById('wiz_documents');
    const fileErrorEl = document.getElementById('wizFileError');
    const fileListEl = document.getElementById('wizFileList');
    const checklistHeadingEl = document.getElementById('wizChecklistHeading');
    const checklistLists = Array.from(overlay.querySelectorAll('[data-wiz-checklist]'));

    const reviewOverviewEl = document.getElementById('wizReviewOverview');
    const reviewDisclosureEl = document.getElementById('wizReviewDisclosure');
    const reviewFilesEl = document.getElementById('wizReviewFiles');
    const attestCheckbox = document.getElementById('wiz_attestation');

    const panes = Array.from(overlay.querySelectorAll('.wiz-pane'));
    const stepItems = Array.from(overlay.querySelectorAll('.wiz-step-item'));

    const userId = overlay.dataset.userId || '0';
    const maxMb = parseInt(overlay.dataset.maxMb || '10', 10) || 10;
    const maxBytes = maxMb * 1024 * 1024;
    const primaryAuthor = overlay.dataset.primaryAuthor || 'Applicant';
    const draftKey = 'zppsu_ipo_submit_draft_u' + userId;
    const hasServerErrors = overlay.dataset.hasServerErrors === '1';
    const autoOpen = overlay.dataset.autoOpen === '1';
    const originalDocTitle = document.title;

    const STEP_NAMES = {
        1: 'Category & Title',
        2: 'Technical Disclosure',
        3: 'Documents',
        4: 'Review & Submit'
    };
    const STEP_NEXT_HINTS = {
        1: 'Next: Filing Form',
        2: 'Next: Documents',
        3: 'Next: Review & Submit',
        4: 'Ready to submit'
    };
    const CATEGORY_BANNERS = {
        'Patent': { tag: 'PT', title: 'Patent Technical Disclosure', sub: 'Novelty, inventive step, claims, and industrial applicability' },
        'Utility Model': { tag: 'UM', title: 'Utility Model Technical Disclosure', sub: 'Practical apparatus configuration and operational benefit' },
        'Industrial Design': { tag: 'ID', title: 'Industrial Design Specification', sub: 'Ornamental contours, aesthetic appearance, and 7 standard views' },
        'Trademark': { tag: 'TM', title: 'Trademark & Brand Representation', sub: 'Mark type, color claims, and Nice goods/services listing' },
        'Copyright': { tag: 'CR', title: 'Copyright Deposit & Authorship', sub: 'Work classification, creation date, authors, and specimen' },
        'Others': { tag: 'OT', title: 'Custom IP Disclosure', sub: 'Detailed scope and distinctive features for IPO classification' }
    };

    // Snapshot initial values for dirty detection (skip radios/checkboxes which use .checked)
    const defaultValues = {};
    function snapshotDefaults() {
        form.querySelectorAll('input[name], textarea[name], select[name]').forEach(function (el) {
            if (el.type === 'file' || el.type === 'radio' || el.type === 'checkbox' || el.name === 'csrf_token' || el.name.endsWith('[]')) return;
            defaultValues[el.name] = (el.value || '').trim();
        });
    }
    snapshotDefaults();

    let currentStep = 1;
    let highestUnlocked = hasServerErrors ? 3 : 1;
    let queuedFiles = [];
    let lastTriggerEl = null;
    let saveTimer = null;

    if (overlay.dataset.clearDraft === '1') {
        try { sessionStorage.removeItem(draftKey); } catch (_) {}
    }

    function getSelectedCategoryName() {
        if (!typeSelect || typeSelect.selectedIndex < 0) return '';
        const opt = typeSelect.options[typeSelect.selectedIndex];
        return opt ? (opt.getAttribute('data-name') || '').trim() : '';
    }

    function formatBytes(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function setFieldError(key, msg, controlEl) {
        const errEl = overlay.querySelector('[data-err-for="' + key + '"]');
        if (errEl) errEl.textContent = msg || '';
        if (controlEl) controlEl.classList.toggle('is-invalid', Boolean(msg));
    }

    function clearStepErrors(stepNum) {
        const pane = overlay.querySelector('.wiz-pane[data-wiz-step="' + stepNum + '"]');
        if (pane) {
            pane.querySelectorAll('.wiz-field-error').forEach(function (e) {
                e.textContent = '';
            });
            pane.querySelectorAll('.is-invalid').forEach(function (c) { c.classList.remove('is-invalid'); });
        }
        if (stepAlertEl) stepAlertEl.hidden = true;
        const alertList = document.getElementById('wizStepAlertList');
        if (alertList) alertList.innerHTML = '';
    }

    function updateTitleCounter() {
        if (!titleInput || !titleCounter) return;
        const raw = titleInput.value || '';
        const len = raw.length;
        const trimmedLen = raw.trim().length;
        if (len >= 240) {
            titleCounter.textContent = len + ' / 255';
            titleCounter.className = 'field-counter danger';
        } else if (len >= 210) {
            titleCounter.textContent = len + ' / 255';
            titleCounter.className = 'field-counter warning';
        } else if (trimmedLen >= 5) {
            titleCounter.textContent = 'Ready · ' + len + ' / 255';
            titleCounter.className = 'field-counter is-ready';
        } else if (trimmedLen > 0) {
            titleCounter.textContent = 'Min. 5 chars · ' + len + ' / 255';
            titleCounter.className = 'field-counter';
        } else {
            titleCounter.textContent = '0 / 255';
            titleCounter.className = 'field-counter';
        }
    }

    function updatePatentDisclosureOpacity() {
        if (patentDiscSelect && patentDiscWrap) {
            const isPrior = (patentDiscSelect.value || '').indexOf('No prior') === -1;
            patentDiscWrap.style.opacity = isPrior ? '1' : '0.68';
            const reqStar = document.getElementById('wizPatentDiscReq');
            if (reqStar) reqStar.hidden = !isPrior;
            if (!isPrior) {
                setFieldError('wiz_patent_prior_disclosure_details', '', document.getElementById('wiz_patent_prior_disclosure_details'));
            }
        }
        const crPubSel = document.getElementById('wiz_cr_publication_status');
        const crPubWrap = document.getElementById('wizCrPubDetailsWrap');
        if (crPubSel && crPubWrap) {
            const isPub = (crPubSel.value || '').indexOf('Published Work') === 0;
            crPubWrap.style.opacity = isPub ? '1' : '0.68';
            const crReqStar = document.getElementById('wizCrPubReq');
            if (crReqStar) crReqStar.hidden = !isPub;
            if (!isPub) {
                setFieldError('wiz_cr_first_publication_details', '', document.getElementById('wiz_cr_first_publication_details'));
            }
        }
    }

    function syncCategoryUI(focusCustom) {
        const catId = typeSelect ? String(typeSelect.value || '') : '';
        const catName = getSelectedCategoryName();
        const selOpt = (typeSelect && typeSelect.selectedIndex >= 0) ? typeSelect.options[typeSelect.selectedIndex] : null;

        catCards.forEach(function (card) {
            const selected = catId !== '' && card.dataset.catId === catId;
            card.classList.toggle('is-selected', selected);
            card.setAttribute('aria-checked', selected ? 'true' : 'false');
        });

        // Update inline Application Category preview strip below the dropdown
        const catPreview = document.getElementById('wizCatPreview');
        if (catPreview) {
            if (catId !== '' && catName !== '' && selOpt) {
                const pTitle = document.getElementById('wizCatPreviewTitle');
                const pDesc = document.getElementById('wizCatPreviewDesc');
                const pTerm = document.getElementById('wizCatPreviewTerm');
                if (pTitle) pTitle.textContent = catName;
                const descTxt = selOpt.getAttribute('data-desc') || '';
                const reqTxt = selOpt.getAttribute('data-req') || '';
                if (pDesc) pDesc.textContent = descTxt + (reqTxt ? ' · Typical deliverables: ' + reqTxt : '');
                if (pTerm) pTerm.textContent = selOpt.getAttribute('data-term') || 'IPO review';
                catPreview.hidden = false;
            } else {
                catPreview.hidden = true;
            }
        }

        if (otherWrap) {
            otherWrap.style.display = catName === 'Others' ? 'block' : 'none';
            if (catName === 'Others' && focusCustom && customCatInput) {
                setTimeout(function () { customCatInput.focus(); }, 60);
            }
        }

        // Step 2 panels & banner
        catPanels.forEach(function (panel) {
            panel.hidden = panel.dataset.wizPanel !== catName;
        });
        const banner = CATEGORY_BANNERS[catName] || {
            tag: '02',
            title: 'Technical Disclosure',
            sub: 'Select a category in Step 1 to load category questions.'
        };
        if (step2TagEl) step2TagEl.textContent = banner.tag;
        if (step2HeadingEl) {
            const customLabel = (catName === 'Others' && customCatInput && customCatInput.value.trim())
                ? customCatInput.value.trim() + ' — Technical Disclosure'
                : banner.title;
            step2HeadingEl.textContent = customLabel;
        }
        if (step2SubEl) step2SubEl.textContent = banner.sub;

        // Step 3 checklist
        let matchedChecklist = false;
        checklistLists.forEach(function (ul) {
            const key = ul.dataset.wizChecklist;
            if (key === catName && catName !== '') {
                ul.hidden = false;
                matchedChecklist = true;
            } else {
                ul.hidden = true;
            }
        });
        if (!matchedChecklist) {
            const def = overlay.querySelector('[data-wiz-checklist="default"]');
            if (def) def.hidden = false;
            if (checklistHeadingEl) checklistHeadingEl.textContent = 'Recommended PDF Deliverables';
        } else if (checklistHeadingEl) {
            checklistHeadingEl.textContent = catName + ' — Recommended PDF Deliverables';
        }
        if (window.IPOPHLWizard && typeof window.IPOPHLWizard.syncCategory === 'function') {
            window.IPOPHLWizard.syncCategory(catName);
        }
    }

    const coAuthorColsEl = document.getElementById('wizCoAuthorCols');
    const coAuthorEmptyEl = document.getElementById('wizCoAuthorEmpty');
    const fileSummaryEl = document.getElementById('wizFileSummary');
    const fileSummaryTextEl = document.getElementById('wizFileSummaryText');
    const addMoreFilesBtn = document.getElementById('wizAddMoreFilesBtn');

    function updateCoAuthorRowPreview(row) {
        if (!row) return;
        let prev = row.querySelector('.wiz-coauthor-preview');
        if (!prev) {
            prev = document.createElement('div');
            prev.className = 'wiz-coauthor-preview';
            row.appendChild(prev);
        }
        const l = (row.querySelector('input[name="co_last[]"]')?.value || '').trim().toUpperCase();
        const f = (row.querySelector('input[name="co_first[]"]')?.value || '').trim().toUpperCase();
        const m = (row.querySelector('input[name="co_mi[]"]')?.value || '').trim().toUpperCase().replace(/[^A-Z]/g, '').slice(0, 2);
        if (l && f) {
            prev.textContent = 'Indexed as: ' + l + ', ' + f + (m ? ' ' + m + '.' : '');
        } else {
            prev.textContent = '';
        }
    }

    function syncCoAuthorsUI() {
        const rows = coAuthorsContainer ? Array.from(coAuthorsContainer.querySelectorAll('.wiz-coauthor-row')) : [];
        const hasRows = rows.length > 0;
        if (coAuthorColsEl) coAuthorColsEl.hidden = !hasRows;
        if (coAuthorEmptyEl) coAuthorEmptyEl.hidden = hasRows;
        rows.forEach(updateCoAuthorRowPreview);
    }

    function createCoAuthorRow(last, first, mi) {
        const row = document.createElement('div');
        row.className = 'wiz-coauthor-row';

        const mkInput = function (name, placeholder, ariaLabel, val, maxLen) {
            const inp = document.createElement('input');
            inp.type = 'text';
            inp.name = name;
            inp.className = 'form-control uppercase-input';
            inp.setAttribute('data-uppercase', '');
            inp.placeholder = placeholder;
            inp.setAttribute('aria-label', ariaLabel);
            inp.maxLength = maxLen;
            inp.value = (val || '').toUpperCase();
            return inp;
        };

        row.appendChild(mkInput('co_last[]', 'FAMILY NAME', 'Co-author family name', last, 100));
        row.appendChild(mkInput('co_first[]', 'FIRST NAME', 'Co-author first name', first, 100));
        row.appendChild(mkInput('co_mi[]', 'M.I.', 'Co-author middle initial', mi, 3));

        const rmBtn = document.createElement('button');
        rmBtn.type = 'button';
        rmBtn.className = 'btn btn-outline btn-sm wiz-remove-coauthor';
        rmBtn.title = 'Remove co-author';
        rmBtn.setAttribute('aria-label', 'Remove co-author');
        rmBtn.textContent = '×';
        row.appendChild(rmBtn);

        updateCoAuthorRowPreview(row);
        return row;
    }

    function isDirty() {
        if (queuedFiles.length > 0) return true;
        if (typeSelect && typeSelect.value !== '') return true;
        if (titleInput && titleInput.value.trim() !== '') return true;
        if (customCatInput && customCatInput.value.trim() !== '') return true;
        const coInputs = coAuthorsContainer ? Array.from(coAuthorsContainer.querySelectorAll('input')) : [];
        if (coInputs.some(function (i) { return i.value.trim() !== ''; })) return true;

        const fields = form.querySelectorAll('input[name], textarea[name]');
        for (let i = 0; i < fields.length; i++) {
            const el = fields[i];
            if (el.type === 'file' || el.type === 'hidden' || el.type === 'radio' || el.type === 'checkbox' || el.name === 'csrf_token' || el.name.endsWith('[]')) continue;
            const def = defaultValues[el.name] || '';
            if (el.value.trim() !== '' && el.value.trim() !== def.trim()) return true;
        }
        return false;
    }

    function updateDraftIndicators(hasSaved) {
        if (draftBadgeEl) draftBadgeEl.hidden = !hasSaved;
        if (clearDraftBtn) clearDraftBtn.hidden = !hasSaved;
    }

    function saveDraft() {
        const dirty = isDirty();
        if (!dirty) {
            try { sessionStorage.removeItem(draftKey); } catch (_) {}
            updateDraftIndicators(false);
            return;
        }
        const data = { fields: {}, coAuthors: [], ipophl: null };
        form.querySelectorAll('input[name], textarea[name], select[name]').forEach(function (el) {
            if (el.type === 'file' || el.type === 'radio' || el.type === 'checkbox' || el.name === 'csrf_token' || el.name.endsWith('[]')) return;
            data.fields[el.name] = el.value;
        });
        if (window.IPOPHLWizard && typeof window.IPOPHLWizard.serializeExtra === 'function') {
            data.ipophl = window.IPOPHLWizard.serializeExtra();
        }
        if (coAuthorsContainer) {
            coAuthorsContainer.querySelectorAll('.wiz-coauthor-row').forEach(function (row) {
                const l = row.querySelector('input[name="co_last[]"]')?.value || '';
                const f = row.querySelector('input[name="co_first[]"]')?.value || '';
                const m = row.querySelector('input[name="co_mi[]"]')?.value || '';
                if (l.trim() || f.trim() || m.trim()) {
                    data.coAuthors.push([l, f, m]);
                }
            });
        }
        try {
            sessionStorage.setItem(draftKey, JSON.stringify(data));
            updateDraftIndicators(true);
        } catch (_) {}
    }

    function scheduleDraftSave() {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(saveDraft, 220);
    }

    function restoreDraft() {
        if (hasServerErrors) return;
        let raw = null;
        try { raw = sessionStorage.getItem(draftKey); } catch (_) {}
        if (!raw) {
            updateDraftIndicators(false);
            return;
        }
        try {
            const data = JSON.parse(raw);
            if (data && data.fields) {
                Object.keys(data.fields).forEach(function (name) {
                    const el = form.querySelector('[name="' + CSS.escape(name) + '"]');
                    if (el && el.type !== 'file' && el.type !== 'radio' && el.type !== 'checkbox' && name !== 'csrf_token') {
                        el.value = data.fields[name];
                    }
                });
            }
            if (data && data.ipophl && window.IPOPHLWizard && typeof window.IPOPHLWizard.restoreExtra === 'function') {
                window.IPOPHLWizard.restoreExtra(data.ipophl);
            }
            if (coAuthorsContainer && Array.isArray(data.coAuthors)) {
                coAuthorsContainer.innerHTML = '';
                data.coAuthors.forEach(function (triple) {
                    coAuthorsContainer.appendChild(createCoAuthorRow(triple[0], triple[1], triple[2]));
                });
            }
            syncCoAuthorsUI();
            const stillDirty = isDirty();
            if (!stillDirty) {
                try { sessionStorage.removeItem(draftKey); } catch (_) {}
            }
            updateDraftIndicators(stillDirty);
        } catch (_) {
            try { sessionStorage.removeItem(draftKey); } catch (__) {}
        }
    }

    function resetWizardForm() {
        form.reset();
        Object.keys(defaultValues).forEach(function (name) {
            const el = form.querySelector('[name="' + CSS.escape(name) + '"]');
            if (el && el.type !== 'file' && el.type !== 'radio' && el.type !== 'checkbox' && name !== 'csrf_token') {
                el.value = defaultValues[name];
            }
        });
        if (window.IPOPHLWizard && typeof window.IPOPHLWizard.reset === 'function') {
            window.IPOPHLWizard.reset();
        }
        if (typeSelect) typeSelect.value = '';
        if (coAuthorsContainer) coAuthorsContainer.innerHTML = '';
        syncCoAuthorsUI();
        queuedFiles = [];
        syncFileInput();
        renderFileList();
        if (fileErrorEl) fileErrorEl.textContent = '';
        if (attestCheckbox) attestCheckbox.checked = false;
        [1, 2, 3, 4].forEach(clearStepErrors);
        const srvErr = document.getElementById('wizServerErrors');
        if (srvErr) srvErr.remove();
        highestUnlocked = 1;
        syncCategoryUI(false);
        updateTitleCounter();
        updatePatentDisclosureOpacity();
        try { sessionStorage.removeItem(draftKey); } catch (_) {}
        updateDraftIndicators(false);
        goToStep(1, false);
    }

    function syncFileInput() {
        if (!fileInput || typeof DataTransfer === 'undefined') return;
        const dt = new DataTransfer();
        queuedFiles.forEach(function (f) { dt.items.add(f); });
        fileInput.files = dt.files;
    }

    function renderFileList() {
        if (!fileListEl) return;
        fileListEl.innerHTML = '';
        if (!queuedFiles.length) {
            fileListEl.hidden = true;
            if (fileSummaryEl) fileSummaryEl.hidden = true;
            if (window.IPOPHLWizard && typeof window.IPOPHLWizard.onFilesChanged === 'function') {
                window.IPOPHLWizard.onFilesChanged(0);
            }
            return;
        }
        fileListEl.hidden = false;
        if (fileSummaryEl && fileSummaryTextEl) {
            const totalSize = queuedFiles.reduce(function (acc, f) { return acc + (f.size || 0); }, 0);
            const docxCnt = queuedFiles.filter(function (f) { return (f.name || '').toLowerCase().endsWith('.docx'); }).length;
            const fileLabel = queuedFiles.length === 1 ? '1 file ready' : queuedFiles.length + ' files ready';
            const convHint = docxCnt > 0 ? ' (' + docxCnt + ' DOCX → PDF)' : '';
            fileSummaryTextEl.textContent = fileLabel + convHint + ' · ' + formatBytes(totalSize) + ' total';
            fileSummaryEl.hidden = false;
        }
        if (window.IPOPHLWizard && typeof window.IPOPHLWizard.onFilesChanged === 'function') {
            window.IPOPHLWizard.onFilesChanged(queuedFiles.length);
        }
        queuedFiles.forEach(function (file, idx) {
            const isDocx = (file.name || '').toLowerCase().endsWith('.docx');
            const item = document.createElement('div');
            item.className = 'wiz-file-item';

            const info = document.createElement('div');
            info.className = 'wiz-file-info';

            const badge = document.createElement('span');
            badge.className = 'wiz-file-badge';
            badge.textContent = isDocx ? 'DOCX → PDF' : 'PDF';
            if (isDocx) {
                badge.title = 'Automatically converted to PDF upon submission';
            }

            const nameEl = document.createElement('span');
            nameEl.className = 'wiz-file-name';
            nameEl.textContent = file.name;
            nameEl.title = file.name;

            const sizeEl = document.createElement('span');
            sizeEl.className = 'wiz-file-size';
            sizeEl.textContent = formatBytes(file.size);

            info.appendChild(badge);
            info.appendChild(nameEl);
            info.appendChild(sizeEl);

            const rmBtn = document.createElement('button');
            rmBtn.type = 'button';
            rmBtn.className = 'btn btn-outline btn-sm';
            rmBtn.setAttribute('aria-label', 'Remove ' + file.name);
            rmBtn.title = 'Remove file';
            rmBtn.textContent = '×';
            rmBtn.addEventListener('click', function () {
                queuedFiles.splice(idx, 1);
                syncFileInput();
                renderFileList();
                if (fileErrorEl) fileErrorEl.textContent = '';
            });

            item.appendChild(info);
            item.appendChild(rmBtn);
            fileListEl.appendChild(item);
        });
    }

    function isAllowedApplicantDoc(file) {
        const nameLower = (file.name || '').toLowerCase();
        const t = (file.type || '').toLowerCase();
        if (nameLower.endsWith('.pdf')) {
            return !t || t === 'application/pdf' || t === 'application/x-pdf';
        }
        if (nameLower.endsWith('.docx')) {
            return !t
                || t === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
                || t === 'application/zip'
                || t === 'application/x-zip-compressed'
                || t === 'application/octet-stream';
        }
        return false;
    }

    function addFiles(incoming) {
        if (!incoming || !incoming.length) return;
        const rejected = [];
        Array.from(incoming).forEach(function (file) {
            if (!isAllowedApplicantDoc(file)) {
                rejected.push(file.name + ' (only .pdf or .docx files are accepted)');
                return;
            }
            if (file.size > maxBytes) {
                rejected.push(file.name + ' (exceeds ' + maxMb + ' MB limit)');
                return;
            }
            const dup = queuedFiles.some(function (q) { return q.name === file.name && q.size === file.size; });
            if (!dup) queuedFiles.push(file);
        });
        syncFileInput();
        renderFileList();
        if (dropzone && queuedFiles.length > 0 && !rejected.length) {
            dropzone.classList.remove('is-invalid');
        }
        if (fileErrorEl) {
            fileErrorEl.textContent = rejected.length
                ? 'Blocked file(s): ' + rejected.join('; ') + '.'
                : '';
        }
    }

    function appendSummaryRow(dl, label, value, isMuted) {
        const row = document.createElement('div');
        row.className = 'dossier-summary-row';
        const dt = document.createElement('dt');
        dt.textContent = label;
        const dd = document.createElement('dd');
        dd.textContent = value;
        dd.style.whiteSpace = 'pre-wrap';
        dd.style.fontSize = '13px';
        if (isMuted) dd.style.color = 'var(--color-text-muted)';
        row.appendChild(dt);
        row.appendChild(dd);
        dl.appendChild(row);
    }

    function populateReview() {
        const catName = getSelectedCategoryName();
        const catDisplay = (catName === 'Others' && customCatInput && customCatInput.value.trim())
            ? 'Others — ' + customCatInput.value.trim()
            : (catName || '—');

        if (reviewOverviewEl) {
            reviewOverviewEl.innerHTML = '';
            appendSummaryRow(reviewOverviewEl, 'IP Category', catDisplay, false);
            appendSummaryRow(reviewOverviewEl, 'Title of Work', (titleInput && titleInput.value.trim()) || '—', false);
            appendSummaryRow(reviewOverviewEl, 'Primary Author', primaryAuthor, false);

            const coList = [];
            if (coAuthorsContainer) {
                coAuthorsContainer.querySelectorAll('.wiz-coauthor-row').forEach(function (row) {
                    const l = (row.querySelector('input[name="co_last[]"]')?.value || '').trim().toUpperCase();
                    const f = (row.querySelector('input[name="co_first[]"]')?.value || '').trim().toUpperCase();
                    const m = (row.querySelector('input[name="co_mi[]"]')?.value || '').trim().toUpperCase().replace(/\.+$/, '');
                    if (l && f) coList.push(l + ', ' + f + (m ? ' ' + m + '.' : ''));
                });
            }
            appendSummaryRow(
                reviewOverviewEl,
                'Co-Authors',
                coList.length ? coList.join('; ') : 'None (sole applicant)',
                !coList.length
            );
        }

        if (reviewDisclosureEl) {
            reviewDisclosureEl.innerHTML = '';
            const handledOfficial = window.IPOPHLWizard
                && typeof window.IPOPHLWizard.populateReview === 'function'
                && window.IPOPHLWizard.populateReview(catName, reviewDisclosureEl, appendSummaryRow);
            let count = handledOfficial ? reviewDisclosureEl.children.length : 0;
            if (!handledOfficial) {
                const activePanel = overlay.querySelector('.wiz-cat-panel[data-wiz-panel="' + CSS.escape(catName) + '"]');
                if (activePanel) {
                    activePanel.querySelectorAll('[data-review-label]').forEach(function (el) {
                        const val = (el.value || '').trim();
                        if (!val) return;
                        const display = val.length > 260 ? val.slice(0, 260) + '…' : val;
                        appendSummaryRow(reviewDisclosureEl, el.getAttribute('data-review-label'), display, false);
                        count++;
                    });
                }
            }
            const supp = document.getElementById('wiz_description');
            if (supp && supp.value.trim()) {
                const sv = supp.value.trim();
                appendSummaryRow(reviewDisclosureEl, 'Supplemental Notes', sv.length > 260 ? sv.slice(0, 260) + '…' : sv, false);
                count++;
            }
            if (count === 0) {
                appendSummaryRow(reviewDisclosureEl, 'Disclosure', 'No disclosure entries recorded yet.', true);
            }
        }

        if (reviewFilesEl) {
            reviewFilesEl.innerHTML = '';
            if (queuedFiles.length) {
                const lines = queuedFiles.map(function (f, i) {
                    const isDocx = (f.name || '').toLowerCase().endsWith('.docx');
                    return (i + 1) + '. ' + f.name + ' (' + formatBytes(f.size) + ')' + (isDocx ? ' — auto-converted to PDF' : '');
                }).join('\n');
                appendSummaryRow(reviewFilesEl, queuedFiles.length + ' Document(s)', lines, false);
            } else {
                appendSummaryRow(
                    reviewFilesEl,
                    'Attachments',
                    'No document attached yet — return to Step 3 to upload at least one PDF or Word (.docx) file.',
                    true
                );
            }
        }
    }

    function validateStep(stepNum) {
        clearStepErrors(stepNum);
        let firstInvalid = null;
        const messages = [];

        const markErr = function (key, msg, el) {
            setFieldError(key, msg, el);
            messages.push(msg);
            if (!firstInvalid && el) firstInvalid = el;
        };

        if (stepNum === 1) {
            const catName = getSelectedCategoryName();
            if (!typeSelect || !typeSelect.value) {
                markErr('wiz_type_id', 'Please select an application category.', typeSelect || catCards[0] || null);
            }
            if (catName === 'Others' && customCatInput) {
                const cv = customCatInput.value.trim();
                if (cv === '') {
                    markErr('wiz_custom_category', 'Please specify your custom IP category.', customCatInput);
                } else if (cv.length < 3) {
                    markErr('wiz_custom_category', 'Custom IP category must be at least 3 characters.', customCatInput);
                } else if (cv.length > 150) {
                    markErr('wiz_custom_category', 'Custom IP category must be 150 characters or fewer.', customCatInput);
                }
            }
            const tv = titleInput ? titleInput.value.trim() : '';
            if (tv === '') {
                markErr('wiz_title', 'Please enter a formal title for your work or invention.', titleInput);
            } else if (tv.length < 5) {
                markErr('wiz_title', 'Title must be at least 5 characters long.', titleInput);
            } else if (tv.length > 255) {
                markErr('wiz_title', 'Title must be 255 characters or fewer.', titleInput);
            }
            if (coAuthorsContainer) {
                const rows = Array.from(coAuthorsContainer.querySelectorAll('.wiz-coauthor-row'));
                for (let i = 0; i < rows.length; i++) {
                    const l = rows[i].querySelector('input[name="co_last[]"]');
                    const f = rows[i].querySelector('input[name="co_first[]"]');
                    const m = rows[i].querySelector('input[name="co_mi[]"]');
                    const hasL = l && l.value.trim() !== '';
                    const hasF = f && f.value.trim() !== '';
                    const hasM = m && m.value.trim() !== '';
                    if ((hasL || hasF || hasM) && (!hasL || !hasF)) {
                        if (!hasL && l) l.classList.add('is-invalid');
                        if (!hasF && f) f.classList.add('is-invalid');
                        markErr('wiz_coauthors', 'Co-Author row #' + (i + 1) + ': enter both Family Name and First Name.', !hasL ? l : f);
                        break;
                    }
                }
            }
        } else if (stepNum === 2) {
            const catName = getSelectedCategoryName();
            if (!catName) {
                markErr('wiz_type_id', 'Select an application category in Step 1 first.', typeSelect);
            } else if (window.IPOPHLWizard && typeof window.IPOPHLWizard.validateStep === 'function' && window.IPOPHLWizard.validateStep(2, catName, markErr)) {
                // Handled by official IPOPHL form validator (Copyright / UM / Form 300)
            } else {
                const activePanel = overlay.querySelector('.wiz-cat-panel[data-wiz-panel="' + CSS.escape(catName) + '"]');
                if (activePanel) {
                    activePanel.querySelectorAll('[data-wiz-req="1"]').forEach(function (el) {
                        const val = (el.value || '').trim();
                        const lbl = el.getAttribute('data-review-label') || 'This field';
                        if (val === '') {
                            markErr(el.id, lbl + ' is required before continuing.', el);
                        } else if (el.tagName === 'TEXTAREA' && val.length < 10) {
                            markErr(el.id, lbl + ' must be at least 10 characters.', el);
                        } else if (el.id === 'wiz_cr_creation_year') {
                            const ym = val.match(/\b(19\d{2}|20\d{2})\b/);
                            const maxYr = new Date().getFullYear() + 1;
                            if (!ym || parseInt(ym[1], 10) > maxYr) {
                                markErr(el.id, 'Creation Date must include a valid 4-digit year (1900–' + maxYr + ').', el);
                            }
                        }
                    });
                }
                if (catName === 'Patent' && patentDiscSelect && (patentDiscSelect.value || '').indexOf('No prior') === -1) {
                    const pdDet = document.getElementById('wiz_patent_prior_disclosure_details');
                    if (pdDet && pdDet.value.trim() === '') {
                        markErr('wiz_patent_prior_disclosure_details', 'Disclosure Date & Venue is required when a prior public disclosure is selected.', pdDet);
                    }
                }
                if (catName === 'Copyright') {
                    const crPubSel = document.getElementById('wiz_cr_publication_status');
                    const crPubDet = document.getElementById('wiz_cr_first_publication_details');
                    if (crPubSel && (crPubSel.value || '').indexOf('Published Work') === 0 && crPubDet && crPubDet.value.trim() === '') {
                        markErr('wiz_cr_first_publication_details', 'First Publication Date & Place is required for a published work.', crPubDet);
                    }
                }
            }
        } else if (stepNum === 3) {
            if (!queuedFiles.length) {
                markErr('wiz_documents', 'Please attach at least one valid PDF (.pdf) or Word (.docx) supporting document before continuing.', dropzone);
            } else {
                const invalidNames = [];
                queuedFiles.forEach(function (f) {
                    if (!isAllowedApplicantDoc(f)) invalidNames.push(f.name + ' (only .pdf or .docx allowed)');
                    else if (f.size <= 0) invalidNames.push(f.name + ' (empty file)');
                    else if (f.size > maxBytes) invalidNames.push(f.name + ' (exceeds ' + maxMb + ' MB)');
                });
                if (invalidNames.length) {
                    markErr('wiz_documents', 'Remove invalid file(s): ' + invalidNames.join(', ') + '.', dropzone);
                }
            }
        } else if (stepNum === 4) {
            const catName = getSelectedCategoryName();
            if (window.IPOPHLWizard && typeof window.IPOPHLWizard.validateStep === 'function') {
                window.IPOPHLWizard.validateStep(4, catName, markErr);
            }
            const attestBox = document.getElementById('wizAttestBox');
            if (attestCheckbox && !attestCheckbox.checked) {
                if (attestBox) attestBox.classList.add('is-invalid');
                markErr('wiz_attestation', 'Please confirm accuracy and originality before submitting.', attestCheckbox);
            } else if (attestBox) {
                attestBox.classList.remove('is-invalid');
            }
        }

        const errCount = messages.length;
        if (errCount > 0) {
            if (stepAlertEl && stepAlertTextEl) {
                stepAlertTextEl.textContent = errCount === 1
                    ? '1 item on Step ' + stepNum + ' needs attention before continuing:'
                    : errCount + ' items on Step ' + stepNum + ' need attention before continuing:';
                const alertList = document.getElementById('wizStepAlertList');
                if (alertList) {
                    alertList.innerHTML = '';
                    messages.slice(0, 6).forEach(function (m) {
                        const li = document.createElement('li');
                        li.textContent = m;
                        alertList.appendChild(li);
                    });
                }
                stepAlertEl.hidden = false;
            }
            if (firstInvalid) {
                try { firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (_) {}
                try { firstInvalid.focus(); } catch (_) {}
            }
            if (liveRegionEl) {
                liveRegionEl.textContent = 'Validation error: ' + errCount + ' item(s) need attention on Step ' + stepNum + '.';
            }
            return false;
        }
        return true;
    }

    function goToStep(stepNum, announce) {
        currentStep = Math.max(1, Math.min(4, stepNum));
        if (currentStep > highestUnlocked) highestUnlocked = currentStep;
        if (currentStep === 2) syncCategoryUI(false);
        if (currentStep === 4) populateReview();

        panes.forEach(function (pane) {
            const isCurr = parseInt(pane.dataset.wizStep, 10) === currentStep;
            pane.hidden = !isCurr;
            pane.classList.toggle('is-active', isCurr);
        });

        stepItems.forEach(function (li) {
            const idx = parseInt(li.dataset.stepIndicator, 10);
            const btn = li.querySelector('.wiz-step-btn');
            const isCurr = idx === currentStep;
            const isDone = idx < currentStep || (idx <= highestUnlocked && idx !== currentStep && idx < 4);
            li.classList.toggle('is-active', isCurr);
            li.classList.toggle('is-completed', isDone);
            if (btn) {
                if (isCurr) btn.setAttribute('aria-current', 'step');
                else btn.removeAttribute('aria-current');
                btn.disabled = idx > highestUnlocked;
            }
        });

        const pct = currentStep * 25;
        if (stepCounterEl) stepCounterEl.textContent = 'STEP ' + currentStep + ' OF 4';
        if (progressFillEl) progressFillEl.style.width = pct + '%';
        if (progressBarEl) progressBarEl.setAttribute('aria-valuenow', String(currentStep));
        if (footerHintEl) footerHintEl.textContent = STEP_NEXT_HINTS[currentStep] || '';

        const toggleBtnVis = function (btn, show) {
            if (!btn) return;
            btn.hidden = !show;
            btn.style.display = show ? '' : 'none';
        };
        toggleBtnVis(backBtn, currentStep > 1);
        toggleBtnVis(cancelBtn, currentStep === 1);
        toggleBtnVis(nextBtn, currentStep < 4);
        toggleBtnVis(submitBtn, currentStep === 4);
        if (stepAlertEl) stepAlertEl.hidden = true;
        const alertListEl = document.getElementById('wizStepAlertList');
        if (alertListEl) alertListEl.innerHTML = '';
        if (bodyEl) bodyEl.scrollTop = 0;

        if (overlay.classList.contains('open')) {
            document.title = 'Step ' + currentStep + ' of 4: ' + STEP_NAMES[currentStep] + ' · ZPPSU IPO';
        }
        if (announce && liveRegionEl) {
            liveRegionEl.textContent = 'Step ' + currentStep + ' of 4: ' + STEP_NAMES[currentStep];
        }
        if (typeof lucide !== 'undefined') {
            lucide.createIcons({ attrs: { 'stroke-width': 1.8 } });
        }
    }

    function getModalFocusables() {
        return Array.from(
            overlay.querySelectorAll('a[href], button:not([disabled]):not([hidden]), input:not([disabled]):not([type="hidden"]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])')
        ).filter(function (el) {
            return !el.closest('[hidden]') && el.offsetParent !== null && !el.classList.contains('sr-only');
        });
    }

    function openModal(triggerEl) {
        if (triggerEl) lastTriggerEl = triggerEl;
        if (typeof window.closeAppSidebarDrawer === 'function') {
            window.closeAppSidebarDrawer(false);
        }
        if (dismissBarEl) dismissBarEl.hidden = true;
        overlay.classList.add('open');
        overlay.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        goToStep(currentStep, true);
        requestAnimationFrame(function () {
            const firstFocus = overlay.querySelector('.wiz-pane.is-active .wiz-cat-card.is-selected, .wiz-pane.is-active .wiz-cat-card, .wiz-pane.is-active select:not(.sr-only), .wiz-pane.is-active input:not([type="hidden"]):not(.sr-only), .wiz-pane.is-active textarea')
                || closeBtn;
            if (firstFocus && typeof firstFocus.focus === 'function') firstFocus.focus();
        });
    }

    function forceCloseModal() {
        if (dismissBarEl) dismissBarEl.hidden = true;
        overlay.classList.remove('open');
        overlay.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        document.title = originalDocTitle;
        if (lastTriggerEl && typeof lastTriggerEl.focus === 'function') {
            try { lastTriggerEl.focus(); } catch (_) {}
        }
    }

    function requestCloseModal() {
        if (isDirty()) {
            if (dismissBarEl) {
                dismissBarEl.hidden = false;
                if (keepEditingBtn) keepEditingBtn.focus();
            }
            return;
        }
        forceCloseModal();
    }

    window.openSubmitApplicationModal = openModal;
    window.closeSubmitApplicationModal = forceCloseModal;

    // Delegated open triggers across any Applicant page
    document.addEventListener('click', function (e) {
        const trigger = e.target.closest('[data-open-submit-modal]');
        if (!trigger) return;
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button === 1) return;
        e.preventDefault();
        openModal(trigger);
    });

    // Application Category dropdown change handler
    if (typeSelect) {
        typeSelect.addEventListener('change', function () {
            setFieldError('wiz_type_id', '', typeSelect);
            syncCategoryUI(true);
            scheduleDraftSave();
        });
    }

    // Clicking the Application Category label focuses the selected or first category card
    const wizCatLabelEl = document.getElementById('wizCatLabel');
    if (wizCatLabelEl && catCards.length) {
        wizCatLabelEl.addEventListener('click', function (e) {
            e.preventDefault();
            const target = overlay.querySelector('.wiz-cat-card.is-selected') || catCards[0];
            if (target) target.focus();
        });
    }

    // Selectable Step 1 category cards synced 1:1 with #wiz_type_id
    catCards.forEach(function (card, idx) {
        card.addEventListener('click', function () {
            if (typeSelect) typeSelect.value = card.dataset.catId || '';
            setFieldError('wiz_type_id', '', null);
            if (highestUnlocked > 2) highestUnlocked = 2;
            syncCategoryUI(true);
            updatePatentDisclosureOpacity();
            scheduleDraftSave();
        });
        card.addEventListener('keydown', function (e) {
            let nextIdx = -1;
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') nextIdx = (idx + 1) % catCards.length;
            else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') nextIdx = (idx - 1 + catCards.length) % catCards.length;
            if (nextIdx >= 0) {
                e.preventDefault();
                catCards[nextIdx].focus();
                catCards[nextIdx].click();
            }
        });
    });

    if (titleInput) titleInput.addEventListener('input', updateTitleCounter);
    if (customCatInput) customCatInput.addEventListener('input', function () { syncCategoryUI(false); });
    if (patentDiscSelect) patentDiscSelect.addEventListener('change', updatePatentDisclosureOpacity);
    const crPubStatusSel = document.getElementById('wiz_cr_publication_status');
    if (crPubStatusSel) crPubStatusSel.addEventListener('change', updatePatentDisclosureOpacity);
    if (typeSelect) {
        typeSelect.addEventListener('change', function () {
            if (highestUnlocked > 2) highestUnlocked = 2;
            updatePatentDisclosureOpacity();
        });
    }

    // Co-authors add / remove with live formatted indexing preview
    if (addCoAuthorBtn && coAuthorsContainer) {
        addCoAuthorBtn.addEventListener('click', function () {
            const row = createCoAuthorRow('', '', '');
            coAuthorsContainer.appendChild(row);
            syncCoAuthorsUI();
            const firstInp = row.querySelector('input');
            if (firstInp) firstInp.focus();
        });
        coAuthorsContainer.addEventListener('click', function (e) {
            const rm = e.target.closest('.wiz-remove-coauthor');
            if (!rm) return;
            const row = rm.closest('.wiz-coauthor-row');
            const prevRow = row ? row.previousElementSibling : null;
            row?.remove();
            syncCoAuthorsUI();
            setFieldError('wiz_coauthors', '', null);
            scheduleDraftSave();
            const focusTarget = (prevRow && prevRow.querySelector('input')) || addCoAuthorBtn;
            if (focusTarget) focusTarget.focus();
        });
        coAuthorsContainer.addEventListener('input', function (e) {
            const row = e.target.closest('.wiz-coauthor-row');
            if (row) updateCoAuthorRowPreview(row);
        });
    }

    if (addMoreFilesBtn && fileInput) {
        addMoreFilesBtn.addEventListener('click', function () { fileInput.click(); });
    }

    // Clear inline field error on edit + autosave draft
    form.addEventListener('input', function (e) {
        const el = e.target;
        if (el && el.id) setFieldError(el.id, '', el);
        if (el && el.name && el.name.startsWith('co_')) setFieldError('wiz_coauthors', '', el);
        if (el && el.type !== 'file') scheduleDraftSave();
    });
    form.addEventListener('change', function (e) {
        const el = e.target;
        if (el && el.id) setFieldError(el.id, '', el);
        if (el && el.id === 'wiz_attestation' && el.checked) {
            document.getElementById('wizAttestBox')?.classList.remove('is-invalid');
        }
        if (el && el.type !== 'file') scheduleDraftSave();
    });

    // Live per-field inline validation on blur
    form.addEventListener('focusout', function (e) {
        const el = e.target;
        if (!el || !el.id || el.type === 'file' || el.type === 'button' || el.type === 'submit') return;
        const pane = el.closest('.wiz-pane');
        if (!pane || pane.hidden) return;
        const val = (el.value || '').trim();
        if (el.id === 'wiz_type_id' && val === '') {
            setFieldError('wiz_type_id', 'Please select an application category.', el);
        } else if (el.id === 'wiz_title') {
            if (val === '') setFieldError('wiz_title', 'Please enter a formal title for your work or invention.', el);
            else if (val.length < 5) setFieldError('wiz_title', 'Title must be at least 5 characters long.', el);
        } else if (el.id === 'wiz_custom_category' && getSelectedCategoryName() === 'Others') {
            if (val === '') setFieldError('wiz_custom_category', 'Please specify your custom IP category.', el);
            else if (val.length < 3) setFieldError('wiz_custom_category', 'Custom IP category must be at least 3 characters.', el);
        } else if (el.getAttribute('data-wiz-req') === '1' && !el.closest('[hidden]')) {
            const lbl = el.getAttribute('data-review-label') || 'This field';
            if (val === '') setFieldError(el.id, lbl + ' is required before continuing.', el);
            else if (el.tagName === 'TEXTAREA' && val.length < 10) setFieldError(el.id, lbl + ' must be at least 10 characters.', el);
        }
    });

    // Dropzone & PDF file picker
    if (dropzone && fileInput) {
        dropzone.addEventListener('click', function () { fileInput.click(); });
        dropzone.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                fileInput.click();
            }
        });
        ['dragenter', 'dragover'].forEach(function (evt) {
            dropzone.addEventListener(evt, function (e) {
                e.preventDefault();
                dropzone.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach(function (evt) {
            dropzone.addEventListener(evt, function (e) {
                e.preventDefault();
                dropzone.classList.remove('is-dragover');
            });
        });
        dropzone.addEventListener('drop', function (e) {
            if (e.dataTransfer && e.dataTransfer.files) addFiles(e.dataTransfer.files);
        });
        fileInput.addEventListener('change', function () {
            addFiles(fileInput.files);
        });
    }

    // Stepper & inline "Edit" / "Change category" jump controls
    overlay.addEventListener('click', function (e) {
        const jumpBtn = e.target.closest('[data-goto-step]');
        if (!jumpBtn || jumpBtn.disabled) return;
        const target = parseInt(jumpBtn.dataset.gotoStep, 10);
        if (target >= 1 && target <= 4) {
            if (target > currentStep) {
                for (let s = currentStep; s < target; s++) {
                    if (!validateStep(s)) {
                        if (s !== currentStep) {
                            goToStep(s, true);
                            validateStep(s);
                        }
                        return;
                    }
                }
            }
            goToStep(target, true);
        }
    });

    if (nextBtn) {
        nextBtn.addEventListener('click', function () {
            if (!validateStep(currentStep)) return;
            goToStep(currentStep + 1, true);
        });
    }
    if (backBtn) {
        backBtn.addEventListener('click', function () {
            if (currentStep > 1) goToStep(currentStep - 1, true);
        });
    }

    // Enter key UX: Step 2 advances to next field (no premature red validation blast); Step 1/3 advances step
    form.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && currentStep < 4) {
            const tag = (e.target.tagName || '').toLowerCase();
            if (tag === 'input' && e.target.type !== 'checkbox' && e.target.type !== 'submit') {
                e.preventDefault();
                if (currentStep === 2) {
                    const pane = overlay.querySelector('.wiz-pane[data-wiz-step="2"]');
                    if (pane) {
                        const inputs = Array.from(pane.querySelectorAll('input:not([type="hidden"]):not(.ipf-sr-input):not([disabled]), select:not([disabled]), textarea:not([disabled])'))
                            .filter(function (el) { return !el.closest('[hidden]') && el.offsetParent !== null; });
                        const pos = inputs.indexOf(e.target);
                        if (pos >= 0 && pos < inputs.length - 1) {
                            inputs[pos + 1].focus();
                            return;
                        }
                    }
                }
                if (validateStep(currentStep)) goToStep(currentStep + 1, true);
            }
        }
    });

    // Final submit guard with immediate loading state
    form.addEventListener('submit', function (e) {
        if (currentStep < 4) {
            e.preventDefault();
            if (validateStep(currentStep)) goToStep(currentStep + 1, true);
            return;
        }
        if (!validateStep(1)) { e.preventDefault(); goToStep(1, true); validateStep(1); return; }
        if (!validateStep(2)) { e.preventDefault(); goToStep(2, true); validateStep(2); return; }
        if (!validateStep(3)) { e.preventDefault(); goToStep(3, true); validateStep(3); return; }
        if (!validateStep(4)) { e.preventDefault(); return; }

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.setAttribute('aria-busy', 'true');
            submitBtn.textContent = 'Submitting application…';
        }
    });

    // Dismissal controls
    if (closeBtn) closeBtn.addEventListener('click', requestCloseModal);
    if (cancelBtn) cancelBtn.addEventListener('click', requestCloseModal);
    overlay.addEventListener('click', function (e) {
        if (e.target === overlay) requestCloseModal();
    });
    if (keepEditingBtn) {
        keepEditingBtn.addEventListener('click', function () {
            if (dismissBarEl) dismissBarEl.hidden = true;
        });
    }
    if (closeKeepDraftBtn) {
        closeKeepDraftBtn.addEventListener('click', function () {
            saveDraft();
            forceCloseModal();
            if (typeof showToast === 'function') showToast('info', 'Application draft saved in this browser tab.');
        });
    }
    if (discardCloseBtn) {
        discardCloseBtn.addEventListener('click', function () {
            resetWizardForm();
            forceCloseModal();
        });
    }
    if (clearDraftBtn) {
        clearDraftBtn.addEventListener('click', function () {
            resetWizardForm();
            if (typeof showToast === 'function') showToast('info', 'Saved draft cleared.');
        });
    }

    // Escape + Tab focus trap when open
    document.addEventListener('keydown', function (e) {
        if (!overlay.classList.contains('open')) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            if (dismissBarEl && !dismissBarEl.hidden) {
                dismissBarEl.hidden = true;
            } else {
                requestCloseModal();
            }
        } else if (e.key === 'Tab') {
            const focusables = getModalFocusables();
            if (!focusables.length) return;
            const first = focusables[0];
            const last = focusables[focusables.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        }
    });

    // Initial hydration
    restoreDraft();
    syncCategoryUI(false);
    syncCoAuthorsUI();
    updateTitleCounter();
    updatePatentDisclosureOpacity();

    if (hasServerErrors) {
        const errText = (document.getElementById('wizServerErrors')?.textContent || '').toLowerCase();
        if (errText.includes('category') || errText.includes('title') || errText.includes('co-author')) {
            currentStep = 1;
        } else if (errText.includes('.pdf') || errText.includes('upload') || errText.includes('file')) {
            currentStep = 3;
        } else {
            currentStep = 2;
        }
    }

    if (autoOpen) {
        document.body.style.overflow = 'hidden';
        goToStep(currentStep, false);
    } else {
        goToStep(1, false);
    }
});
