@php
    $athlete = auth()->user();
    $calendar = $athlete->hasProgram() ? $athlete->program_days.'-day calendar' : 'Program';
    $logHint = 'Weight, sleep, water, protein'.($athlete->painShortLabel() ? ', '.strtolower($athlete->painShortLabel()) : '');
@endphp
<div class="space-y-5">
    <header class="pt-2"><h1 class="font-display text-4xl tracking-tight sm:text-5xl">More</h1></header>
    <x-install-app />
    <x-theme-switch />
    <div class="card divide-y divide-line overflow-hidden">
        @foreach ([
            ['strength-test', 'Strength test', 'Rep-max test that sets your weights', 'trophy'],
            ['exercises', 'Exercise library', 'Demonstrations, cues and swaps', 'book'],
            ['program', $calendar, 'Phases and every planned day', 'calendar'],
            ['physique', 'Muscle map', '3D body: your muscles vs your target physique', 'body'],
            ['photos', 'Progress pics', 'Photos, measurements, AI analysis', 'camera'],
            ['scans', 'Body scans', 'Technogym scans and trends', 'scan'],
            ['history', 'Workout history', 'Every session you\'ve logged', 'history'],
            ['log', 'Daily log', $logHint, 'note'],
            ['gyms', 'Gyms', 'Equipment per location', 'pin'],
            ['settings', 'Settings & Claude', 'Profile, limitations, Claude connection, password', 'cog'],
        ] as [$r, $l, $d, $i])
            <a href="{{ route($r) }}" wire:navigate class="flex items-center gap-4 p-4 active:bg-raise">
                <span class="grid size-10 place-items-center rounded-xl bg-raise text-brand"><x-icon :name="$i" class="size-5" /></span>
                <div class="flex-1"><p class="font-medium">{{ $l }}</p><p class="text-xs text-mute">{{ $d }}</p></div>
                <x-icon name="chevron-right" class="size-4 text-mute" />
            </a>
        @endforeach
    </div>
</div>
