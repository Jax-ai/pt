@props(['exercise', 'class' => 'aspect-[4/3] w-full rounded-xl'])
@php $imgs = $exercise->imageUrls(); @endphp
@if (count($imgs))
    <div {{ $attributes->merge(['class' => 'demo '.$class]) }}>
        @foreach (array_slice($imgs, 0, 2) as $src)
            <img src="{{ $src }}" alt="{{ $exercise->name }} – {{ $loop->first ? 'start' : 'end' }} position" loading="lazy">
        @endforeach
    </div>
@else
    <div {{ $attributes->merge(['class' => 'grid place-items-center bg-raise text-mute '.$class]) }}><x-icon name="dumbbell" class="size-8" /></div>
@endif
