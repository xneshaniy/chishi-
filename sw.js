/**
 * Chishti Tobacco Company (Private Limited Company)
 * Service Worker v4.1 — Seamless Same-UI Offline ERP + Per-User Cache Persistence
 * Changes: clean slug URLs (/dashboard) plus legacy index.php?r=... offline fallbacks,
 *          ignoreSearch for versioned CSS/JS (?v=...), resilient precaching,
 *          longer online navigation timeout so slow responses never serve a stale page.
 */

const STATIC_CACHE = 'ctc-pwa-static-v4.1';
const PAGE_CACHE_PREFIX = 'ctc-pwa-pages-u';
const META_USER_KEY = '/__ctc_active_user';
const APP_BASE = self.registration.scope;
let activeUserId = null;

function appUrl(path) { return new URL(path, APP_BASE).href; }

/** Resolve the ERP route from either a clean slug URL or a legacy ?r= URL. */
function appRoute(url) {
  const legacy = url.searchParams.get('r');
  if (legacy) return String(legacy).replace(/^\/+/, '');
  const basePath = new URL(APP_BASE).pathname.replace(/\/$/, '');
  let path = decodeURIComponent(url.pathname || '');
  if (basePath && path.startsWith(basePath + '/')) path = path.slice(basePath.length + 1);
  else if (basePath && path === basePath) path = '';
  path = String(path).replace(/^\/+|\/+$/g, '');
  return path === 'index.php' ? '' : path;
}

const PRECACHE_URLS = [
  'manifest.webmanifest',
  'manifest.json',
  'offline.html',
  'assets/css/app.css',
  'assets/js/erp.js',
  'assets/js/offline-sync.js',
  'assets/img/ctc-logo.svg',
  'assets/img/icon-192.png',
  'assets/img/icon-512.png',
  'assets/img/icon-maskable-192.png',
  'assets/img/icon-maskable-512.png',
  'assets/img/apple-touch-icon.png'
];

async function resolveActiveUserId() {
  if (activeUserId) return activeUserId;
  try {
    const cache = await caches.open(STATIC_CACHE);
    const res = await cache.match(META_USER_KEY);
    if (res) {
      const txt = (await res.text()).trim();
      if (txt) {
        activeUserId = txt;
        return activeUserId;
      }
    }
  } catch (e) {}
  return null;
}

async function persistActiveUserId(uid) {
  activeUserId = uid ? String(uid) : null;
  try {
    const cache = await caches.open(STATIC_CACHE);
    if (activeUserId) {
      await cache.put(META_USER_KEY, new Response(activeUserId));
    } else {
      await cache.delete(META_USER_KEY);
    }
  } catch (e) {}
}

self.addEventListener('message', (event) => {
  const data = event.data || {};
  if (data.type === 'SET_USER') {
    event.waitUntil(persistActiveUserId(data.userId));
  } else if (data.type === 'CLEAR_USER_CACHE') {
    event.waitUntil(
      persistActiveUserId(null).then(() =>
        caches.keys().then((keys) =>
          Promise.all(keys.map((k) => (k.startsWith(PAGE_CACHE_PREFIX) ? caches.delete(k) : Promise.resolve())))
        )
      )
    );
  }
});

self.addEventListener('install', (event) => {
  self.skipWaiting();
  event.waitUntil(
    caches.open(STATIC_CACHE).then((cache) =>
      Promise.all(
        PRECACHE_URLS.map((u) => cache.add(u).catch((err) => console.warn('[SW] Pre-cache skip:', u, err)))
      )
    )
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys.map((key) => {
          if (key !== STATIC_CACHE) {
            return caches.delete(key);
          }
          return Promise.resolve();
        })
      )
    ).then(() => self.clients.claim())
  );
});

