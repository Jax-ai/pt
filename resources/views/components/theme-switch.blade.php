{{-- System / Light / Dark. Stored per device; applied before first paint by the layout. --}}
<div x-data="{ mode: ptTheme.mode }" x-on:pt-theme.window="mode = $event.detail.mode" {{ $attributes->merge(['class' => 'grid grid-cols-3 gap-1 rounded-lg border border-line bg-sunken p-1']) }} role="radiogroup" aria-label="Theme">
    @foreach (['system' => ['monitor', 'Auto'], 'light' => ['sun', 'Light'], 'dark' => ['moon', 'Dark']] as $m => [$icon, $label])
        <button type="button" role="radio" :aria-checked="mode === '{{ $m }}'" x-on:click="ptTheme.set('{{ $m }}')"
                class="flex h-9 items-center justify-center gap-1.5 rounded-md text-xs font-medium transition"
                :class="mode === '{{ $m }}' ? 'bg-card text-fg shadow-sm border border-line' : 'text-mute hover:text-fg'">
            <x-icon :name="$icon" class="size-4" /> {{ $label }}
        </button>
    @endforeach
</div>
