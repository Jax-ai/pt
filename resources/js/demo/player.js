/*
 * Runs every <pt-demo> on the page (see register.js) through one shared Stage: visible demos animate (thumbnails at
 * 30 fps, demos with controls at full rate), tiny ones and reduced-motion users get a still of the key position.
 * Demos with `controls` show the phase caption and tempo bar, play/pause, slow motion and drag-to-turn, plus a
 * full-screen button. Full screen (a copy of the demo with the `fullscreen` attribute, see openFull) adds zoom –
 * pinch, scroll, double-tap or the ± buttons – and moving the view (drag with two fingers, shift-drag or right-drag).
 */
import { PALETTES } from './figure.js';
import { MUSCLES } from './v2/anatomy.js';
import { PALETTES2 } from './v2/figure.js';
import { MOTIONS } from './library/index.js';
import { Stage } from './stage.js';

let stage = null, failed = false;
const demos = new Set();
const defs = new Map();
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
const theme = () => (document.documentElement.dataset.theme === 'light' ? 'light' : 'dark');

function getStage() {
    if (failed) return null;
    try {
        if (!stage) {
            stage = new Stage();
            // The 2.0 figure arrives from a worker: redraw everything when it does.
            stage.onready = () => {
                for (const d of demos) d.dirty = true;
                wake();
            };
        }
        stage.setTheme(theme());
        return stage;
    } catch (e) {
        console.warn('Exercise demos need WebGL', e);
        failed = true;
        return null;
    }
}

/** One motion definition and its equipment per slug, shared by every demo of that exercise. */
function motion(slug) {
    if (!MOTIONS[slug]) return null;
    if (!defs.has(slug)) {
        const def = MOTIONS[slug]();
        defs.set(slug, { def, props: def.props() });
    }
    return defs.get(slug);
}

const visibility = new IntersectionObserver((entries) => {
    for (const e of entries) {
        const d = e.target._demo;
        if (!d) continue;
        d.visible = e.isIntersecting;
        if (d.visible) d.dirty = true;
    }
    wake();
}, { rootMargin: '120px' });

const sizes = new ResizeObserver((entries) => {
    for (const e of entries) e.target._demo?.resize();
    wake();
});

let raf = 0;
function wake() {
    raf ||= requestAnimationFrame(tick);
}
function tick(now) {
    raf = 0;
    let again = false;
    for (const d of demos) {
        if (!d.visible || !d.ready || d.suspended) continue;
        d.ensure();
        if (!d.w) continue;
        if (d.animating) {
            again = true;
            d.advance(now);
            if (now - d.lastDraw >= d.interval - 2) d.draw(now);
        } else if (d.dirty) d.draw(now);
    }
    if (again) wake();
}

window.addEventListener('pt-theme', () => {
    if (!stage) return;
    stage.setTheme(theme());
    for (const d of demos) {
        d.dirty = true;
        if (d.motion) d.legend();
    }
    wake();
});
reduced.addEventListener?.('change', () => {
    for (const d of demos) d.refresh();
});

const ICON = {
    play: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l10.5-6.5z" fill="currentColor"/></svg>',
    pause: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 5h3.6v14H7zM13.4 5H17v14h-3.6z" fill="currentColor"/></svg>',
    turn: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.4-5.7M4 4v4.5h4.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    expand: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    zoomIn: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13zM15.3 15.3 20 20M10.5 7.8v5.4M7.8 10.5h5.4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
    zoomOut: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13zM15.3 15.3 20 20M7.8 10.5h5.4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
    close: '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>',
};
const ZOOM = { min: 0.8, max: 6 };
const coarse = window.matchMedia('(pointer: coarse)');

