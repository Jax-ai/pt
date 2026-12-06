/*
 * Builds the 2.0 figure's meshes from its anatomy (anatomy.js): the shapes are placed in the bind pose (bones.js),
 * blended into one surface and meshed (sdf.js). Every vertex gets
 *   skinIndex / skinWeight   up to four bones, from the shapes it lies on and their ramps
 *   aMus / aMusW             the two muscles it belongs to and how much (0 between muscles, on tendons and bones)
 *   aInfo                    x = belly depth (m, how far it rises when the muscle shortens), y = fibre coordinate (m,
 *                            across the fibres), z = baked occlusion, w = bone/tendon tone
 *   aHair                    hair tone
 * Hands (fist and flat) and trainers are separate rigid meshes in their bone's frame.
 */
import { BufferAttribute, BufferGeometry, Euler, Matrix4, Quaternion, Vector3 } from 'three';
import { BODY } from '../rig.js';
import { anatomy, BONES, handShapes, MUSCLES, shoeShapes, SIDED } from './anatomy.js';
import { bindFrames, FOREARM } from './bones.js';
import { bakeOcclusion, basis, boundsOf, ellipsoid, roundBox, roundCone, sampleField, surfaceNets } from './sdf.js';

const RAD = Math.PI / 180;

/** Muscle ids for the shader: 0 = none, then every muscle per side. */
export const MUSCLE_IDS = {};
export const MUSCLE_KEYS = [null];
for (const key of Object.keys(MUSCLES)) {
    if (MUSCLES[key][2]) continue;
    for (const s of ['L', 'R']) {
        MUSCLE_IDS[key + '_' + s] = MUSCLE_KEYS.length;
        MUSCLE_KEYS.push(key + '_' + s);
    }
}

const v3 = (a) => new Vector3(a[0], a[1], a[2]);
const toArr = (v) => [v.x, v.y, v.z];

