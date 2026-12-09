@php use App\Support\Format; @endphp
<div class="space-y-5">
    <header class="pt-2">
        <p class="eyebrow">{{ $today->format('l, j F') }}</p>
        <h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Start workout</h1>
    </header>

    @if ($hasTest && ! $testDone)
        <a href="{{ route('strength-test') }}" wire:navigate class="flex items-center gap-4 rounded-2xl border border-brand/30 bg-brand/10 p-4">
            <x-icon name="trophy" class="size-7 shrink-0 text-brand" />
            <div class="flex-1"><p class="font-semibold text-brand">{{ $testActive ? 'Resume strength test' : 'Strength test first' }}</p><p class="text-sm text-dim">Sets your working weights for the whole program.</p></div>
            <x-icon name="chevron-right" class="text-brand" />
        </a>
    @endif

    {{-- 1. What --}}
    <section class="card card-pad">
        <p class="eyebrow mb-3">1 · Session</p>
        <div class="-mx-1 flex snap-x gap-2 overflow-x-auto px-1 pb-1 no-scrollbar">
            @foreach ($options as $o)
                <button type="button" wire:click="$set('planId', {{ $o->id }})" class="snap-start shrink-0 rounded-xl border px-3.5 py-2.5 text-left transition {{ $planId === $o->id ? 'border-brand bg-brand/10' : 'border-line bg-sunken' }}">
                    <p class="text-[11px] uppercase tracking-wider {{ $planId === $o->id ? 'text-brand' : 'text-mute' }}">{{ $o->date->isSameDay($today) ? 'Today' : $o->date->format('D j M') }}</p>
                    <p class="whitespace-nowrap text-sm font-semibold">{{ $o->title }}</p>
                </button>
            @endforeach
            <button type="button" wire:click="$set('planId', null)" class="snap-start shrink-0 rounded-xl border px-3.5 py-2.5 text-left {{ $planId === null ? 'border-brand bg-brand/10' : 'border-line bg-sunken' }}">
                <p class="text-[11px] uppercase tracking-wider text-mute">Anything</p><p class="whitespace-nowrap text-sm font-semibold">Freestyle</p>
            </button>
        </div>
        @if ($plan && ! $plan->date->isSameDay($today))
            <p class="mt-3 text-xs text-amber">Doing {{ $plan->date->format('l') }}'s session today. Ask Claude to re-plan the week afterwards if needed.</p>
        @endif
        @if ($plan)
            <div class="mt-4 space-y-2">
                @foreach (\App\Support\Supersets::blocks($plan->exercises) as $block)
                    <x-superset :block="$block">
                        @foreach ($block['items'] as $pe)
                            <div class="flex items-center gap-3">
                                <x-demo :exercise="$pe->exercise" class="size-10 shrink-0 rounded-lg" />
                                <x-superset-label :block="$block" :exercise="$pe" />
                                <span class="flex-1 truncate text-sm">{{ $pe->exercise->name }}</span>
                                <span class="num text-base text-dim">{{ $pe->prescription() }}</span>
                            </div>
                        @endforeach
                    </x-superset>
                @endforeach
            </div>
        @else
            <p class="mt-3 text-sm text-dim">Start empty and add exercises as you go.</p>
        @endif
    </section>

    {{-- 2. Where --}}
    <section class="card card-pad">
        <p class="eyebrow mb-3">2 · Where are you training?</p>
        <div class="flex flex-wrap gap-2">
            @foreach ($gyms as $g)
                <button type="button" wire:click="$set('gymId', {{ $g->id }})" class="rounded-xl border px-3.5 h-10 text-sm font-medium {{ $gymId === $g->id ? 'border-brand bg-brand/10 text-brand' : 'border-line bg-sunken text-dim' }}">
                    <x-icon name="pin" class="-ml-0.5 mr-1 inline size-4" />{{ $g->name }}
                </button>
            @endforeach
        </div>
        <form wire:submit="addGym" class="mt-3 flex gap-2">
            <input wire:model="newGym" placeholder="Add a place (gym, home, hotel…)" class="field h-10 text-sm">
            <button class="btn-ghost h-10 shrink-0">Add</button>
        </form>
        @if ($gym && empty($gym->equipment))
            <p class="mt-3 text-xs text-mute">No equipment list for {{ $gym->name }} yet – run the equipment questionnaire with Claude so it can plan around what's there.</p>
        @endif
        @if ($missing->isNotEmpty())
            <div class="mt-4 rounded-xl border border-amber/30 bg-amber/10 p-3.5 text-sm">
                <p class="font-semibold text-amber">Not available at {{ $gym->name }}</p>
                <ul class="mt-1.5 space-y-1 text-dim">@foreach ($missing as $pe)<li>• {{ $pe->exercise->name }}</li>@endforeach</ul>
                <p class="mt-2 text-xs text-mute">Start anyway and tap <b>Swap</b> on those exercises – the reason is sent to Claude.</p>
            </div>
        @endif
    </section>

    {{-- 3. Weight --}}
    <section class="card card-pad">
        <p class="eyebrow mb-3">3 · Body weight today</p>
        <div class="flex items-center gap-3">
            <input type="number" step="0.05" inputmode="decimal" wire:model="bodyweight" placeholder="e.g. 73.2" class="field num text-2xl">
            <span class="text-mute">kg</span>
        </div>
        <p class="mt-2 text-xs text-mute">Morning weight after the toilet, before food. Leave blank if you've already eaten.</p>
    </section>

    <button wire:click="start" wire:loading.attr="disabled" class="btn-primary btn-lg w-full text-lg"><x-icon name="play" class="size-5" /> <span wire:loading.remove wire:target="start">Start {{ $plan ? $plan->title : 'workout' }}</span><span wire:loading wire:target="start">Starting…</span></button>
</div>
