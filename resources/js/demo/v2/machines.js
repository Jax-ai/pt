/*
 * Equipment for the 2.0 demos, modelled on commercial selectorised and free-weight lines (Technogym-style: light
 * metallic frames, graphite shrouds, dark upholstery and yellow for everything the user adjusts – pins, levers and
 * pop-pins). No branding. Parts that move are driven by the pose: the swivel pulley turns to the cable, the selected
 * plates rise as the cable pays out (2:1), the bar follows the hands.
 *
 * A machine is a prop { obj, update(state, rig, t), colliders(): [...] }: colliders are world-space shapes the
 * collision check (tools only) tests the skinned body against – { kind: 'box', c, h, q? } | { kind: 'cyl', a, b, r }
 * (segment with radius) | { kind: 'disc', a, b, r } (flat-ended cylinder) – with soft: true for upholstery the body
 * may press into a little.
 */
import { BoxGeometry, CylinderGeometry, Group, Mesh, MeshStandardMaterial, Quaternion, TorusGeometry, Vector3 } from 'three';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';
import { BODY } from '../rig.js';

const RAD = Math.PI / 180;
const v3 = (a) => (a instanceof Vector3 ? a.clone() : new Vector3(a[0], a[1], a[2]));

export const PALETTES = {
    dark: { frame: '#b4b8bd', graphite: '#3a3d42', shroud: '#2b2d31', pad: '#2c2c2f', yellow: '#f2c200', rubber: '#1a1a1c', chrome: '#e3e5e8', iron: '#45474b', cable: '#101012', mark: '#d9dadc', window: '#141517' },
    light: { frame: '#9ea3a9', graphite: '#33363b', shroud: '#26282c', pad: '#242427', yellow: '#e8b400', rubber: '#141416', chrome: '#d6d9dc', iron: '#3c3e42', cable: '#0c0c0d', mark: '#f2f2f2', window: '#101113' },
};

/** Materials shared by every 2.0 machine, recoloured with the theme. */
export const MAT = {
    frame: new MeshStandardMaterial({ metalness: 0.65, roughness: 0.32 }),
    graphite: new MeshStandardMaterial({ metalness: 0.35, roughness: 0.42 }),
    shroud: new MeshStandardMaterial({ metalness: 0.1, roughness: 0.55 }),
    pad: new MeshStandardMaterial({ metalness: 0, roughness: 0.82 }),
    yellow: new MeshStandardMaterial({ metalness: 0.05, roughness: 0.4 }),
    rubber: new MeshStandardMaterial({ metalness: 0, roughness: 0.9 }),
    chrome: new MeshStandardMaterial({ metalness: 1, roughness: 0.16 }),
    iron: new MeshStandardMaterial({ metalness: 0.45, roughness: 0.48 }),
    cable: new MeshStandardMaterial({ metalness: 0.35, roughness: 0.45 }),
    mark: new MeshStandardMaterial({ metalness: 0, roughness: 0.6 }),
    window: new MeshStandardMaterial({ metalness: 0, roughness: 0.3, transparent: true, opacity: 0.22 }),
};
export function setMachinePalette(p) {
    for (const [k, m] of Object.entries(MAT)) m.color.set(p[k]);
}
setMachinePalette(PALETTES.dark);

/* ── Shapes ───────────────────────────────────────────────────────── */

