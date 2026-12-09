{{--
    Rest timer for the tracker: a full-screen countdown you can read from the floor (minimise it to a docked bar),
    red while resting, amber for the last 10 s, with a soft light around the screen edges for the last 5 s. At zero it
    beeps and closes, back to the set logger. The state lives in Alpine's restTimer (resources/js/app.js).
    Without `local` the buttons also update the server.
--}}
@props([
    'end' => null,
    'total' => 90,
    'restKey' => null,
    'local' => false,
    /** @var array{name: string, label: ?string, set: int, of: int, hint: ?string}|null */
    'next' => null,
])
@php
    $adjust = fn (int $seconds): string => $local ? "adjust({$seconds})" : "adjust({$seconds}); \$wire.adjustRest({$seconds})";
    $skip = $local ? 'end = null' : 'end = null; $wire.skipRest()';
@endphp
<div x-data="restTimer(@js($end?->toIso8601String()), {{ (int) $total }}, { key: @js($restKey), hold: 0 })"
     x-show="running" x-cloak class="pt-rest" :data-phase="phase"
     x-on:pt-set-saved.window="$event.detail.isNew && dismiss()"
     {{ $attributes }}>

    {{-- Edge light for the last 5 seconds: a slim amber line with a gentle glow. --}}
    <div class="pt-edge" x-show="left <= 5" x-transition.opacity.duration.700ms aria-hidden="true">
        <i class="glow"></i><i class="line"></i>
    </div>

    {{-- Full screen --}}
    <div x-show="!mini"
         class="pt-rest-bg fixed inset-0 z-[45] flex touch-none flex-col px-5 pb-[max(env(safe-area-inset-bottom),1.25rem)] pt-[max(env(safe-area-inset-top),1rem)]">
        <div class="flex h-11 items-center justify-between">
            <p class="text-sm font-bold uppercase tracking-[0.24em]" style="color: var(--phase)" x-text="phase === 'ready' ? 'Get ready' : 'Rest'"></p>
            <button type="button" x-on:click="toggleMini()" class="btn-ghost h-10 px-3 text-xs"><x-icon name="chevron-down" class="size-4" /> Minimise</button>
        </div>

        <div class="flex min-h-0 flex-1 flex-col items-center justify-center gap-6">
            <div class="@container relative aspect-square w-[min(86vw,54vh,480px)]" role="timer" :aria-label="text + ' rest left'">
                <svg viewBox="0 0 100 100" class="pt-rest-ring absolute inset-0 size-full -rotate-90" aria-hidden="true">
                    <circle cx="50" cy="50" r="46" fill="none" stroke-width="2.5" class="stroke-line" />
                    <circle cx="50" cy="50" r="46" fill="none" stroke-width="5" stroke-linecap="round" stroke-dasharray="289.03"
                            :stroke-dashoffset="289.03 * (1 - pct)" style="stroke: var(--phase)" />
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center">
                    <p class="pt-rest-digits num text-[length:30cqw] leading-none" :style="phase === 'ready' ? 'color: var(--phase)' : ''" x-text="text"></p>
                    <p class="mt-[3cqw] text-[length:5cqw] text-dim" x-text="'of ' + totalText"></p>
                </div>
            </div>
            @if ($next)
                <div class="text-center">
                    <p class="eyebrow">Next up</p>
                    <p class="mt-1.5 text-2xl font-semibold leading-tight">@if ($next['label'])<span class="mr-1 text-violet">{{ $next['label'] }}</span>@endif{{ $next['name'] }}</p>
                    <p class="mt-1 text-base text-dim">Set {{ $next['set'] }} of {{ $next['of'] }}@if ($next['hint']) · <span class="num text-lg text-fg">{{ $next['hint'] }}</span>@endif</p>
                </div>
            @endif
        </div>

        <div class="grid grid-cols-3 gap-2">
            <button type="button" x-on:click="{{ $adjust(-15) }}" class="btn-ghost h-16 text-lg">−15 s</button>
            <button type="button" x-on:click="{{ $adjust(30) }}" class="btn-ghost h-16 text-lg">+30 s</button>
            <button type="button" x-on:click="{{ $skip }}" class="btn-primary h-16 text-lg">Skip</button>
        </div>
    </div>

    {{-- Minimised: docked above the tab bar, still big enough to read at a glance. --}}
    <div x-show="mini" class="fixed inset-x-3 bottom-24 z-40 mx-auto max-w-md lg:bottom-6">
        <div class="overflow-hidden rounded-2xl border-2 bg-card/95 shadow-2xl shadow-black/40 backdrop-blur" style="border-color: var(--phase)">
            <div class="h-1.5 bg-sunken"><div class="h-full transition-[width] duration-200" :style="'width:' + pct * 100 + '%; background: var(--phase)'"></div></div>
            <div class="flex items-center gap-2 py-2.5 pl-4 pr-3">
                <button type="button" x-on:click="toggleMini()" class="flex min-w-0 flex-1 items-center gap-2 text-left" aria-label="Show the rest timer full screen">
                    <span>
                        <span class="block text-[10px] font-bold uppercase tracking-wider" style="color: var(--phase)" x-text="phase === 'ready' ? 'Get ready' : 'Rest'"></span>
                        <span class="pt-rest-digits num block text-5xl leading-none" x-text="text"></span>
                    </span>
                    <x-icon name="chevron-up" class="ml-auto size-5 text-mute" />
                </button>
                <div class="flex gap-1.5">
                    <button type="button" x-on:click="{{ $adjust(-15) }}" class="btn-ghost h-12 px-2.5 text-sm">−15</button>
                    <button type="button" x-on:click="{{ $adjust(30) }}" class="btn-ghost h-12 px-2.5 text-sm">+30</button>
                    <button type="button" x-on:click="{{ $skip }}" class="btn-primary h-12 px-3.5 text-sm">Skip</button>
                </div>
            </div>
        </div>
    </div>
</div>
