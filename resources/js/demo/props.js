/*
 * Equipment for the demos: shared materials, primitive shapes and the common pieces (barbells, dumbbells, benches,
 * cables …). A prop is { obj, update?(state, rig, t) }: `state` is the pose's `props` object, `rig` the solved skeleton.
 * Positions are world metres (y up, the figure faces +z).
 */
import { CylinderGeometry, Euler, Group, Matrix4, Mesh, MeshStandardMaterial, Quaternion, SphereGeometry, TorusGeometry, Vector3, BoxGeometry, CatmullRomCurve3, TubeGeometry } from 'three';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';
import { BODY } from './rig.js';

const RAD = Math.PI / 180;
const v3 = (a) => (a instanceof Vector3 ? a.clone() : new Vector3(a[0], a[1], a[2]));

export const PROP_PALETTES = {
    dark: { steel: '#8f969d', chrome: '#c4c9ce', iron: '#3d3d3f', pad: '#3a3a3c', rubber: '#2c2c2e', cable: '#1b1b1b', accent: '#e0312b', wood: '#8a6a4a', light: '#d9d9d9', band: '#e0312b', belt: '#2a2a2a' },
    light: { steel: '#6a7076', chrome: '#a7adb3', iron: '#2a2a2b', pad: '#252527', rubber: '#1f1f21', cable: '#151515', accent: '#cf1f1f', wood: '#9b7652', light: '#bdbdbd', band: '#cf1f1f', belt: '#3a3a3a' },
};

/** Shared materials, recoloured when the theme changes. */
export const M = {
    steel: new MeshStandardMaterial({ roughness: 0.38, metalness: 0.55 }),
    chrome: new MeshStandardMaterial({ roughness: 0.25, metalness: 0.8 }),
    iron: new MeshStandardMaterial({ roughness: 0.55, metalness: 0.35 }),
    pad: new MeshStandardMaterial({ roughness: 0.75, metalness: 0 }),
    rubber: new MeshStandardMaterial({ roughness: 0.85, metalness: 0 }),
    cable: new MeshStandardMaterial({ roughness: 0.5, metalness: 0.4 }),
    accent: new MeshStandardMaterial({ roughness: 0.5, metalness: 0.1 }),
    wood: new MeshStandardMaterial({ roughness: 0.7, metalness: 0 }),
    light: new MeshStandardMaterial({ roughness: 0.6, metalness: 0.1 }),
    band: new MeshStandardMaterial({ roughness: 0.6, metalness: 0 }),
    belt: new MeshStandardMaterial({ roughness: 0.9, metalness: 0 }),
};
export function setPropPalette(p) {
    for (const [k, m] of Object.entries(M)) m.color.set(p[k]);
}
setPropPalette(PROP_PALETTES.dark);

/* ── Primitives ───────────────────────────────────────────────────────── */

const q = (rot = [0, 0, 0]) => new Quaternion().setFromEuler(new Euler(rot[0] * RAD, rot[1] * RAD, rot[2] * RAD));

export function mesh(geo, mat, pos = [0, 0, 0], rot) {
    const m = new Mesh(geo, mat);
    m.position.copy(v3(pos));
    if (rot) m.quaternion.copy(q(rot));
    m.castShadow = true;
    m.receiveShadow = true;
    return m;
}
export const box = (size, pos, mat = M.steel, rot) => mesh(new BoxGeometry(...size), mat, pos, rot);
export const rbox = (size, pos, r = 0.02, mat = M.pad, rot) => mesh(new RoundedBoxGeometry(size[0], size[1], size[2], 3, Math.min(r, Math.min(...size) / 2 - 1e-4)), mat, pos, rot);
/** Cylinder along y (rotate with rot), or along 'x' / 'z'. */
export function cyl(r, h, pos, mat = M.steel, rot = [0, 0, 0], seg = 24) {
    const r2 = Array.isArray(r) ? r : [r, r];
    const rr = rot === 'x' ? [0, 0, 90] : rot === 'z' ? [90, 0, 0] : rot;
    return mesh(new CylinderGeometry(r2[0], r2[1], h, seg), mat, pos, rr);
}
export const sph = (r, pos, mat = M.steel) => mesh(new SphereGeometry(r, 20, 14), mat, pos);
export const torus = (r, tube, pos, mat = M.iron, rot) => mesh(new TorusGeometry(r, tube, 12, 32), mat, pos, rot);

