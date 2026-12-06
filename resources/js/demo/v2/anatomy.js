/*
 * The 2.0 figure's anatomy: the superficial muscles (and the bony landmarks between them) as shapes in the frames of
 * the rig's segments (rig.js, bones.js). Each muscle runs from its origin to its insertion, and its skin weights ramp
 * from the bone it starts on to the bone it ends on, so it stretches and bunches across the joints it actually crosses.
 *
 * Shapes are written for the figure's left side (x > 0 is lateral on the left) and mirrored for the right, unless
 * marked `mid` (on the midline). Units are metres; frames are the rig's (x left, y up, z forward when standing).
 *
 *   ell(bone, centre, [across, along, thick], o)   ellipsoid; o.axis = fibre direction (default the bone's y),
 *                                                  o.out = outward (default away from the bone's axis); or o.rot
 *                                                  (Euler °) for shapes without fibres, radii then on x/y/z
 *   belly([bone, a], [bone, b], across, thick, o)  ellipsoid spanning a → b (origin → insertion); o.out outward
 *   cone([bone, a], [bone, b], r1, r2, o)          tapered capsule
 *   box(bone, centre, half, radius, rot°, o)       rounded box
 *
 * Options: k (blend radius: small leaves a groove between muscles), muscle, tone ('tendon' | 'bone' | 'hair'),
 * ramp [[t, bone], …] (skin weights along the shape: t 0 at its top / origin, 1 at its bottom / insertion), sigma
 * (skin weight falloff), sub (carve out), mid, len (belly length scale).
 */

/** Rig segments with a left and right copy (and the skin's helper bones, see bones.js). */
export const SIDED = ['clav', 'upperArm', 'shoulder', 'elbow', 'foreArm', 'twist1', 'twist2', 'twist3', 'hand', 'thigh', 'hip', 'knee', 'shin', 'foot', 'toe'];
/** Bones the body's skin is weighted to (hands and feet are separate rigid parts). */
export const BONES = ['pelvis', 'spine', 'chest', 'neck', 'head', ...['L', 'R'].flatMap((s) => SIDED.filter((b) => !['hand', 'foot', 'toe'].includes(b)).map((b) => b + s))];

/**
 * Muscles: key → [display name, exercise muscle groups (database/data/exercises.php) it belongs to, surface muscle it
 * lies under if it is deep]. A deep muscle has no shape; when it works, the muscle over it shows it.
 */
export const MUSCLES = {
    delt_front: ['Front delt (anterior deltoid)', ['front delts', 'shoulders']],
    delt_side: ['Side delt (lateral deltoid)', ['side delts', 'shoulders']],
    delt_rear: ['Rear delt (posterior deltoid)', ['rear delts']],
    supraspinatus: ['Supraspinatus (rotator cuff)', ['rotator cuff'], 'traps_upper'],
    infraspinatus: ['Infraspinatus & teres minor', ['rotator cuff']],
    traps_upper: ['Upper trapezius', ['traps']],
    traps_mid: ['Middle trapezius', ['traps', 'middle back']],
    traps_lower: ['Lower trapezius', ['traps', 'middle back']],
    serratus: ['Serratus anterior', ['serratus']],
    lats: ['Latissimus dorsi', ['lats']],
    teres_major: ['Teres major', ['lats']],
    pec_clav: ['Upper chest (clavicular pec)', ['chest', 'upper chest']],
    pec_sternal: ['Chest (sternal pec)', ['chest']],
    biceps_long: ['Biceps – long head', ['biceps']],
    biceps_short: ['Biceps – short head', ['biceps']],
    brachialis: ['Brachialis', ['brachialis', 'biceps']],
    brachioradialis: ['Brachioradialis', ['forearms']],
    forearm_flex: ['Wrist & finger flexors', ['forearms']],
    forearm_ext: ['Wrist & finger extensors', ['forearms']],
    pronator: ['Pronator teres', ['forearms']],
    triceps_long: ['Triceps – long head', ['triceps']],
    triceps_lat: ['Triceps – lateral head', ['triceps']],
    triceps_med: ['Triceps – medial head', ['triceps']],
    abs: ['Rectus abdominis', ['abs']],
    obliques: ['Obliques', ['obliques']],
    erectors: ['Spinal erectors', ['lower back']],
    glute_max: ['Gluteus maximus', ['glutes']],
    glute_med: ['Gluteus medius', ['glutes', 'abductors']],
    tfl: ['Tensor fasciae latae', ['abductors', 'hip flexors']],
    quads_rf: ['Rectus femoris', ['quads', 'hip flexors']],
    quads_vl: ['Vastus lateralis', ['quads']],
    quads_vm: ['Vastus medialis', ['quads']],
    sartorius: ['Sartorius', ['hip flexors']],
    adductors: ['Adductors', ['adductors']],
    hamstrings: ['Hamstrings', ['hamstrings']],
    gastroc: ['Calves (gastrocnemius)', ['calves']],
    soleus: ['Soleus', ['calves']],
    tibialis: ['Tibialis anterior', ['shins']],
    scm: ['Sternocleidomastoid', ['neck']],
};

