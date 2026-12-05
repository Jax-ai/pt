/*
 * Hip hinges and glute work: deadlifts, swings, pull-throughs, back extensions, hip thrusts and bridges.
 */
import { phases } from '../timeline.js';
import {
    M, ankleCuff, barbell, box, cableColumn, cyl, dumbbells, fixed, follow, kettlebell, mat, rbox, rod, rope, ropeEnd, trapBar,
} from '../props.js';
import { BODY, cam, feet, mix, solve } from './common.js';
import { Vector3 } from 'three';
import { dynRod, moving } from '../props.js';

/** Machine lever from a fixed pivot to a point on the pelvis pad (x side). */
function lever(pivot) {
    const arm = dynRod(0.026, M.steel);
    return moving((obj, st, rig) => arm.set(pivot, new Vector3(pivot[0], 0.01, 0.17).applyQuaternion(rig.frames.pelvis.q).add(rig.frames.pelvis.p)), arm);
}

const RAD = Math.PI / 180;

/**
 * Standing hinge. h 0 → 1 tips the torso from `from`° to `to`° while the pelvis drops from standing to y; arms hang
 * straight down (or at world angle `arm`° forward of vertical). The hands stay over mid-foot.
 */
function hinge({ h, arm = 0 }, o = {}) {
    const pitch = mix(o.from ?? 2, o.to ?? 75, h);
    const torso = pitch + (o.chest ?? -4);
    return {
        root: { p: [0, mix(BODY.hip - 0.02, o.y ?? 0.86, h), 0], r: [pitch, 0, 0] },
        spine: [0, 0, 0], chest: [o.chest ?? -4, 0, 0], neck: [-pitch * (o.gaze ?? 0.35), 0, 0],
        legs: feet(o.stance ?? 0.11, o.toe ?? 6),
        arms: { sh: [torso + arm, o.abd ?? 4, 0], el: o.el ?? 3, sup: o.sup ?? -90, clav: [o.shrug ?? 0, mix(0, 6, h)] },
        balance: o.balance === 'com' ? { z: o.cz ?? 0.05 } : { of: ['handL', [0, -BODY.grip, 0]], z: o.cz ?? 0.06 },
    };
}

/* ── Hip thrusts and bridges (lying face up, head toward -z) ─────────── */

/** Upper back on a bench edge (or the floor) as the pivot; p tips the pelvis from `from`° to `to`°. */
function bridge(p, o = {}) {
    const pitch = mix(o.from ?? -42, o.to ?? -90, p);
    const pose = {
        root: { r: [pitch, 0, 0] },
        spine: [0, 0, 0], chest: [o.chestFlex ?? 0, 0, 0], neck: [mix(o.neck?.[0] ?? 25, o.neck?.[1] ?? 45, p), 0, 0],
        anchor: { of: ['chest', o.contact ?? [0, 0.12, -0.11]], to: o.at ?? [0, 0.44, -0.22] },
        legs: { plant: { at: [0.15, 0, o.footZ ?? 0.56], yaw: 8, pole: [0.15, 1, 0.3] } },
    };
    if (o.legR) pose.legR = o.legR(p);
    pose.arms = o.arms ?? { ik: { to: [0.36, 0.01, 0.18], frame: 'pelvis', pole: [0.5, 0.3, 1], grip: [1, 0, 0], palm: [0, 0, -1] } };
    return pose;
}

/** Feet go where the shins are vertical at the top of the thrust. */
function footZFor(o) {
    const hip = solve(bridge(1, { ...o, footZ: 0.5 })).frames.pelvis.p;
    return hip.z + BODY.thigh - 0.03;
}

const thrustSteps = (label) => [
    { label: 'Upper back on the bench, chin tucked', dur: 0.7, effort: 0.3 },
    { label, dur: 1.0, to: { p: 1 }, effort: 1 },
    { label: 'Squeeze the glutes for a second', dur: 1.0, effort: 1 },
    { label: 'Lower under control · 2 s', dur: 2.0, to: { p: 0 }, effort: 0.5 },
];