function place(m, pos, rot) {
    m.position.copy(v3(pos));
    if (rot) m.rotation.set(rot[0] * RAD, rot[1] * RAD, rot[2] * RAD);
    m.castShadow = true;
    m.receiveShadow = true;
    return m;
}
const box = (size, pos, mat, rot, r = 0) => place(new Mesh(r > 0 ? new RoundedBoxGeometry(size[0], size[1], size[2], 3, Math.min(r, Math.min(...size) / 2 - 1e-4)) : new BoxGeometry(...size), mat), pos, rot);
/** Cylinder along y, or 'x' / 'z'. */
function cyl(r, h, pos, mat, axis = 'y', seg = 28) {
    const m = new Mesh(new CylinderGeometry(r, r, h, seg), mat);
    place(m, pos, axis === 'x' ? [0, 0, 90] : axis === 'z' ? [90, 0, 0] : null);
    return m;
}
const group = (...xs) => {
    const g = new Group();
    for (const x of xs.flat(Infinity)) if (x) g.add(x);
    return g;
};
/** A rod whose ends are set each frame (cables). */
function cableRod(r = 0.0032) {
    const m = new Mesh(new CylinderGeometry(r, r, 1, 8), MAT.cable);
    m.castShadow = true;
    m.set = (a, b) => {
        const A = v3(a), d = v3(b).sub(A);
        const len = Math.max(d.length(), 1e-5);
        m.position.copy(A).addScaledVector(d, 0.5);
        m.quaternion.setFromUnitVectors(new Vector3(0, 1, 0), d.divideScalar(len));
        m.scale.set(1, len, 1);
    };
    return m;
}
const boxCol = (c, h, soft = false) => ({ kind: 'box', c: v3(c), h: v3(h), soft });
const cylCol = (a, b, r, soft = false) => ({ kind: 'cyl', a: v3(a), b: v3(b), r, soft });
/** Flat-ended cylinder (plates, bars): distance is exact, unlike the rounded ends of cylCol. */
const discCol = (a, b, r) => ({ kind: 'disc', a: v3(a), b: v3(b), r });

/* ── D-handle ─────────────────────────────────────────────────────── */

/** Single D-handle: rubber grip along local z, a steel stirrup up to the ring the snap hook clips into (local +y). */
function dHandleMesh() {
    const grip = cyl(0.016, 0.118, [0, 0, 0], MAT.rubber, 'z');
    const stirrup = [
        cyl(0.0055, 0.09, [0, 0.035, 0.064], MAT.chrome, 'y'), cyl(0.0055, 0.09, [0, 0.035, -0.064], MAT.chrome, 'y'),
        cyl(0.0055, 0.128, [0, 0.08, 0], MAT.chrome, 'z'),
    ];
    const ring = new Mesh(new TorusGeometry(0.014, 0.004, 8, 20), MAT.chrome);
    ring.position.set(0, 0.095, 0);
    ring.rotation.set(0, Math.PI / 2, 0);
    const hook = new Mesh(new TorusGeometry(0.016, 0.0045, 8, 20), MAT.chrome);
    hook.position.set(0, 0.118, 0);
    return group(grip, stirrup, ring, hook);
}
/** Where the cable meets a D-handle held in a hand frame, and the handle's pose: grip through the fist, stirrup toward `toward`. */
function holdHandle(obj, hand, toward) {
    const grip = new Vector3(0, -BODY.grip, 0).applyQuaternion(hand.q).add(hand.p);
    const gz = new Vector3(0, 0, 1).applyQuaternion(hand.q);
    const up = v3(toward).sub(grip);
    up.addScaledVector(gz, -up.dot(gz)).normalize();
    const x = new Vector3().crossVectors(up, gz);
    obj.matrixAutoUpdate = false;
    obj.matrix.makeBasis(x, up, gz).setPosition(grip);
    obj.matrixWorldNeedsUpdate = true;
    return grip.addScaledVector(up, 0.134);
}

/* ── Dual adjustable pulley ───────────────────────────────────────── */

/**
 * Dual adjustable pulley (cable station): two pulley columns `span` apart, each with its own shrouded weight stack,
 * joined at the top by the frame and a pull-up bar. The working column is the right-hand one at world x = colX (the
 * lifter stands beside it, the other column is at colX + span):
 *   height   its carriage, 0–1 over the 36 positions (0 = lowest)
 *   hand     the hand holding its D-handle ('L' or 'R')
 *   plates   how many plates the selector pin lifts
 * Each column has a grab handle on its inner side for the free hand.
 */
