/*
 * Bones of the 2.0 figure's skin: the rig's segments (rig.js) plus helpers that stop joints collapsing when they bend.
 *   shoulder / elbow / hip / knee   at the joint, turned half way between the two segments it joins
 *   twist1–3                        the forearm turned a third, two thirds and all of the way to the hand's roll, so
 *                                   supinating the hand turns the forearm gradually (the radius rolling over the ulna)
 */
import { Quaternion, Vector3 } from 'three';
import { BODY, solve } from '../rig.js';

/** Bind pose of the skin: standing, arms 30° out, thumbs forward, legs slightly apart. */
export const BIND = {
    root: { p: [0, BODY.hip, 0] },
    arms: { sh: [0, 30, 0], el: 0, sup: 0, wr: 0, clav: [0, 0] },
    legs: { hip: [0, 4, 0], knee: 0, ankle: 0 },
};

const Y = new Vector3(0, 1, 0);
const half = (a, b) => a.clone().slerp(b, 0.5);

/** Roll of q2 relative to q1 about q1's long (y) axis, in radians (swing–twist decomposition). */
function roll(q1, q2) {
    const r = q1.clone().invert().multiply(q2);
    return 2 * Math.atan2(r.y, r.w);
}

/** World frames { p, q } of every skin bone for a solved rig. */
export function boneFrames(rig) {
    const F = rig.frames;
    const out = {};
    for (const n of ['pelvis', 'spine', 'chest', 'neck', 'head']) out[n] = F[n];
    for (const s of ['L', 'R']) {
        for (const n of ['clav', 'upperArm', 'foreArm', 'hand', 'thigh', 'shin', 'foot', 'toe']) out[n + s] = F[n + s];
        out['shoulder' + s] = { p: F['upperArm' + s].p, q: half(F['clav' + s].q, F['upperArm' + s].q) };
        out['elbow' + s] = { p: F['foreArm' + s].p, q: half(F['upperArm' + s].q, F['foreArm' + s].q) };
        out['hip' + s] = { p: F['thigh' + s].p, q: half(F.pelvis.q, F['thigh' + s].q) };
        out['knee' + s] = { p: F['shin' + s].p, q: half(F['thigh' + s].q, F['shin' + s].q) };
        let tw = roll(F['foreArm' + s].q, F['hand' + s].q);
        if (tw > Math.PI) tw -= 2 * Math.PI;
        if (tw < -Math.PI) tw += 2 * Math.PI;
        for (let i = 1; i <= 3; i++) {
            out[`twist${i}${s}`] = { p: F['foreArm' + s].p, q: F['foreArm' + s].q.clone().multiply(new Quaternion().setFromAxisAngle(Y, (tw * i) / 3)) };
        }
    }
    return out;
}

let bind = null;
/** Bind-pose frames (cached). */
export function bindFrames() {
    return (bind ??= boneFrames(solve(BIND)));
}

/** Rest length of the forearm, used to spread its roll over the twist bones. */
export const FOREARM = BODY.foreArm;
