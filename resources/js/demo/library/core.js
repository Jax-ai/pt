/*
 * Core: planks, dead bugs, crunches, anti-rotation and loaded carries.
 */
import { Vector3 } from 'three';
import { bump, cycle, phases } from '../timeline.js';
import { M, cableColumn, cyl, dumbbells, floorLines, group, handsMid, mat, moving, pullupBar, rope, ropeEnd } from '../props.js';
import { BODY, cam, feet, mix, solve } from './common.js';
import { swingArms, walk } from './gait.js';
import { plankOnToes } from './push.js';

const lerp3 = (a, b, t) => a.map((x, i) => mix(x, b[i], t));

/** Find x in [lo, hi] where f(x) = target (f monotonic). */
function solveFor(f, target, lo, hi) {
    const up = f(hi) > f(lo);
    for (let i = 0; i < 40; i++) {
        const m = (lo + hi) / 2;
        if ((f(m) < target) === up) lo = m; else hi = m;
    }
    return (lo + hi) / 2;
}

/* ── Planks ───────────────────────────────────────────────────────────── */

/** Forearm plank at body angle a: upper arms vertical, forearms flat on the floor. */
const forearmPlank = (a, breath = 0) => ({
    ...plankOnToes(a),
    spine: [0, 0, 0], chest: [-breath, 0, 0], neck: [4, 0, 0],
    arms: { sh: [90 - a, 4, 0], el: 90, sup: 0, clav: [0, 4] },
});
const PLANK_A = solveFor((a) => solve(forearmPlank(a)).frames.foreArmL.p.y, 0.05, 0, 20);

/** High plank on the hands (the push-up top), hands under the shoulders. */
const HIGH = plankOnToes(16);
const HIGH_HANDS_Z = solve(HIGH).points.shoulderL.z + 0.02;
const HIGH_ROOT = solve(HIGH).frames.pelvis;

/* ── Lying ────────────────────────────────────────────────────────────── */

/** On the back, head toward -z. */
const SUPINE = { root: { p: [0, 0.105, 0], r: [-90, 0, 0] }, spine: [0, 0, 0], chest: [0, 0, 0], neck: [10, 0, 0] };

/* ── Hanging ──────────────────────────────────────────────────────────── */

const BAR_Y = 2.25;

