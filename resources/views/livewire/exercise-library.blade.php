<div class="space-y-5">
    <header class="pt-2">
        <p class="eyebrow">{{ $total }} exercises · demos, cues & common mistakes</p>
        <h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Exercise library</h1>
    </header>
    <div class="space-y-3">
        <input type="search" wire:model.live.debounce.200ms="q" placeholder="Search exercise, muscle or equipment" class="field">
        <div class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1 no-scrollbar">
            <button wire:click="$toggle('program')" class="shrink-0 {{ $program ? 'chip-brand' : 'chip' }} h-8">In my program</button>
            <button wire:click="$set('muscle', '')" class="shrink-0 {{ $muscle === '' ? 'chip-brand' : 'chip' }} h-8">All muscles</button>
            @foreach ($muscles as $m)
                <button wire:click="$set('muscle', '{{ $m }}')" class="shrink-0 capitalize {{ $muscle === $m ? 'chip-brand' : 'chip' }} h-8">{{ $m }}</button>
            @endforeach
        </div>
    </div>
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
        @forelse ($list as $ex)
            <a href="{{ route('exercises.show', $ex->slug) }}" wire:navigate wire:key="ex-{{ $ex->id }}" class="card overflow-hidden transition hover:border-line-2">
                <x-demo :exercise="$ex" class="aspect-[4/3] w-full" />
                <div class="p-3">
                    <p class="text-sm font-semibold leading-snug">{{ $ex->name }}</p>
                    <p class="mt-0.5 text-xs capitalize text-mute">{{ $ex->muscleLabel() }}</p>
                    <div class="mt-2 flex flex-wrap gap-1">
                        @if ($inProgram->contains($ex->id))<span class="chip-brand text-[10px]">Program</span>@endif
                        @if ($ex->knee_sensitive)<span class="chip-amber text-[10px]">Knee</span>@endif
                        @if ($ex->source === 'claude')<span class="chip-violet text-[10px]">Claude</span>@endif
                    </div>
                </div>
            </a>
        @empty
            <p class="col-span-full py-10 text-center text-mute">No exercises match.</p>
        @endforelse
    </div>
    <p class="text-center text-xs text-mute">Demonstration images: free-exercise-db (public domain). Claude can add exercises and video links via MCP.</p>
</div>
