/*
 * How the 2.0 figure's muscles work, from the mechanics of the pose rather than by hand:
 *
 *   muscleLengths(rig)   each muscle's length now / at rest, along its line from origin to insertion (via a wrap point
 *                        where it bends round a joint). Shorter than rest → it bulges (figure.js).
 *   jointDemand(…)       the torque the load puts on a joint about a movement axis: what the muscles have to produce.
 *   loopMax(…)           the largest demand over an exercise loop, to scale activation 0–1.
 *   phase(…)             concentric (lifting) / eccentric (lowering) / holding, from the joint's movement: lowering
 *                        the same load takes less muscle activity (~70 % here), as EMG studies show.
 */
import { Vector3 } from 'three';
import { solve } from '../rig.js';
import { BIND } from './bones.js';

const v3 = (a) => new Vector3(a[0], a[1], a[2]);
const pt = (rig, side, [bone, p]) => {
    const sided = !['pelvis', 'spine', 'chest', 'neck', 'head'].includes(bone);
    const f = rig.frames[sided ? bone + side : bone];
    const s = side === 'R' ? -1 : 1;
    return v3([s * p[0], p[1], p[2]]).applyQuaternion(f.q).add(f.p);
};

/** Muscle lines (left side; frames as anatomy.js): origin, wrap points, insertion. */
const PATHS = {
    delt_side: [['clav', [0.152, 0.03, -0.044]], ['upperArm', [0.05, -0.02, 0]], ['upperArm', [0.03, -0.15, 0]]],
    delt_front: [['clav', [0.11, 0.025, 0.0]], ['upperArm', [0.035, -0.02, 0.04]], ['upperArm', [0.025, -0.15, 0.01]]],
    delt_rear: [['clav', [0.12, 0.0, -0.09]], ['upperArm', [0.03, -0.02, -0.045]], ['upperArm', [0.025, -0.15, -0.01]]],
    biceps_long: [['clav', [0.155, 0.02, -0.045]], ['upperArm', [0.0, -0.05, 0.03]], ['upperArm', [0.0, -0.27, 0.032]], ['foreArm', [0, -0.035, 0.012]]],
    biceps_short: [['clav', [0.13, -0.01, 0.02]], ['upperArm', [-0.012, -0.06, 0.03]], ['upperArm', [-0.004, -0.27, 0.032]], ['foreArm', [0, -0.035, 0.012]]],
    brachialis: [['upperArm', [0, -0.15, 0.016]], ['upperArm', [0, -0.27, 0.024]], ['foreArm', [0, -0.03, 0.006]]],
    brachioradialis: [['upperArm', [0.025, -0.21, 0.012]], ['upperArm', [0.02, -0.28, 0.025]], ['foreArm', [0.01, -0.24, 0.02]]],
    triceps_long: [['clav', [0.15, -0.03, -0.05]], ['upperArm', [0, -0.1, -0.036]], ['upperArm', [0, -0.29, -0.036]], ['foreArm', [0, 0.012, -0.03]]],
    triceps_lat: [['upperArm', [0.02, -0.06, -0.03]], ['upperArm', [0, -0.29, -0.036]], ['foreArm', [0, 0.012, -0.03]]],
    triceps_med: [['upperArm', [0, -0.16, -0.025]], ['upperArm', [0, -0.29, -0.036]], ['foreArm', [0, 0.012, -0.03]]],
    pec_sternal: [['chest', [0.02, 0.1, 0.1]], ['upperArm', [0.015, -0.08, 0.02]]],
    pec_clav: [['clav', [0.06, 0.005, 0.015]], ['upperArm', [0.015, -0.07, 0.02]]],
    lats: [['spine', [0.05, 0.05, -0.09]], ['chest', [0.13, 0.12, -0.05]], ['upperArm', [0, -0.08, -0.01]]],
    teres_major: [['clav', [0.088, -0.17, -0.098]], ['upperArm', [-0.008, -0.075, -0.018]]],
    traps_upper: [['neck', [0.012, 0.07, -0.035]], ['clav', [0.13, 0.036, -0.036]]],
    traps_mid: [['chest', [0.004, 0.25, -0.095]], ['clav', [0.12, 0, -0.075]]],
    traps_lower: [['chest', [0.004, 0.04, -0.112]], ['clav', [0.06, -0.035, -0.108]]],
    quads_rf: [['pelvis', [0.072, 0.03, 0.072]], ['thigh', [0, -0.42, 0.05]], ['shin', [0, -0.06, 0.04]]],
    quads_vl: [['thigh', [0.04, -0.1, 0.02]], ['thigh', [0, -0.42, 0.05]], ['shin', [0, -0.06, 0.04]]],
    quads_vm: [['thigh', [-0.03, -0.2, 0.02]], ['thigh', [0, -0.42, 0.05]], ['shin', [0, -0.06, 0.04]]],
    hamstrings: [['pelvis', [0.06, -0.06, -0.07]], ['thigh', [0, -0.42, -0.04]], ['shin', [0.03, -0.04, -0.02]]],
    glute_max: [['pelvis', [0.03, 0.08, -0.11]], ['pelvis', [0.09, -0.05, -0.11]], ['thigh', [0.035, -0.1, -0.03]]],
    gastroc: [['thigh', [0, -0.4, -0.03]], ['shin', [0, -0.3, -0.045]], ['foot', [0, -0.04, -0.06]]],
    soleus: [['shin', [0, -0.12, -0.03]], ['foot', [0, -0.04, -0.06]]],
    abs: [['pelvis', [0.03, 0.0, 0.07]], ['spine', [0.03, 0.09, 0.105]], ['chest', [0.03, 0.03, 0.105]]],
    erectors: [['pelvis', [0.03, 0.03, -0.085]], ['spine', [0.035, 0.09, -0.08]], ['chest', [0.036, 0.13, -0.097]]],
};

