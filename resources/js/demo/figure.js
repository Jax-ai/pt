/*
 * The demo figure: a smooth clay mannequin built per body segment (see rig.js for the frames), with the superficial
 * muscle groups as raised pads that light up when an exercise works them.
 *
 * Shapes are written for the figure's left side (x > 0) in each segment's frame and mirrored for the right.
 */
import { Euler, Group, LatheGeometry, Matrix4, Mesh, MeshStandardMaterial, Quaternion, SphereGeometry, Vector2, Vector3 } from 'three';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';
import { mergeGeometries } from 'three/examples/jsm/utils/BufferGeometryUtils.js';
import { BODY } from './rig.js';

const RAD = Math.PI / 180;
const SEGMENTS = ['pelvis', 'spine', 'chest', 'neck', 'head', 'clavL', 'clavR', 'upperArmL', 'upperArmR', 'foreArmL', 'foreArmR', 'handL', 'handR', 'thighL', 'thighR', 'shinL', 'shinR', 'footL', 'footR', 'toeL', 'toeR'];

/** Exercise muscle names (database/data/exercises.php) → muscle pads. */
export const MUSCLE_GROUPS = {
    'chest': ['chest_upper', 'chest_lower'], 'upper chest': ['chest_upper'],
    'front delts': ['front_delts'], 'side delts': ['side_delts'], 'rear delts': ['rear_delts'], 'shoulders': ['front_delts', 'side_delts'],
    'triceps': ['triceps'], 'biceps': ['biceps', 'brachialis'], 'brachialis': ['brachialis'], 'forearms': ['forearms'],
    'lats': ['lats'], 'middle back': ['upper_back'], 'traps': ['traps'], 'lower back': ['lower_back'], 'rotator cuff': ['rotator_cuff'],
    'thoracic spine': ['upper_back'], 'abs': ['abs'], 'obliques': ['obliques'], 'hip flexors': ['hip_flexors'],
    'glutes': ['glutes'], 'abductors': ['abductors'], 'adductors': ['adductors'], 'quads': ['quads'], 'hamstrings': ['hamstrings'], 'calves': ['calves'],
};

/* ── Geometry helpers (side s = 1 left, -1 right) ─────────────────────── */

/** Merge shapes of mixed kinds (indexed or not) into one geometry. */
function merge(geos) {
    return mergeGeometries(geos.map((g) => {
        const n = g.index ? g.toNonIndexed() : g;
        for (const k of Object.keys(n.attributes)) if (!['position', 'normal', 'uv'].includes(k)) n.deleteAttribute(k);
        return n;
    }));
}

const SPHERE = new SphereGeometry(1, 28, 20);

function ell(r, c, rot = [0, 0, 0], s = 1) {
    const m = new Matrix4().compose(
        new Vector3(s * c[0], c[1], c[2]),
        new Quaternion().setFromEuler(new Euler(rot[0] * RAD, s * rot[1] * RAD, s * rot[2] * RAD)),
        new Vector3(r[0], r[1], r[2]),
    );
    return SPHERE.clone().applyMatrix4(m);
}

function rbox(size, c, radius, rot = [0, 0, 0], s = 1) {
    const g = new RoundedBoxGeometry(size[0], size[1], size[2], 3, radius);
    g.applyMatrix4(new Matrix4().compose(
        new Vector3(s * c[0], c[1], c[2]),
        new Quaternion().setFromEuler(new Euler(rot[0] * RAD, s * rot[1] * RAD, s * rot[2] * RAD)),
        new Vector3(1, 1, 1),
    ));
    return g;
}

/** A limb running down -y from its joint: profile [[t, radius]] with t 0 at the joint and 1 at the far end, rounded ends. */
function limb(len, profile, scale = [1, 1], offset = [0, 0, 0]) {
    const pts = [];
    const rEnd = profile[profile.length - 1][1], rTop = profile[0][1];
    for (let i = 0; i <= 6; i++) {
        const a = -Math.PI / 2 + (i / 6) * (Math.PI / 2);
        pts.push(new Vector2(Math.max(1e-4, rEnd * Math.cos(a)), -len + rEnd * Math.sin(a)));
    }
    for (let i = profile.length - 2; i >= 1; i--) pts.push(new Vector2(profile[i][1], -profile[i][0] * len));
    for (let i = 0; i <= 6; i++) {
        const a = (i / 6) * (Math.PI / 2);
        pts.push(new Vector2(Math.max(1e-4, rTop * Math.cos(a)), rTop * Math.sin(a)));
    }
    const g = new LatheGeometry(pts, 28);
    g.scale(scale[0], 1, scale[1]);
    g.translate(offset[0], offset[1], offset[2]);
    return g;
}

