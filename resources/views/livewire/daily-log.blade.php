@php use App\Support\Format; @endphp
<div class="space-y-5">
    <header class="flex items-end justify-between gap-3 pt-2">
        <div><p class="eyebrow">Weight · sleep · water · food</p><h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Daily log</h1></div>
        <input type="date" wire:model.live="date" class="field h-10 w-auto text-sm">
    </header>
    <form wire:submit="save" class="card card-pad space-y-4">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            @foreach (['weight' => ['Morning weight', 'kg', '0.05'], 'sleep_hours' => ['Sleep', 'h', '0.25'], 'water_liters' => ['Water', 'L', '0.25'], 'protein_g' => ['Protein', 'g', '1'], 'calories' => ['Calories', 'kcal', '1'], 'steps' => ['Steps', '', '1']] as $k => [$l, $u, $st])
                <div><label class="label">{{ $l }} {{ $u ? '('.$u.')' : '' }}</label><input type="number" step="{{ $st }}" inputmode="decimal" wire:model="f.{{ $k }}" class="field num text-lg"></div>
            @endforeach
        </div>
        @foreach (['energy' => 'Energy', 'soreness' => 'Soreness'] as $k => $l)
            <div><p class="label">{{ $l }}</p><div class="grid grid-cols-5 gap-2">@for ($v = 1; $v <= 5; $v++)<button type="button" wire:click="$set('f.{{ $k }}', {{ $v }})" class="h-10 rounded-xl border num text-lg {{ (int) ($f[$k] ?? 0) === $v ? 'border-brand bg-brand/10 text-brand' : 'border-line bg-sunken text-dim' }}">{{ $v }}</button>@endfor</div></div>
        @endforeach
        @if ($athlete->painLabel())
            <div x-data="{ k: @entangle('f.pain') }"><div class="flex justify-between"><span class="label">{{ $athlete->painLabel() }}</span><span class="num text-base" :class="k > {{ $athlete->painLimit() }} && 'text-rose'" x-text="(k ?? 0) + '/10'"></span></div><input type="range" min="0" max="10" x-model.number="k" class="w-full accent-brand"></div>
        @endif
        <label class="flex items-center gap-3 text-sm"><input type="checkbox" wire:model="f.creatine" class="size-5 accent-brand"> Took 5 g creatine</label>
        @if ($athlete->isFemale())
            <label class="flex items-center gap-3 text-sm"><input type="checkbox" wire:model="f.period" class="size-5 accent-brand"> On my period (water and weight can swing a little)</label>
        @endif
        <textarea wire:model="f.notes" rows="2" placeholder="Notes" class="field text-sm"></textarea>
        <button class="btn-primary btn-lg w-full">Save day</button>
    </form>
    <section class="card card-pad">
        <p class="eyebrow mb-2">Recent</p>
        @foreach ($recent as $r)
            <button type="button" wire:click="$set('date', '{{ $r->date->toDateString() }}')" class="flex w-full items-center justify-between border-b border-line py-2.5 text-sm last:border-0">
                <span class="text-dim">{{ $r->date->format('D j M') }}</span><span class="num text-lg">{{ $r->weight ? Format::kg($r->weight).' kg' : '–' }}</span>
            </button>
        @endforeach
    </section>
</div>
