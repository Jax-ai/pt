/*
 * Squats, lunges, step-ups, leg machines and calf raises.
 */
import { phases } from '../timeline.js';
import { M, barbell, bench, box, cyl, dumbbell, dumbbells, fixed, floorLines, follow, gobletDumbbell, group, moving, rbox, rod, step } from '../props.js';
import { Vector3 } from 'three';
import { BODY, cam, feet, mix, solve } from './common.js';

const RAD = Math.PI / 180;

/* ── Squats ───────────────────────────────────────────────────────────── */

/** Where a high-bar squat bar sits on the upper back (chest frame). */
const BACK_BAR = [0, 0.232, -0.088];
const backBarArms = { ik: { to: [0.3, 0.237, -0.083], frame: 'chest', pole: [0.3, -1, -0.5], grip: [1, 0, 0], palm: [0, 0, 1] }, clav: [5, -8] };
const gobletArms = { ik: { to: [0.05, 0.08, 0.2], frame: 'chest', pole: [0.15, -1, 0.15], grip: [0, 1, 0], palm: [-1, 0.3, 0] }, clav: [0, 8] };
const hangArms = { sh: [3, 7, 0], el: 6, sup: 0, clav: [0, -4] };

/**
 * Squat at depth d (0 standing, 1 bottom). Options: lean [top, bottom] (°), bottom pelvis height, stance half-width,
 * toe-out, arms, bar (balance the back bar over mid-foot) or cz (where the centre of mass sits).
 */
function squat(d, o = {}) {
    const lean = mix(o.lean?.[0] ?? 3, o.lean?.[1] ?? 36, Math.pow(Math.max(0, d), 0.85));
    return {
        root: { p: [0, mix(BODY.hip - 0.02, o.bottom ?? 0.475, d), 0], r: [lean, 0, 0] },
        spine: [-3, 0, 0], chest: [-5, 0, 0], neck: [-lean * 0.5, 0, 0],
        legs: feet(o.stance ?? 0.17, o.toe ?? 20),
        arms: typeof o.arms === 'function' ? o.arms(d, lean) : (o.arms ?? backBarArms),
        balance: o.bar ? { of: ['chest', BACK_BAR], z: 0.055 } : { z: o.cz ?? 0.06 },
    };
}

/** A box (or bench end) placed under the glutes at the bottom of a squat. */
function boxUnder(pose, { h = null, bench: isBench = false } = {}) {
    const hip = solve(pose).frames.pelvis.p;
    const top = h ?? hip.y - 0.1;
    const zFront = hip.z - 0.02;
    if (isBench) return bench({ z0: zFront - 1.15, z1: zFront, h: top });
    return step({ at: [0, 0, zFront - 0.2], w: 0.5, d: 0.4, h: top });
}

const squatSteps = (lower = 3) => [
    { label: 'Big breath in, brace your core', dur: 0.9, effort: 0.25 },
    { label: `Sit down between your hips · ${lower} s`, dur: lower, to: { d: 1 }, effort: 0.55 },
    { label: 'Knees out over your toes, chest up', dur: 0.35, effort: 0.6 },
    { label: 'Drive up through the whole foot', dur: 1.1, to: { d: 0 }, effort: 1 },
];

/* ── Lunges ───────────────────────────────────────────────────────────── */

/**
 * Split stance with the left foot in front: the front foot at zF, the back foot's ball near zB with its heel raised.
 * d lowers the hips straight down; cz places the centre of mass (mostly over the front foot).
 */
function lunge({ d = 0, zF = 0.36, zB = -0.42, hB = 35, lean = 4, cz = null, liftB = 0, flatB = 0, y0 = 0.87 }, armsSpec = hangArms) {
    return {
        root: { p: [0, mix(y0, 0.47, d), 0], r: [lean, 0, 0] },
        spine: [0, 0, 0], neck: [-lean * 0.6, 0, 0],
        legL: { plant: { at: [0.1, 0, zF], yaw: 4 } },
        legR: { plant: { at: [-0.1, liftB, zB], yaw: -2, heel: hB * (1 - flatB) } },
        arms: armsSpec,
        balance: { z: cz ?? mix(zB, zF, 0.62) },
    };
}

/* ── Leg press and hack squat ─────────────────────────────────────────── */

const SLED = 45 * RAD;
const E = [0, Math.sin(SLED), Math.cos(SLED)];   // leg press sled travel (up and forward)
const U = [0, Math.cos(SLED), -Math.sin(SLED)];  // along the platform, toward its top edge
const LP_HIP = [0, 0.53, -0.36];
const lpPoint = (s, o = 0, x = 0) => [x, LP_HIP[1] + s * E[1] + o * U[1], LP_HIP[2] + s * E[2] + o * U[2]];

/** Leg press: s = distance of the feet along the sled from the hips; o = how high the feet sit on the platform. */
function legPress({ s, heel = 0 }, { o = 0, x = 0.15, toe = 12 } = {}) {
    const foot = (sx) => ({ plant: { at: lpPoint(s, o, sx), pitch: 135, yaw: toe, heel, pole: [0.25, 0.7, -0.7] } });
    return {
        root: { p: LP_HIP, r: [-52, 0, 0] },
        spine: [-2, 0, 0], chest: [0, 0, 0], neck: [18, 0, 0],
        legL: foot(x), legR: { plant: { ...foot(-x).plant, pole: [-0.25, 0.7, -0.7] } },
        arms: { ik: { to: [0.27, 0.47, -0.3], pole: [0.4, -0.3, -1], grip: [0, 0, 1], palm: [-1, 0, 0] } },
        props: { sled: s, o },
    };
}

