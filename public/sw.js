// Makes the site installable, shows notifications, and shows a page of its own when there is no connection.
// Only the offline page is kept on the device: nothing a signed-in person sees is cached.
const CACHE = 'cms-offline-v1';
const offline = new URL('offline', self.registration.scope).href;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.add(new Request(offline, { cache: 'reload' }))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys()
        .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
        .then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode === 'navigate') {
        event.respondWith(fetch(event.request).catch(() => caches.match(offline)));
    }
});

self.addEventListener('push', (event) => {
    const notice = event.data ? event.data.json() : {};

    event.waitUntil(self.registration.showNotification(notice.title || '', {
        body: notice.body || '',
        icon: notice.icon || new URL('app-icons/icon-192.png', self.registration.scope).href,
        // The small mark in the phone's status bar: a white shape, or the phone shows a blank square.
        badge: notice.badge || new URL('app-icons/badge.png', self.registration.scope).href,
        actions: notice.open ? [{ action: 'open', title: notice.open }] : [],
        data: { url: notice.url },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    // Only ever open a page of this site.
    const wanted = new URL(event.notification.data?.url || self.registration.scope, self.registration.scope);
    event.waitUntil(self.clients.openWindow(wanted.origin === self.location.origin ? wanted.href : self.registration.scope));
});