// Lie-Fi guard: abort stale connections after 3.5 s
function fetchWithTimeout(request, ms) {
  return Promise.race([
    fetch(request),
    new Promise((_, reject) => setTimeout(() => reject(new Error('sw-timeout')), ms))
  ]);
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);

  // Master data is authenticated and already stored by offline-sync.js in IndexedDB.
  // Never cache the API response here — it could survive logout and leak customer data.
  const route = appRoute(url);
  if ((url.searchParams.get('r') || route) === 'api/offline-bootstrap') {
    event.respondWith(fetch(req));
    return;
  }

  // Navigation requests — serve the EXACT SAME ERP UI offline from user-scoped cache.
  // Online pages get a longer timeout: aborting at 3.5s on a slow connection used to
  // show an old cached list even though fresh data was available from the server.
  if (req.mode === 'navigate') {
    const isLoginRoute = route.includes('login');
    const navTimeout = navigator.onLine ? 10000 : 1500;
    event.respondWith(
      fetchWithTimeout(req, navTimeout)
        .then(async (response) => {
          if (response && response.status === 200 && !response.redirected) {
            const uid = await resolveActiveUserId();
            if (isLoginRoute) {
              const copy = response.clone();
              caches.open(STATIC_CACHE).then((c) => c.put(req, copy));
            } else if (uid) {
              const copy = response.clone();
              caches.open(PAGE_CACHE_PREFIX + uid).then((c) => c.put(req, copy));
            }
          }
          return response;
        })
        .catch(async () => {
          const uid = await resolveActiveUserId();
          if (uid) {
            const c = await caches.open(PAGE_CACHE_PREFIX + uid);
            // 1. Exact page match
            const exact = await c.match(req);
            if (exact) return exact;
            // 2. Match the clean slug and legacy ?r= cache keys for the same route
            if (route) {
              const baseMatch = await c.match(appUrl(route)) || await c.match(appUrl('index.php?r=' + route));
              if (baseMatch) return baseMatch;
            }
            // 3. Fallback to same ERP Dashboard/Index in user cache (never switches to a different UI)
            const dash = await c.match(appUrl('dashboard')) || await c.match(appUrl('index.php?r=dashboard')) ||
              await c.match(appUrl('index.php')) || await c.match(appUrl('./'));
            if (dash) return dash;
          }
          if (isLoginRoute) {
            const staticMatch = await caches.match(req, { ignoreSearch: true });
            if (staticMatch) return staticMatch;
          }
          // Only if no user has ever logged in on this device yet
          const loginFallback = await caches.match(appUrl('auth/login')) || await caches.match(appUrl('index.php?r=auth/login')) ||
            await caches.match(appUrl('offline.html'));
          return loginFallback || new Response('Offline — please sign in online once.', {
            headers: { 'Content-Type': 'text/html; charset=utf-8' }
          });
        })
    );
    return;
  }

  // Static assets (CSS, JS, Images, Fonts, Manifest)
  // ignoreSearch: true ensures app.css?v=12345 always matches precached app.css when offline!
  if (
    url.pathname.includes('/assets/') ||
    url.pathname.endsWith('.svg') ||
    url.pathname.endsWith('.png') ||
    url.pathname.endsWith('.jpg') ||
    url.pathname.endsWith('.jpeg') ||
    url.pathname.endsWith('.webp') ||
    url.pathname.endsWith('.css') ||
    url.pathname.endsWith('.js') ||
    url.pathname.endsWith('.woff2') ||
    url.pathname.endsWith('.woff') ||
    url.pathname.endsWith('.webmanifest')
  ) {
    event.respondWith(
      fetchWithTimeout(req, 3500)
        .then((networkResponse) => {
          if (networkResponse && networkResponse.status === 200) {
            const respClone = networkResponse.clone();
            caches.open(STATIC_CACHE).then((cache) => cache.put(req, respClone));
          }
          return networkResponse;
        })
        .catch(() => caches.match(req, { ignoreSearch: true }))
    );
    return;
  }

  event.respondWith(fetch(req).catch(() => caches.match(req)));
});
