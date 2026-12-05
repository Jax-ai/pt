/*
 * Cardio machines, conditioning and the mobility flow.
 */
import { Vector3 } from 'three';
import { at } from '../rig.js';
import { cycle } from '../timeline.js';
import { M, bench, box, cyl, dynRod, dynTube, fixed, floorLines, group, mat, moving, rbox, rod } from '../props.js';
import { BODY, cam, mix, smooth, solve, turn } from './common.js';
import { swingArms, walk } from './gait.js';

const RAD = Math.PI / 180;
const TAU = 2 * Math.PI;
const mid = (a, b) => a.clone().add(b).multiplyScalar(0.5);

/**
 * A value that changes per cycle segment (segments[i][key]), blended over `ease` seconds into each new segment so
 * interval changes (resistance, incline, speed) never jump.
 */
function segValue(segments, key, t, ease = 0.8, fallback = 0) {
    let t0 = 0;
    for (let i = 0; i < segments.length; i++) {
        const s = segments[i];
        if (t < t0 + s.dur || i === segments.length - 1) {
            const prev = segments[(i - 1 + segments.length) % segments.length][key] ?? fallback;
            return mix(prev, s[key] ?? fallback, smooth((t - t0) / ease));
        }
        t0 += s.dur;
    }
    return fallback;
}

/** Steps shown one after another (held stretches): each item builds its pose from its own 0–1 progress. */
function sequence(items) {
    let t = 0;
    const marks = items.map((it) => {
        const m = { label: it.label, t0: t, t1: t + it.dur, effort: it.effort ?? 0.4, item: it };
        t += it.dur;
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
            return { pose: m.item.build((tt - m.t0) / (m.t1 - m.t0), tt), effort: m.effort, label: m.label, mark: i };
        },
    };
}

/* ── Bikes ────────────────────────────────────────────────────────────── */

const BIKE = { crank: [0, 0.3, 0.1], r: 0.17, pedalX: 0.115, saddle: [0, 0.975, -0.2], bars: [0, 1.1, 0.5] };

/** Pedal position for crank angle φ (0 = top, 90° = front). */
const pedal = (c, r, phi, x) => [x, c[1] + r * Math.cos(phi), c[2] + r * Math.sin(phi)];

/** A foot on a pedal: the ball of the foot sits on the pedal, the sole tilted `pitch`° (toes up +). */
function onPedal(p, pitch, x) {
    const a = pitch * RAD;
    const n = [0, Math.cos(a), -Math.sin(a)];
    return {
        at: [x, p[1] + 0.018 * n[1] - BODY.ball * Math.sin(a), p[2] + 0.018 * n[2] - BODY.ball * Math.cos(a)],
        pitch, pole: [Math.sign(x) * 0.1, 0.4, 1],
    };
}

/** Cranks, pedals and flywheel turning with state.crank. */
function cranks(C, r, pedalX, pitch = () => 0, flywheel = null) {
    const crankL = dynRod(0.014, M.chrome), crankR = dynRod(0.014, M.chrome);
    const pedL = box([0.1, 0.022, 0.085], [0, 0, 0], M.rubber), pedR = box([0.1, 0.022, 0.085], [0, 0, 0], M.rubber);
    return moving((obj, st) => {
        const phi = st.crank ?? 0;
        const pl = pedal(C, r, phi, pedalX), pr = pedal(C, r, phi + Math.PI, -pedalX);
        crankL.set([0.07, C[1], C[2]], [0.07, pl[1], pl[2]]);
        crankR.set([-0.07, C[1], C[2]], [-0.07, pr[1], pr[2]]);
        pedL.position.set(...pl);
        pedR.position.set(...pr);
        pedL.rotation.x = -pitch(phi) * RAD;
        pedR.rotation.x = -pitch(phi + Math.PI) * RAD;
        if (flywheel) flywheel.rotation.x = phi * 3;
    }, crankL, crankR, pedL, pedR, cyl(0.05, 0.2, C, M.steel, 'x'), flywheel);
}

function bikeProp() {
    const flywheel = cyl(0.23, 0.045, [0, 0.36, 0.42], M.steel, 'x', 40);
    return [
        fixed(
            box([0.55, 0.05, 0.1], [0, 0.025, 0.62], M.steel), box([0.55, 0.05, 0.1], [0, 0.025, -0.5], M.steel),
            box([0.08, 0.06, 1.12], [0, 0.07, 0.06], M.steel),
            rod([0, 0.08, -0.12], [0, 0.93, -0.22], 0.03, M.steel),
            rbox([0.17, 0.06, 0.27], BIKE.saddle, 0.03, M.pad),
            rod([0, 0.08, 0.55], [0, 1.04, 0.42], 0.032, M.steel),
            rod([0, 1.04, 0.42], [0, 1.1, 0.52], 0.022, M.steel),
            cyl(0.017, 0.48, [0, 1.1, 0.52], M.rubber, 'x'),
            rod([0.22, 1.1, 0.52], [0.22, 1.12, 0.66], 0.016, M.rubber), rod([-0.22, 1.1, 0.52], [-0.22, 1.12, 0.66], 0.016, M.rubber),
            rbox([0.2, 0.12, 0.04], [0, 1.2, 0.5], 0.015, M.iron, [-30, 0, 0]),
            rbox([0.06, 0.48, 0.5], [0, 0.42, 0.36], 0.04, M.iron),
        ),
        cranks(BIKE.crank, BIKE.r, BIKE.pedalX, () => 0, flywheel),
    ];
}