/* ── Body (base shapes, per segment) ─────────────────────────────────── */

function bodyShapes(seg, s, f) {
    const w = f.width;
    switch (seg) {
        case 'pelvis': return [ell([0.15 * f.hips, 0.115, 0.1], [0, 0.035, -0.012])];
        case 'spine': return [ell([0.122 * f.waist, 0.15, 0.09], [0, 0.08, 0.02])];
        case 'chest': return [
            ell([0.14 * w, 0.175, 0.1], [0, 0.1, 0.005]),
            ell([0.15 * w, 0.06, 0.085], [0, 0.2, -0.01]),
            ...(f.bust ? [ell([0.058, 0.055, 0.045], [0.055, 0.12, 0.085], [0, 18, 0], 1), ell([0.058, 0.055, 0.045], [0.055, 0.12, 0.085], [0, 18, 0], -1)] : []),
        ];
        case 'neck': return [ell([0.05, 0.075, 0.05], [0, 0.04, 0.005])];
        case 'head': return [
            ell([0.077, 0.098, 0.092], [0, 0.088, 0]),
            ell([0.06, 0.062, 0.066], [0, 0.04, 0.035]),
            ell([0.011, 0.02, 0.016], [0, 0.07, 0.098], [-10, 0, 0]),
            ell([0.012, 0.024, 0.017], [0.077, 0.075, -0.005], [0, 0, 0], 1),
            ell([0.012, 0.024, 0.017], [0.077, 0.075, -0.005], [0, 0, 0], -1),
        ];
        case 'clav': return [
            ell([0.085 * w, 0.045, 0.05], [0.08 * w, 0.02, -0.022], [0, 16, -6], s),
            ell([0.056, 0.056, 0.056], [BODY.clav[0], BODY.clav[1], BODY.clav[2]], [0, 0, 0], s),
        ];
        case 'upperArm': return [limb(BODY.upperArm, [[0, 0.05], [0.15, 0.048 * f.limb], [0.55, 0.041 * f.limb], [0.9, 0.035], [1, 0.034]], [1, 1.05])];
        case 'foreArm': return [limb(BODY.foreArm, [[0, 0.036], [0.2, 0.039 * f.limb], [0.6, 0.03], [1, 0.023]], [1.12, 0.95])];
        case 'thigh': return [limb(BODY.thigh, [[0, 0.078], [0.12, 0.08 * f.thigh], [0.45, 0.07 * f.thigh], [0.8, 0.055], [1, 0.047]], [1, 1.04])];
        case 'shin': return [limb(BODY.shin, [[0, 0.048], [0.18, 0.05], [0.4, 0.043], [0.75, 0.03], [1, 0.029]], [1, 1.08])];
        default: return [];
    }
}

function handShapes(s, shape) {
    if (shape === 'flat') {
        return [
            rbox([0.026, 0.17, 0.088], [0, -0.085, 0], 0.012, [0, 0, 0], s),
            ell([0.014, 0.035, 0.014], [-0.004, -0.045, 0.05], [-35, 0, 0], s),
        ];
    }
    return [
        rbox([0.05, 0.092, 0.084], [-0.004, -0.058, 0.004], 0.019, [0, 0, 0], s),
        ell([0.015, 0.03, 0.015], [-0.02, -0.035, 0.045], [-25, 0, 0], s),
    ];
}

/* ── Muscle pads: [group, segment, centre, radii, rotation°] ──────────── */