/** Static rod between two points. */
export function rod(a, b, r = 0.02, mat = M.steel) {
    const A = v3(a), B = v3(b);
    const m = mesh(new CylinderGeometry(r, r, 1, 14), mat);
    placeRod(m, A, B);
    return m;
}
function placeRod(m, A, B) {
    const d = B.clone().sub(A);
    const len = Math.max(d.length(), 1e-5);
    m.position.copy(A).addScaledVector(d, 0.5);
    m.quaternion.setFromUnitVectors(new Vector3(0, 1, 0), d.divideScalar(len));
    m.scale.set(1, len, 1);
}
/** A rod whose ends move (cables, bands, chains). */
export function dynRod(r = 0.006, mat = M.cable) {
    const m = mesh(new CylinderGeometry(r, r, 1, 10), mat);
    m.castShadow = true;
    m.set = (a, b) => placeRod(m, v3(a), v3(b));
    return m;
}
/** A tube through moving points (ropes, bands that bend). */
export function dynTube(r = 0.02, mat = M.rubber, seg = 48) {
    const m = mesh(new TubeGeometry(new CatmullRomCurve3([new Vector3(), new Vector3(0, 0, 1)]), seg, r, 8), mat);
    m.set = (pts) => {
        m.geometry.dispose();
        m.geometry = new TubeGeometry(new CatmullRomCurve3(pts.map(v3)), seg, r, 8);
    };
    return m;
}
export const group = (...children) => {
    const g = new Group();
    for (const c of children.flat(Infinity)) if (c) g.add(c);
    return g;
};
/** Prop with no moving parts. */
export const fixed = (...children) => ({ obj: group(...children) });

/** Put obj at a rig frame (plus a local offset/rotation). */
export function attach(obj, frame, offset = [0, 0, 0], rot) {
    obj.matrixAutoUpdate = false;
    const pos = v3(offset).applyQuaternion(frame.q).add(frame.p);
    const quat = frame.q.clone();
    if (rot) quat.multiply(q(rot));
    obj.matrix.compose(pos, quat, new Vector3(1, 1, 1));
    obj.matrixWorldNeedsUpdate = true;
}
/** Put obj at a position with its local x axis along `axis`. */
export function placeAlong(obj, pos, axis) {
    obj.matrixAutoUpdate = false;
    const quat = new Quaternion().setFromUnitVectors(new Vector3(1, 0, 0), v3(axis).normalize());
    obj.matrix.compose(v3(pos), quat, new Vector3(1, 1, 1));
    obj.matrixWorldNeedsUpdate = true;
}

/* ── Free weights ─────────────────────────────────────────────────────── */

/** Weight plates on a sleeve along x, from `x0` outward (dir ±1). */
function plates(n, x0, dir, r = 0.225, t = 0.045) {
    const out = [];
    let x = x0;
    for (let i = 0; i < n; i++) {
        const rr = i === 0 ? r : r * (0.78 - 0.1 * (i - 1));
        out.push(cyl(rr, t, [x + dir * t / 2, 0, 0], M.iron, 'x', 40));
        out.push(cyl(rr * 0.25, t + 0.004, [x + dir * t / 2, 0, 0], M.steel, 'x'));
        x += dir * (t + 0.004);
    }
    out.push(cyl(0.032, 0.04, [x + dir * 0.02, 0, 0], M.chrome, 'x'));
    return out;
}

/** Olympic barbell along x. Follows state[key] (centre), a point on a body segment (on: [frame, [x, y, z]]) or the hands. */
export function barbell({ plates: n = 1, r = 0.225, len = 2.2, key = 'bar', follow = false, on = null } = {}) {
    const half = len / 2, inner = 0.65;
    const obj = group(
        cyl(0.014, inner * 2, [0, 0, 0], M.chrome, 'x'),
        cyl(0.027, 0.03, [inner + 0.015, 0, 0], M.chrome, 'x'), cyl(0.027, 0.03, [-inner - 0.015, 0, 0], M.chrome, 'x'),
        cyl(0.024, half - inner - 0.03, [(half + inner + 0.03) / 2, 0, 0], M.chrome, 'x'),
        cyl(0.024, half - inner - 0.03, [-(half + inner + 0.03) / 2, 0, 0], M.chrome, 'x'),
        n > 0 ? plates(n, inner + 0.035, 1, r) : [], n > 0 ? plates(n, -inner - 0.035, -1, r) : [],
    );
    return { obj, update: barUpdate(obj, key, follow, on) };
}
function barUpdate(obj, key, follow, on = null) {
    return (state, rig) => {
        if (on) {
            const f = rig.frames[on[0]];
            placeAlong(obj, v3(on[1]).applyQuaternion(f.q).add(f.p), new Vector3(1, 0, 0).applyQuaternion(f.q));
        } else if (follow || !state[key]) {
            const a = rig.points.gripL, b = rig.points.gripR;
            placeAlong(obj, a.clone().add(b).multiplyScalar(0.5), a.clone().sub(b));
        } else {
            const tilt = state[key + 'Tilt'] ?? 0;
            placeAlong(obj, state[key], [Math.cos(tilt * RAD), Math.sin(tilt * RAD), 0]);
        }
    };
}

