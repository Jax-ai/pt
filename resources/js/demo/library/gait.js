/*
 * Walking gait shared by the carries and the walking cardio. One cycle is a stride (two steps), u 0 = left heel strike.
 * Feet are placed relative to the hips, as on a treadmill: the standing foot slides back at walking speed. Pass
 * `travel` (metres walked so far) to walk over the floor instead – the standing foot then stays put.
 */
import { mix, smooth } from './common.js';

const RAD = Math.PI / 180;
const STANCE = 0.6;
const TAU = 2 * Math.PI;

/** One foot at gait phase u: where it is (relative to the hips), how its sole tilts and how far its heel is up. */
function foot(u, step, lift) {
    const reach = 0.6 * step;
    if (u < STANCE) {
        const k = u / STANCE;
        return { z: mix(reach, -reach, k), y: 0, pitch: 14 * (1 - smooth(k / 0.16)), heel: 40 * smooth((k - 0.66) / 0.34) };
    }
    const k = (u - STANCE) / (1 - STANCE);
    return {
        z: mix(-reach, reach, smooth(k)),
        y: lift * Math.sin(Math.PI * Math.min(1, k * 1.15)),
        pitch: mix(-14, 14, smooth((k - 0.25) / 0.75)),
        heel: 40 * (1 - smooth(k / 0.35)),
    };
}

/**
 * The lower body and trunk for a walking stride: { root, legL, legR, spine, chest, swing } where swing (−1…1) is how far
 * the left arm is forward. step = step length (m), incline = treadmill slope (°), lean = trunk lean (°), floor = deck height,
 * back = feet set behind the hips (m), heelUp = heels kept off the ground (°, pushing through the balls of the feet).
 */
export function walk(u, { step = 0.6, width = 0.1, lift = 0.075, incline = 0, travel = 0, lean = 3, hip = 0.875, floor = 0, back = 0, heelUp = 0 } = {}) {
    const tanI = Math.tan(incline * RAD);
    const place = (f, x) => ({
        plant: { at: [x, floor + f.y + (f.z - back) * tanI, f.z - back + travel], pitch: f.pitch * (heelUp ? 0.3 : 1) + incline, heel: Math.max(f.heel, heelUp), yaw: 6 },
    });
    const L = foot(u, step, lift), R = foot((u + 0.5) % 1, step, lift);
    const c = Math.cos(TAU * u), s = Math.sin(TAU * u);
    return {
        root: { p: [0.018 * s, floor + hip - 0.018 * Math.cos(2 * TAU * u), travel], r: [lean + incline * 0.4, -4 * c, 2.5 * s] },
        spine: [0, 0, 3 * c], chest: [0, 0, 3 * c], neck: [-lean, 0, -1.5 * c],
        legL: place(L, width), legR: place(R, -width),
        swing: -c,
    };
}

/** Arms swinging with the stride (FK): the arm opposite the forward leg comes forward. */
export const swingArms = (swing, { amp = 18, el = 16, abd = 6 } = {}) => ({
    armL: { sh: [amp * swing, abd, 0], el: el + 8 * Math.max(0, swing), sup: 10 },
    armR: { sh: [-amp * swing, abd, 0], el: el + 8 * Math.max(0, -swing), sup: 10 },
});
