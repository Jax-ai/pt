@php use App\Support\Format; $athlete = auth()->user(); @endphp
<div class="space-y-5">
    <header class="flex items-end justify-between pt-2">
        <div><p class="eyebrow">Everything you've logged</p><h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Progress</h1></div>
    </header>
    <div class="-mx-1 flex gap-2 overflow-x-auto px-1 no-scrollbar">
        <a href="{{ route('physique') }}" wire:navigate class="chip h-9 shrink-0 px-3.5"><x-icon name="body" class="size-4" /> Muscle map</a>
        <a href="{{ route('photos') }}" wire:navigate class="chip h-9 shrink-0 px-3.5"><x-icon name="camera" class="size-4" /> Progress pics</a>
        <a href="{{ route('scans') }}" wire:navigate class="chip h-9 shrink-0 px-3.5"><x-icon name="scan" class="size-4" /> Body scans</a>
        <a href="{{ route('history') }}" wire:navigate class="chip h-9 shrink-0 px-3.5"><x-icon name="history" class="size-4" /> Workout history</a>
        <a href="{{ route('log') }}" wire:navigate class="chip h-9 shrink-0 px-3.5"><x-icon name="note" class="size-4" /> Daily log</a>
    </div>

    {{-- Headline numbers --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @php $w0 = $weights->first(); $w1 = $weights->last(); @endphp
        <div class="card card-pad"><p class="eyebrow">Weight change</p><p class="num mt-1 text-3xl">{{ $w0 && $w1 ? Format::signed($w1['avg7'] - $w0['weight'], 1) : '–' }}<span class="text-base text-mute"> kg</span></p><p class="text-xs text-mute">since {{ $w0 ? \Carbon\Carbon::parse($w0['date'])->format('j M') : '–' }}</p></div>
        <div class="card card-pad"><p class="eyebrow">This week</p><p class="num mt-1 text-3xl">{{ $advice['change'] !== null ? Format::signed($advice['change'], 2) : '–' }}<span class="text-base text-mute"> kg</span></p><p class="text-xs text-mute">target +0.2–0.4</p></div>
        <div class="card card-pad"><p class="eyebrow">Sessions</p><p class="num mt-1 text-3xl">{{ $adherence['sessions_total'] }}</p><p class="text-xs text-mute">{{ $adherence['rate'] !== null ? $adherence['rate'].'% of planned' : 'no planned days yet' }}</p></div>
        <div class="card card-pad"><p class="eyebrow">Streak</p><p class="num mt-1 text-3xl">{{ $adherence['streak'] }}</p><p class="text-xs text-mute">days in a row</p></div>
    </div>

    <section class="card card-pad">
        <p class="eyebrow">Calories</p><p class="mt-1 text-sm text-dim">{{ $advice['message'] }}</p>
        @if ($weekly->isNotEmpty())
            <div class="mt-4 overflow-x-auto"><table class="w-full text-sm"><thead><tr class="text-left text-[11px] uppercase tracking-wider text-mute"><th class="py-2 font-medium">Week</th><th class="font-medium">Avg</th><th class="font-medium">Change</th><th class="font-medium">Weigh-ins</th></tr></thead><tbody>
                @foreach ($weekly as $i => $w)
                    @php $chg = $i > 0 ? $w['avg'] - $weekly[$i - 1]['avg'] : null; @endphp
                    <tr class="border-t border-line"><td class="py-2">{{ $w['week'] ? 'Week '.$w['week'] : 'Pre-program' }}</td><td class="num text-base">{{ Format::kg($w['avg']) }}</td>
                        <td class="{{ $chg === null ? '' : ($chg > 0.5 ? 'text-rose' : ($chg >= 0.2 ? 'text-mint' : 'text-amber')) }}">{{ $chg === null ? '–' : Format::signed($chg, 2) }}</td><td class="text-mute">{{ $w['n'] }}</td></tr>
                @endforeach
            </tbody></table></div>
        @endif
    </section>

    {{-- Strength --}}
    <section class="card card-pad" id="strength">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><p class="eyebrow">Strength · estimated 1RM</p>
            @if ($board->isNotEmpty())<select wire:model.live="exerciseId" class="field h-9 w-auto text-sm">@foreach ($board as $r)<option value="{{ $r['exercise']->id }}">{{ $r['exercise']->name }}</option>@endforeach</select>@endif</div>
        @if ($history->count() > 1)
            <div class="h-52" wire:ignore wire:key="hist-{{ $exerciseId }}" x-data x-init="ptChart($refs.c, () => ({ type: 'line', data: { labels: @js($history->pluck('date')->map(fn ($d) => \Carbon\Carbon::parse($d)->format('j M'))), datasets: [
                { label: 'e1RM', data: @js($history->pluck('e1rm')), borderColor: ptc('brand'), backgroundColor: ptc('brand', .08), fill: true, tension: .3 },
                { label: 'Top weight', data: @js($history->pluck('top_weight')), borderColor: ptc('sky'), borderDash: [4, 4], tension: .3 } ] },
                options: { plugins: { legend: { display: true, position: 'bottom', labels: { boxWidth: 10 } } }, scales: { y: { ticks: { callback: v => v + ' kg' } } } } }))"><canvas x-ref="c"></canvas></div>
        @elseif ($board->isNotEmpty())
            <p class="py-4 text-center text-sm text-mute">Two sessions of this lift are needed for a trend.</p>
        @endif
        <div class="mt-4 overflow-x-auto"><table class="w-full text-sm"><thead><tr class="text-left text-[11px] uppercase tracking-wider text-mute"><th class="py-2 font-medium">Lift</th><th class="font-medium">Best set</th><th class="text-right font-medium">e1RM</th><th class="text-right font-medium">4 wk</th><th class="text-right font-medium">Total</th></tr></thead><tbody>
            @forelse ($board as $r)
                <tr class="border-t border-line"><td class="py-2 pr-2"><a href="{{ route('exercises.show', $r['exercise']->slug) }}" wire:navigate class="hover:text-brand">{{ $r['exercise']->name }}</a></td><td class="whitespace-nowrap text-dim">{{ $r['top_set'] }}</td><td class="text-right num text-base">{{ Format::kg(round($r['best_e1rm'], 1)) }}</td>
                    <td class="text-right {{ ($r['change_4w'] ?? 0) > 0 ? 'text-mint' : 'text-mute' }}">{{ $r['change_4w'] !== null ? Format::signed($r['change_4w']) : '–' }}</td><td class="text-right {{ ($r['change_total'] ?? 0) > 0 ? 'text-mint' : 'text-mute' }}">{{ $r['change_total'] ? Format::signed($r['change_total']) : '–' }}</td></tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-mute">No lifts logged yet.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>

    <div class="grid gap-5 md:grid-cols-2">
        <section class="card card-pad">
            <p class="eyebrow mb-3">Training volume per week</p>
            @if ($weeklyVolume->isNotEmpty())
                <div class="h-48" wire:ignore x-data x-init="ptChart($refs.c, () => ({ type: 'bar', data: { labels: @js($weeklyVolume->pluck('week')), datasets: [{ data: @js($weeklyVolume->pluck('volume')), backgroundColor: ptc('brand'), borderRadius: 6 }] }, options: { scales: { y: { ticks: { callback: v => (v / 1000) + 't' } }, x: { grid: { display: false } } } } }))"><canvas x-ref="c"></canvas></div>
            @else <p class="py-6 text-center text-sm text-mute">No sessions yet.</p> @endif
        </section>
        <section class="card card-pad">
            <p class="eyebrow mb-3">Hard sets per muscle · 7 days (28-day avg/wk)</p>
            @forelse ($muscles28->keys()->merge($muscles->keys())->unique() as $m)
                <div class="mb-2 flex items-center gap-3 text-sm">
                    <span class="w-28 shrink-0 truncate capitalize text-dim">{{ $m }}</span>
                    <div class="bar flex-1"><span style="width: {{ min(100, ($muscles[$m] ?? 0) / 22 * 100) }}%"></span></div>
                    <span class="w-14 text-right num text-base">{{ $muscles[$m] ?? 0 }} <span class="text-xs text-mute">({{ round(($muscles28[$m] ?? 0) / 4) }})</span></span>
                </div>
            @empty <p class="py-6 text-center text-sm text-mute">No sets yet.</p> @endforelse
        </section>
    </div>

    @if ($measurements->isNotEmpty())
        <section class="card card-pad">
            <p class="eyebrow mb-3">Measurements (cm)</p>
            <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr class="text-left text-[11px] uppercase tracking-wider text-mute"><th class="py-2 font-medium">Date</th><th class="font-medium">Waist</th><th class="font-medium">Chest</th><th class="font-medium">Arm</th><th class="font-medium">Thigh</th></tr></thead><tbody>
                @foreach ($measurements as $m)<tr class="border-t border-line"><td class="py-2">{{ $m->date->format('j M') }}</td>@foreach (['waist', 'chest', 'arm', 'thigh'] as $k)<td class="num text-base">{{ $m->{$k} ? Format::kg($m->{$k}) : '–' }}</td>@endforeach</tr>@endforeach
            </tbody></table></div>
            <p class="mt-3 text-xs text-mute">Warning sign: waist up more than 2 cm over 4 weeks → cut 150 kcal.</p>
        </section>
    @endif

    <section class="card card-pad">
        <div class="mb-3 flex items-center justify-between"><p class="eyebrow">Last 14 days</p><a href="{{ route('log') }}" wire:navigate class="text-xs text-brand">Edit log</a></div>
        <div class="overflow-x-auto"><table class="w-full whitespace-nowrap text-sm"><thead><tr class="text-left text-[11px] uppercase tracking-wider text-mute"><th class="py-2 pr-3 font-medium">Day</th><th class="pr-3 font-medium">Weight</th><th class="pr-3 font-medium">Sleep</th><th class="pr-3 font-medium">Water</th><th class="pr-3 font-medium">Protein</th><th class="pr-3 font-medium">Steps</th><th class="font-medium">{{ $athlete->painShortLabel() ?? 'Pain' }}</th></tr></thead><tbody>
            @forelse ($daily as $d)
                <tr class="border-t border-line"><td class="py-2 pr-3">{{ $d->date->format('D j M') }}</td><td class="pr-3 num text-base">{{ $d->weight ? Format::kg($d->weight) : '–' }}</td><td class="pr-3 {{ $d->sleep_hours && $d->sleep_hours < 6 ? 'text-rose' : '' }}">{{ $d->sleep_hours ?? '–' }}</td><td class="pr-3">{{ $d->water_liters ?? '–' }}</td><td class="pr-3">{{ $d->protein_g ?? '–' }}</td><td class="pr-3">{{ $d->steps ? number_format($d->steps) : '–' }}</td><td class="{{ ($d->pain ?? 0) > $athlete->painLimit() ? 'text-rose' : '' }}">{{ $d->pain ?? '–' }}</td></tr>
            @empty <tr><td colspan="7" class="py-6 text-center text-mute">Nothing logged yet.</td></tr> @endforelse
        </tbody></table></div>
    </section>
</div>
