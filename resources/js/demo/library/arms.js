/*
 * Curls and triceps work.
 */
import { phases } from '../timeline.js';
import { M, band, bench, box, cableBar, cableColumn, dumbbells, ezBar, fixed, gobletDumbbell, handsMid, rbox, rope, ropeEnd } from '../props.js';
import { BODY, cam, feet, mix, solve } from './common.js';

/** Standing curl: c 0 = arms straight, 1 = fully curled. sup = how far the palms turn up (90 palms forward, 0 hammer). */
function standingCurl({ c }, { sup = 90, sh = [2, 8, 0] } = {}) {
    return {
        root: { p: [0, BODY.hip - 0.012, 0] },
        legs: feet(0.11, 8),
        neck: [4, 0, 0],
        arms: { sh: [mix(sh[0], 14, c), sh[1], sh[2]], el: mix(6, 138, c), sup, wr: mix(0, 10, c), clav: [0, -6] },
    };
}
const curlSteps = (up, top = 'Squeeze') => [
    { label: 'Elbows pinned to your sides', dur: 0.7, effort: 0.3 },
    { label: up, dur: 1.0, to: { c: 1 }, effort: 1 },
    { label: top, dur: 0.3, effort: 0.9 },
    { label: 'Lower slowly · 2–3 s', dur: 2.2, to: { c: 0 }, effort: 0.5 },
];

/** Seated at a preacher bench: upper arms down the 45° pad. c 0 = almost straight, 1 = curled. */
const PREACHER = { root: { p: [0, 0.68, -0.05], r: [12, 0, 0] }, spine: [4, 0, 0], chest: [4, 0, 0], neck: [-6, 0, 0], legs: { plant: { at: [0.17, 0, 0.18], yaw: 10, pole: [0.2, 0.2, 1] } } };
const preacherArm = (c) => ({ sh: [62, 6, 0], el: mix(14, 128, c), sup: 90, wr: mix(0, 8, c), clav: [-4, 6] });

/** The preacher pad under the upper arms, computed from where they lie. */
function preacherBench() {
    const r = solve({ ...PREACHER, arms: preacherArm(0) });
    const sh = r.points.shoulderL, el = r.frames.foreArmL.p;
    const dir = el.clone().sub(sh).normalize();
    const tilt = Math.atan2(-dir.y, dir.z) * 180 / Math.PI;
    const c = sh.clone().add(el).multiplyScalar(0.5);
    const n = [0, -Math.cos(tilt * Math.PI / 180), -Math.sin(tilt * Math.PI / 180)];
    const pad = [0, c.y + n[1] * 0.075, c.z + n[2] * 0.075];
    return fixed(
        rbox([0.56, 0.07, 0.4], pad, 0.03, M.pad, [tilt, 0, 0]),
        box([0.07, pad[1] - 0.12, 0.07], [0, (pad[1] - 0.12) / 2, pad[2] - 0.1], M.steel),
        rbox([0.36, 0.07, 0.32], [0, 0.56, -0.08], 0.03, M.pad), box([0.07, 0.52, 0.07], [0, 0.26, -0.1], M.steel),
        box([0.5, 0.05, 0.9], [0, 0.025, 0.05], M.steel),
    );
}

/** Pushdown arms (FK): p 0 = forearms level, 1 = arms straight; `spread` the hands at the bottom (rope). */
const pushdown = (p, spread = 0) => ({ sh: [mix(14, 4, p), mix(6, 6 + spread, p), 0], el: mix(96, 4, p), sup: 0, clav: [0, -6] });