function bikePose(u, { lean = 32 } = {}) {
    const phi = u * TAU;
    const pitch = (p) => -8 + 9 * Math.cos(p - 30 * RAD);
    const pl = pedal(BIKE.crank, BIKE.r, phi, BIKE.pedalX), pr = pedal(BIKE.crank, BIKE.r, phi + Math.PI, -BIKE.pedalX);
    return {
        root: { p: [0, 1.045, -0.15], r: [lean, 0, Math.sin(phi) * 1.2] },
        spine: [6, 0, 0], chest: [8, 0, 0], neck: [-28, 0, 0],
        legL: { plant: onPedal(pl, pitch(phi), BIKE.pedalX) },
        legR: { plant: onPedal(pr, pitch(phi + Math.PI), -BIKE.pedalX) },
        arms: { ik: { to: [0.21, BIKE.bars[1] + 0.025, BIKE.bars[2] + 0.02], pole: [0.5, -0.4, -0.6], grip: [1, 0, 0], palm: [0, -0.3, 1] } },
        props: { crank: phi },
    };
}
const BIKE_CAM = cam(-78, 6, [0, 0.9, 0.12], [1.6, 2.0]);

/** Recumbent: low seat with a reclined backrest, cranks out in front at hip height. */
const RB = { crank: [0, 0.44, 0.74], r: 0.16, pedalX: 0.12 };
const rbPitch = (p) => 62 + 12 * Math.cos(p + 40 * RAD);

function recumbentProp() {
    const flywheel = cyl(0.2, 0.05, [0, 0.42, 0.9], M.steel, 'x', 40);
    return [
        fixed(
            box([0.1, 0.06, 1.6], [0, 0.06, 0.25], M.steel), box([0.55, 0.05, 0.1], [0, 0.025, -0.48], M.steel), box([0.55, 0.05, 0.1], [0, 0.025, 1.0], M.steel),
            rbox([0.46, 0.08, 0.42], [0, 0.44, -0.02], 0.03, M.pad), box([0.08, 0.36, 0.08], [0, 0.22, 0.0], M.steel),
            rbox([0.44, 0.62, 0.08], [0, 0.78, -0.32], 0.03, M.pad, [-22, 0, 0]),
            rod([0.27, 0.36, -0.1], [0.27, 0.5, 0.12], 0.016, M.rubber), rod([-0.27, 0.36, -0.1], [-0.27, 0.5, 0.12], 0.016, M.rubber),
            rod([0.27, 0.36, -0.1], [0.22, 0.36, -0.1], 0.016, M.steel), rod([-0.27, 0.36, -0.1], [-0.22, 0.36, -0.1], 0.016, M.steel),
            rbox([0.07, 0.5, 0.42], [0, 0.4, 0.92], 0.035, M.iron),
            rod([0, 0.6, 0.98], [0, 1.0, 0.82], 0.028, M.steel), rbox([0.22, 0.14, 0.04], [0, 1.04, 0.8], 0.015, M.iron, [-45, 0, 0]),
        ),
        cranks(RB.crank, RB.r, RB.pedalX, rbPitch, flywheel),
    ];
}
function recumbentPose(u) {
    const phi = u * TAU;
    const pl = pedal(RB.crank, RB.r, phi, RB.pedalX), pr = pedal(RB.crank, RB.r, phi + Math.PI, -RB.pedalX);
    return {
        root: { p: [0, 0.56, -0.02], r: [-22, 0, 0] }, spine: [2, 0, 0], chest: [4, 0, 0], neck: [12, 0, 0],
        legL: { plant: { ...onPedal(pl, rbPitch(phi), RB.pedalX), pole: [0.12, 1, 0.1] } },
        legR: { plant: { ...onPedal(pr, rbPitch(phi + Math.PI), -RB.pedalX), pole: [-0.12, 1, 0.1] } },
        arms: { ik: { to: [0.27, 0.5, 0.06], pole: [0.3, -0.3, -1], grip: [0, 0.4, 1], palm: [-1, 0, 0] } },
        props: { crank: phi },
    };
}

/* ── Treadmill and walking ────────────────────────────────────────────── */

const DECK = 0.2;

