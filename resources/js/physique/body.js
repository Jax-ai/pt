/*
 * Procedural anatomical body.
 *
 * 1. A smooth mannequin ("deep layer": skeleton, organs, deep muscles) is defined as a signed distance field built from
 *    ellipsoids and tapered capsules, sampled on a grid and meshed with surface nets.
 * 2. Each superficial muscle is a "pad": a centre line + width/thickness profile that is projected onto the mannequin
 *    surface so it hugs the body. Pads carry an anchor per vertex (the point on the body under it), so the shader can
 *    grow a muscle outward by its group's level without rebuilding geometry.
 *
 * Units are metres; y is up, +z is the front of the body, the figure is mirrored left/right (pads are written for x > 0).
 * Proportions are a 178 cm man in a relaxed A-pose. A female body is the same figure with each horizontal slice
 * rescaled by height (narrower shoulders, chest and waist; wider hips and upper thighs): the field is sampled through
 * the inverse of that warp and the pads are warped forward, so muscles still sit on the surface.
 */
import { BufferGeometry, CatmullRomCurve3, Float32BufferAttribute, Vector3 } from 'three';
import { MUSCLE_PADS } from './anatomy.js';

/* ── Signed distance field ─────────────────────────────────────────────── */

const ell = (c, r) => ({ t: 0, c, r });
const cap = (a, b, ra, rb) => ({ t: 1, a, b, ra, rb, ba: [b[0] - a[0], b[1] - a[1], b[2] - a[2]] });

// Deep layer. Written for x ≥ 0 and evaluated at |x| (the body is symmetric).
const PRIMS = [
    ell([0, 1.662, -0.004], [0.066, 0.088, 0.084]),      // cranium
    ell([0, 1.594, 0.032], [0.048, 0.052, 0.054]),        // face / jaw
    ell([0, 1.628, 0.083], [0.011, 0.02, 0.016]),         // nose
    ell([0.066, 1.638, -0.004], [0.01, 0.024, 0.014]),    // ear
    cap([0, 1.43, -0.012], [0, 1.585, -0.005], 0.05, 0.045), // neck
    ell([0, 1.305, -0.006], [0.13, 0.165, 0.088]),        // rib cage
    cap([0.02, 1.43, -0.02], [0.182, 1.44, -0.02], 0.052, 0.042), // shoulder girdle
    ell([0, 1.11, -0.004], [0.115, 0.15, 0.08]),          // abdomen
    ell([0, 0.95, -0.012], [0.124, 0.1, 0.088]),          // pelvis
    cap([0.2, 1.412, -0.012], [0.27, 1.135, -0.014], 0.033, 0.028), // upper arm
    cap([0.27, 1.135, -0.014], [0.332, 0.895, 0.018], 0.029, 0.019), // forearm
    ell([0.343, 0.84, 0.026], [0.016, 0.048, 0.038]),    // palm
    ell([0.351, 0.765, 0.032], [0.013, 0.045, 0.034]),   // fingers
    cap([0.088, 0.9, -0.004], [0.1, 0.505, 0.004], 0.062, 0.04),     // thigh
    cap([0.1, 0.505, 0.004], [0.106, 0.085, -0.02], 0.039, 0.024),   // shin
    cap([0.106, 0.05, -0.035], [0.12, 0.028, 0.12], 0.029, 0.02),    // foot
];

function sdPrim(p, x, y, z) {
    if (p.t === 0) {
        const dx = (x - p.c[0]) / p.r[0], dy = (y - p.c[1]) / p.r[1], dz = (z - p.c[2]) / p.r[2];
        const k0 = Math.hypot(dx, dy, dz);
        const k1 = Math.hypot(dx / p.r[0], dy / p.r[1], dz / p.r[2]);
        return k1 > 0 ? k0 * (k0 - 1) / k1 : -Math.min(...p.r);
    }
    const px = x - p.a[0], py = y - p.a[1], pz = z - p.a[2], [bx, by, bz] = p.ba;
    const h = Math.max(0, Math.min(1, (px * bx + py * by + pz * bz) / (bx * bx + by * by + bz * bz)));
    return Math.hypot(px - bx * h, py - by * h, pz - bz * h) - (p.ra + (p.rb - p.ra) * h);
}

const smin = (a, b, k) => { const h = Math.max(k - Math.abs(a - b), 0) / k; return Math.min(a, b) - h * h * k * 0.25; };

function sdBody(x, y, z) {
    x = Math.abs(x);
    let d = 1e9;
    for (let i = 0; i < PRIMS.length; i++) {
        // Hands and feet keep crisper joins.
        d = smin(d, sdPrim(PRIMS[i], x, y, z), i === 2 || i === 3 ? 0.008 : i >= 11 && i <= 12 ? 0.02 : i >= 11 ? 0.012 : 0.028);
    }
    return d;
}