/** EZ curl bar: shorter, with the cambered grip. */
export function ezBar({ plates: n = 1, key = 'bar', follow = true } = {}) {
    const bends = [[-0.3, 0, 0], [-0.2, 0, 0], [-0.15, 0, 0.025], [-0.08, 0, -0.012], [0.08, 0, -0.012], [0.15, 0, 0.025], [0.2, 0, 0], [0.3, 0, 0]];
    const shaft = [];
    for (let i = 0; i < bends.length - 1; i++) shaft.push(rod(bends[i], bends[i + 1], 0.0135, M.chrome));
    const obj = group(
        shaft,
        cyl(0.027, 0.03, [0.315, 0, 0], M.chrome, 'x'), cyl(0.027, 0.03, [-0.315, 0, 0], M.chrome, 'x'),
        cyl(0.024, 0.26, [0.46, 0, 0], M.chrome, 'x'), cyl(0.024, 0.26, [-0.46, 0, 0], M.chrome, 'x'),
        plates(n, 0.335, 1, 0.16, 0.03), plates(n, -0.335, -1, 0.16, 0.03),
    );
    return { obj, update: barUpdate(obj, key, follow) };
}

/** Hexagonal trap bar: handles at the hands, frame around the lifter (x across, z front-back). */
export function trapBar() {
    const w = 0.33, d = 0.3, hy = 0.035;
    const hex = [[-w, 0, -0.12], [-w + 0.07, 0, -d], [w - 0.07, 0, -d], [w, 0, -0.12], [w, 0, 0.12], [w - 0.07, 0, d], [-w + 0.07, 0, d], [-w, 0, 0.12]];
    const parts = [];
    for (let i = 0; i < hex.length; i++) parts.push(rod(hex[i], hex[(i + 1) % hex.length], 0.017, M.steel));
    for (const s of [1, -1]) {
        parts.push(rod([s * w, 0, -0.07], [s * w, hy, -0.07], 0.013, M.steel), rod([s * w, 0, 0.07], [s * w, hy, 0.07], 0.013, M.steel));
        parts.push(cyl(0.017, 0.15, [s * w, hy, 0], M.chrome, 'z'));
        parts.push(cyl(0.024, 0.36, [s * (w + 0.18), 0, 0], M.chrome, 'x'));
        parts.push(...plates(1, s * (w + 0.06), s, 0.225).map((m) => m));
    }
    const obj = group(parts);
    return {
        obj, update(state, rig) {
            const a = rig.points.gripL, b = rig.points.gripR;
            const c = a.clone().add(b).multiplyScalar(0.5);
            c.y -= hy;
            placeAlong(obj, c, a.clone().sub(b).setY(0));
        },
    };
}

/** A dumbbell in one hand (side 'L' or 'R'); its handle runs through the fist. */
export function dumbbell(side, { r = 0.062, w = 0.36 } = {}) {
    const head = (z) => [cyl(r, 0.07, [0, 0, z], M.iron, 'z', 8), cyl(r * 0.55, 0.075, [0, 0, z], M.steel, 'z', 16)];
    const obj = group(cyl(0.016, w - 0.14, [0, 0, 0], M.chrome, 'z'), head(w / 2 - 0.035), head(-w / 2 + 0.035));
    return { obj, update: (state, rig) => { if (state['db' + side] === false) { obj.visible = false; return; } obj.visible = true; attach(obj, rig.frames['hand' + side], [0, -BODY.grip, 0]); } };
}
/** Both hands. */
export const dumbbells = (opts) => [dumbbell('L', opts), dumbbell('R', opts)];

