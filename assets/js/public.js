/**
 * assets/js/public.js
 * -----------------------------------------------------------------
 * Progressive-enhancement interactions for ZPPSU-IPO public pages:
 *  1. Lucide icon hydration
 *  2. Accessible header dropdown menus (collision-clamped to viewport)
 *     + responsive mobile drawer navigation
 *  3. Accessible Hero Announcement Carousel (auto-rotation, hover/focus
 *     pause, Pause/Play toggle, Prev/Next, dots, keyboard Left/Right,
 *     touch swipe, prefers-reduced-motion support)
 *  4. Print notice button hook (`[data-print-page]`)
 * -----------------------------------------------------------------
 */
(function () {
    'use strict';

    function initIcons() {
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons({
                attrs: {
                    'stroke-width': 1.5
                }
            });
        }
    }

    /* ---- 1. Header Dropdowns & Mobile Menu ---- */
    function initNavigation() {
        var nav = document.getElementById('publicPrimaryNav');
        var toggle = document.getElementById('publicNavToggle');
        var subItems = Array.prototype.slice.call(document.querySelectorAll('.pub-nav-item.has-sub'));

        function isMobileViewport() {
            return window.matchMedia('(max-width: 960px)').matches;
        }

        function clampDropdown(menu) {
            if (!menu || isMobileViewport()) return;
            menu.style.left = '';
            menu.style.right = '';
            var rect = menu.getBoundingClientRect();
            var pad = 12;
            if (rect.right > window.innerWidth - pad) {
                menu.style.left = 'auto';
                menu.style.right = '0';
            }
            var rect2 = menu.getBoundingClientRect();
            if (rect2.left < pad) {
                menu.style.left = '0';
                menu.style.right = 'auto';
            }
        }

        function closeAllDropdowns(exceptItem) {
            subItems.forEach(function (item) {
                if (item === exceptItem) return;
                item.classList.remove('is-open');
                var btn = item.querySelector('.pub-nav-trigger');
                if (btn) btn.setAttribute('aria-expanded', 'false');
            });
        }

        subItems.forEach(function (item) {
            var btn = item.querySelector('.pub-nav-trigger');
            var menu = item.querySelector('.pub-dropdown');
            if (!btn || !menu) return;

            // Static click-to-toggle dropdown (stays open until toggled, outside click, Esc, or link click)
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var willOpen = !item.classList.contains('is-open');
                closeAllDropdowns(willOpen ? item : null);
                item.classList.toggle('is-open', willOpen);
                btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                if (willOpen) clampDropdown(menu);
            });

            menu.addEventListener('click', function (e) {
                var link = e.target.closest('a');
                if (link) {
                    closeAllDropdowns(null);
                }
            });

            item.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    closeAllDropdowns(null);
                    btn.focus();
                } else if (e.key === 'ArrowDown' && document.activeElement === btn) {
                    e.preventDefault();
                    closeAllDropdowns(item);
                    item.classList.add('is-open');
                    btn.setAttribute('aria-expanded', 'true');
                    clampDropdown(menu);
                    var firstLink = menu.querySelector('a');
                    if (firstLink) firstLink.focus();
                }
            });
        });

        document.addEventListener('click', function (e) {
            if (!e.target.closest('.pub-nav-item.has-sub')) {
                closeAllDropdowns(null);
            }
            if (nav && toggle && nav.classList.contains('is-mobile-open')) {
                if (!e.target.closest('#siteHeader')) {
                    nav.classList.remove('is-mobile-open');
                    toggle.setAttribute('aria-expanded', 'false');
                    toggle.setAttribute('aria-label', 'Open navigation menu');
                }
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && nav && toggle && nav.classList.contains('is-mobile-open')) {
                nav.classList.remove('is-mobile-open');
                toggle.setAttribute('aria-expanded', 'false');
                toggle.setAttribute('aria-label', 'Open navigation menu');
                toggle.focus();
            }
        });

        if (toggle && nav) {
            toggle.addEventListener('click', function () {
                var open = nav.classList.toggle('is-mobile-open');
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                toggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
                if (!open) closeAllDropdowns(null);
            });

            // Close mobile drawer when following same-page anchor links
            nav.querySelectorAll('a[href*="#"]').forEach(function (link) {
                link.addEventListener('click', function () {
                    if (isMobileViewport() && nav.classList.contains('is-mobile-open')) {
                        nav.classList.remove('is-mobile-open');
                        toggle.setAttribute('aria-expanded', 'false');
                        toggle.setAttribute('aria-label', 'Open navigation menu');
                    }
                });
            });
        }

        window.addEventListener('resize', function () {
            if (!isMobileViewport() && nav && toggle) {
                nav.classList.remove('is-mobile-open');
                toggle.setAttribute('aria-expanded', 'false');
            }
            subItems.forEach(function (item) {
                if (item.classList.contains('is-open')) {
                    clampDropdown(item.querySelector('.pub-dropdown'));
                }
            });
        }, { passive: true });
    }

    /* ---- 2. Accessible Dynamic Hero Announcement Carousel ---- */
    function initHeroCarousel() {
        var root = document.getElementById('heroAnnouncementCarousel');
        if (!root) return;

        var slides = Array.prototype.slice.call(root.querySelectorAll('.pub-carousel-slide'));
        var total = slides.length;
        if (total <= 1) return;

        var prevBtn = document.getElementById('heroPrevBtn');
        var nextBtn = document.getElementById('heroNextBtn');
        var pauseBtn = document.getElementById('heroPauseBtn');
        var dots = Array.prototype.slice.call(root.querySelectorAll('.pub-carousel-dot'));
        var bulletinBtns = Array.prototype.slice.call(root.querySelectorAll('.pub-bulletin-btn'));
        var counterEl = document.getElementById('heroSlideCounter');
        var statusEl = document.getElementById('heroCarouselStatus');
        var intervalMs = parseInt(root.getAttribute('data-autoplay-ms') || '6500', 10);
        if (isNaN(intervalMs) || intervalMs < 3000) intervalMs = 6500;

        var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var current = 0;
        var userPaused = reduceMotion;
        var hoverPaused = false;
        var focusPaused = false;
        var timer = null;

        function setSlideTabindex(slide, active) {
            var focusables = slide.querySelectorAll('a, button');
            focusables.forEach(function (el) {
                if (active) el.removeAttribute('tabindex');
                else el.setAttribute('tabindex', '-1');
            });
        }

        function goTo(index, announce) {
            var next = ((index % total) + total) % total;
            current = next;

            slides.forEach(function (sl, i) {
                var active = (i === current);
                sl.classList.toggle('is-active', active);
                sl.setAttribute('aria-hidden', active ? 'false' : 'true');
                setSlideTabindex(sl, active);
            });

            dots.forEach(function (dot, i) {
                var active = (i === current);
                dot.classList.toggle('is-active', active);
                dot.setAttribute('aria-selected', active ? 'true' : 'false');
            });

            bulletinBtns.forEach(function (btn, i) {
                var active = (i === current);
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-current', active ? 'true' : 'false');
            });

            if (counterEl) {
                var pad = function (n) { return n < 10 ? '0' + n : String(n); };
                counterEl.textContent = pad(current + 1) + ' / ' + pad(total);
            }

            if (announce && statusEl) {
                var heading = slides[current].querySelector('.pub-hero-title');
                var label = heading ? heading.textContent.trim() : '';
                statusEl.textContent = 'Showing announcement ' + (current + 1) + ' of ' + total + (label ? ': ' + label : '');
            }
        }

        function updatePauseButton() {
            if (!pauseBtn) return;
            var iconPause = pauseBtn.querySelector('[data-icon-pause]');
            var iconPlay = pauseBtn.querySelector('[data-icon-play]');
            pauseBtn.setAttribute('aria-pressed', userPaused ? 'true' : 'false');
            pauseBtn.setAttribute(
                'aria-label',
                userPaused ? 'Resume automatic announcement rotation' : 'Pause automatic announcement rotation'
            );
            pauseBtn.setAttribute('title', userPaused ? 'Resume auto-rotation' : 'Pause auto-rotation');
            if (iconPause) iconPause.hidden = userPaused;
            if (iconPlay) iconPlay.hidden = !userPaused;
        }

        function stopTimer() {
            if (timer !== null) {
                window.clearInterval(timer);
                timer = null;
            }
        }

        function syncTimer() {
            stopTimer();
            if (userPaused || hoverPaused || focusPaused || document.hidden) return;
            timer = window.setInterval(function () {
                goTo(current + 1, false);
            }, intervalMs);
        }

        // Disable tabbing into inactive slides initially
        slides.forEach(function (sl, i) {
            setSlideTabindex(sl, i === 0);
        });

        if (prevBtn) {
            prevBtn.addEventListener('click', function () {
                goTo(current - 1, true);
                syncTimer();
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                goTo(current + 1, true);
                syncTimer();
            });
        }
        if (pauseBtn) {
            pauseBtn.addEventListener('click', function () {
                userPaused = !userPaused;
                updatePauseButton();
                syncTimer();
            });
        }

        dots.forEach(function (dot) {
            dot.addEventListener('click', function () {
                var target = parseInt(dot.getAttribute('data-slide-to') || '0', 10);
                if (!isNaN(target)) {
                    goTo(target, true);
                    syncTimer();
                }
            });
        });

        bulletinBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = parseInt(btn.getAttribute('data-slide-to') || '0', 10);
                if (!isNaN(target)) {
                    goTo(target, true);
                    syncTimer();
                }
            });
        });

        // Keyboard arrow navigation when carousel has focus
        root.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft') {
                e.preventDefault();
                goTo(current - 1, true);
                syncTimer();
            } else if (e.key === 'ArrowRight') {
                e.preventDefault();
                goTo(current + 1, true);
                syncTimer();
            }
        });

        // Pause automatically on pointer hover, keyboard focus, or background tab
        root.addEventListener('mouseenter', function () {
            hoverPaused = true;
            syncTimer();
        });
        root.addEventListener('mouseleave', function () {
            hoverPaused = false;
            syncTimer();
        });
        root.addEventListener('focusin', function () {
            focusPaused = true;
            syncTimer();
        });
        root.addEventListener('focusout', function (e) {
            if (!root.contains(e.relatedTarget)) {
                focusPaused = false;
                syncTimer();
            }
        });
        document.addEventListener('visibilitychange', syncTimer);

        // Touch swipe support for mobile/tablet
        var touchStartX = 0;
        var touchStartY = 0;
        root.addEventListener('touchstart', function (e) {
            if (!e.touches || e.touches.length !== 1) return;
            touchStartX = e.touches[0].clientX;
            touchStartY = e.touches[0].clientY;
        }, { passive: true });
        root.addEventListener('touchend', function (e) {
            if (!e.changedTouches || e.changedTouches.length !== 1) return;
            var dx = e.changedTouches[0].clientX - touchStartX;
            var dy = e.changedTouches[0].clientY - touchStartY;
            if (Math.abs(dx) > 48 && Math.abs(dx) > Math.abs(dy) * 1.4) {
                goTo(dx < 0 ? current + 1 : current - 1, true);
                syncTimer();
            }
        }, { passive: true });

        updatePauseButton();
        syncTimer();
    }

    /* ---- 2B. IPO Objectives 2-Second Instant-Swipe Photo Carousel ---- */
    function initObjectivesCarousel() {
        var root = document.getElementById('ipoObjectivesCarousel');
        if (!root) return;

        var track = document.getElementById('objCarouselTrack');
        var slides = Array.prototype.slice.call(root.querySelectorAll('.pub-obj-slide'));
        var segs = Array.prototype.slice.call(root.querySelectorAll('.pub-obj-seg'));
        var thumbs = Array.prototype.slice.call(root.querySelectorAll('.pub-obj-thumb'));
        var prevBtn = document.getElementById('objPrevBtn');
        var nextBtn = document.getElementById('objNextBtn');
        var pauseBtn = document.getElementById('objPauseBtn');
        var counterEl = document.getElementById('objSlideCounter');
        var autoTagEl = document.getElementById('objAutoTag');
        var titleEl = document.getElementById('objCaptionTitle');
        var venueEl = document.getElementById('objCaptionVenue');
        var total = slides.length;
        if (!track || total <= 1) return;

        var intervalMs = parseInt(root.getAttribute('data-autoplay-ms') || '2000', 10);
        if (isNaN(intervalMs) || intervalMs < 1000) intervalMs = 2000;
        root.style.setProperty('--obj-dur', intervalMs + 'ms');

        var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var current = 0;
        var userPaused = reduceMotion;
        var hoverPaused = false;
        var focusPaused = false;
        var timer = null;

        function restartSegAnimation() {
            segs.forEach(function (seg, i) {
                seg.classList.remove('is-active', 'is-past');
                seg.setAttribute('aria-selected', i === current ? 'true' : 'false');
                if (i < current) seg.classList.add('is-past');
            });
            var activeSeg = segs[current];
            if (activeSeg) {
                // Force clean reflow so the 2s CSS progress fill restarts smoothly
                void activeSeg.offsetWidth;
                activeSeg.classList.add('is-active');
            }
        }

        function goTo(index) {
            current = ((index % total) + total) % total;
            track.style.transform = 'translateX(-' + (current * 100) + '%)';

            slides.forEach(function (sl, i) {
                var active = (i === current);
                sl.classList.toggle('is-active', active);
                sl.setAttribute('aria-hidden', active ? 'false' : 'true');
            });

            thumbs.forEach(function (th, i) {
                var active = (i === current);
                th.classList.toggle('is-active', active);
                th.setAttribute('aria-current', active ? 'true' : 'false');
            });

            var currSlide = slides[current];
            if (titleEl && currSlide) titleEl.textContent = currSlide.getAttribute('data-title') || '';
            if (venueEl && currSlide) venueEl.textContent = currSlide.getAttribute('data-venue') || '';
            if (counterEl) {
                var pad = function (n) { return n < 10 ? '0' + n : String(n); };
                counterEl.textContent = pad(current + 1) + ' / ' + pad(total);
            }
            restartSegAnimation();
        }

        function updatePauseState() {
            var effectivelyPaused = userPaused || hoverPaused || focusPaused || document.hidden;
            root.classList.toggle('is-paused', effectivelyPaused);
            if (autoTagEl) {
                autoTagEl.textContent = effectivelyPaused ? 'Paused' : 'Auto · ' + Math.round(intervalMs / 1000) + 's';
            }
            if (pauseBtn) {
                var iconPause = pauseBtn.querySelector('[data-icon-pause]');
                var iconPlay = pauseBtn.querySelector('[data-icon-play]');
                pauseBtn.setAttribute('aria-pressed', userPaused ? 'true' : 'false');
                pauseBtn.setAttribute('aria-label', userPaused ? 'Resume automatic photo swipe' : 'Pause automatic photo swipe');
                pauseBtn.setAttribute('title', userPaused ? 'Resume auto-swipe' : 'Pause auto-swipe');
                if (iconPause) iconPause.hidden = userPaused;
                if (iconPlay) iconPlay.hidden = !userPaused;
            }
        }

        function stopTimer() {
            if (timer !== null) {
                window.clearInterval(timer);
                timer = null;
            }
        }

        function syncTimer() {
            stopTimer();
            updatePauseState();
            if (userPaused || hoverPaused || focusPaused || document.hidden) return;
            timer = window.setInterval(function () {
                goTo(current + 1);
            }, intervalMs);
        }

        if (prevBtn) {
            prevBtn.addEventListener('click', function () {
                goTo(current - 1);
                syncTimer();
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                goTo(current + 1);
                syncTimer();
            });
        }
        if (pauseBtn) {
            pauseBtn.addEventListener('click', function () {
                userPaused = !userPaused;
                syncTimer();
            });
        }

        root.addEventListener('click', function (e) {
            var targetBtn = e.target.closest('[data-obj-to]');
            if (!targetBtn) return;
            var idx = parseInt(targetBtn.getAttribute('data-obj-to') || '0', 10);
            if (!isNaN(idx)) {
                goTo(idx);
                syncTimer();
            }
        });

        root.addEventListener('mouseenter', function () { hoverPaused = true; syncTimer(); });
        root.addEventListener('mouseleave', function () { hoverPaused = false; syncTimer(); });
        root.addEventListener('focusin', function () { focusPaused = true; syncTimer(); });
        root.addEventListener('focusout', function (e) {
            if (!root.contains(e.relatedTarget)) {
                focusPaused = false;
                syncTimer();
            }
        });
        root.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft') { e.preventDefault(); goTo(current - 1); syncTimer(); }
            else if (e.key === 'ArrowRight') { e.preventDefault(); goTo(current + 1); syncTimer(); }
        });

        var viewport = document.getElementById('objCarouselViewport');
        var touchStartX = 0;
        var touchStartY = 0;
        if (viewport) {
            viewport.addEventListener('touchstart', function (e) {
                if (!e.touches || !e.touches.length) return;
                touchStartX = e.touches[0].clientX;
                touchStartY = e.touches[0].clientY;
            }, { passive: true });
            viewport.addEventListener('touchend', function (e) {
                if (!e.changedTouches || !e.changedTouches.length) return;
                var dx = e.changedTouches[0].clientX - touchStartX;
                var dy = e.changedTouches[0].clientY - touchStartY;
                if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) * 1.3) {
                    goTo(dx < 0 ? current + 1 : current - 1);
                    syncTimer();
                }
            }, { passive: true });
        }

        document.addEventListener('visibilitychange', syncTimer);
        goTo(0);
        syncTimer();
    }

    /* ---- 3. Print Action Buttons ---- */
    function initPrintButtons() {
        document.querySelectorAll('[data-print-page]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                window.print();
            });
        });
    }

    /* ---- 4. About Page Active Rail Highlight ---- */
    function initScrollSpy() {
        var navLinks = Array.prototype.slice.call(document.querySelectorAll('.pub-doc-nav a[href^="#"]'));
        if (!navLinks.length || typeof IntersectionObserver !== 'function') return;

        var sections = navLinks.map(function (a) {
            var id = a.getAttribute('href').slice(1);
            return document.getElementById(id);
        }).filter(Boolean);
        if (!sections.length) return;

        var setActive = function (id) {
            navLinks.forEach(function (a) {
                var match = (a.getAttribute('href') === '#' + id);
                a.classList.toggle('is-active', match);
                if (match) a.setAttribute('aria-current', 'location');
                else a.removeAttribute('aria-current');
            });
        };

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    setActive(entry.target.id);
                }
            });
        }, { rootMargin: '-20% 0px -65% 0px', threshold: 0 });

        sections.forEach(function (sec) { observer.observe(sec); });
        setActive(sections[0].id);
    }

    function boot() {
        initIcons();
        initNavigation();
        initHeroCarousel();
        initObjectivesCarousel();
        initPrintButtons();
        initScrollSpy();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
