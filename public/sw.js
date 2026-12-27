/* IEMS service worker: installable PWA shell with an honest offline fallback.
 * Only static assets are cached; API responses and authenticated HTML are never cached.
 */
(function () {
    'use strict';

    const CACHE_PREFIX = 'iems-static-';
    const CACHE_NAME = CACHE_PREFIX + 'v2';
    const PRECACHE_PATHS = [
        'offline.html',
        'manifest.webmanifest',
        'assets/app.css',
        'assets/app.js',
        'assets/theme.js',
        'assets/pwa/icon-192.png',
        'assets/pwa/icon-512.png',
        'assets/pwa/icon-maskable-512.png',
        'assets/pwa/apple-touch-icon.png',
        'vendor/bootstrap/bootstrap.min.css'
    ];

    function scopedUrl(path) {
        return new URL(path, self.registration.scope).href;
    }

    self.addEventListener('install', function (event) {
        event.waitUntil(
            caches.open(CACHE_NAME)
                .then(function (cache) {
                    return cache.addAll(PRECACHE_PATHS.map(scopedUrl));
                })
                .then(function () {
                    return self.skipWaiting();
                })
        );
    });

    self.addEventListener('activate', function (event) {
        event.waitUntil(
            caches.keys()
                .then(function (keys) {
                    return Promise.all(keys.filter(function (key) {
                        return key.indexOf(CACHE_PREFIX) === 0 && key !== CACHE_NAME;
                    }).map(function (key) {
                        return caches.delete(key);
                    }));
                })
                .then(function () {
                    return self.clients.claim();
                })
        );
    });

    self.addEventListener('fetch', function (event) {
        const request = event.request;

        if (request.method !== 'GET') {
            return;
        }

        const url = new URL(request.url);

        if (url.origin !== self.location.origin) {
            return;
        }

        const scopePath = new URL(self.registration.scope).pathname;

        if (!url.pathname.startsWith(scopePath)) {
            return;
        }

        // API calls are always live and are never stored on the device.
        if (url.pathname.indexOf(scopePath + 'api/') === 0 || url.pathname.indexOf('/api/') !== -1) {
            return;
        }

        if (request.mode === 'navigate') {
            event.respondWith(
                fetch(request).catch(function () {
                    return caches.match(scopedUrl('offline.html'));
                })
            );

            return;
        }

        const cacheablePrefixes = [scopePath + 'assets/', scopePath + 'vendor/'];

        if (!cacheablePrefixes.some(function (prefix) { return url.pathname.startsWith(prefix); })) {
            return;
        }

        event.respondWith(
            caches.open(CACHE_NAME).then(function (cache) {
                return cache.match(request).then(function (cached) {
                    if (cached) {
                        return cached;
                    }

                    return fetch(request).then(function (response) {
                        if (response && response.ok && response.type === 'basic') {
                            cache.put(request, response.clone());
                        }

                        return response;
                    });
                });
            })
        );
    });
})();
