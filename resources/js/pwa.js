/*
 * Installable app + unstable-connection handling:
 * - ptQueue: every logged set is written to the phone first, then synced to /sync/sets from any page,
 *   with retries and backoff, so a set is never lost to a dropped or slow connection.
 * - $store.net: what the connection banner shows (offline, syncing, stale saved copy, slow server).
 * - $store.pwa: the "Install app" button.
 * - Registers the service worker (resources/js/sw.js, served at /sw.js).
 */

const toast = (message, kind = 'ok') => window.dispatchEvent(new CustomEvent('toast', { detail: { message, kind } }));
const emit = (name, detail = {}) => window.dispatchEvent(new CustomEvent(name, { detail }));
const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';
const isAuthed = () => document.body?.dataset.auth === '1';
const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;

/* ── Connection state (an Alpine store once Alpine has started) ─────────── */
const netState = { online: navigator.onLine, pending: 0, syncing: false, failed: false, stale: null, fresh: false, slow: 0 };
const net = () => window.Alpine?.store?.('net') ?? netState;

/* ── Set queue ──────────────────────────────────────────────────────────── */
const SYNC_TIMEOUT = 12000;
let flushing = null;
let retryTimer = null;
let attempts = 0;

window.ptQueue = {
    key: 'pt.queue',
    id: (se, n) => `${se}:${n}`,
    all() { try { return JSON.parse(localStorage.getItem(this.key) || '[]'); } catch { return []; } },
    save(q) {
        try { localStorage.setItem(this.key, JSON.stringify(q)); } catch {}
        net().pending = q.length;
        emit('pt-queue', { count: q.length });
    },
    count() { return this.all().length; },
    find(se, n) { return this.all().find((i) => i.se === se && i.n === n) || null; },
    /** Keeps the set on the phone, then tries to sync it. Resolves true when nothing is left to sync. */
    push(item) {
        const entry = { ...item, at: item.at ?? Date.now() + (window.ptClock?.offset || 0) };
        this.save([...this.all().filter((i) => !(i.se === entry.se && i.n === entry.n)), entry]);
        return this.flush();
    },
    remove(se, n) { this.save(this.all().filter((i) => !(i.se === se && i.n === n))); },
    /** One sync at a time; a set added while one is running goes in the next round. */
    flush() {
        if (!flushing) flushing = send().finally(() => { flushing = null; });
        return flushing.then((ok) => (ok && this.count() ? this.flush() : ok));
    },
};

async function send() {
    const items = window.ptQueue.all();
    if (!items.length) return true;
    clearTimeout(retryTimer);
    net().syncing = true;
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), SYNC_TIMEOUT);
    try {
        const res = await fetch('/sync/sets', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ items }),
            signal: controller.signal,
        });
        if (res.status === 401) { toast('Sign in again to sync your saved sets', 'error'); throw new Error('signed out'); }
        if (res.status === 419) { refreshExpiredPage(); throw new Error('csrf'); }
        if (!res.ok) throw new Error(`HTTP ${res.status}`);

        const { synced = [], rejected = [] } = await res.json();
        const done = new Set([...synced, ...rejected]);
        const sentAt = new Map(items.map((i) => [window.ptQueue.id(i.se, i.n), i.at]));
        // Drop what the server confirmed, unless the set was edited again while this request was in flight.
        window.ptQueue.save(window.ptQueue.all().filter((i) => {
            const id = window.ptQueue.id(i.se, i.n);
            return !(done.has(id) && sentAt.get(id) === i.at);
        }));
        if (rejected.length) toast(`${plural(rejected.length, 'set')} couldn't be saved – that workout is no longer active`, 'error');
        attempts = 0;
        net().failed = false;
        emit('pt-synced', { synced, rejected });
        return true;
    } catch (e) {
        net().failed = true;
        attempts++;
        retryTimer = setTimeout(() => window.ptQueue.flush(), Math.min(60000, 3000 * 2 ** Math.min(attempts - 1, 5)));
        emit('pt-sync-failed');
        return false;
    } finally {
        clearTimeout(timer);
        net().syncing = false;
    }
}

