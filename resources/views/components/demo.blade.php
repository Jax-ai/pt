@props(['exercise', 'class' => 'aspect-[4/3] w-full rounded-xl', 'controls' => false])
@php $imgs = $exercise->imageUrls(); @endphp
<pt-demo slug="{{ $exercise->slug }}" label="{{ $exercise->name }}"
    primary="{{ implode(',', $exercise->primary_muscles ?? []) }}" secondary="{{ implode(',', $exercise->secondary_muscles ?? []) }}"
    @if ($exercise->hasAnimation()) data-anim @endif
    @if ($controls) controls @endif
    @if (auth()->user()?->isFemale()) figure="female" @endif
    {{ $attributes->merge(['class' => $class]) }}>
    @if (count($imgs))
        <div class="demo">
            @foreach (array_slice($imgs, 0, 2) as $src)
                <img src="{{ $src }}" alt="{{ $exercise->name }} – {{ $loop->first ? 'start' : 'end' }} position" loading="lazy">
            @endforeach
        </div>
    @else
        <div class="grid size-full place-items-center text-mute"><x-icon name="dumbbell" class="size-8" /></div>
    @endif
</pt-demo>