const PADS = [
    ['chest_upper', 'chest', [0.068, 0.188, 0.068], [0.07, 0.04, 0.034], [0, 0, 8]],
    ['chest_lower', 'chest', [0.07, 0.137, 0.074], [0.074, 0.05, 0.034], [0, 0, -6]],
    ['lats', 'chest', [0.105, 0.075, -0.042], [0.046, 0.13, 0.05], [0, 0, -14]],
    ['upper_back', 'chest', [0.05, 0.16, -0.072], [0.048, 0.068, 0.028], [0, 0, 0]],
    ['rotator_cuff', 'chest', [0.1, 0.17, -0.06], [0.04, 0.042, 0.03], [0, 0, 0]],
    ['traps', 'clav', [0.08, 0.06, -0.072], [0.078, 0.03, 0.047], [0, 0, -24]],
    ['front_delts', 'upperArm', [0.01, -0.045, 0.03], [0.044, 0.078, 0.034], [-8, 0, 0]],
    ['side_delts', 'upperArm', [0.034, -0.045, -0.002], [0.035, 0.082, 0.045], [0, 0, 4]],
    ['rear_delts', 'upperArm', [0.008, -0.045, -0.032], [0.042, 0.072, 0.033], [8, 0, 0]],
    ['biceps', 'upperArm', [0, -0.165, 0.027], [0.03, 0.088, 0.028], [0, 0, 0]],
    ['brachialis', 'upperArm', [0.022, -0.2, 0.01], [0.022, 0.06, 0.024], [0, 0, 0]],
    ['triceps', 'upperArm', [0, -0.135, -0.029], [0.036, 0.11, 0.03], [0, 0, 0]],
    ['forearms', 'foreArm', [0.006, -0.075, 0.008], [0.04, 0.085, 0.034], [0, 0, 0]],
    ['abs', 'spine', [0.03, 0.085, 0.094], [0.03, 0.13, 0.025], [0, 0, 0]],
    ['obliques', 'spine', [0.097, 0.08, 0.035], [0.034, 0.11, 0.055], [0, 0, 0]],
    ['lower_back', 'spine', [0.034, 0.07, -0.058], [0.028, 0.12, 0.025], [0, 0, 0]],
    ['glutes', 'pelvis', [0.068, -0.012, -0.08], [0.075, 0.09, 0.058], [0, 0, 0]],
    ['abductors', 'pelvis', [0.128, 0.05, -0.03], [0.036, 0.055, 0.06], [0, 0, 0]],
    ['hip_flexors', 'pelvis', [0.075, 0.03, 0.07], [0.03, 0.06, 0.028], [0, 0, 0]],
    ['quads', 'thigh', [0.006, -0.23, 0.045], [0.056, 0.17, 0.042], [0, 0, 0]],
    ['quads', 'thigh', [-0.032, -0.355, 0.03], [0.035, 0.065, 0.032], [0, 0, 0]],
    ['quads', 'thigh', [0.045, -0.23, 0.005], [0.035, 0.15, 0.05], [0, 0, 0]],
    ['hamstrings', 'thigh', [0, -0.22, -0.045], [0.055, 0.16, 0.038], [0, 0, 0]],
    ['adductors', 'thigh', [-0.048, -0.14, 0.005], [0.032, 0.13, 0.05], [0, 0, 0]],
    ['calves', 'shin', [-0.016, -0.12, -0.034], [0.03, 0.1, 0.035], [0, 0, 0]],
    ['calves', 'shin', [0.018, -0.11, -0.03], [0.028, 0.09, 0.032], [0, 0, 0]],
];

export const PALETTES = {
    dark: { skin: '#c9c3bc', shoe: '#2b2b2b', sole: '#6b6b6b', hair: '#3a3532', primary: '#ff3b30', secondary: '#ffb340' },
    light: { skin: '#a7a099', shoe: '#1d1d1d', sole: '#5a5a5a', hair: '#2e2a27', primary: '#e0221b', secondary: '#f08c00' },
};

/** Body build: proportions of the default (male) figure and a female one. */
const BUILDS = {
    male: { width: 1, hips: 1, waist: 1, limb: 1, thigh: 1, bust: false },
    female: { width: 0.9, hips: 1.08, waist: 0.9, limb: 0.9, thigh: 1.04, bust: true },
};

