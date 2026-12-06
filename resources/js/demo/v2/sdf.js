/*
 * Signed distance fields for the 2.0 figure: anatomical shapes (ellipsoids, tapered capsules, rounded boxes) are blended
 * into one smooth surface on a voxel grid and turned into a mesh with surface nets. Distances are metres; negative is
 * inside.
 *
 * A primitive is { d(x, y, z), min: [x, y, z], max: [x, y, z], k, sub }: k is how far (m) it blends into what is
 * already there (small k leaves a groove between two muscles, large k melts them together); sub carves it out.
 */

const FAR = 1;

/** Polynomial smooth minimum: union with a fillet of radius ~k. */
export function smin(a, b, k) {
    if (k <= 0) return Math.min(a, b);
    const h = Math.max(k - Math.abs(a - b), 0) / k;
    return Math.min(a, b) - h * h * k * 0.25;
}
const smax = (a, b, k) => -smin(-a, -b, k);

/** Rotation matrix (row-major 3×3, columns = local axes in world) from local axes. */
export function basis(x, y, z) {
    return [x[0], y[0], z[0], x[1], y[1], z[1], x[2], y[2], z[2]];
}

/** Ellipsoid: centre c, rotation R (basis), radii r. Distance is IQ's bound (exact on the surface, good near it). */
export function ellipsoid(c, R, r) {
    const [cx, cy, cz] = c, [rx, ry, rz] = r;
    const [m0, m1, m2, m3, m4, m5, m6, m7, m8] = R;
    const ext = Math.max(rx, ry, rz);
    // World AABB of a rotated ellipsoid: half-extent along world axis i = |row i of R·diag(r)|.
    const hx = Math.hypot(m0 * rx, m1 * ry, m2 * rz), hy = Math.hypot(m3 * rx, m4 * ry, m5 * rz), hz = Math.hypot(m6 * rx, m7 * ry, m8 * rz);
    return {
        min: [cx - hx, cy - hy, cz - hz], max: [cx + hx, cy + hy, cz + hz], ext,
        d(x, y, z) {
            const px = x - cx, py = y - cy, pz = z - cz;
            const lx = (m0 * px + m3 * py + m6 * pz) / rx, ly = (m1 * px + m4 * py + m7 * pz) / ry, lz = (m2 * px + m5 * py + m8 * pz) / rz;
            const k0 = Math.sqrt(lx * lx + ly * ly + lz * lz);
            const k1 = Math.sqrt((lx * lx) / (rx * rx) + (ly * ly) / (ry * ry) + (lz * lz) / (rz * rz));
            if (k1 < 1e-9) return -Math.min(rx, ry, rz);
            return (k0 * (k0 - 1)) / k1;
        },
        /** Local coordinates (unscaled) of a point. */
        local(x, y, z) {
            const px = x - cx, py = y - cy, pz = z - cz;
            return [m0 * px + m3 * py + m6 * pz, m1 * px + m4 * py + m7 * pz, m2 * px + m5 * py + m8 * pz];
        },
    };
}

/** Round cone between a (radius r1) and b (radius r2): IQ's exact distance. */
export function roundCone(a, b, r1, r2) {
    const [ax, ay, az] = a;
    const bax = b[0] - ax, bay = b[1] - ay, baz = b[2] - az;
    const l2 = bax * bax + bay * bay + baz * baz;
    const rr = r1 - r2, a2 = l2 - rr * rr, il2 = 1 / l2;
    const R = Math.max(r1, r2);
    return {
        min: [Math.min(a[0] - r1, b[0] - r2), Math.min(a[1] - r1, b[1] - r2), Math.min(a[2] - r1, b[2] - r2)],
        max: [Math.max(a[0] + r1, b[0] + r2), Math.max(a[1] + r1, b[1] + r2), Math.max(a[2] + r1, b[2] + r2)], ext: R,
        d(x, y, z) {
            const pax = x - ax, pay = y - ay, paz = z - az;
            const yy = pax * bax + pay * bay + paz * baz;
            const zz = yy - l2;
            const qx = pax * l2 - bax * yy, qy = pay * l2 - bay * yy, qz = paz * l2 - baz * yy;
            const x2 = qx * qx + qy * qy + qz * qz;
            const y2 = yy * yy * l2, z2 = zz * zz * l2;
            const k = Math.sign(rr) * rr * rr * x2;
            if (Math.sign(zz) * a2 * z2 > k) return Math.sqrt(x2 + z2) * il2 - r2;
            if (Math.sign(yy) * a2 * y2 < k) return Math.sqrt(x2 + y2) * il2 - r1;
            return (Math.sqrt(x2 * a2 * il2) + yy * rr) * il2 - r1;
        },
    };
}

