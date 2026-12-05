/*
 * Skeleton for the exercise demos: a 1.73 m figure, y up, facing +z, its left side at +x. Units are metres.
 *
 * solve(pose) turns a pose into a world frame { p, q } per body segment. Every segment's frame has its origin at the
 * joint it hangs from and, standing in the anatomical position (arms by the sides, thumbs forward), the same axes as
 * the world: x to the figure's left, y up, z forward. Limbs run down their frame's -y axis.
 *
 * A pose (angles in degrees, every key optional):
 *   root   { p: [x, y, z] pelvis (between the hip joints), r: [pitch, yaw, roll] }   pitch +90 = lying face down, -90 face up
 *   spine, chest, neck   [flex, bend, twist]       flex forward +, bend to the figure's left +, twist the top to its left +
 *   armL / armR / arms   { clav: [elevate, protract], sh: [flex, abd, rot], el, sup, wr, hand }
 *                        or { ik: { to, frame, pole, grip, palm, fingers }, clav, hand }
 *   legL / legR / legs   { hip: [flex, abd, rot], knee, ankle, toe }
 *                        or { plant: { at, yaw, pitch, heel, pole } }   foot on a surface: at = the point under the ankle
 *                        or { ik: { to, frame, pole }, foot: [pitch, yaw] | ankle }
 *   balance              { z, x, of: 'com' | [frame, [x, y, z]] }   slides the pelvis so that point sits over z (and x)
 *   anchor               { of: [frame, [x, y, z]], to: [x, y, z] }   moves the whole body so that point lands on `to`
 *
 * sh/hip: flex swings the limb forward, abd sideways (after flexion it swings it horizontally), rot = external rotation.
 * el and knee are bends; ankle is dorsiflexion (toes up +); sup is forearm supination (palm forward +); toe lifts the toes.
 * `arms` and `legs` apply to both sides, mirrored (x of targets and vectors negated for the right).
 * IK frames: 'world' (default), 'pelvis' or 'chest'. pole = direction the elbow or knee points; grip = axis the fist
 * closes around (e.g. a bar), palm = which way the palm should face; palm + fingers set an open hand flat on a surface.
 */
import { Matrix4, Quaternion, Vector3 } from 'three';

const RAD = Math.PI / 180;

export const BODY = {
    hipW: 0.088,
    lumbar: [0, 0.1, -0.025],
    abdomen: 0.19,
    sc: [0.02, 0.2, 0.035],
    clav: [0.155, 0.015, -0.045],
    neck: [0, 0.245, -0.01],
    head: [0, 0.07, 0.01],
    upperArm: 0.29,
    foreArm: 0.255,
    grip: 0.07,
    thigh: 0.435,
    shin: 0.425,
    ankleH: 0.075,
    heel: 0.06,
    ball: 0.145,
    toe: 0.065,
};
/** Pelvis height when standing straight. */
BODY.hip = BODY.ankleH + BODY.shin + BODY.thigh;
/** Toe joint in the foot's frame (a little above the sole, under the ball of the foot). */
BODY.toeJoint = [0, -BODY.ankleH + 0.025, BODY.ball];

const v3 = (a) => new Vector3(a[0], a[1], a[2]);
const qa = (axis, deg) => new Quaternion().setFromAxisAngle(axis, deg * RAD);
const X = new Vector3(1, 0, 0), Y = new Vector3(0, 1, 0), Z = new Vector3(0, 0, 1);
const qx = (d) => qa(X, d), qy = (d) => qa(Y, d), qz = (d) => qa(Z, d);
const mul = (...qs) => qs.reduce((a, b) => a.multiply(b), new Quaternion());

/** World point of a frame-local point. */
export const at = (f, local) => v3(local).applyQuaternion(f.q).add(f.p);
/** World direction of a frame-local direction. */
export const dir = (f, local) => v3(local).applyQuaternion(f.q);
const sub = (f, offset, q) => ({ p: at(f, offset), q: f.q.clone().multiply(q) });

const rSpine = ([flex = 0, bend = 0, twist = 0] = []) => mul(qx(flex), qz(-bend), qy(twist));
const rLimb = ([flex = 0, abd = 0, rot = 0] = [], s) => mul(qx(-flex), qz(s * abd), qy(s * rot));
const rRoot = ([pitch = 0, yaw = 0, roll = 0] = []) => mul(qy(yaw), qx(pitch), qz(roll));
const rClav = ([elev = 0, protract = 0] = [], s) => mul(qy(-s * protract), qz(s * elev));

