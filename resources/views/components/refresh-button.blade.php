{{-- Reloads the page (resources/js/refresh.js); the icon spins until the new one is there. --}}
<button type="button" x-data x-on:click="ptRefresh()" :disabled="$store.refresh.busy" title="Refresh" aria-label="Refresh"
        {{ $attributes->merge(['class' => 'btn-ghost size-10 p-0']) }}>
    <x-icon name="rotate" class="size-5" ::class="$store.refresh.busy && 'animate-spin'" />
</button>
