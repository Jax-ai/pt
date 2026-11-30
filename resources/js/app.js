import Chart from 'chart.js/auto';

window.Chart = Chart;
Chart.defaults.color = '#a3abb8';
Chart.defaults.borderColor = 'rgba(255,255,255,0.06)';
Chart.defaults.font.family = 'Inter, ui-sans-serif, system-ui';
Chart.defaults.plugins.legend.display = false;
Chart.defaults.maintainAspectRatio = false;
Chart.defaults.animation.duration = 400;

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
    Alpine.data('imageUploader', (model, opts = {}) => ({
        busy: false, progress: 0, previews: [], error: null,
        async pick(e) {
            const files = Array.from(e.target.files || []);
            if (!files.length) return;
            this.busy = true; this.error = null; this.previews = [];
            try {
                const out = [];
                for (const f of files) out.push(await window.ptCompress(f, opts.max || 1800, opts.quality || 0.86));
                this.previews = out.map(f => URL.createObjectURL(f));
                const done = () => { this.busy = false; this.progress = 0; };
                if (opts.multiple) this.$wire.uploadMultiple(model, out, done, () => { this.error = 'Upload failed – check your connection and try again.'; done(); }, (ev) => this.progress = ev.detail.progress);
                else this.$wire.upload(model, out[0], done, () => { this.error = 'Upload failed – check your connection and try again.'; done(); }, (ev) => this.progress = ev.detail.progress);
            } catch (err) { this.error = 'Could not read that image.'; this.busy = false; }
            e.target.value = '';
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