/** Quaternion whose local -y runs along `down` and whose local z leans toward `zHint`. */
function frameAlong(down, zHint) {
    const y = down.clone().normalize().negate();
    const z = zHint.clone().sub(y.clone().multiplyScalar(zHint.dot(y)));
    if (z.lengthSq() < 1e-10) z.copy(Math.abs(y.z) < 0.9 ? Z : X).sub(y.clone().multiplyScalar((Math.abs(y.z) < 0.9 ? Z : X).dot(y)));
    z.normalize();
    const x = new Vector3().crossVectors(y, z);
    return new Quaternion().setFromRotationMatrix(new Matrix4().makeBasis(x, y, z));
}

/** Two-bone IK: where the middle joint goes so the chain root → end reaches the target, bending toward the pole. */
function twoBone(a, b, root, target, pole) {
    const d = target.clone().sub(root);
    let len = d.length();
    const reach = a + b - 1e-4;
    const short = len > reach + 0.005 ? len - reach : 0;
    len = Math.min(Math.max(len, Math.abs(a - b) + 1e-3), reach);
    const u = len > 1e-6 ? d.normalize() : Y.clone().negate();
    const n = pole.clone().sub(u.clone().multiplyScalar(pole.dot(u)));
    if (n.lengthSq() < 1e-8) n.copy(Math.abs(u.z) < 0.9 ? Z : X);
    n.normalize();
    const cosA = Math.min(1, Math.max(-1, (a * a + len * len - b * b) / (2 * a * len)));
    const mid = root.clone().addScaledVector(u, a * cosA).addScaledVector(n, a * Math.sqrt(1 - cosA * cosA));
    const end = root.clone().addScaledVector(u, len);
    const d1 = mid.clone().sub(root).normalize(), d2 = end.clone().sub(mid).normalize();
    return { mid, end, n, bend: Math.acos(Math.min(1, Math.max(-1, d1.dot(d2)))) / RAD, d1, short };
}

/** Mirror a side-specific spec for the right side (negates x of every vector it contains). */
const mirrorVec = (a) => (Array.isArray(a) && a.length === 3 && a.every((n) => typeof n === 'number') ? [-a[0], a[1], a[2]] : a);
function mirrorSpec(spec) {
    if (!spec || typeof spec !== 'object' || Array.isArray(spec)) return spec;
    const out = {};
    for (const [k, v] of Object.entries(spec)) {
        if (['to', 'pole', 'grip', 'palm', 'fingers', 'at'].includes(k)) out[k] = mirrorVec(v);
        else if (v && typeof v === 'object' && !Array.isArray(v)) out[k] = mirrorSpec(v);
        else out[k] = v;
    }
    return out;
}

const SEG_MASS = { head: 0.081, chest: 0.216, spine: 0.139, pelvis: 0.142, upperArm: 0.028, foreArm: 0.022, thigh: 0.1, shin: 0.0465, foot: 0.0145 };

/**
 * @returns {{ frames: Record<string, {p: Vector3, q: Quaternion}>, points: Record<string, Vector3>, warnings: string[] }}
 */