const STYLE = `
:host { display: block; position: relative; overflow: hidden; contain: content; }
canvas { position: absolute; inset: 0; width: 100%; height: 100%; display: block; }
:host([controls]) canvas { cursor: grab; touch-action: pan-y; }
:host([controls]) canvas.dragging { cursor: grabbing; }
:host([fullscreen]) { --top: max(env(safe-area-inset-top), 8px); --bottom: max(env(safe-area-inset-bottom), 8px); }
:host([fullscreen]) canvas { touch-action: none; }
:host([fullscreen]) .hint { right: 66px; top: calc(var(--top) + 14px); }
:host([fullscreen]) .ui { padding-bottom: calc(var(--bottom) + 6px); }
:host([fullscreen]) .row button { height: 40px; min-width: 40px; }
:host([fullscreen]) .cap { font-size: 15px; }
.legend { position: absolute; top: calc(var(--top, 0px) + 10px); left: 12px; display: flex; gap: 12px; font-size: 11px; font-weight: 500; color: var(--c-dim, #999); pointer-events: none; }
.legend span { display: inline-flex; align-items: center; gap: 5px; }
.legend i { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
.hint { position: absolute; top: calc(var(--top, 0px) + 10px); right: 12px; font-size: 11px; color: var(--c-mute, #888); pointer-events: none; transition: opacity .4s; }
.ui { position: absolute; left: 0; right: 0; bottom: 0; padding: 28px 10px 10px; display: flex; flex-direction: column; gap: 8px; pointer-events: none;
      background: linear-gradient(to top, color-mix(in srgb, var(--c-raise, #1f1f1f) 94%, transparent) 40%, transparent); }
.row { display: flex; align-items: center; gap: 8px; }
.cap { flex: 1; min-width: 0; font-size: 14px; font-weight: 600; line-height: 1.25; color: var(--c-fg, #f5f5f5); }
.cap small { display: block; font-size: 11px; font-weight: 500; color: var(--c-mute, #888); margin-top: 1px; }
button { pointer-events: auto; display: grid; place-items: center; height: 34px; min-width: 34px; padding: 0 9px; border: 0; border-radius: 999px;
         background: color-mix(in srgb, var(--c-fg, #fff) 10%, transparent); color: var(--c-fg, #fff); font: inherit; font-size: 12px; font-weight: 600; line-height: 1; cursor: pointer; }
button:hover { background: color-mix(in srgb, var(--c-fg, #fff) 16%, transparent); }
button svg { width: 18px; height: 18px; }
button.on { background: var(--c-brand, #e0312b); color: var(--c-brand-ink, #fff); }
.bar { display: flex; gap: 3px; height: 4px; }
.seg { position: relative; border-radius: 2px; overflow: hidden; background: color-mix(in srgb, var(--c-fg, #fff) 16%, transparent); }
.seg i { position: absolute; inset: 0; background: var(--c-brand, #e0312b); transform-origin: left; transform: scaleX(0); }
[hidden] { display: none !important; }
.legend .heat { width: 34px; height: 6px; border-radius: 3px; }
.muscles { position: absolute; top: calc(var(--top, 0px) + 30px); left: 10px; width: max-content; min-width: 112px; max-width: min(200px, 42%); display: flex; flex-direction: column; gap: 5px;
           padding: 7px 8px; border-radius: 10px; background: color-mix(in srgb, var(--c-raise, #1f1f1f) 90%, transparent); box-shadow: 0 1px 2px rgb(0 0 0 / .12); }
.muscles.open { width: min(200px, 42%); }
.muscles .m { display: grid; grid-template-columns: 1fr; gap: 2px; }
.muscles .n { font-size: 11px; font-weight: 600; line-height: 1.2; color: var(--c-fg, #f5f5f5); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.muscles .r { font-size: 10px; line-height: 1.25; color: var(--c-mute, #888); }
.muscles .b { height: 4px; border-radius: 2px; background: color-mix(in srgb, var(--c-fg, #fff) 12%, transparent); overflow: hidden; }
.muscles .b i { display: block; height: 100%; width: 0; border-radius: 2px; transition: width .12s linear, background-color .12s linear; }
.muscles .more { pointer-events: auto; align-self: flex-start; height: 22px; min-width: 0; padding: 0 8px; font-size: 11px; }
.muscles:not(.open) .m:not(:first-child), .muscles:not(.open) .r { display: none; }
:host([compact]) .muscles .r { display: none; }
`;

class Demo {
    constructor(el) {
        this.el = el;
        el._demo = this;
        this.root = el.shadowRoot ?? el.attachShadow({ mode: 'open' });
        this.visible = false;
        this.w = this.h = 0;
        this.t = 0;
        this.speed = 1;
        this.yaw = 0;
        this.pitch = 0;
        this.zoom = 1;
        this.pan = [0, 0];
        this.lastDraw = 0;
        this.lastTick = 0;
        this.dirty = true;
        this.controls = el.hasAttribute('controls');
        this.full = el.hasAttribute('fullscreen');
        this.playing = !reduced.matches;
        this.refresh();
        demos.add(this);
        visibility.observe(el);
        sizes.observe(el);
    }

