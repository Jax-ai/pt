/*
 * PT Coach service worker. Served by ServiceWorkerController, which stamps VERSION and PRECACHE per build.
 *
 * - Built assets (hashed): cache first – they never change.
 * - Pages: network first. If the network is down, erroring (deploys) or slower than NAV_TIMEOUT, the last saved
 *   copy is shown and marked stale (see markStale) so the app can say so; the network answer still refreshes the cache.
 * - Photos/scans: cache first (served as immutable).
 * - POSTs (Livewire, set sync) are never touched: the page decides what to do when they fail.
 */
const VERSION = '__PT_VERSION__';
const PRECACHE = [/* __PT_PRECACHE__ */];
const STATIC = `pt-static-${VERSION}`;
const PAGES = `pt-pages-${VERSION}`;
const MEDIA = 'pt-media-v1';
const META = 'pt-meta';
const STALE_PREFIX = '/__pt-stale';
const NAV_TIMEOUT = 4500;
const MAX_PAGES = 40;
const MAX_MEDIA = 150;
const KEEP = [STATIC, PAGES, MEDIA, META];
const NEVER = [/^\/login/, /^\/logout/, /^\/mcp/, /^\/oauth/, /^\/\.well-known/, /^\/sync\//, /^\/sw\.js/, /^\/up$/, /^\/__pt-/];
const SHELL = ['/manifest.webmanifest', '/app-icons/icon.svg', '/app-icons/icon-192.png', '/favicon.ico'];

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(STATIC);
        await Promise.allSettled([...PRECACHE, ...SHELL].map((url) => cache.add(url)));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        for (const name of await caches.keys()) {
            if (name.startsWith('pt-') && !KEEP.includes(name)) await caches.delete(name);
        }
        await caches.delete(META); // stale markers belong to the pages of the old version
        await self.registration.navigationPreload?.enable();
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin || NEVER.some((re) => re.test(url.pathname))) return;

    if (url.pathname.startsWith('/build/')) return event.respondWith(cacheFirst(req, STATIC));
    if (url.pathname.startsWith('/media/')) return event.respondWith(cacheFirst(req, MEDIA, MAX_MEDIA));
    if (isStatic(url)) return event.respondWith(staleWhileRevalidate(event, STATIC));
    if (isPage(req, url)) return event.respondWith(page(event, url));
});

self.addEventListener('message', (event) => {
    const msg = event.data || {};
    if (msg.type === 'warm') event.waitUntil(warm(msg.pages || [], msg.assets || []));
    if (msg.type === 'clear') event.waitUntil(Promise.all([PAGES, MEDIA, META].map((name) => caches.delete(name))));
});

/* ── Strategies ─────────────────────────────────────────────────────────── */

function isStatic(url) {
    return /^\/livewire-[^/]+\/[^/]+\.(js|css)$/.test(url.pathname)
        || /^\/(app-icons|demos)\//.test(url.pathname)
        || ['/manifest.webmanifest', '/favicon.ico'].includes(url.pathname);
}

function isPage(req, url) {
    if (req.mode === 'navigate' || req.headers.get('X-Livewire-Navigate')) return true;
    return !/\.[a-z0-9]+$/i.test(url.pathname) && (req.headers.get('Accept') || '').includes('text/html');
}

async function cacheFirst(req, name, max) {
    const cache = await caches.open(name);
    const hit = await cache.match(req);
    if (hit) return hit;
    const res = await fetch(req);
    if (res.ok && res.type === 'basic') {
        await cache.put(req, res.clone());
        if (max) trim(name, max);
    }
    return res;
}

async function staleWhileRevalidate(event, name) {
    const cache = await caches.open(name);
    const hit = await cache.match(event.request);
    const network = fetch(event.request).then(async (res) => {
        if (res.ok && res.type === 'basic') await cache.put(event.request, res.clone());
        return res;
    });
    if (hit) {
        event.waitUntil(network.catch(() => {}));
        return hit;
    }
    return network;
}

