{{-- The current athlete's flags for one exercise: tracked joints it loads, a load cap, or a limitation that rules it out. Renders nothing otherwise. --}}
@props(['exercise', 'short' => false])
@php
    $athlete = app(\App\Support\CurrentAthlete::class)->user();
    $stressed = $athlete?->stressedJoints($exercise) ?? [];
    $cap = $athlete?->capFor($exercise);
    $avoid = $athlete?->avoidsExercise($exercise);
@endphp
@if ($avoid)<span {{ $attributes->class('chip-rose') }}>{{ $short ? 'Avoid' : 'Avoid – '.strtolower($avoid) }}</span>@endif
@foreach ($stressed as $joint => $note)
    <span {{ $attributes->class('chip-amber') }}>{{ \App\Support\Joints::label($joint) }}{{ $short ? '' : ' ≤ '.$athlete->painLimit($joint).'/10' }}</span>
@endforeach
@if ($cap)<span {{ $attributes->class('chip-amber') }}>Max {{ \App\Support\Format::kg($cap['kg']) }} kg</span>@endif