/* ── Female proportions: x-scale by height ─────────────────────────────── */

/** [height, width factor] knots, smoothly interpolated: shoulders and waist narrower, hips and upper thighs wider. */
const FEMALE_WIDTH = [[0, 0.97], [0.5, 0.98], [0.76, 1.05], [0.93, 1.1], [1.08, 0.85], [1.3, 0.86], [1.44, 0.83], [1.56, 0.93], [1.8, 0.93]];

function widthFactor(knots, y) {
    if (!knots) return 1;
    if (y <= knots[0][0]) return knots[0][1];
    for (let i = 0; i < knots.length - 1; i++) {
        const [y0, a] = knots[i], [y1, b] = knots[i + 1];
        if (y <= y1) {
            const t = (y - y0) / (y1 - y0);
            return a + (b - a) * t * t * (3 - 2 * t);
        }
    }
    return knots[knots.length - 1][1];
}

/* ── Field on a grid (trilinear lookups for fast projection) ────────────── */

const H = 0.0085;
const MIN = [-0.4, -0.01, -0.165];
const MAX = [0.4, 1.78, 0.2];

class Field {
    constructor(widths = null) {
        this.nx = Math.ceil((MAX[0] - MIN[0]) / H) + 1;
        this.ny = Math.ceil((MAX[1] - MIN[1]) / H) + 1;
        this.nz = Math.ceil((MAX[2] - MIN[2]) / H) + 1;
        this.v = new Float32Array(this.nx * this.ny * this.nz);
        const half = Math.ceil(this.nx / 2);
        for (let i = 0; i < this.nx; i++) {
            const mirror = this.nx - 1 - i;
            for (let j = 0; j < this.ny; j++) {
                for (let k = 0; k < this.nz; k++) {
                    const idx = this.idx(i, j, k);
                    // Mirror the half we've already computed (the grid is symmetric around x = 0).
                    const y = MIN[1] + j * H;
                    this.v[idx] = i >= half && mirror < half ? this.v[this.idx(mirror, j, k)] : sdBody((MIN[0] + i * H) / widthFactor(widths, y), y, MIN[2] + k * H);
                }
            }
        }
    }

    idx(i, j, k) { return (i * this.ny + j) * this.nz + k; }

    sample(x, y, z) {
        const fx = Math.min(Math.max((x - MIN[0]) / H, 0), this.nx - 1.001);
        const fy = Math.min(Math.max((y - MIN[1]) / H, 0), this.ny - 1.001);
        const fz = Math.min(Math.max((z - MIN[2]) / H, 0), this.nz - 1.001);
        const i = Math.floor(fx), j = Math.floor(fy), k = Math.floor(fz);
        const tx = fx - i, ty = fy - j, tz = fz - k, v = this.v;
        const c = (a, b, t) => a + (b - a) * t;
        const i0 = this.idx(i, j, k), i1 = this.idx(i + 1, j, k), j1 = this.nz, k1 = 1;
        return c(
            c(c(v[i0], v[i0 + k1], tz), c(v[i0 + j1], v[i0 + j1 + k1], tz), ty),
            c(c(v[i1], v[i1 + k1], tz), c(v[i1 + j1], v[i1 + j1 + k1], tz), ty),
            tx,
        );
    }

    normal(x, y, z, out = new Vector3()) {
        const e = H * 0.75;
        return out.set(
            this.sample(x + e, y, z) - this.sample(x - e, y, z),
            this.sample(x, y + e, z) - this.sample(x, y - e, z),
            this.sample(x, y, z + e) - this.sample(x, y, z - e),
        ).normalize();
    }

    /** Move a point onto the surface along the gradient. */
    project(p, n = new Vector3()) {
        for (let it = 0; it < 6; it++) {
            const d = this.sample(p.x, p.y, p.z);
            this.normal(p.x, p.y, p.z, n);
            p.addScaledVector(n, -d);
            if (Math.abs(d) < 1e-4) break;
        }
        this.normal(p.x, p.y, p.z, n);
        return p;
    }
}

/* ── Surface nets mesh of the deep layer ──────────────────────────────── */