function legPressProp(o = 0) {
    const plate = rbox([0.8, 0.045, 0.62], [0, 0, 0], 0.02, M.steel, [45, 0, 0]);
    const carriage = group(
        plate,
        rod([0.42, -0.06, 0], [0.42, -0.06, -0.35], 0.03, M.steel), rod([-0.42, -0.06, 0], [-0.42, -0.06, -0.35], 0.03, M.steel),
        rod([0.42, -0.06, 0], [0.42, 0.3, 0.3], 0.03, M.steel), rod([-0.42, -0.06, 0], [-0.42, 0.3, 0.3], 0.03, M.steel),
        cyl(0.025, 0.2, [0.5, 0.3, 0.3], M.chrome, 'x'), cyl(0.025, 0.2, [-0.5, 0.3, 0.3], M.chrome, 'x'),
        cyl(0.17, 0.04, [0.56, 0.3, 0.3], M.iron, 'x', 32), cyl(0.17, 0.04, [-0.56, 0.3, 0.3], M.iron, 'x', 32),
    );
    const sled = moving((obj, st) => {
        const p = lpPoint(st.sled, 0);
        obj.position.set(p[0], p[1] + E[1] * 0.025, p[2] + E[2] * 0.025);
    }, carriage);
    const rail = (x) => rod([x, 0.25, -0.05], [x, 0.25 + 1.6 * E[1], -0.05 + 1.6 * E[2]], 0.035, M.steel);
    return [
        fixed(
            rbox([0.5, 0.09, 0.5], [0, 0.4, -0.38], 0.03, M.pad, [-12, 0, 0]),
            rbox([0.5, 0.08, 0.85], [0, 0.82, -0.78], 0.03, M.pad, [-38, 0, 0]),
            box([0.08, 0.34, 0.5], [0, 0.18, -0.45], M.steel),
            box([1.0, 0.06, 2.4], [0, 0.03, 0.2], M.steel),
            rail(0.42), rail(-0.42),
            rod([0.27, 0.42, -0.42], [0.27, 0.42, -0.18], 0.016, M.rubber), rod([-0.27, 0.42, -0.42], [-0.27, 0.42, -0.18], 0.016, M.rubber),
            rod([0.42, 0.05, 1.08], [0.42, 1.38, 1.08], 0.04, M.steel), rod([-0.42, 0.05, 1.08], [-0.42, 1.38, 1.08], 0.04, M.steel),
        ),
        sled,
    ];
}

/** Hack squat: the back pad slides along rails reclined 40° from vertical. d = distance travelled down the rail. */
const HS_AXIS = [0, Math.cos(40 * RAD), -Math.sin(40 * RAD)];
const HS_TOP = [0, 0.95, -0.03];
function hackSquat({ d }) {
    const hip = HS_TOP.map((v, i) => v - d * 0.37 * HS_AXIS[i]);
    return {
        root: { p: hip, r: [-40, 0, 0] },
        spine: [0, 0, 0], chest: [0, 0, 0], neck: [26, 0, 0],
        legs: { plant: { at: [0.15, 0.13, 0.37], pitch: 22, yaw: 14 } },
        arms: { ik: { to: [0.25, 0.3, 0.07], frame: 'chest', pole: [0.4, -1, -0.2], grip: [0, 0, 1], palm: [-1, 0, 0] }, clav: [6, 0] },
    };
}
function hackSquatProps() {
    const top = solve(hackSquat({ d: 0 }));
    const c = top.frames.chest;
    const base = c.p.clone().add(new Vector3(0, 0, -0.21).applyQuaternion(c.q));
    const a = HS_AXIS;
    const rail = (x) => rod([x, base.y - 1.0 * a[1], base.z - 1.0 * a[2]], [x, base.y + 0.9 * a[1], base.z + 0.9 * a[2]], 0.035, M.steel);
    return [
        fixed(
            rbox([0.78, 0.05, 0.5], [0, 0.105, 0.43], 0.02, M.steel, [-22, 0, 0]),
            box([0.9, 0.06, 1.8], [0, 0.03, 0.0], M.steel),
            rail(0.32), rail(-0.32),
        ),
        follow('chest',
            rbox([0.44, 0.7, 0.08], [0, 0.03, -0.165], 0.03, M.pad),
            rbox([0.13, 0.08, 0.24], [0.115, 0.31, -0.04], 0.035, M.pad), rbox([0.13, 0.08, 0.24], [-0.115, 0.31, -0.04], 0.035, M.pad),
            rod([0.25, 0.3, -0.06], [0.25, 0.3, 0.12], 0.016, M.rubber), rod([-0.25, 0.3, -0.06], [-0.25, 0.3, 0.12], 0.016, M.rubber),
            box([0.7, 0.08, 0.06], [0, -0.2, -0.22], M.steel),
            cyl(0.025, 0.2, [0.42, -0.2, -0.24], M.chrome, 'x'), cyl(0.21, 0.04, [0.5, -0.2, -0.24], M.iron, 'x', 32),
            cyl(0.025, 0.2, [-0.42, -0.2, -0.24], M.chrome, 'x'), cyl(0.21, 0.04, [-0.5, -0.2, -0.24], M.iron, 'x', 32),
        ),
    ];
}