export default {
    'dumbbell-curl': () => ({
        cam: cam(-52, 6, [0, 1.0, 0.02], [1.15, 2.0]),
        props: () => dumbbells(),
        timeline: phases({ c: 0 }, curlSteps('Curl up, palms facing you'), (k) => standingCurl(k)),
    }),
    'hammer-curl': () => ({
        cam: cam(-52, 6, [0, 1.0, 0.02], [1.15, 2.0]),
        props: () => dumbbells(),
        timeline: phases({ c: 0 }, curlSteps('Curl up, palms facing in', 'Thumbs up at the top'), (k) => standingCurl(k, { sup: 0 })),
    }),
    'ez-bar-curl': () => ({
        cam: cam(-50, 6, [0, 1.0, 0.04], [1.25, 2.0]),
        props: () => [ezBar({ plates: 1 })],
        timeline: phases({ c: 0 }, curlSteps('Curl the bar up to your shoulders', 'Elbows stay by your sides'), (k) => standingCurl(k, { sup: 62, sh: [4, 2, -12] })),
    }),
    'cable-curl': () => {
        const pulley = [0, 0.12, 0.5];
        return {
            cam: cam(-62, 6, [0, 1.0, 0.25], [1.5, 2.05]),
            props: () => [cableColumn({ pulley, end: (rig) => handsMid(rig, 0), attachment: cableBar({ len: 0.5 }) })],
            timeline: phases({ c: 0 }, curlSteps('Curl the bar up to your shoulders'), (k) => ({ ...standingCurl(k), root: { p: [0, BODY.hip - 0.012, -0.02], r: [-3, 0, 0] } })),
        };
    },
    'incline-dumbbell-curl': () => ({
        cam: cam(-62, 8, [0, 0.8, -0.1], [1.6, 1.7]),
        props: () => [bench({ z0: -0.8, z1: 0.42, incline: 55, hinge: -0.1 }), ...dumbbells()],
        timeline: phases({ c: 0 }, [
            { label: 'Lie back, arms hanging straight down', dur: 0.7, effort: 0.35 },
            { label: 'Curl up, upper arms still', dur: 1.0, to: { c: 1 }, effort: 1 },
            { label: 'Squeeze', dur: 0.3, effort: 0.9 },
            { label: 'Lower slowly into a full stretch · 2–3 s', dur: 2.2, to: { c: 0 }, effort: 0.5 },
        ], ({ c }) => ({
            root: { p: [0, 0.57, -0.02], r: [-35, 0, 0] }, spine: [-2, 0, 0], chest: [-4, 0, 0], neck: [10, 0, 0],
            legs: { plant: { at: [0.2, 0, 0.46], yaw: 12 } },
            arms: { sh: [mix(-36, -26, c), 8, 0], el: mix(4, 136, c), sup: 90, wr: mix(0, 10, c), clav: [0, -8] },
        })),
    }),
    'preacher-curl': () => ({
        cam: cam(-74, 6, [0, 0.95, 0.12], [1.5, 1.6]),
        props: () => [preacherBench(), ezBar({ plates: 1 })],
        timeline: phases({ c: 0 }, [
            { label: 'Armpits snug on the top of the pad', dur: 0.7, effort: 0.35 },
            { label: 'Curl up – elbows stay on the pad', dur: 1.0, to: { c: 1 }, effort: 1 },
            { label: 'Squeeze', dur: 0.3, effort: 0.9 },
            { label: 'Lower slowly to almost straight · 2–3 s', dur: 2.4, to: { c: 0 }, effort: 0.55 },
        ], ({ c }) => ({ ...PREACHER, arms: { ...preacherArm(c), sh: [62, 2, -10], sup: 62 } })),
    }),
    'one-arm-dumbbell-preacher-curl': () => ({
        cam: cam(-74, 6, [0, 0.95, 0.12], [1.5, 1.6]),
        props: () => [preacherBench(), ...dumbbells()],
        timeline: phases({ c: 0 }, [
            { label: 'Arm over the pad, armpit snug', dur: 0.7, effort: 0.35 },
            { label: 'Curl up – elbow stays on the pad', dur: 1.0, to: { c: 1 }, effort: 1 },
            { label: 'Squeeze', dur: 0.3, effort: 0.9 },
            { label: 'Lower slowly to almost straight · 2–3 s', dur: 2.4, to: { c: 0 }, effort: 0.55 },
        ], ({ c }) => ({
            ...PREACHER,
            props: { dbL: false },
            armL: { sh: [62, 2, 0], el: 22, sup: 60, wr: 0, clav: [-4, 6] },
            armR: preacherArm(c),
        })),
    }),
    'triceps-rope-pushdown': () => {
        const pulley = [0, 2.1, 0.36];
        return {
            cam: cam(-62, 6, [0, 1.15, 0.15], [1.5, 2.25]),
            props: () => [cableColumn({ pulley, end: (rig) => ropeEnd(rig, 0.14, pulley), attachment: rope({ toward: pulley, lift: 0.14 }) })],
            timeline: phases({ p: 0 }, [
                { label: 'Stand tall, elbows tucked at your sides', dur: 0.6, effort: 0.35 },
                { label: 'Push down to straight arms', dur: 0.9, to: { p: 1 }, effort: 1 },
                { label: 'Spread the rope apart at the bottom', dur: 0.4, effort: 1 },
                { label: 'Let the forearms rise to 90° slowly', dur: 1.8, to: { p: 0 }, effort: 0.5 },
            ], ({ p }) => ({
                root: { p: [0, BODY.hip - 0.015, -0.02], r: [8, 0, 0] }, legs: feet(0.12, 8), spine: [0, 0, 0], chest: [0, 0, 0], neck: [-6, 0, 0],
                arms: pushdown(p, 10),
            })),
        };
    },
    'band-triceps-pushdown': () => {
        const anchor = [0, 1.95, 0.42];
        return {
            cam: cam(-62, 6, [0, 1.12, 0.15], [1.5, 2.2]),
            props: () => [
                fixed(box([0.07, 2.2, 0.07], [0, 1.1, anchor[2] + 0.05], M.steel), box([0.5, 0.05, 0.3], [0, 0.025, anchor[2] + 0.05], M.steel), box([0.1, 0.06, 0.08], [0, anchor[1], anchor[2] + 0.02], M.steel)),
                band(() => anchor, (rig) => rig.points.gripL),
                band(() => anchor, (rig) => rig.points.gripR),
            ],
            timeline: phases({ p: 0 }, [
                { label: 'Band anchored high, elbows at your sides', dur: 0.6, effort: 0.35 },
                { label: 'Push down to straight arms', dur: 0.9, to: { p: 1 }, effort: 1 },
                { label: 'Squeeze the triceps', dur: 0.4, effort: 1 },
                { label: 'Return slowly', dur: 1.8, to: { p: 0 }, effort: 0.5 },
            ], ({ p }) => ({
                root: { p: [0, BODY.hip - 0.015, -0.02], r: [6, 0, 0] }, legs: feet(0.12, 8), spine: [0, 0, 0], chest: [0, 0, 0], neck: [-6, 0, 0],
                arms: { ...pushdown(p, 4), sup: -70 },
            })),
        };
    },
    'overhead-cable-triceps-extension': () => {
        const pulley = [0, 1.72, -0.62];
        return {
            cam: cam(-78, 6, [0, 1.25, -0.1], [2.0, 2.2]),
            props: () => [cableColumn({ pulley, end: (rig) => ropeEnd(rig, 0.12, pulley), attachment: rope({ toward: pulley, lift: 0.12 }) })],
            timeline: phases({ e: 0 }, [
                { label: 'Split stance, rope behind your head', dur: 0.6, effort: 0.4 },
                { label: 'Extend the arms forward and up', dur: 1.0, to: { e: 1 }, effort: 1 },
                { label: 'Spread the rope, arms straight', dur: 0.4, effort: 1 },
                { label: 'Return slowly to a deep stretch · 2 s', dur: 2.0, to: { e: 0 }, effort: 0.55 },
            ], ({ e }) => ({
                root: { p: [0, 0.87, 0.0], r: [24, 0, 0] }, spine: [0, 0, 0], chest: [-4, 0, 0], neck: [-10, 0, 0],
                legL: { plant: { at: [0.12, 0, 0.27], yaw: 6 } },
                legR: { plant: { at: [-0.12, 0, -0.36], yaw: 4, heel: 32 } },
                arms: { sh: [mix(150, 136, e), mix(10, 14, e), 0], el: mix(132, 6, e), sup: 0, clav: [mix(16, 12, e), mix(-6, 4, e)] },
                balance: { z: 0.0 },
            })),
        };
    },
    'overhead-dumbbell-triceps-extension': () => ({
        cam: cam(-38, 6, [0, 1.25, 0.0], [1.3, 2.4]),
        props: () => [gobletDumbbell()],
        timeline: phases({ e: 1 }, [
            { label: 'Dumbbell overhead, both hands under the top', dur: 0.7, effort: 0.4 },
            { label: 'Lower behind your head – elbows forward', dur: 2.0, to: { e: 0 }, effort: 0.55 },
            { label: 'Deep stretch', dur: 0.3, effort: 0.6 },
            { label: 'Extend back to the top', dur: 1.0, to: { e: 1 }, effort: 1 },
        ], ({ e }) => ({
            root: { p: [0, BODY.hip - 0.015, 0] }, legs: feet(0.13, 8), spine: [-2, 0, 0], chest: [-2, 0, 0], neck: [mix(10, 4, e), 0, 0],
            arms: { ik: { to: [0.035, mix(0.42, 0.86, e), mix(-0.13, 0.03, e)], frame: 'chest', pole: [0.25, 1, 0.45], grip: [-0.3, 0, 1], palm: [-1, 0.4, 0] }, clav: [18, 0] },
        })),
    }),
};
