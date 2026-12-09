@php use App\Support\Format; @endphp
<div class="space-y-5">
    <header class="flex items-end justify-between pt-2">
        <div><p class="eyebrow">Same light · same time · same poses</p><h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Progress pics</h1></div>
        <div class="flex gap-1"><a href="{{ route('physique') }}" wire:navigate class="btn-quiet text-xs"><x-icon name="body" class="size-4" /> Muscle map</a><a href="{{ route('scans') }}" wire:navigate class="btn-quiet text-xs">Scans <x-icon name="chevron-right" class="size-4" /></a></div>
    </header>

    {{-- Capture --}}
    <section class="card card-pad space-y-4">
        <div class="flex items-center justify-between gap-3">
            <p class="eyebrow">Check-in</p>
            <input type="date" wire:model.live="date" class="field h-9 w-auto text-sm">
        </div>
        {{-- Bulk: the whole day's set in one go --}}
        <div x-data="imageUploader('uploads', { max: 1800, multiple: true, batch: 3 })">
            <label class="btn-primary btn-lg w-full cursor-pointer" :class="busy && 'opacity-60 pointer-events-none'">
                <x-icon name="camera" class="size-5" /> <span x-text="busy ? label : 'Upload all photos for the day'"></span>
                <input type="file" accept="image/*" multiple class="hidden" x-on:change="pick">
            </label>
            <div x-show="busy" x-cloak class="bar mt-2 h-1.5"><span :style="'width:' + (total ? ((sent + progress / 100) / total * 100) : 0) + '%'"></span></div>
            <p x-show="error" x-text="error" class="mt-2 text-xs text-rose"></p>
            @error('uploads')<p class="mt-2 text-xs text-rose">{{ $message }}</p>@enderror
            @error('uploads.*')<p class="mt-2 text-xs text-rose">{{ $message }}</p>@enderror
            <p class="mt-2 text-xs text-mute">Any order is fine. Then ask Claude <i>“Sort my progress photos”</i> – it sets the pose, scene and lighting of each one. You can also fix them under each photo.</p>
        </div>

        @if ($unsortedCount)
            <div class="flex items-start gap-3 rounded-xl border border-amber/30 bg-amber/5 p-3.5 text-sm">
                <x-icon name="sparkles" class="mt-0.5 size-4 shrink-0 text-amber" />
                <p class="text-dim"><b class="text-fg">{{ $unsortedCount }} unsorted {{ Str::plural('photo', $unsortedCount) }}.</b> Ask Claude: <i>“Sort my progress photos”</i>. It sorts them into poses and tags the scene and lighting, so like-for-like photos can be compared.</p>
            </div>
        @endif

        {{-- Day's photos, with pose / scene / lighting pickers on each --}}
        @if ($dayPhotos->isNotEmpty())
            <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                @foreach ($dayPhotos as $p)
                    <div class="overflow-hidden rounded-xl border bg-raise {{ $p->isSorted() ? 'border-line' : 'border-amber/60' }}" wire:key="dp-{{ $p->id }}-{{ $p->pose }}-{{ $p->scene }}-{{ $p->lighting }}">
                        <div class="relative">
                            <img src="{{ $p->thumbUrl() }}" class="aspect-[3/4] w-full object-cover" alt="{{ $p->poseLabel() }}">
                            <button type="button" wire:click="delete({{ $p->id }})" wire:confirm="Delete this photo?" class="absolute right-1 top-1 grid size-7 place-items-center rounded-lg bg-black/60 text-white" aria-label="Delete photo"><x-icon name="trash" class="size-3.5" /></button>
                        </div>
                        <select x-on:change="$wire.setLabel({{ $p->id }}, 'pose', $event.target.value)" class="w-full border-0 border-t border-line bg-card px-2 py-1.5 text-[11px] font-medium {{ $p->isSorted() ? 'text-fg' : 'text-amber' }} focus:outline-none" aria-label="Pose">
                            <option value="" @selected(! $p->isSorted())>Unsorted</option>
                            @foreach ($poses as $k => $label)<option value="{{ $k }}" @selected($p->pose === $k)>{{ $label }}</option>@endforeach
                        </select>
                        @foreach (['scene' => $scenes, 'lighting' => $lightings] as $kind => $options)
                            @if ($options)
                                <select x-on:change="$wire.setLabel({{ $p->id }}, '{{ $kind }}', $event.target.value)" class="w-full border-0 border-t border-line bg-card px-2 py-1 text-[10px] text-dim focus:outline-none" aria-label="{{ ucfirst($kind) }}">
                                    <option value="" @selected(! $p->{$kind})>{{ $kind === 'scene' ? 'Scene?' : 'Lighting?' }}</option>
                                    @foreach ($options as $k => $label)<option value="{{ $k }}" @selected($p->{$kind} === $k)>{{ $label }}</option>@endforeach
                                </select>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Single shot with the camera --}}
        <details class="group rounded-xl border border-line bg-sunken">
            <summary class="flex cursor-pointer list-none items-center justify-between px-3.5 py-3 text-sm font-medium">
                <span class="flex items-center gap-2"><x-icon name="camera" class="size-4 text-mute" /> Take one photo with the camera</span>
                <x-icon name="chevron-down" class="size-4 text-mute transition group-open:rotate-180" />
            </summary>
            <div class="space-y-3 px-3.5 pb-3.5">
                <div class="grid grid-cols-3 gap-2">
                    @foreach (\Illuminate\Support\Arr::except($poses, ['other']) as $k => $label)
                        @php $has = $dayPhotos->contains('pose', $k); @endphp
                        <button type="button" wire:click="$set('pose', '{{ $k }}')" class="relative h-10 rounded-lg border text-xs font-medium {{ $pose === $k ? 'border-brand bg-brand/10 text-brand' : 'border-line bg-card text-dim' }}">
                            {{ $label }} @if ($has)<span class="absolute right-1.5 top-1.5 size-1.5 rounded-full bg-brand"></span>@endif
                        </button>
                    @endforeach
                </div>
                <div x-data="imageUploader('upload', { max: 1800 })">
                    <label class="btn-ghost w-full cursor-pointer" :class="busy && 'opacity-60 pointer-events-none'">
                        <x-icon name="camera" class="size-4" /> <span x-text="busy ? label : 'Take photo – {{ $poses[$pose] ?? $pose }}'"></span>
                        <input type="file" accept="image/*" capture="environment" class="hidden" x-on:change="pick">
                    </label>
                    <p x-show="error" x-text="error" class="mt-2 text-xs text-rose"></p>
                    @error('upload')<p class="mt-2 text-xs text-rose">{{ $message }}</p>@enderror
                </div>
            </div>
        </details>
        <div class="divider"></div>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
            <div class="col-span-2 sm:col-span-1"><label class="label">Weight (kg)</label><input type="number" step="0.05" inputmode="decimal" wire:model="weight" class="field num text-lg"></div>
            @foreach (['waist' => 'Waist (navel)', 'chest' => 'Chest', 'arm' => 'Arm', 'thigh' => 'Thigh'] as $k => $l)
                <div><label class="label">{{ $l }} cm</label><input type="number" step="0.1" inputmode="decimal" wire:model="m.{{ $k }}" class="field num text-lg"></div>
            @endforeach
        </div>
        <button wire:click="saveCheckin" class="btn-ghost w-full">Save weight & measurements</button>
        <p class="text-xs text-mute">Photos every 2 weeks are enough for comparisons (front, side, back – relaxed and flexed). Measurements every 2 weeks: waist at the navel, chest and arms.</p>
    </section>

    {{-- Compare --}}
    @if ($byDate->isNotEmpty())
        <section class="card card-pad">
            <div class="mb-3 flex items-center justify-between gap-3">
                <p class="eyebrow">Compare</p>
                <div class="flex rounded-lg border border-line bg-sunken p-0.5 text-xs font-medium">
                    <button type="button" wire:click="$set('compareMode', 'any')" class="rounded-md px-2.5 py-1 {{ $compareMode === 'any' ? 'bg-card text-fg shadow-sm' : 'text-mute' }}">Any dates</button>
                    <button type="button" wire:click="$set('compareMode', 'matched')" class="rounded-md px-2.5 py-1 {{ $compareMode === 'matched' ? 'bg-card text-fg shadow-sm' : 'text-mute' }}">Like-for-like</button>
                </div>
            </div>

            @if ($compareMode === 'matched' && ! $setups)
                <p class="py-4 text-center text-sm text-mute">No photos have a scene and lighting yet. Ask Claude to sort your photos, then compare photos taken in the same place and light.</p>
            @else
                @if ($compareMode === 'matched')
                    <select wire:model.live="compareSetup" class="field mb-2 h-10 text-sm" aria-label="Scene and lighting">
                        @foreach ($setups as $key => $setup)<option value="{{ $key }}">{{ $setup['label'] }} ({{ $setup['dates'] }} {{ Str::plural('date', $setup['dates']) }})</option>@endforeach
                    </select>
                @endif
                <div class="grid grid-cols-3 gap-2">
                    <select wire:model.live="compareA" class="field h-10 text-sm" aria-label="Before">@foreach ($dates as $d)<option value="{{ $d }}">{{ \Carbon\Carbon::parse($d)->format('j M') }}</option>@endforeach</select>
                    <select wire:model.live="comparePose" class="field h-10 text-sm" aria-label="Pose">@foreach ($comparePoses as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    <select wire:model.live="compareB" class="field h-10 text-sm" aria-label="After">@foreach ($dates as $d)<option value="{{ $d }}">{{ \Carbon\Carbon::parse($d)->format('j M') }}</option>@endforeach</select>
                </div>
                @if ($a && $b)
                    @php
                        $commonPoints = count(array_intersect_key($a->landmarks ?? [], $b->landmarks ?? [], \App\Support\PhotoAlignment::LANDMARKS));
                        $needsLandmarks = $a->id !== $b->id && ($a->landmarks === null || $b->landmarks === null);
                    @endphp
                    <div class="mx-auto mt-4 max-w-md" wire:key="cmp-{{ $a->id }}-{{ $b->id }}-{{ md5(json_encode($placements)) }}"
                         x-data="photoCompare(@js(['id' => $a->id] + $placements['a']), @js(['id' => $b->id] + $placements['b']), @js($aiEnabled && $needsLandmarks))">
                        {{-- Both photos share one frame; each is placed so the bodies line up (AI landmarks, or a hand alignment). Drag across the photo (or the slider) to compare. --}}
                        <div x-ref="frame" tabindex="0" class="relative isolate aspect-[3/4] select-none overflow-hidden rounded-2xl bg-raise outline-none"
                             :class="editing ? 'cursor-move ring-2 ring-brand' : 'cursor-ew-resize'" :style="editing ? 'touch-action:none' : 'touch-action:pan-y'"
                             @pointerdown="down($event)" @pointermove="move($event)" @pointerup="up($event)" @pointercancel="up($event)" @wheel="wheel($event)"
                             @keydown.arrow-left.prevent="nudge(-1, 0)" @keydown.arrow-right.prevent="nudge(1, 0)" @keydown.arrow-up.prevent="nudge(0, -1)" @keydown.arrow-down.prevent="nudge(0, 1)">
                            <div class="absolute inset-0 overflow-hidden" style="clip-path: inset(0 0 0 50%)" :style="editing ? '' : 'clip-path: inset(0 0 0 ' + pos + '%)'">
                                <img src="{{ $b->url() }}" draggable="false" class="pointer-events-none absolute h-auto w-full max-w-none" style="{{ \App\Support\PhotoAlignment::css($placements['b']['placement']) }}" :style="place('b') + (editing ? (view === 'diff' ? ';mix-blend-mode:difference' : ';opacity:' + ghost / 100) : '')" alt="After">
                            </div>
                            <div class="absolute inset-0 -z-10 overflow-hidden" style="clip-path: inset(0 50% 0 0)" :style="editing ? '' : 'clip-path: inset(0 ' + (100 - pos) + '% 0 0)'">
                                <img src="{{ $a->url() }}" draggable="false" class="pointer-events-none absolute h-auto w-full max-w-none" style="{{ \App\Support\PhotoAlignment::css($placements['a']['placement']) }}" :style="place('a')" alt="Before">
                            </div>
                            <div x-show="lining" x-cloak class="pointer-events-none absolute inset-0 flex items-center justify-center bg-black/40">
                                <span class="rounded-md bg-black/70 px-3 py-1.5 text-xs text-white">Lining the photos up…</span>
                            </div>
                            <template x-if="editing">
                                <div class="pointer-events-none absolute inset-0">
                                    @foreach ([10, 20, 30, 40, 50, 60, 70, 80, 90] as $line)
                                        <div class="absolute inset-x-0 h-px {{ $line === 50 ? 'bg-white/45' : 'bg-white/20' }}" style="top: {{ $line }}%"></div>
                                    @endforeach
                                    <div class="absolute inset-y-0 left-1/2 w-px bg-white/45"></div>
                                </div>
                            </template>
                            <div x-show="!editing" class="pointer-events-none absolute inset-y-0 w-0.5 -translate-x-1/2 bg-brand" style="left:50%" :style="'left:' + pos + '%'"></div>
                            <span class="pointer-events-none absolute left-2 top-2 rounded-md px-2 py-0.5 text-xs" :class="editing && moving === 'a' ? 'bg-brand text-brand-ink' : 'bg-black/70 text-white'">{{ $a->date->format('j M') }}@if ($a->weight) · {{ Format::kg($a->weight) }} kg @endif</span>
                            <span class="pointer-events-none absolute right-2 top-2 rounded-md px-2 py-0.5 text-xs" :class="editing && moving === 'b' ? 'bg-brand text-brand-ink' : 'bg-black/70 text-white'">{{ $b->date->format('j M') }}@if ($b->weight) · {{ Format::kg($b->weight) }} kg @endif</span>
                            <input x-show="!editing" type="range" min="0" max="100" step="0.1" x-model.number="pos" @pointerdown.stop @pointermove.stop class="absolute inset-x-4 bottom-4 accent-brand" aria-label="Before and after">
                        </div>

                        @if ($a->id !== $b->id)
                            <div x-show="!editing" class="mt-2 flex items-center justify-between gap-3">
                                <p class="text-xs text-mute">
                                    @if ($a->alignment || $b->alignment)
                                        Lined up by hand.
                                    @elseif ($commonPoints >= 2)
                                        Lined up by AI on {{ $commonPoints }} body points.
                                    @elseif ($needsLandmarks)
                                        {!! $aiEnabled ? 'Not lined up yet.' : 'Not lined up yet. Ask Claude to <i>“line up my progress photos”</i>, or align them by hand.' !!}
                                    @else
                                        Not enough of the body shows in both photos to line them up automatically. Align them by hand.
                                    @endif
                                </p>
                                <div class="flex shrink-0 gap-1.5">
                                    @if ($aiEnabled)
                                        <button type="button" @click="lineUp(true)" :disabled="lining" class="btn-ghost h-9 px-3 text-xs">Line up with AI</button>
                                    @endif
                                    <button type="button" @click="start()" class="btn-quiet h-9 px-3 text-xs">Adjust</button>
                                </div>
                            </div>
                            <div x-show="editing" x-cloak class="mt-3 space-y-3">
                                <p class="text-xs text-dim">Drag to move, pinch or scroll to zoom, twist with two fingers to rotate. Line up the shoulders, hips and feet using the grid.</p>
                                <div class="flex flex-wrap items-center gap-2 text-xs font-medium">
                                    <span class="text-mute">Move</span>
                                    <div class="flex rounded-lg border border-line bg-sunken p-0.5">
                                        <button type="button" @click="moving = 'a'" class="rounded-md px-2.5 py-1" :class="moving === 'a' ? 'bg-card text-fg shadow-sm' : 'text-mute'">{{ $a->date->format('j M') }}</button>
                                        <button type="button" @click="moving = 'b'" class="rounded-md px-2.5 py-1" :class="moving === 'b' ? 'bg-card text-fg shadow-sm' : 'text-mute'">{{ $b->date->format('j M') }}</button>
                                    </div>
                                    <div class="ml-auto flex rounded-lg border border-line bg-sunken p-0.5">
                                        <button type="button" @click="view = 'ghost'" class="rounded-md px-2.5 py-1" :class="view === 'ghost' ? 'bg-card text-fg shadow-sm' : 'text-mute'">Overlay</button>
                                        <button type="button" @click="view = 'diff'" class="rounded-md px-2.5 py-1" :class="view === 'diff' ? 'bg-card text-fg shadow-sm' : 'text-mute'">Difference</button>
                                    </div>
                                </div>
                                <label x-show="view === 'ghost'" class="flex items-center gap-3 text-xs text-mute"><span class="w-12">Fade</span><input type="range" min="0" max="100" x-model.number="ghost" class="flex-1 accent-brand"></label>
                                <label class="flex items-center gap-3 text-xs text-mute"><span class="w-12">Zoom</span><input type="range" min="0.5" max="2" step="0.002" x-model.number="t[moving].scale" class="flex-1 accent-brand"><span class="w-10 text-right tabular-nums" x-text="Math.round(t[moving].scale * 100) + '%'"></span></label>
                                <label class="flex items-center gap-3 text-xs text-mute"><span class="w-12">Rotate</span><input type="range" min="-15" max="15" step="0.1" x-model.number="t[moving].rotate" class="flex-1 accent-brand"><span class="w-10 text-right tabular-nums" x-text="t[moving].rotate.toFixed(1) + '°'"></span></label>
                                <div class="flex gap-2">
                                    <button type="button" @click="reset()" class="btn-quiet h-10 px-3 text-xs" title="Back to the AI line-up">Reset</button>
                                    <button type="button" @click="cancel()" class="btn-ghost ml-auto h-10 px-4 text-xs">Cancel</button>
                                    <button type="button" @click="save()" :disabled="saving || !dirty" class="btn-primary h-10 px-4 text-xs">Save alignment</button>
                                </div>
                                <p class="text-xs text-mute">Saved per photo and used in every comparison. Reset returns to the AI line-up.</p>
                            </div>
                        @endif
                    </div>
                    @if ($compareMode === 'matched')
                        <p class="mt-2 text-center text-xs text-mint">Same scene and lighting: {{ $a->setupLabel() }}</p>
                    @elseif ($a->setupKey() && $a->setupKey() === $b->setupKey())
                        <p class="mt-2 text-center text-xs text-mint">Same scene and lighting: {{ $a->setupLabel() }}</p>
                    @elseif ($a->setupKey() && $b->setupKey())
                        <p class="mt-2 text-center text-xs text-amber">Different conditions: {{ $a->setupLabel() }} vs {{ $b->setupLabel() }}. Light and location changes can look like physique changes.</p>
                    @else
                        <p class="mt-2 text-center text-xs text-mute">Scene and lighting unknown for {{ $a->setupKey() || $b->setupKey() ? 'one photo' : 'these photos' }}. Ask Claude to sort them for like-for-like comparisons.</p>
                    @endif
                @else
                    <p class="mt-4 text-center text-sm text-mute">No {{ Str::lower($comparePoses[$comparePose] ?? $comparePose) }} photo on one of those dates.</p>
                @endif

                @if ($series->count() > 1)
                    <div class="-mx-1 mt-4 flex gap-2 overflow-x-auto px-1 pb-1 no-scrollbar">
                        @foreach ($series as $p)
                            <button type="button" wire:key="series-{{ $p->id }}" wire:click="$set('compareB', '{{ $p->date->toDateString() }}')" class="relative w-20 shrink-0 overflow-hidden rounded-lg border-2 {{ $b?->id === $p->id ? 'border-brand' : ($a?->id === $p->id ? 'border-line' : 'border-transparent') }} bg-raise">
                                <img src="{{ $p->thumbUrl() }}" loading="lazy" class="aspect-[3/4] w-full object-cover" alt="{{ $p->date->format('j M') }}">
                                <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 px-1.5 pb-1 pt-3 text-left text-[10px]">{{ $p->date->format('j M') }}</span>
                            </button>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-mute">Every {{ Str::lower($comparePoses[$comparePose] ?? '') }} photo in this scene and light. Tap one to compare it.</p>
                @endif
            @endif
        </section>
    @endif

    {{-- Timeline + analyses --}}
    @foreach ($byDate as $d => $set)
        <section class="card card-pad" wire:key="day-{{ $d }}">
            <div class="mb-3 flex items-center justify-between gap-3">
                <div><p class="font-semibold">{{ \Carbon\Carbon::parse($d)->format('l j F') }}</p>
                    <p class="text-xs text-mute">{{ $set->count() }} {{ Str::plural('photo', $set->count()) }}@if ($set->first()->weight) · {{ Format::kg($set->first()->weight) }} kg @endif</p></div>
                @if ($aiEnabled)
                    <button wire:click="analyse('{{ $d }}')" wire:loading.attr="disabled" wire:target="analyse('{{ $d }}')" class="btn-ghost h-9 text-xs">
                        <x-icon name="sparkles" class="size-4 text-violet" /><span wire:loading.remove wire:target="analyse('{{ $d }}')">Analyse</span><span wire:loading wire:target="analyse('{{ $d }}')">Analysing…</span></button>
                @endif
            </div>
            <div class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1 no-scrollbar" x-data="{ zoom: null }">
                @foreach ($set as $p)
                    <button type="button" wire:key="tl-{{ $p->id }}" x-on:click="zoom = '{{ $p->url() }}'" class="relative w-28 shrink-0 overflow-hidden rounded-xl bg-raise">
                        <img src="{{ $p->thumbUrl() }}" loading="lazy" class="aspect-[3/4] w-full object-cover" alt="{{ $p->describe() }}">
                        <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 px-2 pb-1 pt-3 text-left text-[10px] leading-tight"><span class="{{ $p->isSorted() ? '' : 'text-amber' }}">{{ $p->poseLabel() }}</span>@if ($p->setupLabel())<br><span class="text-white/70">{{ $p->setupLabel() }}</span>@endif</span>
                    </button>
                @endforeach
                <template x-teleport="body"><div x-show="zoom" x-cloak x-on:click="zoom = null" class="fixed inset-0 z-[70] grid place-items-center bg-black/95 p-4"><img :src="zoom" class="max-h-full max-w-full rounded-xl"></div></template>
            </div>
            @foreach ($analyses[$d] ?? [] as $an)
                <div class="mt-4 rounded-xl border border-violet/25 bg-violet/5 p-4" x-data="{ open: {{ $loop->first ? 'true' : 'false' }} }">
                    <button type="button" class="flex w-full items-center justify-between gap-3 text-left" x-on:click="open = !open">
                        <span class="flex items-center gap-2 text-sm font-semibold"><x-icon name="sparkles" class="size-4 text-violet" /> {{ $an->source === 'app' ? 'AI analysis' : 'Claude\'s analysis' }}
                            @if ($an->scores['overall'] ?? null)<span class="chip-violet">{{ $an->scores['overall'] }}/100</span>@endif
                            @if ($an->body_fat_low)<span class="chip">~{{ Format::kg($an->body_fat_low) }}–{{ Format::kg($an->body_fat_high) }}% fat</span>@endif</span>
                        <x-icon name="chevron-down" class="size-4 text-mute" />
                    </button>
                    <div x-show="open" x-collapse class="mt-3 space-y-3 text-sm leading-relaxed text-dim">
                        <p>{{ $an->summary }}</p>
                        @if ($an->regions)
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach ($an->regions as $r)
                                    {{-- Claude may leave out optional fields (notes, change) over MCP. --}}
                                    <div class="rounded-lg bg-sunken p-2.5" wire:key="an-{{ $an->id }}-r-{{ $loop->index }}">
                                        <div class="flex items-center justify-between"><span class="font-medium capitalize text-fg">{{ $r['region'] ?? '' }}</span>
                                            <span class="flex items-center gap-2"><span class="text-[10px] uppercase {{ ($r['change'] ?? '') === 'improved' ? 'text-mint' : (($r['change'] ?? '') === 'regressed' ? 'text-rose' : 'text-mute') }}">{{ $r['change'] ?? '' }}</span>@isset($r['score'])<span class="num text-lg text-fg">{{ $r['score'] }}/10</span>@endisset</span></div>
                                        <div class="bar mt-1.5 h-1.5"><span style="width: {{ ($r['score'] ?? 0) * 10 }}%" class="!bg-violet"></span></div>
                                        @if (! empty($r['notes']))<p class="mt-1.5 text-xs">{{ $r['notes'] }}</p>@endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        @foreach (['comparison' => 'Compared to baseline', 'symmetry' => 'Symmetry', 'posture' => 'Posture', 'conditions' => 'Photo conditions'] as $k => $l)
                            @if (! empty($an->raw[$k]))<p><b class="text-fg">{{ $l }}:</b> {{ $an->raw[$k] }}</p>@endif
                        @endforeach
                        @foreach (['strengths' => 'Strengths', 'focus_areas' => 'Focus areas', 'actions' => 'Actions'] as $k => $l)
                            @if (! empty($an->recommendations[$k]))
                                <div><p class="font-semibold text-fg">{{ $l }}</p><ul class="mt-1 list-disc space-y-0.5 pl-5">@foreach ($an->recommendations[$k] as $x)<li>{{ $x }}</li>@endforeach</ul></div>
                            @endif
                        @endforeach
                        <p class="text-xs text-mute">{{ $an->created_at->format('j M H:i') }}{{ $an->model ? ' · '.$an->model : '' }}</p>
                    </div>
                </div>
            @endforeach
        </section>
    @endforeach

    @if ($byDate->isEmpty())
        <p class="py-6 text-center text-sm text-mute">No photos yet. Take your Day-1 set (front, side and back, relaxed and flexed) and upload them in any order.</p>
    @endif
    @unless ($aiEnabled)
        <p class="text-center text-xs text-mute">To analyse photos, ask Claude: “Analyse my latest progress photos” – it reads them over MCP and saves the analysis here.</p>
    @endunless
</div>