/* ── Seated leg machines ──────────────────────────────────────────────── */

const SEAT_HIP = [0, 0.6, 0];
const handles = { ik: { to: [0.27, 0.5, 0.04], pole: [0.5, -0.2, -1], grip: [0, 0, 1], palm: [-1, 0, 0] } };

/** Seated upright on a machine; hip = the thighs' angle from vertical (88 ≈ level), recline tilts the pelvis back. */
function seated({ hip = 88, knee = 90, ankle = 5, abd = 5, recline = -10 }) {
    return {
        root: { p: SEAT_HIP, r: [recline, 0, 0] },
        spine: [2, 0, 0], neck: [-recline - 4, 0, 0],
        legs: { hip: [hip - recline, abd, 0], knee, ankle },
        arms: handles,
    };
}

function seatProps({ back = -10, seatZ = 0.06, extra = [] } = {}) {
    return fixed(
        rbox([0.44, 0.08, 0.5], [0, 0.46, seatZ - 0.09], 0.03, M.pad),
        rbox([0.44, 0.62, 0.08], [0, 0.84, -0.18], 0.03, M.pad, [back, 0, 0]),
        box([0.08, 0.42, 0.08], [0, 0.21, -0.05], M.steel), box([0.6, 0.05, 0.9], [0, 0.025, -0.05], M.steel),
        rod([0.27, 0.48, -0.12], [0.27, 0.48, 0.12], 0.016, M.rubber), rod([-0.27, 0.48, -0.12], [-0.27, 0.48, 0.12], 0.016, M.rubber),
        rod([0.27, 0.48, -0.12], [0.27, 0.1, -0.12], 0.02, M.steel), rod([-0.27, 0.48, -0.12], [-0.27, 0.1, -0.12], 0.02, M.steel),
        box([0.3, 1.3, 0.25], [0.62, 0.65, -0.35], M.steel), ...extra,
    );
}

/** A roller pad across both shins (or calves) on a lever pivoting at the knees. side: +1 in front of the shin, -1 behind. */
function shinRoller(side = 1, at = 0.36) {
    return follow('shinL',
        cyl(0.055, 0.36, [-BODY.hipW, -at, side * 0.08], M.pad, 'x'),
        rod([0.17, 0, 0], [0.17, -at, side * 0.08], 0.022, M.steel),
        cyl(0.04, 0.05, [0.17, 0, 0], M.steel, 'x'),
    );
}

/* ── Calves ───────────────────────────────────────────────────────────── */

/** Standing on the balls of the feet on an edge at height y, heels raised h° (negative = dropped into the stretch). */
function calfStand(h, { y = 0.08, z = 0.12, x = 0.11, one = false } = {}) {
    const leg = { hip: [0, 2, 0], knee: 3, ankle: -h, toe: h };
    const hooked = { hip: [8, 0, 0], knee: 75, ankle: -20 };
    return {
        root: { r: [0, 0, 0] },
        legL: one ? hooked : leg,
        legR: leg,
        anchor: { of: ['toeR', [0, -0.025, 0.01]], to: [one ? x : -x, y, z] },
    };
}

/* ── Definitions ──────────────────────────────────────────────────────── */

const SQUAT_CAM = cam(-38, 8, [0, 0.92, 0.05], [1.9, 1.95]);
const SIDE_CAM = cam(-62, 8, [0, 0.92, 0.05], [1.5, 1.95]);

