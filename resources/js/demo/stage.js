/*
 * One WebGL renderer and scene draw every demo on the page: each demo poses the shared figure, swaps in its own
 * equipment, renders into a corner of the renderer's canvas and copies that onto its own 2D canvas. One GL context
 * serves any number of thumbnails.
 */
import {
    DirectionalLight, Group, HemisphereLight, Mesh, NeutralToneMapping, PCFShadowMap, PerspectiveCamera, PlaneGeometry,
    Scene, ShadowMaterial, SRGBColorSpace, Vector3, WebGLRenderer,
} from 'three';
import { Figure, PALETTES } from './figure.js';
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

    figure(build = 'male') {
        if (!this.figures[build]) {
            this.figures[build] = new Figure(build);
            this.figures[build].setPalette(PALETTES[this.theme]);
            this.scene.add(this.figures[build].group);
        }
        for (const [k, f] of Object.entries(this.figures)) f.group.visible = k === build;
        return this.figures[build];
    }

    setTheme(theme) {
        this.theme = theme === 'light' ? 'light' : 'dark';
        for (const f of Object.values(this.figures)) f.setPalette(PALETTES[this.theme]);
        setPropPalette(PROP_PALETTES[this.theme]);
        this.floor.material.opacity = this.theme === 'light' ? 0.16 : 0.3;
    }

    /**
     * Draws a demo at time t into ctx (w × h device pixels).
     * @param {{ def: object, props: Array, build?: string, primary: string[], secondary: string[] }} demo
     * @param {{ yaw: number, pitch: number, at: number[], fit: number[], zoom?: number }} cam
     */
    draw(ctx, w, h, demo, t, cam) {
        const st = demo.def.timeline.at(t);
        const rig = solve(st.pose);
        const fig = this.figure(demo.build);
        fig.pose(rig);
        if (fig.primary !== demo.primary || fig.secondary !== demo.secondary) fig.setMuscles(demo.primary, demo.secondary);
        fig.setEffort(st.effort);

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
        const at = new Vector3(...cam.at).add(new Vector3(...(st.pose.view ?? [0, 0, 0])));
        const yaw = cam.yaw * RAD, pitch = cam.pitch * RAD;
        this.camera.position.set(at.x + dist * Math.sin(yaw) * Math.cos(pitch), at.y + dist * Math.sin(pitch), at.z + dist * Math.cos(yaw) * Math.cos(pitch));
        this.camera.lookAt(at);
        this.lights.position.set(at.x, 0, at.z);
        this.lights.rotation.y = yaw;
        this.key.target.position.set(0, at.y * 0.6, 0);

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
