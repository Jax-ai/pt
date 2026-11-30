import Chart from 'chart.js/auto';
import physiqueViewer from './physique/viewer.js';

window.Chart = Chart;
Chart.defaults.font.family = 'Montserrat, ui-sans-serif, system-ui';
Chart.defaults.plugins.legend.display = false;
Chart.defaults.maintainAspectRatio = false;
Chart.defaults.animation.duration = 400;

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
window.ptBeep = (times = 2) => {
    try {
        navigator.vibrate?.([200, 100, 200]);
        audioCtx ??= new (window.AudioContext || window.webkitAudioContext)();
        for (let i = 0; i < times; i++) {
            const o = audioCtx.createOscillator(), g = audioCtx.createGain();
            o.frequency.value = 880; o.connect(g); g.connect(audioCtx.destination);
            const t = audioCtx.currentTime + i * 0.25;
            g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.3, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.18);
            o.start(t); o.stop(t + 0.2);
        }
    } catch (e) { /* audio blocked until first tap */ }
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

    Alpine.data('restTimer', (endIso, totalSec) => ({
        end: endIso ? Date.parse(endIso) : null, total: totalSec || 90, now: Date.now(), t: null, fired: false,
        init() {
            this.tick();
            this.t = setInterval(() => this.tick(), 250);
        },
        destroy() { clearInterval(this.t); },
        tick() {
            this.now = Date.now() + window.ptClock.offset;
            if (this.end && !this.fired && this.left <= 0) { this.fired = true; window.ptBeep(3); }
        },
        get left() { return this.end ? Math.ceil((this.end - this.now) / 1000) : 0; },
        get running() { return this.end && this.left > -5; },
        get pct() { return this.end ? Math.max(0, Math.min(1, this.left / this.total)) : 0; },
        get text() { const s = Math.max(0, this.left); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); },
    }));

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

/* ── Resilience: refresh live state when the phone wakes; recover from expired sessions ─ */
document.addEventListener('livewire:init', () => {
    Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            if (status === 419) { preventDefault(); window.location.reload(); }
            if (status === 0 || status >= 500) { preventDefault(); window.dispatchEvent(new CustomEvent('pt-offline')); }
        });
    });
});

let hiddenAt = 0;
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') { hiddenAt = Date.now(); return; }
    if (Date.now() - hiddenAt > 3000) window.dispatchEvent(new CustomEvent('pt-resume'));
});
window.addEventListener('online', () => window.dispatchEvent(new CustomEvent('pt-resume')));
window.addEventListener('pageshow', (e) => { if (e.persisted) window.location.reload(); });

/* ── Offline set queue: a logged set is kept on the phone until the server confirms it ─ */
window.ptQueue = {
    key: 'pt.queue',
    all() { try { return JSON.parse(localStorage.getItem(this.key) || '[]'); } catch { return []; } },
    save(q) { localStorage.setItem(this.key, JSON.stringify(q)); },
    push(item) { const q = this.all().filter(i => !(i.se === item.se && i.n === item.n)); q.push(item); this.save(q); },
    remove(se, n) { this.save(this.all().filter(i => !(i.se === se && i.n === n))); },
    async flush(wire) {
        for (const i of this.all()) {
            try { await wire.logSet(i.se, i.n, i.data); this.remove(i.se, i.n); } catch (e) { return false; }
        }
        return true;
    },
};