/** Places a spec (anatomy.js) for one side in the bind pose: an SDF primitive plus what the skin needs to know. */
function compile(spec, side, frames, rigid = false) {
    const s = side === 'R' ? -1 : 1;
    const bn = (b) => (SIDED.includes(b) ? b + (side ?? 'L') : b);
    const mv = (p) => [s * p[0], p[1], p[2]];
    const frame = (b) => {
        const f = frames[bn(b)];
        if (!f) throw new Error(`No bone ${bn(b)}`);
        return f;
    };
    const P = (b, p) => v3(mv(p)).applyQuaternion(frame(b).q).add(frame(b).p);
    const D = (b, d) => v3(mv(d)).applyQuaternion(frame(b).q).normalize();
    const axesFrom = (y, out) => {
        const z = out.clone().addScaledVector(y, -out.dot(y));
        if (z.lengthSq() < 1e-8) z.set(1, 0, 0).addScaledVector(y, -y.x);
        z.normalize();
        const x = new Vector3().crossVectors(y, z);
        return [x, y, z];
    };
    let prim, axes, centre, radii, t0, t1;
    if (spec.kind === 'ell' || spec.kind === 'box') {
        centre = P(spec.bone, spec.c);
        if (spec.rot || spec.kind === 'box') {
            const r = spec.rot ?? [0, 0, 0];
            const q = frame(spec.bone).q.clone().multiply(new Quaternion().setFromEuler(new Euler(r[0] * RAD, s * r[1] * RAD, s * r[2] * RAD)));
            const m = new Matrix4().makeRotationFromQuaternion(q).elements;
            axes = [new Vector3(m[0], m[1], m[2]), new Vector3(m[4], m[5], m[6]), new Vector3(m[8], m[9], m[10])];
        } else {
            const y = D(spec.bone, spec.axis ?? [0, 1, 0]);
            const out = D(spec.bone, spec.out ?? (Math.hypot(spec.c[0], spec.c[2]) > 1e-6 ? [spec.c[0], 0, spec.c[2]] : [0, 0, 1]));
            axes = axesFrom(y, out);
        }
        // Sink: push the shape into the body along its outward axis, so a thick shape shows only a cap of relief.
        if (spec.sink) centre.addScaledVector(axes[2], -spec.sink);
        const R = basis(toArr(axes[0]), toArr(axes[1]), toArr(axes[2]));
        if (spec.kind === 'box') {
            radii = spec.h;
            prim = roundBox(toArr(centre), R, spec.h, spec.r);
        } else {
            radii = spec.r;
            prim = ellipsoid(toArr(centre), R, spec.r);
        }
    } else if (spec.kind === 'belly') {
        const A = P(spec.a[0], spec.a[1]), B = P(spec.b[0], spec.b[1]);
        const y = A.clone().sub(B);
        const len = y.length();
        y.normalize();
        axes = axesFrom(y, D(spec.a[0], spec.out ?? [0, 0, 1]));
        centre = A.clone().add(B).multiplyScalar(0.5);
        if (spec.sink) centre.addScaledVector(axes[2], -spec.sink);
        radii = [spec.rx, (len / 2) * (spec.len ?? 1), spec.rz];
        prim = ellipsoid(toArr(centre), basis(...axes.map(toArr)), radii);
    } else {
        const A = P(spec.a[0], spec.a[1]), B = P(spec.b[0], spec.b[1]);
        prim = roundCone(toArr(A), toArr(B), spec.r1, spec.r2);
        t0 = A;
        t1 = B;
        const y = A.clone().sub(B).normalize();
        axes = axesFrom(y, Math.abs(y.z) < 0.9 ? new Vector3(0, 0, 1) : new Vector3(1, 0, 0));
        centre = A.clone().add(B).multiplyScalar(0.5);
        radii = [spec.r1, A.distanceTo(B) / 2, (spec.r1 + spec.r2) / 2];
    }
    prim.k = spec.k ?? 0.01;
    prim.sub = !!spec.sub;
    prim.sigma = spec.sigma ?? Math.max(0.007, 0.5 * prim.k);
    prim.side = spec.mid ? null : side;
    prim.muscle = spec.muscle ? MUSCLE_IDS[spec.muscle + '_' + (side ?? 'L')] : 0;
    prim.tone = spec.tone ?? null;
    prim.centre = centre;
    prim.axes = axes;
    prim.radii = radii;
    prim.cone = t0 ? [t0, t1] : null;
    // Ramp of bones along the shape.
    let ramp = spec.ramp;
    if (!ramp) {
        if (spec.kind === 'belly' || spec.kind === 'cone') ramp = spec.a[0] === spec.b[0] ? [[0, spec.a[0]]] : [[0.3, spec.a[0]], [0.7, spec.b[0]]];
        else ramp = [[0, spec.bone]];
    }
    prim.ramp = rigid ? [[0, 0]] : ramp.map(([t, b]) => [t, BONES.indexOf(bn(b))]);
    if (prim.ramp.some(([, i]) => i < 0)) throw new Error(`Bad ramp bone in ${JSON.stringify(spec)}`);
    return prim;
}

/** Places every shape of an anatomy for both sides. */
export function compileAll(specs, frames) {
    const out = [];
    for (const spec of specs) {
        if (spec.mid) out.push(compile(spec, null, frames));
        else for (const side of ['L', 'R']) out.push(compile(spec, side, frames));
    }
    return out;
}

/** Position along a shape: 0 at its top / origin end, 1 at the other. */
function along(p, x, y, z) {
    if (p.cone) {
        const [A, B] = p.cone;
        const dx = B.x - A.x, dy = B.y - A.y, dz = B.z - A.z;
        const l2 = dx * dx + dy * dy + dz * dz || 1;
        return Math.min(1, Math.max(0, ((x - A.x) * dx + (y - A.y) * dy + (z - A.z) * dz) / l2));
    }
    const ly = (x - p.centre.x) * p.axes[1].x + (y - p.centre.y) * p.axes[1].y + (z - p.centre.z) * p.axes[1].z;
    return Math.min(1, Math.max(0, (1 - ly / p.radii[1]) / 2));
}

