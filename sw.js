/**
 * sw.js — ZPPSU-IPO Progressive Web App Service Worker (v1.0.0)
 * -----------------------------------------------------------------
 * Production-safe caching & offline strategy for an authenticated
 * PHP + MariaDB university IP registry portal:
 *   - Precaches offline fallback & essential brand/PWA shell assets
 *   - Stale-While-Revalidate for same-origin static assets (/assets/)
 *     with bounded LRU trimming to prevent cache bloat
 *   - Network-First for HTML navigations (NEVER caches authenticated
 *     PHP HTML, CSRF tokens, session state, /includes/, or /uploads/)
 *     with graceful fallback to ./offline.html on network outage
 *   - Safe versioned cache cleanup on activate & opt-in SKIP_WAITING
 *     message protocol so updates never disrupt an in-progress form
 * -----------------------------------------------------------------
 */
'use strict';

const CACHE_PREFIX = 'zppsu-ipo-';
const CACHE_VERSION = 'v1.0.0';
const SHELL_CACHE = CACHE_PREFIX + 'shell-' + CACHE_VERSION;
const STATIC_CACHE = CACHE_PREFIX + 'static-' + CACHE_VERSION;
const MAX_STATIC_ENTRIES = 80;

const OFFLINE_URL = './offline.html';

const REQUIRED_SHELL_ASSETS = [
    OFFLINE_URL,
    './manifest.webmanifest',
    './assets/images/icons/icon-192.png'
];

const OPTIONAL_SHELL_ASSETS = [
    './assets/images/icons/icon-512.png',
    './assets/images/icons/icon-maskable-192.png',
    './assets/images/zppsu_ipo_logo.png',
    './assets/images/zppsu_wordmark.png',
    './assets/css/pwa.css',
    './assets/css/ipophl_theme.css',
    './assets/js/pwa.js'
];

/**
 * Paths & query parameters that MUST ALWAYS bypass caching so
 * credentials, CSRF tokens, PDF uploads, and state changes stay live.
 */
function isNeverCacheRequest(url) {
    var path = url.pathname.toLowerCase();
    if (
        path.indexOf('/includes/') !== -1 ||
        path.indexOf('/uploads/') !== -1 ||
        path.indexOf('/database/') !== -1 ||
        path.endsWith('/login_process.php') ||
        path.endsWith('/logout.php') ||
        path.endsWith('/register_process.php') ||
        path.endsWith('/register_otp.php') ||
        path.endsWith('/sw.js')
    ) {
        return true;
    }

    var sp = url.searchParams;
    if (
        sp.has('download') ||
        sp.has('export') ||
        sp.has('mark') ||
        sp.has('mark_all') ||
        sp.has('delete') ||
        sp.has('action')
    ) {
        return true;
    }

    return false;
}

function isStaticAssetPath(pathname) {
    var p = pathname.toLowerCase();
    if (p.endsWith('/manifest.webmanifest') || p.endsWith('/offline.html')) {
        return true;
    }
    return (
        p.indexOf('/assets/css/') !== -1 ||
        p.indexOf('/assets/js/') !== -1 ||
        p.indexOf('/assets/vendor/') !== -1 ||
        p.indexOf('/assets/images/') !== -1
    );
}

async function trimCache(cacheName, maxEntries) {
    try {
        var cache = await caches.open(cacheName);
        var keys = await cache.keys();
        if (keys.length > maxEntries) {
            var removeCount = keys.length - maxEntries;
            for (var i = 0; i < removeCount; i++) {
                await cache.delete(keys[i]);
            }
        }
    } catch (e) {
        // Non-fatal quota/trim error
    }
}

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(SHELL_CACHE).then(async function (cache) {
            await cache.addAll(REQUIRED_SHELL_ASSETS);
            await Promise.allSettled(
                OPTIONAL_SHELL_ASSETS.map(function (assetUrl) {
                    return cache.add(assetUrl);
                })
            );
        })
    );
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (cacheNames) {
            return Promise.all(
                cacheNames.map(function (name) {
                    if (
                        name.indexOf(CACHE_PREFIX) === 0 &&
                        name !== SHELL_CACHE &&
                        name !== STATIC_CACHE
                    ) {
                        return caches.delete(name);
                    }
                    return Promise.resolve();
                })
            );
        }).then(function () {
            return self.clients.claim();
        })
    );
});

self.addEventListener('message', function (event) {
    if (!event.data || typeof event.data !== 'object') return;
    if (event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

self.addEventListener('fetch', function (event) {
    var request = event.request;

    // 1. Only handle GET requests (POST/PUT/DELETE forms always go directly to server)
    if (request.method !== 'GET') {
        return;
    }

    var url;
    try {
        url = new URL(request.url);
    } catch (e) {
        return;
    }

    // 2. Skip cross-origin CDN/API requests (let browser HTTP cache handle them cleanly)
    if (url.origin !== self.location.origin) {
        return;
    }

    // 3. Strictly bypass sensitive, authenticated API, upload, and mutation endpoints
    if (isNeverCacheRequest(url)) {
        return;
    }

    // 4. Document navigations (PHP pages): Network-First, never cache dynamic HTML, fallback to offline.html
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(async function () {
                var shell = await caches.open(SHELL_CACHE);
                var offlineResp = await shell.match(OFFLINE_URL);
                if (offlineResp) return offlineResp;
                return new Response(
                    '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline — ZPPSU-IPO</title></head><body style="font-family:system-ui,sans-serif;padding:2rem;text-align:center;"><h1>You are offline</h1><p>Reconnect to the internet and reload this page.</p></body></html>',
                    { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
                );
            })
        );
        return;
    }

    // 5. Same-origin static assets (/assets/css, /assets/js, /assets/images, manifest): Stale-While-Revalidate
    if (isStaticAssetPath(url.pathname)) {
        event.respondWith(
            caches.open(STATIC_CACHE).then(async function (cache) {
                var cached = await cache.match(request);
                var networkPromise = fetch(request).then(function (networkResp) {
                    if (networkResp && networkResp.ok && networkResp.type === 'basic') {
                        cache.put(request, networkResp.clone());
                        trimCache(STATIC_CACHE, MAX_STATIC_ENTRIES);
                    }
                    return networkResp;
                }).catch(function () {
                    return null;
                });

                if (cached) {
                    event.waitUntil(networkPromise);
                    return cached;
                }

                var fresh = await networkPromise;
                if (fresh) return fresh;

                // Fallback to SHELL_CACHE if asset was precached there
                var shellFallback = await caches.match(request);
                if (shellFallback) return shellFallback;

                return new Response('', { status: 504, statusText: 'Offline' });
            })
        );
    }
});