/** Rounded box: centre c, rotation R, half sizes h, corner radius r. */
export function roundBox(c, R, h, r) {
    const [cx, cy, cz] = c;
    const [m0, m1, m2, m3, m4, m5, m6, m7, m8] = R;
    const [hx, hy, hz] = h;
    const ex = Math.abs(m0) * hx + Math.abs(m1) * hy + Math.abs(m2) * hz;
    const ey = Math.abs(m3) * hx + Math.abs(m4) * hy + Math.abs(m5) * hz;
    const ez = Math.abs(m6) * hx + Math.abs(m7) * hy + Math.abs(m8) * hz;
    return {
        min: [cx - ex, cy - ey, cz - ez], max: [cx + ex, cy + ey, cz + ez], ext: Math.max(hx, hy, hz),
        d(x, y, z) {
            const px = x - cx, py = y - cy, pz = z - cz;
            const qx = Math.abs(m0 * px + m3 * py + m6 * pz) - (hx - r);
            const qy = Math.abs(m1 * px + m4 * py + m7 * pz) - (hy - r);
            const qz = Math.abs(m2 * px + m5 * py + m8 * pz) - (hz - r);
            const ox = Math.max(qx, 0), oy = Math.max(qy, 0), oz = Math.max(qz, 0);
            return Math.sqrt(ox * ox + oy * oy + oz * oz) + Math.min(Math.max(qx, qy, qz), 0) - r;
        },
    };
}

/**
 * Samples the blended field of `prims` on a grid of cell size h over [min, max]. Each primitive only touches the grid
 * points within its bounds (plus its blend radius), so cost scales with the body's volume, not the grid's.
 */
export function sampleField(prims, min, max, h) {
    const nx = Math.ceil((max[0] - min[0]) / h) + 1, ny = Math.ceil((max[1] - min[1]) / h) + 1, nz = Math.ceil((max[2] - min[2]) / h) + 1;
    const F = new Float32Array(nx * ny * nz).fill(FAR);
    const sxy = nx * ny;
    for (const p of prims) {
        const m = (p.k ?? 0) + 2.5 * h;
        const i0 = Math.max(0, Math.floor((p.min[0] - m - min[0]) / h)), i1 = Math.min(nx - 1, Math.ceil((p.max[0] + m - min[0]) / h));
        const j0 = Math.max(0, Math.floor((p.min[1] - m - min[1]) / h)), j1 = Math.min(ny - 1, Math.ceil((p.max[1] + m - min[1]) / h));
        const k0 = Math.max(0, Math.floor((p.min[2] - m - min[2]) / h)), k1 = Math.min(nz - 1, Math.ceil((p.max[2] + m - min[2]) / h));
        const k = p.k ?? 0, d = p.d, sub = p.sub;
        for (let kk = k0; kk <= k1; kk++) {
            const z = min[2] + kk * h;
            for (let j = j0; j <= j1; j++) {
                const y = min[1] + j * h;
                let idx = kk * sxy + j * nx + i0;
                for (let i = i0; i <= i1; i++, idx++) {
                    const v = d(min[0] + i * h, y, z);
                    F[idx] = sub ? smax(F[idx], -v, k) : smin(F[idx], v, k);
                }
            }
        }
    }
    return { F, nx, ny, nz, h, min };
}

