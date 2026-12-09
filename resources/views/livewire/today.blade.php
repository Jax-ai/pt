@php use App\Support\Format; use App\Support\Supersets; @endphp
<div class="space-y-5">
    <header class="flex items-center justify-between gap-3 pt-2">
        <a href="{{ route('today', $d->subDay()->toDateString()) }}" wire:navigate class="btn-ghost size-11 p-0"><x-icon name="chevron-left" /></a>
        <div class="text-center">
            <p class="eyebrow">{{ ! $hasProgram ? $d->format('l') : ($dayNumber >= 1 && $dayNumber <= $totalDays ? 'Day '.$dayNumber.' of '.$totalDays : ($dayNumber < 1 ? 'Before the program' : 'After the program')) }}</p>
            <h1 class="font-display text-3xl tracking-tight">{{ $isToday ? 'Today' : $d->format('D j M') }}</h1>
        </div>
        <a href="{{ route('today', $d->addDay()->toDateString()) }}" wire:navigate class="btn-ghost size-11 p-0"><x-icon name="chevron-right" /></a>
    </header>

    @if (! $isToday)
        <div class="text-center"><a href="{{ route('today') }}" wire:navigate class="text-sm text-brand">Back to today</a></div>
    @endif

    @if ($workout)
        <section class="card card-pad">
            <div class="flex flex-wrap items-center gap-2">
                <span class="chip">{{ $workout->typeLabel() }}</span>
                @if ($phase)<span class="{{ $phase->is_deload ? 'chip-sky' : 'chip-brand' }}">{{ $phase->label() }} · RIR {{ $phase->rir }}</span>@endif
                @if ($workout->source !== 'program')<span class="chip-violet"><x-icon name="sparkles" class="size-3.5" /> {{ $workout->source === 'claude' ? 'Built by Claude' : 'Custom' }}</span>@endif
                @if ($workout->gym)<span class="chip"><x-icon name="pin" class="size-3.5" /> {{ $workout->gym->name }}</span>@endif
            </div>
            <h2 class="mt-3 text-2xl font-semibold">{{ $workout->title }}</h2>
            <p class="mt-1 text-sm text-dim">{{ $workout->focus }} @if($workout->duration)· {{ $workout->duration }}@endif</p>
            @if ($workout->notes)
                <div class="mt-4 rounded-xl bg-sunken p-3.5 text-sm leading-relaxed text-dim">{!! nl2br(e($workout->notes)) !!}</div>
            @endif
            @if ($phase?->notes && ! $phase->is_deload)
                <p class="mt-3 text-xs leading-relaxed text-mute">{{ $phase->notes }}</p>
            @endif
            @if ($isToday && $workout->exercises->isNotEmpty())
                @if ($sessions->where('status', 'completed')->isNotEmpty())
                    <a href="{{ route('history.show', $sessions->where('status', 'completed')->first()) }}" wire:navigate class="btn-ghost btn-lg mt-5 w-full"><x-icon name="check" class="size-5 text-mint" /> Completed – view session</a>
                @else
                    <a href="{{ route('train') }}" wire:navigate class="btn-primary btn-lg mt-5 w-full"><x-icon name="play" class="size-5" /> {{ $active ? 'Resume workout' : 'Start this workout' }}</a>
                @endif
            @endif
        </section>

        <p class="px-1 text-xs text-mute">Warm-up: 5 min on the bike, then 2–3 warm-up sets on the first exercise. Rest 2–3 min on compounds, 60–90 s on isolation.</p>

        <div class="space-y-3">
            @php $byId = collect($rows)->keyBy(fn ($r) => $r['pe']->id); @endphp
            @foreach (Supersets::blocks(collect($rows)->pluck('pe')) as $block)
              <x-superset :block="$block">
              @foreach ($block['items'] as $pe)
                @php $row = $byId[$pe->id]; $ex = $pe->exercise; @endphp
                <article class="card flex gap-3.5 p-3.5">
                    <x-exercise-sheet :exercise="$ex" class="shrink-0">
                        <x-demo :exercise="$ex" class="size-24 rounded-xl sm:size-28" />
                    </x-exercise-sheet>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <h3 class="font-semibold leading-snug"><x-superset-label :block="$block" :exercise="$pe" class="mr-1.5 align-text-bottom" />{{ $ex->name }}</h3>
                            <span class="shrink-0 num text-lg">{{ $pe->prescription() }}</span>
                        </div>
                        <p class="text-xs text-mute">{{ $ex->muscleLabel() }}@if ($pe->target_rir) · RIR {{ $pe->target_rir }}@endif</p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @if ($row['suggest']['weight'])<span class="chip-brand"><x-icon name="weight" class="size-3.5" /> {{ Format::kg($row['suggest']['weight']) }} {{ $ex->loadLabel() }}</span>@endif
                            @if ($row['last'])<span class="chip">Last: {{ $row['last']['text'] }}</span>@endif
                            @if ($pe->technique)<span class="chip-amber">{{ $pe->technique }}</span>@endif
                            <x-joint-chips :exercise="$ex" />
                        </div>
                        @if ($pe->notes)<p class="mt-2 text-xs text-dim">{{ $pe->notes }}</p>@endif
                    </div>
                </article>
              @endforeach
              </x-superset>
            @endforeach
        </div>
    @else
        <section class="card card-pad text-center">
            @php $preProgram = $hasProgram && $dayNumber < 1; @endphp
            <p class="text-lg font-semibold">{{ $preProgram ? 'Pre-program' : 'Nothing planned' }}</p>
            <p class="mt-1 text-sm text-dim">{{ $preProgram && $hasTest ? 'Do the strength test before Day 1 so your working weights are set.' : ($hasProgram ? 'Ask Claude to build a workout for this day.' : 'Ask Claude to build your program, or start a freestyle workout.') }}</p>
            @if ($preProgram && $hasTest)<a href="{{ route('strength-test') }}" wire:navigate class="btn-primary mt-4">Strength test</a>@endif
        </section>
    @endif

    <div class="flex justify-center"><a href="{{ route('program') }}" wire:navigate class="btn-quiet"><x-icon name="calendar" class="size-4" /> {{ $hasProgram ? 'Full '.$totalDays.'-day calendar' : 'Program' }}</a></div>
</div>