export function dualPulley({ colX = -0.5, colZ = 0, span = 1.6, height = 0, hand = 'L', plates = 3 } = {}) {
    const H = 2.3, colTop = 2.1;
    const cols = [colX, colX + span];
    // Each stack stands just outboard of and behind its column, so the lifter never hides the one that is working.
    const towerZ = colZ - 0.46;
    const towerX = (x, s) => x - s * 0.2;
    const parts = [];
    const colliders = [];
    // Base: a rail under each column back past its tower, a rear cross member, rubber feet.
    for (const x of cols) {
        parts.push(box([0.09, 0.06, 0.74], [x, 0.03, colZ - 0.3], MAT.frame, null, 0.01));
        parts.push(box([0.12, 0.012, 0.12], [x, 0.006, colZ + 0.02], MAT.rubber));
        colliders.push(boxCol([x, 0.03, colZ - 0.3], [0.045, 0.03, 0.37]));
    }
    parts.push(box([span + 0.6, 0.06, 0.1], [colX + span / 2, 0.03, towerZ - 0.2], MAT.frame, null, 0.01));
    // Top frame: beams from the columns back over the towers, cross beam, pull-up bar between the columns.
    for (const x of cols) parts.push(box([0.09, 0.09, 0.56], [x, H - 0.045, colZ - 0.24], MAT.frame, null, 0.012));
    parts.push(box([span + 0.6, 0.09, 0.09], [colX + span / 2, H - 0.045, towerZ - 0.08], MAT.frame, null, 0.012));
    parts.push(box([span + 0.09, 0.08, 0.08], [colX + span / 2, H - 0.04, colZ - 0.02], MAT.frame, null, 0.012));
    parts.push(cyl(0.016, span - 0.12, [colX + span / 2, H - 0.16, colZ + 0.06], MAT.chrome, 'x'));
    for (const s of [-1, 1]) {
        parts.push(cyl(0.021, 0.2, [colX + span / 2 + s * 0.52, H - 0.16, colZ + 0.06], MAT.rubber, 'x'));
        parts.push(box([0.03, 0.12, 0.05], [colX + span / 2 + s * (span / 2 - 0.08), H - 0.11, colZ + 0.03], MAT.frame, null, 0.008));
    }

    // Columns: an upright with the carriage track (a dark slot with the 36 position marks) on its front face.
    const carriages = [];
    for (const [i, x] of cols.entries()) {
        const s = i === 0 ? 1 : -1;
        parts.push(box([0.09, colTop, 0.09], [x, colTop / 2 + 0.06, colZ], MAT.frame, null, 0.014));
        parts.push(box([0.034, colTop - 0.2, 0.006], [x, colTop / 2 + 0.06, colZ + 0.046], MAT.graphite));
        for (let n = 0; n < 36; n++) {
            const y = 0.2 + n * 0.05;
            parts.push(box([n % 5 === 0 ? 0.022 : 0.012, 0.004, 0.002], [x + s * 0.03, y, colZ + 0.047], MAT.mark));
        }
        colliders.push(boxCol([x, colTop / 2 + 0.06, colZ], [0.045, colTop / 2, 0.045]));
        // Grab handle on the column's inner side, for the free hand.
        const gx = x + s * 0.105;
        parts.push(cyl(0.016, 0.34, [gx, 1.17, colZ], MAT.rubber));
        parts.push(box([0.07, 0.03, 0.03], [x + s * 0.07, 1.0, colZ], MAT.frame, null, 0.006), box([0.07, 0.03, 0.03], [x + s * 0.07, 1.34, colZ], MAT.frame, null, 0.006));
        colliders.push(cylCol([gx, 1.0, colZ], [gx, 1.34, colZ], 0.016));
        // Carriage: rides the column, yellow adjustment lever, and the swivel pulley in front.
        const car = new Group();
        car.add(box([0.13, 0.2, 0.1], [0, 0, 0.065], MAT.graphite, null, 0.018));
        car.add(box([0.11, 0.022, 0.028], [0, 0.11, 0.1], MAT.yellow, null, 0.008));
        car.add(cyl(0.012, 0.05, [s * 0.075, 0.07, 0.07], MAT.yellow, 'x'));
        car.add(cyl(0.017, 0.03, [s * 0.1, 0.07, 0.07], MAT.yellow, 'x'));
        const swivel = new Group();
        swivel.add(cyl(0.014, 0.05, [0, 0.0, 0], MAT.chrome));
        const fork = new Group();
        fork.add(box([0.006, 0.11, 0.1], [0.017, -0.03, 0.04], MAT.graphite, null, 0.003), box([0.006, 0.11, 0.1], [-0.017, -0.03, 0.04], MAT.graphite, null, 0.003));
        const sheave = cyl(0.045, 0.022, [0, -0.05, 0.05], MAT.iron, 'x', 32);
        fork.add(sheave, cyl(0.012, 0.04, [0, -0.05, 0.05], MAT.chrome, 'x'));
        swivel.add(fork);
        swivel.position.set(0, -0.12, 0.1);
        car.add(swivel);
        const y = 0.27 + (i === 0 ? height : 0.62) * 1.65;
        car.position.set(x, y, colZ);
        parts.push(car);
        carriages.push({ car, swivel, x, y, s });
    }

    // Weight stacks: shroud with a window onto the plates, guide rods, the selector pin.
    const stacks = [];
    for (const [i, x] of cols.entries()) {
        const s = i === 0 ? 1 : -1;
        const tx = towerX(x, s);
        const w = 0.36, d = 0.28, h = 2.04;
        // Shroud panels around the window (front), sides, back.
        parts.push(box([w, h, 0.012], [tx, h / 2 + 0.06, towerZ - d / 2], MAT.shroud, null, 0.004));
        parts.push(box([0.012, h, d], [tx - w / 2, h / 2 + 0.06, towerZ], MAT.shroud, null, 0.004), box([0.012, h, d], [tx + w / 2, h / 2 + 0.06, towerZ], MAT.shroud, null, 0.004));
        parts.push(box([w, 0.2, 0.012], [tx, 0.16, towerZ + d / 2], MAT.shroud, null, 0.004), box([w, 0.5, 0.012], [tx, h + 0.06 - 0.25, towerZ + d / 2], MAT.shroud, null, 0.004));
        parts.push(box([0.05, h - 0.7, 0.012], [tx - w / 2 + 0.025, 0.26 + (h - 0.7) / 2, towerZ + d / 2], MAT.shroud), box([0.05, h - 0.7, 0.012], [tx + w / 2 - 0.025, 0.26 + (h - 0.7) / 2, towerZ + d / 2], MAT.shroud));
        parts.push(box([w - 0.1, h - 0.7, 0.004], [tx, 0.26 + (h - 0.7) / 2, towerZ + d / 2 + 0.004], MAT.window));
        parts.push(box([w + 0.02, 0.04, d + 0.02], [tx, h + 0.08, towerZ], MAT.frame, null, 0.01));
        colliders.push(boxCol([tx, h / 2 + 0.06, towerZ], [w / 2, h / 2, d / 2]));
        for (const gx of [-0.085, 0.085]) parts.push(cyl(0.009, h - 0.15, [tx + gx, h / 2 + 0.1, towerZ], MAT.chrome));
        // Plates: 16 × 5 kg; the top plate carries the selector stem.
        const rest = new Group(), lift = new Group();
        const n = 16, pitch = 0.031, y0 = 0.14;
        for (let k = 0; k < n; k++) {
            const plate = box([0.25, 0.028, 0.16], [0, y0 + (n - 1 - k) * pitch, 0], MAT.iron, null, 0.004);
            const label = box([0.04, 0.012, 0.002], [0.07, y0 + (n - 1 - k) * pitch, 0.081], MAT.mark);
            (k < (i === 0 ? plates : 2) ? lift : rest).add(plate, label);
        }
        const top = y0 + n * pitch;
        lift.add(box([0.25, 0.035, 0.16], [0, top + 0.005, 0], MAT.graphite, null, 0.006));
        lift.add(cyl(0.008, n * pitch, [0, top - (n * pitch) / 2, -0.03], MAT.chrome));
        // Selector pin under the last lifted plate: yellow knob out through the window.
        const pinY = y0 + (n - (i === 0 ? plates : 2)) * pitch;
        lift.add(cyl(0.005, 0.12, [0, pinY, 0.04], MAT.chrome, 'z'), cyl(0.016, 0.026, [0, pinY, 0.11], MAT.yellow, 'z'));
        const cable = cableRod(0.0032);
        const stack = group(rest, lift, cable);
        stack.position.set(tx, 0, towerZ);
        parts.push(stack);
        stacks.push({ lift, cable, top: top + 0.02, tx });
    }

    // Cables: active one from the pulley to the handle in the hand; the idle one hangs its handle.
    const active = carriages[0];
    const cableOut = cableRod(0.0034), cableIn = cableRod(0.0034);
    const handle = dHandleMesh();
    const idle = carriages[1];
    const idleCable = cableRod(0.0034);
    const idleHandle = dHandleMesh();
    parts.push(cableOut, cableIn, handle, idleCable, idleHandle);
    const sheaveWorld = (c) => {
        // The sheave's centre for the swivel's current heading.
        const yaw = c.swivel.rotation.y;
        return new Vector3(c.x + Math.sin(yaw) * 0.05, c.y - 0.12 - 0.05, c.car.position.z + 0.1 + Math.cos(yaw) * 0.05);
    };
    // Idle handle hanging straight down from its pulley.
    {
        idle.swivel.rotation.y = 0;
        const sc = sheaveWorld(idle);
        const exit = sc.clone().add(new Vector3(0, -0.045, 0));
        const ring = exit.clone().add(new Vector3(0, -0.16, 0));
        idleCable.set(exit, ring);
        idleHandle.matrixAutoUpdate = false;
        idleHandle.matrix.makeBasis(new Vector3(1, 0, 0), new Vector3(0, 1, 0), new Vector3(0, 0, 1)).setPosition(ring.clone().add(new Vector3(0, -0.134, 0)));
    }
    const obj = group(parts);
    let restLen = null, len = 0;
    let exitNow = new Vector3(), ringNow = new Vector3();
    return {
        obj,
        /** Sets the stack's rest from the start position: there the plates just leave the stack (the cable keeps tension). */
        calibrate(rig) {
            this.update({}, rig);
            restLen = len - 0.02;
            this.update({}, rig);
        },
        update(state, rig) {
            const handFrame = rig.frames['hand' + hand];
            // Swivel: the pulley turns to face the handle.
            const guess = new Vector3(0, -BODY.grip, 0).applyQuaternion(handFrame.q).add(handFrame.p);
            const sc0 = sheaveWorld(active);
            active.swivel.rotation.y = Math.atan2(guess.x - active.x, guess.z - (active.car.position.z + 0.1));
            const ring = holdHandle(handle, handFrame, sc0);
            const sc = sheaveWorld(active);
            // Cable leaves the sheave on the tangent that wraps under it, toward the handle.
            const yaw = active.swivel.rotation.y;
            const u = new Vector3(Math.sin(yaw), 0, Math.cos(yaw));
            const rel = ring.clone().sub(sc);
            const pu = rel.dot(u), pv = rel.y, dist = Math.hypot(pu, pv);
            const phi = Math.atan2(pv, pu) - Math.acos(Math.min(1, 0.045 / dist));
            const exit = sc.clone().addScaledVector(u, 0.045 * Math.cos(phi)).add(new Vector3(0, 0.045 * Math.sin(phi), 0));
            cableOut.set(exit, ring);
            const back = sc.clone().addScaledVector(u, -0.045);
            cableIn.set(back, back.clone().add(new Vector3(0, 0.13, 0)));
            exitNow = exit;
            ringNow = ring;
            // Stack: the selected plates rise half the cable paid out (2:1).
            len = exit.distanceTo(ring);
            const rise = restLen === null ? 0 : Math.max(0, Math.min(0.9, (len - restLen) / 2));
            const st = stacks[0];
            st.lift.position.y = rise;
            st.cable.set([0, st.top + rise, -0.03], [0, 2.02, -0.03]);
            stacks[1].cable.set([0, stacks[1].top, -0.03], [0, 2.02, -0.03]);
        },
        /** World shapes for the collision check (static frame plus the cable). */
        colliders() {
            return [...colliders, cylCol(exitNow, ringNow, 0.004)];
        },
    };
}

