/*
 * Chest and shoulder presses, push-ups, dips, flys and raises.
 */
import { Vector3 } from 'three';
import { phases } from '../timeline.js';
import { M, band, barbell, bench, box, cableColumn, cyl, dHandle, dipBars, dumbbells, dynRod, fixed, group, handleEnd, leverHandles, machineSeat, mat, moving, rbox } from '../props.js';
import { BODY, cam, feet, mix, solve } from './common.js';
import { cableLateralRaise } from '../v2/motions.js';

const lerp3 = (a, b, t) => a.map((x, i) => mix(x, b[i], t));

/* ── Lying presses ────────────────────────────────────────────────────── */

/** Lying on a flat bench (incline 0) or one reclined `incline`°: head toward -z, feet planted on the floor. */
function lying(incline = 0) {
    if (incline) {
        return {
            root: { p: [0, 0.57, -0.02], r: [-90 + incline, 0, 0] },
            spine: [-4, 0, 0], chest: [-6, 0, 0], neck: [8, 0, 0],
            legs: { plant: { at: [0.28, 0, 0.5], yaw: 16, pole: [0.2, 1, 0.3] } },
        };
    }
    return {
        root: { p: [0, 0.555, 0.05], r: [-90, 0, 0] },
        spine: [-6, 0, 0], chest: [-8, 0, 0], neck: [10, 0, 0],
        legs: { plant: { at: [0.3, 0, 0.52], yaw: 18, pole: [0.25, 1, 0.3] } },
    };
}

/**
 * World bar path for a lying press: `bottom` is a point on the chest (chest frame); the top is straight over the
 * shoulders (arms locked) or, for a Smith machine, straight above the bottom.
 */
function barPath(base, touch, { vertical = false, reach = 0.56 } = {}) {
    const r = solve(base);
    const c = r.frames.chest;
    const bottom = new Vector3(...touch).applyQuaternion(c.q).add(c.p);
    const sh = r.points.shoulderL.clone().add(r.points.shoulderR).multiplyScalar(0.5);
    const top = vertical ? bottom.clone().setY(sh.y + reach - 0.03) : sh.clone().setY(sh.y + reach);
    return { top: top.toArray(), bottom: bottom.toArray() };
}

/** b: 0 = arms locked out, 1 = bar on the chest. The bar's centre goes to props.bar. */
function barbellPress(b, base, path, grip = 0.29) {
    const bar = lerp3(path.top, path.bottom, b);
    return {
        ...base,
        arms: { ik: { to: [grip, bar[1], bar[2]], pole: [0.75, -1, 0.35], grip: [1, 0, 0], palm: [0, 0, 1] }, clav: [0, mix(-6, -12, b)] },
        props: { bar },
    };
}

/** Dumbbell press, hands in the chest frame: from straight over the shoulders (b 0) to beside the chest (b 1). */
function dumbbellPress(b, base, { bottom = [0.29, 0.11, 0.1], top = [0.16, 0.2, 0.58] } = {}) {
    return {
        ...base,
        arms: { ik: { to: lerp3(top, bottom, b), frame: 'chest', pole: [0.8, -0.4, -0.6], grip: [1, 0, 0], palm: [0, -1, 0] }, clav: [0, mix(-4, -10, b)] },
    };
}

const pressSteps = (lower, touch = 'Touch, no bounce', press = 'Press up and slightly back') => [
    { label: 'Shoulder blades squeezed, feet planted', dur: 0.8, effort: 0.3 },
    { label: lower, dur: 2.0, to: { b: 1 }, effort: 0.55 },
    { label: touch, dur: 0.3, effort: 0.6 },
    { label: press, dur: 1.0, to: { b: 0 }, effort: 1 },
];