/** Trilinear field value and gradient at a point. */
export function fieldAt(field, x, y, z, out = [0, 0, 0, 0]) {
    const { F, nx, ny, nz, h, min } = field;
    const fx = Math.min(Math.max((x - min[0]) / h, 0), nx - 1.001), fy = Math.min(Math.max((y - min[1]) / h, 0), ny - 1.001), fz = Math.min(Math.max((z - min[2]) / h, 0), nz - 1.001);
    const i = Math.floor(fx), j = Math.floor(fy), k = Math.floor(fz);
    const u = fx - i, v = fy - j, w = fz - k;
    const sxy = nx * ny, o = k * sxy + j * nx + i;
    const c000 = F[o], c100 = F[o + 1], c010 = F[o + nx], c110 = F[o + nx + 1];
    const c001 = F[o + sxy], c101 = F[o + sxy + 1], c011 = F[o + sxy + nx], c111 = F[o + sxy + nx + 1];
    const x00 = c000 + (c100 - c000) * u, x10 = c010 + (c110 - c010) * u, x01 = c001 + (c101 - c001) * u, x11 = c011 + (c111 - c011) * u;
    const y0 = x00 + (x10 - x00) * v, y1 = x01 + (x11 - x01) * v;
    out[0] = y0 + (y1 - y0) * w;
    // Gradient of the trilinear interpolant.
    const dx0 = (c100 - c000) * (1 - v) + (c110 - c010) * v, dx1 = (c101 - c001) * (1 - v) + (c111 - c011) * v;
    out[1] = (dx0 * (1 - w) + dx1 * w) / h;
    const dy0 = (c010 - c000) * (1 - u) + (c110 - c100) * u, dy1 = (c011 - c001) * (1 - u) + (c111 - c101) * u;
    out[2] = (dy0 * (1 - w) + dy1 * w) / h;
    out[3] = (y1 - y0) / h;
    return out;
}

/**
 * Surface nets: one vertex per grid cell the surface crosses (the average of its edge crossings, pulled onto the
 * surface), one quad per crossed grid edge. Returns positions, normals (field gradient) and triangle indices.
 */