/** Floor bridge: hips from the floor (p 0) to a straight line knees → shoulders (p 1). */
const FLOOR = { from: -90, to: -114, contact: [0, 0.2, -0.1], at: [0, 0.01, -0.42], neck: [12, 22] };
const floorHands = { ik: { to: [0.24, 0, 0.0], palm: [0, -1, 0], fingers: [0.1, 0, 1], pole: [0.6, 0.5, 0] } };

/* ── Back extension (45°) ─────────────────────────────────────────────── */

const BX_HIP = [0, 0.95, 0];
const BX_LEG = [0, -Math.sin(45 * RAD), -Math.cos(45 * RAD)];
const BX_ANKLE = BX_HIP.map((v, i) => v + 0.84 * BX_LEG[i]);
const BX_AT = BX_ANKLE.map((v, i) => v + 0.075 * BX_LEG[i] * 0 - 0.075 * [0, 0.7071, 0.7071][i]);

export default {
    'romanian-deadlift': () => ({
        cam: cam(-44, 8, [0, 0.85, 0.05], [1.9, 1.95]),
        props: () => [barbell({ plates: 1, follow: true })],
        timeline: phases({ h: 0 }, [
            { label: 'Bar at the hips, soft knees, brace', dur: 0.8, effort: 0.3 },
            { label: 'Push your hips back · 3 s', dur: 3, to: { h: 1 }, effort: 0.55 },
            { label: 'Strong hamstring stretch, flat back', dur: 0.4, effort: 0.6 },
            { label: 'Drive the hips forward, squeeze the glutes', dur: 1.2, to: { h: 0 }, effort: 1 },
        ], (k) => hinge(k, { to: 80, y: 0.835, abd: 5 })),
    }),
    'dumbbell-romanian-deadlift': () => ({
        cam: cam(-70, 6, [0, 0.85, 0.05], [1.7, 1.95]),
        props: () => dumbbells(),
        timeline: phases({ h: 0 }, [
            { label: 'Dumbbells in front of your thighs, soft knees', dur: 0.8, effort: 0.3 },
            { label: 'Push your hips back · 3 s', dur: 3, to: { h: 1 }, effort: 0.55 },
            { label: 'Dumbbells close, flat back', dur: 0.4, effort: 0.6 },
            { label: 'Drive the hips forward to stand', dur: 1.2, to: { h: 0 }, effort: 1 },
        ], (k) => hinge(k, { to: 78, y: 0.835, abd: -1, sup: -90 })),
    }),
    'trap-bar-deadlift': () => ({
        cam: cam(-42, 8, [0, 0.82, 0.05], [1.9, 1.95]),
        props: () => [trapBar()],
        timeline: phases({ h: 1 }, [
            { label: 'Chest up, back flat, arms straight – brace', dur: 0.9, effort: 0.45 },
            { label: 'Push the floor away', dur: 1.3, to: { h: 0 }, effort: 1 },
            { label: 'Stand tall, squeeze the glutes', dur: 0.6, effort: 0.7 },
            { label: 'Hips back first, then bend the knees', dur: 1.8, to: { h: 1 }, effort: 0.5 },
            { label: 'Touch the plates down lightly', dur: 0.3, effort: 0.4 },
        ], (k) => hinge(k, { to: 44, y: 0.555, abd: 11, sup: 0, stance: 0.12, cz: 0.04, gaze: 0.5 })),
    }),
    'kettlebell-deadlift': () => ({
        cam: cam(-60, 8, [0, 0.8, 0.05], [1.7, 1.9]),
        props: () => [kettlebell('both')],
        timeline: phases({ h: 1 }, [
            { label: 'Bell between the middle of your feet, brace', dur: 0.8, effort: 0.4 },
            { label: 'Stand up by driving the hips forward', dur: 1.2, to: { h: 0 }, effort: 1 },
            { label: 'Stand tall, squeeze the glutes', dur: 0.6, effort: 0.7 },
            { label: 'Hips back first, then knees', dur: 1.8, to: { h: 1 }, effort: 0.5 },
        ], (k) => hinge(k, { to: 52, y: 0.64, abd: -13, sup: -90, stance: 0.17, toe: 14, cz: 0.04 })),
    }),
    'kettlebell-swing': () => ({
        cam: cam(-72, 6, [0, 0.9, 0.15], [1.9, 2.0]),
        props: () => [kettlebell('both')],
        timeline: phases({ h: 1, arm: -32 }, [
            { label: 'Snap the hips forward', dur: 0.42, to: { h: 0, arm: 40 }, effort: 1, ease: 'in' },
            { label: 'Bell floats to chest height', dur: 0.3, to: { arm: 88 }, effort: 0.6, ease: 'out' },
            { label: 'Let it fall – arms are ropes', dur: 0.36, to: { arm: 10 }, effort: 0.45, ease: 'in' },
            { label: 'Hinge as the forearms meet the thighs', dur: 0.32, to: { h: 1, arm: -32 }, effort: 0.6, ease: 'out' },
        ], (k) => hinge(k, { from: 0, to: 52, y: 0.8, abd: -12, sup: -90, stance: 0.2, toe: 12, balance: 'com', cz: 0.03, chest: -2 })),
    }),
    'cable-pull-through': () => {
        const pulley = [0, 0.12, -1.05];
        return {
            cam: cam(-78, 8, [0, 0.82, -0.3], [2.2, 2.0]),
            props: () => [cableColumn({ pulley, end: (rig) => ropeEnd(rig, 0.14, pulley), attachment: rope() })],
            timeline: phases({ h: 0, arm: 12 }, [
                { label: 'Rope between your legs, stand tall', dur: 0.7, effort: 0.35 },
                { label: 'Hinge back – let the rope pull your hands through', dur: 2.0, to: { h: 1, arm: -22 }, effort: 0.55 },
                { label: 'Flat back, hamstrings loaded', dur: 0.35, effort: 0.6 },
                { label: 'Drive the hips forward, squeeze the glutes', dur: 1.0, to: { h: 0, arm: 12 }, effort: 1 },
            ], (k) => hinge(k, { to: 62, y: 0.82, abd: -12, sup: -90, stance: 0.2, toe: 12, balance: 'com', cz: 0.1 })),
        };
    },
    'back-extension-45': () => ({
        cam: cam(-88, 6, [0, 0.72, -0.1], [2.0, 1.75]),
        props: () => [fixed(
            rbox([0.42, 0.08, 0.34], [0, 0.77, 0.0], 0.03, M.pad, [-45, 0, 0]),
            cyl(0.05, 0.36, [0, 0.43, -0.62], M.pad, 'x'),
            rbox([0.4, 0.04, 0.3], [0, 0.27, -0.69], 0.01, M.steel, [-45, 0, 0]),
            rod([0, 0.04, -0.9], [0, 0.04, 0.4], 0.035, M.steel), rod([0, 0.04, 0.25], [0, 0.68, 0.06], 0.035, M.steel),
            rod([0, 0.04, -0.75], [0, 0.3, -0.72], 0.03, M.steel), rod([-0.25, 0.03, 0.3], [0.25, 0.03, 0.3], 0.03, M.steel), rod([-0.25, 0.03, -0.85], [0.25, 0.03, -0.85], 0.03, M.steel),
        )],
        timeline: phases({ p: 0 }, [
            { label: 'Pad just below the hip crease, feet locked in', dur: 0.7, effort: 0.35 },
            { label: 'Hinge down with a flat back · 2–3 s', dur: 2.5, to: { p: 1 }, effort: 0.5 },
            { label: 'Hamstring stretch', dur: 0.3, effort: 0.55 },
            { label: 'Squeeze the glutes to lift', dur: 1.1, to: { p: 0 }, effort: 1 },
            { label: 'Stop in a straight line – don’t overarch', dur: 0.5, effort: 0.8 },
        ], ({ p }) => ({
            root: { p: BX_HIP, r: [mix(45, 128, p), 0, 0] },
            spine: [mix(0, 6, p), 0, 0], chest: [0, 0, 0], neck: [mix(-8, 10, p), 0, 0],
            legs: { plant: { at: [0.1, BX_AT[1], BX_AT[2]], pitch: -45, pole: [0, -0.7, 0.7] } },
            armL: { ik: { to: [-0.12, 0.17, 0.13], frame: 'chest', pole: [0.3, -1, 0.3] } },
            armR: { ik: { to: [0.12, 0.15, 0.15], frame: 'chest', pole: [-0.3, -1, 0.3] } },
        })),
    }),
    'barbell-hip-thrust': () => {
        const o = { };
        o.footZ = footZFor(o);
        return {
            cam: cam(-42, 14, [0, 0.42, 0.12], [2.1, 1.4]),
            props: () => [
                fixed(rbox([1.2, 0.08, 0.3], [0, 0.38, -0.38], 0.03, M.pad), box([0.07, 0.34, 0.07], [0.45, 0.17, -0.38], M.steel), box([0.07, 0.34, 0.07], [-0.45, 0.17, -0.38], M.steel)),
                barbell({ plates: 1, on: ['pelvis', [0, 0.01, 0.18]] }),
                follow('pelvis', cyl(0.045, 0.42, [0, 0.01, 0.18], M.pad, 'x')),
            ],
            timeline: phases({ p: 0 }, thrustSteps('Drive through your heels until the torso is level'), ({ p }) => bridge(p, o)),
        };
    },
    'hip-thrust-machine': () => {
        const o = { };
        o.footZ = footZFor(o);
        return {
            cam: cam(-74, 12, [0, 0.44, 0.15], [2.1, 1.4]),
            props: () => [
                fixed(rbox([0.7, 0.08, 0.3], [0, 0.38, -0.38], 0.03, M.pad), box([0.8, 0.06, 1.6], [0, 0.03, 0.2], M.steel), box([0.08, 0.36, 0.08], [0, 0.18, -0.38], M.steel),
                    box([0.08, 0.5, 0.08], [0.42, 0.25, 0.55], M.steel), box([0.08, 0.5, 0.08], [-0.42, 0.25, 0.55], M.steel)),
                follow('pelvis', rbox([0.5, 0.07, 0.2], [0, 0.01, 0.17], 0.03, M.pad), rod([0.25, 0.01, 0.17], [0.42, 0.01, 0.17], 0.025, M.steel), rod([-0.25, 0.01, 0.17], [-0.42, 0.01, 0.17], 0.025, M.steel)),
                lever([0.42, 0.42, 0.62]), lever([-0.42, 0.42, 0.62]),
            ],
            timeline: phases({ p: 0 }, thrustSteps('Drive the hips up to full extension'), ({ p }) => bridge(p, { ...o, arms: { ik: { to: [0.3, 0.02, 0.21], frame: 'pelvis', pole: [0.5, 0.3, 1], grip: [0, 0, 1] } } })),
        };
    },
    'barbell-glute-bridge': () => {
        const o = { ...FLOOR, footZ: 0.0 };
        o.footZ = footZFor(o) - 0.12;
        return {
            cam: cam(-42, 16, [0, 0.25, -0.05], [2.0, 1.15]),
            props: () => [mat({ at: [0, 0, -0.1], d: 1.9 }), barbell({ plates: 1, on: ['pelvis', [0, 0.01, 0.18]] }), follow('pelvis', cyl(0.045, 0.42, [0, 0.01, 0.18], M.pad, 'x'))],
            timeline: phases({ p: 0 }, [
                { label: 'Padded bar over the hips, knees bent', dur: 0.7, effort: 0.3 },
                { label: 'Drive through the heels', dur: 1.0, to: { p: 1 }, effort: 1 },
                { label: 'Straight line knees → shoulders, squeeze', dur: 1.0, effort: 1 },
                { label: 'Lower under control', dur: 1.8, to: { p: 0 }, effort: 0.5 },
            ], ({ p }) => bridge(p, o)),
        };
    },
    'glute-bridge': () => {
        const o = { ...FLOOR, footZ: 0, arms: floorHands };
        o.footZ = footZFor(o) - 0.12;
        return {
            cam: cam(-72, 14, [0, 0.25, -0.05], [2.0, 1.1]),
            props: () => [mat({ at: [0, 0, -0.1], d: 1.9 })],
            timeline: phases({ p: 0 }, [
                { label: 'Heels a hand’s length from your glutes', dur: 0.7, effort: 0.3 },
                { label: 'Brace and drive through the heels', dur: 1.0, to: { p: 1 }, effort: 1 },
                { label: 'Squeeze the glutes 1–2 s', dur: 1.5, effort: 1 },
                { label: 'Lower slowly', dur: 1.8, to: { p: 0 }, effort: 0.5 },
            ], ({ p }) => bridge(p, o)),
        };
    },
    'single-leg-glute-bridge': () => {
        const o = { ...FLOOR, to: -112, footZ: 0, arms: floorHands, legR: (p) => ({ hip: [mix(58, 30, p), 0, 0], knee: 4, ankle: 0 }) };
        o.footZ = footZFor(o) - 0.12;
        return {
            cam: cam(-62, 14, [0, 0.28, -0.05], [2.0, 1.15]),
            props: () => [mat({ at: [0, 0, -0.1], d: 1.9 })],
            timeline: phases({ p: 0 }, [
                { label: 'One foot flat, the other leg extended', dur: 0.7, effort: 0.3 },
                { label: 'Drive through the heel', dur: 1.0, to: { p: 1 }, effort: 1 },
                { label: 'Hips level – squeeze 1–2 s', dur: 1.5, effort: 1 },
                { label: 'Lower slowly', dur: 1.8, to: { p: 0 }, effort: 0.5 },
            ], ({ p }) => bridge(p, o)),
        };
    },
    'cable-glute-kickback': () => {
        const pulley = [-0.1, 0.1, 0.62];
        return {
            cam: cam(-90, 6, [0, 0.85, 0.05], [2.0, 1.9]),
            props: () => [cableColumn({ pulley, end: (rig) => rig.points.ankleR.clone().setY(rig.points.ankleR.y + 0.02) }), ankleCuff('R')],
            timeline: phases({ k: 0 }, [
                { label: 'Hold the frame, slight forward lean', dur: 0.6, effort: 0.3 },
                { label: 'Drive the leg back and slightly up', dur: 0.9, to: { k: 1 }, effort: 1 },
                { label: 'Pause – squeeze the glute, not the back', dur: 0.6, effort: 1 },
                { label: 'Return slowly, keep tension', dur: 1.8, to: { k: 0 }, effort: 0.5 },
            ], ({ k }) => ({
                root: { p: [0, BODY.hip - 0.03, 0], r: [16, 0, 0] },
                spine: [0, 0, 0], neck: [-12, 0, 0],
                legL: { plant: { at: [0.09, 0, 0.08], yaw: 6 } },
                legR: { hip: [mix(14, -34, k), 2, 0], knee: mix(22, 16, k), ankle: 6 },
                arms: { ik: { to: [0.16, 1.18, 0.6], pole: [0.4, -1, -0.3], grip: [0, 1, 0] } },
                balance: { z: 0.1 },
            })),
        };
    },
};