export function solve(pose) {
    const armL = pose.armL ?? pose.arms ?? {}, armR = pose.armR ?? mirrorSpec(pose.arms) ?? {};
    const legL = pose.legL ?? pose.legs ?? {}, legR = pose.legR ?? mirrorSpec(pose.legs) ?? {};
    const rootQ = rRoot(pose.root?.r);
    const rootP = v3(pose.root?.p ?? [0, BODY.hip, 0]);

    let out = build(rootP);
    if (pose.anchor) {
        for (let i = 0; i < 2; i++) {
            rootP.add(v3(pose.anchor.to).sub(at(out.frames[pose.anchor.of[0]], pose.anchor.of[1])));
            out = build(rootP);
        }
    }
    const bal = pose.balance;
    if (bal) {
        for (let i = 0; i < 3; i++) {
            const p = bal.of && bal.of !== 'com' ? at(out.frames[bal.of[0]], bal.of[1]) : out.points.com;
            if (bal.z !== undefined) rootP.z += bal.z - p.z;
            if (bal.x !== undefined) rootP.x += bal.x - p.x;
            out = build(rootP);
        }
    }
    return out;

    function build(rp) {
        const frames = {}, points = {}, warnings = [];
        const pelvis = frames.pelvis = { p: rp.clone(), q: rootQ.clone() };
        const spine = frames.spine = sub(pelvis, BODY.lumbar, rSpine(pose.spine));
        const chest = frames.chest = sub(spine, [0, BODY.abdomen, 0], rSpine(pose.chest));
        const half = (pose.neck ?? [0, 0, 0]).map((a) => a / 2);
        frames.neck = sub(chest, BODY.neck, rSpine(half));
        frames.head = sub(frames.neck, BODY.head, rSpine(half));

        const frameOf = (name) => (name && name !== 'world' ? frames[name] : null);
        const toWorld = (p, frame) => (frameOf(frame) ? at(frameOf(frame), p) : v3(p));
        const dirWorld = (d, frame) => (frameOf(frame) ? dir(frameOf(frame), d) : v3(d)).normalize();

        for (const [s, spec, side] of [[1, armL, 'L'], [-1, armR, 'R']]) {
            const clav = frames['clav' + side] = sub(chest, [s * BODY.sc[0], BODY.sc[1], BODY.sc[2]], rClav(spec.clav, s));
            const shoulder = at(clav, [s * BODY.clav[0], BODY.clav[1], BODY.clav[2]]);
            let upper, fore, hand;
            if (spec.ik) {
                const ik = spec.ik;
                const target = toWorld(ik.to, ik.frame);
                const pole = ik.pole ? dirWorld(ik.pole, ik.frame) : dir(chest, [s * 0.35, -0.25, -1]).normalize();
                const flat = ik.palm && ik.fingers;
                let handQ = null, wrist = target, L2 = BODY.foreArm + BODY.grip;
                if (flat) {
                    const palm = dirWorld(ik.palm, ik.frame), fingers = dirWorld(ik.fingers, ik.frame);
                    const x = palm.clone().multiplyScalar(-s);
                    const y = fingers.clone().negate();
                    y.sub(x.clone().multiplyScalar(y.dot(x))).normalize();
                    handQ = new Quaternion().setFromRotationMatrix(new Matrix4().makeBasis(x, y, new Vector3().crossVectors(x, y)));
                    // The palm rests on the target; the hand's centre sits half its thickness above it.
                    const centre = target.clone().addScaledVector(palm, -0.014);
                    wrist = centre.sub(new Vector3(0, -0.075, 0).applyQuaternion(handQ));
                    L2 = BODY.foreArm;
                }
                const sol = twoBone(BODY.upperArm, L2, shoulder, wrist, pole);
                if (sol.short > 0.01) warnings.push(`arm${side} short by ${sol.short.toFixed(3)} m`);
                const uq = frameAlong(sol.d1, sol.n.clone().negate());
                upper = { p: shoulder, q: uq };
                fore = sub(upper, [0, -BODY.upperArm, 0], qx(-sol.bend));
                if (handQ) hand = { p: at(fore, [0, -BODY.foreArm, 0]), q: handQ };
                else {
                    hand = sub(fore, [0, -BODY.foreArm, 0], qy(s * (spec.sup ?? 0)));
                    if (ik.grip) hand.q = gripTwist(hand.q, dirWorld(ik.grip, ik.frame), ik.palm ? dirWorld(ik.palm, ik.frame) : null, s);
                }
            } else {
                upper = { p: shoulder, q: chest.q.clone().multiply(rLimb(spec.sh, s)) };
                fore = sub(upper, [0, -BODY.upperArm, 0], qx(-(spec.el ?? 0)));
                hand = sub(fore, [0, -BODY.foreArm, 0], mul(qy(s * (spec.sup ?? 0)), qx(-(spec.wr ?? 0))));
            }
            frames['upperArm' + side] = upper;
            frames['foreArm' + side] = fore;
            frames['hand' + side] = hand;
            hand.shape = spec.hand ?? (spec.ik?.palm && spec.ik?.fingers ? 'flat' : 'fist');
            points['grip' + side] = at(hand, [0, -BODY.grip, 0]);
            points['gripAxis' + side] = dir(hand, [0, 0, 1]);
            points['shoulder' + side] = shoulder;
        }

        for (const [s, spec, side] of [[1, legL, 'L'], [-1, legR, 'R']]) {
            const hip = at(pelvis, [s * BODY.hipW, 0, 0]);
            let thigh, shin, foot, toe;
            if (spec.plant || spec.ik) {
                let ankle, footQ, soleQ = null, pole;
                if (spec.plant) {
                    const pl = spec.plant;
                    soleQ = mul(qy(pl.dir ?? 0), qx(-(pl.pitch ?? 0)), qy(s * (pl.yaw ?? 0)), qz(s * (pl.roll ?? 0)));
                    footQ = soleQ.clone().multiply(qx(pl.heel ?? 0));
                    const ball = v3(pl.at).add(new Vector3(0, 0, BODY.ball).applyQuaternion(soleQ));
                    ankle = ball.clone().add(new Vector3(0, BODY.ankleH, -BODY.ball).applyQuaternion(footQ));
                    pole = pl.pole ? dirWorld(pl.pole, pl.frame) : new Vector3(s * 0.15, 0, 1).applyQuaternion(soleQ).normalize();
                } else {
                    const ik = spec.ik;
                    ankle = toWorld(ik.to, ik.frame);
                    pole = ik.pole ? dirWorld(ik.pole, ik.frame) : dir(pelvis, [s * 0.15, 0, 1]).normalize();
                }
                const sol = twoBone(BODY.thigh, BODY.shin, hip, ankle, pole);
                if (sol.short > 0.01) warnings.push(`leg${side} short by ${sol.short.toFixed(3)} m`);
                thigh = { p: hip, q: frameAlong(sol.d1, sol.n) };
                shin = sub(thigh, [0, -BODY.thigh, 0], qx(sol.bend));
                if (!footQ) {
                    const f = spec.foot;
                    footQ = Array.isArray(f) ? mul(qy(s * (f[1] ?? 0)), qx(-(f[0] ?? 0))) : shin.q.clone().multiply(qx(-(spec.ankle ?? 0)));
                }
                foot = { p: at(shin, [0, -BODY.shin, 0]), q: footQ };
                toe = soleQ ? { p: at(foot, BODY.toeJoint), q: soleQ.clone() } : sub(foot, BODY.toeJoint, qx(-(spec.toe ?? 0)));
            } else {
                thigh = { p: hip, q: pelvis.q.clone().multiply(rLimb(spec.hip, s)) };
                shin = sub(thigh, [0, -BODY.thigh, 0], qx(spec.knee ?? 0));
                foot = sub(shin, [0, -BODY.shin, 0], qx(-(spec.ankle ?? 0)));
                toe = sub(foot, BODY.toeJoint, qx(-(spec.toe ?? 0)));
            }
            frames['thigh' + side] = thigh;
            frames['shin' + side] = shin;
            frames['foot' + side] = foot;
            frames['toe' + side] = toe;
            points['ankle' + side] = foot.p.clone();
            points['knee' + side] = shin.p.clone();
            points['heel' + side] = at(foot, [0, -BODY.ankleH, -BODY.heel]);
            points['ball' + side] = at(foot, [0, -BODY.ankleH, BODY.ball]);
        }

        // Approximate centre of mass from segment midpoints.
        const com = new Vector3();
        const add = (p, m) => com.addScaledVector(p, m);
        add(at(frames.head, [0, 0.08, 0.01]), SEG_MASS.head);
        add(at(chest, [0, 0.13, 0]), SEG_MASS.chest);
        add(at(spine, [0, 0.09, 0]), SEG_MASS.spine);
        add(at(pelvis, [0, 0.02, -0.01]), SEG_MASS.pelvis);
        for (const side of ['L', 'R']) {
            add(at(frames['upperArm' + side], [0, -BODY.upperArm / 2, 0]), SEG_MASS.upperArm);
            add(at(frames['foreArm' + side], [0, -BODY.foreArm * 0.6, 0]), SEG_MASS.foreArm);
            add(at(frames['thigh' + side], [0, -BODY.thigh * 0.43, 0]), SEG_MASS.thigh);
            add(at(frames['shin' + side], [0, -BODY.shin * 0.43, 0]), SEG_MASS.shin);
            add(at(frames['foot' + side], [0, -0.04, 0.05]), SEG_MASS.foot);
        }
        points.com = com.divideScalar(1.006);
        points.head = at(frames.head, [0, 0.1, 0.01]);
        return { frames, points, warnings };
    }
}

/** Turns a fist about the forearm so it closes around `axis`; `palm` picks which way the palm faces. */
function gripTwist(q, axis, palm, s) {
    const y = new Vector3(0, 1, 0).applyQuaternion(q);
    const g = axis.clone().sub(y.clone().multiplyScalar(axis.dot(y)));
    if (g.lengthSq() < 1e-8) return q;
    g.normalize();
    const pick = (z) => {
        const x = new Vector3().crossVectors(y, z);
        return { z, x, palmDir: x.clone().multiplyScalar(-s) };
    };
    let c = pick(g);
    const cur = new Vector3(0, 0, 1).applyQuaternion(q);
    const alt = pick(g.clone().negate());
    if (palm ? alt.palmDir.dot(palm) > c.palmDir.dot(palm) : alt.z.dot(cur) > c.z.dot(cur)) c = alt;
    return new Quaternion().setFromRotationMatrix(new Matrix4().makeBasis(c.x, y, c.z));
}