/** The CSRF token expired (new session): reload once to get a fresh one – queued sets survive in storage. */
function refreshExpiredPage() {
    try {
        if (Date.now() - Number(sessionStorage.getItem('pt.reloadedAt') || 0) < 60000) return;
        sessionStorage.setItem('pt.reloadedAt', String(Date.now()));
    } catch {}
    if (navigator.onLine) window.location.reload();
}

/* ── Saved-copy detection: the service worker marks pages it answered from the cache ─ */
async function checkStale() {
    let stale = null;
    try {
        const res = await caches.match('/__pt-stale' + location.pathname + location.search);
        if (res) stale = (await res.text()) || 'earlier';
    } catch {}
    net().stale = stale;
    net().fresh = false;
}

window.ptReloadPage = () => (window.Livewire?.navigate ? window.Livewire.navigate(location.href) : window.location.reload());

/* ── Install prompt ─────────────────────────────────────────────────────── */
let deferredPrompt = null;
const pwaState = {
    canPrompt: false,
    help: false,
    installed: matchMedia('(display-mode: standalone)').matches || navigator.standalone === true,
    dismissed: (() => { try { return localStorage.getItem('pt.installDismissed') === '1'; } catch { return false; } })(),
};
const pwa = () => window.Alpine?.store?.('pwa') ?? pwaState;

window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault(); // we show our own button instead of the browser's mini bar
    deferredPrompt = e;
    pwa().canPrompt = true;
});
window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    Object.assign(pwa(), { canPrompt: false, installed: true, help: false });
    toast('PT Coach is on your home screen');
});

/* ── Alpine stores ──────────────────────────────────────────────────────── */
document.addEventListener('alpine:init', () => {
    netState.pending = window.ptQueue.count();
    Alpine.store('net', {
        ...netState,
        /** What the top banner says, or '' to hide it. */
        get message() {
            const sets = plural(this.pending, 'set');
            if (this.stale) {
                if (this.fresh) return 'A newer version of this page is ready';
                return `Saved copy${this.stale === 'earlier' ? '' : ' from ' + formatTime(this.stale)} – ${this.online ? 'connection is slow' : "you're offline"}`;
            }
            if (!this.online) return this.pending ? `Offline – ${sets} saved on this phone, they'll sync on their own` : "Offline – sets you log are kept on this phone and sync when you're back";
            // A normal save syncs in the background (the set's tick shows it); speak up only once a sync has failed.
            if (this.pending && this.failed) return this.syncing ? `Syncing ${sets}…` : `${sets} waiting to sync – retrying`;
            if (this.slow) return 'Slow connection – still working…';
            return '';
        },
        get warn() { return Boolean(this.stale || !this.online || (this.pending && this.failed)); },
        get action() {
            if (this.stale && (this.online || this.fresh)) return 'Refresh';
            if (this.pending && this.failed && this.online && !this.syncing) return 'Retry';
            return '';
        },
        act() { this.stale ? window.ptReloadPage() : window.ptQueue.flush(); },
    });

    Alpine.store('pwa', {
        ...pwaState,
        get ios() { return /iphone|ipad|ipod/i.test(navigator.userAgent); },
        get samsung() { return /SamsungBrowser/i.test(navigator.userAgent); },
        async install() {
            if (!deferredPrompt) { this.help = !this.help; return; }
            deferredPrompt.prompt();
            const { outcome } = await deferredPrompt.userChoice;
            deferredPrompt = null;
            this.canPrompt = false;
            if (outcome === 'accepted') this.installed = true;
        },
        dismiss() {
            this.dismissed = true;
            try { localStorage.setItem('pt.installDismissed', '1'); } catch {}
        },
    });
});