const smooth = (u) => u * u * (3 - 2 * u);
function rampWeights(ramp, t, w, acc) {
    if (ramp.length === 1 || t <= ramp[0][0]) { acc[ramp[0][1]] += w; return; }
    const last = ramp[ramp.length - 1];
    if (t >= last[0]) { acc[last[1]] += w; return; }
    for (let i = 0; i < ramp.length - 1; i++) {
        const [ta, ba] = ramp[i], [tb, bb] = ramp[i + 1];
        if (t <= tb) {
            const u = smooth((t - ta) / Math.max(1e-6, tb - ta));
            acc[ba] += w * (1 - u);
            acc[bb] += w * u;
            return;
        }
    }
}

/** A simple spatial hash of primitives (by their bounds) so each vertex only tests the shapes near it. */
function primGrid(prims, cell, pad) {
    const map = new Map();
    const key = (i, j, k) => (i * 73856093) ^ (j * 19349663) ^ (k * 83492791);
    prims.forEach((p, n) => {
        const m = pad + p.sigma * 4;
        for (let i = Math.floor((p.min[0] - m) / cell); i <= Math.floor((p.max[0] + m) / cell); i++)
            for (let j = Math.floor((p.min[1] - m) / cell); j <= Math.floor((p.max[1] + m) / cell); j++)
                for (let k = Math.floor((p.min[2] - m) / cell); k <= Math.floor((p.max[2] + m) / cell); k++) {
                    const kk = key(i, j, k);
                    if (!map.has(kk)) map.set(kk, []);
                    map.get(kk).push(n);
                }
    });
    return (x, y, z) => map.get(key(Math.floor(x / cell), Math.floor(y / cell), Math.floor(z / cell))) ?? [];
}

/** Flips triangles whose winding disagrees with the field normals. */
function orient(positions, normals, index) {
    const a = new Vector3(), b = new Vector3(), c = new Vector3(), n = new Vector3();
    for (let i = 0; i < index.length; i += 3) {
        const i0 = index[i], i1 = index[i + 1], i2 = index[i + 2];
        a.fromArray(positions, i0 * 3);
        b.fromArray(positions, i1 * 3).sub(a);
        c.fromArray(positions, i2 * 3).sub(a);
        n.crossVectors(b, c);
        const dot = n.x * (normals[i0 * 3] + normals[i1 * 3] + normals[i2 * 3]) + n.y * (normals[i0 * 3 + 1] + normals[i1 * 3 + 1] + normals[i2 * 3 + 1]) + n.z * (normals[i0 * 3 + 2] + normals[i1 * 3 + 2] + normals[i2 * 3 + 2]);
        if (dot < 0) { index[i + 1] = i2; index[i + 2] = i1; }
    }
}

/** Meshes primitives: positions, normals, index and the field (for occlusion). */
function mesh(prims, h) {
    const { min, max } = boundsOf(prims, 0.03);
    const field = sampleField(prims, min, max, h);
    const net = surfaceNets(field);
    orient(net.positions, net.normals, net.index);
    return { ...net, field };
}

const cache = {};
const H = { body: 0.0062, hand: 0.003, shoe: 0.0045 };