/** Treadmill: the deck tilts to state.incline (°) about its middle; belt stripes run back state.belt metres. */
function treadmill() {
    const stripes = group();
    for (let i = 0; i < 8; i++) stripes.add(box([0.46, 0.003, 0.03], [0, 0, 0], M.light));
    const deck = group(
        box([0.62, 0.1, 1.75], [0, -0.05, 0.05], M.steel),
        box([0.5, 0.012, 1.62], [0, 0.006 - 0.012, 0.05], M.rubber),
        box([0.06, 0.03, 1.7], [0.3, 0.0, 0.05], M.steel), box([0.06, 0.03, 1.7], [-0.3, 0.0, 0.05], M.steel),
        rbox([0.66, 0.16, 0.3], [0, 0.03, 0.98], 0.04, M.iron),
        box([0.05, 1.05, 0.06], [0.33, 0.55, 0.98], M.steel), box([0.05, 1.05, 0.06], [-0.33, 0.55, 0.98], M.steel),
        rod([0.33, 1.02, 0.98], [0.33, 1.0, 0.45], 0.017, M.rubber), rod([-0.33, 1.02, 0.98], [-0.33, 1.0, 0.45], 0.017, M.rubber),
        rbox([0.6, 0.26, 0.08], [0, 1.15, 0.98], 0.03, M.iron, [-25, 0, 0]),
        stripes,
    );
    deck.position.set(0, DECK, 0);
    const base = group(box([0.7, 0.05, 0.12], [0, 0.025, -0.8], M.steel), box([0.7, 0.05, 0.12], [0, 0.025, 0.95], M.steel));
    return moving((obj, st) => {
        deck.rotation.x = -(st.incline ?? 0) * RAD;
        const off = ((st.belt ?? 0) % 0.21 + 0.21) % 0.21;
        stripes.children.forEach((s, i) => {
            s.position.set(0, 0.002, 0.8 - i * 0.21 - off);
            s.visible = s.position.z > -0.75;
        });
    }, deck, base);
}

function treadmillWalk(u, ph, { incline = 0, step = 0.6, period = 1.1 } = {}) {
    const w = walk(u, { step, incline, floor: DECK, lean: 2 + incline * 0.3 });
    return { ...w, ...swingArms(w.swing), props: { incline, belt: ph * 2 * step } };
}
const TREAD_CAM = cam(-70, 6, [0, 1.05, 0.1], [2.0, 2.15]);

/* ── Rower ────────────────────────────────────────────────────────────── */

const ROW = { foot: [0.1, 0.24, 0.66], pitch: 50, fan: [0, 0.56, 1.2] };

/** Rowing stroke: u 0 = catch; the drive takes the first 36% (legs, then body, then arms), the recovery the rest. */
function rowPose(u) {
    const DRIVE = 0.36;
    let L, B, A;
    if (u < DRIVE) {
        const k = u / DRIVE;
        L = smooth(k / 0.55); B = smooth((k - 0.25) / 0.5); A = smooth((k - 0.55) / 0.45);
    } else {
        const k = (u - DRIVE) / (1 - DRIVE);
        A = 1 - smooth(k / 0.28); B = 1 - smooth((k - 0.12) / 0.35); L = 1 - smooth((k - 0.35) / 0.65);
    }
    const seatZ = mix(0.2, -0.16, L);
    const base = {
        root: { p: [0, 0.505, seatZ], r: [mix(24, -14, B), 0, 0] },
        spine: [mix(6, 0, B), 0, 0], chest: [mix(2, -4, B), 0, 0], neck: [mix(-22, 8, B), 0, 0],
        legs: { plant: { at: ROW.foot, pitch: ROW.pitch, yaw: 4, pole: [0.15, 1, 0.1] } },
    };
    const r = solve(base);
    const sh = mid(r.points.shoulderL, r.points.shoulderR);
    const reach = sh.clone().add(new Vector3(0, -Math.sin(16 * RAD), Math.cos(16 * RAD)).multiplyScalar(0.58));
    const ribs = at(r.frames.chest, [0, -0.03, 0.2]);
    const h = reach.lerp(ribs, A);
    h.y = Math.max(h.y, 0.62);
    return {
        ...base,
        arms: { ik: { to: [0.2, h.y, h.z], pole: [0.6, -0.4, -0.7], grip: [1, 0, 0], palm: [0, -1, 0.2] }, clav: [0, mix(10, -12, A)] },
        props: { seat: seatZ, handle: [0, h.y, h.z] },
    };
}
function rowerProp() {
    const seat = rbox([0.3, 0.06, 0.32], [0, 0, 0], 0.025, M.pad);
    const handle = group(cyl(0.017, 0.56, [0, 0, 0], M.rubber, 'x'), cyl(0.012, 0.06, [0, 0, 0], M.steel, 'x'));
    const strap = dynRod(0.008, M.cable);
    const fan = cyl(0.26, 0.04, ROW.fan, M.steel, 'x', 40);
    return [
        fixed(
            box([0.12, 0.05, 2.3], [0, 0.34, 0.05], M.steel),
            box([0.08, 0.32, 0.08], [0, 0.16, -1.05], M.steel), box([0.5, 0.04, 0.08], [0, 0.02, -1.05], M.steel),
            box([0.55, 0.05, 0.12], [0, 0.025, 1.2], M.steel), box([0.1, 0.3, 0.1], [0, 0.18, 1.1], M.steel),
            rbox([0.11, 0.03, 0.3], [0.1, ROW.foot[1] + 0.03, ROW.foot[2] + 0.07], 0.01, M.rubber, [-ROW.pitch, 0, 0]),
            rbox([0.11, 0.03, 0.3], [-0.1, ROW.foot[1] + 0.03, ROW.foot[2] + 0.07], 0.01, M.rubber, [-ROW.pitch, 0, 0]),
            rbox([0.3, 0.12, 0.32], [0, 0.2, 0.76], 0.03, M.steel),
            cyl(0.3, 0.22, ROW.fan, M.iron, 'x', 40),
            rod([0, 0.75, 1.1], [0, 1.05, 0.88], 0.022, M.steel), rbox([0.22, 0.16, 0.04], [0, 1.1, 0.86], 0.015, M.iron, [-40, 0, 0]),
        ),
        moving((obj, st) => {
            seat.position.set(0, 0.395, st.seat ?? 0);
            const h = new Vector3(...(st.handle ?? [0, 0.7, 0.9]));
            handle.position.copy(h);
            strap.set(h, [0, ROW.fan[1] - 0.06, ROW.fan[2] - 0.2]);
            fan.rotation.x = (st.spin ?? 0);
        }, seat, handle, strap, fan),
    ];
}

