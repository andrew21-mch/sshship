/* sshship service worker — alert push notifications only (no offline caching). */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { title: 'sshship alert', body: event.data ? event.data.text() : '' };
    }

    const title = data.title || 'sshship alert';
    const options = {
        body: data.body || '',
        icon: '/icons/icon-192.png',
        badge: '/icons/badge-96.png',
        tag: data.tag || undefined,
        renotify: Boolean(data.renotify && data.tag),
        requireInteraction: Boolean(data.requireInteraction),
        timestamp: data.ts || Date.now(),
        vibrate: data.severity === 'critical' ? [200, 100, 200, 100, 400] : [120],
        data: { url: data.url || '/dashboard', severity: data.severity || 'info' },
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL((event.notification.data && event.notification.data.url) || '/dashboard', self.location.origin).href;

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of windows) {
            if (client.url === target && 'focus' in client) {
                return client.focus();
            }
        }
        for (const client of windows) {
            if (new URL(client.url).origin === self.location.origin && 'navigate' in client) {
                await client.focus();
                return client.navigate(target);
            }
        }
        return self.clients.openWindow(target);
    })());
});

// Browser rotated the subscription: tell the dashboard so alerts keep arriving.
self.addEventListener('pushsubscriptionchange', (event) => {
    const options = event.oldSubscription ? event.oldSubscription.options : null;
    if (!options) return;
    event.waitUntil((async () => {
        const sub = await self.registration.pushManager.subscribe(options);
        await fetch('/notifications/push/resubscribe', {
            method: 'POST',
            credentials: 'include',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ old_endpoint: event.oldSubscription.endpoint, subscription: sub.toJSON() }),
        }).catch(() => {});
    })());
});