/** The skinned body's vertex data for a build: typed arrays, so a worker can make them (see build.worker.js). */
export function bodyArrays(build = 'male', h = H.body) {
    const frames = bindFrames();
    const prims = compileAll(anatomy(build), frames);
    const { positions, normals, index, field } = mesh(prims, h);
    const nv = positions.length / 3;
    const ao = bakeOcclusion(field, positions, normals);

    const skinIndex = new Uint16Array(nv * 4), skinWeight = new Float32Array(nv * 4);
    const aMus = new Float32Array(nv * 2), aMusW = new Float32Array(nv * 2);
    const aInfo = new Float32Array(nv * 4), aHair = new Float32Array(nv);
    const near = primGrid(prims.filter((p) => !p.sub), 0.05, 0.01);
    const solid = prims.filter((p) => !p.sub);
    const acc = new Float64Array(BONES.length);
    const mus = new Float64Array(MUSCLE_KEYS.length);
    const foreBind = { L: frames.foreArmL, R: frames.foreArmR };
    const twistIdx = (s) => ['foreArm', 'twist1', 'twist2', 'twist3'].map((b) => BONES.indexOf(b + s));

    for (let v = 0; v < nv; v++) {
        const x = positions[v * 3], y = positions[v * 3 + 1], z = positions[v * 3 + 2];
        const cand = near(x, y, z).map((n) => solid[n]);
        // The shape the vertex lies on decides its side (so a thigh never takes weight from the other thigh).
        let best = null, bestD = Infinity;
        const ds = cand.map((p) => {
            const d = p.d(x, y, z);
            if (d < bestD) { bestD = d; best = p; }
            return d;
        });
        const side = best?.side ?? null;
        acc.fill(0);
        mus.fill(0);
        let tone = 0, hair = 0, tot = 0;
        let topMuscle = null, topMuscleD = Infinity;
        cand.forEach((p, i) => {
            const d = Math.max(0, ds[i]);
            if (!(p.side === null || p.side === side || side === null)) return;
            const w = Math.exp(-d / p.sigma);
            rampWeights(p.ramp, along(p, x, y, z), w, acc);
            const mw = Math.exp(-d / (p.tone === 'hair' ? 0.0012 : 0.0028));
            tot += mw;
            if (p.muscle) {
                mus[p.muscle] += mw;
                if (d < topMuscleD) { topMuscleD = d; topMuscle = p; }
            }
            if (p.tone === 'bone' || p.tone === 'tendon') tone += mw;
            if (p.tone === 'hair') hair += mw;
        });
        // Spread forearm weight over the twist bones by how far down the forearm the vertex is.
        for (const s of ['L', 'R']) {
            const [f0, f1, f2, f3] = twistIdx(s);
            const wf = acc[f0];
            if (wf <= 0) continue;
            const fb = foreBind[s];
            const local = new Vector3(x, y, z).sub(fb.p).applyQuaternion(fb.q.clone().invert());
            const u = Math.min(1, Math.max(0, -local.y / FOREARM)) * 3;
            acc[f0] = 0;
            const seg = Math.min(2, Math.floor(u)), fr = u - seg;
            const ids = [f0, f1, f2, f3];
            acc[ids[seg]] += wf * (1 - fr);
            acc[ids[seg + 1]] += wf * fr;
        }
        // Top four bones.
        const order = [...acc.keys()].filter((i) => acc[i] > 1e-5).sort((i, j) => acc[j] - acc[i]).slice(0, 4);
        const sum = order.reduce((s, i) => s + acc[i], 0) || 1;
        order.forEach((b, k) => {
            skinIndex[v * 4 + k] = b;
            skinWeight[v * 4 + k] = acc[b] / sum;
        });
        if (!order.length) { skinIndex[v * 4] = 0; skinWeight[v * 4] = 1; }
        // Top two muscles.
        const mo = [...mus.keys()].filter((i) => mus[i] > 0).sort((i, j) => mus[j] - mus[i]).slice(0, 2);
        mo.forEach((id, k) => {
            aMus[v * 2 + k] = id;
            aMusW[v * 2 + k] = Math.min(1, mus[id] / (tot || 1));
        });
        // Belly depth and fibre coordinate on the nearest muscle.
        if (topMuscle) {
            const p = topMuscle;
            const dx = x - p.centre.x, dy = y - p.centre.y, dz = z - p.centre.z;
            const lx = dx * p.axes[0].x + dy * p.axes[0].y + dz * p.axes[0].z;
            const ly = dx * p.axes[1].x + dy * p.axes[1].y + dz * p.axes[1].z;
            const lz = dx * p.axes[2].x + dy * p.axes[2].y + dz * p.axes[2].z;
            const t = p.cone ? along(p, x, y, z) * 2 - 1 : ly / p.radii[1];
            aInfo[v * 4] = Math.max(0, 1 - t * t) * Math.min(p.radii[0], p.radii[2]);
            aInfo[v * 4 + 1] = Math.atan2(lx / p.radii[0], lz / p.radii[2]) * (p.radii[0] + p.radii[2]) * 0.5 + p.muscle * 0.37;
        }
        aInfo[v * 4 + 2] = ao[v];
        aInfo[v * 4 + 3] = Math.min(1, tone / (tot || 1));
        aHair[v] = Math.min(1, hair / (tot || 1));
    }

    return { position: positions, normal: normals, skinIndex, skinWeight, aMus, aMusW, aInfo, aHair, index };
}