/** Builds: overall widths and how much muscle (1 = athletic male). */
export const BUILDS = {
    male: { shoulder: 1, chest: 1, waist: 1, hips: 1, glutes: 1, thigh: 1, arm: 1, muscle: 1, neck: 1, jaw: 1, bust: 0, hair: 'short' },
    female: { shoulder: 0.91, chest: 0.93, waist: 0.88, hips: 1.1, glutes: 1.12, thigh: 1.05, arm: 0.87, muscle: 0.8, neck: 0.85, jaw: 0.88, bust: 1, hair: 'long' },
};

const ell = (bone, c, r, o = {}) => ({ kind: 'ell', bone, c, r, ...o });
const belly = (a, b, rx, rz, o = {}) => ({ kind: 'belly', a, b, rx, rz, ...o });
const cone = (a, b, r1, r2, o = {}) => ({ kind: 'cone', a, b, r1, r2, ...o });
const box = (bone, c, h, r, rot = [0, 0, 0], o = {}) => ({ kind: 'box', bone, c, h, r, rot, ...o });

/** The figure's shapes for a build (see BUILDS). */
export function anatomy(build = 'male') {
    const f = BUILDS[build] ?? BUILDS.male;
    const m = f.muscle, sh = f.shoulder, w = f.waist, hp = f.hips, a = f.arm, th = f.thigh, ch = f.chest;
    const M = (key, o = {}) => ({ muscle: key, k: 0.008, ...o });
    const S = [];
    const add = (...xs) => S.push(...xs);

    /* ── Pelvis and hips ─────────────────────────────────────────── */
    add(
        ell('pelvis', [0, 0.05, -0.012], [0.148 * hp, 0.105, 0.098], { rot: [0, 0, 0], mid: true, k: 0.035 }),
        ell('pelvis', [0, 0.0, 0.042], [0.1 * hp, 0.07, 0.045], { rot: [0, 0, 0], mid: true, k: 0.03 }),
        // Gluteus maximus: sacrum and back of the iliac crest → femur and IT band, fibres running down and out.
        ell('pelvis', [0.068 * hp, -0.014, -0.078], [0.074 * f.glutes, 0.106, 0.058 * f.glutes], M('glute_max', { axis: [-0.42, 0.9, 0], out: [0.3, 0, -1], k: 0.012, ramp: [[0.35, 'pelvis'], [0.8, 'hip'], [1, 'thigh']] })),
        // Gluteus medius: iliac crest → greater trochanter.
        ell('pelvis', [0.118 * hp, 0.055, -0.028], [0.052, 0.062, 0.036], M('glute_med', { axis: [-0.25, 1, 0], out: [0.8, 0, -0.5], k: 0.014 })),
        // Tensor fasciae latae: front of the iliac crest → IT band.
        belly(['pelvis', [0.112 * hp, 0.06, 0.05]], ['thigh', [0.05, -0.12, 0.024]], 0.024 * m, 0.016 * m, M('tfl', { out: [0.6, 0, 0.8], k: 0.026, ramp: [[0.2, 'pelvis'], [0.6, 'hip'], [0.9, 'thigh']] })),
    );

    /* ── Waist and abdomen ───────────────────────────────────────── */
    add(
        ell('spine', [0, 0.085, 0.012], [0.134 * w, 0.15, 0.097], { rot: [0, 0, 0], mid: true, k: 0.04 }),
        // Rectus abdominis: a flat sheath pubis → ribs, its four bellies on each side divided by tendinous bands.
        ell('spine', [0, 0.07, 0.07], [0.068, 0.17, 0.032], { rot: [0, 0, 0], mid: true, k: 0.035 }),
        ell('pelvis', [0.026, 0.045, 0.074], [0.022, 0.05, 0.012], M('abs', { k: 0.012, ramp: [[0, 'spine'], [1, 'pelvis']] })),
        ell('spine', [0.027, 0.052, 0.094], [0.022, 0.027, 0.0115], M('abs', { k: 0.009 })),
        ell('spine', [0.028, 0.114, 0.095], [0.023, 0.027, 0.0115], M('abs', { k: 0.009, ramp: [[0, 'chest'], [1, 'spine']] })),
        ell('chest', [0.03, -0.006, 0.095], [0.024, 0.026, 0.011], M('abs', { axis: [0, 1, -0.25], k: 0.009, ramp: [[0.3, 'chest'], [1, 'spine']] })),
        // External obliques: lower ribs → iliac crest and the front of the abdomen, fibres down and forward.
        ell('spine', [0.112 * w, 0.07, 0.024], [0.05, 0.11, 0.022], M('obliques', { axis: [0.15, 0.85, -0.5], out: [1, 0, 0.3], k: 0.02, ramp: [[0, 'chest'], [0.35, 'spine'], [1, 'pelvis']] })),
        // Spinal erectors: two columns either side of the spine, sacrum to ribs.
        cone(['pelvis', [0.03, 0.03, -0.088]], ['chest', [0.036, 0.13, -0.1]], 0.024 * m, 0.017 * m, M('erectors', { k: 0.02, ramp: [[0, 'pelvis'], [0.3, 'spine'], [0.65, 'spine'], [0.85, 'chest']] })),
    );

    /* ── Ribcage, chest and back ─────────────────────────────────── */
    add(
        // Thorax: rounder at the back, flatter at the front.
        ell('chest', [0, 0.1, -0.006], [0.138 * ch, 0.172, 0.098], { rot: [0, 0, 0], mid: true, k: 0.04 }),
        box('chest', [0, 0.11, 0.02], [0.105 * ch, 0.14, 0.07], 0.06, [0, 0, 0], { mid: true, k: 0.04 }),
        ell('chest', [0, 0.2, -0.016], [0.122 * sh, 0.07, 0.084], { rot: [0, 0, 0], mid: true, k: 0.035 }),
        // The top of the shoulder (supraspinatus under the trapezius) and the shoulder blade, riding with the girdle.
        ell('clav', [0.088 * sh, 0.016, -0.05], [0.03, 0.07, 0.026], { axis: [1, 0.12, 0], out: [0, 1, -0.35], k: 0.03 }),
        ell('clav', [0.085 * sh, -0.09, -0.084], [0.058, 0.092, 0.022], { out: [0.25, 0, -1], k: 0.045 }),
        // Clavicles: a faint ridge from the top of the sternum out to the shoulder.
        cone(['clav', [0.012, 0.004, 0.008]], ['clav', [0.138 * sh, 0.032, -0.03]], 0.0075, 0.007, { tone: 'bone', k: 0.016 }),
        // Pectoralis major: a fan from the sternum and the inner clavicle converging on the upper humerus.
        ell('chest', [0.074 * ch, 0.128, 0.095], [0.068 * m, 0.084, 0.036 * m], M('pec_sternal', { sink: 0.014, axis: [0.86, 0.48, -0.15], out: [0.18, 0.05, 1], k: 0.012, ramp: [[0, 'shoulder'], [0.32, 'chest']] })),
        ell('chest', [0.082 * ch, 0.18, 0.074], [0.034 * m, 0.064, 0.03 * m], M('pec_clav', { sink: 0.013, axis: [-0.96, 0.24, 0.14], out: [0.15, 0.35, 1], k: 0.012, ramp: [[0.62, 'chest'], [1, 'shoulder']] })),
        belly(['chest', [0.13 * sh, 0.155, 0.055]], ['upperArm', [0.014, -0.08, 0.018]], 0.026 * m, 0.018 * m, M('pec_sternal', { out: [0.3, 0, 1], k: 0.02, ramp: [[0, 'chest'], [0.45, 'shoulder'], [0.85, 'upperArm']] })),
        // Serratus anterior: finger-like slips on the side of the ribs under the armpit, running back to the shoulder blade.
        ...[[0.08, 0.058], [0.048, 0.046], [0.016, 0.034]].map(([y, z]) =>
            ell('chest', [0.13 * ch, y, z], [0.013, 0.024, 0.016], M('serratus', { sink: 0.011, axis: [0.15, 0.45, -1], out: [1, 0, 0.3], k: 0.018 }))),
        // Latissimus dorsi: from the lower back and ribs sweeping up into the armpit to the humerus.
        ell('chest', [0.108 * sh, 0.085, -0.058], [0.054 * m, 0.114, 0.034 * m], M('lats', { sink: 0.008, axis: [0.45, 0.88, 0.12], out: [0.62, 0, -0.78], k: 0.016, ramp: [[0, 'shoulder'], [0.25, 'chest']] })),
        ell('spine', [0.084 * w, 0.13, -0.06], [0.046 * m, 0.1, 0.028 * m], M('lats', { sink: 0.012, axis: [0.35, 0.94, 0], out: [0.5, 0, -0.86], k: 0.02, ramp: [[0, 'chest'], [0.5, 'spine']] })),
        belly(['chest', [0.13 * sh, 0.125, -0.04]], ['upperArm', [-0.004, -0.085, -0.012]], 0.028 * m, 0.018 * m, M('lats', { out: [0.5, -0.2, -0.85], k: 0.02, ramp: [[0, 'chest'], [0.45, 'shoulder'], [0.85, 'upperArm']] })),
        belly(['clav', [0.088 * sh, -0.17, -0.094]], ['upperArm', [-0.008, -0.075, -0.018]], 0.02 * m, 0.016 * m, M('teres_major', { out: [0.3, 0, -1], k: 0.018, ramp: [[0, 'clav'], [0.5, 'shoulder'], [0.9, 'upperArm']] })),
        // Infraspinatus and teres minor on the shoulder blade, running out to the back of the humeral head.
        ell('clav', [0.1 * sh, -0.096, -0.104], [0.046, 0.052, 0.026], M('infraspinatus', { sink: 0.012, axis: [0.7, 0.7, 0.15], out: [0.2, 0, -1], k: 0.022 })),
        // Trapezius: upper fibres neck → outer clavicle (the slope of the shoulders), middle → acromion and scapular
        // spine, lower from the mid back up to the root of the scapular spine.
        belly(['neck', [0.014, 0.07, -0.03]], ['clav', [0.13 * sh, 0.036, -0.04]], 0.036, 0.02 * m, M('traps_upper', { out: [0, 0.7, -0.7], k: 0.028, ramp: [[0, 'neck'], [0.35, 'chest'], [0.8, 'clav']] })),
        ell('chest', [0.052, 0.205, -0.082], [0.052, 0.075, 0.026 * m], M('traps_mid', { sink: 0.016, axis: [1, 0.05, -0.2], out: [0, 0.25, -1], k: 0.024, ramp: [[0.25, 'clav'], [0.75, 'chest']] })),
        belly(['chest', [0.004, 0.035, -0.108]], ['clav', [0.06 * sh, -0.04, -0.104]], 0.034, 0.024 * m, M('traps_lower', { sink: 0.014, out: [0, 0, -1], k: 0.026, ramp: [[0, 'chest'], [0.9, 'clav']] })),
    );

    /* ── Neck and head ───────────────────────────────────────────── */
    add(
        cone(['chest', [0, 0.2, -0.018]], ['head', [0, 0.04, -0.012]], 0.056 * f.neck, 0.048 * f.neck, { mid: true, k: 0.035, ramp: [[0, 'chest'], [0.25, 'neck'], [0.85, 'head']] }),
        belly(['head', [0.046, 0.05, -0.02]], ['chest', [0.022, 0.222, 0.062]], 0.013 * f.neck, 0.011 * f.neck, M('scm', { out: [0.6, 0, 0.8], k: 0.016, ramp: [[0, 'head'], [0.3, 'neck'], [1, 'chest']] })),
        // Head: cranium, the face's thirds (brow, nose, mouth and chin), cheekbones, a jaw from its angle to the chin,
        // soft eye sockets with lids, ears level with the brow-to-nose span; a hair cap with a clean hairline.
        ell('head', [0, 0.1, -0.008], [0.074, 0.092, 0.094], { rot: [0, 0, 0], mid: true, k: 0.02 }),
        ell('head', [0, 0.07, 0.03], [0.056 * f.jaw, 0.064, 0.056], { rot: [8, 0, 0], mid: true, k: 0.03 }),
        cone(['head', [0.047 * f.jaw, 0.034, -0.004]], ['head', [0.014, 0.0, 0.064]], 0.013 * f.jaw, 0.012, { k: 0.03 }),
        ell('head', [0, 0.0, 0.068], [0.02 * f.jaw, 0.015, 0.016], { rot: [0, 0, 0], mid: true, k: 0.024 }),
        ell('head', [0.044, 0.074, 0.058], [0.017, 0.012, 0.014], { rot: [0, 0, 0], k: 0.025 }),
        ell('head', [0, 0.104, 0.075], [0.05, 0.011, 0.016], { rot: [0, 0, 0], mid: true, k: 0.02 }),
        ell('head', [0.03, 0.089, 0.088], [0.014, 0.009, 0.011], { rot: [0, 0, 0], sub: true, k: 0.01 }),
        ell('head', [0.03, 0.088, 0.083], [0.011, 0.0085, 0.009], { rot: [0, 0, 0], k: 0.004 }),
        cone(['head', [0, 0.098, 0.093]], ['head', [0, 0.068, 0.106]], 0.007, 0.0085, { mid: true, k: 0.012 }),
        ell('head', [0, 0.064, 0.106], [0.0095, 0.009, 0.009], { rot: [0, 0, 0], mid: true, k: 0.008 }),
        ell('head', [0, 0.061, 0.098], [0.015, 0.0075, 0.01], { rot: [0, 0, 0], mid: true, k: 0.01 }),
        ell('head', [0, 0.036, 0.088], [0.017, 0.006, 0.006], { rot: [0, 0, 0], mid: true, k: 0.014 }),
        ell('head', [0, 0.0345, 0.0935], [0.016, 0.0012, 0.008], { rot: [0, 0, 0], mid: true, sub: true, k: 0.004 }),
        ell('head', [0.075, 0.078, -0.008], [0.008, 0.024, 0.015], { rot: [0, -12, 0], k: 0.008 }),
        ell('head', [0.081, 0.076, -0.004], [0.004, 0.012, 0.008], { rot: [0, -12, 0], sub: true, k: 0.004 }),
        ell('head', [0, 0.112, -0.016], [0.0805, 0.093, 0.099], { rot: [-12, 0, 0], mid: true, tone: 'hair', k: 0.005 }),
        ...(f.hair === 'long' ? [
            ell('head', [0, 0.12, -0.1], [0.032, 0.03, 0.03], { rot: [0, 0, 0], mid: true, tone: 'hair', k: 0.012 }),
            ell('head', [0, 0.07, -0.088], [0.05, 0.06, 0.03], { rot: [20, 0, 0], mid: true, tone: 'hair', k: 0.02 }),
        ] : []),
    );

    /* ── Shoulder and upper arm ──────────────────────────────────── */
    add(
        // Acromion and the humeral head under the deltoid.
        ell('clav', [0.15 * sh, 0.034, -0.044], [0.022, 0.011, 0.026], { rot: [0, 0, -10], tone: 'bone', k: 0.02 }),
        ell('upperArm', [0.006, -0.008, 0], [0.046, 0.05, 0.048], { rot: [0, 0, 0], k: 0.02, ramp: [[0, 'clav'], [0.4, 'shoulder'], [0.8, 'upperArm']] }),
        cone(['upperArm', [0, -0.04, 0]], ['upperArm', [0, -0.27, 0]], 0.04 * a, 0.031 * a, { k: 0.02, ramp: [[0, 'shoulder'], [0.2, 'upperArm'], [0.92, 'upperArm'], [1, 'elbow']] }),
        // Deltoid: anterior head from the outer clavicle, lateral from the acromion, posterior from the spine of the
        // scapula, all converging on the deltoid tuberosity a third of the way down the humerus.
        ell('upperArm', [0.026 * a, -0.062, 0.036], [0.03 * m, 0.082, 0.026 * m], M('delt_front', { k: 0.016, axis: [-0.12, 1, 0.2], ramp: [[0, 'clav'], [0.3, 'shoulder'], [0.6, 'upperArm']] })),
        ell('upperArm', [0.042 * a, -0.066, 0.0], [0.038 * m, 0.088, 0.028 * m], M('delt_side', { k: 0.011, axis: [0.06, 1, 0], ramp: [[0, 'clav'], [0.3, 'shoulder'], [0.6, 'upperArm']] })),
        ell('upperArm', [0.024 * a, -0.062, -0.037], [0.03 * m, 0.08, 0.025 * m], M('delt_rear', { k: 0.011, axis: [-0.1, 1, -0.22], ramp: [[0, 'clav'], [0.3, 'shoulder'], [0.6, 'upperArm']] })),
        cone(['upperArm', [0.03, -0.12, 0.0]], ['upperArm', [0.018, -0.158, 0.002]], 0.014, 0.008, M('delt_side', { k: 0.012 })),
        // Biceps: short head from the coracoid, long head from above the shoulder socket, to the radius below the elbow.
        belly(['upperArm', [0.011, -0.07, 0.026]], ['foreArm', [0.002, -0.03, 0.01]], 0.0185 * m * a, 0.027 * m * a, M('biceps_long', { k: 0.011, ramp: [[0, 'shoulder'], [0.1, 'upperArm'], [0.82, 'upperArm'], [1, 'elbow']] })),
        belly(['upperArm', [-0.012, -0.066, 0.027]], ['foreArm', [-0.001, -0.032, 0.01]], 0.0175 * m * a, 0.025 * m * a, M('biceps_short', { k: 0.011, ramp: [[0, 'shoulder'], [0.1, 'upperArm'], [0.82, 'upperArm'], [1, 'elbow']] })),
        cone(['upperArm', [0.0, -0.262, 0.03]], ['foreArm', [0.002, -0.04, 0.012]], 0.0085, 0.007, { tone: 'tendon', k: 0.008, ramp: [[0, 'upperArm'], [0.6, 'elbow'], [1, 'foreArm']] }),
        // Brachialis: under the biceps, showing either side of it above the elbow.
        ell('upperArm', [0.0, -0.205, 0.012], [0.032 * m * a, 0.066, 0.022 * m * a], M('brachialis', { k: 0.012, ramp: [[0.6, 'upperArm'], [1, 'elbow']] })),
        // Triceps: long head from under the shoulder socket, lateral head high on the outside, medial head low; a flat
        // tendon down to the olecranon.
        ell('upperArm', [-0.014 * a, -0.13, -0.027], [0.022 * m * a, 0.104, 0.026 * m * a], M('triceps_long', { k: 0.011, axis: [0.08, 1, 0.05], ramp: [[0, 'shoulder'], [0.25, 'upperArm'], [0.95, 'upperArm'], [1, 'elbow']] })),
        ell('upperArm', [0.02 * a, -0.112, -0.024], [0.02 * m * a, 0.085, 0.024 * m * a], M('triceps_lat', { k: 0.011, axis: [-0.08, 1, 0] })),
        ell('upperArm', [-0.002, -0.218, -0.022], [0.027 * m * a, 0.05, 0.016 * m * a], M('triceps_med', { k: 0.012, ramp: [[0.6, 'upperArm'], [1, 'elbow']] })),
        ell('upperArm', [0.0, -0.25, -0.03], [0.024, 0.035, 0.008], { tone: 'tendon', k: 0.012, ramp: [[0.3, 'upperArm'], [1, 'elbow']] }),
        // Elbow: the joint, epicondyles, olecranon.
        ell('elbow', [0, 0, 0], [0.03 * a, 0.028, 0.026], { rot: [0, 0, 0], k: 0.022 }),
        ell('upperArm', [0.032, -0.285, -0.006], [0.008, 0.011, 0.009], { rot: [0, 0, 0], tone: 'bone', k: 0.016, ramp: [[0, 'elbow']] }),
        ell('upperArm', [-0.034, -0.284, -0.004], [0.009, 0.011, 0.009], { rot: [0, 0, 0], tone: 'bone', k: 0.016, ramp: [[0, 'elbow']] }),
        ell('foreArm', [0.0, 0.004, -0.028], [0.012, 0.016, 0.01], { rot: [0, 0, 0], tone: 'bone', k: 0.016 }),
    );

    /* ── Forearm (neutral: thumb +z, palm −x, back of the hand +x) ── */
    add(
        cone(['foreArm', [0, -0.02, -0.004]], ['foreArm', [0, -0.175, 0]], 0.03 * a, 0.022 * a, { k: 0.02 }),
        ell('foreArm', [0, -0.215, 0.0], [0.016 * a, 0.045, 0.026 * a], { rot: [0, 0, 0], k: 0.02 }),
        // Brachioradialis: from the ridge above the outer elbow to the thumb side of the wrist.
        ell('foreArm', [0.012 * a, -0.05, 0.024 * a], [0.018 * m * a, 0.078, 0.019 * m * a], M('brachioradialis', { k: 0.01, ramp: [[0, 'upperArm'], [0.2, 'elbow'], [0.45, 'foreArm']] })),
        cone(['foreArm', [0.008, -0.12, 0.024]], ['foreArm', [0.002, -0.235, 0.022]], 0.01, 0.006, { tone: 'tendon', k: 0.012 }),
        ell('foreArm', [0.024 * a, -0.075, 0.006], [0.015 * m * a, 0.07, 0.015 * m * a], M('forearm_ext', { k: 0.01, ramp: [[0, 'elbow'], [0.3, 'foreArm']] })),
        ell('foreArm', [0.02 * a, -0.105, -0.014 * a], [0.014 * m * a, 0.085, 0.015 * m * a], M('forearm_ext', { k: 0.01 })),
        ell('foreArm', [-0.019 * a, -0.08, 0.004], [0.022 * m * a, 0.088, 0.02 * m * a], M('forearm_flex', { k: 0.01, ramp: [[0, 'elbow'], [0.25, 'foreArm']] })),
        ell('foreArm', [-0.01 * a, -0.095, -0.02 * a], [0.014 * m * a, 0.09, 0.014 * m * a], M('forearm_flex', { k: 0.01 })),
        belly(['upperArm', [-0.032, -0.272, 0.012]], ['foreArm', [0.01, -0.11, 0.022]], 0.011 * m, 0.012 * m, M('pronator', { out: [-0.3, 0, 1], k: 0.008, ramp: [[0, 'elbow'], [0.4, 'foreArm']] })),
    );

    /* ── Thigh ───────────────────────────────────────────────────── */
    add(
        ell('thigh', [0.008, -0.09, -0.008], [0.088 * th, 0.13, 0.085 * th], { rot: [0, 0, 0], k: 0.03, ramp: [[0, 'hip'], [0.5, 'thigh']] }),
        cone(['thigh', [0, -0.08, 0]], ['thigh', [0, -0.41, 0]], 0.076 * th, 0.05, { k: 0.025, ramp: [[0, 'thigh'], [0.92, 'thigh'], [1, 'knee']] }),
        belly(['pelvis', [0.072, 0.03, 0.072]], ['shin', [0, 0.04, 0.046]], 0.03 * m * th, 0.02 * m * th, M('quads_rf', { out: [0, 0, 1], k: 0.016, ramp: [[0, 'hip'], [0.2, 'thigh'], [0.9, 'thigh'], [1, 'knee']] })),
        ell('thigh', [0.046 * th, -0.23, 0.012], [0.046 * m * th, 0.16, 0.032 * m * th], M('quads_vl', { k: 0.016, ramp: [[0.85, 'thigh'], [1, 'knee']] })),
        ell('thigh', [-0.034 * th, -0.33, 0.032], [0.03 * m * th, 0.076, 0.026 * m * th], M('quads_vm', { axis: [-0.35, 1, 0], k: 0.016, ramp: [[0.7, 'thigh'], [1, 'knee']] })),
        cone(['pelvis', [0.118 * hp, 0.06, 0.07]], ['thigh', [-0.046, -0.3, 0.03]], 0.008, 0.0085, M('sartorius', { k: 0.014, ramp: [[0, 'pelvis'], [0.2, 'hip'], [0.35, 'thigh']] })),
        cone(['thigh', [-0.046, -0.3, 0.03]], ['shin', [-0.034, -0.06, 0.0]], 0.0085, 0.007, M('sartorius', { k: 0.014, ramp: [[0, 'thigh'], [0.6, 'knee'], [1, 'shin']] })),
        ell('thigh', [-0.044 * th, -0.13, -0.002], [0.054 * th, 0.125, 0.04 * th], M('adductors', { axis: [-0.25, 1, 0], k: 0.02, ramp: [[0, 'hip'], [0.3, 'thigh']] })),
        ell('thigh', [0.03 * th, -0.24, -0.046], [0.03 * m * th, 0.15, 0.024 * m * th], M('hamstrings', { k: 0.016, ramp: [[0, 'hip'], [0.2, 'thigh'], [0.92, 'thigh'], [1, 'knee']] })),
        ell('thigh', [-0.026 * th, -0.23, -0.047], [0.033 * m * th, 0.15, 0.025 * m * th], M('hamstrings', { k: 0.016, ramp: [[0, 'hip'], [0.2, 'thigh'], [0.92, 'thigh'], [1, 'knee']] })),
        // Knee: the joint, patella, patellar tendon.
        ell('knee', [0, 0, -0.004], [0.048, 0.042, 0.046], { rot: [0, 0, 0], k: 0.025 }),
        ell('knee', [0, 0.01, 0.046], [0.025, 0.03, 0.013], { rot: [0, 0, 0], tone: 'bone', k: 0.012 }),
        cone(['knee', [0, -0.02, 0.046]], ['shin', [0, -0.06, 0.038]], 0.011, 0.012, { tone: 'tendon', k: 0.012, ramp: [[0, 'knee'], [1, 'shin']] }),
    );

    /* ── Lower leg ───────────────────────────────────────────────── */
    add(
        cone(['shin', [0, -0.04, -0.006]], ['shin', [0, -0.405, 0]], 0.046, 0.028, { k: 0.02, ramp: [[0, 'knee'], [0.12, 'shin']] }),
        cone(['shin', [-0.008, -0.06, 0.034]], ['shin', [-0.012, -0.37, 0.02]], 0.012, 0.01, { tone: 'bone', k: 0.014 }),
        ell('shin', [0.022, -0.14, 0.024], [0.017 * m, 0.12, 0.02 * m], M('tibialis', { k: 0.014 })),
        belly(['thigh', [-0.03, -0.395, -0.032]], ['shin', [-0.014, -0.25, -0.042]], 0.03 * m, 0.03 * m, M('gastroc', { out: [-0.3, 0, -1], k: 0.012, ramp: [[0, 'knee'], [0.18, 'shin']] })),
        belly(['thigh', [0.03, -0.395, -0.03]], ['shin', [0.014, -0.225, -0.036]], 0.025 * m, 0.026 * m, M('gastroc', { out: [0.3, 0, -1], k: 0.012, ramp: [[0, 'knee'], [0.18, 'shin']] })),
        ell('shin', [0, -0.215, -0.024], [0.041 * m, 0.1, 0.026 * m], M('soleus', { k: 0.016 })),
        ell('shin', [0.034, -0.18, -0.004], [0.016, 0.1, 0.013], M('soleus', { k: 0.016 })),
        cone(['shin', [0, -0.28, -0.038]], ['shin', [0, -0.415, -0.04]], 0.012, 0.0095, { tone: 'tendon', k: 0.018 }),
    );

    if (f.bust) add(ell('chest', [0.058, 0.108, 0.086], [0.058, 0.056, 0.046], { rot: [-10, 18, 0], k: 0.03, sigma: 0.02 }));
    return S;
}

