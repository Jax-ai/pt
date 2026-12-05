/*
 * three.js scene for the muscle map. Loaded on demand from the Physique page (keeps three.js out of the main bundle).
 */
import {
    ACESFilmicToneMapping, CanvasTexture, Color, DirectionalLight, HemisphereLight, Mesh, MeshPhysicalMaterial, MeshStandardMaterial,
    PerspectiveCamera, PlaneGeometry, MeshBasicMaterial, Raycaster, RepeatWrapping, Scene, ShaderMaterial, SRGBColorSpace, Vector2, Vector3, WebGLRenderer,
} from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { buildBody } from './body.js';

/** Same curve as App\Support\Physique::size(). */
export const sizeFor = (level) => 0.3 + 0.14 * Math.min(10, Math.max(1, level));

export const MUSCLE_RED = '#a8322c';
const DEEP_RED = '#57201d';
const DEEP_HEAT = '#3a3533';
const WHITE = new Color('#ffffff');
const TENDON = '#cdb5a1';

function fiberTexture() {
    const w = 128, h = 256;
    const c = document.createElement('canvas');
    c.width = w; c.height = h;
    const g = c.getContext('2d');
    g.fillStyle = '#d9d9d9';
    g.fillRect(0, 0, w, h);
    // Fine fascicles running along the muscle, with gentle variation.
    let seed = 7;
    const rnd = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
    for (let x = 0; x < w; x += 2 + rnd() * 2.5) {
        const v = 160 + rnd() * 95;
        g.strokeStyle = `rgb(${v},${v},${v})`;
        g.lineWidth = 0.8 + rnd() * 1.6;
        g.beginPath();
        g.moveTo(x, 0);
        for (let y = 0; y <= h; y += 32) g.lineTo(x + Math.sin(y * 0.05 + x) * 0.8, y);
        g.stroke();
    }
    const t = new CanvasTexture(c);
    t.wrapS = t.wrapT = RepeatWrapping;
    t.colorSpace = SRGBColorSpace;
    t.anisotropy = 4;
    return t;
}

function shadowTexture() {
    const c = document.createElement('canvas');
    c.width = c.height = 128;
    const g = c.getContext('2d');
    const r = g.createRadialGradient(64, 64, 4, 64, 64, 64);
    r.addColorStop(0, 'rgba(0,0,0,0.4)');
    r.addColorStop(1, 'rgba(0,0,0,0)');
    g.fillStyle = r;
    g.fillRect(0, 0, 128, 128);
    return new CanvasTexture(c);
}

// Thickness scales from the anchor (on the body under the muscle); width spreads at about a third of the rate. Tendon and bone don't grow.
const GROW_VERTEX = `float gg = mix(uGrow, 1.0, aTendon);
vec3 transformed = aAnchor + (position - aAnchor) * gg + aSpread * (gg - 1.0) * 0.35;`;

function muscleMaterial(fibers) {
    const uniforms = { uGrow: { value: 1 }, uTendon: { value: new Color(TENDON) }, uHighlight: { value: 0 } };
    const m = new MeshPhysicalMaterial({
        color: MUSCLE_RED, roughness: 0.5, metalness: 0, map: fibers, bumpMap: fibers, bumpScale: 1.4,
        sheen: 0.55, sheenRoughness: 0.45, sheenColor: new Color('#ff8f80'), clearcoat: 0.3, clearcoatRoughness: 0.4,
    });
    m.userData.uniforms = uniforms;
    m.onBeforeCompile = (shader) => {
        Object.assign(shader.uniforms, uniforms);
        shader.vertexShader = shader.vertexShader
            .replace('#include <common>', '#include <common>\nattribute vec3 aAnchor;\nattribute vec3 aSpread;\nattribute float aTendon;\nuniform float uGrow;\nvarying float vTendon;')
            .replace('#include <begin_vertex>', GROW_VERTEX + '\nvTendon = aTendon;');
        shader.fragmentShader = shader.fragmentShader
            .replace('#include <common>', '#include <common>\nuniform vec3 uTendon;\nuniform float uHighlight;\nvarying float vTendon;')
            .replace('#include <map_fragment>', '#include <map_fragment>\n#ifdef USE_MAP\ndiffuseColor.rgb = mix(diffuseColor.rgb, uTendon * mix(0.92, 1.02, sampledDiffuseColor.r), vTendon);\n#endif')
            .replace('#include <emissivemap_fragment>', '#include <emissivemap_fragment>\ntotalEmissiveRadiance += vec3(1.0, 0.92, 0.8) * uHighlight * 0.22;');
    };
    return m;
}

