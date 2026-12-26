/* The service worker of the address the app had before. It sends every page on, also when there is no network: the new address has its own. */
const OLD = new URL('./', self.location.href).pathname;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (event.request.mode === 'navigate' && event.request.method === 'GET' && url.pathname.startsWith(OLD)) {
        event.respondWith(Response.redirect(`__NEW__/${url.pathname.slice(OLD.length)}${url.search}`, 302));
    }
});