/** Smith machine frame: two uprights at depth z with the bar's guide rails. */
function smith(z) {
    return fixed(
        box([0.08, 2.2, 0.08], [0.74, 1.1, z], M.steel), box([0.08, 2.2, 0.08], [-0.74, 1.1, z], M.steel),
        box([1.56, 0.08, 0.08], [0, 2.2, z], M.steel),
        box([0.08, 0.05, 1.2], [0.74, 0.025, z], M.steel), box([0.08, 0.05, 1.2], [-0.74, 0.025, z], M.steel),
        box([0.012, 2.1, 0.012], [0.69, 1.08, z], M.chrome), box([0.012, 2.1, 0.012], [-0.69, 1.08, z], M.chrome),
    );
}
/** The Smith bar riding the rails (state.bar). */
function smithBar() {
    const carriage = group(
        cyl(0.014, 1.3, [0, 0, 0], M.chrome, 'x'),
        box([0.07, 0.14, 0.06], [0.69, 0, 0], M.steel), box([0.07, 0.14, 0.06], [-0.69, 0, 0], M.steel),
        cyl(0.2, 0.04, [0.58, 0, 0], M.iron, 'x', 40), cyl(0.2, 0.04, [-0.58, 0, 0], M.iron, 'x', 40),
    );
    return moving((obj, st) => obj.position.set(...st.bar), carriage);
}

/* ── Push-ups ─────────────────────────────────────────────────────────── */

/** A straight-body plank on the toes at angle a (° above the floor), pivoting about the toes at z = 0. */
export const plankOnToes = (a) => ({
    root: { r: [90 - a, 0, 0] },
    legs: { hip: [0, 3, 0], knee: 0, ankle: -22, toe: 68 - a },
    anchor: { of: ['toeL', [0, -0.022, 0.035]], to: [0.135, 0, 0] },
});

/** Push-up: body angle a from the top (16°, arms straight) to the bottom (2.5°, chest a fist off the floor). */
function pushUp({ a }) {
    return {
        ...plankOnToes(a),
        spine: [0, 0, 0], chest: [0, 0, 0], neck: [6, 0, 0],
        arms: { ik: { to: [0.25, 0, PUSHUP_HANDS_Z], palm: [0, -1, 0], fingers: [0.12, 0, 1], pole: [0.55, 0.15, -1] }, clav: [0, mix(8, -6, (16 - a) / 13.5)] },
    };
}
/** Hands sit under the shoulders at the top of the push-up. */
const PUSHUP_HANDS_Z = solve(plankOnToes(16)).points.shoulderL.z + 0.02;

/** Incline push-up: hands on a bench edge EDGE high; the body pivots about the toes. */
const EDGE = 0.45;
const INCLINE = { top: 31, bottom: 15 };
const INCLINE_HANDS_Z = solve(plankOnToes(INCLINE.top)).points.shoulderL.z + 0.31;

/* ── Seated machines and standing ─────────────────────────────────────── */

/** Sitting tall on a seat 0.46 m high, back against a pad, feet flat. */
const SEAT = {
    root: { p: [0, 0.56, -0.02], r: [-6, 0, 0] }, spine: [0, 0, 0], chest: [-4, 0, 0], neck: [6, 0, 0],
    legs: { plant: { at: [0.17, 0, 0.42], yaw: 10 } },
};
const STAND = { root: { p: [0, BODY.hip - 0.015, 0] }, legs: feet(0.13, 8), spine: [-2, 0, 0], chest: [-2, 0, 0] };

/** Lateral raise arm: a 0 = by the side, 1 = upper arm level with the shoulder, elbow leading and slightly bent. */
const raiseArm = (a) => ({ sh: [mix(6, 14, a), mix(10, 84, a), -6], el: 14, sup: 0, clav: [mix(0, 4, a), 0] });

/** Overhead press hands (chest frame): a = 0 at chin height, 1 locked out over the shoulders. */
const overhead = (p) => ({ ik: { to: lerp3([0.25, 0.32, 0.07], [0.14, 0.78, 0.0], p), frame: 'chest', pole: [1, -0.25, 0.3], grip: [1, 0, 0], palm: [0, 0, 1] }, clav: [mix(0, 14, p), 0] });

