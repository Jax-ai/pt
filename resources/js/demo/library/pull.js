/*
 * Pull-ups, pulldowns, rows, shrugs and rear-delt work.
 */
import { Vector3 } from 'three';
import { at } from '../rig.js';
import { phases } from '../timeline.js';
import {
    M, band, barbell, bench, box, cableBar, cableColumn, cyl, dHandle, dumbbells, dynRod, fixed, group, handleEnd,
    handsMid, leverHandles, machineSeat, moving, placeAlong, pullupBar, rbox, rod, rope, ropeEnd,
} from '../props.js';
import { BODY, cam, feet, mix, solve } from './common.js';

const lerp3 = (a, b, t) => a.map((x, i) => mix(x, b[i], t));
const mid = (a, b) => a.clone().add(b).multiplyScalar(0.5);

/* ── Hanging ──────────────────────────────────────────────────────────── */

const BAR_Y = 2.25;

/** Hanging from the bar: p 0 = dead hang, 1 = chin over the bar. */
function pullUp({ p }, { grip = 0.31, supinated = false, knee = null } = {}) {
    return {
        root: { p: [0, mix(1.13, 1.69, p), mix(-0.03, -0.1, p)], r: [mix(-2, -12, p), 0, 0] },
        spine: [mix(0, -6, p), 0, 0], chest: [mix(0, -8, p), 0, 0], neck: [mix(-5, -14, p), 0, 0],
        legs: knee ? { hip: [knee[0], 4, 0], knee: knee[1], ankle: -25 } : { hip: [mix(8, 18, p), 2, 0], knee: mix(55, 70, p), ankle: -20 },
        arms: { ik: { to: [grip, BAR_Y, 0], pole: supinated ? [0.3, -0.4, 0.8] : [0.8, -0.5, 0.2], grip: [1, 0, 0], palm: supinated ? [0, 0, -1] : [0, 0, 1] }, clav: [mix(22, -4, p), mix(4, -12, p)] },
    };
}
const pullSteps = (pull, top) => [
    { label: 'Dead hang, shoulders down and back', dur: 0.9, effort: 0.3 },
    { label: pull, dur: 1.2, to: { p: 1 }, effort: 1 },
    { label: top, dur: 0.35, effort: 0.9 },
    { label: 'Lower all the way · 2–3 s', dur: 2.2, to: { p: 0 }, effort: 0.55 },
];
const HANG_CAM = cam(-150, 6, [0, 1.42, 0], [1.4, 2.3]);

/* ── Pulldowns ────────────────────────────────────────────────────────── */

/** Lat pulldown station: seat, thigh pad, a column in front and a beam out to the pulley over the lifter. */
function latStation({ pulley = [0, 2.32, 0.1], col = 0.95, end, attachment }) {
    const top = pulley[1] + 0.1;
    const stack = group();
    for (let i = 0; i < 10; i++) stack.add(box([0.26, 0.028, 0.12], [0, 0.03 + i * 0.03, 0], i === 0 ? M.accent : M.iron));
    stack.position.set(0, 0.06, col - 0.16);
    const cable = dynRod(0.0055, M.cable);
    const obj = group(
        box([0.14, top + 0.06, 0.14], [0, (top + 0.06) / 2, col], M.steel), box([0.6, 0.05, 0.6], [0, 0.025, col - 0.1], M.steel),
        box([0.1, 0.1, col - pulley[2] + 0.07], [0, top, (col + pulley[2]) / 2], M.steel),
        box([0.11, 0.14, 0.05], [0, pulley[1], pulley[2]], M.steel), cyl(0.045, 0.03, pulley, M.chrome, 'x'),
        box([0.012, 1.4, 0.012], [-0.1, 0.75, col - 0.16], M.chrome), box([0.012, 1.4, 0.012], [0.1, 0.75, col - 0.16], M.chrome),
        rbox([0.44, 0.08, 0.4], [0, 0.42, 0.03], 0.03, M.pad), box([0.08, 0.38, 0.08], [0, 0.19, 0.03], M.steel),
        box([0.08, 0.05, col], [0, 0.025, col / 2], M.steel),
        cyl(0.055, 0.5, [0, 0.72, 0.3], M.pad, 'x'), box([0.05, 0.72, 0.05], [0, 0.36, 0.38], M.steel),
        stack, cable, attachment?.obj,
    );
    let minLen = Infinity;
    return {
        obj, update(state, rig, t) {
            const e = end(rig, state);
            cable.set(pulley, e);
            const len = e.distanceTo(new Vector3(...pulley));
            minLen = Math.min(minLen, len);
            stack.position.y = 0.06 + Math.min(0.5, (len - minLen) * 0.5);
            attachment?.update?.(state, rig, t);
        },
    };
}

