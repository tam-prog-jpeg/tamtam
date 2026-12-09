/**
 * assets/js/pwa.js
 * -----------------------------------------------------------------
 * ZPPSU-IPO v8.0 Progressive Web App Lifecycle Manager
 *   1. Dynamic <meta name="theme-color"> sync (Light #105430 / Dark #0D1117)
 *   2. Service Worker registration (deferred until window.load for LCP)
 *   3. Safe, user-confirmed Service Worker update prompt (SKIP_WAITING)
 *   4. Installable App flow (beforeinstallprompt + iOS guidance + Topbar/Footer triggers)
 *   5. Live Network Status banner (online/offline) + offline POST form guard
 * -----------------------------------------------------------------
 */
(function () {
    'use strict';

    var cfg = window.ZPPSU_PWA || {};
    var baseUrl = typeof cfg.baseUrl === 'string' && cfg.baseUrl ? cfg.baseUrl : './';
    var swUrl = typeof cfg.swUrl === 'string' && cfg.swUrl ? cfg.swUrl : (baseUrl + 'sw.js');
    var iconUrl = typeof cfg.iconUrl === 'string' && cfg.iconUrl ? cfg.iconUrl : (baseUrl + 'assets/images/icons/icon-192.png');

    var INSTALL_DISMISS_KEY = 'zppsu_pwa_install_dismissed_at';
    var INSTALL_COOLDOWN_MS = 14 * 24 * 60 * 60 * 1000; // 14 days
    var SW_UPDATE_THROTTLE_MS = 30 * 60 * 1000; // 30 minutes

    var deferredPrompt = null;
    var waitingWorker = null;
    var refreshing = false;
    var lastUpdateCheck = 0;
    var netBannerEl = null;
    var netHideTimer = null;
    var updateBarEl = null;
    var installBarEl = null;

    function isStandaloneMode() {
        return (
            (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
            window.navigator.standalone === true
        );
    }

    function isIosSafari() {
        var ua = window.navigator.userAgent || '';
        var isIOS = /iP(hone|ad|od)/i.test(ua) || (ua.indexOf('Mac') !== -1 && 'ontouchend' in document);
        var isSafari = /Safari/i.test(ua) && !/CriOS|FxiOS|EdgiOS/i.test(ua);
        return isIOS && isSafari;
    }

    function wasInstallBarDismissedRecently() {
        try {
            var raw = localStorage.getItem(INSTALL_DISMISS_KEY);
            if (!raw) return false;
            var ts = parseInt(raw, 10);
            return !isNaN(ts) && (Date.now() - ts) < INSTALL_COOLDOWN_MS;
        } catch (e) {
            return false;
        }
    }

    function markInstallBarDismissed() {
        try {
            localStorage.setItem(INSTALL_DISMISS_KEY, String(Date.now()));
        } catch (e) {}
    }

    /* ---- 1. Dynamic Theme-Color Meta Sync ---- */
    function syncThemeColorMeta() {
        var meta = document.querySelector('meta[name="theme-color"]');
        if (!meta) {
            meta = document.createElement('meta');
            meta.setAttribute('name', 'theme-color');
            document.head.appendChild(meta);
        }
        var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        meta.setAttribute('content', isDark ? '#0D1117' : '#105430');
    }

    function initThemeColorObserver() {
        syncThemeColorMeta();
        window.addEventListener('zppsu:themechange', syncThemeColorMeta);
        if (typeof MutationObserver === 'function') {
            var mo = new MutationObserver(function (mutations) {
                for (var i = 0; i < mutations.length; i++) {
                    if (mutations[i].attributeName === 'data-theme') {
                        syncThemeColorMeta();
                        break;
                    }
                }
            });
            mo.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
        }
    }

    /* ---- 2. Network Status Banner & Offline Form Guard ---- */
    function ensureNetBanner() {
        if (netBannerEl) return netBannerEl;
        var el = document.createElement('div');
        el.className = 'pwa-net-banner';
        el.id = 'pwaNetBanner';
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');
        el.hidden = true;
        el.innerHTML = '<span class="pwa-net-dot" aria-hidden="true"></span><span id="pwaNetBannerMsg"></span>';
        document.body.appendChild(el);
        netBannerEl = el;
        return el;
    }

    function showNetworkStatus(online, customMsg) {
        var el = ensureNetBanner();
        var msgEl = el.querySelector('#pwaNetBannerMsg');
        if (netHideTimer) {
            clearTimeout(netHideTimer);
            netHideTimer = null;
        }

        el.classList.toggle('is-online', !!online);
        if (msgEl) {
            msgEl.textContent = customMsg || (
                online
                    ? 'Connection restored — you are back online.'
                    : 'You are offline. Live filings and account actions require an internet connection.'
            );
        }

        el.hidden = false;
        requestAnimationFrame(function () {
            el.classList.add('is-visible');
        });

        if (online) {
            netHideTimer = setTimeout(function () {
                el.classList.remove('is-visible');
                setTimeout(function () {
                    if (navigator.onLine) el.hidden = true;
                }, 260);
            }, 3500);
        }
    }

    function initNetworkHandling() {
        if (typeof navigator.onLine === 'boolean' && !navigator.onLine) {
            showNetworkStatus(false);
        }

        window.addEventListener('offline', function () {
            showNetworkStatus(false);
        });

        window.addEventListener('online', function () {
            showNetworkStatus(true);
        });

        // Guard POST form submissions while offline so users do not lose typed form entries
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form || form.tagName !== 'FORM') return;
            var method = (form.getAttribute('method') || 'get').toLowerCase();
            if (method === 'post' && typeof navigator.onLine === 'boolean' && !navigator.onLine) {
                e.preventDefault();
                showNetworkStatus(false, 'You are offline — reconnect before submitting so your form data is not lost.');
            }
        }, true);
    }

    /* ---- 3. Installable Experience (beforeinstallprompt + iOS) ---- */
    function setInstallTriggersVisible(visible) {
        document.querySelectorAll('[data-pwa-install], [data-pwa-install-wrap]').forEach(function (el) {
            el.hidden = !visible;
        });
    }

    function hideInstallBar() {
        if (!installBarEl) return;
        installBarEl.classList.remove('is-visible');
        setTimeout(function () {
            if (installBarEl) installBarEl.hidden = true;
        }, 250);
    }

    function showQuietInstallBar() {
        if (isStandaloneMode() || wasInstallBarDismissedRecently() || !deferredPrompt) return;
        // Avoid colliding with the SW update bar or Quick Tour
        if (updateBarEl && !updateBarEl.hidden) return;
        var qtRoot = document.getElementById('quickTourRoot');
        if (qtRoot && !qtRoot.hidden) return;

        if (!installBarEl) {
            var bar = document.createElement('aside');
            bar.className = 'pwa-install-bar';
            bar.id = 'pwaInstallBar';
            bar.setAttribute('aria-label', 'Install ZPPSU-IPO App');
            bar.hidden = true;
            bar.innerHTML = [
                '<div class="pwa-bar-info">',
                '  <img src="' + iconUrl + '" alt="" width="34" height="34" class="pwa-bar-icon" aria-hidden="true">',
                '  <div class="pwa-bar-copy">',
                '    <div class="pwa-bar-title">Install ZPPSU-IPO Portal</div>',
                '    <div class="pwa-bar-sub">Quick access from your home screen or desktop.</div>',
                '  </div>',
                '</div>',
                '<div class="pwa-bar-actions">',
                '  <button type="button" class="pwa-bar-btn-primary" id="pwaInstallAcceptBtn">Install</button>',
                '  <button type="button" class="pwa-bar-btn-close" id="pwaInstallCloseBtn" aria-label="Dismiss install prompt">&times;</button>',
                '</div>'
            ].join('');
            document.body.appendChild(bar);
            installBarEl = bar;

            var acceptBtn = bar.querySelector('#pwaInstallAcceptBtn');
            var closeBtn = bar.querySelector('#pwaInstallCloseBtn');
            if (acceptBtn) {
                acceptBtn.addEventListener('click', triggerNativeInstall);
            }
            if (closeBtn) {
                closeBtn.addEventListener('click', function () {
                    markInstallBarDismissed();
                    hideInstallBar();
                });
            }
        }

        installBarEl.hidden = false;
        requestAnimationFrame(function () {
            installBarEl.classList.add('is-visible');
        });
    }

    async function triggerNativeInstall() {
        if (deferredPrompt) {
            var promptEvt = deferredPrompt;
            deferredPrompt = null;
            hideInstallBar();
            try {
                await promptEvt.prompt();
                var choice = await promptEvt.userChoice;
                if (choice && choice.outcome === 'accepted') {
                    setInstallTriggersVisible(false);
                } else {
                    markInstallBarDismissed();
                }
            } catch (e) {
                setInstallTriggersVisible(false);
            }
            return;
        }

        if (isIosSafari() && !isStandaloneMode()) {
            showNetworkStatus(true, 'To install on iOS: tap Share in Safari, then choose "Add to Home Screen".');
        }
    }

    function initInstallFlow() {
        if (isStandaloneMode()) {
            setInstallTriggersVisible(false);
            return;
        }

        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-pwa-install]');
            if (!btn) return;
            e.preventDefault();
            var userMenu = document.getElementById('userMenuDropdown');
            if (userMenu) userMenu.classList.remove('open');
            triggerNativeInstall();
        });

        // Reveal quiet menu/footer trigger for iOS Safari users (never auto-popping banner)
        if (isIosSafari()) {
            setInstallTriggersVisible(true);
        }

        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            deferredPrompt = e;
            setInstallTriggersVisible(true);

            // Delay quiet bar gently so initial page reading & Quick Tour are never interrupted
            setTimeout(showQuietInstallBar, 3500);
        });

        window.addEventListener('appinstalled', function () {
            deferredPrompt = null;
            setInstallTriggersVisible(false);
            hideInstallBar();
        });
    }

    /* ---- 4. Service Worker Registration & Safe Update Prompt ---- */
    function showUpdatePrompt(worker) {
        waitingWorker = worker;
        hideInstallBar();

        if (!updateBarEl) {
            var bar = document.createElement('aside');
            bar.className = 'pwa-update-bar';
            bar.id = 'pwaUpdateBar';
            bar.setAttribute('role', 'status');
            bar.setAttribute('aria-live', 'polite');
            bar.hidden = true;
            bar.innerHTML = [
                '<div class="pwa-bar-info">',
                '  <img src="' + iconUrl + '" alt="" width="34" height="34" class="pwa-bar-icon" aria-hidden="true">',
                '  <div class="pwa-bar-copy">',
                '    <div class="pwa-bar-title">Update ready</div>',
                '    <div class="pwa-bar-sub">A newer version of ZPPSU-IPO is available.</div>',
                '  </div>',
                '</div>',
                '<div class="pwa-bar-actions">',
                '  <button type="button" class="pwa-bar-btn-primary" id="pwaUpdateReloadBtn">Reload</button>',
                '  <button type="button" class="pwa-bar-btn-close" id="pwaUpdateDismissBtn" aria-label="Dismiss update notice">&times;</button>',
                '</div>'
            ].join('');
            document.body.appendChild(bar);
            updateBarEl = bar;

            var reloadBtn = bar.querySelector('#pwaUpdateReloadBtn');
            var dismissBtn = bar.querySelector('#pwaUpdateDismissBtn');

            if (reloadBtn) {
                reloadBtn.addEventListener('click', function () {
                    if (waitingWorker) {
                        reloadBtn.disabled = true;
                        reloadBtn.textContent = 'Updating…';
                        waitingWorker.postMessage({ type: 'SKIP_WAITING' });
                    } else {
                        window.location.reload();
                    }
                });
            }

            if (dismissBtn) {
                dismissBtn.addEventListener('click', function () {
                    bar.classList.remove('is-visible');
                    setTimeout(function () { bar.hidden = true; }, 250);
                });
            }
        }

        updateBarEl.hidden = false;
        requestAnimationFrame(function () {
            updateBarEl.classList.add('is-visible');
        });
    }

    function registerServiceWorker() {
        if (!('serviceWorker' in navigator)) return;

        // Service Workers require HTTPS or localhost
        var isLocal = location.hostname === 'localhost' || location.hostname === '127.0.0.1' || location.hostname === '[::1]';
        if (location.protocol !== 'https:' && !isLocal) return;

        window.addEventListener('load', function () {
            navigator.serviceWorker.register(swUrl, { scope: baseUrl }).then(function (reg) {
                lastUpdateCheck = Date.now();

                if (reg.waiting && navigator.serviceWorker.controller) {
                    showUpdatePrompt(reg.waiting);
                }

                reg.addEventListener('updatefound', function () {
                    var installing = reg.installing;
                    if (!installing) return;
                    installing.addEventListener('statechange', function () {
                        if (installing.state === 'installed' && navigator.serviceWorker.controller) {
                            showUpdatePrompt(installing);
                        }
                    });
                });

                document.addEventListener('visibilitychange', function () {
                    if (!document.hidden && navigator.onLine && (Date.now() - lastUpdateCheck) > SW_UPDATE_THROTTLE_MS) {
                        lastUpdateCheck = Date.now();
                        reg.update().catch(function () {});
                    }
                });
            }).catch(function () {
                // Silent fallback if SW cannot register in current context
            });

            navigator.serviceWorker.addEventListener('controllerchange', function () {
                if (refreshing) return;
                refreshing = true;
                window.location.reload();
            });
        });
    }

    function boot() {
        initThemeColorObserver();
        initNetworkHandling();
        initInstallFlow();
        registerServiceWorker();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    window.ZPPSUPwa = {
        promptInstall: triggerNativeInstall,
        syncThemeColor: syncThemeColorMeta,
        isStandalone: isStandaloneMode
    };
})();