/** Fist (closed round a handle along local z at y = −0.07) or flat hand, left side, in the hand's frame. */
export function handShapes(shape) {
    const S = [];
    if (shape === 'flat') {
        S.push(box('hand', [0, -0.052, 0.002], [0.013, 0.05, 0.042], 0.012));
        for (const [z, len, r] of [[0.03, 0.075, 0.0088], [0.01, 0.083, 0.009], [-0.01, 0.078, 0.0086], [-0.029, 0.062, 0.0078]]) {
            S.push(cone(['hand', [0, -0.098, z]], ['hand', [-0.001, -0.098 - len, z * 1.08]], r, r * 0.82, { k: 0.005 }));
        }
        S.push(cone(['hand', [-0.004, -0.022, 0.034]], ['hand', [-0.008, -0.058, 0.062]], 0.012, 0.01, { k: 0.01 }));
        S.push(cone(['hand', [-0.008, -0.058, 0.062]], ['hand', [-0.01, -0.088, 0.074]], 0.01, 0.0078, { k: 0.005 }));
        S.push(cone(['hand', [0, 0.014, 0]], ['hand', [0, -0.02, 0.002]], 0.019, 0.02, { k: 0.012 }));
        return S;
    }
    // Palm against the handle's +x side; the fingers wrap under and round its −x side, the thumb over the top.
    S.push(ell('hand', [0.027, -0.052, 0.003], [0.016, 0.052, 0.042], { rot: [0, 0, 5], k: 0.012 }));
    S.push(ell('hand', [0.024, -0.05, 0.002], [0.012, 0.045, 0.036], { rot: [0, 0, 5], k: 0.012 }));
    S.push(cone(['hand', [0.008, 0.014, 0]], ['hand', [0.02, -0.02, 0.002]], 0.019, 0.02, { k: 0.014 }));
    for (const [z, r] of [[0.028, 0.0098], [0.0085, 0.0102], [-0.0105, 0.0097], [-0.028, 0.0087]]) {
        const k1 = [0.026, -0.093, z], k2 = [-0.008, -0.1, z], k3 = [-0.027, -0.074, z], k4 = [-0.017, -0.053, z];
        S.push(cone(['hand', k1], ['hand', k2], r * 1.06, r, { k: 0.005 }));
        S.push(cone(['hand', k2], ['hand', k3], r, r * 0.93, { k: 0.005 }));
        S.push(cone(['hand', k3], ['hand', k4], r * 0.93, r * 0.84, { k: 0.005 }));
    }
    S.push(cone(['hand', [0.02, -0.018, 0.028]], ['hand', [0.004, -0.044, 0.05]], 0.013, 0.011, { k: 0.01 }));
    S.push(cone(['hand', [0.004, -0.044, 0.05]], ['hand', [-0.016, -0.058, 0.049]], 0.011, 0.0098, { k: 0.005 }));
    S.push(cone(['hand', [-0.016, -0.058, 0.049]], ['hand', [-0.028, -0.07, 0.035]], 0.0098, 0.0085, { k: 0.005 }));
    return S;
}