/** A dumbbell held upright by one end, cupped in both hands (goblet). */
export function gobletDumbbell({ r = 0.07, w = 0.38 } = {}) {
    const head = (y) => [cyl(r, 0.08, [0, y, 0], M.iron, [0, 0, 0], 8), cyl(r * 0.55, 0.085, [0, y, 0], M.steel)];
    const obj = group(cyl(0.017, w - 0.16, [0, 0, 0], M.chrome), head(w / 2 - 0.04), head(-w / 2 + 0.04));
    return {
        obj, update(state, rig) {
            const c = rig.points.gripL.clone().add(rig.points.gripR).multiplyScalar(0.5);
            // The top bell sits in the palms.
            obj.matrixAutoUpdate = false;
            obj.matrix.compose(c.add(new Vector3(0, -(w / 2 - 0.04), 0.02)), new Quaternion(), new Vector3(1, 1, 1));
            obj.matrixWorldNeedsUpdate = true;
        },
    };
}

/** Kettlebell by its handle: in one hand ('L'/'R') or both ('both'). The bell hangs along the forearm line. */
export function kettlebell(side = 'both', { r = 0.1 } = {}) {
    const obj = group(
        sph(r, [0, -0.1 - r * 0.85, 0], M.iron),
        cyl([r * 0.6, r * 0.7], 0.03, [0, -0.1 - r * 1.75, 0], M.iron),
        torus(0.075, 0.013, [0, -0.04, 0], M.iron, [90, 0, 0]),
    );
    obj.children[2].scale.set(1, 1, 1);
    obj.children[2].rotation.set(0, Math.PI / 2, 0);
    return {
        obj, update(state, rig) {
            if (side === 'both') {
                const fL = rig.frames.handL, fR = rig.frames.handR;
                const p = rig.points.gripL.clone().add(rig.points.gripR).multiplyScalar(0.5);
                const down = new Vector3(0, -1, 0).applyQuaternion(fL.q).add(new Vector3(0, -1, 0).applyQuaternion(fR.q)).normalize();
                const across = rig.points.gripL.clone().sub(rig.points.gripR).normalize();
                const zz = new Vector3().crossVectors(across, down.clone().negate()).normalize();
                const yy = down.clone().negate();
                const xx = new Vector3().crossVectors(yy, zz);
                obj.matrixAutoUpdate = false;
                obj.matrix.makeBasis(xx, yy, zz).setPosition(p.add(down.clone().multiplyScalar(-0.035)));
                obj.matrixWorldNeedsUpdate = true;
            } else attach(obj, rig.frames['hand' + side], [0, -BODY.grip + 0.04, 0], [0, 90, 0]);
        },
    };
}

/* ── Benches, boxes, racks ────────────────────────────────────────────── */

/**
 * Bench along z: seat from z0 to z1 at height h. incline (°) raises a back pad hinged at `hinge` (z) toward -z
 * (the lifter's head end); decline is not used.
 */
export function bench({ z0 = -0.6, z1 = 0.6, h = 0.44, w = 0.3, incline = 0, hinge = null, seat = 0, x = 0 } = {}) {
    const parts = [];
    const pad = 0.07;
    if (incline > 0) {
        const hz = hinge ?? z0 + 0.45;
        parts.push(rbox([w, pad, z1 - hz], [x, h - pad / 2, (z1 + hz) / 2], 0.025, M.pad, [-seat, 0, 0]));
        const back = 0.85;
        const ang = incline * RAD;
        const c = [x, h - pad / 2 + Math.sin(ang) * back / 2, hz - Math.cos(ang) * back / 2];
        parts.push(rbox([w, pad, back], c, 0.025, M.pad, [incline, 0, 0]));
        parts.push(rod([x, 0.06, hz - 0.1], [x, h - 0.08, hz], 0.03, M.steel));
        parts.push(rod([x, 0.06, hz - 0.45], [x, h - 0.1 + Math.sin(ang) * 0.35, hz - Math.cos(ang) * 0.35], 0.025, M.steel));
        parts.push(rod([x, 0.04, Math.min(z0, hz - 0.6)], [x, 0.04, z1 - 0.05], 0.035, M.steel));
        parts.push(rod([x - 0.2, 0.03, z1 - 0.05], [x + 0.2, 0.03, z1 - 0.05], 0.03, M.steel));
        parts.push(rod([x - 0.2, 0.03, Math.min(z0, hz - 0.6)], [x + 0.2, 0.03, Math.min(z0, hz - 0.6)], 0.03, M.steel));
        parts.push(rod([x, 0.04, z1 - 0.1], [x, h - pad, z1 - 0.15], 0.03, M.steel));
    } else {
        parts.push(rbox([w, pad, z1 - z0], [x, h - pad / 2, (z0 + z1) / 2], 0.025, M.pad));
        for (const z of [z0 + 0.12, z1 - 0.12]) {
            parts.push(rod([x, 0.03, z], [x, h - pad, z], 0.03, M.steel));
            parts.push(rod([x - 0.2, 0.03, z], [x + 0.2, 0.03, z], 0.028, M.steel));
        }
        parts.push(rod([x, h - pad - 0.03, z0 + 0.12], [x, h - pad - 0.03, z1 - 0.12], 0.025, M.steel));
    }
    return fixed(parts);
}