/* ── Elliptical ───────────────────────────────────────────────────────── */

const ELL = { y: 0.3, rz: 0.24, ry: 0.07, crank: [0, 0.4, -0.62] };

function ellipFoot(phi, x) {
    return { at: [x, ELL.y + ELL.ry * Math.sin(phi), 0.03 + ELL.rz * Math.cos(phi)], pitch: 5 * Math.sin(phi), yaw: 4 };
}
const ellipHand = (phi, s) => [s * 0.29, 1.32 + 0.03 * Math.sin(phi), 0.3 - 0.12 * Math.cos(phi)];

function ellipticalPose(u, { push = 0 } = {}) {
    const phi = u * TAU;
    const hand = (side) => {
        const s = side === 'L' ? 1 : -1;
        const p = side === 'L' ? phi + Math.PI : phi;
        return { ik: { to: ellipHand(p, s), pole: [s * 0.6, -0.6, -0.5], grip: [0, 1, 0.25], palm: [-s, 0, 0] }, clav: [0, -4 * Math.cos(p) * (1 + push)] };
    };
    return {
        root: { p: [0.012 * Math.sin(phi), ELL.y + 0.85 + 0.012 * Math.cos(2 * phi), -0.06], r: [5 + 3 * push, -3 * Math.cos(phi), 1.5 * Math.sin(phi)] },
        spine: [0, 0, 2 * Math.cos(phi)], chest: [0, 0, 2 * Math.cos(phi)], neck: [-5, 0, 0],
        legL: { plant: ellipFoot(phi, 0.11) }, legR: { plant: ellipFoot(phi + Math.PI, -0.11) },
        armL: hand('L'), armR: hand('R'),
        props: { phi },
    };
}
function ellipticalProp() {
    const parts = { L: {}, R: {} };
    for (const k of ['L', 'R']) {
        parts[k].pedal = rbox([0.14, 0.03, 0.38], [0, 0, 0], 0.01, M.rubber);
        parts[k].arm = dynRod(0.022, M.steel);
        parts[k].lever = dynRod(0.022, M.steel);
        parts[k].grip = cyl(0.02, 0.2, [0, 0, 0], M.rubber);
    }
    return [
        fixed(
            box([0.55, 0.05, 1.7], [0, 0.025, -0.05], M.steel),
            cyl(0.26, 0.3, [0, 0.4, ELL.crank[2]], M.iron, 'x', 40),
            box([0.1, 1.2, 0.1], [0, 0.6, 0.7], M.steel), rbox([0.34, 0.22, 0.05], [0, 1.32, 0.72], 0.02, M.iron, [-30, 0, 0]),
            rod([0.06, 1.0, 0.7], [0.29, 0.95, 0.62], 0.02, M.steel), rod([-0.06, 1.0, 0.7], [-0.29, 0.95, 0.62], 0.02, M.steel),
        ),
        moving((obj, st, rig) => {
            const phi = st.phi ?? 0;
            for (const [k, s, p] of [['L', 1, phi], ['R', -1, phi + Math.PI]]) {
                const f = ellipFoot(p, s * 0.11).at;
                const P = parts[k];
                P.pedal.position.set(f[0], f[1] - 0.012, f[2] + 0.06);
                P.pedal.rotation.x = -5 * Math.sin(p) * RAD;
                const crank = [s * 0.2, ELL.crank[1] + 0.12 * Math.sin(p), ELL.crank[2] + 0.12 * Math.cos(p)];
                P.arm.set(crank, [s * 0.2, f[1] - 0.03, f[2] + 0.24]);
                const hp = ellipHand(k === 'L' ? phi + Math.PI : phi, s);
                const g = rig.points['grip' + k];
                P.lever.set([s * 0.2, f[1] - 0.03, f[2] + 0.24], [hp[0], hp[1] + 0.12, hp[2]]);
                P.grip.position.copy(g);
            }
        }, ...['L', 'R'].flatMap((k) => [parts[k].pedal, parts[k].arm, parts[k].lever, parts[k].grip])),
    ];
}

/* ── Stair climber (step mill) ────────────────────────────────────────── */