    /** (Re)reads the attributes: exercise, muscles, figure. Falls back to the element's own content if needed. */
    refresh() {
        const el = this.el;
        this.slug = el.getAttribute('slug');
        this.motion = null;
        if (!MOTIONS[this.slug] || !getStage()) {
            this.root.innerHTML = '<slot></slot>';
            el.removeAttribute('data-anim');
            this.ready = false;
            return;
        }
        this.ready = true;
        this.playing = !reduced.matches;
        this.dirty = true;
        if (this.controls || this.visible) this.ensure();
        wake();
    }

    /** Builds the motion and its UI on first use (thumbnails wait until they scroll into view). */
    ensure() {
        if (this.motion || !this.ready) return;
        const el = this.el;
        const m = this.motion = motion(this.slug);
        const list = (name) => (el.getAttribute(name) || '').split(',').map((s) => s.trim()).filter(Boolean);
        this.demo = { def: m.def, props: m.props, primary: list('primary'), secondary: list('secondary'), build: el.getAttribute('figure') === 'female' ? 'female' : 'male' };
        const tl = m.def.timeline;
        this.poster = m.def.poster ?? (tl.marks.length > 1 ? tl.marks[1].t1 - 0.01 : tl.dur * 0.3);
        this.t = this.controls || !reduced.matches ? 0 : this.poster;
        // Opened full screen from another demo: carry on from the same moment and angle.
        if (el._seed) {
            Object.assign(this, el._seed);
            el._seed = null;
        }
        this.cssW = el.getBoundingClientRect().width;
        this.build();
        this.resize();
    }

    build() {
        const tl = this.motion.def.timeline;
        const label = this.el.getAttribute('label') || '';
        this.root.innerHTML = `<style>${STYLE}</style><canvas role="img" aria-label="${label.replace(/"/g, '&quot;')} – animated form demonstration"></canvas>` + (this.controls ? `
            ${this.motion.def.engine === 2
                ? `<div class="legend"><span>Muscle effort</span><span><i class="heat"></i></span></div>${this.panel()}`
                : '<div class="legend"><span><i class="p"></i>Working</span><span><i class="s"></i>Helping</span></div>'}
            <div class="hint">${!this.full ? 'Drag to turn' : coarse.matches ? 'Drag to turn · pinch to zoom' : 'Drag to turn · scroll to zoom · shift-drag to move'}</div>
            <div class="ui">
                <div class="row">
                    <button class="play" aria-label="Pause">${ICON.pause}</button>
                    <div class="cap" aria-live="polite"></div>
                    <button class="slow" aria-label="Slow motion" title="Slow motion">½×</button>
                    <button class="reset" aria-label="Reset view" title="Reset view" hidden>${ICON.turn}</button>
                    ${this.full
                        ? `<button class="zout" aria-label="Zoom out" title="Zoom out">${ICON.zoomOut}</button><button class="zin" aria-label="Zoom in" title="Zoom in">${ICON.zoomIn}</button>`
                        : `<button class="full" aria-label="Full screen" title="Full screen">${ICON.expand}</button>`}
                </div>
                <div class="bar">${tl.marks.map((m) => `<div class="seg" style="flex:${m.t1 - m.t0}"><i></i></div>`).join('')}</div>
            </div>` : '');
        this.canvas = this.root.querySelector('canvas');
        this.ctx = this.canvas.getContext('2d');
        this.cap = this.root.querySelector('.cap');
        this.segs = [...this.root.querySelectorAll('.seg i')];
        this.bars = [...this.root.querySelectorAll('.muscles .b i')];
        this.capMark = -1;
        if (this.controls) {
            this.legend();
            this.bind();
            this.syncButtons();
        }
    }

    /** 2.0 demos: the muscles the exercise is about, with what each does and a live bar of how hard it works. */
    panel() {
        const focus = this.motion.def.focus ?? [];
        if (!focus.length) return '';
        const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;');
        return `<div class="muscles${this.cssW >= 600 ? ' open' : ''}">${focus.map(([key, label, role]) => {
            const name = label ?? MUSCLES[key.replace(/_[LR]$/, '')]?.[0] ?? key;
            return `<div class="m" title="${esc(role ?? '')}"><div class="n">${esc(name)}</div><div class="r">${esc(role ?? '')}</div><div class="b"><i></i></div></div>`;
        }).join('')}<button class="more" aria-expanded="false" aria-label="Show the muscles at work">+${focus.length - 1}</button></div>`;
    }