/** Seated at the pulldown, thighs under the pad. */
const PULLDOWN_SEAT = { legs: { plant: { at: [0.16, 0, 0.47], yaw: 8 } }, spine: [0, 0, 0], neck: [-6, 0, 0] };

/** p 0 = arms stretched up on the bar, 1 = bar at the top of the chest. */
function pulldown(p, grip) {
    const lean = mix(-6, -16, p);
    return {
        ...PULLDOWN_SEAT,
        root: { p: [0, 0.56, 0.0], r: [lean, 0, 0] }, chest: [mix(0, -8, p), 0, 0],
        arms: { ik: { to: lerp3([grip - 0.02, 1.64, 0.06], [grip + 0.02, 1.1, 0.16], p), pole: [0.7, -0.6, -0.25], grip: [1, 0, 0], palm: [0, 0, 1] }, clav: [mix(20, -6, p), mix(4, -14, p)] },
    };
}

/* ── Rows ─────────────────────────────────────────────────────────────── */

/** Bent over at `pitch`° with soft knees, the body balanced over mid-foot. */
const bentOver = (pitch) => ({
    root: { p: [0, 0.86, -0.1], r: [pitch, 0, 0] }, spine: [0, 0, 0], chest: [-2, 0, 0], neck: [-14, 0, 0],
    legs: feet(0.14, 8), balance: { of: 'com', z: 0.06 },
});

/** One hand and knee on a bench (left side), the right hand rowing. */
function benchRowBase() {
    return {
        root: { r: [82, 0, 0] }, spine: [0, 0, 0], chest: [0, 0, 0], neck: [-14, 0, 0],
        legL: { hip: [70, 2, 0], knee: 78, ankle: -40 },
        legR: { plant: { at: [-0.25, 0, -0.02], yaw: 10, pole: [-0.3, 0, 1] } },
        armL: { ik: { to: [0.19, 0.425, 0.4], palm: [0, -1, 0], fingers: [0, 0, 1], pole: [0, 0, -1] }, clav: [-14, 4] },
        anchor: { of: ['shinL', [0, -0.06, 0.06]], to: [0.13, 0.425, -0.16] },
    };
}

/** Prone on a pad tilted `tilt`° from vertical (chest-supported rows). */
function chestSupported(tilt, pelvis) {
    return {
        root: { p: pelvis, r: [tilt, 0, 0] }, spine: [0, 0, 0], chest: [-4, 0, 0], neck: [-18, 0, 0],
    };
}

/** T-bar lever from a floor pivot behind the lifter to a crossbar in the hands, loaded with plates. */
function tBar(pivot) {
    const lever = dynRod(0.026, M.steel);
    const head = group(cyl(0.016, 0.6, [0, 0, 0], M.chrome, 'x'), cyl(0.17, 0.045, [0.26, 0, 0], M.iron, 'x', 40), cyl(0.17, 0.045, [-0.26, 0, 0], M.iron, 'x', 40),
        cyl(0.03, 0.06, [0.31, 0, 0], M.chrome, 'x'), cyl(0.03, 0.06, [-0.31, 0, 0], M.chrome, 'x'));
    return moving((obj, st, rig) => {
        const m = mid(rig.points.gripL, rig.points.gripR);
        placeAlong(head, m, rig.points.gripL.clone().sub(rig.points.gripR));
        lever.set(pivot, m);
    }, lever, head, cyl(0.05, 0.1, pivot, M.steel, 'x'));
}

/** V-handle: two short grips joined at an apex toward the pulley. */
function vHandle(toward) {
    const a = dynRod(0.01, M.chrome), b = dynRod(0.01, M.chrome), gl = dynRod(0.018, M.rubber), gr = dynRod(0.018, M.rubber);
    return {
        obj: group(a, b, gl, gr),
        update(st, rig) {
            const L = rig.points.gripL, R = rig.points.gripR;
            const apex = vApex(rig, toward);
            const up = new Vector3(0, 0.05, 0);
            gl.set(L.clone().sub(up), L.clone().add(up));
            gr.set(R.clone().sub(up), R.clone().add(up));
            a.set(L, apex);
            b.set(R, apex);
        },
    };
}
const vApex = (rig, toward) => {
    const m = mid(rig.points.gripL, rig.points.gripR);
    return m.add(new Vector3(...toward).sub(m).normalize().multiplyScalar(0.12));
};

