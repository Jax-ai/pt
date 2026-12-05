/*
 * Shared building blocks for the exercise motions.
 */
import { solve, BODY } from '../rig.js';

export { BODY, solve };

/** Camera: yaw 0 looks at the figure's front, -90 at its right side (figure faces screen right); fit = [w, h] metres. */
export const cam = (yaw, pitch, at, fit) => ({ yaw, pitch, at, fit });

/** Feet planted on the floor (both, mirrored): x = half the stance width, toe-out yaw. */
export const feet = (x = 0.11, yaw = 8, z = 0, extra = {}) => ({ plant: { at: [x, 0, z], yaw, ...extra } });

/** 0→1 smoothstep. */
export const smooth = (t) => (t <= 0 ? 0 : t >= 1 ? 1 : t * t * (3 - 2 * t));
export const mix = (a, b, t) => a + (b - a) * t;
export const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
export const RAD = Math.PI / 180;

/** Memoise a value computed from a solved pose (e.g. where the shoulders are at the start). */
export function measure(pose, fn) {
    return fn(solve(pose));
}

/** Arms hanging by the sides (FK), elbows soft. */
export const armsDown = (extra = {}) => ({ sh: [4, 6, 0], el: 8, ...extra });

/** Neutral standing pose. */
export const stand = (extra = {}) => ({ root: { p: [0, BODY.hip - 0.012, 0] }, legs: feet(), arms: armsDown(), ...extra });

/** Rotate a whole pose about the vertical axis by `deg` (positive turns the figure to its left): root, feet, hands, anchors. */
export function turn(pose, deg) {
    const c = Math.cos(deg * RAD), s = Math.sin(deg * RAD);
    const rot = (v) => [v[0] * c + v[2] * s, v[1], -v[0] * s + v[2] * c];
    const mirror = (v) => [-v[0], v[1], v[2]];
    const VEC = ['to', 'pole', 'grip', 'palm', 'fingers', 'at'];
    const limb = (spec, right) => {
        if (!spec) return spec;
        const out = { ...spec };
        for (const key of ['ik', 'plant']) {
            if (!spec[key] || (spec[key].frame && spec[key].frame !== 'world')) continue;
            const o = { ...spec[key] };
            for (const k of VEC) if (o[k]) o[k] = rot(right ? mirror(o[k]) : o[k]);
            if (key === 'plant') o.dir = (o.dir ?? 0) + deg;
            out[key] = o;
        }
        return out;
    };
    const out = { ...pose };
    const r = pose.root?.r ?? [0, 0, 0];
    out.root = { ...pose.root, p: rot(pose.root?.p ?? [0, BODY.hip, 0]), r: [r[0], r[1] + deg, r[2]] };
    out.armL = limb(pose.armL ?? pose.arms, false);
    out.armR = limb(pose.armR ?? pose.arms, !pose.armR);
    out.legL = limb(pose.legL ?? pose.legs, false);
    out.legR = limb(pose.legR ?? pose.legs, !pose.legR);
    delete out.arms;
    delete out.legs;
    if (pose.anchor) out.anchor = { ...pose.anchor, to: rot(pose.anchor.to) };
    return out;
}