/** A rigid part (hand, shoe) in its bone's local frame: shapes are placed with the bone at the origin, unrotated. */
function rigidArrays(specs, side, h) {
    const ident = { p: new Vector3(), q: new Quaternion() };
    const frames = new Proxy({}, { get: () => ident });
    const prims = specs.map((s) => compile(s, side, frames, true));
    const { positions, normals, index, field } = mesh(prims, h);
    return { position: positions, normal: normals, aAO: bakeOcclusion(field, positions, normals), index };
}

const SIZES = { position: 3, normal: 3, skinIndex: 4, skinWeight: 4, aMus: 2, aMusW: 2, aInfo: 4, aHair: 1, aAO: 1 };
/** Geometry from vertex arrays (bodyArrays, partArrays). */
export function geometryFrom(arrays) {
    const g = new BufferGeometry();
    for (const [name, a] of Object.entries(arrays)) if (name !== 'index') g.setAttribute(name, new BufferAttribute(a, SIZES[name]));
    g.setIndex(new BufferAttribute(arrays.index, 1));
    g.computeBoundingSphere();
    return g;
}

/** Every rigid part's vertex data: hands (fist, flat) and trainers, both sides. */
export function partArrays() {
    const out = {};
    for (const side of ['L', 'R']) {
        for (const shape of ['fist', 'flat']) out[`hand-${shape}-${side}`] = rigidArrays(handShapes(shape), side, H.hand);
        for (const part of ['upper', 'sole', 'toe', 'toeSole']) out[`shoe-${part}-${side}`] = rigidArrays(shoeShapes(part, BODY.ankleH, BODY.toeJoint), side, H.shoe);
    }
    return out;
}

/** The skinned body geometry for a build (cached; built here if loadFigure has not already). */
export function bodyGeometry(build = 'male') {
    return (cache['body-' + build] ??= geometryFrom(bodyArrays(build)));
}
function part(key) {
    if (!cache[key]) for (const [k, a] of Object.entries(partArrays())) cache[k] ??= geometryFrom(a);
    return cache[key];
}
/** Hand geometry: shape 'fist' or 'flat', side 'L' or 'R'. */
export const handGeometry = (shape, side) => part(`hand-${shape}-${side}`);
/** Trainer geometry: part 'upper' | 'sole' (foot frame) or 'toe' | 'toeSole' (toe frame). */
export const shoeGeometry = (name, side) => part(`shoe-${name}-${side}`);

/** Whether a build's geometry is ready to use without building it here. */
export const figureReady = (build = 'male') => !!(cache['body-' + build] && cache['hand-fist-L']);

const loading = {};
/**
 * Builds a figure's geometry off the main thread (a worker meshes the anatomy; ~0.3–1 s), resolving when bodyGeometry,
 * handGeometry and shoeGeometry can return it at once. Falls back to building here if workers are unavailable.
 */
export function loadFigure(build = 'male') {
    if (figureReady(build)) return Promise.resolve();
    return (loading[build] ??= new Promise((resolve) => {
        const local = () => {
            bodyGeometry(build);
            part('hand-fist-L');
            resolve();
        };
        let worker;
        try {
            worker = new Worker(new URL('./build.worker.js', import.meta.url), { type: 'module' });
        } catch {
            return local();
        }
        worker.onmessage = ({ data }) => {
            cache['body-' + build] = geometryFrom(data.body);
            for (const [k, a] of Object.entries(data.parts)) cache[k] ??= geometryFrom(a);
            worker.terminate();
            resolve();
        };
        worker.onerror = () => {
            worker.terminate();
            local();
        };
        worker.postMessage({ build });
    }));
}