export function surfaceNets(field) {
    const { F, nx, ny, nz, h, min } = field;
    const sxy = nx * ny;
    const cellIdx = new Int32Array(nx * ny * nz).fill(-1);
    const pos = [];
    const corner = [[0, 0, 0], [1, 0, 0], [0, 1, 0], [1, 1, 0], [0, 0, 1], [1, 0, 1], [0, 1, 1], [1, 1, 1]];
    const coff = corner.map(([a, b, c]) => c * sxy + b * nx + a);
    const edges = [[0, 1], [2, 3], [4, 5], [6, 7], [0, 2], [1, 3], [4, 6], [5, 7], [0, 4], [1, 5], [2, 6], [3, 7]];
    const val = new Float64Array(8);
    for (let k = 0; k < nz - 1; k++) {
        for (let j = 0; j < ny - 1; j++) {
            for (let i = 0; i < nx - 1; i++) {
                const o = k * sxy + j * nx + i;
                let mask = 0;
                for (let c = 0; c < 8; c++) {
                    val[c] = F[o + coff[c]];
                    if (val[c] < 0) mask |= 1 << c;
                }
                if (mask === 0 || mask === 255) continue;
                let sx = 0, sy = 0, sz = 0, n = 0;
                for (const [a, b] of edges) {
                    const va = val[a], vb = val[b];
                    if ((va < 0) === (vb < 0)) continue;
                    const t = va / (va - vb);
                    const A = corner[a], B = corner[b];
                    sx += A[0] + (B[0] - A[0]) * t;
                    sy += A[1] + (B[1] - A[1]) * t;
                    sz += A[2] + (B[2] - A[2]) * t;
                    n++;
                }
                cellIdx[o] = pos.length / 3;
                pos.push(min[0] + (i + sx / n) * h, min[1] + (j + sy / n) * h, min[2] + (k + sz / n) * h);
            }
        }
    }
    const index = [];
    const quad = (a, b, c, d, flip) => {
        if (a < 0 || b < 0 || c < 0 || d < 0) return;
        if (flip) index.push(a, c, b, a, d, c);
        else index.push(a, b, c, a, c, d);
    };
    for (let k = 1; k < nz - 1; k++) {
        for (let j = 1; j < ny - 1; j++) {
            for (let i = 1; i < nx - 1; i++) {
                const o = k * sxy + j * nx + i;
                const inside = F[o] < 0;
                // Edge along +x from grid point (i,j,k): the four cells sharing it.
                if (inside !== (F[o + 1] < 0)) quad(cellIdx[o], cellIdx[o - nx], cellIdx[o - nx - sxy], cellIdx[o - sxy], !inside);
                if (inside !== (F[o + nx] < 0)) quad(cellIdx[o], cellIdx[o - sxy], cellIdx[o - sxy - 1], cellIdx[o - 1], !inside);
                if (inside !== (F[o + sxy] < 0)) quad(cellIdx[o], cellIdx[o - 1], cellIdx[o - 1 - nx], cellIdx[o - nx], !inside);
            }
        }
    }
    // Pull each vertex onto the zero level set and take the field gradient as its normal.
    const P = new Float32Array(pos), N = new Float32Array(pos.length);
    const g = [0, 0, 0, 0];
    for (let v = 0; v < P.length; v += 3) {
        let x = P[v], y = P[v + 1], z = P[v + 2];
        for (let it = 0; it < 2; it++) {
            fieldAt(field, x, y, z, g);
            const l2 = g[1] * g[1] + g[2] * g[2] + g[3] * g[3];
            if (l2 < 1e-12) break;
            const s = Math.max(-h * 0.5, Math.min(h * 0.5, g[0])) / l2;
            x -= g[1] * s;
            y -= g[2] * s;
            z -= g[3] * s;
        }
        fieldAt(field, x, y, z, g);
        const l = Math.hypot(g[1], g[2], g[3]) || 1;
        P[v] = x; P[v + 1] = y; P[v + 2] = z;
        N[v] = g[1] / l; N[v + 1] = g[2] / l; N[v + 2] = g[3] / l;
    }
    return { positions: P, normals: N, index: index.length > 65535 ? new Uint32Array(index) : new Uint16Array(index) };
}

/** Bounds of a primitive list, padded. */
export function boundsOf(prims, pad) {
    const min = [Infinity, Infinity, Infinity], max = [-Infinity, -Infinity, -Infinity];
    for (const p of prims) {
        if (p.sub) continue;
        for (let i = 0; i < 3; i++) {
            min[i] = Math.min(min[i], p.min[i] - pad);
            max[i] = Math.max(max[i], p.max[i] + pad);
        }
    }
    return { min, max };
}

/**
 * Ambient occlusion per vertex from the field: how much of the space just outside the surface is filled by the body
 * (creases between muscles, the armpit, under the chin come out darker).
 */
export function bakeOcclusion(field, positions, normals) {
    const ao = new Float32Array(positions.length / 3);
    const g = [0, 0, 0, 0];
    const steps = [0.006, 0.014, 0.026, 0.042];
    for (let v = 0, i = 0; v < positions.length; v += 3, i++) {
        let occ = 0, wsum = 0;
        for (let s = 0; s < steps.length; s++) {
            const d = steps[s];
            fieldAt(field, positions[v] + normals[v] * d, positions[v + 1] + normals[v + 1] * d, positions[v + 2] + normals[v + 2] * d, g);
            const w = 1 / (1 + s);
            occ += w * Math.max(0, d - g[0]) / d;
            wsum += w;
        }
        ao[i] = Math.max(0, 1 - 1.25 * occ / wsum);
    }
    return ao;
}
