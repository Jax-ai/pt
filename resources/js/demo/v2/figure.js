/*
 * The 2.0 demo figure: one seamless skinned body (body.js) posed from the rig, rigid hands and trainers, and a shader
 * that shows each muscle working: colour and a fibre texture from its activation (0–1, see activation.js), and a bulge
 * from how much it has shortened (a muscle keeps its volume, so a shorter muscle is a thicker one).
 *
 * Interface as the first figure (figure.js): group, setPalette, pose(rig); plus setActivation({ muscle_L: 0–1, … }).
 */
import { Bone, Group, Matrix4, Mesh, MeshStandardMaterial, Skeleton, SkinnedMesh, Vector3, Vector4 } from 'three';
import { BONES, MUSCLES } from './anatomy.js';
import { bindFrames, boneFrames } from './bones.js';
import { bodyGeometry, handGeometry, MUSCLE_IDS, MUSCLE_KEYS, shoeGeometry } from './body.js';

const SLOTS = Math.ceil(MUSCLE_KEYS.length / 4);

export const PALETTES2 = {
    dark: { skin: '#cbc4bb', tendon: '#e6e1d8', hair: '#37312d', hand: '#c4bdb4', shoe: '#2a2a2c', sole: '#e9e7e3', low: '#ffb340', high: '#ff2d20', glow: 0.55 },
    light: { skin: '#b9b1a8', tendon: '#d9d2c6', hair: '#2e2926', hand: '#b2aaa1', shoe: '#232325', sole: '#f4f2ee', low: '#f08c00', high: '#e0140e', glow: 0.35 },
};

const one = new Vector3(1, 1, 1);

/** MeshStandardMaterial with the muscle shading patched in. */
function bodyMaterial(u) {
    const mat = new MeshStandardMaterial({ roughness: 0.6, metalness: 0 });
    mat.onBeforeCompile = (sh) => {
        Object.assign(sh.uniforms, u);
        sh.vertexShader = sh.vertexShader
            .replace('#include <common>', `#include <common>
                attribute vec2 aMus; attribute vec2 aMusW; attribute vec4 aInfo; attribute float aHair;
                uniform vec4 uAct[${SLOTS}]; uniform vec4 uBulge[${SLOTS}];
                varying float vAct; varying float vMus; varying vec4 vInfo; varying float vHair;
                float slot(vec4 a[${SLOTS}], float id) { int i = int(id + 0.5); return a[i / 4][i - (i / 4) * 4]; }`)
            .replace('#include <begin_vertex>', `#include <begin_vertex>
                float act = slot(uAct, aMus.x) * aMusW.x + slot(uAct, aMus.y) * aMusW.y;
                float bulge = slot(uBulge, aMus.x) * aMusW.x + slot(uBulge, aMus.y) * aMusW.y;
                transformed += normal * bulge * aInfo.x;
                vAct = act; vMus = aMusW.x + aMusW.y; vInfo = aInfo; vHair = aHair;`);
        sh.fragmentShader = sh.fragmentShader
            .replace('#include <common>', `#include <common>
                uniform vec3 uSkin; uniform vec3 uTendon; uniform vec3 uHair; uniform vec3 uLow; uniform vec3 uHigh; uniform float uGlow;
                varying float vAct; varying float vMus; varying vec4 vInfo; varying float vHair;`)
            .replace('#include <color_fragment>', `#include <color_fragment>
                vec3 base = mix(uSkin, uTendon, vInfo.w);
                // Fibres: fine lines across the muscle, faint at rest and stronger when it works, faded when too small to draw.
                float period = 0.0042;
                float fw = fwidth(vInfo.y) / period;
                float fib = (0.5 + 0.5 * cos(6.2831853 * vInfo.y / period)) * (1.0 - smoothstep(0.35, 0.9, fw)) * vMus;
                float a = clamp(vAct, 0.0, 1.0);
                vec3 heat = mix(uLow, uHigh, smoothstep(0.2, 0.75, a));
                float on = smoothstep(0.04, 0.32, a) * vMus;
                base = mix(base, heat, on * 0.92);
                base *= 1.0 - fib * (0.05 + 0.16 * on);
                base = mix(base, uHair, smoothstep(0.3, 0.6, vHair));
                diffuseColor.rgb = base * (0.45 + 0.55 * vInfo.z);`)
            .replace('#include <emissivemap_fragment>', `#include <emissivemap_fragment>
                totalEmissiveRadiance += mix(uLow, uHigh, smoothstep(0.2, 0.75, vAct)) * smoothstep(0.15, 0.9, vAct) * vMus * uGlow * (0.6 + 0.4 * vInfo.z);`);
    };
    mat.customProgramCacheKey = () => 'pt-body-v2';
    return mat;
}

function rigidMaterial(color) {
    const mat = new MeshStandardMaterial({ color, roughness: 0.65, metalness: 0 });
    mat.onBeforeCompile = (sh) => {
        sh.vertexShader = sh.vertexShader.replace('#include <common>', '#include <common>\nattribute float aAO; varying float vAO;')
            .replace('#include <begin_vertex>', '#include <begin_vertex>\nvAO = aAO;');
        sh.fragmentShader = sh.fragmentShader.replace('#include <common>', '#include <common>\nvarying float vAO;')
            .replace('#include <color_fragment>', '#include <color_fragment>\ndiffuseColor.rgb *= 0.5 + 0.5 * vAO;');
    };
    mat.customProgramCacheKey = () => 'pt-rigid-v2';
    return mat;
}

