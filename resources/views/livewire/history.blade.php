<div class="space-y-5">
    <header class="pt-2"><p class="eyebrow">Every session</p><h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">History</h1></header>
    <div class="space-y-2">
        @forelse ($sessions as $s)
            <a href="{{ route('history.show', $s) }}" wire:navigate class="card flex items-center gap-4 p-4 transition hover:border-line-2">
                <div class="w-12 text-center"><p class="num text-2xl leading-none">{{ $s->date->format('j') }}</p><p class="text-[10px] uppercase text-mute">{{ $s->date->format('M') }}</p></div>
                <div class="min-w-0 flex-1"><p class="truncate font-medium">{{ $s->title }}</p>
                    <p class="text-xs text-mute">{{ $s->durationMinutes() }} min · {{ $s->summary['sets'] ?? 0 }} sets · {{ number_format($s->summary['volume_kg'] ?? 0) }} kg{{ $s->gym ? ' · '.$s->gym->name : '' }}</p></div>
                @if (! empty($s->summary['prs']))<span class="chip-brand"><x-icon name="trophy" class="size-3.5" /> {{ count($s->summary['prs']) }}</span>@endif
                <x-icon name="chevron-right" class="size-4 text-mute" />
            </a>
        @empty
            <p class="py-10 text-center text-sm text-mute">No completed workouts yet.</p>
        @endforelse
    </div>
    {{ $sessions->links() }}
</div>