async function page(event, url) {
    const key = url.pathname + url.search;
    const cache = await caches.open(PAGES);
    const cached = await cache.match(key, { ignoreVary: true });
    let lostRace = false;

    const network = (async () => {
        const res = (await event.preloadResponse) || await fetch(event.request);
        if (isCacheablePage(res)) {
            await cache.delete(key);
            await cache.put(key, res.clone());
            trim(PAGES, MAX_PAGES);
            if (lostRace) notify({ type: 'page-fresh', path: key });
        }
        return res;
    })();
    event.waitUntil(network.catch(() => {}));

    try {
        const res = cached ? await timeout(network, NAV_TIMEOUT) : await network;
        if (res.status >= 500 && cached) return markStale(key, cached);
        await clearStale(key);
        return res;
    } catch (e) {
        lostRace = true;
        if (cached) return markStale(key, cached);
        // wire:navigate fetches must fail (a built response has no URL, which confuses its history handling):
        // Livewire then does a real navigation, which lands here in 'navigate' mode and gets the offline page.
        return event.request.mode === 'navigate' ? offlinePage() : Response.error();
    }
}

function isCacheablePage(res) {
    return res.ok && res.type === 'basic' && !res.redirected && (res.headers.get('Content-Type') || '').includes('text/html');
}

/** Fetches the main pages and the assets the open page uses, so the app opens with no signal. */
async function warm(pages, assets) {
    const pageCache = await caches.open(PAGES);
    const staticCache = await caches.open(STATIC);
    await Promise.allSettled([
        ...pages.map(async (path) => {
            const res = await fetch(path, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
            if (isCacheablePage(res)) {
                await pageCache.delete(path);
                await pageCache.put(path, res);
                await clearStale(path);
            }
        }),
        ...assets.map(async (asset) => {
            const url = new URL(asset, self.location.origin);
            if (url.origin !== self.location.origin || await staticCache.match(url.href)) return;
            const res = await fetch(url.href, { credentials: 'same-origin' });
            if (res.ok && res.type === 'basic') await staticCache.put(url.href, res);
        }),
    ]);
    trim(PAGES, MAX_PAGES);
}

/* ── Helpers ────────────────────────────────────────────────────────────── */

/** Remembers that this page was answered from the cache (and from when), for the page to read. */
async function markStale(key, cached) {
    const meta = await caches.open(META);
    await meta.put(STALE_PREFIX + key, new Response(cached.headers.get('Date') || ''));
    return cached;
}

async function clearStale(key) {
    const meta = await caches.open(META);
    await meta.delete(STALE_PREFIX + key);
}

function timeout(promise, ms) {
    return new Promise((resolve, reject) => {
        const t = setTimeout(() => reject(new Error('timeout')), ms);
        promise.then((v) => { clearTimeout(t); resolve(v); }, (e) => { clearTimeout(t); reject(e); });
    });
}

async function trim(name, max) {
    const cache = await caches.open(name);
    const keys = await cache.keys();
    for (const req of keys.slice(0, Math.max(0, keys.length - max))) await cache.delete(req);
}

async function notify(message) {
    for (const client of await self.clients.matchAll({ type: 'window' })) client.postMessage(message);
}

function offlinePage() {
    const html = `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#0a0a0a"><title>Offline · PT Coach</title>
<style>
:root{color-scheme:dark}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0a0a0a;color:#f5f5f5;font:15px/1.5 Montserrat,system-ui,sans-serif;padding:24px;box-sizing:border-box}
main{max-width:340px;text-align:center}h1{font:400 34px/1.1 'DM Serif Display',Georgia,serif;margin:0 0 12px}p{color:#a6a6a6;margin:0 0 24px}
a,button{display:block;width:100%;box-sizing:border-box;margin-top:10px;height:48px;border-radius:4px;font:600 14px Montserrat,system-ui,sans-serif;border:1px solid #363636;background:#151515;color:#f5f5f5;text-decoration:none;line-height:46px;cursor:pointer}
button{background:#e0312b;border-color:#e0312b;color:#fff}
</style></head><body><main>
<h1>No connection</h1><p>This page isn't saved on your phone yet. Sets you log in a workout are kept on the phone and sync on their own.</p>
<button onclick="location.reload()">Try again</button><a href="/train">Open workout</a><a href="/">Home</a>
</main></body></html>`;
    return new Response(html, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } });
}
