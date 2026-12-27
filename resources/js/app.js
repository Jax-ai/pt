import Chart from 'chart.js/auto';
import physiqueViewer from './physique/viewer.js';
import './demo/register.js';
import './pwa.js';
import './refresh.js';

window.Chart = Chart;
Chart.defaults.font.family = 'Montserrat, ui-sans-serif, system-ui';
Chart.defaults.plugins.legend.display = false;
Chart.defaults.maintainAspectRatio = false;
Chart.defaults.animation.duration = 400;

/* ── Decimal inputs: accept "72,5" or "72.5" ─────────────────────────────────
 * iPhones in comma locales only offer "," on the decimal keypad, which a
 * type=number field silently drops. Decimal fields are plain text inputs with
 * inputmode=decimal; this turns a typed comma into a dot before Alpine or
 * Livewire read the value (capture phase runs ahead of their listeners). */
document.addEventListener('input', (e) => {
    const el = e.target;
    if (!(el instanceof HTMLInputElement) || el.inputMode !== 'decimal' || !el.value.includes(',')) return;
    const caret = el.selectionStart;
    el.value = el.value.replace(/,/g, '.');
    el.setSelectionRange(caret, caret);
}, true);

/* ── Theme: system / light / dark ─────────────────────────────────────────── */
const media = window.matchMedia('(prefers-color-scheme: dark)');
const cssVar = (name) => getComputedStyle(document.documentElement).getPropertyValue('--c-' + name).trim();