const STAIR = { h: 0.2, d: 0.26, base: 0.34 };

/** One foot on the revolving stairs at stride phase u: rides a step down, then steps up two. */
function stairFoot(u, x) {
    let p, lift = 0, heel = 0;
    if (u < 0.56) {
        p = 1 - 2 * u;
        heel = 28 * smooth((u - 0.42) / 0.14);
        return { at: [x, STAIR.base + p * STAIR.h, p * STAIR.d - 0.03], heel, yaw: 6 };
    }
    const k = (u - 0.56) / 0.44;
    const py = mix(-0.12, 1, smooth(k / 0.75));
    const pz = mix(-0.12, 1, smooth((k - 0.2) / 0.8));
    lift = 0.07 * Math.sin(Math.PI * k);
    heel = 28 * (1 - smooth(k / 0.4));
    return { at: [x, STAIR.base + py * STAIR.h + lift, pz * STAIR.d - 0.03], heel, yaw: 6, pitch: 6 * Math.sin(Math.PI * k) };
}
function stairPose(u, ph) {
    return {
        root: { p: [0, STAIR.base + 0.8 + 0.02 * Math.cos(4 * Math.PI * (u - 0.12)), -0.12], r: [12, -3 * Math.cos(TAU * u), 2 * Math.sin(TAU * u)] },
        spine: [0, 0, 2 * Math.cos(TAU * u)], chest: [0, 0, 0], neck: [-12, 0, 0],
        legL: { plant: stairFoot(u, 0.11) }, legR: { plant: stairFoot((u + 0.5) % 1, -0.11) },
        arms: { ik: { to: [0.3, STAIR.base + 0.82, 0.1], pole: [0.4, -1, -0.3], grip: [0, 0.3, 1], palm: [-1, 0, 0] } },
        props: { stairs: ((2 * ph) % 1 + 1) % 1 },
    };
}
function stairProp() {
    const steps = [];
    for (let i = -2; i <= 5; i++) steps.push(box([0.56, STAIR.h, STAIR.d], [0, 0, 0], i % 2 ? M.rubber : M.iron));
    const tilt = Math.atan2(STAIR.h, STAIR.d) / RAD;
    const len = 2.2;
    const zc = 0.75, yc = STAIR.base + zc * STAIR.h / STAIR.d - 0.3;
    const side = (x) => rbox([0.05, 0.34, len], [x, yc, zc + 0.12], 0.02, M.steel, [-tilt, 0, 0]);
    return [
        fixed(
            box([0.9, 0.06, 1.6], [0, 0.03, 0.4], M.steel),
            side(0.31), side(-0.31),
            rbox([0.66, 0.4, 0.5], [0, STAIR.base + 1.25, 1.25], 0.04, M.iron),
            rod([0.3, STAIR.base + 0.82, -0.25], [0.3, STAIR.base + 0.88, 0.8], 0.018, M.rubber), rod([-0.3, STAIR.base + 0.82, -0.25], [-0.3, STAIR.base + 0.88, 0.8], 0.018, M.rubber),
            rod([0.3, 0.05, -0.25], [0.3, STAIR.base + 0.82, -0.25], 0.022, M.steel), rod([-0.3, 0.05, -0.25], [-0.3, STAIR.base + 0.82, -0.25], 0.022, M.steel),
            box([0.1, 1.6, 0.1], [0, 0.8, 1.45], M.steel), rbox([0.34, 0.22, 0.05], [0, 1.62, 1.2], 0.02, M.iron, [-35, 0, 0]),
        ),
        moving((obj, st) => {
            const s = st.stairs ?? 0;
            steps.forEach((m, j) => {
                const p = j - 2 - s;
                const top = STAIR.base + p * STAIR.h;
                m.position.set(0, top - STAIR.h / 2, p * STAIR.d + 0.01);
                m.visible = top > 0.08 && p < 4.2;
            });
        }, steps),
    ];
}

/* ── Battle ropes ─────────────────────────────────────────────────────── */

const ROPE_ANCHOR = 5.0;
const ropeHand = (u, s) => [s * 0.2, 0.9 + 0.2 * Math.sin(TAU * u), 0.42 + 0.03 * Math.cos(TAU * u)];