function surfaceNets(field) {
    const { nx, ny, nz, v } = field;
    const positions = [], normals = [], index = [];
    const cellVert = new Int32Array((nx - 1) * (ny - 1) * (nz - 1)).fill(-1);
    const cid = (i, j, k) => (i * (ny - 1) + j) * (nz - 1) + k;
    const corners = [[0, 0, 0], [1, 0, 0], [0, 1, 0], [1, 1, 0], [0, 0, 1], [1, 0, 1], [0, 1, 1], [1, 1, 1]];
    const edges = [[0, 1], [2, 3], [4, 5], [6, 7], [0, 2], [1, 3], [4, 6], [5, 7], [0, 4], [1, 5], [2, 6], [3, 7]];
    const n = new Vector3();
    const val = new Float32Array(8);

    for (let i = 0; i < nx - 1; i++) {
        for (let j = 0; j < ny - 1; j++) {
            for (let k = 0; k < nz - 1; k++) {
                let mask = 0;
                for (let c = 0; c < 8; c++) {
                    val[c] = v[field.idx(i + corners[c][0], j + corners[c][1], k + corners[c][2])];
                    if (val[c] < 0) mask |= 1 << c;
                }
                if (mask === 0 || mask === 255) continue;
                let sx = 0, sy = 0, sz = 0, cnt = 0;
                for (const [a, b] of edges) {
                    if ((val[a] < 0) === (val[b] < 0)) continue;
                    const t = val[a] / (val[a] - val[b]);
                    sx += corners[a][0] + (corners[b][0] - corners[a][0]) * t;
                    sy += corners[a][1] + (corners[b][1] - corners[a][1]) * t;
                    sz += corners[a][2] + (corners[b][2] - corners[a][2]) * t;
                    cnt++;
                }
                const x = MIN[0] + (i + sx / cnt) * H, y = MIN[1] + (j + sy / cnt) * H, z = MIN[2] + (k + sz / cnt) * H;
                cellVert[cid(i, j, k)] = positions.length / 3;
                positions.push(x, y, z);
                field.normal(x, y, z, n);
                normals.push(n.x, n.y, n.z);
            }
        }
    }

    // One quad per sign-changing grid edge, joining the four cells around it.
    for (let i = 1; i < nx - 1; i++) {
        for (let j = 1; j < ny - 1; j++) {
            for (let k = 1; k < nz - 1; k++) {
                const inside = v[field.idx(i, j, k)] < 0;
                const quad = (a, b, c, d, flip) => {
                    if (a < 0 || b < 0 || c < 0 || d < 0) return;
                    if (flip) index.push(a, c, b, a, d, c); else index.push(a, b, c, a, c, d);
                };
                if (inside !== (v[field.idx(i + 1, j, k)] < 0) && i < nx - 1) {
                    quad(cellVert[cid(i, j - 1, k - 1)], cellVert[cid(i, j, k - 1)], cellVert[cid(i, j, k)], cellVert[cid(i, j - 1, k)], !inside);
                }
                if (inside !== (v[field.idx(i, j + 1, k)] < 0)) {
                    quad(cellVert[cid(i - 1, j, k - 1)], cellVert[cid(i - 1, j, k)], cellVert[cid(i, j, k)], cellVert[cid(i, j, k - 1)], !inside);
                }
                if (inside !== (v[field.idx(i, j, k + 1)] < 0)) {
                    quad(cellVert[cid(i - 1, j - 1, k)], cellVert[cid(i, j - 1, k)], cellVert[cid(i, j, k)], cellVert[cid(i - 1, j, k)], !inside);
                }
            }
        }
    }

    const g = new BufferGeometry();
    g.setAttribute('position', new Float32BufferAttribute(positions, 3));
    g.setAttribute('normal', new Float32BufferAttribute(normals, 3));
    g.setIndex(index);
    return g;
}

/** Global pad scale: pads overlap their neighbours so the deep layer only shows in the grooves. */
const WIDTH = 1.6, THICK = 1.4;

/* ── Muscle pads ───────────────────────────────────────────────────────── */

/** Piecewise-linear interpolation of a profile array over s ∈ [0, 1], smoothed. */
function profile(arr, s) {
    if (arr.length === 1) return arr[0];
    const f = s * (arr.length - 1), i = Math.min(Math.floor(f), arr.length - 2), t = f - i;
    const st = t * t * (3 - 2 * t);
    return arr[i] + (arr[i + 1] - arr[i]) * st;
}

function tendonAt(ranges, s) {
    let v = 0;
    for (const [a, b] of ranges || []) {
        const edge = 0.06;
        const up = Math.min(1, Math.max(0, (s - a) / edge + 0.5));
        const down = Math.min(1, Math.max(0, (b - s) / edge + 0.5));
        v = Math.max(v, Math.min(up, down));
    }
    return v;
}

/**
 * Build one pad into the group buffers. side = 1 or -1 (mirror).
 * Spec: { pts: [[x,y,z]…], w: [widths…], t: [thickness…], tendon?: [[s0,s1]], dips?: [[s, depth]], ns?, nu?, fiber?: 'along'|'across' }
 */