export default {
    'barbell-bench-press': () => {
        const base = lying();
        const path = { top: [0, 1.035, -0.43], bottom: [0, 0.655, -0.335] };
        return {
            cam: cam(-58, 14, [0, 0.62, -0.12], [2.1, 1.55]),
            props: () => [bench({ z0: -0.78, z1: 0.42 }), barbell({ plates: 1 })],
            timeline: phases({ b: 0 }, pressSteps('Lower to your lower chest · 2 s'), ({ b }) => barbellPress(b, base, path)),
        };
    },
    'incline-barbell-press': () => {
        const base = lying(30);
        const path = barPath(base, [0, 0.2, 0.14]);
        return {
            cam: cam(-60, 10, [0, 0.85, -0.2], [2.1, 1.75]),
            props: () => [bench({ z0: -0.95, z1: 0.42, incline: 30, hinge: -0.1 }), barbell({ plates: 1 })],
            timeline: phases({ b: 0 }, pressSteps('Lower to your upper chest · 2 s', 'Just below the collarbone', 'Press straight up to lockout'), ({ b }) => barbellPress(b, base, path, 0.3)),
        };
    },
    'smith-machine-bench-press': () => {
        const base = lying();
        const path = barPath(base, [0, 0.11, 0.15], { vertical: true });
        return {
            cam: cam(-52, 14, [0, 0.8, -0.2], [2.2, 2.0]),
            props: () => [bench({ z0: -0.78, z1: 0.42 }), smith(path.bottom[2]), smithBar()],
            timeline: phases({ b: 0 }, pressSteps('Lower to your lower chest · 2 s', 'Touch, no bounce', 'Press straight up'), ({ b }) => barbellPress(b, base, path)),
        };
    },
    'smith-machine-incline-press': () => {
        const base = lying(30);
        const path = barPath(base, [0, 0.2, 0.14], { vertical: true });
        return {
            cam: cam(-52, 10, [0, 0.95, -0.2], [2.2, 2.05]),
            props: () => [bench({ z0: -0.95, z1: 0.42, incline: 30, hinge: -0.1 }), smith(path.bottom[2]), smithBar()],
            timeline: phases({ b: 0 }, pressSteps('Lower to your upper chest · 2 s', 'Just below the collarbone', 'Press straight up'), ({ b }) => barbellPress(b, base, path, 0.3)),
        };
    },
    'dumbbell-bench-press': () => {
        const base = lying();
        return {
            cam: cam(-48, 16, [0, 0.62, -0.15], [2.0, 1.5]),
            props: () => [bench({ z0: -0.78, z1: 0.42 }), ...dumbbells()],
            timeline: phases({ b: 0 }, pressSteps('Lower slowly to a deep stretch · 2 s', 'Dumbbells beside the chest', 'Press up and slightly together'), ({ b }) => dumbbellPress(b, base)),
        };
    },
    'incline-dumbbell-press': () => {
        const base = lying(30);
        return {
            cam: cam(-50, 10, [0, 0.85, -0.2], [2.0, 1.7]),
            props: () => [bench({ z0: -0.95, z1: 0.42, incline: 30, hinge: -0.1 }), ...dumbbells()],
            timeline: phases({ b: 0 }, pressSteps('Lower slowly to a deep stretch · 2 s', 'Dumbbells beside the upper chest', 'Press up over the upper chest'), ({ b }) => dumbbellPress(b, base, { bottom: [0.29, 0.15, 0.1] })),
        };
    },
    'dumbbell-floor-press': () => {
        const base = {
            root: { r: [-90, 0, 0] }, spine: [0, 0, 0], chest: [-2, 0, 0], neck: [12, 0, 0],
            anchor: { of: ['pelvis', [0, 0, -0.1]], to: [0, 0.012, 0.05] },
            legs: { plant: { at: [0.17, 0, 0.5], yaw: 8, pole: [0.15, 1, 0.3] } },
        };
        return {
            cam: cam(-50, 18, [0, 0.3, -0.2], [1.9, 1.25]),
            props: () => [mat({ at: [0, 0, -0.1], d: 1.9 }), ...dumbbells()],
            timeline: phases({ b: 0 }, [
                { label: 'Knees bent, dumbbells over your chest', dur: 0.7, effort: 0.3 },
                { label: 'Lower until your upper arms touch the floor', dur: 1.8, to: { b: 1 }, effort: 0.55 },
                { label: 'Pause – elbows about 45° from your sides', dur: 0.6, effort: 0.5 },
                { label: 'Press back up', dur: 1.0, to: { b: 0 }, effort: 1 },
            ], ({ b }) => dumbbellPress(b, base, { bottom: [0.34, 0.1, 0.16] })),
        };
    },
    'machine-chest-press': () => ({
        cam: cam(-55, 8, [0, 0.95, 0.1], [1.7, 1.75]),
        props: () => [machineSeat(), leverHandles([0.36, 1.45, -0.32])],
        timeline: phases({ b: 1 }, [
            { label: 'Shoulder blades back against the pad', dur: 0.7, effort: 0.4 },
            { label: 'Press until the arms are almost straight', dur: 1.0, to: { b: 0 }, effort: 1 },
            { label: 'Don’t lock out', dur: 0.3, effort: 0.8 },
            { label: 'Return slowly to a deep chest stretch · 2 s', dur: 2.2, to: { b: 1 }, effort: 0.5 },
        ], ({ b }) => ({
            ...SEAT,
            arms: { ik: { to: lerp3([0.19, 1.04, 0.51], [0.27, 1.02, 0.05], b), pole: [0.9, -0.5, -0.4], grip: [0, 1, 0], palm: [0, 0, 1] }, clav: [0, mix(10, -10, b)] },
        })),
    }),
    'push-up': () => ({
        cam: cam(-66, 10, [0, 0.32, 0.78], [2.1, 1.1]),
        props: () => [],
        timeline: phases({ a: 16 }, [
            { label: 'Straight line from head to heels', dur: 0.8, effort: 0.3 },
            { label: 'Lower your chest to the floor · 2 s', dur: 1.8, to: { a: 2.5 }, effort: 0.55 },
            { label: 'Elbows about 45° from your sides', dur: 0.3, effort: 0.6 },
            { label: 'Push the floor away', dur: 1.0, to: { a: 16 }, effort: 1 },
        ], pushUp),
    }),
    'incline-push-up': () => ({
        cam: cam(-76, 8, [0, 0.5, 0.8], [2.2, 1.3]),
        props: () => [fixed(
            rbox([1.1, 0.07, 0.32], [0, EDGE - 0.035, INCLINE_HANDS_Z + 0.1], 0.025, M.pad),
            box([0.06, EDGE - 0.07, 0.06], [0.42, (EDGE - 0.07) / 2, INCLINE_HANDS_Z + 0.1], M.steel),
            box([0.06, EDGE - 0.07, 0.06], [-0.42, (EDGE - 0.07) / 2, INCLINE_HANDS_Z + 0.1], M.steel),
        )],
        timeline: phases({ a: INCLINE.top }, [
            { label: 'Hands on the bench, body in one straight line', dur: 0.8, effort: 0.3 },
            { label: 'Lower your chest to the edge · 2–3 s', dur: 2.4, to: { a: INCLINE.bottom }, effort: 0.55 },
            { label: 'Elbows about 45° from your sides', dur: 0.3, effort: 0.6 },
            { label: 'Push back up to straight arms', dur: 1.0, to: { a: INCLINE.top }, effort: 1 },
        ], ({ a }) => ({
            ...plankOnToes(a),
            spine: [0, 0, 0], chest: [0, 0, 0], neck: [4, 0, 0],
            arms: { ik: { to: [0.25, EDGE, INCLINE_HANDS_Z], palm: [0, -1, 0], fingers: [0.1, 0, 1], pole: [0.55, 0.2, -1] }, clav: [0, mix(8, -6, (INCLINE.top - a) / (INCLINE.top - INCLINE.bottom))] },
        })),
    }),
    'dips': () => ({
        cam: cam(-68, 6, [0, 1.3, 0.0], [1.6, 2.2]),
        props: () => [dipBars({ y: 1.3 })],
        timeline: phases({ d: 0 }, [
            { label: 'Arms straight, shoulders down', dur: 0.8, effort: 0.35 },
            { label: 'Lower until the upper arms are level · 2 s', dur: 2.0, to: { d: 1 }, effort: 0.55 },
            { label: 'Lean forward slightly for the chest', dur: 0.3, effort: 0.6 },
            { label: 'Press back up to straight arms', dur: 1.0, to: { d: 0 }, effort: 1 },
        ], ({ d }) => ({
            root: { p: [0, mix(1.41, 1.04, d), mix(-0.04, -0.09, d)], r: [mix(6, 24, d), 0, 0] },
            spine: [0, 0, 0], chest: [0, 0, 0], neck: [-mix(6, 16, d), 0, 0],
            legs: { hip: [mix(12, 26, d), 0, 0], knee: mix(75, 85, d), ankle: -15 },
            arms: { ik: { to: [0.27, 1.32, 0.0], pole: [0.1, 0, -1], grip: [0, 0, 1], palm: [-1, 0, 0] }, clav: [mix(-6, 6, d), mix(0, 4, d)] },
        })),
    }),
    'cable-fly-low-to-high': () => {
        const hand = (u) => {
            const s = Math.sin(Math.PI * u);
            return [mix(0.42, 0.06, u) + 0.12 * s, mix(0.92, 1.36, u), mix(0.12, 0.42, u) + 0.1 * s];
        };
        return {
            cam: cam(-30, 8, [0, 1.05, 0.0], [2.3, 2.15]),
            props: () => [
                cableColumn({ pulley: [0.95, 0.15, -0.2], end: handleEnd('L'), attachment: dHandle('L') }),
                cableColumn({ pulley: [-0.95, 0.15, -0.2], end: handleEnd('R'), attachment: dHandle('R') }),
            ],
            timeline: phases({ u: 0 }, [
                { label: 'Split stance, handles low by your hips', dur: 0.6, effort: 0.35 },
                { label: 'Sweep up and together – hug a tree', dur: 1.1, to: { u: 1 }, effort: 1 },
                { label: 'Squeeze the upper chest 1 s', dur: 1.0, effort: 1 },
                { label: 'Lower slowly to the stretch · 2 s', dur: 2.2, to: { u: 0 }, effort: 0.5 },
            ], ({ u }) => ({
                root: { p: [0, 0.89, 0.0], r: [8, 0, 0] },
                spine: [0, 0, 0], chest: [-6, 0, 0], neck: [-6, 0, 0],
                legL: { plant: { at: [0.12, 0, 0.3], yaw: 6 } },
                legR: { plant: { at: [-0.12, 0, -0.34], yaw: 4, heel: 30 } },
                arms: { ik: { to: hand(u), pole: [1, -0.6, -0.4], grip: [0, 1, 0], palm: [-0.3, 0.6, 0.6] }, clav: [0, mix(-8, 6, u)] },
            })),
        };
    },
    'pec-deck': () => {
        const armsY = 1.5;
        const leverL = dynRod(0.024, M.steel), leverR = dynRod(0.024, M.steel);
        const padL = cyl(0.025, 0.2, [0, 0, 0], M.rubber), padR = cyl(0.025, 0.2, [0, 0, 0], M.rubber);
        const postL = dynRod(0.016, M.steel), postR = dynRod(0.016, M.steel);
        return {
            cam: cam(-28, 14, [0, 1.05, 0.05], [1.7, 1.7]),
            props: () => [machineSeat({ back: 4 }), moving((obj, st, rig) => {
                for (const [s, lever, pad, post] of [['L', leverL, padL, postL], ['R', leverR, padR, postR]]) {
                    const g = rig.points['grip' + s];
                    const sx = s === 'L' ? 1 : -1;
                    pad.position.copy(g);
                    post.set(g.clone().add(new Vector3(0, 0.08, 0)), g.clone().setY(armsY));
                    lever.set([sx * 0.2, armsY, -0.18], g.clone().setY(armsY));
                }
            }, leverL, leverR, padL, padR, postL, postR)],
            timeline: phases({ a: 70 }, [
                { label: 'Chest up, slight bend in the elbows', dur: 0.6, effort: 0.4 },
                { label: 'Bring the handles together in a hugging arc', dur: 1.0, to: { a: 4 }, effort: 1 },
                { label: 'Squeeze the chest 1 s', dur: 1.0, effort: 1 },
                { label: 'Open slowly to a deep stretch · 2 s', dur: 2.2, to: { a: 70 }, effort: 0.5 },
            ], ({ a }) => ({
                ...SEAT, root: { p: [0, 0.56, -0.02], r: [-4, 0, 0] },
                arms: { sh: [84, a, 0], el: 20, sup: 0, wr: 0, clav: [0, mix(6, -10, a / 70)] },
            })),
        };
    },
    'incline-dumbbell-fly': () => {
        const base = lying(30);
        return {
            cam: cam(-26, 18, [0, 0.85, -0.25], [2.0, 1.7]),
            props: () => [bench({ z0: -0.95, z1: 0.42, incline: 30, hinge: -0.1 }), ...dumbbells()],
            timeline: phases({ a: 4 }, [
                { label: 'Dumbbells over the chest, palms facing', dur: 0.7, effort: 0.35 },
                { label: 'Open the arms in a wide arc · 2–3 s', dur: 2.4, to: { a: 76 }, effort: 0.55 },
                { label: 'Deep, comfortable stretch', dur: 0.3, effort: 0.6 },
                { label: 'Hug them back together over the chest', dur: 1.2, to: { a: 4 }, effort: 1 },
            ], ({ a }) => ({ ...base, arms: { sh: [90, a, 0], el: 22, sup: 0, clav: [0, mix(-4, -12, a / 76)] } })),
        };
    },
    'seated-dumbbell-shoulder-press': () => ({
        cam: cam(-40, 6, [0, 1.15, -0.05], [1.5, 2.05]),
        props: () => [bench({ z0: -0.5, z1: 0.42, incline: 82, hinge: -0.12 }), ...dumbbells()],
        timeline: phases({ p: 0 }, [
            { label: 'Back on the pad, forearms vertical', dur: 0.7, effort: 0.35 },
            { label: 'Press up and slightly in', dur: 1.1, to: { p: 1 }, effort: 1 },
            { label: 'Dumbbells over the shoulders', dur: 0.3, effort: 0.8 },
            { label: 'Lower to chin height · 2 s', dur: 2.0, to: { p: 0 }, effort: 0.5 },
        ], ({ p }) => ({
            root: { p: [0, 0.56, -0.02], r: [-6, 0, 0] }, spine: [0, 0, 0], chest: [-2, 0, 0], neck: [4, 0, 0],
            legs: { plant: { at: [0.22, 0, 0.42], yaw: 14 } },
            arms: overhead(p),
        })),
    }),
    'dumbbell-shoulder-press-standing': () => ({
        cam: cam(-40, 6, [0, 1.15, 0.0], [1.4, 2.35]),
        props: () => dumbbells(),
        timeline: phases({ p: 0 }, [
            { label: 'Stand tall – glutes and abs tight', dur: 0.7, effort: 0.35 },
            { label: 'Press overhead', dur: 1.1, to: { p: 1 }, effort: 1 },
            { label: 'Ribs down, don’t lean back', dur: 0.3, effort: 0.8 },
            { label: 'Lower under control · 2 s', dur: 2.0, to: { p: 0 }, effort: 0.5 },
        ], ({ p }) => ({ ...STAND, arms: overhead(p) })),
    }),
    'machine-shoulder-press': () => ({
        cam: cam(-46, 8, [0, 1.15, -0.05], [1.7, 2.1]),
        props: () => [machineSeat({ back: 4 }), leverHandles([0.34, 1.2, -0.5], { axis: 'x' })],
        timeline: phases({ p: 0 }, [
            { label: 'Back against the pad, core braced', dur: 0.7, effort: 0.4 },
            { label: 'Press overhead', dur: 1.0, to: { p: 1 }, effort: 1 },
            { label: 'Arms nearly straight', dur: 0.3, effort: 0.8 },
            { label: 'Lower under control · 2 s', dur: 2.0, to: { p: 0 }, effort: 0.5 },
        ], ({ p }) => ({ ...SEAT, root: { p: [0, 0.56, -0.02], r: [-4, 0, 0] }, arms: overhead(p) })),
    }),
    'dumbbell-lateral-raise': () => ({
        cam: cam(-14, 6, [0, 1.15, 0.0], [1.7, 2.1]),
        props: () => dumbbells(),
        timeline: phases({ a: 0 }, [
            { label: 'Slight lean forward, soft elbows', dur: 0.6, effort: 0.3 },
            { label: 'Raise out to the sides, elbows leading', dur: 1.0, to: { a: 1 }, effort: 1 },
            { label: 'Shoulder height – no higher', dur: 0.3, effort: 0.9 },
            { label: 'Lower slowly · 2–3 s', dur: 2.4, to: { a: 0 }, effort: 0.5 },
        ], ({ a }) => ({ ...STAND, root: { p: [0, BODY.hip - 0.015, 0], r: [6, 0, 0] }, arms: raiseArm(a) })),
    }),
    'band-lateral-raise': () => ({
        cam: cam(-14, 6, [0, 1.05, 0.0], [1.7, 2.15]),
        props: () => [
            band((rig) => rig.points.ballL.clone().add(new Vector3(-0.02, 0.02, -0.04)), (rig) => handleEnd('L')(rig)),
            band((rig) => rig.points.ballR.clone().add(new Vector3(0.02, 0.02, -0.04)), (rig) => handleEnd('R')(rig)),
            dHandle('L'), dHandle('R'),
        ],
        timeline: phases({ a: 0 }, [
            { label: 'Stand on the band, handles at your sides', dur: 0.6, effort: 0.3 },
            { label: 'Raise out to shoulder height', dur: 1.0, to: { a: 1 }, effort: 1 },
            { label: 'Elbows leading, no shrugging', dur: 0.3, effort: 0.9 },
            { label: 'Lower slowly against the band', dur: 2.2, to: { a: 0 }, effort: 0.5 },
        ], ({ a }) => ({ ...STAND, root: { p: [0, BODY.hip - 0.015, 0], r: [4, 0, 0] }, arms: raiseArm(a) })),
    }),
    'cable-lateral-raise': () => cableLateralRaise(),
    'single-arm-cable-lateral-raise': () => cableLateral('Raise out to the side – no shrugging'),
};