function battleRopes() {
    const tubes = { L: dynTube(0.019, M.rubber, 90), R: dynTube(0.019, M.rubber, 90) };
    return [
        moving((obj, st, rig) => {
            for (const [k, s, off] of [['L', 1, 0], ['R', -1, 0.5]]) {
                const H = rig.points['grip' + k].clone().add(new Vector3(0, 0, 0.06));
                const pts = [];
                for (let i = 0; i <= 40; i++) {
                    const q = i / 40;
                    const meanY = mix(H.y, 0.03, smooth(q / 0.3));
                    const wave = 0.2 * Math.pow(1 - q, 1.3) * (Math.sin(TAU * ((st.wave ?? 0) + off - 3.2 * q)) - Math.sin(TAU * ((st.wave ?? 0) + off)) * (1 - smooth(q / 0.08)));
                    pts.push(new Vector3(mix(H.x, s * 0.12, q), Math.max(0.025, meanY + wave), mix(H.z, ROPE_ANCHOR, q)));
                }
                tubes[k].set(pts);
            }
        }, tubes.L, tubes.R),
        fixed(box([0.3, 0.3, 0.3], [0, 0.15, ROPE_ANCHOR + 0.1], M.iron)),
        mat({ at: [0, 0, 0], w: 1.1, d: 1.2 }),
    ];
}
function ropePose(u) {
    const arm = (s, off) => ({ ik: { to: ropeHand(u + off, s), pole: [s * 0.6, -0.6, -0.5], grip: [0, -0.2, 1], palm: [-s, 0, 0] }, clav: [4 * Math.sin(TAU * (u + off)), 0] });
    return {
        root: { p: [0, 0.74, -0.08], r: [24, 0, 0] }, spine: [0, 0, 0], chest: [-4, 0, 0], neck: [-18, 0, 0],
        legs: { plant: { at: [0.17, 0, 0.02], yaw: 12, pole: [0.3, 0.2, 1] } },
        armL: arm(1, 0), armR: arm(-1, 0.5),
        props: { wave: u },
    };
}

/* ── Sled ─────────────────────────────────────────────────────────────── */

const SLED_Z = 0.78;
function sled() {
    const g = group(
        box([0.62, 0.05, 0.75], [0, 0.07, 0.25], M.steel),
        box([0.05, 0.05, 0.85], [0.28, 0.025, 0.25], M.chrome), box([0.05, 0.05, 0.85], [-0.28, 0.025, 0.25], M.chrome),
        rod([0.2, 0.08, 0.12], [0.2, 1.0, -0.02], 0.022, M.steel), rod([-0.2, 0.08, 0.12], [-0.2, 1.0, -0.02], 0.022, M.steel),
        cyl(0.025, 0.4, [0, 0.3, 0.3], M.chrome), cyl(0.225, 0.05, [0, 0.13, 0.3], M.iron, [0, 0, 0], 40), cyl(0.225, 0.05, [0, 0.18, 0.3], M.iron, [0, 0, 0], 40),
    );
    return moving((obj, st) => g.position.set(0, 0, SLED_Z - 0.1 + (st.travel ?? 0)), g);
}

/* ── Mobility flow ────────────────────────────────────────────────────── */

const breathe = (k) => 0.5 - 0.5 * Math.cos(TAU * 2 * k);

const stretches = {
    hipFlexor: (k) => {
        const b = breathe(k);
        return {
            root: { r: [-4, 0, 0] }, spine: [-2, 4, 0], chest: [-2, 6, 0], neck: [0, 0, 0],
            legL: { plant: { at: [0.12, 0, 0.52], yaw: 4, pole: [0.1, 0.3, 1] } },
            legR: { hip: [mix(-14, -24, b), 3, 0], knee: mix(98, 106, b), ankle: -42, toe: 20 },
            anchor: { of: ['shinR', [0, 0, 0.055]], to: [-0.11, 0.045, mix(-0.12, -0.05, b)] },
            armL: { sh: [32, 14, 0], el: 46, sup: 20 },
            armR: { sh: [168, 14, 0], el: 6, sup: 0, clav: [14, 0] },
            props: { show: 'mat' },
        };
    },
    openBook: (k) => {
        const o = breathe(k * 0.5 + 0.0);
        return {
            root: { p: [0, 0.17, 0], r: [0, -90, -90] }, spine: [8, -6, -14 * o], chest: [6, -6, -34 * o], neck: [4, -4, -28 * o],
            legs: { hip: [88, 0, 0], knee: 92, ankle: -10 },
            armL: { sh: [86, 0, 0], el: 4, sup: 0 },
            armR: { sh: [86, mix(0, 132, o), 0], el: 6, sup: mix(0, 60, o) },
            props: { show: 'mat' },
        };
    },
    hamstring: (k) => {
        const b = breathe(k);
        return {
            root: { p: [0, BODY.hip - 0.03, -0.32], r: [mix(20, 36, b), 0, 0] }, spine: [0, 0, 0], chest: [0, 0, 0], neck: [-12, 0, 0],
            legR: { plant: { at: [-0.1, 0, -0.3], yaw: 6 } },
            legL: { plant: { at: [0.1, 0.5, 0.54], pitch: 82, pole: [0.1, 1, 0.2] } },
            arms: { sh: [mix(44, 58, b), 10, 0], el: 10, sup: 0 },
            props: { show: 'bench' },
        };
    },
    calf: (k) => {
        const bent = smooth((k - 0.45) / 0.15);
        return turn({
            root: { p: [0, mix(0.85, 0.8, bent), mix(0.05, 0.02, bent)], r: [14, 0, 0] }, spine: [0, 0, 0], chest: [0, 0, 0], neck: [-8, 0, 0],
            legL: { plant: { at: [0.12, 0, 0.3], yaw: 6, pole: [0.2, 0.2, 1] } },
            legR: { plant: { at: [-0.12, 0, mix(-0.4, -0.3, bent)], yaw: 4, pole: [-0.1, 0.3, 1] } },
            arms: { ik: { to: [0.24, 1.3, 0.615], palm: [0, 0, 1], fingers: [0, 1, 0], pole: [0.7, -1, -0.3] } },
            props: { show: 'wall' },
        }, 90);
    },
};