/* ── Standing ─────────────────────────────────────────────────────────── */

const STAND = { root: { p: [0, BODY.hip - 0.015, 0] }, legs: feet(0.13, 8), spine: [0, 0, 0], chest: [-2, 0, 0] };
const HANG_Y = solve(STAND).points.shoulderL.y - 0.61;

/** Inverted row: heels on the floor, body straight, under a bar BAR_LOW high. */
const BAR_LOW = 1.02;
const invertedBody = (a) => ({
    root: { r: [-90 + a, 0, 0] }, spine: [0, 0, 0], chest: [0, 0, 0], neck: [8, 0, 0],
    legs: { hip: [0, 3, 0], knee: 0, ankle: 0 },
    anchor: { of: ['footL', [0, -BODY.ankleH, -0.045]], to: [0.13, 0, 0.0] },
});
const INV = { top: 33, bottom: 17 };
const INV_BAR_Z = solve(invertedBody(INV.bottom)).points.shoulderL.z;

/** Plank on two dumbbells, feet wide: the renegade row's base. */
const renegadeBase = (roll = 0) => ({
    root: { r: [74, 0, roll] }, spine: [0, 0, 0], chest: [0, 0, 0], neck: [6, 0, 0],
    legs: { hip: [0, 9, 0], knee: 0, ankle: -22, toe: 52 },
    anchor: { of: ['toeL', [0, -0.022, 0.035]], to: [0.25, 0, 0] },
});
const RENEGADE_HANDS_Z = solve(renegadeBase()).points.shoulderL.z + 0.02;