/** Side-on to a low pulley on the figure's right; the handle is in the left hand, the cable crossing the body. */
function cableLateral(label) {
    return {
        cam: cam(-8, 8, [0, 1.1, 0.0], [1.9, 2.15]),
        props: () => [cableColumn({ pulley: [-0.45, 0.12, 0.05], end: handleEnd('L'), attachment: dHandle('L') })],
        timeline: phases({ a: 0 }, [
            { label: 'Hold the frame, lean slightly away', dur: 0.6, effort: 0.35 },
            { label, dur: 1.0, to: { a: 1 }, effort: 1 },
            { label: 'Pause at shoulder height', dur: 0.4, effort: 0.9 },
            { label: 'Lower slowly, keep the tension', dur: 2.2, to: { a: 0 }, effort: 0.5 },
        ], ({ a }) => ({
            ...STAND,
            root: { p: [0.02, BODY.hip - 0.02, 0], r: [4, 0, -4] },
            spine: [0, 3, 0],
            armL: { sh: [mix(10, 14, a), mix(-14, 82, a), -6], el: 14, sup: 0, clav: [mix(0, 4, a), 0] },
            armR: { ik: { to: [-0.38, 1.12, 0.05], pole: [-0.3, -1, -0.5], grip: [0, 1, 0], palm: [1, 0, 0] } },
        })),
    };
}