export default {
    'barbell-back-squat': () => ({
        cam: SQUAT_CAM,
        props: () => [barbell({ plates: 2, on: ['chest', BACK_BAR] })],
        timeline: phases({ d: 0 }, squatSteps(3), ({ d }) => squat(d, { bar: true })),
    }),
    'box-squat': () => {
        const opts = { bar: true, bottom: 0.56, lean: [3, 40] };
        return {
            cam: cam(-58, 8, [0, 0.9, -0.05], [1.9, 1.95]),
            props: () => [barbell({ plates: 2, on: ['chest', BACK_BAR] }), boxUnder(squat(1, opts), { bench: true })],
            timeline: phases({ d: 0 }, [
                { label: 'Brace, bar over mid-foot', dur: 0.8, effort: 0.25 },
                { label: 'Sit back and down to the bench · 3 s', dur: 3, to: { d: 1 }, effort: 0.55 },
                { label: 'Touch lightly – don’t relax on it', dur: 0.4, effort: 0.6 },
                { label: 'Drive up through the whole foot', dur: 1.1, to: { d: 0 }, effort: 1 },
            ], ({ d }) => squat(d, opts)),
        };
    },
    'goblet-squat': () => ({
        cam: cam(-40, 8, [0, 0.88, 0.05], [1.4, 1.9]),
        props: () => [gobletDumbbell()],
        timeline: phases({ d: 0 }, [
            { label: 'Dumbbell held against your chest', dur: 0.8, effort: 0.25 },
            { label: 'Sit down between your knees · 3 s', dur: 3, to: { d: 1 }, effort: 0.55 },
            { label: 'Elbows inside the knees, chest proud', dur: 0.4, effort: 0.6 },
            { label: 'Stand up through the whole foot', dur: 1.1, to: { d: 0 }, effort: 1 },
        ], ({ d }) => squat(d, { arms: gobletArms, lean: [2, 22], bottom: 0.44, stance: 0.19, toe: 22 })),
    }),
    'goblet-box-squat': () => {
        const opts = { arms: gobletArms, lean: [2, 30], bottom: 0.53, stance: 0.17 };
        return {
            cam: cam(-55, 8, [0, 0.85, -0.02], [1.45, 1.9]),
            props: () => [gobletDumbbell(), boxUnder(squat(1, opts))],
            timeline: phases({ d: 0 }, [
                { label: 'Dumbbell at your chest, feet shoulder width', dur: 0.6, effort: 0.25 },
                { label: 'Sit back to the box', dur: 1.6, to: { d: 1 }, effort: 0.55 },
                { label: 'Touch, don’t sit', dur: 0.25, effort: 0.6 },
                { label: 'Drive up to stand tall', dur: 0.9, to: { d: 0 }, effort: 1 },
            ], ({ d }) => squat(d, opts)),
        };
    },
    'bodyweight-box-squat': () => {
        const arms = (d, lean) => ({ sh: [mix(20, 88, Math.min(1, d * 2.5)) - lean * 0.6, 8, 0], el: 6, sup: 0 });
        const opts = { arms, lean: [2, 42], bottom: 0.55, stance: 0.16, cz: 0.07 };
        return {
            cam: cam(-60, 8, [0, 0.85, -0.02], [1.5, 1.9]),
            props: () => [boxUnder(squat(1, opts))],
            timeline: phases({ d: 0 }, [
                { label: 'Feet shoulder width, arms forward', dur: 0.7, effort: 0.2 },
                { label: 'Sit back and down slowly', dur: 2.2, to: { d: 1 }, effort: 0.5 },
                { label: 'Touch the seat lightly', dur: 0.4, effort: 0.55 },
                { label: 'Lean forward, stand up – no hands', dur: 1.1, to: { d: 0 }, effort: 1 },
            ], ({ d }) => squat(d, opts)),
        };
    },
    'dumbbell-thruster': () => {
        const arms = (p) => ({
            ik: { to: [mix(0.2, 0.19, p), mix(0.26, 0.86, p), mix(0.11, -0.03, p)], frame: 'chest', pole: [mix(0.3, 1, p), mix(-1, -0.2, p), mix(0.6, 0, p)], grip: [0, 0, 1], palm: [-1, 0, 0] },
            clav: [mix(0, 16, p), 0],
        });
        return {
            cam: cam(-40, 8, [0, 1.05, 0.05], [1.5, 2.3]),
            props: () => dumbbells(),
            timeline: phases({ d: 0, p: 0 }, [
                { label: 'Dumbbells at your shoulders, palms in', dur: 0.6, effort: 0.25 },
                { label: 'Squat until your thighs are parallel', dur: 1.2, to: { d: 1 }, effort: 0.55 },
                { label: 'Drive up hard and press overhead', dur: 0.9, to: { d: 0, p: 1 }, effort: 1 },
                { label: 'Ribs down, elbows locked', dur: 0.35, effort: 0.8 },
                { label: 'Lower to your shoulders', dur: 0.7, to: { p: 0 }, effort: 0.45 },
            ], ({ d, p }) => squat(d, { arms: () => arms(p), lean: [2, 24], bottom: 0.5, stance: 0.17 })),
        };
    },
    'wall-sit': () => ({
        cam: cam(-70, 6, [0, 0.8, 0.12], [1.5, 1.8]),
        props: () => [fixed(box([1.8, 2.2, 0.1], [0, 1.1, -0.18], M.light))],
        timeline: phases({ d: 0 }, [
            { label: 'Back flat on the wall, feet forward', dur: 0.8, effort: 0.2 },
            { label: 'Slide down until your knees are at 90°', dur: 2.0, to: { d: 1 }, effort: 0.7 },
            { label: 'Hold – knees over ankles, keep breathing', dur: 4.0, effort: 0.9 },
            { label: 'Slide back up', dur: 1.5, to: { d: 0 }, effort: 0.5 },
        ], ({ d }, t) => ({
            root: { p: [0, mix(0.83, 0.5, d), 0], r: [0, 0, 0] },
            spine: [0, 0, 0], chest: [Math.sin(t * 2.1) * 1.2 * d, 0, 0], neck: [0, 0, 0],
            legs: { plant: { at: [0.13, 0, 0.42], yaw: 8 } },
            armL: { ik: { to: [-0.15, 0.13, 0.13], frame: 'chest', pole: [0.3, -1, 0.2] } },
            armR: { ik: { to: [0.15, 0.1, 0.16], frame: 'chest', pole: [-0.3, -1, 0.2] } },
        })),
    }),
    'hack-squat': () => ({
        cam: cam(-74, 8, [0, 0.85, 0.15], [1.8, 1.95]),
        props: () => hackSquatProps(),
        timeline: phases({ d: 0 }, [
            { label: 'Shoulders under the pads, back flat', dur: 0.8, effort: 0.25 },
            { label: 'Lower for a full 3 s', dur: 3, to: { d: 1 }, effort: 0.55 },
            { label: 'Pain-free depth – no bounce', dur: 0.35, effort: 0.6 },
            { label: 'Drive through the whole foot', dur: 1.1, to: { d: 0.05 }, effort: 1 },
            { label: 'Stop just short of lockout', dur: 0.3, to: { d: 0 }, effort: 0.5 },
        ], hackSquat),
    }),
    'leg-press': () => ({
        cam: cam(-88, 12, [0, 0.8, 0.05], [2.1, 1.75]),
        props: () => legPressProp(),
        timeline: phases({ s: 0.9 }, [
            { label: 'Back and hips flat on the pad', dur: 0.8, effort: 0.3 },
            { label: 'Lower slowly · 3 s to about 90°', dur: 3, to: { s: 0.6 }, effort: 0.55 },
            { label: 'Lower back stays down', dur: 0.3, effort: 0.6 },
            { label: 'Press through the whole foot', dur: 1.1, to: { s: 0.9 }, effort: 1 },
        ], (k) => legPress(k)),
    }),
    'leg-press-high-wide': () => ({
        cam: cam(-84, 14, [0, 0.8, 0.05], [2.1, 1.75]),
        props: () => legPressProp(),
        timeline: phases({ s: 0.86 }, [
            { label: 'Feet high and wide, toes slightly out', dur: 0.8, effort: 0.3 },
            { label: 'Lower into a deep hip bend · 3 s', dur: 3, to: { s: 0.5 }, effort: 0.55 },
            { label: 'Lower back stays down', dur: 0.3, effort: 0.6 },
            { label: 'Push through your heels', dur: 1.1, to: { s: 0.86 }, effort: 1 },
        ], (k) => legPress(k, { o: 0.14, x: 0.22, toe: 26 })),
    }),
    'leg-press-calf-raise': () => ({
        cam: cam(-86, 12, [0, 0.82, 0.1], [2.0, 1.7]),
        props: () => legPressProp(),
        timeline: phases({ s: 0.88, heel: -15 }, [
            { label: 'Balls of the feet on the bottom edge', dur: 0.6, effort: 0.3 },
            { label: 'Press through your toes', dur: 0.9, to: { s: 0.96, heel: 28 }, effort: 1 },
            { label: 'Squeeze at the top', dur: 0.4, effort: 0.9 },
            { label: 'Lower into a full stretch', dur: 1.6, to: { s: 0.88, heel: -15 }, effort: 0.5 },
        ], (k) => legPress(k, { o: -0.17, x: 0.13, toe: 6 })),
    }),
    'split-squat': () => ({
        cam: cam(-70, 8, [0, 0.85, 0], [1.6, 1.9]),
        props: () => dumbbells(),
        timeline: phases({ d: 0 }, [
            { label: 'Long split stance, tall torso', dur: 0.7, effort: 0.25 },
            { label: 'Lower straight down · 2 s', dur: 2, to: { d: 1 }, effort: 0.55 },
            { label: 'Back knee just above the floor', dur: 0.3, effort: 0.6 },
            { label: 'Drive up through the front heel', dur: 1, to: { d: 0 }, effort: 1 },
        ], ({ d }) => lunge({ d, hB: mix(35, 72, d), cz: mix(0.03, 0.04, d) })),
    }),
    'bulgarian-split-squat': () => {
        const benchZ = -0.62;
        return {
            cam: cam(-68, 8, [0, 0.8, -0.1], [1.7, 1.85]),
            props: () => [...dumbbells(), bench({ z0: benchZ - 1.1, z1: benchZ, h: 0.44 })],
            timeline: phases({ d: 0 }, [
                { label: 'Back foot laces-down on the bench', dur: 0.7, effort: 0.25 },
                { label: 'Lower straight down · 2–3 s', dur: 2.5, to: { d: 1 }, effort: 0.55 },
                { label: 'Front thigh about parallel', dur: 0.3, effort: 0.6 },
                { label: 'Drive through the front heel', dur: 1.1, to: { d: 0 }, effort: 1 },
            ], ({ d }) => ({
                root: { p: [0, mix(0.86, 0.5, d), 0], r: [mix(5, 14, d), 0, 0] },
                spine: [0, 0, 0], neck: [-mix(5, 14, d) * 0.6, 0, 0],
                legL: { plant: { at: [0.1, 0, 0.34], yaw: 4 } },
                legR: { ik: { to: [-0.1, 0.5, benchZ + 0.03], pole: [0, -0.4, 1] }, foot: [195, 0] },
                arms: hangArms,
                balance: { z: 0.1 },
            })),
        };
    },
    'dumbbell-reverse-lunge': () => ({
        cam: cam(-70, 8, [0, 0.88, -0.1], [1.7, 1.95]),
        props: () => dumbbells(),
        timeline: phases({ s: 0, d: 0 }, [
            { label: 'Stand tall, dumbbells at your sides', dur: 0.6, effort: 0.2 },
            { label: 'Take a long step back', dur: 0.8, to: { s: 1 }, effort: 0.35 },
            { label: 'Lower until the back knee nearly touches', dur: 1.5, to: { d: 1 }, effort: 0.55 },
            { label: 'Drive through the front heel', dur: 0.9, to: { d: 0 }, effort: 1 },
            { label: 'Step back to standing', dur: 0.8, to: { s: 0 }, effort: 0.5 },
        ], ({ s, d }) => lunge({
            d, zF: 0, zB: mix(0, -0.72, s), hB: mix(0, mix(38, 72, d), Math.min(1, s * 1.4)), liftB: Math.sin(Math.PI * s) * 0.1,
            lean: mix(3, mix(6, 14, d), s), y0: mix(BODY.hip - 0.015, 0.83, s), cz: mix(0.06, mix(-0.12, -0.18, d), s),
        })),
    }),
    'dumbbell-walking-lunge': () => {
        // Two lunges per loop (right leg forward, then left); the camera follows, the floor lines show the travel.
        const step = 0.78;
        const A = { zR: step, zL: 0, hR: 0, hL: 68, yR: 0, yL: 0, y: 0.47, cz: 0.47, lean: 8 };
        const steps = [
            { label: 'Push through the front heel', dur: 1.0, to: { y: 0.84, zL: 0.24, yL: 0.05, hL: 34, cz: 0.68, lean: 4 }, effort: 1 },
            { label: 'Bring the back foot through', dur: 0.45, to: { zL: step, yL: 0.12, hL: 0, cz: step, y: 0.9 }, effort: 0.4 },
            { label: 'Long stride forward', dur: 0.45, to: { zL: 2 * step, yL: 0, hR: 30, cz: 1.15, y: 0.84 }, effort: 0.4 },
            { label: 'Lower – back knee nearly touches · 1.5 s', dur: 1.5, to: { y: 0.47, hR: 68, cz: 2 * step - 0.31, lean: 8 }, effort: 0.55 },
            { label: 'Push through the front heel', dur: 1.0, to: { y: 0.84, zR: step + 0.24, yR: 0.05, hR: 34, cz: 2 * step - 0.1, lean: 4 }, effort: 1 },
            { label: 'Bring the back foot through', dur: 0.45, to: { zR: 2 * step, yR: 0.12, hR: 0, cz: 2 * step, y: 0.9 }, effort: 0.4 },
            { label: 'Long stride forward', dur: 0.45, to: { zR: 3 * step, yR: 0, hL: 30, cz: 2 * step + 0.37, y: 0.84 }, effort: 0.4 },
            { label: 'Lower – back knee nearly touches · 1.5 s', dur: 1.5, to: { y: 0.47, hL: 68, cz: 3 * step - 0.31, lean: 8 }, effort: 0.55 },
        ];
        const total = steps.reduce((s, x) => s + x.dur, 0);
        return {
            cam: cam(-74, 8, [0, 0.85, step * 0.9], [2.0, 1.95]),
            props: () => [...dumbbells(), floorLines({ from: -3, to: 6, every: step / 2 })],
            timeline: phases(A, steps, (k, t) => ({
                root: { p: [0, k.y, 0], r: [k.lean, 0, 0] },
                neck: [-k.lean * 0.6, 0, 0],
                legL: { plant: { at: [0.1, k.yL, k.zL], yaw: 3, heel: k.hL } },
                legR: { plant: { at: [-0.1, k.yR, k.zR], yaw: 3, heel: k.hR } },
                arms: hangArms,
                balance: { z: k.cz },
                // The loop ends two steps further on; the camera glides along so the jump back is invisible.
                view: [0, 0, 2 * step * (t / total)],
            })),
        };
    },
    'dumbbell-step-up': () => {
        const H = 0.42, Z = 0.42;
        /** A foot travelling from the floor (p 0) onto the box (p 1): up first, then forward. */
        const path = (p, x, heel = 0) => {
            const up = Math.min(1, p / 0.55), fwd = Math.max(0, (p - 0.3) / 0.7);
            return { at: [x, H * (up * up * (3 - 2 * up)) + 0.06 * Math.sin(Math.PI * p), Z * (fwd * fwd * (3 - 2 * fwd))], yaw: 4, heel };
        };
        return {
            cam: cam(-70, 6, [0, 1.05, 0.25], [1.6, 2.35]),
            props: () => [...dumbbells(), step({ at: [0, 0, Z + 0.05], w: 0.6, d: 0.45, h: H })],
            timeline: phases({ pL: 0, pR: 0, heel: 0, cz: 0.06, y: BODY.hip - 0.015, lean: 3 }, [
                { label: 'Stand facing the box', dur: 0.5, effort: 0.2 },
                { label: 'Place your whole left foot on the box', dur: 0.8, to: { pL: 1, y: 0.86, lean: 8, cz: 0.1 }, effort: 0.35 },
                { label: 'Drive through the top heel – don\u2019t push off', dur: 1.1, to: { cz: Z + 0.06, y: H + BODY.hip - 0.03, lean: 4, heel: 30, pR: 0.42 }, effort: 1 },
                { label: 'Bring the other foot up', dur: 0.5, to: { pR: 1, heel: 0 }, effort: 0.5 },
                { label: 'Lower slowly on the top leg', dur: 1.6, to: { pR: 0, cz: 0.12, y: 0.9, lean: 9 }, effort: 0.6 },
                { label: 'Step down', dur: 0.6, to: { pL: 0, y: BODY.hip - 0.015, lean: 3, cz: 0.06 }, effort: 0.3 },
            ], (k) => ({
                root: { p: [0, k.y, 0], r: [k.lean, 0, 0] },
                neck: [-k.lean * 0.6, 0, 0],
                legL: { plant: path(k.pL, 0.1) },
                legR: { plant: path(k.pR, -0.1, k.heel) },
                arms: hangArms,
                balance: { z: k.cz },
            })),
        };
    },
    'leg-extension': () => ({
        cam: cam(-78, 6, [0, 0.72, 0.15], [1.5, 1.55]),
        props: () => [seatProps(), shinRoller(1, 0.36)],
        timeline: phases({ k: 90 }, [
            { label: 'Knees in line with the machine pivot', dur: 0.6, effort: 0.3 },
            { label: 'Straighten your legs', dur: 1.0, to: { k: 4 }, effort: 1 },
            { label: 'Squeeze the quads for a second', dur: 0.8, effort: 1 },
            { label: 'Lower slowly · 3 s', dur: 3, to: { k: 90 }, effort: 0.5 },
        ], ({ k }) => seated({ knee: k, ankle: mix(-5, 8, (90 - k) / 86) })),
    }),
    'seated-leg-curl': () => ({
        cam: cam(-78, 8, [0, 0.72, 0.2], [1.6, 1.55]),
        props: () => [seatProps({ back: -16 }), shinRoller(-1, 0.38), fixed(rbox([0.42, 0.07, 0.16], [0, 0.71, 0.36], 0.03, M.pad))],
        timeline: phases({ k: 4 }, [
            { label: 'Thigh pad snug, legs straight', dur: 0.6, effort: 0.3 },
            { label: 'Curl your heels under the seat', dur: 1.0, to: { k: 100 }, effort: 1 },
            { label: 'Squeeze', dur: 0.5, effort: 0.95 },
            { label: 'Return slowly · 3 s', dur: 3, to: { k: 4 }, effort: 0.5 },
        ], ({ k }) => ({ ...seated({ knee: k, hip: 88, recline: -16 }), root: { p: [0, 0.6, -0.02], r: [-16, 0, 0] } })),
    }),
    'lying-leg-curl': () => ({
        cam: cam(-80, 14, [0, 0.66, -0.1], [1.9, 1.25]),
        props: () => [
            fixed(
                rbox([0.4, 0.08, 0.75], [0, 0.58, -0.5], 0.03, M.pad, [-4, 0, 0]), rbox([0.4, 0.08, 0.5], [0, 0.66, 0.1], 0.03, M.pad, [14, 0, 0]),
                box([0.08, 0.55, 0.08], [0, 0.28, -0.6], M.steel), box([0.08, 0.55, 0.08], [0, 0.28, 0.15], M.steel), box([0.6, 0.05, 1.5], [0, 0.025, -0.15], M.steel),
                rod([0.26, 0.45, -0.86], [0.26, 0.62, -0.86], 0.016, M.rubber), rod([-0.26, 0.45, -0.86], [-0.26, 0.62, -0.86], 0.016, M.rubber),
            ),
            follow('shinR', cyl(0.05, 0.34, [0.088, -0.38, -0.08], M.pad, 'x'), rod([-0.17, 0, 0], [-0.17, -0.38, -0.08], 0.022, M.steel), cyl(0.04, 0.05, [-0.17, 0, 0], M.steel, 'x')),
        ],
        timeline: phases({ k: 4 }, [
            { label: 'Hips pressed into the pad', dur: 0.6, effort: 0.3 },
            { label: 'Curl your heels to your glutes', dur: 1.0, to: { k: 118 }, effort: 1 },
            { label: 'Squeeze', dur: 0.4, effort: 0.95 },
            { label: 'Lower slowly · 3 s', dur: 3, to: { k: 4 }, effort: 0.5 },
        ], ({ k }) => ({
            root: { p: [0, 0.79, 0.1], r: [98, 180, 0] },
            spine: [6, 0, 0], chest: [4, 0, 0], neck: [-34, 0, 0],
            legs: { hip: [-6, 4, 0], knee: k, ankle: 12 },
            arms: { ik: { to: [0.26, 0.6, -0.86], pole: [0.3, 1, 0.3], grip: [0, 1, 0] } },
        })),
    }),
    'standing-calf-raise': () => ({
        cam: cam(-132, 8, [0, 0.9, 0.0], [1.2, 2.05]),
        props: () => [
            fixed(rbox([0.6, 0.08, 0.32], [0, 0.04, 0.24], 0.01, M.rubber), box([0.12, 2.0, 0.12], [0, 1.0, -0.4], M.steel), box([0.7, 0.05, 0.9], [0, 0.025, -0.05], M.steel)),
            follow('chest', rbox([0.13, 0.08, 0.22], [0.115, 0.31, -0.02], 0.035, M.pad), rbox([0.13, 0.08, 0.22], [-0.115, 0.31, -0.02], 0.035, M.pad), box([0.5, 0.06, 0.08], [0, 0.36, -0.2], M.steel), rod([0, 0.36, -0.2], [0, 0.36, -0.42], 0.04, M.steel)),
        ],
        timeline: phases({ h: -16 }, [
            { label: 'Heels drop into a deep stretch', dur: 0.8, effort: 0.45 },
            { label: 'Rise as high as you can', dur: 0.9, to: { h: 30 }, effort: 1 },
            { label: 'Pause at the top', dur: 0.8, effort: 1 },
            { label: 'Lower slowly · 2–3 s', dur: 2.5, to: { h: -16 }, effort: 0.5 },
        ], ({ h }) => ({
            ...calfStand(h),
            arms: { ik: { to: [0.26, 0.31, 0.08], frame: 'chest', pole: [0.3, -1, -0.3], grip: [0, 0, 1], palm: [-1, 0, 0] } },
        })),
    }),
    'seated-calf-raise': () => ({
        cam: cam(-76, 8, [0, 0.55, 0.15], [1.4, 1.35]),
        props: () => [
            fixed(rbox([0.44, 0.08, 0.42], [0, 0.46, -0.08], 0.03, M.pad), rbox([0.5, 0.05, 0.22], [0, 0.1, 0.5], 0.01, M.rubber), box([0.08, 0.42, 0.08], [0, 0.21, -0.08], M.steel), box([0.6, 0.05, 1.1], [0, 0.025, 0.15], M.steel), box([0.08, 0.9, 0.08], [0, 0.45, 0.72], M.steel)),
            follow('thighL', rbox([0.4, 0.07, 0.14], [-BODY.hipW, -0.37, 0.1], 0.03, M.pad), rod([-BODY.hipW, -0.37, 0.14], [-BODY.hipW, -0.37, 0.45], 0.03, M.steel)),
        ],
        timeline: phases({ h: -14 }, [
            { label: 'Balls of the feet on the plate, pad on your knees', dur: 0.6, effort: 0.45 },
            { label: 'Push up onto your toes', dur: 0.8, to: { h: 30 }, effort: 1 },
            { label: 'Hold the squeeze', dur: 0.7, effort: 1 },
            { label: 'Lower into a full stretch · 2 s', dur: 2, to: { h: -14 }, effort: 0.5 },
        ], ({ h }) => ({
            root: { p: [0, 0.6, -0.08], r: [-4, 0, 0] },
            spine: [6, 0, 0], neck: [6, 0, 0],
            legs: { plant: { at: [0.11, 0.125, 0.38], yaw: 4, heel: h } },
            arms: { ik: { to: [0.18, 0.66, 0.32], pole: [0.4, -1, 0] } },
        })),
    }),
    'single-leg-dumbbell-calf-raise': () => ({
        cam: cam(-135, 8, [0, 0.95, 0.0], [1.3, 2.05]),
        props: () => [dumbbell('R'), fixed(rbox([0.4, 0.12, 0.3], [-0.05, 0.06, 0.24], 0.01, M.wood), box([0.08, 2.0, 0.08], [0.45, 1.0, 0.25], M.steel))],
        timeline: phases({ h: -16 }, [
            { label: 'Ball of one foot on the step, hold on for balance', dur: 0.8, effort: 0.45 },
            { label: 'Rise as high as you can', dur: 1.0, to: { h: 28 }, effort: 1 },
            { label: 'Pause at the top', dur: 0.7, effort: 1 },
            { label: 'Lower into the stretch · 2–3 s', dur: 2.5, to: { h: -16 }, effort: 0.5 },
        ], ({ h }) => ({
            ...calfStand(h, { y: 0.12, one: true, x: -0.1 }),
            armR: { ...hangArms, sh: [3, 7, 0] },
            armL: { ik: { to: [0.43, 1.12, 0.22], pole: [0.3, -1, -0.4], grip: [0, 1, 0] } },
        })),
    }),
    'hip-abduction-machine': () => ({
        cam: cam(-18, 22, [0, 0.62, 0.15], [1.4, 1.45]),
        props: () => [seatProps({ back: -14 }), follow('thighL', rbox([0.06, 0.18, 0.18], [0.085, -0.34, 0.0], 0.025, M.pad)), follow('thighR', rbox([0.06, 0.18, 0.18], [-0.085, -0.34, 0.0], 0.025, M.pad))],
        timeline: phases({ a: 4 }, [
            { label: 'Sit tall, pads on the outside of the knees', dur: 0.6, effort: 0.3 },
            { label: 'Push your knees out', dur: 1.0, to: { a: 36 }, effort: 1 },
            { label: 'Hold for a second', dur: 0.8, effort: 1 },
            { label: 'Return slowly · 2–3 s', dur: 2.5, to: { a: 4 }, effort: 0.5 },
        ], ({ a }) => seated({ hip: 86, knee: 88, abd: a, recline: -14 })),
    }),
    'hip-adduction-machine': () => ({
        cam: cam(-18, 22, [0, 0.62, 0.15], [1.4, 1.45]),
        props: () => [seatProps({ back: -14 }), follow('thighL', rbox([0.06, 0.18, 0.18], [-0.085, -0.34, 0.0], 0.025, M.pad)), follow('thighR', rbox([0.06, 0.18, 0.18], [0.085, -0.34, 0.0], 0.025, M.pad))],
        timeline: phases({ a: 38 }, [
            { label: 'Sit tall, pads on the inside of the knees', dur: 0.6, effort: 0.35 },
            { label: 'Squeeze your knees together', dur: 1.0, to: { a: 5 }, effort: 1 },
            { label: 'Hold for a second', dur: 0.8, effort: 1 },
            { label: 'Open slowly · 2–3 s', dur: 2.5, to: { a: 38 }, effort: 0.5 },
        ], ({ a }) => seated({ hip: 86, knee: 88, abd: a, recline: -14 })),
    }),
};
