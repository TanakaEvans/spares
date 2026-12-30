// Keeps one small page, the offline till, for when the internet is down.
// Everything else goes to the server as always. See docs/product/13-selling-offline.md.
const CACHE = 'offline-till';
const PAGE = '/sell-offline';

async function keep() {
    const res = await fetch(PAGE, { cache: 'no-store', credentials: 'omit' });
    if (!res.ok) throw new Error(`page ${res.status}`);
    const html = await res.clone().text();
    const files = new Set([...html.matchAll(/(?:src|href)="([^"]+\/build\/[^"]+|\/build\/[^"]+)"/g)].map((m) => new URL(m[1], self.location.origin).pathname));
    const got = new Map();
    for (const f of files) {
        const r = await fetch(f);
        if (!r.ok) throw new Error(`${f} ${r.status}`);
        if (f.endsWith('.css')) {
            for (const m of (await r.clone().text()).matchAll(/url\(["']?([^"')]+-latin-wght[^"')]+)["']?\)/g)) {
                const font = new URL(m[1], new URL(f, self.location.origin)).pathname;
                const fr = await fetch(font);
                if (fr.ok) got.set(font, fr);
            }
        }
        got.set(f, r);
    }
    // Only when everything is here: files first, the page last, then clear what is no longer used.
    const cache = await caches.open(CACHE);
    for (const [path, r] of got) await cache.put(path, r);
    await cache.put(PAGE, res);
    for (const req of await cache.keys()) {
        const p = new URL(req.url).pathname;
        if (p !== PAGE && !got.has(p)) await cache.delete(req);
    }
}

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));
self.addEventListener('message', (e) => {
    if (e.data !== 'keep') return;
    e.waitUntil(keep().then(() => e.ports[0]?.postMessage({ ok: true }), (err) => e.ports[0]?.postMessage({ ok: false, error: String(err) })));
});

const kept = async (path) => (await caches.open(CACHE)).match(path);

self.addEventListener('fetch', (e) => {
    const { request } = e;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (request.mode === 'navigate') {
        e.respondWith((async () => {
            if (url.pathname === PAGE) return (await kept(PAGE)) ?? fetch(request);
            try {
                const res = await fetch(request);
                // The line works but the server behind it does not answer, or is being updated.
                return [502, 503, 504].includes(res.status) || res.status >= 520 ? (await kept(PAGE)) ?? res : res;
            } catch (err) {
                const page = await kept(PAGE);
                if (page) return page;
                throw err;
            }
        })());
    } else if (url.pathname.startsWith('/build/')) {
        e.respondWith((async () => (await kept(url.pathname)) ?? fetch(request))());
    }
});