export default {
    'plank': () => ({
        cam: cam(-70, 12, [0, 0.3, 0.86], [2.2, 1.1]),
        props: () => [mat({ at: [0, 0, 0.75], d: 1.9 })],
        timeline: cycle({
            period: 3.2,
            segments: [
                { label: 'Forearms under the shoulders, toes down', dur: 3.2, effort: 0.7 },
                { label: 'Squeeze the glutes, brace the abs', dur: 3.2, effort: 0.85 },
                { label: 'One straight line – breathe normally', dur: 3.2, effort: 0.85 },
            ],
            build: (u) => forearmPlank(PLANK_A, 1.2 * Math.sin(2 * Math.PI * u)),
        }),
    }),
    'mountain-climber': () => ({
        cam: cam(-66, 10, [0, 0.38, 0.72], [2.1, 1.25]),
        props: () => [],
        timeline: cycle({
            period: 1.0,
            segments: [
                { label: 'High plank – hands under the shoulders', dur: 2.0, speed: 0.6, effort: 0.6 },
                { label: 'Drive one knee to the chest, then the other', dur: 3.0, effort: 0.9 },
                { label: 'Hips level – steady rhythm, no bouncing', dur: 3.0, effort: 0.9 },
            ],
            build: (u) => {
                const kneeIn = (k) => ({ hip: [mix(0, 88, k), 3, 0], knee: mix(0, 118, k), ankle: mix(-22, 10, k), toe: mix(52, 0, k) });
                return {
                    root: { p: HIGH_ROOT.p.toArray(), r: [74, 0, 0] },
                    spine: [0, 0, 0], chest: [0, 0, 0], neck: [6, 0, 0],
                    legL: kneeIn(bump(u, 0.25, 0.28)), legR: kneeIn(bump(u, 0.75, 0.28)),
                    arms: { ik: { to: [0.25, 0, HIGH_HANDS_Z], palm: [0, -1, 0], fingers: [0.12, 0, 1], pole: [0.55, 0.15, -1] }, clav: [0, 6] },
                };
            },
        }),
    }),
    'dead-bug': () => ({
        cam: cam(-58, 26, [0, 0.35, 0.05], [1.9, 1.3]),
        props: () => [mat({ at: [0, 0, 0.05], d: 1.9 })],
        timeline: phases({ l: 0, r: 0 }, [
            { label: 'Arms up, knees over the hips at 90°', dur: 0.8, effort: 0.5 },
            { label: 'Lower back pressed into the floor', dur: 0.6, effort: 0.6 },
            { label: 'Reach the right arm back and left leg out · slowly', dur: 1.6, to: { r: 1 }, effort: 0.9 },
            { label: 'Return', dur: 1.0, to: { r: 0 }, effort: 0.6 },
            { label: 'Now the left arm and right leg', dur: 1.6, to: { l: 1 }, effort: 0.9 },
            { label: 'Return', dur: 1.0, to: { l: 0 }, effort: 0.6 },
        ], ({ l, r }) => {
            const arm = (k) => ({ sh: [mix(90, 172, k), 6, 0], el: 4, sup: 0, clav: [0, 0] });
            const leg = (k) => ({ hip: [mix(90, 18, k), 4, 0], knee: mix(90, 4, k), ankle: mix(0, -10, k) });
            return { ...SUPINE, armL: arm(l), armR: arm(r), legL: leg(r), legR: leg(l) };
        }),
    }),
    'reverse-crunch': () => ({
        cam: cam(-74, 14, [0, 0.35, 0.2], [1.9, 1.25]),
        props: () => [mat({ at: [0, 0, 0.05], d: 1.9 })],
        timeline: phases({ c: 0 }, [
            { label: 'On your back, knees bent at 90°', dur: 0.7, effort: 0.4 },
            { label: 'Curl the hips off the floor toward your ribs', dur: 1.0, to: { c: 1 }, effort: 1 },
            { label: 'Squeeze the lower abs', dur: 0.4, effort: 1 },
            { label: 'Lower slowly, one vertebra at a time', dur: 2.0, to: { c: 0 }, effort: 0.55 },
        ], ({ c }) => ({
            root: { r: [-90 - 38 * c, 0, 0] }, spine: [24 * c, 0, 0], chest: [14 * c, 0, 0], neck: [10, 0, 0],
            legs: { hip: [mix(88, 112, c), 4, 0], knee: mix(92, 105, c), ankle: -10 },
            arms: { sh: [-2, 10, 0], el: 0, sup: -80 },
            anchor: { of: ['chest', [0, 0.14, -0.11]], to: [0, 0.012, -0.38] },
        })),
    }),
    'cable-crunch': () => {
        const pulley = [0, 2.05, 0.62];
        return {
            cam: cam(-80, 8, [0, 0.95, 0.25], [1.7, 2.2]),
            props: () => [mat({ at: [0, 0, -0.1], d: 1.0 }), cableColumn({ pulley, end: (rig) => ropeEnd(rig, 0.16, pulley), attachment: rope({ toward: pulley, lift: 0.16 }) })],
            timeline: phases({ c: 0 }, [
                { label: 'Kneel, rope beside your ears', dur: 0.7, effort: 0.4 },
                { label: 'Curl your ribs down toward your pelvis', dur: 1.0, to: { c: 1 }, effort: 1 },
                { label: 'Round the spine – hips stay still', dur: 0.4, effort: 1 },
                { label: 'Return slowly to a stretch', dur: 2.0, to: { c: 0 }, effort: 0.55 },
            ], ({ c }) => ({
                root: { p: [0, 0.5, 0], r: [mix(14, 22, c), 0, 0] }, spine: [mix(-4, 30, c), 0, 0], chest: [mix(-4, 30, c), 0, 0], neck: [mix(-6, 16, c), 0, 0],
                legs: { hip: [mix(14, 22, c) - 14, 4, 0], knee: 92, ankle: -45 },
                arms: { ik: { to: [0.075, 0.37, 0.1], frame: 'chest', pole: [0.4, -0.3, 1], grip: [0, 1, 0], palm: [-1, 0, 0] }, clav: [6, 4] },
            })),
        };
    },
    'pallof-press': () => {
        const pulley = [0.95, 1.15, 0.12];
        const handle = cyl(0.018, 0.13, [0, 0, 0], M.rubber, 'x');
        return {
            cam: cam(-28, 10, [0.2, 1.0, 0.15], [2.1, 2.05]),
            props: () => [cableColumn({ pulley, end: (rig) => handsMid(rig, 0), attachment: moving((obj, st, rig) => obj.position.copy(handsMid(rig, 0)), handle) })],
            timeline: phases({ p: 0 }, [
                { label: 'Side-on to the stack, handle at your chest', dur: 0.7, effort: 0.6 },
                { label: 'Press straight out', dur: 1.0, to: { p: 1 }, effort: 0.9 },
                { label: 'Hold 2 s – don’t let it turn you', dur: 2.0, effort: 1 },
                { label: 'Bring it back to your chest', dur: 1.0, to: { p: 0 }, effort: 0.7 },
            ], ({ p }) => ({
                root: { p: [0, BODY.hip - 0.04, 0] }, legs: feet(0.16, 10), spine: [0, 0, 0], chest: [0, 0, 0], neck: [0, 0, 0],
                arms: { ik: { to: lerp3([0.025, 1.17, 0.13], [0.02, 1.2, 0.54], p), pole: [0.6, -1, -0.2], grip: [1, 0, 0], palm: [-1, 0, 0] }, clav: [0, mix(-4, 8, p)] },
            })),
        };
    },
    'bird-dog': () => ({
        cam: cam(-52, 16, [0, 0.55, 0.2], [2.0, 1.4]),
        props: () => [mat({ at: [0, 0, 0.1], d: 1.9 })],
        timeline: phases({ l: 0, r: 0 }, [
            { label: 'Hands under the shoulders, knees under the hips', dur: 0.8, effort: 0.4 },
            { label: 'Reach the right arm and left leg out', dur: 1.2, to: { r: 1 }, effort: 0.85 },
            { label: 'Hold 2 s – hips level, back flat', dur: 2.0, effort: 0.9 },
            { label: 'Return slowly', dur: 1.0, to: { r: 0 }, effort: 0.5 },
            { label: 'Switch: left arm and right leg', dur: 1.2, to: { l: 1 }, effort: 0.85 },
            { label: 'Hold 2 s – hips level, back flat', dur: 2.0, effort: 0.9 },
            { label: 'Return slowly', dur: 1.0, to: { l: 0 }, effort: 0.5 },
        ], ({ l, r }) => {
            const hand = (s) => ({ ik: { to: [s * 0.17, 0, 0.5], palm: [0, -1, 0], fingers: [0, 0, 1], pole: [s * 0.2, 0, -1] } });
            const reach = (k) => ({ sh: [mix(84, 174, k), 6, 0], el: mix(0, 4, k), sup: 0 });
            const kneel = (k) => ({ hip: [mix(84, -6, k), 3, 0], knee: mix(90, 2, k), ankle: mix(-30, -10, k) });
            return {
                root: { p: [0, 0.485, 0], r: [84, 0, 0] }, spine: [0, 0, 0], chest: [0, 0, 0], neck: [6, 0, 0],
                armL: l > 0.001 ? reach(l) : hand(1), armR: r > 0.001 ? reach(r) : hand(-1),
                legL: kneel(r), legR: kneel(l),
            };
        }),
    }),
    'hanging-knee-raise': () => ({
        cam: cam(-52, 4, [0, 1.42, 0.1], [1.5, 2.3]),
        props: () => [pullupBar({ y: BAR_Y, w: 1.6 })],
        timeline: phases({ k: 0 }, [
            { label: 'Hang, shoulders engaged', dur: 0.8, effort: 0.4 },
            { label: 'Curl the knees up toward your chest', dur: 1.1, to: { k: 1 }, effort: 1 },
            { label: 'Roll the pelvis up at the top', dur: 0.4, effort: 1 },
            { label: 'Lower slowly – no swinging', dur: 2.0, to: { k: 0 }, effort: 0.55 },
        ], ({ k }) => ({
            root: { p: [0, mix(1.13, 1.2, k), mix(-0.02, -0.06, k)], r: [mix(-2, -24, k), 0, 0] },
            spine: [mix(0, 14, k), 0, 0], chest: [mix(0, 8, k), 0, 0], neck: [-4, 0, 0],
            legs: { hip: [mix(6, 118, k), 3, 0], knee: mix(14, 118, k), ankle: -15 },
            arms: { ik: { to: [0.3, BAR_Y, 0], pole: [0.8, -0.5, 0.2], grip: [1, 0, 0], palm: [0, 0, 1] }, clav: [mix(14, 10, k), 0] },
        })),
    }),
    'farmer-carry': () => carry('both'),
    'suitcase-carry': () => carry('R'),
};

