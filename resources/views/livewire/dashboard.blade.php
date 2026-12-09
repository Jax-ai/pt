@php use App\Support\Format; @endphp
<div class="space-y-5">
    {{-- Header --}}
    <header class="flex items-end justify-between gap-4 pt-2">
        <div>
            <p class="eyebrow">{{ $today->format('l, j F') }}</p>
            <h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">
                @if (! $status['has_program']) Hi {{ $athlete->firstName() }}
                @elseif (! $status['started']) Starts in {{ $status['days_to_start'] }} {{ Str::plural('day', $status['days_to_start']) }}
                @elseif ($status['finished']) Block complete
                @else Day {{ $status['day'] }} <span class="text-mute">/ {{ $status['total'] }}</span> @endif
            </h1>
        </div>
        @if ($status['phase'])
            <span class="{{ $status['phase']->is_deload ? 'chip-sky' : 'chip-brand' }} mb-1.5">{{ $status['phase']->label() }} · RIR {{ $status['phase']->rir }}</span>
        @endif
    </header>

    <x-install-app variant="banner" />

    @if ($status['has_program'])
        {{-- Program progress bar --}}
        <div class="card card-pad">
            <div class="mb-2 flex items-center justify-between text-xs text-dim">
                <span>{{ $status['start_date']->format('j M') }}</span>
                <span>{{ $status['started'] ? 'Week '.$status['week'].' · '.$status['days_left'].' days left' : 'Day 1 is '.$status['start_date']->format('D j M') }}</span>
                <span>{{ $status['end_date']->format('j M') }}</span>
            </div>
            <div class="relative h-3 overflow-hidden rounded-full bg-raise">
                @foreach ($phases as $p)
                    <div class="absolute inset-y-0 {{ $p->is_deload ? 'bg-sky/25' : 'bg-fg/[0.05]' }} border-r border-ink" style="left: {{ round(($p->start_day - 1) / $status['total'] * 100, 2) }}%; width: {{ round(($p->end_day - $p->start_day + 1) / $status['total'] * 100, 2) }}%" title="{{ $p->name }}"></div>
                @endforeach
                <div class="absolute inset-y-0 left-0 rounded-full bg-brand" style="width: {{ round($status['progress'] * 100, 1) }}%"></div>
            </div>
            <div class="mt-2 flex justify-between text-[10px] uppercase tracking-wider text-mute">
                @foreach ($phases->reject->is_deload->unique('name') as $p)<span>{{ $p->name }}</span>@endforeach
            </div>
        </div>
    @else
        {{-- New athlete: nothing planned yet --}}
        <section class="card card-pad">
            <p class="eyebrow">Getting started</p>
            <h2 class="mt-1 text-2xl font-semibold">Let's build your program</h2>
            <p class="mt-1 text-sm text-dim">Claude builds your program from your goal, body scan, photos and any injuries, then it shows up here day by day.</p>
            <ol class="mt-4 space-y-2 text-sm">
                <li class="flex gap-3"><span class="num w-5 text-brand">1</span><a href="{{ route('settings') }}#profile" wire:navigate class="text-dim hover:text-fg">Fill in your profile, goal and any injuries in <b class="text-fg">Settings</b></a></li>
                <li class="flex gap-3"><span class="num w-5 text-brand">2</span><a href="{{ route('settings') }}#claude" wire:navigate class="text-dim hover:text-fg">Connect Claude to the app (Settings → Claude) and sign in with this account</a></li>
                <li class="flex gap-3"><span class="num w-5 text-brand">3</span><a href="{{ route('scans') }}" wire:navigate class="text-dim hover:text-fg">Add your body scan and take your first progress photos</a></li>
                <li class="flex gap-3"><span class="num w-5 text-brand">4</span><span class="text-dim">Ask Claude: <i class="text-fg">“Build my program.”</i></span></li>
            </ol>
        </section>
    @endif

    @foreach ($warnings as $w)
        <div class="flex items-start gap-3 rounded-2xl border border-amber/30 bg-amber/10 p-4 text-sm text-amber"><x-icon name="alert" class="mt-0.5 size-5 shrink-0" />{{ $w['text'] }}</div>
    @endforeach

    <div class="grid gap-5 lg:grid-cols-5">
        {{-- Today's workout --}}
        <section class="card overflow-hidden lg:col-span-3">
            <div class="relative p-5">
                <div class="pointer-events-none absolute -right-10 -top-10 size-48 rounded-full bg-brand/10 blur-3xl"></div>
                <p class="eyebrow">Today</p>
                @if ($active)
                    <h2 class="mt-1 text-2xl font-semibold">{{ $active->title }}</h2>
                    <p class="mt-1 text-sm text-dim">In progress · started {{ $active->started_at->format('H:i') }}</p>
                    <a href="{{ route('train') }}" wire:navigate class="btn-primary btn-lg mt-5 w-full sm:w-auto"><x-icon name="play" class="size-5" /> Resume workout</a>
                @elseif ($doneToday)
                    <h2 class="mt-1 text-2xl font-semibold">{{ $doneToday->title }} <span class="text-mint">✓</span></h2>
                    <p class="mt-1 text-sm text-dim">Done in {{ $doneToday->durationMinutes() }} min · {{ $doneToday->summary['sets'] ?? 0 }} sets · {{ number_format($doneToday->summary['volume_kg'] ?? 0) }} kg volume</p>
                    @if (! empty($doneToday->summary['prs']))
                        <div class="mt-3 flex flex-wrap gap-2">@foreach ($doneToday->summary['prs'] as $pr)<span class="chip-brand"><x-icon name="trophy" class="size-3.5" /> {{ $pr['exercise'] }}</span>@endforeach</div>
                    @endif
                    <a href="{{ route('history.show', $doneToday) }}" wire:navigate class="btn-ghost mt-5">View session</a>
                @elseif ($workout)
                    <h2 class="mt-1 text-2xl font-semibold">{{ $workout->title }}</h2>
                    <p class="mt-1 text-sm text-dim">{{ $workout->focus }} @if($workout->duration)· {{ $workout->duration }}@endif</p>
                    @if ($workout->source !== 'program')<span class="chip-violet mt-2"><x-icon name="sparkles" class="size-3.5" /> Adjusted by {{ $workout->source === 'claude' ? 'Claude' : 'you' }}</span>@endif
                    <ul class="mt-4 space-y-1.5 text-sm">
                        @foreach ($workout->exercises->take(8) as $pe)
                            <li class="flex items-center justify-between gap-3"><span class="truncate text-dim">{{ $pe->exercise->name }}</span><span class="shrink-0 num text-base text-fg">{{ $pe->prescription() }}</span></li>
                        @endforeach
                    </ul>
                    @if ($workout->exercises->isNotEmpty())
                        <div class="mt-5 flex flex-wrap gap-2">
                            <a href="{{ route('train') }}" wire:navigate class="btn-primary btn-lg flex-1 sm:flex-none"><x-icon name="play" class="size-5" /> Start workout</a>
                            <a href="{{ route('today') }}" wire:navigate class="btn-ghost btn-lg">Details</a>
                        </div>
                    @endif
                @elseif ($status['has_program'] && ! $status['started'])
                    @php $needsTest = $hasTest && ! $testDone; @endphp
                    <h2 class="mt-1 text-2xl font-semibold">{{ $needsTest ? 'Strength test' : 'Rest day' }}</h2>
                    <p class="mt-1 text-sm text-dim">{{ $needsTest ? 'Test '.count($athlete->strengthTestProtocol()).' lifts to set your working weights for all '.$status['total'].' days. Allow 90–100 min.' : 'Rest before Day 1. Prep food, get 8 hours of sleep.' }}</p>
                    @if ($needsTest)
                        <a href="{{ route('strength-test') }}" wire:navigate class="btn-primary btn-lg mt-5"><x-icon name="trophy" class="size-5" /> Start strength test</a>
                    @endif
                @elseif (! $status['has_program'])
                    <h2 class="mt-1 text-2xl font-semibold">Nothing planned yet</h2>
                    <p class="mt-1 text-sm text-dim">Once Claude has built your program, today's workout shows here. You can still log a freestyle workout.</p>
                    <a href="{{ route('train') }}" wire:navigate class="btn-ghost btn-lg mt-5"><x-icon name="play" class="size-5" /> Freestyle workout</a>
                @else
                    <h2 class="mt-1 text-2xl font-semibold">Rest</h2>
                @endif
            </div>
            @if ($tomorrow && ! $active)
                <div class="flex items-center justify-between border-t border-line bg-sunken/50 px-5 py-3 text-sm">
                    <span class="text-mute">Tomorrow</span><span class="text-dim">{{ $tomorrow->title }}</span>
                </div>
            @endif
        </section>

        {{-- Weigh-in --}}
        <section class="card card-pad lg:col-span-2">
            <div class="flex items-start justify-between">
                <div>
                    <p class="eyebrow">Body weight</p>
                    <p class="mt-1 num text-5xl">{{ $latest ? Format::kg($latest->weight) : '–' }}<span class="ml-1 text-xl text-mute">kg</span></p>
                    <p class="text-xs text-mute">{{ $latest ? ($latest->date->isToday() ? 'Today' : $latest->date->format('j M')) : 'No weigh-ins yet' }}@if ($targetWeight !== null) · target today {{ Format::kg($targetWeight) }} kg @endif</p>
                </div>
                @if ($advice['change'] !== null)
                    <span class="{{ ['ok' => 'chip-brand', 'up' => 'chip-amber', 'down' => 'chip-rose', 'watch' => 'chip-amber'][$advice['status']] ?? 'chip' }}">{{ Format::signed($advice['change'], 2) }} kg/wk</span>
                @endif
            </div>
            <form wire:submit="saveWeight" class="mt-4 flex gap-2">
                <input type="number" step="0.05" inputmode="decimal" wire:model="weight" placeholder="Morning weight" class="field num text-xl">
                <button class="btn-primary h-12 px-5">Log</button>
            </form>
            <p class="mt-3 text-xs leading-relaxed text-dim">{{ $advice['message'] }}</p>
        </section>
    </div>

    {{-- Weight trend --}}
    <section class="card card-pad">
        <div class="mb-3 flex items-center justify-between">
            <div><p class="eyebrow">Weight trend</p><p class="text-sm text-dim">Daily · 7-day average{{ $chart['target'] ? ' · plan ('.Format::signed($weeklyRate, 1).' kg/week)' : '' }}</p></div>
            <a href="{{ route('progress') }}" wire:navigate class="btn-quiet h-9 text-xs">All stats <x-icon name="chevron-right" class="size-4" /></a>
        </div>
        <div class="h-56" wire:ignore x-data x-init="
            const d = @js($chart); const start = new Date(d.start + 'T00:00:00');
            const lbl = v => { const x = new Date(start); x.setDate(x.getDate() + v - 1); return x.toLocaleDateString(undefined, { day: 'numeric', month: 'short' }); };
            ptChart($refs.c, () => ({ type: 'line', data: { datasets: [
                { label: 'Plan', data: d.target, borderColor: ptc('brand', .4), borderDash: [6, 6], pointRadius: 0, borderWidth: 1.5 },
                { label: '7-day avg', data: d.avg, borderColor: ptc('brand'), pointRadius: 0, borderWidth: 2.5, tension: .3 },
                { label: 'Weight', data: d.weights, borderColor: 'transparent', backgroundColor: ptc('sky'), pointRadius: 3, showLine: false },
            ] }, options: { parsing: true, interaction: { mode: 'nearest', intersect: false },
                scales: { x: { type: 'linear', ticks: { callback: lbl, maxTicksLimit: 6 }, grid: { display: false } }, y: { suggestedMin: d.min ?? undefined, suggestedMax: d.max ?? undefined, ticks: { callback: v => v + ' kg' } } },
                plugins: { tooltip: { callbacks: { title: i => lbl(i[0].parsed.x) + ' (day ' + i[0].parsed.x + ')', label: i => i.dataset.label + ': ' + i.parsed.y + ' kg' } } } } }));
        "><canvas x-ref="c"></canvas></div>
    </section>

    <div class="grid gap-5 md:grid-cols-2">
        {{-- Body composition vs targets --}}
        <section class="card card-pad">
            <div class="mb-4 flex items-center justify-between">
                <div><p class="eyebrow">Body composition</p><p class="text-sm text-dim">Latest scan {{ $scan['latest']?->date->format('j M') ?? '–' }} → {{ $status['has_program'] ? 'Day-'.$status['total'].' targets' : 'targets' }}</p></div>
                <a href="{{ route('scans') }}" wire:navigate class="btn-quiet h-9 text-xs">Scans <x-icon name="chevron-right" class="size-4" /></a>
            </div>
            <div class="space-y-4">
                @forelse (collect(['weight', 'smm', 'ffm', 'body_fat_pct', 'phase_angle', 'ecw_tbw'])->filter(fn ($k) => isset($scan['items'][$k])) as $k)
                    @php $it = $scan['items'][$k]; $range = $it['min'] && $it['max'] ? Format::kg($it['min']).'–'.Format::kg($it['max']) : ($it['max'] ? '< '.Format::kg($it['max']) : '≥ '.Format::kg($it['min'])); @endphp
                    <div>
                        <div class="mb-1.5 flex items-baseline justify-between text-sm">
                            <span class="text-dim">{{ $it['label'] }}</span>
                            <span><span class="num text-lg">{{ $it['now'] !== null ? ($k === 'ecw_tbw' ? number_format($it['now'], 3) : Format::kg($it['now'])) : '–' }}</span><span class="text-xs text-mute">{{ $it['unit'] }} → {{ $range }}{{ $it['unit'] }}</span></span>
                        </div>
                        @if ($it['progress'] !== null)
                            <div class="bar"><span style="width: {{ round($it['progress'] * 100) }}%"></span></div>
                        @else
                            <div class="bar"><span class="!bg-mint/60" style="width: 100%"></span></div>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-mute">No body-composition targets yet. Claude sets them from your first scan and your goal.</p>
                @endforelse
            </div>
            @if ($nextScan)<p class="mt-4 text-xs text-mute">Next scan: Day {{ $nextScan['day'] }} ({{ $nextScan['date']->format('j M') }}) – morning, after the toilet, before food, drink or training.</p>@endif
        </section>

        <div class="space-y-5">
            {{-- Nutrition --}}
            @if ($nutrition)
                <section class="card card-pad">
                    <div class="mb-3 flex items-center justify-between"><p class="eyebrow">Today's nutrition</p><span class="text-xs text-mute">{{ $nutrition->reason }}</span></div>
                    <div class="grid grid-cols-4 gap-2 text-center">
                        @foreach ([['kcal', number_format($nutrition->calories), 'text-brand'], ['protein', $nutrition->protein_min.'–'.$nutrition->protein_max.'g', 'text-sky'], ['carbs', $nutrition->carbs.'g', 'text-amber'], ['fat', $nutrition->fat_min.'–'.$nutrition->fat_max.'g', 'text-violet']] as [$l, $v, $c])
                            <div class="rounded-xl bg-sunken p-2.5"><p class="num text-xl {{ $c }}">{{ $v }}</p><p class="text-[11px] uppercase tracking-wider text-mute">{{ $l }}</p></div>
                        @endforeach
                    </div>
                    <p class="mt-3 text-xs text-dim">3–4 L water · 7–9 h sleep{{ $athlete->goalEnum() === \App\Support\Goal::LeanBulk ? ' · 5 g creatine' : '' }} · {{ $athlete->goalEnum()->direction() < 0 ? '8–10k' : '7–9k' }} steps</p>
                </section>
            @endif

            {{-- Consistency --}}
            <section class="card card-pad">
                <p class="eyebrow mb-3">Consistency</p>
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-xl bg-sunken p-3"><p class="num text-3xl">{{ $adherence['streak'] }}</p><p class="text-[11px] uppercase tracking-wider text-mute">Day streak</p></div>
                    <div class="rounded-xl bg-sunken p-3"><p class="num text-3xl">{{ $adherence['rate'] !== null ? $adherence['rate'].'%' : '–' }}</p><p class="text-[11px] uppercase tracking-wider text-mute">Adherence</p></div>
                    <div class="rounded-xl bg-sunken p-3"><p class="num text-3xl">{{ $adherence['sessions_total'] }}</p><p class="text-[11px] uppercase tracking-wider text-mute">Sessions</p></div>
                </div>
            </section>
        </div>
    </div>

    <div class="grid gap-5 md:grid-cols-2">
        {{-- Strength --}}
        <section class="card card-pad">
            <div class="mb-3 flex items-center justify-between"><p class="eyebrow">Strength (est. 1RM)</p><a href="{{ route('progress') }}#strength" class="btn-quiet h-9 text-xs">More <x-icon name="chevron-right" class="size-4" /></a></div>
            @forelse ($strength as $row)
                <div class="flex items-center justify-between border-b border-line py-2.5 last:border-0">
                    <div class="min-w-0"><p class="truncate text-sm">{{ $row['exercise']->name }}</p><p class="text-xs text-mute">Top set {{ $row['top_set'] }}</p></div>
                    <div class="text-right"><p class="num text-xl">{{ Format::kg(round($row['best_e1rm'], 1)) }}</p>
                        @if ($row['change_total'])<p class="text-xs {{ $row['change_total'] > 0 ? 'text-mint' : 'text-rose' }}">{{ Format::signed($row['change_total']) }} kg</p>@endif</div>
                </div>
            @empty
                <p class="py-6 text-center text-sm text-mute">Log your first workout to see strength trends.</p>
            @endforelse
        </section>

        {{-- Weekly volume --}}
        <section class="card card-pad">
            <p class="eyebrow mb-3">Hard sets · last 7 days</p>
            @forelse ($muscles as $m => $n)
                <div class="mb-2 flex items-center gap-3 text-sm">
                    <span class="w-28 shrink-0 truncate capitalize text-dim">{{ $m }}</span>
                    <div class="bar flex-1"><span style="width: {{ min(100, $n / 22 * 100) }}%" class="{{ $n >= 10 ? '' : '!bg-sky' }}"></span></div>
                    <span class="w-6 text-right num text-base">{{ $n }}</span>
                </div>
            @empty
                <p class="py-6 text-center text-sm text-mute">No sets logged this week yet.</p>
            @endforelse
            @if ($muscles->isNotEmpty())<p class="mt-3 text-xs text-mute">Most muscles grow best on 10–20 hard sets a week.</p>@endif
        </section>
    </div>

    {{-- Coach notes --}}
    <section class="card card-pad">
        <div class="mb-3 flex items-center gap-2"><x-icon name="sparkles" class="size-4 text-violet" /><p class="eyebrow">Coach notes from Claude</p></div>
        <div class="space-y-4">
            @forelse ($notes as $note)
                <article class="rounded-xl bg-sunken p-4" x-data="{ open: false }">
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="font-semibold">{{ $note->title }}</h3>
                        <span class="shrink-0 text-xs text-mute">{{ $note->date->format('j M') }}</span>
                    </div>
                    <div class="prose-coach mt-2 text-sm leading-relaxed text-dim" :class="open ? '' : 'line-clamp-4'">{!! nl2br(e($note->body)) !!}</div>
                    <button class="mt-1 text-xs text-brand" x-on:click="open = !open" x-text="open ? 'Less' : 'More'"></button>
                </article>
            @empty
                <p class="text-sm text-mute">No notes yet. Ask Claude for a weekly review – it will appear here.</p>
            @endforelse
        </div>
    </section>

    {{-- Quick links --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([['photos', 'Progress pics', 'camera', $lastPhoto ? 'Last '.$lastPhoto->date->format('j M') : 'None yet'], ['scans', 'Body scans', 'scan', $scanCount.' '.Str::plural('scan', $scanCount)], $hasTest ? ['strength-test', 'Strength test', 'trophy', $testDone ? 'Completed' : 'Not done'] : ['physique', 'Muscle map', 'sparkles', '3D body'], ['exercises', 'Exercise library', 'book', 'Form & demos']] as [$r, $l, $i, $sub])
            <a href="{{ route($r) }}" wire:navigate class="card card-pad flex flex-col gap-3 transition hover:border-line-2">
                <x-icon :name="$i" class="size-6 text-brand" />
                <div><p class="text-sm font-semibold">{{ $l }}</p><p class="text-xs text-mute">{{ $sub }}</p></div>
            </a>
        @endforeach
    </div>
</div>
