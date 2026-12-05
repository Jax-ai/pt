{{-- Why this exercise needs care for the current athlete: the exercise's note for each limited joint it loads, plus any cap or avoid. --}}
@props(['exercise'])
@php
    $athlete = app(\App\Support\CurrentAthlete::class)->user();
    $lines = collect($athlete?->stressedJoints($exercise) ?? [])
        ->map(fn ($note, $joint) => \App\Support\Joints::label($joint).': '.($note ?: 'loads this joint').' – keep pain at '.$athlete->painLimit($joint).'/10 or less.')
        ->values();
    if ($cap = $athlete?->capFor($exercise)) {
        $lines->push('Capped at '.\App\Support\Format::kg($cap['kg']).' kg for your '.strtolower($cap['joint']).'. Add reps or slow the tempo instead of weight.');
    }
    if ($avoid = $athlete?->avoidsExercise($exercise)) {
        $lines->prepend('Not for you right now ('.strtolower($avoid).'). Swap it for an alternative.');
    }
@endphp
@if ($lines->isNotEmpty())
    <div {{ $attributes->class('flex gap-3 rounded-xl border border-amber/30 bg-amber/10 p-3 text-sm text-amber') }}>
        <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
        <div class="space-y-1">@foreach ($lines as $line)<p>{{ $line }}</p>@endforeach</div>
    </div>
@endif
