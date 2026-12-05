/*
 * Alpine component for the muscle map page. The three.js scene is imported on demand so it never loads elsewhere.
 * Data comes from App\Services\PhysiqueService::payload().
 */

/** Same curve as App\Support\Physique::size(). */
const size = (level) => 0.3 + 0.14 * Math.min(10, Math.max(1, level));

/** Relative size → colour: lagging (rose) → close (amber) → on target (mint) → ahead (sky). */
const STOPS = [[0.7, [224, 49, 59]], [0.85, [240, 138, 44]], [0.95, [242, 201, 76]], [1.0, [60, 201, 138]], [1.12, [74, 168, 255]]];
export function heatColor(ratio) {
    if (ratio <= STOPS[0][0]) return rgb(STOPS[0][1]);
    for (let i = 1; i < STOPS.length; i++) {
        const [r1, c1] = STOPS[i];
        if (ratio <= r1) {
            const [r0, c0] = STOPS[i - 1], t = (ratio - r0) / (r1 - r0);
            return rgb(c0.map((v, j) => v + (c1[j] - v) * t));
        }
    }
    return rgb(STOPS[STOPS.length - 1][1]);
}
const rgb = (c) => '#' + c.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('');

export default (payload) => ({
    p: payload,
    me: payload.me,
    tierPos: Math.max(0, payload.tiers.findIndex((t) => t.key === payload.target)),
    body: 'me',              // me | target
    colors: 'anatomy',       // anatomy | size | balance
    ghost: true,
    selected: null,
    loading: true,
    error: null,
    editing: false,
    draft: {},
    saving: false,
    snapshotId: payload.me.id,
    morphing: false,
    scene: null,

    async init() {
        this.draft = { ...this.me.levels };
        try {
            const { createPhysiqueScene } = await import('./scene.js');
            // Let the spinner paint before the (blocking) body build.
            await new Promise((r) => requestAnimationFrame(() => setTimeout(r, 20)));
            if (!this.$refs.stage?.isConnected) return;
            this.scene = createPhysiqueScene(this.$refs.stage, { onPick: (k) => this.select(k, false), sex: this.p.sex });
            this.apply(true);
            this.scene.setAutoRotate(true);
        } catch (e) {
            console.error(e);
            this.error = 'This browser could not show the 3D body (WebGL is off or unsupported). The comparison below still works.';
        }
        this.loading = false;
        ['body', 'colors', 'ghost', 'tierPos', 'me'].forEach((k) => this.$watch(k, () => this.apply()));
        this.$watch('draft', () => { if (this.editing) this.apply(); }, { deep: true });
    },

    destroy() {
        this.morphing = false;
        this.scene?.dispose();
        this.scene = null;
    },

    /* ── Derived data ── */
    get tiers() { return this.p.tiers; },
    get tier() { return this.tiers[Math.round(this.tierPos)]; },
    get targetLevels() {
        const i = Math.floor(this.tierPos), t = this.tierPos - i;
        const a = this.tiers[i].levels, b = (this.tiers[i + 1] || this.tiers[i]).levels;
        return Object.fromEntries(Object.keys(a).map((k) => [k, a[k] + (b[k] - a[k]) * t]));
    },
    get myLevels() { return this.editing ? this.draft : this.me.levels; },
    get modelLevels() { return this.body === 'me' ? this.myLevels : this.targetLevels; },

    rows() {
        const mine = this.myLevels, target = this.targetLevels, keys = this.p.muscles.map((m) => m.key);
        const avg = (lv) => keys.reduce((s, k) => s + size(lv[k] ?? 5), 0) / keys.length;
        const mineAvg = avg(mine), targetAvg = avg(target);
        return this.p.muscles.map((m) => {
            const level = mine[m.key] ?? 5, goal = target[m.key] ?? 5;
            const sizeRatio = size(level) / size(goal);
            const balanceRatio = (size(level) / mineAvg) / (size(goal) / targetAvg);
            return { ...m, level, goal, gap: goal - level, sizePct: Math.round(sizeRatio * 100), balancePct: Math.round(balanceRatio * 100), sizeRatio, balanceRatio };
        });
    },
    sortedRows() {
        const key = this.colors === 'balance' ? 'balanceRatio' : 'sizeRatio';
        return this.rows().sort((a, b) => a[key] - b[key]);
    },
    rowColor(r) { return heatColor(this.colors === 'balance' ? r.balanceRatio : r.sizeRatio); },
    rowPct(r) { return this.colors === 'balance' ? r.balancePct : r.sizePct; },
    get overallPct() {
        const rows = this.rows();
        return Math.round(rows.reduce((s, r) => s + Math.min(r.sizeRatio, 1.15), 0) / rows.length * 100);
    },
    get lagging() { return this.sortedRows().filter((r) => (this.colors === 'balance' ? r.balanceRatio : r.sizeRatio) < 0.95).slice(0, 3); },
    get selectedRow() { return this.selected ? this.rows().find((r) => r.key === this.selected) : null; },
    scaleLabel(level) { return this.p.scale[Math.min(10, Math.max(1, Math.round(level)))]; },
    fmt(n) { return (Math.round(n * 10) / 10).toFixed(1).replace(/\.0$/, ''); },

    /* ── Scene ── */
    apply(instant = false) {
        if (!this.scene) return;
        this.scene.setLevels(this.modelLevels, instant);
        this.scene.setGhost(this.ghost && this.body === 'me' ? this.targetLevels : null, '#7fe3ff', instant);
        if (this.colors === 'anatomy') this.scene.setColors(null, instant);
        else this.scene.setColors(Object.fromEntries(this.rows().map((r) => [r.key, this.rowColor(r)])), instant);
        this.scene.setSelected(this.selected);
    },
    select(key, turn = true) {
        this.selected = this.selected === key && !turn ? null : key;
        this.scene?.setSelected(this.selected);
        const m = this.p.muscles.find((x) => x.key === key);
        if (turn && m) this.scene?.view(m.side);
    },
    view(name) { this.scene?.view(name); },

    /* ── Target tier ── */
    commitTier() {
        this.tierPos = Math.round(this.tierPos);
        if (this.tier.key !== this.p.target) {
            this.p.target = this.tier.key;
            this.$wire.setTarget(this.tier.key);
        }
    },
    stepTier(d) {
        this.tierPos = Math.min(this.tiers.length - 1, Math.max(0, Math.round(this.tierPos) + d));
        this.commitTier();
    },
    /** Morph the body from very lean to open bodybuilding and back to the chosen tier. */
    async morph() {
        if (this.morphing) { this.morphing = false; return; }
        const home = Math.round(this.tierPos), prevBody = this.body;
        this.morphing = true;
        this.body = 'target';
        const run = (from, to, ms) => new Promise((resolve) => {
            const t0 = performance.now();
            const step = (now) => {
                if (!this.morphing) return resolve();
                const t = Math.min(1, (now - t0) / ms);
                this.tierPos = from + (to - from) * (t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2);
                t < 1 ? requestAnimationFrame(step) : resolve();
            };
            requestAnimationFrame(step);
        });
        await run(this.tierPos, 0, 700);
        await run(0, this.tiers.length - 1, 3600);
        await run(this.tiers.length - 1, home, 1400);
        this.tierPos = home;
        this.body = prevBody;
        this.morphing = false;
    },

    /* ── Snapshots and manual rating ── */
    async loadSnapshot() {
        if (!this.snapshotId) return;
        this.me = await this.$wire.snapshot(Number(this.snapshotId));
    },
    startEdit() {
        this.draft = Object.fromEntries(Object.entries(this.me.levels).map(([k, v]) => [k, Math.round(v * 2) / 2]));
        this.editing = true;
        this.body = 'me';
    },
    cancelEdit() { this.editing = false; this.apply(); },
    async saveEdit() {
        this.saving = true;
        try {
            const fresh = await this.$wire.saveRatings(this.draft);
            this.p = fresh;
            this.me = fresh.me;
            this.snapshotId = fresh.me.id;
            this.editing = false;
        } finally {
            this.saving = false;
        }
    },
});
