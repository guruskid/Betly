self.addEventListener('push', (event) => {
    const data = event.data ? event.data.json() : {};
    const title = data.title || 'Predit notification';
    const options = {
        body: data.body || '',
        icon: data.icon || '/favicon.ico',
        data: { url: data.url || '/' },
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = event.notification.data?.url || '/';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            const existing = windows.find((window) => new URL(window.url).origin === self.location.origin);

            return existing ? existing.navigate(url).then(() => existing.focus()) : clients.openWindow(url);
        }),
    );
});
