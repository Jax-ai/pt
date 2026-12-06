/*
 * 2.0 form demos: the motion, the machine and how the muscles work, per exercise. Each returns
 *   { engine: 2, cam, props, timeline, activation(state, rig, t), focus }
 * activation maps muscles (anatomy.js keys with side) to 0–1 from the torque the load puts on the joint (see
 * activation.js); focus lists the muscles the demo's panel follows, with what they do.
 */
import { Quaternion, Vector3 } from 'three';
import { BODY, solve } from '../rig.js';
import { phases } from '../timeline.js';
import { angleBetween, jointDemand, loopMax, phase, ramp } from './activation.js';
import { dualPulley, ezBar, scottBench } from './machines.js';

const RAD = Math.PI / 180;
const mix = (a, b, t) => a + (b - a) * t;
const v3 = (a) => new Vector3(a[0], a[1], a[2]);
const cam = (yaw, pitch, at, fit) => ({ yaw, pitch, at, fit });

/** The left shoulder joint in the chest frame for a shoulder-girdle pose [elevate, protract] (rig.js rClav). */
function shoulderInChest([elev, prot]) {
    const q = new Quaternion().setFromAxisAngle(new Vector3(0, 1, 0), -prot * RAD).multiply(new Quaternion().setFromAxisAngle(new Vector3(0, 0, 1), elev * RAD));
    return v3(BODY.clav).applyQuaternion(q).add(v3(BODY.sc));
}

/* ── Cable lateral raise ──────────────────────────────────────────── */

/**
 * Standing side-on to a low pulley on the right, handle in the left hand, cable across the front of the body. The arm
 * rises in the scapular plane (30° forward of the frontal plane, the shoulder's natural line) from in front of the hip
 * to shoulder height, elbow soft and leading. The shoulder blade turns up about one degree for every three of the arm
 * past 20° (scapulohumeral rhythm) – the shoulder itself does not shrug.
 */
export function cableLateralRaise() {
    const machine = { colX: -0.5, colZ: 0, height: 0, hand: 'L', plates: 3 };
    // Arm directions in the chest frame: start (hand in front of the left hip) and top (90° in the scapular plane).
    const start = v3([0.06, -0.33, 0.21]).sub(shoulderInChest([0, 0]));
    const reach = start.length();
    const d0 = start.clone().normalize();
    const d1 = v3([Math.cos(30 * RAD), 0.03, Math.sin(30 * RAD)]).normalize();
    const plane = v3([-Math.sin(30 * RAD), 0, Math.cos(30 * RAD)]);
    const elevation = (a) => angleBetween(slerpDir(d0, d1, a), v3([0, -1, 0]));
    const girdle = (a) => [Math.max(0, elevation(a) - 20) * 0.2, 3 * a];

    const pose = ({ a }) => {
        const d = slerpDir(d0, d1, a);
        const clav = girdle(a);
        const to = shoulderInChest(clav).addScaledVector(d, reach);
        return {
            root: { p: [0.018, BODY.hip - 0.014, 0], r: [2, 0, -4] },
            spine: [1, -1, 0], chest: [1, -1, 0], neck: [0, 3, 0],
            legs: { plant: { at: [0.115, 0, 0.0], yaw: 8 } },
            armL: {
                ik: { to: [to.x, to.y, to.z], frame: 'chest', pole: [0.35, 0.5, -0.8], grip: [plane.x, plane.y, plane.z], palm: toArr(new Vector3().crossVectors(d, plane)) },
                clav,
            },
            armR: { ik: { to: [machine.colX + 0.105, 1.13, 0.0], pole: [-0.3, -1, -0.2], grip: [0, 1, 0], palm: [-1, 0, 0] }, clav: [0, 2] },
        };
    };
    const timeline = phases({ a: 0 }, [
        { label: 'Side-on to a low pulley, handle in the far hand', dur: 0.9, effort: 0.35 },
        { label: 'Raise out to the side – lead with the elbow', dur: 1.25, to: { a: 1 }, effort: 1 },
        { label: 'Shoulder height – no higher, no shrug', dur: 0.45, effort: 0.9 },
        { label: 'Lower slowly · 2–3 s, keep the tension', dur: 2.5, to: { a: 0 }, effort: 0.6 },
    ], pose);

    // The cable pulls the hand toward the pulley; the shoulder must hold that torque up in the plane of the raise.
    const pulley = v3([machine.colX + 0.03, 0.1, 0.15]);
    const demand = (st, rig) => {
        const sh = rig.points.shoulderL, grip = rig.points.gripL;
        const chestQ = rig.frames.chest.q;
        const down = new Vector3(0, -1, 0).applyQuaternion(chestQ);
        const arm = grip.clone().sub(sh);
        const h = arm.clone().addScaledVector(down, -arm.dot(down));
        if (h.length() < 0.05) h.copy(v3([0.87, 0, 0.5]).applyQuaternion(chestQ));
        const axis = new Vector3().crossVectors(down, h.normalize()).normalize();
        const force = pulley.clone().sub(grip).normalize();
        return Math.max(0, jointDemand(sh, axis, force, grip));
    };
    let peak = null;
    const angle = (rig) => angleBetween(rig.points.gripL.clone().sub(rig.points.shoulderL), new Vector3(0, -1, 0).applyQuaternion(rig.frames.chest.q));

    return {
        engine: 2,
        cam: cam(22, 6, [0.06, 1.0, 0.06], [1.75, 2.1]),
        props: () => {
            const station = dualPulley(machine);
            station.calibrate(solve(pose({ a: 0 })));
            return [station];
        },
        timeline,
        poster: 1.9,
        activation(st, rig, t) {
            peak ??= loopMax(timeline, demand);
            const D = demand(st, rig) / peak;
            const th = angle(rig);
            const ph = phase(timeline, t, angle, rig);
            const k = D * ph;
            return {
                delt_side_L: 0.95 * k,
                supraspinatus_L: k * (0.85 - 0.45 * ramp(th, 25, 80)),
                delt_front_L: 0.5 * k,
                delt_rear_L: 0.28 * k,
                traps_upper_L: k * (0.12 + 0.4 * ramp(th, 35, 90)),
                traps_mid_L: k * 0.22 * ramp(th, 45, 90),
                traps_lower_L: k * 0.38 * ramp(th, 50, 90),
                serratus_L: k * (0.15 + 0.45 * ramp(th, 30, 90)),
                infraspinatus_L: 0.3 * k + 0.05,
                forearm_flex_L: 0.32 + 0.12 * k,
                forearm_ext_L: 0.18 + 0.06 * k,
                brachioradialis_L: 0.1 + 0.08 * k,
                obliques_L: 0.12 + 0.12 * k, obliques_R: 0.08 + 0.08 * k, erectors_L: 0.1 + 0.06 * k,
                glute_med_L: 0.12, glute_med_R: 0.12, quads_vl_L: 0.06, quads_vl_R: 0.06,
                forearm_flex_R: 0.28, biceps_short_R: 0.08, biceps_long_R: 0.08, lats_R: 0.08 + 0.06 * k,
            };
        },
        focus: [
            ['delt_side_L', 'Side delt', 'Lifts the arm out to the side – the target'],
            ['supraspinatus_L', 'Supraspinatus', 'Rotator cuff, deep: starts the raise and keeps the joint centred'],
            ['delt_front_L', 'Front delt', 'Helps, as the arm rises slightly in front of the body'],
            ['serratus_L', 'Serratus anterior', 'Turns the shoulder blade up past about 30°'],
            ['traps_upper_L', 'Upper traps', 'Turns the shoulder blade too – a shrug overworks them'],
            ['forearm_flex_L', 'Grip', 'Holds the handle'],
        ],
    };
}