    legend() {
        if (!this.controls || !stage) return;
        if (this.motion.def.engine === 2) {
            const p = PALETTES2[stage.theme];
            const heat = this.root.querySelector('.legend .heat');
            if (heat) heat.style.background = `linear-gradient(90deg, ${p.skin}, ${p.low}, ${p.high})`;
            this.heat = [p.low, p.high];
            return;
        }
        const p = PALETTES[stage.theme];
        this.root.querySelector('.legend i.p').style.background = p.primary;
        this.root.querySelector('.legend i.s').style.background = p.secondary;
        this.root.querySelector('.legend span:last-child').hidden = !this.demo.secondary.length;
    }

    bind() {
        const c = this.canvas, root = this.root;
        const pointers = new Map();
        let drag = null, pinch = null, gestured = false;
        const hideHint = () => { root.querySelector('.hint').style.opacity = 0; };
        const spread = () => {
            const [a, b] = [...pointers.values()];
            return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, d: Math.hypot(a.x - b.x, a.y - b.y) || 1 };
        };
        c.addEventListener('pointerdown', (e) => {
            pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
            if (pointers.size === 1) {
                gestured = false;
                // Full screen: shift-drag or right-drag moves the view instead of turning it.
                const moving = this.full && (e.shiftKey || e.button === 2);
                drag = { x: e.clientX, y: e.clientY, yaw: this.yaw, pitch: this.pitch, pan: [...this.pan], moving, moved: false, id: e.pointerId };
            } else if (pointers.size === 2 && this.full) {
                for (const id of pointers.keys()) { try { c.setPointerCapture(id); } catch {} }
                pinch = { ...spread(), zoom: this.zoom, pan: [...this.pan] };
                drag = null;
                gestured = true;
                hideHint();
            }
        });
        c.addEventListener('pointermove', (e) => {
            if (!pointers.has(e.pointerId)) return;
            pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
            if (pinch && pointers.size >= 2) {
                const m = spread();
                this.zoomTo(pinch.zoom * m.d / pinch.d, m.x, m.y, pinch);
                return;
            }
            if (!drag) return;
            const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
            if (!drag.moved && Math.hypot(dx, dy) > 6) {
                drag.moved = true;
                c.setPointerCapture(drag.id);
                c.classList.add('dragging');
                hideHint();
            }
            if (!drag.moved) return;
            if (drag.moving) {
                const h = this.el.clientHeight || 1;
                this.pan = this.clampPan([drag.pan[0] - dx / h / this.zoom, drag.pan[1] + dy / h / this.zoom]);
            } else {
                this.yaw = drag.yaw - dx * 0.45;
                this.pitch = Math.max(-12, Math.min(55, drag.pitch + dy * 0.3));
            }
            this.viewChanged();
        });
        const end = (e, cancelled = false) => {
            pointers.delete(e.pointerId);
            if (pinch) {
                // The finger left after a pinch neither turns the view nor toggles play.
                if (pointers.size < 2) pinch = null;
                return;
            }
            if (!cancelled && drag && !drag.moved && !gestured) this.toggle();
            drag = null;
            c.classList.remove('dragging');
        };
        c.addEventListener('pointerup', (e) => end(e));
        c.addEventListener('pointercancel', (e) => end(e, true));
        c.addEventListener('dblclick', (e) => {
            if (this.full && this.zoom < 1.05) this.zoomTo(2.5, e.clientX, e.clientY);
            else this.resetView();
        });
        if (this.full) {
            c.addEventListener('wheel', (e) => {
                e.preventDefault();
                hideHint();
                this.zoomTo(this.zoom * Math.exp(-e.deltaY * 0.0015), e.clientX, e.clientY);
            }, { passive: false });
            c.addEventListener('contextmenu', (e) => e.preventDefault());
            const centre = () => { const r = this.el.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; };
            root.querySelector('.zin').addEventListener('click', () => this.zoomTo(this.zoom * 1.5, ...centre()));
            root.querySelector('.zout').addEventListener('click', () => this.zoomTo(this.zoom / 1.5, ...centre()));
        } else {
            root.querySelector('.full').addEventListener('click', () => openFull(this));
        }
        root.querySelector('.play').addEventListener('click', () => this.toggle());
        root.querySelector('.slow').addEventListener('click', () => {
            this.speed = this.speed === 1 ? 0.5 : 1;
            this.syncButtons();
        });
        root.querySelector('.reset').addEventListener('click', () => this.resetView());
        root.querySelector('.muscles .more')?.addEventListener('click', (e) => {
            e.stopPropagation();
            const box = root.querySelector('.muscles');
            const open = box.classList.toggle('open');
            e.currentTarget.textContent = open ? 'Less' : `+${box.querySelectorAll('.m').length - 1}`;
            e.currentTarget.setAttribute('aria-expanded', String(open));
        });
    }

    toggle() {
        this.playing = !this.playing;
        this.lastTick = 0;
        this.syncButtons();
        this.dirty = true;
        wake();
    }

    resetView() {
        this.yaw = this.pitch = 0;
        this.zoom = 1;
        this.pan = [0, 0];
        this.viewChanged();
    }

    /** Redraws after the camera moved; the reset button shows whenever the view is not the default. */
    viewChanged() {
        const moved = this.yaw !== 0 || this.pitch !== 0 || Math.abs(this.zoom - 1) > 0.01 || this.pan[0] !== 0 || this.pan[1] !== 0;
        const reset = this.root.querySelector('.reset');
        if (reset) reset.hidden = !moved;
        this.dirty = true;
        wake();
    }

    clampPan([x, y]) {
        const limit = 0.75;
        return [Math.max(-limit, Math.min(limit, x)), Math.max(-limit, Math.min(limit, y))];
    }

    /**
     * Zooms to `zoom`, keeping the point of the scene that was under the screen point (from.x, from.y) at the
     * start of the gesture under (x, y) now – so a pinch zooms where the fingers are and moves with them.
     * Pan is measured in heights of the unzoomed view, so one screen pixel is 1 / (height × zoom) of it.
     */
    zoomTo(zoom, x, y, from = { x, y, zoom: this.zoom, pan: this.pan }) {
        const r = this.el.getBoundingClientRect(), h = r.height || 1;
        const cx = r.left + r.width / 2, cy = r.top + r.height / 2;
        const z = Math.max(ZOOM.min, Math.min(ZOOM.max, zoom));
        this.pan = this.clampPan([
            from.pan[0] + (from.x - cx) / h / from.zoom - (x - cx) / h / z,
            from.pan[1] - (from.y - cy) / h / from.zoom + (y - cy) / h / z,
        ]);
        this.zoom = z;
        this.viewChanged();
    }

    syncButtons() {
        const play = this.root.querySelector('.play');
        play.innerHTML = this.playing ? ICON.pause : ICON.play;
        play.setAttribute('aria-label', this.playing ? 'Pause' : 'Play');
        this.root.querySelector('.slow').classList.toggle('on', this.speed !== 1);
    }

    resize() {
        if (!this.motion) return;
        const r = this.el.getBoundingClientRect();
        let dpr = Math.min(window.devicePixelRatio || 1, 2);
        // A full-screen demo on a big display would otherwise ask the shared renderer for 8+ megapixels.
        const pixels = r.width * r.height * dpr * dpr;
        if (pixels > 4.5e6) dpr *= Math.sqrt(4.5e6 / pixels);
        this.cssW = r.width;
        this.el.toggleAttribute('compact', r.width < 520);
        this.w = Math.round(r.width * dpr);
        this.h = Math.round(r.height * dpr);
        if (this.canvas && (this.canvas.width !== this.w || this.canvas.height !== this.h)) {
            this.canvas.width = this.w;
            this.canvas.height = this.h;
            this.dirty = true;
        }
    }

    /** Thumbnails under ~90 px and reduced-motion thumbnails hold the key position. */
    get animating() {
        if (!this.motion || !this.playing) return false;
        return this.controls || (this.cssW >= 90 && !reduced.matches);
    }

    get interval() {
        return this.controls ? 0 : 1000 / 30;
    }

    advance(now) {
        if (this.lastTick) this.t += Math.min(0.1, (now - this.lastTick) / 1000) * this.speed;
        this.lastTick = now;
    }

    draw(now) {
        this.dirty = false;
        this.lastDraw = now;
        if (!this.animating && !this.controls) this.t = this.poster;
        const def = this.motion.def;
        const cam = { ...def.cam, yaw: def.cam.yaw + this.yaw, pitch: def.cam.pitch + this.pitch, zoom: (def.cam.zoom ?? 1) * this.zoom, userZoom: this.zoom, pan: this.pan };
        let res;
        try {
            res = stage.draw(this.ctx, this.w, this.h, this.demo, this.t, cam);
        } catch (e) {
            console.error(e);
            return;
        }
        if (!res) return;
        if (!this.controls) return;
        const tl = def.timeline, st = res.state;
        if (st.mark !== this.capMark) {
            this.capMark = st.mark;
            this.cap.textContent = st.label;
        }
        if (this.bars?.length && st.activation) {
            const focus = def.focus;
            this.bars.forEach((bar, i) => {
                const a = Math.max(0, Math.min(1, st.activation[focus[i][0]] ?? 0));
                bar.style.width = `${Math.round(a * 100)}%`;
                bar.style.backgroundColor = a > 0.55 ? this.heat[1] : this.heat[0];
            });
        }
        const tt = ((this.t % tl.dur) + tl.dur) % tl.dur;
        tl.marks.forEach((m, i) => {
            const f = tt >= m.t1 ? 1 : tt <= m.t0 ? 0 : (tt - m.t0) / (m.t1 - m.t0);
            this.segs[i].style.transform = `scaleX(${f})`;
        });
    }

    unmount() {
        demos.delete(this);
        visibility.unobserve(this.el);
        sizes.unobserve(this.el);
    }
}