/* ── Scott (preacher) bench ───────────────────────────────────────── */

/**
 * Scott (preacher) bench: an angled arm pad with a rounded top roll on a post that rises between the lifter's knees,
 * and a height-adjustable seat. The pad is placed from the lifter's arms (see motions.js):
 *   pad    { top: [y, z] of the upper edge of its arm surface, angle: ° from horizontal, length, thick, width }
 *   seatY  height of the seat's top; seatZ its centre
 */
export function scottBench({ pad, seatY = 0.55, seatZ = -0.12 } = {}) {
    const parts = [], colliders = [];
    const a = pad.angle * RAD;
    const len = pad.length ?? 0.3, thick = pad.thick ?? 0.06, w = pad.width ?? 0.6, roll = thick * 0.55;
    // Pad slab: its arm surface runs down-forward from the top edge at `angle`; a rounded roll along the top edge.
    const down = new Vector3(0, -Math.sin(a), Math.cos(a));
    const normal = new Vector3(0, Math.cos(a), Math.sin(a));
    const topEdge = new Vector3(0, pad.top[0], pad.top[1]);
    const q = new Quaternion().setFromUnitVectors(new Vector3(0, 0, 1), down);
    const centre = topEdge.clone().addScaledVector(down, len / 2).addScaledVector(normal, -thick / 2);
    const slab = box([w, thick, len], centre, MAT.pad, null, 0.022);
    slab.quaternion.copy(q);
    const rollC = topEdge.clone().addScaledVector(normal, -roll).addScaledVector(down, roll * 0.4);
    const rollM = cyl(roll, w - 0.01, rollC, MAT.pad, 'x', 32);
    const board = box([w - 0.06, 0.012, len - 0.04], centre.clone().addScaledVector(normal, -thick / 2 - 0.006), MAT.graphite, null, 0.004);
    board.quaternion.copy(q);
    parts.push(slab, rollM, board);
    colliders.push({ kind: 'box', c: centre.clone(), h: new Vector3(w / 2, thick / 2, len / 2), q: q.clone(), soft: true });
    colliders.push(cylCol(rollC.clone().setX(-w / 2), rollC.clone().setX(w / 2), roll, true));
    // Support: a bracket under the lower half of the pad on a post that rises between the knees from the front of the base.
    const mount = centre.clone().addScaledVector(down, len * 0.18).addScaledVector(normal, -thick / 2 - 0.03);
    const baseFront = new Vector3(0, 0.05, mount.z + 0.1);
    parts.push(rodMesh(baseFront, mount, 0.03, MAT.frame));
    parts.push(box([0.16, 0.04, 0.12], mount.clone().addScaledVector(normal, 0.012), MAT.frame, null, 0.008));
    parts[parts.length - 1].quaternion.copy(q);
    colliders.push(cylCol(baseFront, mount, 0.03));
    // Seat on an adjustable post with a yellow pop-pin, and the base frame.
    parts.push(box([0.36, 0.07, 0.28], [0, seatY - 0.035, seatZ], MAT.pad, null, 0.032));
    parts.push(box([0.32, 0.015, 0.26], [0, seatY - 0.078, seatZ], MAT.graphite, null, 0.004));
    parts.push(box([0.06, seatY - 0.12, 0.06], [0, (seatY - 0.12) / 2 + 0.04, seatZ], MAT.frame, null, 0.008));
    parts.push(box([0.075, 0.16, 0.075], [0, 0.22, seatZ], MAT.frame, null, 0.008));
    parts.push(cyl(0.008, 0.05, [0, 0.32, seatZ + 0.05], MAT.chrome, 'z'), cyl(0.018, 0.03, [0, 0.32, seatZ + 0.08], MAT.yellow, 'z'));
    colliders.push(boxCol([0, seatY - 0.035, seatZ], [0.18, 0.035, 0.14], true));
    colliders.push(boxCol([0, (seatY - 0.12) / 2 + 0.04, seatZ], [0.03, (seatY - 0.12) / 2, 0.03]));
    const z0 = seatZ - 0.26, z1 = baseFront.z + 0.08;
    parts.push(box([0.07, 0.05, z1 - z0], [0, 0.025, (z0 + z1) / 2], MAT.frame, null, 0.008));
    // Wide rear foot; a narrow front foot that fits between the lifter's feet.
    for (const [z, half] of [[z0 + 0.035, 0.34], [z1 - 0.035, 0.1]]) {
        parts.push(box([half * 2, 0.05, 0.07], [0, 0.025, z], MAT.frame, null, 0.008));
        for (const s of [-1, 1]) parts.push(box([0.08, 0.012, 0.09], [s * (half - 0.03), 0.006, z], MAT.rubber));
        colliders.push(boxCol([0, 0.025, z], [half, 0.025, 0.035]));
    }
    colliders.push(boxCol([0, 0.025, (z0 + z1) / 2], [0.035, 0.025, (z1 - z0) / 2]));
    return { obj: group(parts), update() {}, colliders: () => colliders };
}