/** Direction between unit vectors a and b at t (great-circle). */
function slerpDir(a, b, t) {
    const dot = Math.min(1, Math.max(-1, a.dot(b)));
    const w = Math.acos(dot);
    if (w < 1e-4) return a.clone();
    return a.clone().multiplyScalar(Math.sin((1 - t) * w) / Math.sin(w)).addScaledVector(b, Math.sin(t * w) / Math.sin(w));
}
const toArr = (v) => [v.x, v.y, v.z];

/* ── Preacher curl ────────────────────────────────────────────────── */

/**
 * Seated at a Scott bench, leaning into it, the backs of the upper arms flat down the 55° pad (shoulders flexed about
 * 60° and rolled forward, which slackens the biceps' long head a little and leaves more of the work to the brachialis
 * and the short head). EZ bar, hands semi-supinated on its angled grips, wrists straight, upper arms parallel so the
 * grip width stays fixed. The forearm moves from almost straight (15°) to just short of vertical (128°): the load's
 * lever arm is longest with the forearm level, so the work peaks low in the curl and fades near the top.
 *
 * The options place the lifter against the bench; their defaults were fitted against the skinned body (both builds)
 * so the arms, chest and seat press into the upholstery by 1–2 cm and nothing passes through the frame.
 */
export function preacherCurl({ lean = [15, 5, 4], tTop = 0.155, padThick = 0.06, seatY = 0.543, armV = 35, clav = [-4, 12], rootZ = -0.08 } = {}) {
    const BASE = {
        root: { p: [0, 0.668, rootZ], r: [lean[0], 0, 0] }, spine: [lean[1], 0, 0], chest: [lean[2], 0, 0], neck: [-12, 0, 0],
        legs: { plant: { at: [0.165, 0, 0.3], yaw: 10 } },
    };
    const trunk = lean[0] + lean[1] + lean[2];
    // Upper arms 35° off vertical, down the 55° pad, parallel to each other.
    const arm = (c) => ({ sh: [trunk + armV, 0, 0], el: mix(15, 128, c), sup: 72, wr: mix(0, 4, c), clav });
    const pose = ({ c }) => ({ ...BASE, arms: arm(c) });

    // The pad lies under the backs of the upper arms (its surface 5 cm under the humerus, so the arms bed into the
    // upholstery by about a centimetre). Its rounded top sits where the arm and the chest wall part far enough to hold
    // it: the shoulders roll forward onto the pad and the chest just meets its back (checked against the skinned body).
    const r0 = solve(pose({ c: 0 }));
    const sh = r0.points.shoulderL, el = r0.frames.foreArmL.p;
    const dir = el.clone().sub(sh).normalize();
    const angle = Math.atan2(-dir.y, dir.z) / RAD;
    const n = new Vector3(0, Math.cos(angle * RAD), Math.sin(angle * RAD));
    const top = sh.clone().setX(0).addScaledVector(dir, tTop).addScaledVector(n, -0.05);
    const length = BODY.upperArm + 0.04 - tTop;

    const timeline = phases({ c: 0 }, [
        { label: 'Armpits over the pad, upper arms flat on it', dur: 0.8, effort: 0.35 },
        { label: 'Curl up – elbows stay on the pad', dur: 1.1, to: { c: 1 }, effort: 1 },
        { label: 'Squeeze, forearms just short of vertical', dur: 0.35, effort: 0.8 },
        { label: 'Lower slowly · 2–3 s to almost straight', dur: 2.6, to: { c: 0 }, effort: 0.6 },
    ], pose);

    // Elbow torque from the bar (half its weight per arm) and the forearm's own weight.
    const demand = (st, rig) => {
        let sum = 0;
        for (const s of ['L', 'R']) {
            const elbow = rig.frames['foreArm' + s].p;
            // The elbow flexes about the upper arm's −x (rig.js: qx(−el)) on both sides.
            const flex = new Vector3(-1, 0, 0).applyQuaternion(rig.frames['upperArm' + s].q);
            const fore = new Vector3(0, -0.11, 0).applyQuaternion(rig.frames['foreArm' + s].q).add(elbow);
            sum += jointDemand(elbow, flex, new Vector3(0, -8.75 * 9.81, 0), rig.points['grip' + s]);
            sum += jointDemand(elbow, flex, new Vector3(0, -1.5 * 9.81, 0), fore);
        }
        return Math.max(0, sum / 2);
    };
    let peak = null;
    const elbowAngle = (rig) => 180 - angleBetween(rig.frames.upperArmL.p.clone().sub(rig.frames.foreArmL.p), rig.points.gripL.clone().sub(rig.frames.foreArmL.p));

    return {
        engine: 2,
        cam: cam(-74, 7, [0, 0.9, 0.18], [1.5, 1.42]),
        props: () => [scottBench({ pad: { top: [top.y, top.z], angle, length, thick: padThick }, seatY, seatZ: -0.175 }), ezBar()],
        timeline,
        poster: 1.6,
        activation(st, rig, t) {
            peak ??= loopMax(timeline, demand);
            const D = Math.max(0, demand(st, rig) / peak);
            const ph = phase(timeline, t, elbowAngle, rig);
            const k = D * ph;
            const e = elbowAngle(rig);
            const out = {};
            for (const s of ['L', 'R']) {
                Object.assign(out, {
                    ['brachialis_' + s]: 0.95 * k,
                    ['biceps_short_' + s]: 0.88 * k,
                    ['biceps_long_' + s]: 0.76 * k,
                    ['brachioradialis_' + s]: k * (0.38 + 0.2 * ramp(e, 60, 105)),
                    ['pronator_' + s]: 0.25 * k,
                    ['forearm_flex_' + s]: 0.3 + 0.25 * k,
                    ['forearm_ext_' + s]: 0.16 + 0.06 * k,
                    ['triceps_long_' + s]: 0.06 + 0.06 * (1 - ramp(e, 15, 50)), ['triceps_lat_' + s]: 0.05, ['triceps_med_' + s]: 0.06,
                    ['delt_front_' + s]: 0.1 + 0.05 * k,
                    ['erectors_' + s]: 0.08,
                });
            }
            out.abs_L = out.abs_R = 0.06;
            return out;
        },
        focus: [
            ['brachialis_L', 'Brachialis', 'Bends the elbow – the workhorse of the preacher curl'],
            ['biceps_short_L', 'Biceps (short head)', 'Bends the elbow and turns the palm up'],
            ['biceps_long_L', 'Biceps (long head)', 'Slackened a little with the arm forward on the pad'],
            ['brachioradialis_L', 'Brachioradialis', 'Helps most through the middle of the curl'],
            ['forearm_flex_L', 'Grip', 'Holds the bar – keep the wrist straight'],
        ],
    };
}

export default {
    'cable-lateral-raise': cableLateralRaise,
    'preacher-curl': preacherCurl,
};