/** A theme colour (optionally with alpha) for charts and other JS-drawn UI. */
window.ptc = (name, alpha = 1) => {
    const hex = cssVar(name) || '#888888';
    if (alpha >= 1) return hex;
    const n = parseInt(hex.slice(1), 16);
    return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${alpha})`;
};

const syncChartDefaults = () => {
    Chart.defaults.color = ptc('mute');
    Chart.defaults.borderColor = ptc('line');
};

window.ptTheme = {
    get mode() { try { return localStorage.getItem('pt.theme') || 'system'; } catch { return 'system'; } },
    resolved(mode = this.mode) { return mode === 'system' ? (media.matches ? 'dark' : 'light') : mode; },
    apply() {
        const t = this.resolved();
        document.documentElement.dataset.theme = t;
        document.querySelector('meta[name=theme-color]')?.setAttribute('content', t === 'dark' ? '#0a0a0a' : '#f4f4f4');
        syncChartDefaults();
        window.dispatchEvent(new CustomEvent('pt-theme', { detail: { mode: this.mode, theme: t } }));
    },
    set(mode) { try { localStorage.setItem('pt.theme', mode); } catch {} this.apply(); },
    toggle() { this.set(this.resolved() === 'dark' ? 'light' : 'dark'); },
};
media.addEventListener('change', () => { if (window.ptTheme.mode === 'system') window.ptTheme.apply(); });
document.addEventListener('livewire:navigated', () => window.ptTheme.apply());
syncChartDefaults();

/** Charts redraw in the new colours when the theme changes. */
window.ptChart = (canvas, build) => {
    let chart = new Chart(canvas, build());
    const redraw = () => { if (!canvas.isConnected) return window.removeEventListener('pt-theme', redraw); chart.destroy(); chart = new Chart(canvas, build()); };
    window.addEventListener('pt-theme', redraw);
    return chart;
};

/* ── Feedback: vibration + a short beep (rest timer done) ─────────────────── */
let audioCtx;
const tone = (freq, delay = 0, length = 0.18, volume = 0.3) => {
    audioCtx ??= new (window.AudioContext || window.webkitAudioContext)();
    const o = audioCtx.createOscillator(), g = audioCtx.createGain();
    o.frequency.value = freq; o.connect(g); g.connect(audioCtx.destination);
    const t = audioCtx.currentTime + delay;
    g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(volume, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + length);
    o.start(t); o.stop(t + length + 0.02);
};
window.ptBeep = (times = 2) => {
    try {
        navigator.vibrate?.([200, 100, 200]);
        for (let i = 0; i < times; i++) tone(880, i * 0.25);
    } catch (e) { /* audio blocked until first tap */ }
};
/** The softer 3-2-1 blip before the rest timer's go beep. */
window.ptTick = () => {
    try {
        navigator.vibrate?.(30);
        tone(660, 0, 0.09, 0.15);
    } catch (e) {}
};
document.addEventListener('pointerdown', () => { try { audioCtx ??= new (window.AudioContext || window.webkitAudioContext)(); audioCtx.resume?.(); } catch (e) {} }, { once: true });

/* ── Screen wake lock while training ───────────────────────────────────────── */
let wakeLock = null;
window.ptWake = {
    supported: 'wakeLock' in navigator,
    async on() { try { wakeLock = await navigator.wakeLock.request('screen'); return true; } catch (e) { return false; } },
    async off() { try { await wakeLock?.release(); } catch (e) {} wakeLock = null; },
    get active() { return !!wakeLock && !wakeLock.released; },
};
document.addEventListener('visibilitychange', async () => {
    if (document.visibilityState === 'visible' && localStorage.getItem('pt.wake') === '1' && !window.ptWake.active) await window.ptWake.on();
});

/* ── Timers computed from server timestamps (survive lock screens and reloads) ─ */
window.ptClock = { offset: 0 }; // server − client ms
document.addEventListener('alpine:init', () => {
    Alpine.data('physiqueViewer', physiqueViewer);

    Alpine.data('elapsed', (startIso) => ({
        start: startIso ? Date.parse(startIso) : null, now: Date.now(), t: null,
        init() { this.t = setInterval(() => this.now = Date.now() + window.ptClock.offset, 1000); },
        destroy() { clearInterval(this.t); },
        get text() { if (!this.start) return '0:00'; const s = Math.max(0, Math.floor((this.now - this.start) / 1000)); const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), ss = s % 60; return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(ss).padStart(2, '0'); },
    }));

    /*
     * Rest countdown from a server timestamp (or a local one when offline). Phases: rest → ready (last 10 s). It beeps
     * at zero and stays up opts.hold seconds after (0: closes straight away) or until dismissed. opts.key names one
     * rest across Livewire re-renders, so minimising or dismissing it sticks when the component is rebuilt.
     */
    Alpine.data('restTimer', (endIso, totalSec, opts = {}) => ({
        end: endIso ? Date.parse(endIso) : null, total: totalSec || 90, now: Date.now(), t: null, fired: false, ticked: null,
        key: opts.key ? String(opts.key) : null, hold: (opts.hold ?? 5) * 1000, mini: false, dismissed: false, waking: false,
        init() {
            this.mini = this.remembered('pt.restMini');
            this.dismissed = this.remembered('pt.restDone');
            this.tick();
            this.t = setInterval(() => this.tick(), 200);
        },
        destroy() { clearInterval(this.t); this.release(); },
        /** Keeps the screen on while a rest runs (the phone is often on the floor), unless the athlete already does. */
        keepAwake() { if (!this.waking && !window.ptWake.active) { this.waking = true; window.ptWake.on(); } },
        release() {
            if (!this.waking) return;
            this.waking = false;
            if (localStorage.getItem('pt.wake') !== '1') window.ptWake.off();
        },
        remembered(name) { try { return !!this.key && sessionStorage.getItem(name) === this.key; } catch { return false; } },
        remember(name, on) { try { on && this.key ? sessionStorage.setItem(name, this.key) : sessionStorage.removeItem(name); } catch {} },
        tick() {
            this.now = Date.now() + window.ptClock.offset;
            if (this.running) this.keepAwake(); else this.release();
            if (!this.end || this.dismissed) return;
            const left = this.left;
            if (left >= 1 && left <= 3 && this.ticked !== left) { this.ticked = left; window.ptTick(); }
            // Beep only when it happens live, not when the page reopens after the rest is over.
            if (!this.fired && left <= 0) { this.fired = true; if (this.now - this.end < 2000) window.ptBeep(3); }
        },
        /** Starts a rest on the phone (offline: the server can't start one until the set syncs). */
        startLocal(seconds, from) {
            this.total = seconds; this.end = from + window.ptClock.offset + seconds * 1000;
            this.key = 'local-' + from; this.fired = false; this.ticked = null; this.dismissed = false; this.mini = false;
        },
        get left() { return this.end ? Math.ceil((this.end - this.now) / 1000) : 0; },
        get running() { return !!this.end && !this.dismissed && this.now - this.end < this.hold; },
        get phase() { return this.left <= 10 ? 'ready' : 'rest'; },
        get pct() { return this.end ? Math.max(0, Math.min(1, (this.end - this.now) / 1000 / this.total)) : 0; },
        get text() { const s = Math.max(0, this.left); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); },
        get totalText() { return Math.floor(this.total / 60) + ':' + String(this.total % 60).padStart(2, '0'); },
        adjust(seconds) {
            if (!this.end) return;
            this.end += seconds * 1000;
            if (this.left > 0) { this.fired = false; this.ticked = null; }
        },
        toggleMini() { this.mini = !this.mini; this.remember('pt.restMini', this.mini); },
        dismiss() { this.dismissed = true; this.remember('pt.restDone', true); },
    }));

    /* x-repeat="expr": runs on a tap, and keeps running while the button is held (the weight and rep steppers). */
    Alpine.directive('repeat', (el, { expression }, { evaluateLater, cleanup }) => {
        const run = evaluateLater(expression);
        let timer = null, held = false;
        const stop = () => { clearTimeout(timer); clearInterval(timer); timer = null; };
        const down = (e) => {
            if (e.button > 0) return;
            held = false; stop();
            timer = setTimeout(() => { held = true; run(); timer = setInterval(run, 90); }, 420);
        };
        // A held press already ran: swallow the click that ends it. Keyboard activation is a plain click.
        const click = () => { if (held) { held = false; return; } run(); };
        const noMenu = (e) => e.preventDefault();
        const ends = ['pointerup', 'pointerleave', 'pointercancel'];
        el.addEventListener('pointerdown', down);
        ends.forEach((t) => el.addEventListener(t, stop));
        el.addEventListener('click', click);
        el.addEventListener('contextmenu', noMenu);
        cleanup(() => {
            stop();
            el.removeEventListener('pointerdown', down);
            ends.forEach((t) => el.removeEventListener(t, stop));
            el.removeEventListener('click', click);
            el.removeEventListener('contextmenu', noMenu);
        });
    });

    /* Compresses photos on the phone before upload (fast on mobile data, respects EXIF rotation). */
    /*
     * Compresses photos on the phone (fast on mobile data, EXIF rotation applied), then uploads them.
     * With { multiple: true } files go up in small batches, so a whole day's set never hits request-size limits.
     */
    Alpine.data('imageUploader', (model, opts = {}) => ({
        busy: false, progress: 0, total: 0, sent: 0, phase: '', error: null,
        get label() {
            if (!this.busy) return '';
            if (this.phase === 'prep') return `Preparing ${this.sent}/${this.total}…`;
            return this.total > 1 ? `Uploading ${Math.min(this.sent + 1, this.total)}/${this.total} · ${this.progress}%` : `Uploading ${this.progress}%`;
        },
        send(files) {
            return new Promise((resolve, reject) => {
                const progress = (ev) => this.progress = ev.detail.progress;
                if (opts.multiple) this.$wire.uploadMultiple(model, files, resolve, reject, progress);
                else this.$wire.upload(model, files[0], resolve, reject, progress);
            });
        },
        async pick(e) {
            const files = Array.from(e.target.files || []);
            e.target.value = '';
            if (!files.length) return;
            this.busy = true; this.error = null; this.total = files.length; this.sent = 0; this.phase = 'prep';
            const out = [];
            try {
                for (const f of files) { out.push(await window.ptCompress(f, opts.max || 1800, opts.quality || 0.86)); this.sent++; }
            } catch (err) { this.error = 'Could not read one of the images.'; this.busy = false; return; }
            this.phase = 'up'; this.sent = 0;
            const size = opts.multiple ? (opts.batch || 3) : 1;
            try {
                for (let i = 0; i < out.length; i += size) {
                    this.progress = 0;
                    await this.send(out.slice(i, i + size));
                    this.sent = Math.min(out.length, i + size);
                }
                if (opts.multiple) {
                    const noun = opts.noun || 'photo';
                    window.dispatchEvent(new CustomEvent('toast', { detail: { message: `Uploaded ${this.total} ${noun}${this.total === 1 ? '' : 's'}` } }));
                }
            } catch (err) {
                this.error = this.sent ? `Uploaded ${this.sent} of ${this.total}. Check your connection and add the rest.` : 'Upload failed – check your connection and try again.';
            }
            this.busy = false; this.progress = 0;
        },
    }));

    /*
     * Before/after slider. Each photo has a placement in the frame ({x, y} move its centre as fractions of the frame,
     * scale and rotate about its centre). The server computes it from the body landmarks Claude marked (`auto`) unless
     * a hand alignment is saved. With autoLineUp, Claude marks the landmarks as soon as the pair is shown.
     * Adjust mode overlays the two (ghost or difference) and moves one: drag to move, pinch or scroll to zoom,
     * two fingers to rotate, arrow keys to nudge.
     */
    Alpine.data('photoCompare', (a, b, autoLineUp = false) => ({
        pos: 50, editing: false, moving: 'b', view: 'ghost', ghost: 50, saving: false, lining: false,
        ids: { a: a.id, b: b.id },
        auto: { a: { ...a.auto }, b: { ...b.auto } },
        t: { a: { ...a.placement }, b: { ...b.placement } },
        saved: { a: { ...a.placement }, b: { ...b.placement } },
        pointers: new Map(),

        init() { if (autoLineUp) this.lineUp(false); },
        async lineUp(redo) {
            this.lining = true;
            try { await this.$wire.lineUp(this.ids.a, this.ids.b, redo); } finally { this.lining = false; }
        },

        place(which) {
            const t = this.t[which];
            return `left:calc(50% + ${t.x * 100}%);top:calc(50% + ${t.y * 100}%);transform:translate(-50%,-50%) rotate(${t.rotate}deg) scale(${t.scale})`;
        },
        get dirty() { return ['a', 'b'].some(k => JSON.stringify(this.t[k]) !== JSON.stringify(this.saved[k])); },

        start() { this.editing = true; this.view = 'ghost'; this.ghost = 50; },
        cancel() { this.t = { a: { ...this.saved.a }, b: { ...this.saved.b } }; this.editing = false; this.pointers.clear(); },
        reset() { this.t[this.moving] = { ...this.auto[this.moving] }; },
        async save() {
            this.saving = true;
            try {
                for (const k of ['a', 'b']) {
                    if (JSON.stringify(this.t[k]) === JSON.stringify(this.saved[k])) continue;
                    const t = this.t[k];
                    const isAuto = JSON.stringify(t) === JSON.stringify(this.auto[k]);
                    await this.$wire.saveAlignment(this.ids[k], isAuto ? null : t);
                    this.saved[k] = { ...t };
                }
                this.editing = false;
                window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Alignment saved' } }));
            } catch (e) {
                window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Could not save the alignment', kind: 'error' } }));
            }
            this.saving = false;
        },

        clamp(t) {
            t.x = Math.max(-1, Math.min(1, t.x));
            t.y = Math.max(-1, Math.min(1, t.y));
            t.scale = Math.max(0.25, Math.min(4, t.scale));
            t.rotate = Math.max(-45, Math.min(45, t.rotate));
        },
        /** Scale by k and rotate by `deg` about the screen point (px, py), then move by (dx, dy) pixels. */
        apply(k, deg, px, py, dx = 0, dy = 0) {
            const t = this.t[this.moving], r = this.$refs.frame.getBoundingClientRect();
            const cx = r.left + r.width / 2 + t.x * r.width, cy = r.top + r.height / 2 + t.y * r.height;
            const rad = deg * Math.PI / 180, ox = cx - px, oy = cy - py;
            const nx = px + k * (ox * Math.cos(rad) - oy * Math.sin(rad)) + dx;
            const ny = py + k * (ox * Math.sin(rad) + oy * Math.cos(rad)) + dy;
            t.x = (nx - r.left - r.width / 2) / r.width;
            t.y = (ny - r.top - r.height / 2) / r.height;
            t.scale *= k; t.rotate += deg;
            this.clamp(t);
        },
        /** Slider position (0–100) under the pointer. */
        slideTo(e) {
            const r = this.$refs.frame.getBoundingClientRect();
            return Math.max(0, Math.min(100, (e.clientX - r.left) / r.width * 100));
        },
        down(e) {
            if (!this.editing) {
                if (e.pointerType === 'mouse') this.pos = this.slideTo(e);
                return;
            }
            this.$refs.frame.setPointerCapture(e.pointerId);
            this.pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
        },
        move(e) {
            if (!this.editing) {
                if (e.buttons) this.pos = this.slideTo(e);
                return;
            }
            if (!this.pointers.has(e.pointerId)) return;
            const before = [...this.pointers.values()];
            this.pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
            const after = [...this.pointers.values()];
            if (after.length === 1) {
                this.apply(1, 0, 0, 0, after[0].x - before[0].x, after[0].y - before[0].y);
            } else {
                const [p0, p1] = before, [q0, q1] = after;
                const k = Math.hypot(q1.x - q0.x, q1.y - q0.y) / (Math.hypot(p1.x - p0.x, p1.y - p0.y) || 1);
                const deg = (Math.atan2(q1.y - q0.y, q1.x - q0.x) - Math.atan2(p1.y - p0.y, p1.x - p0.x)) * 180 / Math.PI;
                const c0 = { x: (p0.x + p1.x) / 2, y: (p0.y + p1.y) / 2 }, c1 = { x: (q0.x + q1.x) / 2, y: (q0.y + q1.y) / 2 };
                this.apply(k, deg, c0.x, c0.y, c1.x - c0.x, c1.y - c0.y);
            }
        },
        up(e) { this.pointers.delete(e.pointerId); },
        wheel(e) {
            if (!this.editing) return;
            e.preventDefault();
            this.apply(Math.exp(-e.deltaY * 0.0015), 0, e.clientX, e.clientY);
        },
        nudge(dx, dy) {
            if (!this.editing) return;
            this.apply(1, 0, 0, 0, dx, dy);
        },
    }));
});

window.ptCompress = async (file, max = 1800, quality = 0.86) => {
    if (!file.type.startsWith('image/')) return file;
    let bmp;
    try { bmp = await createImageBitmap(file, { imageOrientation: 'from-image' }); }
    catch (e) { return file; } // e.g. HEIC on browsers that can't decode it – send as-is
    const scale = Math.min(1, max / Math.max(bmp.width, bmp.height));
    const c = document.createElement('canvas');
    c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
    c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
    const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', quality));
    return new File([blob], (file.name || 'photo').replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
};

/* ── Resilience: refresh live state when the phone wakes (offline sync and failures: see pwa.js) ─ */
let hiddenAt = 0;
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') { hiddenAt = Date.now(); return; }
    if (Date.now() - hiddenAt > 3000) window.dispatchEvent(new CustomEvent('pt-resume'));
});
window.addEventListener('online', () => window.dispatchEvent(new CustomEvent('pt-resume')));
window.addEventListener('pageshow', (e) => { if (e.persisted) window.location.reload(); });