/** Loaded carry: walking over the floor (the camera follows), dumbbells in both hands or one. */
function carry(hands) {
    const step = 0.52;
    const segments = hands === 'both'
        ? [
            { label: 'Stand tall, shoulders down and back', dur: 2.4, effort: 0.8 },
            { label: 'Short, quick steps', dur: 2.4, effort: 0.85 },
            { label: 'Stomach braced, weights at your sides', dur: 2.4, effort: 0.85 },
        ]
        : [
            { label: 'Shoulders level – don’t lean', dur: 2.4, effort: 0.8 },
            { label: 'Short, steady steps', dur: 2.4, effort: 0.85 },
            { label: 'Stomach braced against the side pull', dur: 2.4, effort: 0.85 },
        ];
    return {
        cam: cam(-35, 8, [0, 0.95, 0.1], [1.7, 2.05]),
        props: () => [...dumbbells({ r: 0.07 }), floorLines({ from: -3, to: 16, every: step / 2 })],
        timeline: cycle({
            period: 1.0, segments,
            build: (u, t, seg, ph) => {
                const travel = ph * 2 * step;
                const w = walk(u, { step, travel, lift: 0.06, lean: 1 });
                const hold = { sh: [3 * w.swing, 9, 0], el: 4, sup: 0, clav: [-2, 0] };
                const holdR = { sh: [-3 * w.swing, 9, 0], el: 4, sup: 0, clav: [-2, 0] };
                return {
                    ...w,
                    armL: hands === 'both' ? hold : { ...swingArms(w.swing, { amp: 12 }).armL, sh: [12 * w.swing, 18, 0] },
                    armR: holdR,
                    props: hands === 'both' ? {} : { dbL: false },
                    view: [0, 0, travel],
                };
            },
        }),
    };
}
