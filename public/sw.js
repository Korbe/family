/*
 * Offline-Regel: Zwischengespeichert werden nur Programmdateien ohne persönlichen Inhalt.
 * Seiten, JSON-Antworten und Medien gehen immer direkt ans Netz.
 */
const CACHE = 'family-sync-v3';
const SHELL = ['/offline.html', '/icons/icon.svg', '/icons/icon-192.png'];
const MAX_ASSETS = 120;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline.html')));
        return;
    }

    // Dateinamen unter /build/assets enthalten einen Hash und ändern sich nie.
    if (url.pathname.startsWith('/build/assets/')) {
        event.respondWith(cachedAsset(event, request));
        return;
    }

    if (SHELL.includes(url.pathname)) {
        event.respondWith(fetch(request).catch(() => caches.match(request)));
    }
});

async function cachedAsset(event, request) {
    const cache = await caches.open(CACHE);
    const hit = await cache.match(request);
    if (hit) return hit;
    const response = await fetch(request);
    if (response.ok) event.waitUntil(store(cache, request, response.clone()));
    return response;
}

async function store(cache, request, response) {
    await cache.put(request, response);
    // Alte Versionen räumen sich so nach mehreren Updates von selbst weg.
    const assets = (await cache.keys()).filter((entry) => new URL(entry.url).pathname.startsWith('/build/'));
    await Promise.all(assets.slice(0, Math.max(0, assets.length - MAX_ASSETS)).map((entry) => cache.delete(entry)));
}

self.addEventListener('push', (event) => {
    if (!event.data) return;
    const { title, data, ...options } = event.data.json();
    event.waitUntil(
        Promise.all([
            // Offene Fenster laden sofort nach, statt auf die nächste Abfrage zu warten.
            self.clients.matchAll({ type: 'window' }).then((windows) => windows.forEach((client) => client.postMessage('refresh'))),
            self.registration.showNotification(title, { ...options, data, renotify: Boolean(options.tag) }),
        ]),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url ?? '/', self.location.origin);
    // Nur Adressen der eigenen App öffnen.
    const url = target.origin === self.location.origin ? target.href : self.location.origin;
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(async (windows) => {
            const open = windows.find((client) => 'navigate' in client);
            if (!open) return self.clients.openWindow(url);
            await open.focus();
            return open.navigate(url).catch(() => self.clients.openWindow(url));
        }),
    );
});
