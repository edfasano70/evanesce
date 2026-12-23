const CACHE_NAME = 'evanesce-shell-v6';
const SHELL_ASSETS = [
  './',
  './index.html',
  './manifest.json',
  './icon.svg',
  './icons/icon-192.png',
  './icons/icon-512.png',
  './vendor/qrious.min.js',
  './vendor/html5-qrcode.min.js'
];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE_NAME).then((cache) => cache.addAll(SHELL_ASSETS)));
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);
  if (
    url.pathname.endsWith('/poll.php') ||
    url.pathname.endsWith('/send.php') ||
    url.pathname.endsWith('/push.php') ||
    url.pathname.endsWith('/db.php') ||
    url.pathname.endsWith('/schema.sql')
  ) return;
  if (event.request.method !== 'GET') return;
  event.respondWith(
    caches.match(event.request).then((cached) => cached || fetch(event.request).catch(() =>
      caches.match('./index.html')))
  );
});

self.addEventListener('push', (event) => {
  event.waitUntil(
    self.registration.showNotification('Evanesce', {
      body: 'Nuevo mensaje en la sala',
      icon: './icons/icon-192.png',
      badge: './icons/icon-192.png',
      tag: 'evanesce-new-message',
      renotify: true,
      data: { url: './' }
    })
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const scope = self.registration.scope;
  const targetUrl = new URL('./', scope).href;
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
      for (const client of clients) {
        if (client.url.startsWith(scope) && 'focus' in client) {
          return client.focus();
        }
      }
      if (self.clients.openWindow) {
        return self.clients.openWindow(targetUrl);
      }
    })
  );
});
