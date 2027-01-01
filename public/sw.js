// Bump VERSION to discard everything cached by an older worker.
const VERSION = 'v3';
const STATIC = `nkhoj-static-${VERSION}`;
const IMAGES = `nkhoj-images-${VERSION}`;
const OFFLINE_URL = '/offline.html';
const MAX_IMAGES = 80;

self.addEventListener('install', e => {
    e.waitUntil(caches.open(STATIC).then(cache => cache.add(OFFLINE_URL)));
    self.skipWaiting();
});

self.addEventListener('activate', e => {
    e.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter(k => k !== STATIC && k !== IMAGES).map(k => caches.delete(k)));
        // Lets the page request start while the worker is still waking up.
        await self.registration.navigationPreload?.enable();
        await self.clients.claim();
    })());
});

// Only real files are stored: an error or challenge page must never be cached as an asset.
const cacheable = res => res.ok && !(res.headers.get('content-type') || '').includes('text/html');

async function cacheFirst(request) {
    const cache = await caches.open(STATIC);
    const hit = await cache.match(request);
    if (hit) return hit;
    const res = await fetch(request);
    if (cacheable(res)) await cache.put(request, res.clone());
    return res;
}

// Show the stored image at once and refresh it in the background.
async function staleWhileRevalidate(event) {
    const cache = await caches.open(IMAGES);
    const hit = await cache.match(event.request);
    const refresh = fetch(event.request).then(async res => {
        if (cacheable(res)) {
            await cache.put(event.request, res.clone());
            const keys = await cache.keys();
            await Promise.all(keys.slice(0, Math.max(0, keys.length - MAX_IMAGES)).map(k => cache.delete(k)));
        }
        return res;
    });
    if (hit) {
        event.waitUntil(refresh.catch(() => {}));
        return hit;
    }
    return refresh;
}

self.addEventListener('push', e => {
    let data = {};
    try { data = e.data.json(); } catch {}
    e.waitUntil(self.registration.showNotification(data.title || 'NKHOJ', {
        body: data.body || '',
        icon: '/app-icons/icon-192.png',
        badge: '/app-icons/icon-192.png',
        tag: data.tag || undefined,
        data: { url: data.url || '/notifications' },
    }));
});

self.addEventListener('notificationclick', e => {
    e.notification.close();
    // Only ever a page of this site.
    const target = new URL(e.notification.data?.url || '/notifications', location.origin);
    const url = target.origin === location.origin ? target.href : location.origin + '/notifications';
    e.waitUntil((async () => {
        const open = await clients.matchAll({ type: 'window', includeUncontrolled: true });
        const same = open.find(c => c.url === url);
        return same ? same.focus() : clients.openWindow(url);
    })());
});

self.addEventListener('fetch', e => {
    const url = new URL(e.request.url);
    if (e.request.method !== 'GET' || url.origin !== location.origin) return;

    // Pages always come from the network and are never stored: they hold
    // personal data and security tokens. Offline shows the offline screen.
    if (e.request.mode === 'navigate') {
        e.respondWith((async () => {
            try {
                return (await e.preloadResponse) || (await fetch(e.request));
            } catch {
                return (await caches.match(OFFLINE_URL)) || Response.error();
            }
        })());
        return;
    }

    if (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/flags/') || url.pathname.startsWith('/app-icons/')) {
        e.respondWith(cacheFirst(e.request));
    } else if (e.request.destination === 'image') {
        e.respondWith(staleWhileRevalidate(e));
    }
});