/** Plyo box / step. */
export const step = ({ at = [0, 0, 0.5], w = 0.5, d = 0.4, h = 0.4, mat = M.wood } = {}) => fixed(rbox([w, h, d], [at[0], at[1] + h / 2, at[2]], 0.015, mat));

/** Two uprights of a power rack with J-hooks at `hookY`, behind the lifter (z) and safety arms. */
export function rack({ z = -0.25, w = 1.2, hookY = 1.35, safetyY = 0.6, depth = 0.6, h = 2.3 } = {}) {
    const parts = [];
    for (const x of [-w / 2, w / 2]) {
        for (const zz of [z, z + depth]) parts.push(box([0.075, h, 0.075], [x, h / 2, zz], M.steel));
        parts.push(box([0.06, 0.04, 0.11], [x, hookY, z + depth / 2 - 0.05], M.steel));
        parts.push(box([0.05, 0.05, depth + 0.3], [x, safetyY, z + depth / 2], M.steel));
    }
    parts.push(box([w, 0.06, 0.06], [0, h, z], M.steel), box([w, 0.06, 0.06], [0, h, z + depth], M.steel));
    return fixed(parts);
}

/* ── Cables ───────────────────────────────────────────────────────────── */

/**
 * Cable column with its pulley at `pulley` [x, y, z]. `end(rig, state)` gives where the cable ends (a handle, rope or
 * bar position). The stack's plates rise as the cable pays out (relative to `rest`, the shortest cable length).
 */
export function cableColumn({ pulley, end, rest = null, attachment = null, frameX = null, h = 2.2 } = {}) {
    const [px, py, pz] = pulley;
    const fx = frameX ?? px;
    const back = pz < 0 ? -1 : 1;
    const colZ = pz + back * 0.12;
    const parts = [
        box([0.09, h, 0.09], [fx, h / 2, colZ + back * 0.08], M.steel),
        box([0.5, 0.05, 0.4], [fx, 0.025, colZ + back * 0.15], M.steel),
        box([0.11, 0.14, 0.05], [px, py, pz + back * 0.035], M.steel),
        cyl(0.045, 0.03, [px, py, pz], M.chrome, 'x'),
    ];
    const stack = group();
    for (let i = 0; i < 10; i++) stack.add(box([0.26, 0.028, 0.12], [0, 0.03 + i * 0.03, 0], i === 0 ? M.accent : M.iron));
    stack.position.set(fx, 0.06, colZ + back * 0.35);
    const guide1 = box([0.012, 1.4, 0.012], [fx - 0.1, 0.75, colZ + back * 0.35], M.chrome);
    const guide2 = box([0.012, 1.4, 0.012], [fx + 0.1, 0.75, colZ + back * 0.35], M.chrome);
    const cable = dynRod(0.0055, M.cable);
    const obj = group(parts, stack, guide1, guide2, cable, attachment?.obj);
    let restLen = rest;
    return {
        obj, update(state, rig, t) {
            const e = v3(end(rig, state));
            cable.set([px, py, pz], e);
            const len = e.distanceTo(new Vector3(px, py, pz));
            restLen ??= len - 0.05;
            stack.position.y = 0.06 + Math.max(0, Math.min(0.5, (len - restLen) * 0.5));
            attachment?.update?.(state, rig, t);
        },
    };
}

