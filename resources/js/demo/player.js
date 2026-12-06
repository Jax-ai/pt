/*
 * Runs every <pt-demo> on the page (see register.js) through one shared Stage: visible demos animate (thumbnails at
 * 30 fps, demos with controls at full rate), tiny ones and reduced-motion users get a still of the key position.
 * Demos with `controls` show the phase caption and tempo bar, play/pause, slow motion and drag-to-turn.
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
        if (!d.visible || !d.ready) continue;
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
};

const STYLE = `
:host { display: block; position: relative; overflow: hidden; contain: content; }
canvas { position: absolute; inset: 0; width: 100%; height: 100%; display: block; }
:host([controls]) canvas { cursor: grab; touch-action: pan-y; }
:host([controls]) canvas.dragging { cursor: grabbing; }
.legend { position: absolute; top: 10px; left: 12px; display: flex; gap: 12px; font-size: 11px; font-weight: 500; color: var(--c-dim, #999); pointer-events: none; }
.legend span { display: inline-flex; align-items: center; gap: 5px; }
.legend i { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
.hint { position: absolute; top: 10px; right: 12px; font-size: 11px; color: var(--c-mute, #888); pointer-events: none; transition: opacity .4s; }
.ui { position: absolute; left: 0; right: 0; bottom: 0; padding: 28px 10px 10px; display: flex; flex-direction: column; gap: 8px; pointer-events: none;
      background: linear-gradient(to top, color-mix(in srgb, var(--c-raise, #1f1f1f) 94%, transparent) 40%, transparent); }
.row { display: flex; align-items: center; gap: 8px; }
.cap { flex: 1; min-width: 0; font-size: 14px; font-weight: 600; line-height: 1.25; color: var(--c-fg, #f5f5f5); }
.cap small { display: block; font-size: 11px; font-weight: 500; color: var(--c-mute, #888); margin-top: 1px; }
button { pointer-events: auto; display: grid; place-items: center; height: 34px; min-width: 34px; padding: 0 9px; border: 0; border-radius: 999px;
         background: color-mix(in srgb, var(--c-fg, #fff) 10%, transparent); color: var(--c-fg, #fff); font: 600 12px/1 inherit; cursor: pointer; }
button:hover { background: color-mix(in srgb, var(--c-fg, #fff) 16%, transparent); }
button svg { width: 18px; height: 18px; }
button.on { background: var(--c-brand, #e0312b); color: var(--c-brand-ink, #fff); }
.bar { display: flex; gap: 3px; height: 4px; }
.seg { position: relative; border-radius: 2px; overflow: hidden; background: color-mix(in srgb, var(--c-fg, #fff) 16%, transparent); }
.seg i { position: absolute; inset: 0; background: var(--c-brand, #e0312b); transform-origin: left; transform: scaleX(0); }
[hidden] { display: none !important; }
.legend .heat { width: 34px; height: 6px; border-radius: 3px; }
.muscles { position: absolute; top: 30px; left: 10px; width: max-content; min-width: 112px; max-width: min(200px, 42%); display: flex; flex-direction: column; gap: 5px;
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
        this.lastDraw = 0;
        this.lastTick = 0;
        this.dirty = true;
        this.controls = el.hasAttribute('controls');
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
            <div class="hint">Drag to turn</div>
            <div class="ui">
                <div class="row">
                    <button class="play" aria-label="Pause">${ICON.pause}</button>
                    <div class="cap" aria-live="polite"></div>
                    <button class="slow" aria-label="Slow motion" title="Slow motion">½×</button>
                    <button class="reset" aria-label="Reset view" title="Reset view" hidden>${ICON.turn}</button>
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
        let drag = null;
        c.addEventListener('pointerdown', (e) => {
            drag = { x: e.clientX, y: e.clientY, yaw: this.yaw, pitch: this.pitch, moved: false, id: e.pointerId };
        });
        c.addEventListener('pointermove', (e) => {
            if (!drag) return;
            const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
            if (!drag.moved && Math.hypot(dx, dy) > 6) {
                drag.moved = true;
                c.setPointerCapture(drag.id);
                c.classList.add('dragging');
                root.querySelector('.hint').style.opacity = 0;
            }
            if (drag.moved) {
                this.yaw = drag.yaw - dx * 0.45;
                this.pitch = Math.max(-12, Math.min(55, drag.pitch + dy * 0.3));
                root.querySelector('.reset').hidden = false;
                this.dirty = true;
                wake();
            }
        });
        const end = () => {
            if (drag && !drag.moved) this.toggle();
            drag = null;
            c.classList.remove('dragging');
        };
        c.addEventListener('pointerup', end);
        c.addEventListener('pointercancel', () => { drag = null; c.classList.remove('dragging'); });
        c.addEventListener('dblclick', () => this.resetView());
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
        this.root.querySelector('.reset').hidden = true;
        this.dirty = true;
        wake();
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
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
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
        const cam = { ...def.cam, yaw: def.cam.yaw + this.yaw, pitch: def.cam.pitch + this.pitch };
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
