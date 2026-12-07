/**
 * TAR UMT Attendance - Progressive Web App Service Worker
 * Version: 1.0.0
 * Provides offline navigation fallback, asset caching, background sync, and push notifications.
 */

const CACHE_NAME = 'tarumt-attendance-v3';
const STATIC_ASSET_EXT_RE =
  /\.(?:js|css|map|png|jpg|jpeg|svg|ico|webp|woff|woff2|json|xml|txt|webmanifest)$/i;
const PRECACHE_ASSETS = [
  '/',
  '/index.html',
  '/manifest.webmanifest',
  '/favicon.svg',
  '/favicon.ico',
  '/apple-touch-icon.png',
  '/pwa-192x192.png',
  '/pwa-512x512.png',
  '/logo.svg',
];

// 1. Install: Pre-cache app shell
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches
      .open(CACHE_NAME)
      .then((cache) => cache.addAll(PRECACHE_ASSETS))
      .then(() => self.skipWaiting())
  );
});

// 2. Activate: Clean up older cache versions and take control immediately
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((cacheNames) =>
        Promise.all(
          cacheNames
            .filter((name) => name !== CACHE_NAME)
            .map((name) => caches.delete(name))
        )
      )
      .then(() => self.clients.claim())
  );
});

// 3. Fetch: Intelligent caching strategies
self.addEventListener('fetch', (event) => {
  const { request } = event;

  // Ignore non-GET requests
  if (request.method !== 'GET') {
    return;
  }

  const url = new URL(request.url);

  // A. Skip chrome-extension / non-http schemes, cross-origin requests, and Vite dev module paths
  if (
    !url.protocol.startsWith('http') ||
    url.origin !== self.location.origin ||
    url.pathname.startsWith('/src/') ||
    url.pathname.startsWith('/@') ||
    url.pathname.startsWith('/node_modules/')
  ) {
    return;
  }

  // B. API requests: Network-first, do not hold stale auth data
  if (url.pathname.startsWith('/api/')) {
    event.respondWith(
      fetch(request).catch(async () => {
        const cachedResponse = await caches.match(request);
        if (cachedResponse) {
          return cachedResponse;
        }
        return new Response(
          JSON.stringify({
            status: 'offline',
            message: 'Network offline. Using cached data when available.',
          }),
          {
            status: 503,
            headers: { 'Content-Type': 'application/json' },
          }
        );
      })
    );
    return;
  }

  // C. Navigation requests (SPA HTML pages): Network-first with /index.html SPA 404 & offline fallback
  if (request.mode === 'navigate') {
    const isSpaRoute =
      !url.pathname.startsWith('/api/') && !STATIC_ASSET_EXT_RE.test(url.pathname);

    event.respondWith(
      fetch(request)
        .then(async (response) => {
          if (response.status === 200) {
            const copy = response.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
            return response;
          }
          if (response.status === 404 && isSpaRoute) {
            try {
              const indexResponse = await fetch('/index.html');
              if (indexResponse && indexResponse.status === 200) {
                const copy = indexResponse.clone();
                caches.open(CACHE_NAME).then((cache) => cache.put('/index.html', copy));
                return indexResponse;
              }
            } catch {
              // Network fetch for /index.html failed; fall back to precached shell below
            }
            const cachedShell = await caches.match('/index.html');
            if (cachedShell && cachedShell.status === 200) {
              return cachedShell;
            }
          }
          return response;
        })
        .catch(async () => {
          const cachedPage = await caches.match(request);
          if (cachedPage) return cachedPage;
          const fallback = await caches.match('/index.html');
          return fallback || Response.error();
        })
    );
    return;
  }

  // D. Static assets (JS, CSS, fonts, images, icons): Stale-While-Revalidate
  event.respondWith(
    caches.match(request).then((cachedResponse) => {
      const fetchPromise = fetch(request)
        .then((networkResponse) => {
          if (
            networkResponse &&
            networkResponse.status === 200 &&
            networkResponse.type === 'basic'
          ) {
            const responseToCache = networkResponse.clone();
            caches.open(CACHE_NAME).then((cache) => {
              cache.put(request, responseToCache);
            });
          }
          return networkResponse;
        })
        .catch(() => cachedResponse);

      return cachedResponse || fetchPromise;
    })
  );
});

// 4. Push notifications support (compatible with Module 5 alerts)
self.addEventListener('push', (event) => {
  let payload = {
    title: 'TAR UMT Attendance Alert',
    body: 'You have a new attendance or academic update.',
    url: '/notifications',
  };

  if (event.data) {
    try {
      payload = { ...payload, ...event.data.json() };
    } catch {
      payload.body = event.data.text();
    }
  }

  const options = {
    body: payload.body,
    icon: '/pwa-192x192.png',
    badge: '/favicon.svg',
    vibrate: [100, 50, 100],
    data: {
      url: payload.url || '/notifications',
    },
    actions: [
      { action: 'open', title: 'View Details' },
      { action: 'dismiss', title: 'Dismiss' },
    ],
  };

  event.waitUntil(self.registration.showNotification(payload.title, options));
});

// 5. Handle notification click
self.addEventListener('notificationclick', (event) => {
  event.notification.close();

  if (event.action === 'dismiss') {
    return;
  }

  const targetUrl = event.notification.data?.url || '/';

  event.waitUntil(
    self.clients
      .matchAll({ type: 'window', includeUncontrolled: true })
      .then((windowClients) => {
        for (const client of windowClients) {
          if (client.url.includes(targetUrl) && 'focus' in client) {
            return client.focus();
          }
        }
        if (self.clients.openWindow) {
          return self.clients.openWindow(targetUrl);
        }
      })
  );
});

// 6. Handle postMessage from UI
self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});
