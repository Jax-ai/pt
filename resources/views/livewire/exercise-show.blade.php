@php use App\Support\Format; @endphp
<div class="space-y-5">
    <a href="{{ route('exercises') }}" wire:navigate class="btn-quiet -ml-3 mt-2"><x-icon name="chevron-left" class="size-4" /> Library</a>
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="space-y-4">
            <x-demo :exercise="$ex" class="aspect-[4/3] w-full rounded-3xl" />
            <a href="{{ $ex->videoSearchUrl() }}" target="_blank" rel="noopener" class="btn-ghost w-full"><x-icon name="video" class="size-4" /> {{ $ex->video_url ? 'Watch form video' : 'Find a form video on YouTube' }}</a>
        </div>
        <div class="space-y-5">
            <div>
                <h1 class="text-3xl font-semibold leading-tight">{{ $ex->name }}</h1>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ($ex->primary_muscles ?? [] as $m)<span class="chip-brand capitalize">{{ $m }}</span>@endforeach
                    @foreach ($ex->secondary_muscles ?? [] as $m)<span class="chip capitalize">{{ $m }}</span>@endforeach
                    <span class="chip capitalize">{{ $ex->mechanic }}</span>
                    @if ($ex->knee_sensitive)<span class="chip-amber">Knee-sensitive</span>@endif
                </div>
            </div>
            @if ($ex->knee_notes)<div class="flex gap-3 rounded-xl border border-amber/30 bg-amber/10 p-3 text-sm text-amber"><x-icon name="alert" class="mt-0.5 size-4 shrink-0" />{{ $ex->knee_notes }}</div>@endif
            @if ($ex->cues)<div><p class="eyebrow mb-2">Key cues</p><div class="flex flex-wrap gap-2">@foreach ($ex->cues as $c)<span class="chip-brand">{{ $c }}</span>@endforeach</div></div>@endif
            <div><p class="eyebrow mb-2">How to do it</p>
                <ol class="space-y-2.5 text-sm leading-relaxed text-dim">@foreach ($ex->instructions ?? [] as $s)<li class="flex gap-3"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-raise text-xs font-semibold text-fg">{{ $loop->iteration }}</span>{{ $s }}</li>@endforeach</ol></div>
            @if ($ex->mistakes)<div><p class="eyebrow mb-2">Avoid</p><ul class="space-y-1.5 text-sm text-dim">@foreach ($ex->mistakes as $m)<li class="flex gap-2"><x-icon name="x" class="mt-0.5 size-4 shrink-0 text-rose" />{{ $m }}</li>@endforeach</ul></div>@endif
            @if ($ex->safety)<p class="text-sm text-dim"><b class="text-fg">Safety:</b> {{ $ex->safety }}</p>@endif
            @if ($ex->equipment)<p class="text-xs text-mute">Equipment: {{ collect($ex->equipment)->map(fn ($k) => collect(config('pt.equipment'))->collapse()[$k] ?? $k)->implode(', ') }}</p>@endif
            @if ($ex->weight_note)<p class="text-xs text-mute">{{ $ex->weight_note }}</p>@endif
        </div>
    </div>

    @if ($history->count() || $testE1rm)
        <section class="card card-pad">
            <div class="mb-3 flex items-center justify-between"><p class="eyebrow">Estimated 1RM</p>@if ($testE1rm)<span class="chip">Test: {{ Format::kg($testE1rm) }} kg</span>@endif</div>
            @if ($history->count() > 1)
                <div class="h-48" wire:ignore x-data x-init="ptChart($refs.c, () => ({ type: 'line', data: { labels: @js($history->pluck('date')->map(fn ($d) => \Carbon\Carbon::parse($d)->format('j M'))), datasets: [{ data: @js($history->pluck('e1rm')), borderColor: ptc('brand'), backgroundColor: ptc('brand', .1), fill: true, tension: .3, pointRadius: 3 }] }, options: { scales: { y: { ticks: { callback: v => v + ' kg' } }, x: { grid: { display: false } } } } }))"><canvas x-ref="c"></canvas></div>
            @endif
        </section>
    @endif

    @if ($recent->isNotEmpty())
        <section class="card card-pad">
            <p class="eyebrow mb-3">Recent sessions</p>
            @foreach ($recent as $se)
                <div class="flex items-start justify-between gap-3 border-b border-line py-2.5 last:border-0">
                    <span class="text-sm text-dim">{{ $se->session->date->format('D j M') }}</span>
                    <span class="text-right text-sm">{{ $se->sets->map(fn ($s) => $s->reps ? Format::kg($s->weight).'×'.$s->reps.($s->is_failure ? '✕' : '') : Format::duration((int) $s->duration_seconds))->implode(', ') }}</span>
                </div>
            @endforeach
        </section>
    @endif

    @if ($alternatives->isNotEmpty())
        <section>
            <p class="eyebrow mb-3 px-1">Swaps</p>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ($alternatives as $alt)
                    <a href="{{ route('exercises.show', $alt->slug) }}" wire:navigate class="card overflow-hidden"><x-demo :exercise="$alt" class="aspect-[4/3] w-full" /><p class="p-2.5 text-sm font-medium">{{ $alt->name }}</p></a>
                @endforeach
            </div>
        </section>
    @endif
</div>