export class Figure {
    constructor(build = 'male') {
        const f = BUILDS[build] ?? BUILDS.male;
        this.group = new Group();
        this.segs = {};
        this.hands = {};
        this.skin = new MeshStandardMaterial({ color: '#c9c3bc', roughness: 0.62, metalness: 0 });
        this.shoe = new MeshStandardMaterial({ color: '#2b2b2b', roughness: 0.7 });
        this.sole = new MeshStandardMaterial({ color: '#e8e8e8', roughness: 0.8 });
        this.hair = new MeshStandardMaterial({ color: '#3a3532', roughness: 0.85 });
        this.muscles = {};

        for (const name of SEGMENTS) {
            const g = new Group();
            g.matrixAutoUpdate = false;
            this.segs[name] = g;
            this.group.add(g);
            const side = name.endsWith('L') ? 1 : name.endsWith('R') ? -1 : 1;
            const base = name.replace(/[LR]$/, '');
            const shapes = base === 'hand' ? [] : bodyShapes(base, side, f);
            if (shapes.length) g.add(this.mesh(merge(shapes), this.skin));
            if (base === 'head') g.add(this.mesh(ell([0.081, 0.094, 0.09], [0, 0.104, -0.014], [-14, 0, 0]), this.hair));
            if (base === 'hand') {
                this.hands[name] = {};
                for (const shape of ['fist', 'flat']) {
                    const m = this.mesh(merge(handShapes(side, shape)), this.skin);
                    m.visible = shape === 'fist';
                    this.hands[name][shape] = m;
                    g.add(m);
                }
            }
            if (base === 'foot') {
                g.add(this.mesh(rbox([0.09, 0.105, 0.225], [0, -BODY.ankleH + 0.048, 0.04], 0.034), this.shoe));
                g.add(this.mesh(rbox([0.092, 0.018, 0.23], [0, -BODY.ankleH + 0.009, 0.04], 0.008), this.sole));
            }
            if (base === 'toe') {
                g.add(this.mesh(rbox([0.088, 0.046, 0.08], [0, -0.003, 0.03], 0.02), this.shoe));
                g.add(this.mesh(rbox([0.09, 0.016, 0.084], [0, -0.017, 0.03], 0.007), this.sole));
            }
            for (const [group, seg, c, r, rot] of PADS) {
                if (seg !== base) continue;
                const mirrored = ['chest', 'spine', 'pelvis'].includes(seg);
                for (const s of mirrored ? [1, -1] : [side]) {
                    const mat = this.muscles[group] ??= new MeshStandardMaterial({ color: '#c9c3bc', roughness: 0.55, metalness: 0 });
                    const cc = seg === 'chest' && group.startsWith('chest') ? [c[0] * f.width, c[1], c[2]] : c;
                    // Thin the pad along the axis it rises from the body, so it reads as relief rather than a lump.
                    const rr = [...r];
                    rr[Math.abs(c[0]) > Math.abs(c[2]) * 1.2 && !['chest', 'spine', 'pelvis'].includes(seg) ? 0 : 2] *= 0.72;
                    g.add(this.mesh(ell(rr, cc, rot, s), mat));
                }
            }
        }
        this.setPalette(PALETTES.dark);
    }

    mesh(geo, mat) {
        const m = new Mesh(geo, mat);
        m.castShadow = true;
        m.receiveShadow = false;
        return m;
    }

    setPalette(p) {
        this.palette = p;
        this.skin.color.set(p.skin);
        this.shoe.color.set(p.shoe);
        this.sole.color.set(p.sole);
        this.hair.color.set(p.hair);
        this.setMuscles(this.primary ?? [], this.secondary ?? []);
    }

    /** Highlights muscles by exercise names ('quads', 'upper chest', …). */
    setMuscles(primary, secondary) {
        this.primary = primary;
        this.secondary = secondary;
        this.roles = {};
        for (const name of secondary) for (const g of MUSCLE_GROUPS[name] ?? []) this.roles[g] = 'secondary';
        for (const name of primary) for (const g of MUSCLE_GROUPS[name] ?? []) this.roles[g] = 'primary';
        this.setEffort(this.effort ?? 0.5);
    }

    /** Effort 0–1: how hard the working muscles glow right now. */
    setEffort(e) {
        this.effort = e;
        const p = this.palette;
        for (const [g, mat] of Object.entries(this.muscles)) {
            const role = this.roles[g];
            if (role === 'primary') {
                mat.color.set(p.primary);
                mat.emissive.set(p.primary).multiplyScalar(0.12 + 0.42 * e);
            } else if (role === 'secondary') {
                mat.color.set(p.secondary);
                mat.emissive.set(p.secondary).multiplyScalar(0.05 + 0.18 * e);
            } else {
                mat.color.set(p.skin);
                mat.emissive.setRGB(0, 0, 0);
            }
        }
    }

    /** Places every segment from a solved rig (rig.js solve()). */
    pose(rig) {
        const one = new Vector3(1, 1, 1);
        for (const name of SEGMENTS) {
            const f = rig.frames[name];
            const g = this.segs[name];
            g.matrix.compose(f.p, f.q, one);
            g.matrixWorldNeedsUpdate = true;
            if (this.hands[name]) {
                const shape = f.shape === 'flat' ? 'flat' : 'fist';
                this.hands[name].fist.visible = shape === 'fist';
                this.hands[name].flat.visible = shape === 'flat';
            }
        }
    }
}

