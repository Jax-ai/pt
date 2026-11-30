<div class="space-y-5">
    <header class="pt-2"><p class="eyebrow">1 Dec 2026 → 10 Mar 2027</p><h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">100-day program</h1></header>
    <div class="grid gap-3 sm:grid-cols-2">
        @foreach ($phases as $p)
            <div class="card card-pad {{ $p->is_deload ? '!border-sky/30' : '' }}">
                <div class="flex items-center justify-between"><p class="font-semibold">{{ $p->name }}</p><span class="text-xs text-mute">Days {{ $p->start_day }}–{{ $p->end_day }} · {{ $p->start_date->format('j M') }}–{{ $p->end_date->format('j M') }}</span></div>
                <p class="mt-1 text-sm text-dim">{{ $p->focus }}</p>
                <div class="mt-2 flex flex-wrap gap-1.5"><span class="chip">RIR {{ $p->rir }}</span><span class="chip">{{ number_format($p->calories) }} kcal</span><span class="chip">{{ $p->carbs }} g carbs</span></div>
            </div>
        @endforeach
    </div>
    <section class="card card-pad">
        <div class="mb-3 grid grid-cols-7 gap-1.5 text-center text-[11px] uppercase tracking-wider text-mute">@foreach (['Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun', 'Mon'] as $d)<span>{{ $d }}</span>@endforeach</div>
        <div class="grid grid-cols-7 gap-1.5">
            @for ($i = 0; $i < 100; $i++)
                @php $day = $start->addDays($i); $date = $day->toDateString(); $w = $workouts[$date] ?? null; $s = $done[$date] ?? null; $isToday = $date === $today;
                    $c = match ($w?->type) { 'lift' => 'bg-raise', 'pump' => 'bg-violet/15', 'recovery' => 'bg-sky/10', 'scan' => 'bg-brand/20', default => 'bg-base' }; @endphp
                <a href="{{ route('today', $date) }}" wire:navigate class="relative flex aspect-square flex-col justify-between rounded-lg p-1 text-left sm:p-1.5 {{ $c }} {{ $isToday ? 'ring-2 ring-brand' : '' }} {{ $w?->phase?->is_deload ? 'outline outline-1 outline-sky/40' : '' }}" title="Day {{ $i + 1 }} · {{ $day->format('D j M') }}{{ $w ? ' · '.$w->title : '' }}">
                    <span class="text-[9px] leading-none sm:text-[10px] {{ $s ? 'text-brand' : 'text-mute' }}">{{ $i + 1 }}</span>
                    <span class="hidden truncate text-[10px] leading-tight text-dim sm:block">{{ \Illuminate\Support\Str::limit($w?->title, 14, '') }}</span>
                    <span class="text-xs font-semibold leading-none">{{ $day->format('j') }} <span class="block text-[9px] font-medium uppercase text-dim sm:inline sm:text-[10px]">{{ $day->format('M') }}</span></span>
                    @if ($s)<span class="absolute right-1 top-1 size-1.5 rounded-full bg-brand"></span>@endif
                    @if ($w?->is_custom)<span class="absolute bottom-1 right-1 size-1.5 rounded-full bg-violet"></span>@endif
                </a>
            @endfor
        </div>
        <p class="mt-4 text-xs text-mute">Each square shows the date, with the program day number in its top corner.</p>
        <div class="mt-2 flex flex-wrap gap-3 text-xs text-mute">
            <span class="flex items-center gap-1.5"><span class="size-3 rounded bg-raise"></span>Lifting</span><span class="flex items-center gap-1.5"><span class="size-3 rounded bg-sky/20"></span>Recovery</span>
            <span class="flex items-center gap-1.5"><span class="size-3 rounded bg-violet/20"></span>Pump</span><span class="flex items-center gap-1.5"><span class="size-3 rounded outline outline-1 outline-sky/50"></span>Deload</span>
            <span class="flex items-center gap-1.5"><span class="size-1.5 rounded-full bg-brand"></span>Done</span><span class="flex items-center gap-1.5"><span class="size-1.5 rounded-full bg-violet"></span>Changed by Claude</span>
        </div>
    </section>
</div>
