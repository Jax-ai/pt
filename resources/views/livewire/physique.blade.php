<div class="space-y-5" wire:ignore x-data="physiqueViewer(@js($payload))">
    <header class="flex items-end justify-between gap-3 pt-2">
        <div><p class="eyebrow">3D muscle map</p><h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Physique</h1></div>
        <a href="{{ route('photos') }}" wire:navigate class="btn-quiet text-xs">Photos <x-icon name="chevron-right" class="size-4" /></a>
    </header>

    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
        {{-- 3D stage --}}
        <section class="card relative overflow-hidden lg:sticky lg:top-6">
            <div x-ref="stage" class="h-[64vh] max-h-[760px] min-h-[440px] w-full select-none lg:h-[calc(100vh-7rem)]"></div>

            <div x-show="loading" class="absolute inset-0 grid place-items-center">
                <div class="flex flex-col items-center gap-3 text-sm text-mute">
                    <span class="size-8 animate-spin rounded-full border-2 border-line-2 border-t-brand"></span> Building your body…
                </div>
            </div>
            <div x-show="error" x-cloak class="absolute inset-0 grid place-items-center p-8 text-center text-sm text-mute" x-text="error"></div>

            {{-- Top overlay: whose body + camera --}}
            <div class="pointer-events-none absolute inset-x-0 top-0 flex items-start justify-between gap-2 p-3">
                <div class="pointer-events-auto inline-flex rounded-lg border border-line bg-card/85 p-0.5 backdrop-blur">
                    <button type="button" x-on:click="body = 'me'" :class="body === 'me' ? 'bg-fg text-ink' : 'text-dim'" class="h-8 rounded-md px-3 text-xs font-semibold">Me</button>
                    <button type="button" x-on:click="body = 'target'" :class="body === 'target' ? 'bg-fg text-ink' : 'text-dim'" class="h-8 rounded-md px-3 text-xs font-semibold" x-text="tier.short"></button>
                </div>
                <div class="pointer-events-auto inline-flex rounded-lg border border-line bg-card/85 p-0.5 backdrop-blur">
                    @foreach (['front' => 'Front', 'right' => 'Side', 'back' => 'Back'] as $v => $l)
                        <button type="button" x-on:click="view('{{ $v }}')" class="h-8 rounded-md px-2.5 text-xs font-semibold text-dim hover:text-fg">{{ $l }}</button>
                    @endforeach
                    <button type="button" x-on:click="scene?.setAutoRotate(true)" class="grid h-8 w-8 place-items-center rounded-md text-dim hover:text-fg" aria-label="Rotate"><x-icon name="rotate" class="size-4" /></button>
                </div>
            </div>

            {{-- Selected muscle --}}
            <template x-if="selectedRow">
                <div class="absolute left-3 top-14 max-w-[15rem] rounded-xl border border-line bg-card/90 p-3 text-xs shadow-xl backdrop-blur">
                    <div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold" x-text="selectedRow.label"></p>
                        <button type="button" x-on:click="select(selected, false)" class="text-mute" aria-label="Close"><x-icon name="x" class="size-4" /></button></div>
                    <p class="mt-1 text-dim">Level <b class="text-fg" x-text="fmt(selectedRow.level)"></b> · target <b class="text-fg" x-text="fmt(selectedRow.goal)"></b>
                        · <b :style="`color:${rowColor(selectedRow)}`" x-text="rowPct(selectedRow) + '%'"></b></p>
                    <p class="mt-1 text-mute" x-text="scaleLabel(selectedRow.level)"></p>
                    <p x-show="me.notes[selected]" class="mt-2 leading-relaxed text-dim" x-text="me.notes[selected]"></p>
                </div>
            </template>

            {{-- Bottom overlay: colour mode, target outline, legend --}}
            <div class="pointer-events-none absolute inset-x-0 bottom-0 space-y-2 p-3">
                <div x-show="colors !== 'anatomy'" x-cloak class="pointer-events-auto mx-auto flex max-w-xs items-center gap-2 rounded-lg border border-line bg-card/85 px-3 py-1.5 text-[10px] text-mute backdrop-blur">
                    <span>Lagging</span>
                    <span class="h-1.5 flex-1 rounded-full" style="background: linear-gradient(90deg, #e0313b, #f08a2c 40%, #f2c94c 60%, #3cc98a 75%, #4aa8ff)"></span>
                    <span>Ahead</span>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-2">
                    <div class="pointer-events-auto inline-flex rounded-lg border border-line bg-card/85 p-0.5 backdrop-blur">
                        @foreach (['anatomy' => 'Anatomy', 'size' => 'Relative size', 'balance' => 'Proportions'] as $v => $l)
                            <button type="button" x-on:click="colors = '{{ $v }}'" :class="colors === '{{ $v }}' ? 'bg-fg text-ink' : 'text-dim'" class="h-8 rounded-md px-2.5 text-xs font-semibold">{{ $l }}</button>
                        @endforeach
                    </div>
                    <button type="button" x-show="body === 'me'" x-on:click="ghost = !ghost" :class="ghost ? 'border-sky/50 text-sky' : 'border-line text-dim'" class="pointer-events-auto h-9 rounded-lg border bg-card/85 px-3 text-xs font-semibold backdrop-blur">
                        <span x-text="ghost ? 'Target outline on' : 'Target outline off'"></span>
                    </button>
                </div>
            </div>
        </section>

        {{-- Side panel --}}
        <div class="space-y-5">
            <section class="card card-pad space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="eyebrow">Target physique</p>
                        <p class="mt-1 font-display text-2xl leading-tight" x-text="tier.label"></p>
                    </div>
                    <button type="button" x-on:click="morph()" class="btn-ghost h-9 shrink-0 px-3 text-xs"><x-icon name="play" class="size-3.5" /><span x-text="morphing ? 'Stop' : 'Lean → Open'"></span></button>
                </div>
                <div>
                    <input type="range" min="0" :max="tiers.length - 1" step="0.01" x-model.number="tierPos" x-on:change="commitTier()" class="w-full accent-brand" aria-label="Target physique">
                    <div class="mt-1 flex justify-between text-[10px] font-medium text-mute">
                        <template x-for="(t, i) in tiers" :key="t.key"><button type="button" x-on:click="tierPos = i; commitTier()" :class="Math.round(tierPos) === i && 'text-fg'" x-text="t.short"></button></template>
                    </div>
                </div>
                <p class="text-sm leading-relaxed text-dim" x-text="tier.description"></p>
                <p x-show="Object.values(tier.levels).some(l => l > p.natural_limit)" class="chip-amber">Parts of this look are beyond most natural lifters</p>
                <div class="divider"></div>
                <div class="flex items-end justify-between">
                    <div><p class="eyebrow">You vs target</p><p class="mt-1 text-xs text-mute" x-text="(me.estimated ? 'Estimate' : me.source_label) + (me.date ? ' · ' + new Date(me.date + 'T00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) : '')"></p></div>
                    <p class="num text-4xl"><span x-text="overallPct"></span><span class="text-lg text-mute">%</span></p>
                </div>
                <div class="bar h-2"><span :style="`width:${Math.min(100, overallPct)}%`"></span></div>
                <p x-show="lagging.length" class="text-xs text-dim">Most behind<span x-show="colors === 'balance'"> in proportion</span>: <b class="text-fg" x-text="lagging.map(r => r.label).join(', ')"></b></p>
                <p x-show="me.estimated" class="rounded-lg bg-amber/10 p-2.5 text-xs leading-relaxed text-amber">This is a whole-body estimate from your scan's fat-free mass – every muscle has the same level. Analyse your photos to rate each muscle.</p>
            </section>

            <section class="card card-pad">
                <div class="mb-2 flex items-center justify-between gap-3">
                    <p class="eyebrow" x-text="colors === 'balance' ? 'Proportions vs ' + tier.short : 'Size vs ' + tier.short"></p>
                    <div class="inline-flex rounded-md border border-line bg-sunken p-0.5 text-[11px] font-semibold">
                        <button type="button" x-on:click="colors = colors === 'balance' ? 'balance' : 'size'" :class="colors !== 'balance' ? 'bg-fg text-ink' : 'text-dim'" class="h-6 rounded px-2">Size</button>
                        <button type="button" x-on:click="colors = 'balance'" :class="colors === 'balance' ? 'bg-fg text-ink' : 'text-dim'" class="h-6 rounded px-2">Proportion</button>
                    </div>
                </div>
                <p class="mb-2 text-xs text-mute" x-text="colors === 'balance' ? 'How big each muscle is next to your other muscles, compared with the target\'s proportions. Under 100% = a lagging part.' : 'Each muscle\'s size as a % of the target. Bar = your level, line = target.'"></p>
                <div class="divide-y divide-line">
                    <template x-for="r in sortedRows()" :key="r.key">
                        <button type="button" x-on:click="select(r.key)" class="block w-full py-2.5 text-left" :class="selected === r.key && 'bg-raise/60 -mx-2 px-2 rounded-lg'">
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="font-medium" x-text="r.label"></span>
                                <span class="flex items-baseline gap-2"><span class="text-[11px] text-mute" x-text="(r.gap > 0.05 ? '−' + fmt(r.gap) : r.gap < -0.05 ? '+' + fmt(-r.gap) : '±0') + ' lvl'"></span><span class="num text-lg" :style="`color:${rowColor(r)}`" x-text="rowPct(r) + '%'"></span></span>
                            </div>
                            <div class="relative mt-1.5 h-1.5 rounded-full bg-raise">
                                <span class="absolute inset-y-0 left-0 rounded-full" :style="`width:${r.level * 10}%; background:${rowColor(r)}`"></span>
                                <span class="absolute -bottom-1 -top-1 w-0.5 rounded bg-fg" :style="`left:calc(${r.goal * 10}% - 1px)`"></span>
                            </div>
                        </button>
                    </template>
                </div>
            </section>
        </div>
    </div>

    {{-- Selected muscle: how to grow it --}}
    <template x-if="selectedRow && selectedRow.exercises.length">
        <section class="card card-pad">
            <p class="eyebrow">Grow your <span x-text="selectedRow.label.toLowerCase()"></span></p>
            <div class="mt-3 flex flex-wrap gap-2">
                <template x-for="e in selectedRow.exercises" :key="e.slug"><a :href="e.url" wire:navigate class="chip hover:border-fg" x-text="e.name"></a></template>
            </div>
        </section>
    </template>

    <div class="grid gap-5 lg:grid-cols-2">
        {{-- Update from photos / manual rating --}}
        <section class="card card-pad space-y-3">
            <p class="eyebrow">Update the map</p>
            <p class="text-sm leading-relaxed text-dim">Upload your gym or progress photos, then tap <b class="text-fg">Analyse</b> on that day – Claude rates every visible muscle and this body updates. From the Claude app, say: <i class="text-fg">“Analyse my latest photos and update my muscle map.”</i></p>
            <p x-show="me.summary" class="rounded-lg bg-violet/5 p-3 text-sm leading-relaxed text-dim" x-text="me.summary"></p>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('photos') }}" wire:navigate class="btn-primary h-10 text-xs"><x-icon name="camera" class="size-4" /> Upload photos</a>
                <button type="button" x-show="!editing" x-on:click="startEdit()" class="btn-ghost h-10 text-xs"><x-icon name="edit" class="size-4" /> Rate it myself</button>
            </div>
            <div x-show="editing" x-cloak class="space-y-3 pt-2">
                <p class="text-xs text-mute">Drag to set each muscle on the 1–10 scale. The body updates as you go.</p>
                <template x-for="m in p.muscles" :key="m.key">
                    <label class="block">
                        <span class="flex justify-between text-xs"><span class="font-medium text-fg" x-text="m.label"></span><span class="num text-sm" x-text="fmt(draft[m.key])"></span></span>
                        <input type="range" min="1" max="10" step="0.5" x-model.number="draft[m.key]" x-on:input="selected = m.key; scene?.setSelected(m.key)" class="w-full accent-brand">
                    </label>
                </template>
                <div class="flex gap-2">
                    <button type="button" x-on:click="saveEdit()" :disabled="saving" class="btn-primary h-10 flex-1 text-xs" x-text="saving ? 'Saving…' : 'Save ratings'"></button>
                    <button type="button" x-on:click="cancelEdit()" class="btn-ghost h-10 text-xs">Cancel</button>
                </div>
            </div>
        </section>

        {{-- Scale + history --}}
        <section class="card card-pad space-y-3">
            <p class="eyebrow">The 1–10 scale</p>
            <ul class="space-y-1 text-xs text-dim">
                <template x-for="(label, n) in p.scale" :key="n"><li class="flex gap-2"><span class="num w-5 text-right text-sm text-fg" x-text="n"></span><span x-text="label"></span></li></template>
            </ul>
            <div x-show="p.history.length" class="pt-2">
                <label class="label">Snapshot</label>
                <select x-model="snapshotId" x-on:change="loadSnapshot()" class="field h-10 text-sm">
                    <template x-for="h in p.history" :key="h.id"><option :value="h.id" x-text="h.label" :selected="h.id == snapshotId"></option></template>
                </select>
            </div>
        </section>
    </div>
</div>
