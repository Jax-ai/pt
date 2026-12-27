<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0a0a0a">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>
        // Set the theme before first paint (no flash).
        (function () { try { var m = localStorage.getItem('pt.theme') || 'system'; var d = m === 'dark' || (m === 'system' && matchMedia('(prefers-color-scheme: dark)').matches); document.documentElement.dataset.theme = d ? 'dark' : 'light'; } catch (e) { document.documentElement.dataset.theme = 'dark'; } })();
    </script>
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="PT Coach">
    <title>{{ isset($title) ? $title.' · ' : '' }}PT Coach</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/app-icons/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/app-icons/apple-touch-icon.png">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-full" data-auth="{{ auth()->check() ? 1 : 0 }}">
    @auth
    @php
        $nav = [
            ['route' => 'dashboard', 'label' => 'Home', 'icon' => 'home', 'match' => ['dashboard']],
            ['route' => 'today', 'label' => 'Today', 'icon' => 'calendar', 'match' => ['today', 'program']],
            ['route' => 'train', 'label' => 'Train', 'icon' => 'dumbbell', 'match' => ['train', 'strength-test']],
            ['route' => 'progress', 'label' => 'Progress', 'icon' => 'chart', 'match' => ['progress', 'photos', 'scans', 'physique', 'history', 'history.show']],
            ['route' => 'more', 'label' => 'More', 'icon' => 'grid', 'match' => ['more', 'exercises', 'exercises.show', 'gyms', 'log', 'settings']],
        ];
        $activeSession = \App\Models\WorkoutSession::where('status', 'active')->exists();
    @endphp

    {{-- Desktop side rail --}}
    <aside class="fixed inset-y-0 left-0 z-30 hidden w-60 flex-col border-r border-line bg-sunken/80 px-3 py-5 backdrop-blur lg:flex">
        <div class="mb-8 flex items-center justify-between gap-2 px-2">
            <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2.5">
                <span class="grid size-9 place-items-center rounded-md bg-brand text-brand-ink"><x-icon name="bolt" class="size-5" /></span>
                <span class="font-display text-2xl leading-none">PT Coach</span>
            </a>
            <x-refresh-button class="border-transparent bg-transparent" />
        </div>
        <nav class="flex flex-1 flex-col gap-1">
            @foreach ($nav as $item)
                @php $on = request()->routeIs(...$item['match']); @endphp
                <a href="{{ route($item['route']) }}" wire:navigate class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium {{ $on ? 'bg-raise text-fg' : 'text-dim hover:bg-raise/60 hover:text-fg' }}">
                    <x-icon :name="$item['icon']" class="size-5 {{ $on ? 'text-brand' : '' }}" /> {{ $item['label'] }}
                    @if ($item['route'] === 'train' && $activeSession)<span class="ml-auto size-2 rounded-full bg-brand animate-pulse"></span>@endif
                </a>
            @endforeach
            <div class="my-3 divider"></div>
            @foreach ([['physique','Muscle map','body'],['photos','Progress pics','camera'],['scans','Body scans','scan'],['strength-test','Strength test','trophy'],['exercises','Exercise library','book'],['gyms','Gyms','pin'],['log','Daily log','note'],['settings','Settings & Claude','cog']] as [$r,$l,$i])
                <a href="{{ route($r) }}" wire:navigate class="flex items-center gap-3 rounded-xl px-3 py-2 text-sm {{ request()->routeIs($r) ? 'bg-raise text-fg' : 'text-mute hover:text-fg' }}"><x-icon :name="$i" class="size-4" /> {{ $l }}</a>
            @endforeach
        </nav>
        <x-install-app variant="rail" class="mt-4" />
        <x-theme-switch class="mt-4" />
    </aside>
    @endauth

    <div class="@auth lg:pl-60 @endauth">
        <main class="group/main mx-auto w-full max-w-5xl px-4 pb-28 pt-[max(env(safe-area-inset-top),1rem)] sm:px-6 lg:pb-12 lg:pt-8">
            @auth
            {{-- Phone top bar. A running workout has its own sticky header with the refresh button in it. --}}
            <div class="mb-1 flex items-center justify-between group-has-[[data-workout-header]]/main:hidden lg:hidden">
                <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2">
                    <span class="grid size-7 place-items-center rounded-md bg-brand text-brand-ink"><x-icon name="bolt" class="size-4" /></span>
                    <span class="font-display text-lg leading-none">PT Coach</span>
                </a>
                <x-refresh-button />
            </div>
            @endauth
            {{ $slot }}
        </main>
    </div>

    @auth
    {{-- Mobile tab bar --}}
    <nav class="safe-bottom fixed inset-x-0 bottom-0 z-40 border-t border-line bg-card/90 backdrop-blur-xl lg:hidden">
        <div class="mx-auto grid max-w-lg grid-cols-5">
            @foreach ($nav as $item)
                @php $on = request()->routeIs(...$item['match']); @endphp
                <a href="{{ route($item['route']) }}" wire:navigate class="relative flex flex-col items-center gap-1 pb-2 pt-2.5 text-[11px] font-medium {{ $on ? 'text-fg' : 'text-mute' }}">
                    @if ($item['route'] === 'train')
                        <span class="-mt-5 grid size-12 place-items-center rounded-2xl {{ $activeSession ? 'bg-brand text-brand-ink pt-pulse-ring' : ($on ? 'bg-brand text-brand-ink' : 'bg-raise text-fg border border-line') }} shadow-lg shadow-black/20"><x-icon :name="$item['icon']" class="size-6" /></span>
                    @else
                        <x-icon :name="$item['icon']" class="size-6 {{ $on ? 'text-brand' : '' }}" />
                    @endif
                    {{ $item['label'] }}
                </a>
            @endforeach
        </div>
    </nav>
    @endauth

    @auth
    {{-- Pull down to refresh (resources/js/refresh.js): follows the finger, fills when letting go will refresh. --}}
    <div x-data x-show="$store.refresh.pull > 0 || $store.refresh.busy" x-cloak aria-hidden="true"
         class="pointer-events-none fixed inset-x-0 top-0 z-[55] flex justify-center pt-[env(safe-area-inset-top)]">
        <div class="grid size-11 place-items-center rounded-full border shadow-lg shadow-black/20"
             :class="[$store.refresh.ready || $store.refresh.busy ? 'border-brand bg-brand text-brand-ink' : 'border-line-2 bg-card text-fg', !$store.refresh.dragging && 'transition-transform duration-200']"
             :style="`transform: translateY(${$store.refresh.busy ? 16 : $store.refresh.pull - 44}px)`">
            <x-icon name="rotate" class="size-5" ::class="$store.refresh.busy && 'animate-spin'"
                    ::style="$store.refresh.busy ? '' : `transform: rotate(${$store.refresh.pull * 4}deg)`" />
        </div>
    </div>
    @endauth

    {{-- Connection & sync banner (state lives in $store.net, see resources/js/pwa.js) --}}
    <div x-data x-show="$store.net.message" x-cloak x-transition.opacity
         class="fixed inset-x-0 top-0 z-50 flex items-center justify-center gap-3 px-4 py-1.5 pt-[max(env(safe-area-inset-top),0.375rem)] text-xs font-semibold"
         :class="$store.net.warn ? 'bg-amber text-white' : 'bg-fg text-ink'" role="status" aria-live="polite">
        <span x-text="$store.net.message"></span>
        <button type="button" x-show="$store.net.action" x-on:click="$store.net.act()" x-text="$store.net.action"
                class="rounded-full border border-current/40 px-2.5 py-0.5 text-[11px] uppercase tracking-wider"></button>
    </div>

    <div x-data="{ show: false, msg: '', kind: 'ok' }" x-on:toast.window="msg = $event.detail.message ?? $event.detail[0]?.message ?? 'Saved'; kind = $event.detail.kind ?? $event.detail[0]?.kind ?? 'ok'; show = true; clearTimeout(window.__tt); window.__tt = setTimeout(() => show = false, 2600)"
         x-show="show" x-cloak x-transition.opacity class="pointer-events-none fixed inset-x-0 bottom-24 z-50 flex justify-center px-4 lg:bottom-8">
        <div class="rounded-xl border px-4 py-2.5 text-sm font-medium shadow-2xl" :class="kind === 'error' ? 'bg-rose text-white border-rose' : 'bg-fg text-ink border-fg'" x-text="msg"></div>
    </div>

    @livewireScripts
</body>
</html>