function ghostMaterial() {
    return new ShaderMaterial({
        uniforms: { uGrow: { value: 1 }, uColor: { value: new Color('#7fe3ff') }, uOpacity: { value: 0 } },
        vertexShader: `attribute vec3 aAnchor; attribute vec3 aSpread; attribute float aTendon; uniform float uGrow; varying vec3 vN; varying vec3 vV;
            void main() { ${GROW_VERTEX}
                vec4 mv = modelViewMatrix * vec4(transformed, 1.0);
                vN = normalize(normalMatrix * normal); vV = normalize(-mv.xyz);
                gl_Position = projectionMatrix * mv; }`,
        fragmentShader: `uniform vec3 uColor; uniform float uOpacity; varying vec3 vN; varying vec3 vV;
            void main() { float f = 1.0 - abs(dot(normalize(vN), normalize(vV)));
                gl_FragColor = vec4(uColor, uOpacity * (0.22 + 0.78 * pow(f, 1.5))); }`,
        transparent: true, depthWrite: false,
        // Pushed back a little so a ghost the same size as the muscle stays hidden; only the extra target size shows.
        polygonOffset: true, polygonOffsetFactor: 2, polygonOffsetUnits: 2,
    });
}

/**
 * @param {HTMLElement} container
 * @param {{ onPick?: (key: string|null) => void, sex?: 'male'|'female' }} options
 */