export default {
    'pull-up': () => ({
        cam: HANG_CAM,
        props: () => [pullupBar({ y: BAR_Y })],
        timeline: phases({ p: 0 }, pullSteps('Pull your elbows down to your ribs', 'Chin over the bar'), (k) => pullUp(k)),
    }),
    'chin-up': () => ({
        cam: cam(-140, 6, [0, 1.42, 0], [1.4, 2.3]),
        props: () => [pullupBar({ y: BAR_Y })],
        timeline: phases({ p: 0 }, pullSteps('Pull your chest to the bar, elbows in front', 'Chest to the bar'), (k) => pullUp(k, { grip: 0.2, supinated: true })),
    }),
    'band-assisted-pull-up': () => ({
        cam: cam(-125, 6, [0, 1.42, 0.05], [1.45, 2.3]),
        props: () => [
            pullupBar({ y: BAR_Y }),
            band(() => [0.03, BAR_Y, 0], (rig) => at(rig.frames.shinL, [0, -0.07, 0.05])),
            band(() => [-0.03, BAR_Y, 0], (rig) => at(rig.frames.shinR, [0, -0.07, 0.05])),
            band((rig) => at(rig.frames.shinL, [0, -0.07, 0.05]), (rig) => at(rig.frames.shinR, [0, -0.07, 0.05])),
        ],
        timeline: phases({ p: 0 }, pullSteps('Knees in the band – pull your chest up', 'Chin over the bar'), (k) => pullUp(k, { knee: [mix(-6, 4, k.p), 95] })),
    }),
    'lat-pulldown': () => ({
        cam: cam(-148, 10, [0, 1.25, 0.15], [1.55, 2.2]),
        props: () => [latStation({ end: (rig) => handsMid(rig, 0.02), attachment: cableBar({ len: 0.86, lat: true }) })],
        timeline: phases({ p: 0 }, [
            { label: 'Full stretch, chest up, slight lean back', dur: 0.8, effort: 0.35 },
            { label: 'Drive the elbows down to your sides', dur: 1.1, to: { p: 1 }, effort: 1 },
            { label: 'Bar to the top of the chest', dur: 0.35, effort: 0.95 },
            { label: 'Let it rise slowly to a full stretch · 2 s', dur: 2.2, to: { p: 0 }, effort: 0.55 },
        ], ({ p }) => pulldown(p, 0.36)),
    }),
    'wide-grip-lat-pulldown': () => ({
        cam: cam(-150, 10, [0, 1.25, 0.15], [1.7, 2.2]),
        props: () => [latStation({ end: (rig) => handsMid(rig, 0.02), attachment: cableBar({ len: 1.0, lat: true }) })],
        timeline: phases({ p: 0 }, [
            { label: 'Wide grip, lean back 10–20°', dur: 0.8, effort: 0.35 },
            { label: 'Pull the bar to the upper chest', dur: 1.1, to: { p: 1 }, effort: 1 },
            { label: 'Elbows down to your sides', dur: 0.35, effort: 0.95 },
            { label: 'Control it back to a full stretch · 2 s', dur: 2.2, to: { p: 0 }, effort: 0.55 },
        ], ({ p }) => pulldown(p, 0.45)),
    }),
    'single-arm-cable-pulldown': () => {
        const pulley = [-0.16, 2.25, 0.5];
        return {
            cam: cam(-135, 8, [0, 1.2, 0.2], [1.6, 2.45]),
            props: () => [cableColumn({ pulley, end: handleEnd('R'), attachment: dHandle('R') })],
            timeline: phases({ p: 0 }, [
                { label: 'Kneel tall, arm stretched up to the pulley', dur: 0.8, effort: 0.35 },
                { label: 'Pull the elbow down and in to your hip', dur: 1.1, to: { p: 1 }, effort: 1 },
                { label: 'Squeeze the lat, torso still', dur: 0.4, effort: 0.95 },
                { label: 'Return slowly to a full stretch · 2 s', dur: 2.2, to: { p: 0 }, effort: 0.55 },
            ], ({ p }) => ({
                root: { p: [0, 0.5, 0], r: [4, 0, 0] }, spine: [0, mix(-4, 0, p), 0], chest: [0, 0, 0], neck: [-4, 0, 0],
                legs: { hip: [0, 4, 0], knee: 92, ankle: -45 },
                armL: { sh: [14, 12, 0], el: 40, sup: 30 },
                armR: { ik: { to: lerp3([-0.17, 1.55, 0.32], [-0.25, 0.86, 0.05], p), pole: [-0.5, -0.4, -0.5], grip: [0, 0, 1], palm: [mix(0, 1, p), 0, mix(1, 0, p)] }, clav: [mix(20, -6, p), mix(4, -10, p)] },
            })),
        };
    },
    'barbell-row': () => {
        const base = bentOver(52);
        const r = solve(base);
        const sh = mid(r.points.shoulderL, r.points.shoulderR);
        const hang = [0, sh.y - 0.6, sh.z + 0.03];
        const touch = at(r.frames.chest, [0, -0.06, 0.16]).toArray();
        return {
            cam: cam(-108, 14, [0, 0.8, 0.0], [1.9, 1.75]),
            props: () => [barbell({ plates: 1 })],
            timeline: phases({ b: 0 }, [
                { label: 'Hinge to about 45°, back flat, knees soft', dur: 0.8, effort: 0.4 },
                { label: 'Row the bar to your lower ribs', dur: 1.0, to: { b: 1 }, effort: 1 },
                { label: 'Squeeze the shoulder blades', dur: 0.4, effort: 0.95 },
                { label: 'Lower to straight arms · 2 s', dur: 2.0, to: { b: 0 }, effort: 0.55 },
            ], ({ b }) => {
                const bar = lerp3(hang, touch, b);
                return {
                    ...base,
                    arms: { ik: { to: [0.27, bar[1], bar[2]], pole: [0.35, 0.5, -1], grip: [1, 0, 0], palm: [0, -0.4, -1] }, clav: [mix(-4, 4, b), mix(10, -14, b)] },
                    props: { bar },
                };
            }),
        };
    },
    'one-arm-dumbbell-row': () => {
        const base = benchRowBase();
        const r = solve(base);
        const sh = r.points.shoulderR;
        const hang = [sh.x - 0.01, sh.y - 0.6, sh.z + 0.02];
        const hip = at(r.frames.pelvis, [-0.2, 0.16, 0.06]).toArray();
        return {
            cam: cam(-112, 14, [0, 0.72, 0.05], [1.8, 1.5]),
            props: () => [bench({ z0: -0.55, z1: 0.6, x: 0.13, h: 0.42 }), ...dumbbells()],
            timeline: phases({ b: 0 }, [
                { label: 'Hand and knee on the bench, back flat', dur: 0.8, effort: 0.4 },
                { label: 'Row the dumbbell to your hip', dur: 1.0, to: { b: 1 }, effort: 1 },
                { label: 'Elbow close to the body, squeeze', dur: 0.4, effort: 0.95 },
                { label: 'Lower to a full stretch · 2 s', dur: 2.0, to: { b: 0 }, effort: 0.55 },
            ], ({ b }) => ({
                ...base,
                props: { dbL: false },
                armR: { ik: { to: lerp3(hang, hip, b), pole: [-0.15, 0.6, -1], grip: [0, 0, 1], palm: [1, 0, 0] }, clav: [mix(-6, 4, b), mix(12, -14, b)] },
            })),
        };
    },
    'dumbbell-chest-supported-row': () => {
        const pelvis = [0, 0.6, 0.12];
        const base = chestSupported(58, pelvis);
        const r = solve(base);
        const c = r.frames.chest;
        const sh = r.points.shoulderL;
        const hang = [sh.x + 0.02, sh.y - 0.6, sh.z + 0.02];
        const top = at(c, [0.21, -0.04, 0.02]).toArray();
        const benchProp = bench({ z0: -0.52, z1: 0.42, incline: 32, hinge: 0.06 });
        benchProp.obj.rotation.y = Math.PI;
        return {
            cam: cam(-118, 14, [0, 0.7, 0.2], [1.9, 1.6]),
            props: () => [benchProp, ...dumbbells()],
            timeline: phases({ b: 0 }, [
                { label: 'Chest on the bench, dumbbells hanging', dur: 0.8, effort: 0.4 },
                { label: 'Row both dumbbells up', dur: 1.0, to: { b: 1 }, effort: 1 },
                { label: 'Squeeze the shoulder blades together', dur: 0.4, effort: 0.95 },
                { label: 'Lower to a full stretch · 2 s', dur: 2.0, to: { b: 0 }, effort: 0.55 },
            ], ({ b }) => ({
                ...base,
                legs: { plant: { at: [0.15, 0, -0.62], yaw: 6, heel: 55, pole: [0.1, 0, 1] } },
                arms: { ik: { to: lerp3(hang, top, b), pole: [0.4, 0.4, -1], grip: [0, 0, 1], palm: [-1, 0, 0] }, clav: [mix(-4, 2, b), mix(12, -16, b)] },
            })),
        };
    },
    'chest-supported-row': () => {
        const base = { ...chestSupported(44, [0, 0.98, -0.12]), legs: { plant: { at: [0.14, 0.12, -0.16], yaw: 8 } } };
        const r = solve(base);
        const c = r.frames.chest;
        const sh = r.points.shoulderL;
        const pad = at(c, [0, 0.07, 0.19]);
        const tilt = 44 - 4;
        const hang = [0.24, sh.y - 0.58, sh.z + 0.04];
        const top = at(c, [0.24, -0.06, 0.08]).toArray();
        return {
            cam: cam(-112, 12, [0, 0.85, 0.1], [1.9, 1.85]),
            props: () => [
                fixed(
                    rbox([0.36, 0.48, 0.08], pad.toArray(), 0.03, M.pad, [tilt, 0, 0]),
                    rod([0, pad.y - 0.1, pad.z + 0.08], [0, 0.05, pad.z + 0.28], 0.03, M.steel),
                    box([0.62, 0.12, 0.42], [0, 0.06, -0.12], M.steel),
                    box([0.08, 0.05, 1.6], [0, 0.025, 0.0], M.steel),
                ),
                tBar([0, 0.12, -0.75]),
            ],
            timeline: phases({ b: 0 }, [
                { label: 'Chest on the pad, arms fully stretched', dur: 0.8, effort: 0.4 },
                { label: 'Pull the elbows back toward your hips', dur: 1.0, to: { b: 1 }, effort: 1 },
                { label: 'Pause and squeeze', dur: 0.5, effort: 0.95 },
                { label: 'Lower to a full stretch · 2 s', dur: 2.0, to: { b: 0 }, effort: 0.55 },
            ], ({ b }) => ({
                ...base,
                arms: { ik: { to: lerp3(hang, top, b), pole: [0.45, 0.4, -1], grip: [1, 0, 0], palm: [0, -0.3, -1] }, clav: [mix(-4, 2, b), mix(12, -16, b)] },
            })),
        };
    },
    'machine-row': () => ({
        cam: cam(-118, 10, [0, 0.95, 0.25], [1.8, 1.8]),
        props: () => [machineSeat({ chestPad: [1.0, 0.3] }), leverHandles([0.26, 1.75, 0.85]), fixed(box([0.1, 1.85, 0.1], [0, 0.925, 0.98], M.steel), box([0.62, 0.08, 0.08], [0, 1.75, 0.93], M.steel), box([0.6, 0.05, 0.5], [0, 0.025, 0.9], M.steel))],
        timeline: phases({ b: 0 }, [
            { label: 'Chest on the pad, full stretch forward', dur: 0.8, effort: 0.4 },
            { label: 'Row the elbows back past your torso', dur: 1.0, to: { b: 1 }, effort: 1 },
            { label: 'Squeeze the shoulder blades', dur: 0.4, effort: 0.95 },
            { label: 'Return slowly to a full stretch · 2 s', dur: 2.0, to: { b: 0 }, effort: 0.55 },
        ], ({ b }) => ({
            root: { p: [0, 0.56, 0.02], r: [6, 0, 0] }, spine: [0, 0, 0], chest: [0, 0, 0], neck: [-4, 0, 0],
            legs: { plant: { at: [0.17, 0, 0.42], yaw: 10, pole: [0.3, 0.3, 1] } },
            arms: { ik: { to: lerp3([0.21, 1.06, 0.69], [0.24, 1.0, 0.18], b), pole: [0.35, -0.3, -1], grip: [0, 1, 0], palm: [-1, 0, 0] }, clav: [mix(-4, 2, b), mix(14, -16, b)] },
        })),
    }),
    'close-grip-seated-cable-row': () => {
        const pulley = [0, 0.4, 1.1];
        return {
            cam: cam(-100, 10, [0, 0.62, 0.35], [2.1, 1.45]),
            props: () => [
                cableColumn({ pulley, end: (rig) => vApex(rig, pulley), attachment: vHandle(pulley) }),
                fixed(rbox([0.36, 0.08, 1.0], [0, 0.34, 0.05], 0.03, M.pad), box([0.08, 0.3, 0.08], [0, 0.15, 0.05], M.steel), box([0.08, 0.05, 1.5], [0, 0.025, 0.35], M.steel),
                    rbox([0.48, 0.34, 0.05], [0, 0.2, 0.93], 0.02, M.steel, [-14, 0, 0])),
            ],
            timeline: phases({ b: 0 }, [
                { label: 'Sit tall, slight reach forward', dur: 0.8, effort: 0.4 },
                { label: 'Row the handle to your lower ribs', dur: 1.0, to: { b: 1 }, effort: 1 },
                { label: 'Squeeze the shoulder blades together', dur: 0.4, effort: 0.95 },
                { label: 'Return slowly – don’t round your back', dur: 2.0, to: { b: 0 }, effort: 0.55 },
            ], ({ b }) => ({
                root: { p: [0, 0.48, 0.0], r: [mix(14, -4, b), 0, 0] }, spine: [mix(4, 0, b), 0, 0], chest: [mix(2, -4, b), 0, 0], neck: [-6, 0, 0],
                legs: { plant: { at: [0.13, 0.18, 0.86], pitch: 76, yaw: 4, pole: [0.1, 1, 0.2] } },
                arms: { ik: { to: lerp3([0.06, 0.82, 0.74], [0.07, 0.86, 0.22], b), pole: [0.3, -0.4, -1], grip: [0, 1, 0.2], palm: [-1, 0, 0] }, clav: [mix(-4, 0, b), mix(14, -16, b)] },
            })),
        };
    },
    'inverted-row': () => ({
        cam: cam(-78, 8, [0, 0.6, -0.72], [2.2, 1.4]),
        props: () => [pullupBar({ y: BAR_LOW, z: INV_BAR_Z, w: 1.6 })],
        timeline: phases({ a: INV.bottom }, [
            { label: 'Hang under the bar, body straight, heels down', dur: 0.8, effort: 0.4 },
            { label: 'Pull your chest to the bar', dur: 1.0, to: { a: INV.top }, effort: 1 },
            { label: 'Squeeze the shoulder blades', dur: 0.4, effort: 0.95 },
            { label: 'Lower to straight arms · 2 s', dur: 2.0, to: { a: INV.bottom }, effort: 0.55 },
        ], ({ a }) => {
            const t = (a - INV.bottom) / (INV.top - INV.bottom);
            return {
                ...invertedBody(a),
                arms: { ik: { to: [0.3, BAR_LOW, INV_BAR_Z], pole: [0.6, -1, 0.3], grip: [1, 0, 0], palm: [0, 0.3, 1] }, clav: [mix(10, -4, t), mix(14, -14, t)] },
            };
        }),
    }),
    'renegade-row': () => {
        const base = renegadeBase();
        const r = solve(base);
        const hip = (s) => at(r.frames.pelvis, [s * 0.2, 0.18, 0.08]).toArray();
        const handOn = [0.2, 0.068, RENEGADE_HANDS_Z];
        const row = (s, u) => lerp3(handOn.map((v, i) => (i === 0 ? s * v : v)), hip(s), u);
        const pole = (s) => [s * 0.3, 0.6, -1];
        return {
            cam: cam(-58, 14, [0, 0.36, 0.78], [2.1, 1.3]),
            props: () => dumbbells({ r: 0.065 }),
            timeline: phases({ l: 0, r: 0 }, [
                { label: 'High plank on the dumbbells, feet wide', dur: 0.7, effort: 0.5 },
                { label: 'Row the right dumbbell to your hip', dur: 0.9, to: { r: 1 }, effort: 1 },
                { label: 'Hips square – don’t twist', dur: 0.3, effort: 0.95 },
                { label: 'Put it down with control', dur: 1.0, to: { r: 0 }, effort: 0.6 },
                { label: 'Row the left dumbbell to your hip', dur: 0.9, to: { l: 1 }, effort: 1 },
                { label: 'Hips square – don’t twist', dur: 0.3, effort: 0.95 },
                { label: 'Put it down with control', dur: 1.0, to: { l: 0 }, effort: 0.6 },
            ], ({ l, r: rr }) => ({
                ...renegadeBase(3 * (l - rr)),
                armL: { ik: { to: row(1, l), pole: l > 0.02 ? pole(1) : [0.5, 0.15, -1], grip: [0, 0, 1], palm: [-1, 0, 0] }, clav: [0, mix(8, -12, l)] },
                armR: { ik: { to: row(-1, rr), pole: rr > 0.02 ? pole(-1) : [-0.5, 0.15, -1], grip: [0, 0, 1], palm: [1, 0, 0] }, clav: [0, mix(8, -12, rr)] },
            })),
        };
    },
    'dumbbell-shrug': () => ({
        cam: cam(-150, 8, [0, 1.2, 0.0], [1.3, 1.6]),
        props: () => dumbbells(),
        timeline: shrug(({ s }) => ({ ...STAND, arms: { ik: { to: [0.24, HANG_Y + 0.065 * s, 0.0], grip: [0, 0, 1], palm: [-1, 0, 0], pole: [0.3, 0, -1] }, clav: [mix(-2, 26, s), 0] } })),
    }),
    'barbell-shrug': () => ({
        cam: cam(-150, 8, [0, 1.2, 0.05], [1.4, 1.6]),
        props: () => [barbell({ plates: 1, follow: true })],
        timeline: shrug(({ s }) => ({ ...STAND, arms: { ik: { to: [0.25, HANG_Y + 0.03 + 0.065 * s, 0.11], grip: [1, 0, 0], palm: [0, 0, -1], pole: [0.3, 0, -1] }, clav: [mix(-2, 26, s), 0] } })),
    }),
    'reverse-pec-deck': () => {
        const y = 1.42;
        const parts = ['L', 'R'].map(() => ({ lever: dynRod(0.024, M.steel), pad: cyl(0.025, 0.2, [0, 0, 0], M.rubber), post: dynRod(0.016, M.steel) }));
        return {
            cam: cam(-150, 16, [0, 1.05, 0.1], [1.75, 1.7]),
            props: () => [machineSeat({ chestPad: [1.0, 0.28] }), fixed(box([0.1, 1.75, 0.1], [0, 0.875, 0.62], M.steel), box([0.1, 0.1, 0.4], [0, 1.7, 0.45], M.steel)),
                moving((obj, st, rig) => {
                    parts.forEach(({ lever, pad, post }, i) => {
                        const g = rig.points[i ? 'gripR' : 'gripL'];
                        const s = i ? -1 : 1;
                        pad.position.copy(g);
                        post.set(g.clone().add(new Vector3(0, 0.08, 0)), g.clone().setY(y + 0.18));
                        lever.set([s * 0.12, y + 0.18, 0.45], g.clone().setY(y + 0.18));
                    });
                }, parts.flatMap((p) => [p.lever, p.pad, p.post]))],
            timeline: phases({ a: 6 }, [
                { label: 'Chest on the pad, arms out in front', dur: 0.6, effort: 0.4 },
                { label: 'Sweep the handles back and out', dur: 1.0, to: { a: 92 }, effort: 1 },
                { label: 'Squeeze the rear delts', dur: 0.6, effort: 1 },
                { label: 'Return slowly · 2 s', dur: 2.0, to: { a: 6 }, effort: 0.5 },
            ], ({ a }) => ({
                root: { p: [0, 0.56, 0.0], r: [4, 0, 0] }, spine: [0, 0, 0], chest: [0, 0, 0], neck: [-6, 0, 0],
                legs: { plant: { at: [0.17, 0, 0.4], yaw: 10, pole: [0.3, 0.3, 1] } },
                arms: { sh: [84, a, 0], el: 10, sup: 0, clav: [0, mix(12, -12, a / 92)] },
            })),
        };
    },
    'rear-delt-cable-fly': () => ({
        cam: cam(-155, 12, [0, 1.15, 0.1], [2.3, 2.1]),
        props: () => [
            cableColumn({ pulley: [-0.95, 1.42, 0.4], end: handleEnd('L'), attachment: dHandle('L') }),
            cableColumn({ pulley: [0.95, 1.42, 0.4], end: handleEnd('R'), attachment: dHandle('R') }),
        ],
        timeline: phases({ a: -24 }, [
            { label: 'Cables crossed, arms out in front', dur: 0.6, effort: 0.4 },
            { label: 'Sweep the hands out and back to a T', dur: 1.0, to: { a: 90 }, effort: 1 },
            { label: 'Squeeze the rear delts', dur: 0.5, effort: 1 },
            { label: 'Return slowly, cables crossing', dur: 2.0, to: { a: -24 }, effort: 0.5 },
        ], ({ a }) => ({ ...STAND, arms: { sh: [86, a, 0], el: 8, sup: -90, clav: [0, mix(12, -12, (a + 24) / 114)] } })),
    }),
    'face-pull': () => {
        const pulley = [0, 1.6, 0.95];
        return {
            cam: cam(-118, 10, [0, 1.25, 0.25], [1.9, 1.8]),
            props: () => [cableColumn({ pulley, end: (rig) => ropeEnd(rig, 0.14, pulley), attachment: rope({ toward: pulley, lift: 0.14 }) })],
            timeline: phases({ f: 0 }, [
                { label: 'Rope at face height, arms straight', dur: 0.6, effort: 0.4 },
                { label: 'Pull toward your face, splitting the rope', dur: 1.0, to: { f: 1 }, effort: 1 },
                { label: 'Elbows high, hands rotate back', dur: 0.5, effort: 1 },
                { label: 'Return slowly · 2 s', dur: 2.0, to: { f: 0 }, effort: 0.5 },
            ], ({ f }) => ({
                ...STAND, root: { p: [0, BODY.hip - 0.02, -0.03], r: [-4, 0, 0] },
                arms: { ik: { to: lerp3([0.05, 1.5, 0.52], [0.21, 1.6, 0.04], f), pole: [1, mix(-0.5, 0.25, f), -0.5], grip: [0, 1, 0], palm: [-1, 0, mix(0, 0.8, f)] }, clav: [mix(4, 10, f), mix(14, -16, f)] },
            })),
        };
    },
    'band-pull-apart': () => ({
        cam: cam(-150, 12, [0, 1.2, 0.1], [1.7, 1.6]),
        props: () => [band((rig) => rig.points.gripL, (rig) => rig.points.gripR, { r: 0.012 })],
        timeline: phases({ a: 4 }, [
            { label: 'Band at shoulder height, arms straight', dur: 0.6, effort: 0.35 },
            { label: 'Pull the band apart to your chest', dur: 1.0, to: { a: 88 }, effort: 1 },
            { label: 'Squeeze the upper back', dur: 0.5, effort: 1 },
            { label: 'Return slowly', dur: 1.6, to: { a: 4 }, effort: 0.5 },
        ], ({ a }) => ({ ...STAND, arms: { sh: [86, a, 0], el: 4, sup: -90, clav: [0, mix(12, -14, a / 88)] } })),
    }),
};

function shrug(build) {
    return phases({ s: 0 }, [
        { label: 'Stand tall, arms long', dur: 0.6, effort: 0.4 },
        { label: 'Shrug straight up toward your ears', dur: 0.7, to: { s: 1 }, effort: 1 },
        { label: 'Hold 1 s', dur: 1.0, effort: 1 },
        { label: 'Lower slowly to a full stretch', dur: 1.6, to: { s: 0 }, effort: 0.5 },
    ], build);
}
