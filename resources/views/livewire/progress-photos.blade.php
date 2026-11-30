@php use App\Support\Format; @endphp
<div class="space-y-5">
    <header class="flex items-end justify-between pt-2">
        <div><p class="eyebrow">Same light · same time · same poses</p><h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Progress pics</h1></div>
        <a href="{{ route('scans') }}" wire:navigate class="btn-quiet text-xs">Scans <x-icon name="chevron-right" class="size-4" /></a>
    </header>

    {{-- Capture --}}
    <section class="card card-pad space-y-4">
        <div class="flex items-center justify-between gap-3">
            <p class="eyebrow">Check-in</p>
            <input type="date" wire:model.live="date" class="field h-9 w-auto text-sm">
        </div>
        <div>
            <p class="label">Pose</p>
            <div class="grid grid-cols-3 gap-2">
                @foreach (array_slice($poses, 0, 6, true) as $k => $label)
                    @php $has = $dayPhotos->contains('pose', $k); @endphp
                    <button type="button" wire:click="$set('pose', '{{ $k }}')" class="relative h-11 rounded-xl border text-xs font-medium {{ $pose === $k ? 'border-brand bg-brand/10 text-brand' : 'border-line bg-base text-dim' }}">
                        {{ $label }} @if ($has)<span class="absolute right-1.5 top-1.5 size-1.5 rounded-full bg-brand"></span>@endif
                    </button>
                @endforeach
            </div>
        </div>
        <div x-data="imageUploader('upload', { max: 1800 })">
            <label class="btn-primary btn-lg w-full cursor-pointer" :class="busy && 'opacity-60 pointer-events-none'">
                <x-icon name="camera" class="size-5" /> <span x-text="busy ? 'Uploading ' + progress + '%' : 'Take / choose photo – {{ $poses[$pose] }}'"></span>
                <input type="file" accept="image/*" capture="environment" class="hidden" x-on:change="pick">
            </label>
            <p x-show="error" x-text="error" class="mt-2 text-xs text-rose"></p>
            @error('upload')<p class="mt-2 text-xs text-rose">{{ $message }}</p>@enderror
        </div>
        @if ($dayPhotos->isNotEmpty())
            <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                @foreach ($dayPhotos as $p)
                    <div class="group relative overflow-hidden rounded-xl bg-raise" wire:key="dp-{{ $p->id }}">
                        <img src="{{ $p->thumbUrl() }}" class="aspect-[3/4] w-full object-cover" alt="{{ $p->poseLabel() }}">
                        <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 px-2 pb-1.5 pt-4 text-[10px] font-medium">{{ $p->poseLabel() }}</span>
                        <button type="button" wire:click="delete({{ $p->id }})" wire:confirm="Delete this photo?" class="absolute right-1 top-1 grid size-7 place-items-center rounded-lg bg-black/60 text-white"><x-icon name="trash" class="size-3.5" /></button>
                    </div>
                @endforeach
            </div>
        @endif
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
    @if ($dates->count() >= 1)
        <section class="card card-pad">
            <p class="eyebrow mb-3">Compare</p>
            <div class="grid grid-cols-3 gap-2">
                <select wire:model.live="compareA" class="field h-10 text-sm">@foreach ($dates as $d)<option value="{{ $d }}">{{ \Carbon\Carbon::parse($d)->format('j M') }}</option>@endforeach</select>
                <select wire:model.live="comparePose" class="field h-10 text-sm">@foreach ($poses as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                <select wire:model.live="compareB" class="field h-10 text-sm">@foreach ($dates as $d)<option value="{{ $d }}">{{ \Carbon\Carbon::parse($d)->format('j M') }}</option>@endforeach</select>
            </div>
            @if ($a && $b)
                <div class="relative mx-auto mt-4 aspect-[3/4] max-w-md select-none overflow-hidden rounded-2xl bg-raise" x-data="{ pos: 50 }" wire:key="cmp-{{ $a->id }}-{{ $b->id }}">
                    <img src="{{ $b->url() }}" class="absolute inset-0 size-full object-cover" alt="After">
                    <div class="absolute inset-0 overflow-hidden" :style="'clip-path: inset(0 ' + (100 - pos) + '% 0 0)'"><img src="{{ $a->url() }}" class="absolute inset-0 size-full object-cover" alt="Before"></div>
                    <div class="absolute inset-y-0 w-0.5 bg-brand" :style="'left:' + pos + '%'"></div>
                    <span class="absolute left-2 top-2 rounded-md bg-black/70 px-2 py-0.5 text-xs">{{ $a->date->format('j M') }}@if ($a->weight) · {{ Format::kg($a->weight) }} kg @endif</span>
                    <span class="absolute right-2 top-2 rounded-md bg-black/70 px-2 py-0.5 text-xs">{{ $b->date->format('j M') }}@if ($b->weight) · {{ Format::kg($b->weight) }} kg @endif</span>
                    <input type="range" min="0" max="100" x-model="pos" class="absolute inset-x-4 bottom-4 accent-brand">
                </div>
            @else
                <p class="mt-4 text-center text-sm text-mute">No {{ Str::lower($poses[$comparePose]) }} photo on one of those dates.</p>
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
                    <button type="button" x-on:click="zoom = '{{ $p->url() }}'" class="relative w-28 shrink-0 overflow-hidden rounded-xl bg-raise">
                        <img src="{{ $p->thumbUrl() }}" loading="lazy" class="aspect-[3/4] w-full object-cover" alt="">
                        <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 px-2 pb-1 pt-3 text-left text-[10px]">{{ $p->poseLabel() }}</span>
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
                                    <div class="rounded-lg bg-base p-2.5">
                                        <div class="flex items-center justify-between"><span class="font-medium capitalize text-fg">{{ $r['region'] }}</span>
                                            <span class="flex items-center gap-2"><span class="text-[10px] uppercase {{ ($r['change'] ?? '') === 'improved' ? 'text-mint' : (($r['change'] ?? '') === 'regressed' ? 'text-rose' : 'text-mute') }}">{{ $r['change'] ?? '' }}</span><span class="num text-lg text-fg">{{ $r['score'] }}/10</span></span></div>
                                        <div class="bar mt-1.5 h-1.5"><span style="width: {{ ($r['score'] ?? 0) * 10 }}%" class="!bg-violet"></span></div>
                                        <p class="mt-1.5 text-xs">{{ $r['notes'] }}</p>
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
        <p class="py-6 text-center text-sm text-mute">No photos yet. Take your Day-1 set: front, side and back, relaxed and flexed.</p>
    @endif
    @unless ($aiEnabled)
        <p class="text-center text-xs text-mute">To analyse photos, ask Claude: “Analyse my latest progress photos” – it reads them over MCP and saves the analysis here.</p>
    @endunless
</div>
