/* =====================================================
 * MIRO KEMAMAN Attendance — Service Worker
 * - Caches the PWA app shell (offline use)
 * - Network-first for API calls, cache-first for shell
 * ===================================================== */

const CACHE_VERSION = 'miro-att-v7';
const APP_SHELL = [
  './',
  './index.html',
  './offline.html',
  './manifest.json',
  './assets/css/style.css',
  './assets/js/app.js',
  './assets/js/camera.js',
  './assets/js/geolocation.js',
  './assets/js/offline-store.js',
  './assets/js/leave.js',
  './assets/js/approvals.js',
  './icons/icon-192.png',
  './icons/icon-512.png',
  'https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css',
  'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css'
];

/* ----- Install ----- */
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_VERSION).then((cache) => {
      // addAll fails if any single request fails, so do individually & ignore CDN errors
      return Promise.allSettled(APP_SHELL.map((url) => cache.add(url)));
    }).then(() => self.skipWaiting())
  );
});

/* ----- Activate: cleanup old caches ----- */
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_VERSION).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

/* ----- Fetch strategy ----- */
self.addEventListener('fetch', (event) => {
  const req = event.request;

  // Only handle GET
  if (req.method !== 'GET') return;

  const url = new URL(req.url);

  // For API calls -> network first, do not cache
  if (url.pathname.includes('/api/')) {
    event.respondWith(
      fetch(req).catch(() => new Response(
        JSON.stringify({ ok: false, offline: true }),
        { headers: { 'Content-Type': 'application/json' } }
      ))
    );
    return;
  }

  // For navigation requests -> serve cached index, fallback to offline.html
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(() =>
        caches.match('./index.html').then((res) => res || caches.match('./offline.html'))
      )
    );
    return;
  }

  // Static assets -> cache first
  event.respondWith(
    caches.match(req).then((cached) => {
      return cached || fetch(req).then((res) => {
        if (res && res.status === 200 && res.type === 'basic') {
          const clone = res.clone();
          caches.open(CACHE_VERSION).then((c) => c.put(req, clone));
        }
        return res;
      }).catch(() => cached);
    })
  );
});

/* ----- Background sync trigger ----- */
self.addEventListener('sync', (event) => {
  if (event.tag === 'sync-attendance') {
    event.waitUntil(
      self.clients.matchAll().then((clients) => {
        clients.forEach((c) => c.postMessage({ type: 'SYNC_NOW' }));
      })
    );
  }
});
