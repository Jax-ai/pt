/*
 * Timelines for the demos. Every exercise animates a few named parameters (depth, bar height, crank angle …) and a
 * build(k, t) function turns them into a pose (rig.js) with the equipment state in pose.props.
 *
 *   phases(start, steps, build)     reps: each step eases the parameters to new values at real lifting tempo
 *   cycle({ period, build, … })      continuous motion (cardio, walking): build(u, t) with u the 0–1 phase of a cycle
 *
 * Both return { dur, marks: [{ label, t0, t1, effort }], at(t) → { pose, effort, label, mark } }.
 */

export const EASE = {
    lin: (t) => t,
    io: (t) => (1 - Math.cos(Math.PI * t)) / 2,
    in: (t) => t * t,
    out: (t) => 1 - (1 - t) * (1 - t),
    io3: (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2),
};

/** Interpolates numbers, arrays and objects of numbers; anything else snaps at the midpoint. */
export function lerp(a, b, t) {
    if (typeof a === 'number' && typeof b === 'number') return a + (b - a) * t;
    if (Array.isArray(a) && Array.isArray(b)) return a.map((v, i) => lerp(v, b[i] ?? v, t));
    if (a && b && typeof a === 'object' && typeof b === 'object') {
        const out = {};
        for (const k of new Set([...Object.keys(a), ...Object.keys(b)])) out[k] = k in a && k in b ? lerp(a[k], b[k], t) : (k in b ? b[k] : a[k]);
        return out;
    }
    return t < 0.5 ? a : b;
}

/**
 * @param {object} start   parameters at the start of the loop (the loop must end where it starts)
 * @param {Array<{to?: object, dur: number, ease?: string, label?: string, effort?: number}>} steps
 * @param {(k: object, t: number) => object} build
 */
export function phases(start, steps, build) {
    const keys = [start];
    for (const s of steps) keys.push({ ...keys[keys.length - 1], ...(s.to ?? {}) });
    let t = 0;
    const marks = steps.map((s, i) => {
        const m = { label: s.label ?? '', t0: t, t1: t + s.dur, effort: s.effort ?? 0.3, ease: EASE[s.ease ?? 'io'], from: keys[i], to: keys[i + 1] };
        t += s.dur;
        return m;
    });
    const dur = t;
    return {
        dur, marks,
        at(time) {
            const tt = ((time % dur) + dur) % dur;
            let i = marks.findIndex((m) => tt < m.t1);
            if (i < 0) i = marks.length - 1;
            const m = marks[i];
            const u = Math.min(1, Math.max(0, (tt - m.t0) / (m.t1 - m.t0)));
            const k = lerp(m.from, m.to, m.ease(u));
            const prev = marks[(i - 1 + marks.length) % marks.length].effort;
            const effort = prev + (m.effort - prev) * Math.min(1, u / 0.25);
            return { pose: build(k, tt), effort, label: m.label, mark: i };
        },
    };
}

/**
 * Continuous motion. `segments` (optional) vary the pace: [{ label, dur, speed, effort }] — speed scales cycles per
 * second, so interval workouts can alternate hard and easy work. build(u, t, seg) gets the cycle phase u in 0–1.
 */
export function cycle({ period, build, segments = null, label = '', effort = 0.6 }) {
    const segs = segments ?? [{ label, dur: period * 3, speed: 1, effort }];
    let t = 0, phase = 0;
    const marks = segs.map((s) => {
        const m = { label: s.label, t0: t, t1: t + s.dur, effort: s.effort ?? effort, speed: s.speed ?? 1, phase0: phase, seg: s };
        t += s.dur;
        phase += s.dur * (s.speed ?? 1) / period;
        return m;
    });
    // Round the total number of cycles so the loop is seamless.
    const total = Math.max(1, Math.round(phase));
    const scale = total / phase;
    const dur = t;
    return {
        dur, marks,
        at(time) {
            const tt = ((time % dur) + dur) % dur;
            let i = marks.findIndex((m) => tt < m.t1);
            if (i < 0) i = marks.length - 1;
            const m = marks[i];
            const ph = (m.phase0 + (tt - m.t0) * m.speed / period) * scale;
            const u = ph - Math.floor(ph);
            const prev = marks[(i - 1 + marks.length) % marks.length].effort;
            const effort = marks.length > 1 ? prev + (m.effort - prev) * Math.min(1, (tt - m.t0) / 0.6) : m.effort;
            return { pose: build(u, tt, m.seg, ph), effort, label: m.label, mark: i };
        },
    };
}

/** Smooth 0→1→0 bump over a cycle phase u (peak at `peak`). */
export const bump = (u, peak = 0.5, width = 0.5) => {
    const d = Math.min(Math.abs(u - peak), 1 - Math.abs(u - peak));
    return d >= width ? 0 : (1 + Math.cos(Math.PI * d / width)) / 2;
};
/** Sine helpers in cycle phase. */
export const sin = (u, off = 0) => Math.sin(2 * Math.PI * (u + off));
export const cos = (u, off = 0) => Math.cos(2 * Math.PI * (u + off));
/** Weighted sum of numbers or (nested) arrays of numbers: comb([[v, w], …]). */
function comb(terms) {
    const v0 = terms[0][0];
    if (typeof v0 === 'number') return terms.reduce((s, [v, w]) => s + v * w, 0);
    return v0.map((_, i) => comb(terms.map(([v, w]) => [v[i], w])));
}

/**
 * Smooth looping curve through keyframes pts [[u, value]] (u 0–1; value a number or array): a periodic cubic
 * (Catmull-Rom tangents), so motion flows through the keys instead of stopping at each one.
 */
export function loopCurve(pts) {
    const P = [...pts].sort((a, b) => a[0] - b[0]);
    const n = P.length;
    const U = (i) => P[((i % n) + n) % n][0] + Math.floor(i / n);
    const V = (i) => P[((i % n) + n) % n][1];
    return (u) => {
        u = ((u % 1) + 1) % 1;
        let i = -1;
        for (let j = 0; j < n; j++) if (P[j][0] <= u) i = j;
        const u0 = U(i), u1 = U(i + 1), h = u1 - u0 || 1, s = (u - u0) / h;
        const t0 = h / (U(i + 1) - U(i - 1)), t1 = h / (U(i + 2) - U(i));
        const h00 = 2 * s ** 3 - 3 * s ** 2 + 1, h10 = s ** 3 - 2 * s ** 2 + s, h01 = -2 * s ** 3 + 3 * s ** 2, h11 = s ** 3 - s ** 2;
        // Hermite with tangents m0 = (V(i+1) − V(i−1))·t0 and m1 = (V(i+2) − V(i))·t1, expanded per keyframe.
        return comb([[V(i), h00 - h11 * t1], [V(i + 1), h01 + h10 * t0], [V(i - 1), -h10 * t0], [V(i + 2), h11 * t1]]);
    };
}