/** D-handle in one hand. */
export function dHandle(side) {
    const obj = group(cyl(0.016, 0.12, [0, 0, 0], M.rubber, 'z'), rod([0, 0, 0.065], [0, 0.07, 0], 0.008, M.chrome), rod([0, 0, -0.065], [0, 0.07, 0], 0.008, M.chrome));
    return { obj, update: (s, rig) => attach(obj, rig.frames['hand' + side], [0, -BODY.grip, 0]) };
}
/** Where a D-handle's cable attaches. */
export const handleEnd = (side) => (rig) => {
    const f = rig.frames['hand' + side];
    return new Vector3(0, -BODY.grip + 0.07, 0).applyQuaternion(f.q).add(f.p);
};
/** Rope attachment: two strands from the cable end to each fist. */
export function rope({ toward = null, lift = 0.16 } = {}) {
    const a = dynRod(0.014, M.rubber), b = dynRod(0.014, M.rubber);
    const ka = sph(0.025, [0, 0, 0], M.rubber), kb = sph(0.025, [0, 0, 0], M.rubber);
    const obj = group(a, b, ka, kb);
    return {
        obj, update(state, rig) {
            const top = ropeEnd(rig, lift, toward);
            const L = rig.points.gripL.clone(), R = rig.points.gripR.clone();
            const dl = L.clone().sub(top).normalize().multiplyScalar(0.045), dr = R.clone().sub(top).normalize().multiplyScalar(0.045);
            a.set(top, L.clone().add(dl));
            b.set(top, R.clone().add(dr));
            ka.position.copy(L.clone().add(dl));
            kb.position.copy(R.clone().add(dr));
        },
    };
}
/** The rope's top: a little above the midpoint of the hands, toward the pulley. */
export const ropeEnd = (rig, lift = 0.16, toward = null) => {
    const m = rig.points.gripL.clone().add(rig.points.gripR).multiplyScalar(0.5);
    const sep = rig.points.gripL.distanceTo(rig.points.gripR);
    const up = toward ? v3(toward).sub(m).normalize() : new Vector3(0, 1, 0);
    return m.addScaledVector(up, Math.max(0.05, lift - sep * 0.25));
};
/** Straight or lat bar between the hands (cable attachment), length len, bent ends for a lat bar. */
export function cableBar({ len = 0.5, lat = false } = {}) {
    const parts = [cyl(0.014, len, [0, 0, 0], M.chrome, 'x')];
    if (lat) for (const s of [1, -1]) parts.push(rod([s * len / 2, 0, 0], [s * (len / 2 + 0.16), -0.06, 0], 0.014, M.chrome), cyl(0.018, 0.14, [s * (len / 2 + 0.1), -0.035, 0], M.rubber, [0, 0, s * 20]));
    const obj = group(parts);
    return { obj, update: barUpdate(obj, '_none', true) };
}
/** Midpoint of the hands (where a bar's cable attaches). */
export const handsMid = (rig, up = 0.02) => rig.points.gripL.clone().add(rig.points.gripR).multiplyScalar(0.5).add(new Vector3(0, up, 0));

/** Ankle strap cuff around a shin. */
export function ankleCuff(side) {
    const obj = group(cyl(0.05, 0.06, [0, 0, 0], M.rubber));
    return { obj, update: (s, rig) => attach(obj, rig.frames['shin' + side], [0, -BODY.shin + 0.06, 0]) };
}

/** Elastic band between two moving points, sagging a little when slack. */
export function band(a, b, { r = 0.009 } = {}) {
    const tube = dynTube(r, M.band, 24);
    return {
        obj: group(tube), update(state, rig) {
            const A = v3(a(rig, state)), B = v3(b(rig, state));
            const mid = A.clone().add(B).multiplyScalar(0.5);
            tube.set([A, mid, B]);
        },
    };
}

/* ── Machines ─────────────────────────────────────────────────────────── */

