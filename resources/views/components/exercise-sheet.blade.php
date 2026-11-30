@props(['exercise'])
<div x-data="{ open: false }" class="contents">
    <button type="button" x-on:click="open = true" {{ $attributes }}>{{ $slot }}</button>
    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-[60] flex items-end justify-center sm:items-center" x-on:keydown.escape.window="open = false">
            <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" x-on:click="open = false" x-show="open" x-transition.opacity></div>
            <div x-show="open" x-transition:enter="transition duration-200" x-transition:enter-start="translate-y-full sm:translate-y-4 sm:opacity-0"
                 class="safe-bottom relative max-h-[92vh] w-full max-w-xl overflow-y-auto rounded-t-3xl border border-line bg-card sm:rounded-3xl">
                <div class="sticky top-0 z-10 flex items-center justify-between border-b border-line bg-card/95 px-5 py-3 backdrop-blur">
                    <div class="min-w-0"><p class="truncate font-semibold">{{ $exercise->name }}</p><p class="text-xs text-mute">{{ $exercise->muscleLabel() }}</p></div>
                    <button type="button" class="btn-quiet size-10 p-0" x-on:click="open = false"><x-icon name="x" /></button>
                </div>
                <div class="space-y-5 p-5">
                    <x-demo :exercise="$exercise" class="aspect-[4/3] w-full rounded-2xl" />
                    <div class="flex flex-wrap gap-2">
                        <span class="chip capitalize">{{ $exercise->mechanic }}</span>
                        @foreach ($exercise->secondary_muscles ?? [] as $m)<span class="chip capitalize">{{ $m }}</span>@endforeach
                        @if ($exercise->knee_sensitive)<span class="chip-amber">Knee-sensitive</span>@endif
                    </div>
                    @if ($exercise->knee_notes)
                        <div class="flex gap-3 rounded-xl border border-amber/30 bg-amber/10 p-3 text-sm text-amber"><x-icon name="alert" class="mt-0.5 size-4 shrink-0" />{{ $exercise->knee_notes }}</div>
                    @endif
                    @if ($exercise->cues)
                        <div><p class="eyebrow mb-2">Key cues</p>
                            <div class="flex flex-wrap gap-2">@foreach ($exercise->cues as $c)<span class="chip-brand">{{ $c }}</span>@endforeach</div></div>
                    @endif
                    <div><p class="eyebrow mb-2">How to do it</p>
                        <ol class="space-y-2.5 text-sm leading-relaxed text-dim">
                            @foreach ($exercise->instructions ?? [] as $step)
                                <li class="flex gap-3"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-raise text-xs font-semibold text-fg">{{ $loop->iteration }}</span><span>{{ $step }}</span></li>
                            @endforeach
                        </ol></div>
                    @if ($exercise->mistakes)
                        <div><p class="eyebrow mb-2">Avoid</p>
                            <ul class="space-y-1.5 text-sm text-dim">@foreach ($exercise->mistakes as $m)<li class="flex gap-2"><x-icon name="x" class="mt-0.5 size-4 shrink-0 text-rose" />{{ $m }}</li>@endforeach</ul></div>
                    @endif
                    @if ($exercise->safety)<p class="text-sm text-dim"><span class="font-semibold text-fg">Safety:</span> {{ $exercise->safety }}</p>@endif
                    @if ($exercise->weight_note)<p class="text-xs text-mute">{{ $exercise->weight_note }}</p>@endif
                    <div class="flex gap-2">
                        <a href="{{ $exercise->videoSearchUrl() }}" target="_blank" rel="noopener" class="btn-ghost flex-1"><x-icon name="video" class="size-4" /> {{ $exercise->video_url ? 'Watch video' : 'Find a form video' }}</a>
                        <a href="{{ route('exercises.show', $exercise->slug) }}" class="btn-ghost flex-1">History</a>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