function formatTime(httpDate) {
    const d = new Date(httpDate);
    if (isNaN(d)) return 'earlier';
    const sameDay = d.toDateString() === new Date().toDateString();
    return d.toLocaleString([], sameDay ? { hour: '2-digit', minute: '2-digit' } : { weekday: 'short', hour: '2-digit', minute: '2-digit' });
}

/* ── Livewire: slow-request indicator and failure feedback ──────────────── */
let lastFailToast = 0;
document.addEventListener('livewire:init', () => {
    Livewire.interceptRequest(({ onSend, onFinish }) => {
        let timer = null;
        let counted = false;
        onSend(() => { timer = setTimeout(() => { counted = true; net().slow++; }, 2500); });
        onFinish(() => {
            clearTimeout(timer);
            if (counted) { counted = false; net().slow = Math.max(0, net().slow - 1); }
        });
    });
    Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            if (status === 419) { preventDefault(); refreshExpiredPage(); return; }
            if (status === 0 || status >= 500) {
                preventDefault();
                emit('pt-offline');
                if (document.visibilityState === 'visible' && Date.now() - lastFailToast > 5000) {
                    lastFailToast = Date.now();
                    toast("Couldn't reach the server – that change wasn't saved. Try again in a moment.", 'error');
                }
            }
        });
    });
});

/* ── Triggers ───────────────────────────────────────────────────────────── */
window.addEventListener('online', () => { net().online = true; window.ptQueue.flush(); });
window.addEventListener('offline', () => { net().online = false; });
window.addEventListener('pt-offline', () => { net().failed = true; });
window.addEventListener('pt-resume', () => {
    window.ptQueue.flush();
    if (net().stale && navigator.onLine) window.ptReloadPage();
});
window.addEventListener('storage', (e) => { if (e.key === window.ptQueue.key) net().pending = window.ptQueue.count(); });
document.addEventListener('livewire:navigated', () => {
    checkStale();
    if (window.ptQueue.count()) window.ptQueue.flush();
    if (isAuthed()) warmCache();
    else clearCachedPages();
});

/* ── Service worker ─────────────────────────────────────────────────────── */
const sw = 'serviceWorker' in navigator && import.meta.env.PROD;
const WARM_PAGES = ['/', '/today', '/train', '/log', '/program', '/progress', '/more'];

if (sw) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {}));
    navigator.serviceWorker.addEventListener('message', (e) => {
        if (e.data?.type === 'page-fresh' && net().stale && e.data.path === location.pathname + location.search) net().fresh = true;
    });
    // When the app goes to the background, save the page as it is now, so reopening it offline shows the latest.
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden' && isAuthed() && navigator.onLine && !net().stale) {
            postToWorker({ type: 'warm', pages: [location.pathname + location.search], assets: [] });
        }
    });
}

async function postToWorker(message) {
    if (!sw) return;
    try { (await navigator.serviceWorker.ready).active?.postMessage(message); } catch {}
}

/** Keeps the main pages (and this page's scripts, styles and fonts) on the phone; at most every 30 minutes. */
function warmCache() {
    if (!sw || !navigator.onLine || navigator.connection?.saveData) return;
    try {
        if (Date.now() - Number(localStorage.getItem('pt.warmAt') || 0) < 30 * 60000) return;
        localStorage.setItem('pt.warmAt', String(Date.now()));
    } catch {}
    const run = () => postToWorker({
        type: 'warm',
        pages: WARM_PAGES,
        assets: performance.getEntriesByType('resource').map((r) => r.name).filter((u) => u.startsWith(location.origin) && /\.(js|css|woff2?)(\?|$)/.test(u)),
    });
    'requestIdleCallback' in window ? requestIdleCallback(run, { timeout: 5000 }) : setTimeout(run, 2000);
}

/** Signed out: forget saved pages and photos on this phone (queued sets stay until they sync). */
function clearCachedPages() {
    try { localStorage.removeItem('pt.warmAt'); } catch {}
    postToWorker({ type: 'clear' });
}
