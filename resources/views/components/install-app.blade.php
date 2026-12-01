{{--
    "Install app" for the home screen (state in $store.pwa, see resources/js/pwa.js). Hidden once installed.
    card: full explanation (More, Settings) · rail: one line (desktop side rail) · banner: dismissible nudge on Home (one tap where the browser allows it, otherwise the how-to).
--}}
@props(['variant' => 'card'])

@if ($variant === 'rail')
    <div x-data x-show="!$store.pwa.installed" x-cloak {{ $attributes }}>
        <button type="button" x-on:click="$store.pwa.install()" class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-sm text-mute hover:text-fg">
            <x-icon name="download" class="size-4" /> Install app
        </button>
        <x-install-help />
    </div>
@elseif ($variant === 'banner')
    <div x-data x-show="!$store.pwa.installed && !$store.pwa.dismissed" x-cloak x-transition {{ $attributes->merge(['class' => 'card p-3']) }}>
        <div class="flex items-center gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand text-brand-ink"><x-icon name="download" class="size-5" /></span>
        <p class="min-w-0 flex-1 text-sm"><span class="font-semibold">Install PT Coach</span> <span class="text-dim">– opens instantly and works with bad signal.</span></p>
        <button type="button" x-on:click="$store.pwa.dismiss()" class="btn-quiet h-9 px-2 text-xs">Not now</button>
        <button type="button" x-on:click="$store.pwa.install()" class="btn-primary h-9 px-3 text-xs">Install</button>
        </div>
        <x-install-help />
    </div>
@else
    <section x-data x-show="!$store.pwa.installed" x-cloak {{ $attributes->merge(['class' => 'card card-pad']) }}>
        <div class="flex items-center gap-3">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand text-brand-ink"><x-icon name="bolt" class="size-6" /></span>
            <div class="min-w-0 flex-1">
                <p class="font-semibold">Install PT Coach</p>
                <p class="text-sm text-dim">Full screen from your home screen, opens instantly, and keeps working at the gym with bad signal.</p>
            </div>
        </div>
        <button type="button" x-on:click="$store.pwa.install()" class="btn-primary mt-4 w-full"><x-icon name="download" class="size-5" /> Install app</button>
        <x-install-help />
    </section>
@endif
