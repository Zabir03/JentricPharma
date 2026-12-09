
'use strict';

var SHELL_CACHE = 'jentricpharma-shell-v2';
// CDN files the page shell needs to look and work right (Bootstrap, icons, barcode/QR libs). Cached
// stale-while-revalidate so an already-visited billing page still renders styled while offline.
var CDN_HOSTS = ['cdn.jsdelivr.net', 'unpkg.com'];
var STATIC_PATTERN = /\.(?:css|js|png|jpg|jpeg|svg|ico|webmanifest)$|^\/manifest\.json$/;

self.addEventListener('install', function (event) {
  self.skipWaiting();
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (names) {
      return Promise.all(
        names.filter(function (n) { return n !== SHELL_CACHE; }).map(function (n) { return caches.delete(n); })
      );
    }).then(function () { return self.clients.claim(); })
  );
});

self.addEventListener('fetch', function (event) {
  var req = event.request;
  if (req.method !== 'GET') return; // never intercept a write — checkout/sync/etc always go straight to the network
  var url = new URL(req.url);
  if (CDN_HOSTS.indexOf(url.hostname) !== -1) {
    event.respondWith(
      caches.open(SHELL_CACHE).then(function (cache) {
        return cache.match(req).then(function (cached) {
          var network = fetch(req).then(function (res) {
            // opaque = a no-cors <link>/<script> load: cacheable, just unreadable
            if (res && (res.ok || res.type === 'opaque')) cache.put(req, res.clone());
            return res;
          }).catch(function () { return cached; });
          return cached || network;
        });
      })
    );
    return;
  }
  if (url.origin !== self.location.origin) return; // every other cross-origin request is left alone

  // Never cache anything dynamic/JSON/session-bound — API and POS action
  // routes must always be live (or explicitly fail), never silently stale.
  if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/pos/') ||
      url.pathname.startsWith('/sales/') || url.pathname.startsWith('/reports/')) {
    return;
  }

  if (STATIC_PATTERN.test(url.pathname)) {
    event.respondWith(
      caches.open(SHELL_CACHE).then(function (cache) {
        return cache.match(req).then(function (cached) {
          if (cached) return cached;
          return fetch(req).then(function (res) {
            if (res && res.ok) cache.put(req, res.clone());
            return res;
          }).catch(function () { return cached; }); // still undefined if never cached — browser shows its own network-error page
        });
      })
    );
    return;
  }

  if (req.mode === 'navigate' || (req.headers.get('accept') || '').indexOf('text/html') !== -1) {
    event.respondWith(
      fetch(req).then(function (res) {
        if (res && res.ok) {
          caches.open(SHELL_CACHE).then(function (cache) { cache.put(req, res.clone()); });
        }
        return res;
      }).catch(function () {
        return caches.open(SHELL_CACHE).then(function (cache) {
          return cache.match(req).then(function (cached) {
            return cached || new Response(
              '<!doctype html><html><body style="font-family:sans-serif;padding:2rem">' +
              '<h1>You are offline</h1><p>This page has not been loaded before, so it is not available offline yet. ' +
              'If you are trying to bill a sale, open <a href="/pos">New Bill</a> — once it has loaded at least once while online, it stays available offline.</p>' +
              '</body></html>',
              { headers: { 'Content-Type': 'text/html' } }
            );
          });
        });
      })
    );
  }
});
