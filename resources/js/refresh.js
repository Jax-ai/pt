/*
 * Refresh: the refresh button and pull-down-to-refresh (an installed app has no browser reload button).
 * Both reload the whole page, so new data and a newly deployed version of the app both come in. Sets waiting to sync
 * live on the phone (ptQueue), so they survive it. $store.refresh drives the button and the indicator in the layout.
 */

const TRIGGER = 72; // how far the indicator must be pulled (px) before letting go refreshes
const MAX = 110;
const SLOP = 10; // finger movement that is still a tap

const store = () => window.Alpine?.store?.('refresh');
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

document.addEventListener('alpine:init', () => {
    Alpine.store('refresh', { pull: 0, dragging: false, busy: false, get ready() { return this.pull >= TRIGGER; } });
});

/* ── The refresh itself ─────────────────────────────────────────────────── */
let saving = 0; // Livewire requests on their way
document.addEventListener('livewire:init', () => {
    Livewire.interceptRequest(({ onSend, onFinish }) => {
        let sent = false;
        onSend(() => { sent = true; saving++; });
        onFinish(() => { if (sent) { sent = false; saving--; } });
    });
});

window.ptRefresh = async () => {
    const state = store();
    if (state.busy) return;
    if (!navigator.onLine) {
        state.pull = 0;
        window.dispatchEvent(new CustomEvent('toast', { detail: { message: "You're offline – refresh when you're back online", kind: 'error' } }));
        return;
    }
    state.busy = true;
    // A note being typed saves when its field loses focus: give that (and any other save) a moment to get through.
    document.activeElement?.blur?.();
    await sleep(60);
    for (let waited = 0; saving > 0 && waited < 3000; waited += 50) await sleep(50);
    window.location.reload();
};

/* ── Pull down ──────────────────────────────────────────────────────────── */
let start = null; // where the finger went down, while this touch may still become a pull

/** Only from the page itself: not on sheets and bars above it, inner scrollers, 3D views, or controls you drag or hold. */
function canPullFrom(target) {
    if (!(target instanceof Element) || target.closest('input, textarea, select, .stepper, .stepper-lg')) return false;
    for (let el = target; el && el !== document.body; el = el.parentElement) {
        const css = getComputedStyle(el);
        if (css.position === 'fixed' || css.touchAction === 'none') return false;
        if (/auto|scroll/.test(css.overflowY) && el.scrollHeight > el.clientHeight) return false;
    }
    return true;
}

function release() {
    start = null;
    const state = store();
    if (state) { state.dragging = false; if (!state.busy) state.pull = 0; }
}

document.addEventListener('touchstart', (e) => {
    if (e.touches.length !== 1) return release(); // a second finger means pinch, not pull
    const ok = store() && !store().busy && document.body.dataset.auth === '1' && window.scrollY <= 0 && canPullFrom(e.target);
    start = ok ? { x: e.touches[0].clientX, y: e.touches[0].clientY } : null;
}, { passive: true });

document.addEventListener('touchmove', (e) => {
    if (!start) return;
    const state = store(), dx = e.touches[0].clientX - start.x, dy = e.touches[0].clientY - start.y;
    if (!state.dragging) {
        if (Math.hypot(dx, dy) < SLOP) return;
        if (dy < Math.abs(dx) * 1.5 || window.scrollY > 0) { start = null; return; } // sideways or up: an ordinary swipe or scroll
        state.dragging = true;
    }
    if (e.cancelable) e.preventDefault(); // no browser bounce or its own pull-to-refresh underneath
    const wasReady = state.ready;
    state.pull = Math.max(0, Math.min(MAX, (dy - SLOP) * 0.5));
    if (state.ready && !wasReady) navigator.vibrate?.(10);
}, { passive: false });

document.addEventListener('touchend', () => {
    const go = store()?.dragging && store().ready;
    if (go) window.ptRefresh();
    release();
});
document.addEventListener('touchcancel', release);