const showIf = (name, prop) => moving((obj, st) => { obj.visible = st.show === name; }, prop.obj);

export default {
    'stationary-bike': () => ({
        cam: BIKE_CAM,
        props: () => bikeProp(),
        timeline: cycle({ period: 0.72, label: 'Smooth circles · 80–90 rpm, able to talk', effort: 0.55, build: (u) => bikePose(u) }),
    }),
    'bike-intervals': () => {
        const segments = [
            { label: 'Easy spin – warm up', dur: 3.0, speed: 1, effort: 0.45, hard: 0 },
            { label: 'Hard 30 s – turn the resistance up', dur: 3.6, speed: 1.12, effort: 1, hard: 1 },
            { label: 'Easy 90 s – resistance right back down', dur: 3.0, speed: 0.92, effort: 0.45, hard: 0 },
        ];
        return {
            cam: BIKE_CAM,
            props: () => bikeProp(),
            timeline: cycle({ period: 0.72, segments, build: (u, t) => bikePose(u, { lean: 32 + 5 * segValue(segments, 'hard', t) }) }),
        };
    },
    'recumbent-bike': () => ({
        cam: cam(-74, 8, [0, 0.62, 0.22], [1.95, 1.55]),
        props: () => recumbentProp(),
        timeline: cycle({ period: 0.78, label: 'Sit back, smooth circles · 70–90 rpm', effort: 0.55, build: (u) => recumbentPose(u) }),
    }),
    'walk': () => {
        const step = 0.62;
        return {
            cam: cam(-35, 8, [0, 0.95, 0.15], [1.7, 2.05]),
            props: () => [floorLines({ from: -3, to: 20, every: step / 2 })],
            timeline: cycle({
                period: 1.12,
                segments: [
                    { label: 'Relaxed walk – tall posture', dur: 3.4, effort: 0.35 },
                    { label: 'Arms swing naturally', dur: 3.4, effort: 0.35 },
                    { label: 'Heel down, roll through to the toes', dur: 3.4, effort: 0.35 },
                ],
                build: (u, t, seg, ph) => {
                    const travel = ph * 2 * step;
                    const w = walk(u, { step, travel });
                    return { ...w, ...swingArms(w.swing), view: [0, 0, travel] };
                },
            }),
        };
    },
    'incline-walk': () => ({
        cam: TREAD_CAM,
        props: () => [treadmill()],
        timeline: cycle({
            period: 1.12,
            segments: [
                { label: 'Incline 6–10%, a pace you can talk at', dur: 3.4, effort: 0.6 },
                { label: 'Stand tall – don’t hold the rails', dur: 3.4, effort: 0.6 },
            ],
            build: (u, t, seg, ph) => treadmillWalk(u, ph, { incline: 4.6 }),
        }),
    }),
    'incline-walk-intervals': () => {
        const segments = [
            { label: '1 min steep – 10–15% incline', dur: 4.0, effort: 0.85, incline: 7.4 },
            { label: '1 min flat – same brisk pace', dur: 4.0, effort: 0.45, incline: 0.6 },
        ];
        return {
            cam: TREAD_CAM,
            props: () => [treadmill()],
            timeline: cycle({ period: 1.04, segments, build: (u, t, seg, ph) => treadmillWalk(u, ph, { incline: segValue(segments, 'incline', t, 1.6) }) }),
        };
    },
    'rowing-machine': () => ({
        cam: cam(-76, 8, [0, 0.6, 0.15], [2.6, 1.45]),
        props: () => rowerProp(),
        timeline: cycle({
            period: 3.0,
            segments: [
                { label: 'Drive: legs, then body, then arms', dur: 3.0, effort: 0.6 },
                { label: 'Recover: arms, body, then knees', dur: 3.0, effort: 0.45 },
                { label: 'Easy rhythm · about 20 strokes a minute', dur: 3.0, effort: 0.5 },
            ],
            build: (u, t, seg, ph) => ({ ...rowPose(u), props: { ...rowPose(u).props, spin: ph * 4 } }),
        }),
    }),
    'rower-intervals': () => ({
        cam: cam(-76, 8, [0, 0.6, 0.15], [2.6, 1.45]),
        props: () => rowerProp(),
        timeline: cycle({
            period: 2.9,
            segments: [
                { label: 'Easy rowing – warm up', dur: 5.8, speed: 1, effort: 0.45 },
                { label: 'Hard 250 m – drive hard with the legs', dur: 6.0, speed: 1.4, effort: 1 },
                { label: 'Easy 90 s or rest', dur: 5.8, speed: 0.9, effort: 0.4 },
            ],
            build: (u, t, seg, ph) => ({ ...rowPose(u), props: { ...rowPose(u).props, spin: ph * 4 } }),
        }),
    }),
    'elliptical': () => ({
        cam: cam(-62, 6, [0, 1.05, 0.05], [1.8, 2.1]),
        props: () => ellipticalProp(),
        timeline: cycle({
            period: 1.15,
            segments: [
                { label: 'Hold the handles lightly', dur: 3.5, effort: 0.55 },
                { label: 'Heels down, push through the whole foot', dur: 3.5, effort: 0.55 },
            ],
            build: (u) => ellipticalPose(u),
        }),
    }),
    'elliptical-intervals': () => {
        const segments = [
            { label: 'Easy pace – warm up', dur: 3.5, speed: 1, effort: 0.45, push: 0 },
            { label: 'Hard 30 s – faster, push and pull the handles', dur: 4.0, speed: 1.35, effort: 1, push: 1 },
            { label: 'Easy 90 s', dur: 3.5, speed: 0.9, effort: 0.45, push: 0 },
        ];
        return {
            cam: cam(-62, 6, [0, 1.05, 0.05], [1.8, 2.1]),
            props: () => ellipticalProp(),
            timeline: cycle({ period: 1.15, segments, build: (u, t) => ellipticalPose(u, { push: segValue(segments, 'push', t) }) }),
        };
    },
    'stair-climber': () => ({
        cam: cam(-72, 6, [0, 1.15, 0.25], [2.0, 2.4]),
        props: () => stairProp(),
        timeline: cycle({
            period: 1.3,
            segments: [
                { label: 'Stand tall, rails for balance only', dur: 3.9, effort: 0.65 },
                { label: 'Whole foot on the step, drive through the heel', dur: 3.9, effort: 0.7 },
            ],
            build: (u, t, seg, ph) => stairPose(u, ph),
        }),
    }),
    'stair-climber-intervals': () => ({
        cam: cam(-72, 6, [0, 1.15, 0.25], [2.0, 2.4]),
        props: () => stairProp(),
        timeline: cycle({
            period: 1.3,
            segments: [
                { label: 'Slow, steady pace', dur: 3.9, speed: 1, effort: 0.55 },
                { label: 'Fast 30 s – quicker steps, still tall', dur: 4.2, speed: 1.5, effort: 1 },
                { label: 'Slow 90 s', dur: 3.9, speed: 0.85, effort: 0.5 },
            ],
            build: (u, t, seg, ph) => stairPose(u, ph),
        }),
    }),
    'battle-ropes': () => ({
        cam: cam(-52, 10, [0, 0.75, 0.9], [2.6, 1.7]),
        props: () => battleRopes(),
        timeline: cycle({
            period: 0.5,
            segments: [
                { label: 'Half squat, chest up', dur: 2.0, effort: 0.95 },
                { label: 'Alternate arms – fast, rhythmic waves', dur: 2.0, effort: 1 },
                { label: 'Make the waves reach the anchor', dur: 2.0, effort: 1 },
            ],
            build: (u) => ropePose(u),
        }),
    }),
    'sled-push': () => {
        const step = 0.42;
        return {
            cam: cam(-62, 8, [0, 0.8, 0.45], [2.4, 1.75]),
            props: () => [sled(), floorLines({ from: -3, to: 20, every: step / 2 })],
            timeline: cycle({
                period: 0.9,
                segments: [
                    { label: 'Lean in about 45°, arms straight', dur: 2.7, effort: 1 },
                    { label: 'Short, powerful steps', dur: 2.7, effort: 1 },
                    { label: 'Drive through the balls of your feet', dur: 2.7, effort: 1 },
                ],
                build: (u, t, seg, ph) => {
                    const travel = ph * 2 * step;
                    const w = walk(u, { step, travel, lean: 48, hip: 0.8, back: 0.14, heelUp: 22, lift: 0.09 });
                    return {
                        ...w, spine: [4, 0, 0], chest: [2, 0, 0], neck: [-30, 0, 0],
                        arms: { ik: { to: [0.2, 0.93, SLED_Z + travel], pole: [0.4, -1, -0.3], grip: [0, 1, -0.15], palm: [-1, 0, 0] }, clav: [0, 10] },
                        props: { travel },
                        view: [0, 0, travel],
                    };
                },
            }),
        };
    },
    'mobility-flow': () => {
        const wall = fixed(box([0.08, 2.2, 1.6], [0.69, 1.1, 0], M.light));
        const stretchBench = bench({ z0: 0.36, z1: 1.26, h: 0.44 });
        return {
            cam: cam(-62, 12, [0, 0.72, 0.1], [2.1, 1.9]),
            poster: 1.6,
            props: () => [showIf('mat', mat({ at: [0, 0, 0.05], w: 0.8, d: 1.8 })), showIf('bench', stretchBench), showIf('wall', wall)],
            timeline: sequence([
                { label: 'Kneeling hip-flexor stretch · 45 s per side', dur: 3.4, effort: 0.4, build: stretches.hipFlexor },
                { label: 'Open books · 10 per side', dur: 3.4, effort: 0.35, build: stretches.openBook },
                { label: 'Hamstring stretch, leg on a bench · 45 s', dur: 3.4, effort: 0.4, build: stretches.hamstring },
                { label: 'Wall calf stretch, straight then bent knee', dur: 3.6, effort: 0.4, build: stretches.calf },
            ]),
        };
    },
};