/**
 * Trainer (left). The whole shoe is shaped in the foot's frame (origin at the ankle, sole at y = −ankleH) and cut at
 * the toe joint: the heel part rides on the foot, the toe part on the toe segment, so the shoe flexes where a foot
 * does. Parts: 'upper', 'sole', 'toe', 'toeSole'.
 */
export function shoeShapes(part, ankleH, toeJoint) {
    const sole = -ankleH;
    // Sole: a footprint (broad forefoot, narrow arch, round heel) 2.4 cm deep, cut flat top and bottom.
    const slab = (top) => box('foot', [0, top ? sole + 0.124 : sole - 0.1, 0.06], [0.12, 0.1, 0.3], 0.001, [0, 0, 0], { sub: true, k: 0 });
    const soles = [
        ell('foot', [0, sole + 0.012, 0.125], [0.049, 0.06, 0.1], { rot: [0, 0, 0], k: 0.03 }),
        ell('foot', [0, sole + 0.012, 0.045], [0.039, 0.06, 0.07], { rot: [0, 0, 0], k: 0.03 }),
        ell('foot', [0, sole + 0.012, -0.032], [0.042, 0.06, 0.058], { rot: [0, 0, 0], k: 0.03 }),
        slab(true), slab(false),
    ];
    // Upper: toe box, heel counter, the laced instep and the padded collar round the ankle.
    const uppers = [
        ell('foot', [0, sole + 0.032, 0.105], [0.0445, 0.046, 0.112], { rot: [-5, 0, 0], k: 0.03 }),
        ell('foot', [0, sole + 0.04, -0.03], [0.04, 0.06, 0.052], { rot: [0, 0, 0], k: 0.03 }),
        ell('foot', [0, sole + 0.072, 0.038], [0.033, 0.034, 0.064], { rot: [-32, 0, 0], k: 0.03 }),
        cone(['foot', [0, sole + 0.05, -0.028]], ['foot', [0, 0.016, -0.01]], 0.041, 0.038, { k: 0.025 }),
        ell('foot', [0, 0.018, -0.006], [0.033, 0.016, 0.035], { rot: [0, 0, 0], sub: true, k: 0.008 }),
        slab(false),
    ];
    const toe = part === 'toe' || part === 'toeSole';
    const shapes = (part === 'sole' || part === 'toeSole') ? soles : uppers;
    // The cut: keep the heel side (z < toe joint) on the foot, the rest on the toe.
    const cut = box('foot', [0, sole + 0.06, toeJoint[2] + (toe ? -0.2 : 0.2)], [0.1, 0.12, 0.2], 0.001, [0, 0, 0], { sub: true, k: 0 });
    const all = [...shapes, cut];
    if (!toe) return all;
    // Same shapes in the toe's frame.
    const shift = (p) => [p[0] - toeJoint[0], p[1] - toeJoint[1], p[2] - toeJoint[2]];
    return all.map((sp) => {
        const o = { ...sp };
        if (o.bone) { o.bone = 'toe'; o.c = shift(o.c); }
        if (o.a) o.a = ['toe', shift(o.a[1])];
        if (o.b) o.b = ['toe', shift(o.b[1])];
        return o;
    });
}