function buildPad(field, spec, side, buf, widths = null) {
    const ns = spec.ns || 26, nu = spec.nu || 15;
    const curve = new CatmullRomCurve3(spec.pts.map(([x, y, z]) => new Vector3(x * side * widthFactor(widths, y), y, z)), false, 'centripetal');
    const padWidth = WIDTH * (widths ? spec.pts.reduce((sum, [, y]) => sum + widthFactor(widths, y), 0) / spec.pts.length : 1);
    const centre = [], nrm = [];
    for (let i = 0; i < ns; i++) {
        const n = new Vector3();
        centre.push(field.project(curve.getPoint(i / (ns - 1)), n));
        nrm.push(n);
    }
    const base = buf.pos.length / 3;
    const tmp = new Vector3(), q = new Vector3(), qn = new Vector3(), tangent = new Vector3(), across = new Vector3();
    let arc = 0;
    for (let i = 0; i < ns; i++) {
        const s = i / (ns - 1);
        if (i > 0) arc += centre[i].distanceTo(centre[i - 1]);
        tangent.subVectors(centre[Math.min(i + 1, ns - 1)], centre[Math.max(i - 1, 0)]).normalize();
        across.crossVectors(nrm[i], tangent).normalize();
        const w = profile(spec.w, s) * padWidth, t = profile(spec.t, s) * THICK, tendon = tendonAt(spec.tendon, s);
        let dip = 1;
        for (const [ds, depth] of spec.dips || []) dip *= 1 - depth * Math.exp(-(((s - ds) / 0.035) ** 2));
        for (let j = 0; j < nu; j++) {
            const u = -1 + (2 * j) / (nu - 1);
            q.copy(centre[i]).addScaledVector(across, (u * w) / 2);
            field.project(q, qn);
            // Rounded cross-section (flatter for broad sheets); tendons stay a thin raised band above the deep layer.
            const pu = Math.pow(Math.max(0, 1 - u * u), spec.flat ?? 0.55);
            const h = t * dip * pu * (1 - tendon * 0.6) + 0.0035 * pu - 0.0025;
            tmp.copy(q).addScaledVector(qn, h);
            buf.pos.push(tmp.x, tmp.y, tmp.z);
            // Anchor sits just under the skin of the deep layer: growth pushes the muscle outward from here.
            buf.anchor.push(q.x - qn.x * 0.0025, q.y - qn.y * 0.0025, q.z - qn.z * 0.0025);
            // Footprint offset from the centre line: bigger muscles also get wider.
            buf.spread.push(q.x - centre[i].x, q.y - centre[i].y, q.z - centre[i].z);
            buf.tendon.push(tendon);
            const fiberAcross = (u * w) / 2 / 0.03, fiberAlong = arc / 0.12;
            if (spec.fiber === 'across') buf.uv.push(fiberAlong, fiberAcross); else buf.uv.push(fiberAcross, fiberAlong);
        }
    }
    for (let i = 0; i < ns - 1; i++) {
        for (let j = 0; j < nu - 1; j++) {
            const a = base + i * nu + j, b = a + 1, c = a + nu, d = c + 1;
            // across = n × tangent on both sides, so (along × across) always faces outward.
            buf.index.push(a, c, b, b, c, d);
        }
    }
}

function toGeometry(buf) {
    const g = new BufferGeometry();
    g.setAttribute('position', new Float32BufferAttribute(buf.pos, 3));
    g.setAttribute('aAnchor', new Float32BufferAttribute(buf.anchor, 3));
    g.setAttribute('aSpread', new Float32BufferAttribute(buf.spread, 3));
    g.setAttribute('aTendon', new Float32BufferAttribute(buf.tendon, 1));
    g.setAttribute('uv', new Float32BufferAttribute(buf.uv, 2));
    g.setIndex(buf.index);
    g.computeVertexNormals();
    g.computeBoundingSphere();
    return g;
}

/**
 * @param {'male'|'female'} sex
 * @returns {{ deep: BufferGeometry, groups: Record<string, BufferGeometry> }}
 */
export function buildBody(sex = 'male') {
    const widths = sex === 'female' ? FEMALE_WIDTH : null;
    const field = new Field(widths);
    const deep = surfaceNets(field);
    deep.computeBoundingSphere();
    const bufs = {};
    for (const spec of MUSCLE_PADS) {
        const buf = bufs[spec.g] ??= { pos: [], anchor: [], spread: [], tendon: [], uv: [], index: [] };
        for (const side of spec.center ? [1] : [1, -1]) buildPad(field, spec, side, buf, widths);
    }
    const groups = {};
    for (const [key, buf] of Object.entries(bufs)) groups[key] = toGeometry(buf);
    return { deep, groups };
}