export class Figure2 {
    constructor(build = 'male') {
        this.build = build;
        this.group = new Group();
        this.u = {
            uAct: { value: Array.from({ length: SLOTS }, () => new Vector4()) },
            uBulge: { value: Array.from({ length: SLOTS }, () => new Vector4()) },
            uSkin: { value: new Vector3() }, uTendon: { value: new Vector3() }, uHair: { value: new Vector3() },
            uLow: { value: new Vector3() }, uHigh: { value: new Vector3() }, uGlow: { value: 0.5 },
        };
        const geo = bodyGeometry(build);
        this.bones = BONES.map((n) => {
            const b = new Bone();
            b.name = n;
            b.matrixAutoUpdate = false;
            return b;
        });
        const bind = bindFrames();
        const inverses = BONES.map((n) => new Matrix4().compose(bind[n].p, bind[n].q, one).invert());
        this.skeleton = new Skeleton(this.bones, inverses);
        const body = this.body = new SkinnedMesh(geo, bodyMaterial(this.u));
        body.bind(this.skeleton, new Matrix4());
        body.frustumCulled = false;
        body.castShadow = true;
        body.receiveShadow = true;
        this.group.add(body);
        // Bones sit outside the scene graph: pose() writes their world matrices directly.
        for (const b of this.bones) b.matrixWorldAutoUpdate = false;

        this.handMat = rigidMaterial('#c4bdb4');
        this.shoeMat = rigidMaterial('#2a2a2c');
        this.soleMat = rigidMaterial('#e9e7e3');
        this.rigid = [];
        this.hands = {};
        for (const s of ['L', 'R']) {
            this.hands['hand' + s] = {};
            for (const shape of ['fist', 'flat']) {
                const m = this.part(handGeometry(shape, s), this.handMat, 'hand' + s);
                this.hands['hand' + s][shape] = m;
            }
            this.part(shoeGeometry('upper', s), this.shoeMat, 'foot' + s);
            this.part(shoeGeometry('sole', s), this.soleMat, 'foot' + s);
            this.part(shoeGeometry('toe', s), this.shoeMat, 'toe' + s);
            this.part(shoeGeometry('toeSole', s), this.soleMat, 'toe' + s);
        }
        this.activation = {};
        this.lengths0 = null;
        this.setPalette(PALETTES2.dark);
    }

    part(geo, mat, frame) {
        const m = new Mesh(geo, mat);
        m.matrixAutoUpdate = false;
        m.castShadow = true;
        m.receiveShadow = true;
        this.group.add(m);
        this.rigid.push([m, frame]);
        return m;
    }

    setPalette(p) {
        this.palette = p;
        const c = (hex, v) => v.set(...hexRgb(hex));
        c(p.skin, this.u.uSkin.value);
        c(p.tendon, this.u.uTendon.value);
        c(p.hair, this.u.uHair.value);
        c(p.low, this.u.uLow.value);
        c(p.high, this.u.uHigh.value);
        this.u.uGlow.value = p.glow;
        this.handMat.color.set(p.hand);
        this.shoeMat.color.set(p.shoe);
        this.soleMat.color.set(p.sole);
    }

    /** Muscle activations by key with side ('delt_side_L': 0.8, …); missing muscles rest. */
    setActivation(acts) {
        this.activation = acts;
        const slots = this.u.uAct.value;
        for (const v of slots) v.set(0, 0, 0, 0);
        const shown = { ...acts };
        // A deep muscle working shows through the muscle over it.
        for (const [k, a] of Object.entries(acts)) {
            const over = MUSCLES[k.slice(0, -2)]?.[2];
            if (over) {
                const top = over + k.slice(-2);
                shown[top] = Math.max(shown[top] ?? 0, 0.7 * a);
            }
        }
        for (const [k, a] of Object.entries(shown)) {
            const id = MUSCLE_IDS[k];
            if (id) slots[id >> 2].setComponent(id & 3, Math.max(0, Math.min(1, a)));
        }
    }

    /** Places the bones from a solved rig, the rigid parts, and each muscle's bulge from its current length. */
    pose(rig, lengths = null, acts = this.activation) {
        const F = boneFrames(rig);
        this.bones.forEach((b, i) => {
            const f = F[BONES[i]];
            b.matrixWorld.compose(f.p, f.q, one);
        });
        for (const [m, frame] of this.rigid) {
            const f = rig.frames[frame];
            m.matrix.compose(f.p, f.q, one);
            m.matrixWorldNeedsUpdate = true;
        }
        for (const s of ['L', 'R']) {
            const flat = rig.frames['hand' + s].shape === 'flat';
            this.hands['hand' + s].fist.visible = !flat;
            this.hands['hand' + s].flat.visible = flat;
        }
        const slots = this.u.uBulge.value;
        for (const v of slots) v.set(0, 0, 0, 0);
        if (lengths) {
            for (const [k, ratio] of Object.entries(lengths)) {
                const id = MUSCLE_IDS[k];
                if (!id) continue;
                // Volume kept: radius grows with 1/√(length); a working muscle firms up a little more.
                const grow = 1 / Math.sqrt(Math.max(0.55, ratio)) - 1 + 0.1 * (acts[k] ?? 0);
                slots[id >> 2].setComponent(id & 3, Math.max(-0.15, Math.min(0.45, grow)));
            }
        }
    }
}

function hexRgb(hex) {
    const n = parseInt(hex.slice(1), 16);
    // sRGB → linear, as three expects for uniforms used in lighting.
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255].map((c) => Math.pow(c / 255, 2.2));
}