function rodMesh(a, b, r, mat) {
    const A = v3(a), d = v3(b).sub(A);
    const len = d.length();
    const m = new Mesh(new CylinderGeometry(r, r, len, 20), mat);
    m.position.copy(A).addScaledVector(d, 0.5);
    m.quaternion.setFromUnitVectors(new Vector3(0, 1, 0), d.normalize());
    m.castShadow = true;
    m.receiveShadow = true;
    return m;
}

/* ── EZ curl bar ──────────────────────────────────────────────────── */

/** Half of the EZ bar's shaft in its own frame (x along the bar, z the camber): centre → collar. */
const EZ = [[0, 0], [0.065, 0], [0.115, 0.024], [0.195, -0.006], [0.26, 0.012], [0.305, 0]];

/**
 * EZ curl bar (1.2 m, cambered grip) with a plate per side. It follows the hands: the angled grip sections lie through
 * the fists whatever the forearms' roll.
 */
export function ezBar({ plateR = 0.115, plateW = 0.028 } = {}) {
    const shaft = [];
    for (const s of [1, -1]) {
        for (let i = 0; i < EZ.length - 1; i++) shaft.push(rodMesh([s * EZ[i][0], 0, EZ[i][1]], [s * EZ[i + 1][0], 0, EZ[i + 1][1]], 0.0135, MAT.chrome));
        shaft.push(cyl(0.029, 0.022, [s * 0.316, 0, 0], MAT.chrome, 'x'));
        shaft.push(cyl(0.0255, 0.27, [s * 0.462, 0, 0], MAT.chrome, 'x'));
        shaft.push(cyl(plateR, plateW, [s * (0.335 + plateW / 2), 0, 0], MAT.iron, 'x', 40));
        shaft.push(cyl(plateR * 0.86, plateW + 0.004, [s * (0.335 + plateW / 2), 0, 0], MAT.iron, 'x', 40));
        shaft.push(cyl(0.04, plateW + 0.006, [s * (0.335 + plateW / 2), 0, 0], MAT.chrome, 'x'));
        shaft.push(cyl(0.034, 0.022, [s * (0.335 + plateW + 0.014), 0, 0], MAT.yellow, 'x'));
    }
    const obj = group(shaft);
    obj.matrixAutoUpdate = false;
    let frame = null;
    return {
        obj,
        update(state, rig) {
            const gL = rig.points.gripL, gR = rig.points.gripR;
            const X = gL.clone().sub(gR).normalize();
            // Camber plane: the hands' grip axes lean off the bar's line; the bar's z is that lean.
            const aL = rig.points.gripAxisL.clone(), aR = rig.points.gripAxisR.clone();
            if (aL.dot(X) < 0) aL.negate();
            if (aR.dot(X) < 0) aR.negate();
            const lean = aL.clone().sub(aR);
            let Z = lean.addScaledVector(X, -lean.dot(X));
            if (Z.lengthSq() < 1e-8) Z = new Vector3().crossVectors(X, new Vector3(0, 1, 0));
            Z.normalize();
            // Grip section's slope (EZ[2] → EZ[3]) must match the left hand's lean.
            if (aL.dot(Z) > 0) Z.negate();
            const Y = new Vector3().crossVectors(Z, X);
            const half = gL.distanceTo(gR) / 2;
            const zAt = (x) => {
                for (let i = 0; i < EZ.length - 1; i++) if (x <= EZ[i + 1][0]) return EZ[i][1] + ((EZ[i + 1][1] - EZ[i][1]) * (x - EZ[i][0])) / (EZ[i + 1][0] - EZ[i][0]);
                return 0;
            };
            const c = gL.clone().add(gR).multiplyScalar(0.5).addScaledVector(Z, -zAt(half));
            obj.matrix.makeBasis(X, Y, Z).setPosition(c);
            obj.matrixWorldNeedsUpdate = true;
            frame = { c, X, Y, Z };
        },
        /** Plates and the shaft between them (the grip sections run through the fists by design). */
        colliders() {
            if (!frame) return [];
            const at = (x) => frame.c.clone().addScaledVector(frame.X, x);
            const out = [];
            for (const s of [-1, 1]) {
                out.push(discCol(at(s * 0.335), at(s * (0.335 + plateW)), plateR));
                out.push(discCol(at(s * (0.335 + plateW)), at(s * 0.6), 0.026));
            }
            out.push(discCol(at(-0.065), at(0.065), 0.0135));
            return out;
        },
    };
}