function pathLength(rig, side, path) {
    let len = 0;
    let prev = pt(rig, side, path[0]);
    for (let i = 1; i < path.length; i++) {
        const p = pt(rig, side, path[i]);
        len += p.distanceTo(prev);
        prev = p;
    }
    return len;
}

let rest = null;
/** Each muscle's length relative to rest (the bind pose): { delt_side_L: 0.83, … }. */
export function muscleLengths(rig) {
    if (!rest) {
        const b = solve(BIND);
        rest = {};
        for (const [k, p] of Object.entries(PATHS)) for (const s of ['L', 'R']) rest[k + '_' + s] = pathLength(b, s, p);
    }
    const out = {};
    for (const [k, p] of Object.entries(PATHS)) for (const s of ['L', 'R']) out[k + '_' + s] = pathLength(rig, s, p) / rest[k + '_' + s];
    return out;
}

/**
 * Torque (N·m) a force puts on a joint about `axis` (world, unit): positive when it turns the limb the way the
 * muscles must resist. force and point are world vectors.
 */
export function jointDemand(joint, axis, force, point) {
    const r = point.clone().sub(joint);
    return -new Vector3().crossVectors(r, force).dot(axis);
}

/** Smooth 0→1 between a and b. */
export const ramp = (x, a, b) => {
    const t = Math.min(1, Math.max(0, (x - a) / (b - a)));
    return t * t * (3 - 2 * t);
};

/** Largest value of fn(state, rig) over a timeline loop (sampled). */
export function loopMax(timeline, fn, n = 72) {
    let max = 1e-6;
    for (let i = 0; i < n; i++) {
        const st = timeline.at((timeline.dur * i) / n);
        max = Math.max(max, fn(st, solve(st.pose)));
    }
    return max;
}

/**
 * Lifting (1), lowering (~0.7) or holding (0.9): how hard the muscles work for the same torque in each phase.
 * `angle(rig)` is the joint angle that grows as the muscle shortens.
 */
export function phase(timeline, t, angle, rig) {
    const before = solve(timeline.at(t - 0.06).pose);
    const v = (angle(rig) - angle(before)) / 0.06;
    if (v > 12) return 1;
    if (v < -12) return 0.7;
    return 0.9 + Math.max(-0.2, Math.min(0.1, v / 120));
}

/** Angle (°) between two world directions. */
export const angleBetween = (a, b) => (Math.acos(Math.max(-1, Math.min(1, a.clone().normalize().dot(b.clone().normalize())))) * 180) / Math.PI;