/** Machine seat (0.46 m) on a frame behind, with a back pad reclined `back`° or, facing the machine, a chest pad at [y, z]. */
export function machineSeat({ back = 6, chestPad = null } = {}) {
    const parts = [
        rbox([0.44, 0.08, 0.42], [0, 0.42, 0.06], 0.03, M.pad),
        box([0.08, 0.38, 0.08], [0, 0.19, 0.0], M.steel), box([0.6, 0.05, 0.9], [0, 0.025, -0.15], M.steel),
    ];
    if (chestPad) {
        const [y, z] = chestPad;
        parts.push(rbox([0.36, 0.42, 0.08], [0, y, z], 0.03, M.pad), box([0.06, y, 0.06], [0, y / 2, z + 0.08], M.steel), box([0.6, 0.05, 0.5], [0, 0.025, z + 0.1], M.steel));
    } else {
        parts.push(rbox([0.42, 0.72, 0.08], [0, 0.86, -0.19], 0.03, M.pad, [-back, 0, 0]), box([0.1, 1.7, 0.1], [0, 0.85, -0.42], M.steel), box([0.06, 0.9, 0.06], [0, 0.85, -0.26], M.steel));
    }
    return fixed(parts);
}

/** Machine handles in the fists, each on a lever arm to a pivot at `pivot` (mirrored for the right). */
export function leverHandles(pivot, { axis = 'y' } = {}) {
    const rot = axis === 'x' ? 'x' : axis === 'z' ? 'z' : [0, 0, 0];
    const leverL = dynRod(0.024, M.steel), leverR = dynRod(0.024, M.steel);
    const hL = cyl(0.021, 0.15, [0, 0, 0], M.rubber, rot), hR = cyl(0.021, 0.15, [0, 0, 0], M.rubber, rot);
    const hubL = cyl(0.05, 0.08, pivot, M.steel, 'x'), hubR = cyl(0.05, 0.08, [-pivot[0], pivot[1], pivot[2]], M.steel, 'x');
    const off = axis === 'y' ? [0, 0.075, 0] : axis === 'z' ? [0, 0, 0.075] : [0.075, 0, 0];
    return moving((obj, st, rig) => {
        const L = rig.points.gripL, R = rig.points.gripR;
        hL.position.copy(L);
        hR.position.copy(R);
        leverL.set(pivot, L.clone().add(new Vector3(...off)));
        leverR.set([-pivot[0], pivot[1], pivot[2]], R.clone().add(new Vector3(-off[0], off[1], off[2])));
    }, leverL, leverR, hL, hR, hubL, hubR);
}

/* ── Bars and stations ────────────────────────────────────────────────── */

/** Pull-up bar along x at height y, with posts. */
export function pullupBar({ y = 2.25, z = 0, w = 1.3 } = {}) {
    return fixed(
        cyl(0.016, w, [0, y, z], M.chrome, 'x'),
        box([0.08, y + 0.15, 0.08], [w / 2, (y + 0.15) / 2, z - 0.05], M.steel),
        box([0.08, y + 0.15, 0.08], [-w / 2, (y + 0.15) / 2, z - 0.05], M.steel),
        box([w + 0.08, 0.08, 0.08], [0, y + 0.15, z - 0.05], M.steel),
    );
}

/** Parallel dip bars along z at height y. */
export function dipBars({ y = 1.35, x = 0.27, z0 = -0.35, z1 = 0.35 } = {}) {
    const parts = [];
    for (const s of [1, -1]) {
        parts.push(cyl(0.022, z1 - z0, [s * x, y, (z0 + z1) / 2], M.chrome, 'z'));
        parts.push(box([0.07, y, 0.07], [s * (x + 0.06), y / 2, z0 + 0.05], M.steel));
        parts.push(box([0.07, y, 0.07], [s * (x + 0.06), y / 2, z1 - 0.05], M.steel));
    }
    return fixed(parts);
}

/** A floor mat. */
export const mat = ({ at = [0, 0, 0], w = 0.7, d = 1.8 } = {}) => fixed(rbox([w, 0.012, d], [at[0], 0.006, at[2]], 0.005, M.rubber));

/** Floor markings across the walking line every `every` metres (shows travel when the camera follows). */
export function floorLines({ from = -4, to = 8, every = 0.4, w = 1.2 } = {}) {
    const parts = [];
    for (let z = from; z <= to + 1e-6; z += every) parts.push(box([w, 0.004, 0.025], [0, 0.002, z], M.light));
    return fixed(parts);
}

/** Parts that ride on a body segment (positions in that segment's frame): back pads, rollers on shins … */
export function follow(frame, ...children) {
    const obj = group(...children);
    return { obj, update: (s, rig) => attach(obj, rig.frames[frame]) };
}

/** Parts placed by the pose: update(obj, state, rig) positions them each frame. */
export function moving(update, ...children) {
    const obj = group(...children);
    return { obj, update: (s, rig, t) => update(obj, s, rig, t) };
}