export function createPhysiqueScene(container, { onPick, sex = 'male' } = {}) {
    const renderer = new WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    renderer.outputColorSpace = SRGBColorSpace;
    renderer.toneMapping = ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.1;
    renderer.domElement.style.touchAction = 'none';
    renderer.domElement.style.display = 'block';
    container.appendChild(renderer.domElement);

    const scene = new Scene();
    const camera = new PerspectiveCamera(26, 1, 0.05, 30);
    const centre = new Vector3(0, 0.9, 0);
    camera.position.set(0, 0.95, 4.2);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.target.copy(centre);
    controls.enablePan = false;
    controls.enableDamping = true;
    controls.dampingFactor = 0.08;
    controls.minDistance = 1.4;
    controls.maxDistance = 6;
    controls.minPolarAngle = Math.PI * 0.18;
    controls.maxPolarAngle = Math.PI * 0.82;
    controls.autoRotateSpeed = 1.1;

    scene.add(new HemisphereLight('#fff3ec', '#2a1c1a', 1.1));
    const key = new DirectionalLight('#fff6ee', 2.4);
    key.position.set(1.8, 3.2, 2.8);
    const rim = new DirectionalLight('#bcd6ff', 1.6);
    rim.position.set(-2.4, 2.2, -2.8);
    const fill = new DirectionalLight('#ffe2d6', 0.7);
    fill.position.set(-3, 1, 2.2);
    const back = new DirectionalLight('#ffffff', 0.9);
    back.position.set(2.4, 1.6, -3);
    scene.add(key, rim, fill, back);

    const floor = new Mesh(new PlaneGeometry(1.4, 1.4), new MeshBasicMaterial({ map: shadowTexture(), transparent: true, depthWrite: false }));
    floor.rotation.x = -Math.PI / 2;
    floor.position.y = 0.001;
    scene.add(floor);

    const { deep, groups } = buildBody(sex);
    const deepMaterial = new MeshStandardMaterial({ color: DEEP_RED, roughness: 0.62, metalness: 0 });
    scene.add(new Mesh(deep, deepMaterial));

    const fibers = fiberTexture();
    const parts = {};
    for (const [k, geometry] of Object.entries(groups)) {
        const material = muscleMaterial(fibers);
        const mesh = new Mesh(geometry, material);
        mesh.userData.key = k;
        const ghost = new Mesh(geometry, ghostMaterial());
        ghost.renderOrder = 2;
        ghost.visible = false;
        scene.add(mesh, ghost);
        parts[k] = { mesh, ghost, grow: 1, growTo: 1, ghostGrow: 1, ghostTo: 1, color: new Color(MUSCLE_RED), colorTo: new Color(MUSCLE_RED), ghostOpacity: 0, ghostOpacityTo: 0, highlight: 0, highlightTo: 0 };
    }
    const deepColor = new Color(DEEP_RED), deepColorTo = new Color(DEEP_RED);

    /* ── Sizing ── */
    let width = 0, height = 0;
    const resize = () => {
        width = container.clientWidth; height = container.clientHeight;
        if (!width || !height) return;
        renderer.setSize(width, height, false);
        renderer.domElement.style.width = width + 'px';
        renderer.domElement.style.height = height + 'px';
        camera.aspect = width / height;
        // Fit the whole figure (≈1.9 m tall, ≈0.9 m wide) at the current distance.
        const fitH = 1.95 / (2 * Math.tan((camera.fov * Math.PI) / 360));
        const fitW = 1.0 / (2 * Math.tan((camera.fov * Math.PI) / 360) * camera.aspect);
        const dist = Math.max(fitH, fitW);
        controls.maxDistance = dist * 1.4;
        camera.position.sub(centre).setLength(dist).add(centre);
        camera.updateProjectionMatrix();
        dirty = true;
    };
    const ro = new ResizeObserver(resize);
    ro.observe(container);

    /* ── Camera views ── */
    let viewAnim = null;
    const view = (name) => {
        const angles = { front: 0, right: Math.PI / 2, back: Math.PI, left: -Math.PI / 2 };
        const to = angles[name] ?? 0;
        const offset = camera.position.clone().sub(controls.target);
        const r = Math.hypot(offset.x, offset.z);
        let from = Math.atan2(offset.x, offset.z);
        let delta = to - from;
        while (delta > Math.PI) delta -= Math.PI * 2;
        while (delta < -Math.PI) delta += Math.PI * 2;
        viewAnim = { from, delta, y: offset.y, ty: 0.06, r, t0: performance.now(), dur: 650 };
        controls.autoRotate = false;
    };

    /* ── Picking ── */
    const ray = new Raycaster(), pointer = new Vector2();
    let down = null;
    const onDown = (e) => { down = { x: e.clientX, y: e.clientY }; };
    const onUp = (e) => {
        if (!down || Math.hypot(e.clientX - down.x, e.clientY - down.y) > 6) { down = null; return; }
        down = null;
        const rect = renderer.domElement.getBoundingClientRect();
        pointer.set(((e.clientX - rect.left) / rect.width) * 2 - 1, -((e.clientY - rect.top) / rect.height) * 2 + 1);
        ray.setFromCamera(pointer, camera);
        const hit = ray.intersectObjects(Object.values(parts).map((p) => p.mesh), false)[0];
        onPick?.(hit ? hit.object.userData.key : null);
    };
    renderer.domElement.addEventListener('pointerdown', onDown);
    renderer.domElement.addEventListener('pointerup', onUp);
    controls.addEventListener('start', () => { controls.autoRotate = false; viewAnim = null; });
    controls.addEventListener('change', () => { dirty = true; });

    /* ── Loop (renders only while something changes) ── */
    let dirty = true, last = performance.now(), running = true;
    const approach = (a, b, k) => a + (b - a) * k;
    renderer.setAnimationLoop((now) => {
        if (!running) return;
        const dt = Math.min(0.1, (now - last) / 1000);
        last = now;
        const k = 1 - Math.exp(-dt * 7);
        let moving = false;
        for (const p of Object.values(parts)) {
            const u = p.mesh.material.userData.uniforms;
            if (Math.abs(p.grow - p.growTo) > 1e-4) { p.grow = approach(p.grow, p.growTo, k); moving = true; } else p.grow = p.growTo;
            if (Math.abs(p.ghostGrow - p.ghostTo) > 1e-4) { p.ghostGrow = approach(p.ghostGrow, p.ghostTo, k); moving = true; } else p.ghostGrow = p.ghostTo;
            if (Math.abs(p.ghostOpacity - p.ghostOpacityTo) > 1e-3) { p.ghostOpacity = approach(p.ghostOpacity, p.ghostOpacityTo, k); moving = true; } else p.ghostOpacity = p.ghostOpacityTo;
            if (Math.abs(p.highlight - p.highlightTo) > 1e-3) { p.highlight = approach(p.highlight, p.highlightTo, k); moving = true; } else p.highlight = p.highlightTo;
            if (!p.color.equals(p.colorTo)) { p.color.lerp(p.colorTo, k); moving = true; if (Math.abs(p.color.r - p.colorTo.r) + Math.abs(p.color.g - p.colorTo.g) + Math.abs(p.color.b - p.colorTo.b) < 0.002) p.color.copy(p.colorTo); }
            u.uGrow.value = p.grow;
            u.uHighlight.value = p.highlight;
            p.mesh.material.color.copy(p.color);
            p.mesh.material.sheenColor.copy(p.color).lerp(WHITE, 0.45);
            p.ghost.material.uniforms.uGrow.value = p.ghostGrow;
            p.ghost.material.uniforms.uOpacity.value = p.ghostOpacity;
            p.ghost.visible = p.ghostOpacity > 0.005;
        }
        if (!deepColor.equals(deepColorTo)) { deepColor.lerp(deepColorTo, k); moving = true; deepMaterial.color.copy(deepColor); }
        if (viewAnim) {
            const t = Math.min(1, (now - viewAnim.t0) / viewAnim.dur), e = t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2;
            const a = viewAnim.from + viewAnim.delta * e;
            camera.position.set(controls.target.x + Math.sin(a) * viewAnim.r, controls.target.y + approach(viewAnim.y, viewAnim.ty, e), controls.target.z + Math.cos(a) * viewAnim.r);
            if (t >= 1) viewAnim = null;
            moving = true;
        }
        const changed = controls.update();
        if (moving || changed || dirty || controls.autoRotate) {
            renderer.render(scene, camera);
            dirty = false;
        }
    });

    const setColorTargets = (colors, instant = false) => {
        for (const [k, p] of Object.entries(parts)) {
            p.colorTo.set(colors?.[k] ?? MUSCLE_RED);
            if (instant) p.color.copy(p.colorTo);
        }
        deepColorTo.set(colors ? DEEP_HEAT : DEEP_RED);
        if (instant) { deepColor.copy(deepColorTo); deepMaterial.color.copy(deepColor); }
        dirty = true;
    };

    const api = {
        /** Muscle levels (1–10) for the body. */
        setLevels(levels, instant = false) {
            for (const [k, p] of Object.entries(parts)) {
                p.growTo = sizeFor(levels[k] ?? 5);
                if (instant) p.grow = p.growTo;
            }
            dirty = true;
        },
        /** Translucent target shell (levels) or null to hide it. */
        setGhost(levels, color = '#7fe3ff', instant = false) {
            for (const [k, p] of Object.entries(parts)) {
                if (levels) p.ghostTo = sizeFor(levels[k] ?? 5);
                p.ghostOpacityTo = levels ? 0.85 : 0;
                if (instant) { p.ghostGrow = p.ghostTo; p.ghostOpacity = p.ghostOpacityTo; }
                p.ghost.material.uniforms.uColor.value.set(color);
            }
            dirty = true;
        },
        /** {key: '#hex'} to colour muscles (relative-size heat map), or null for anatomy colours. */
        setColors: setColorTargets,
        setSelected(key) {
            for (const [k, p] of Object.entries(parts)) p.highlightTo = k === key ? 1 : 0;
            dirty = true;
        },
        view,
        setAutoRotate(on) { controls.autoRotate = on; dirty = true; },
        dispose() {
            running = false;
            renderer.setAnimationLoop(null);
            ro.disconnect();
            renderer.domElement.removeEventListener('pointerdown', onDown);
            renderer.domElement.removeEventListener('pointerup', onUp);
            controls.dispose();
            scene.traverse((o) => { o.geometry?.dispose?.(); o.material?.dispose?.(); });
            fibers.dispose();
            renderer.dispose();
            renderer.forceContextLoss?.();
            renderer.domElement.remove();
        },
    };
    resize();
    return api;
}
