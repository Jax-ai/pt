/*
 * One WebGL renderer and scene draw every demo on the page: each demo poses the shared figure, swaps in its own
 * equipment, renders into a corner of the renderer's canvas and copies that onto its own 2D canvas. One GL context
 * serves any number of thumbnails.
 */
import {
    DirectionalLight, Group, HemisphereLight, Mesh, NeutralToneMapping, PCFShadowMap, PerspectiveCamera, PlaneGeometry,
    PMREMGenerator, Scene, ShadowMaterial, SRGBColorSpace, Vector3, WebGLRenderer,
} from 'three';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import { Figure, PALETTES } from './figure.js';
import { muscleLengths } from './v2/activation.js';
import { figureReady, loadFigure } from './v2/body.js';
import { Figure2, PALETTES2 } from './v2/figure.js';
import { PALETTES as MACHINE_PALETTES, setMachinePalette } from './v2/machines.js';
import { PROP_PALETTES, setPropPalette } from './props.js';
import { solve } from './rig.js';

const RAD = Math.PI / 180;
export const FOV = 28;

export class Stage {
    constructor() {
        const r = this.renderer = new WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'low-power' });
        r.setPixelRatio(1);
        r.setSize(16, 16, false);
        r.outputColorSpace = SRGBColorSpace;
        r.toneMapping = NeutralToneMapping;
        r.toneMappingExposure = 1.05;
        r.shadowMap.enabled = true;
        r.shadowMap.type = PCFShadowMap;
        r.setClearColor(0x000000, 0);

        this.scene = new Scene();
        this.camera = new PerspectiveCamera(FOV, 1, 0.05, 60);
        this.lights = new Group();
        const hemi = new HemisphereLight('#ffffff', '#5d5550', 1.35);
        const key = this.key = new DirectionalLight('#fff7ef', 2.3);
        key.position.set(-1.6, 3.2, 2.4);
        key.castShadow = true;
        key.shadow.mapSize.set(1024, 1024);
        Object.assign(key.shadow.camera, { left: -2.2, right: 2.2, top: 2.2, bottom: -2.2, near: 0.5, far: 9 });
        key.shadow.bias = -0.0004;
        key.shadow.normalBias = 0.02;
        key.shadow.radius = 4;
        const rim = new DirectionalLight('#dfe9ff', 1.5);
        rim.position.set(1.8, 2.2, -2.8);
        const fill = new DirectionalLight('#fff1e8', 0.55);
        fill.position.set(2.6, 0.6, 1.6);
        this.lights.add(hemi, key, key.target, rim, fill);
        this.scene.add(this.lights);

        this.floor = new Mesh(new PlaneGeometry(14, 14), new ShadowMaterial({ opacity: 0.22 }));
        this.floor.rotation.x = -Math.PI / 2;
        this.floor.receiveShadow = true;
        this.scene.add(this.floor);

        this.figures = {};
        this.props = new Group();
        this.scene.add(this.props);
        this.setTheme('dark');
    }

    /**
     * The figure for a build; engine 2 demos (v2/) use the anatomical figure, which is meshed in a worker the first
     * time: until it is ready this returns null and `onready` fires when it is.
     */
    figure(build = 'male', engine = 1) {
        const key = engine === 2 ? build + '2' : build;
        if (engine === 2 && !this.figures[key] && !figureReady(build)) {
            (this.loads ??= {})[build] ??= loadFigure(build).then(() => this.onready?.());
            return null;
        }
        if (!this.figures[key]) {
            this.figures[key] = engine === 2 ? new Figure2(build) : new Figure(build);
            this.figures[key].setPalette((engine === 2 ? PALETTES2 : PALETTES)[this.theme]);
            this.scene.add(this.figures[key].group);
        }
        for (const [k, f] of Object.entries(this.figures)) f.group.visible = k === key;
        return this.figures[key];
    }

    /** Soft studio reflections for the 2.0 equipment's metal (made on first use). */
    environment(on) {
        if (on && !this.env) {
            const pm = new PMREMGenerator(this.renderer);
            this.env = pm.fromScene(new RoomEnvironment(), 0.04).texture;
            pm.dispose();
        }
        this.scene.environment = on ? this.env : null;
        this.scene.environmentIntensity = this.theme === 'light' ? 0.55 : 0.4;
    }

    setTheme(theme) {
        this.theme = theme === 'light' ? 'light' : 'dark';
        for (const [k, f] of Object.entries(this.figures)) f.setPalette((k.endsWith('2') ? PALETTES2 : PALETTES)[this.theme]);
        setPropPalette(PROP_PALETTES[this.theme]);
        setMachinePalette(MACHINE_PALETTES[this.theme]);
        this.floor.material.opacity = this.theme === 'light' ? 0.16 : 0.3;
    }

    /**
     * Draws a demo at time t into ctx (w × h device pixels).
     * @param {{ def: object, props: Array, build?: string, primary: string[], secondary: string[] }} demo
     * pan [x, y] moves the view right / up, in heights of the view before the user zoomed (userZoom 1).
     * @param {{ yaw: number, pitch: number, at: number[], fit: number[], zoom?: number, userZoom?: number, pan?: number[] }} cam
     */
    draw(ctx, w, h, demo, t, cam) {
        const st = demo.def.timeline.at(t);
        const rig = solve(st.pose);
        const engine = demo.def.engine ?? 1;
        const fig = this.figure(demo.build, engine);
        if (!fig) {
            ctx.clearRect(0, 0, w, h);
            return null;
        }
        if (engine === 2) {
            // Muscles work from the mechanics of the pose (v2/activation.js).
            st.activation = demo.def.activation?.(st, rig, t) ?? {};
            fig.setActivation(st.activation);
            fig.pose(rig, muscleLengths(rig), st.activation);
        } else {
            fig.pose(rig);
            if (fig.primary !== demo.primary || fig.secondary !== demo.secondary) fig.setMuscles(demo.primary, demo.secondary);
            fig.setEffort(st.effort);
        }
        this.environment(engine === 2);

        this.props.clear();
        for (const p of demo.props) {
            this.props.add(p.obj);
            p.update?.(st.pose.props ?? {}, rig, t);
        }

        const aspect = w / h;
        this.camera.aspect = aspect;
        this.camera.updateProjectionMatrix();
        const tanH = Math.tan((FOV / 2) * RAD);
        const fit = cam.fit ?? [2, 2];
        const dist = Math.max(fit[1] / 2 / tanH, fit[0] / 2 / (tanH * aspect)) / (cam.zoom ?? 1);
        // Travelling motions (walking lunges, carries) move the camera with the lifter: pose.view offsets it.
        const base = new Vector3(...cam.at).add(new Vector3(...(st.pose.view ?? [0, 0, 0])));
        const yaw = cam.yaw * RAD, pitch = cam.pitch * RAD;
        // Panning (full-screen inspection) slides the look-at point across the screen plane; the lights stay put.
        const at = base.clone();
        if (cam.pan) {
            const span = 2 * dist * (cam.userZoom ?? 1) * tanH;
            at.addScaledVector(new Vector3(Math.cos(yaw), 0, -Math.sin(yaw)), cam.pan[0] * span)
                .addScaledVector(new Vector3(-Math.sin(pitch) * Math.sin(yaw), Math.cos(pitch), -Math.sin(pitch) * Math.cos(yaw)), cam.pan[1] * span);
        }
        this.camera.position.set(at.x + dist * Math.sin(yaw) * Math.cos(pitch), at.y + dist * Math.sin(pitch), at.z + dist * Math.cos(yaw) * Math.cos(pitch));
        this.camera.lookAt(at);
        this.lights.position.set(base.x, 0, base.z);
        this.lights.rotation.y = yaw;
        this.key.target.position.set(0, base.y * 0.6, 0);

        const r = this.renderer;
        const cw = r.domElement.width, ch = r.domElement.height;
        if (cw < w || ch < h) r.setSize(Math.max(cw, w, 64), Math.max(ch, h, 64), false);
        const H = r.domElement.height;
        r.setViewport(0, 0, w, h);
        r.setScissor(0, 0, w, h);
        r.setScissorTest(true);
        r.clear();
        r.render(this.scene, this.camera);
        ctx.clearRect(0, 0, w, h);
        ctx.drawImage(r.domElement, 0, H - h, w, h, 0, 0, w, h);
        return { state: st, rig };
    }
}