/**
 * The second zoom level: the demo fills the whole screen (true full screen where the browser allows it, e.g. Android;
 * a fixed layer on iPhone), carrying on from the same moment and angle. Escape, the × or leaving full screen closes it
 * and hands the moment back to the demo it came from.
 */
let fullOpen = false;
function openFull(src) {
    if (fullOpen) return;
    fullOpen = true;
    const label = src.el.getAttribute('label') || 'Exercise';
    const wrap = document.createElement('div');
    wrap.className = 'pt-demo-full';
    wrap.setAttribute('role', 'dialog');
    wrap.setAttribute('aria-modal', 'true');
    wrap.setAttribute('aria-label', `${label} – full screen`);
    const el = document.createElement('pt-demo');
    for (const name of ['slug', 'label', 'primary', 'secondary', 'figure']) {
        if (src.el.hasAttribute(name)) el.setAttribute(name, src.el.getAttribute(name));
    }
    el.setAttribute('controls', '');
    el.setAttribute('fullscreen', '');
    el.setAttribute('data-anim', '');
    el._seed = { t: src.t, yaw: src.yaw, pitch: src.pitch, speed: src.speed, playing: src.playing };
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'pt-demo-full-close';
    close.setAttribute('aria-label', 'Close full screen');
    close.innerHTML = ICON.close;
    wrap.append(el, close);

    src.suspended = true;
    const scroll = document.documentElement.style.overflow;
    document.documentElement.style.overflow = 'hidden';

    const onKey = (e) => {
        if (e.key !== 'Escape') return;
        e.stopPropagation(); // the exercise sheet underneath closes on Escape too
        done();
    };
    const onFullscreen = () => { if (!document.fullscreenElement) done(); };
    function done() {
        if (!fullOpen) return;
        fullOpen = false;
        const d = el._demo;
        if (d?.motion) Object.assign(src, { t: d.t, speed: d.speed, playing: d.playing, yaw: d.yaw, pitch: d.pitch });
        src.suspended = false;
        src.lastTick = 0;
        if (src.motion) {
            src.syncButtons();
            src.viewChanged();
        }
        document.removeEventListener('keydown', onKey, true);
        document.removeEventListener('fullscreenchange', onFullscreen);
        if (document.fullscreenElement === wrap) document.exitFullscreen?.().catch(() => {});
        wrap.remove();
        document.documentElement.style.overflow = scroll;
        src.root.querySelector('.full')?.focus();
        wake();
    }
    close.addEventListener('click', done);
    document.addEventListener('keydown', onKey, true);
    document.body.append(wrap);
    close.focus();
    wrap.requestFullscreen?.()
        .then(() => document.addEventListener('fullscreenchange', onFullscreen))
        .catch(() => { /* not allowed here (iPhone): the fixed layer already fills the screen */ });
}

export function mount(el) {
    if (el._demo) {
        if (!demos.has(el._demo)) {
            demos.add(el._demo);
            visibility.observe(el);
            sizes.observe(el);
        }
        el._demo.refresh();
        return;
    }
    new Demo(el);
}
