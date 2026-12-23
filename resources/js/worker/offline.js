/* The service worker. The server fills in the names between the underscores. */
const FILES = 'sitelog-files-__VERSION__';
const PAGES = 'sitelog-pages';
const BASE = '__BASE__';
const LIST = __FILES__;
const OWN = new Set(LIST.map((file) => new URL(file, self.location.href).pathname));
// These two open without a network. Everything else needs the server.
const KEPT = [`${BASE}/today`, `${BASE}/logs/new`];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(FILES)
            .then((cache) => cache.addAll(LIST))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            for (const name of await caches.keys()) {
                if (name.startsWith('sitelog-files-') && name !== FILES) {
                    await caches.delete(name);
                }
            }
            await self.clients.claim();
        })(),
    );
});

/** A page as HTML and the same page as data for a page that is open already are two different answers. */
const keyOf = (request, url) => `${url.origin}${url.pathname}${request.headers.has('X-Inertia') ? '?data' : ''}`;

/** A link inside the app. Refreshing a part of a page or getting one ready beforehand may simply fail. */
const isVisit = (request) =>
    request.headers.has('X-Inertia') &&
    !request.headers.has('X-Inertia-Partial-Component') &&
    request.headers.get('Purpose') !== 'prefetch';

/** A phone that moves from Wi-Fi to mobile data loses the request it had open. Asked once more, the page opens after all. */
const ask = (request) =>
    fetch(request).catch(async (error) => {
        if (!navigator.onLine) {
            throw error;
        }
        await new Promise((done) => setTimeout(done, 500));

        return fetch(request);
    });

async function page(request, url) {
    const kept = KEPT.includes(url.pathname);
    const cache = await caches.open(PAGES);
    try {
        const answer = await ask(request);
        // A redirect to the sign-in is not the page.
        if (kept && answer.ok && !answer.redirected) {
            await cache.put(keyOf(request, url), answer.clone());
        }

        return answer;
    } catch (error) {
        const old = kept ? await cache.match(keyOf(request, url), { ignoreVary: true }) : undefined;
        if (old) {
            return old;
        }
        if (request.mode !== 'navigate') {
            if (!isVisit(request)) {
                throw error;
            }
            // Asks the app to open the address as a whole page: that one is kept, or says that it needs a connection.
            return new Response('', { status: 409, headers: { 'X-Inertia-Location': request.url } });
        }

        return new Response(
            `<!DOCTYPE html><html lang="bn"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Site Log</title><body style="font:16px/1.75 system-ui,sans-serif;background:#f4f7f1;color:#0b0d0c;margin:0;padding:15vh 24px;text-align:center"><h1 style="font-size:22px">ইন্টারনেট সংযোগ নেই</h1><p>এই পাতাটি খুলতে সংযোগ লাগবে। নতুন লগ সংযোগ ছাড়াই রেকর্ড করা যায়।<br>You are offline. A new log can still be recorded.</p><p><a href="${BASE}/logs/new" style="color:#2a4e45;font-weight:600">নতুন লগ / New log</a></p>`,
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } },
        );
    }
}

/** Asked for by the first page of the app, so that recording works on the day the network does not. */
self.addEventListener('message', (event) => {
    if (event.data === 'keep') {
        event.waitUntil(
            Promise.all(
                KEPT.map(async (path) => {
                    const answer = await fetch(path).catch(() => null);
                    if (answer?.ok && !answer.redirected) {
                        await (await caches.open(PAGES)).put(`${self.location.origin}${path}`, answer);
                    }
                }),
            ),
        );
    }
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }
    if (OWN.has(url.pathname)) {
        event.respondWith(caches.match(request).then((file) => file ?? fetch(request)));
    } else if (
        url.pathname.startsWith(`${BASE}/`) &&
        (request.mode === 'navigate' || isVisit(request) || (request.headers.has('X-Inertia') && KEPT.includes(url.pathname)))
    ) {
        event.respondWith(page(request, url));
    }
});

/** News from the server while the app is closed. */
self.addEventListener('push', (event) => {
    let news = {};
    try {
        news = event.data?.json() ?? {};
    } catch {
        // Something else than ours. Say at least that there is news, because every push must show one.
    }
    event.waitUntil(
        self.registration.showNotification(news.title ?? 'Site Log', {
            body: news.body ?? '',
            icon: `${BASE}/icon-192.png`,
            badge: `${BASE}/icon-192.png`,
            data: { url: news.url ?? `${BASE}/notifications` },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url ?? `${BASE}/notifications`, self.location.origin);
    event.waitUntil(
        (async () => {
            // Never an address of another site.
            if (url.origin !== self.location.origin) {
                return;
            }
            const open = (await self.clients.matchAll({ type: 'window' })).find((page) =>
                new URL(page.url).pathname.startsWith(`${BASE}/`),
            );
            if (open) {
                await open.focus();
                await open.navigate(url.href);
            } else {
                await self.clients.openWindow(url.href);
            }
        })(),
    );
});
