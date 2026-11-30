@php use App\Support\Format; $sum = $s->summary ?? []; @endphp
<div class="space-y-5">
    <a href="{{ route('history') }}" wire:navigate class="btn-quiet -ml-3 mt-2"><x-icon name="chevron-left" class="size-4" /> History</a>
    @if ($finished)
        <div class="relative overflow-hidden rounded-3xl border border-brand/30 bg-brand/10 p-6 text-center">
            <x-icon name="trophy" class="mx-auto size-12 text-brand" />
            <h1 class="mt-3 font-display text-4xl tracking-tight sm:text-5xl">Workout done</h1>
            <p class="mt-1 text-sm text-dim">Logged and synced for Claude. Eat, hydrate, sleep.</p>
        </div>
    @else
        <header><p class="eyebrow">{{ $s->date->format('l j F Y') }}</p><h1 class="mt-1 text-3xl font-semibold">{{ $s->title }}</h1></header>
    @endif
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([['Duration', ($sum['duration_min'] ?? $s->durationMinutes()).' min'], ['Sets', $sum['sets'] ?? 0], ['Volume', number_format($sum['volume_kg'] ?? 0).' kg'], ['Reps', $sum['reps'] ?? 0]] as [$l, $v])
            <div class="card card-pad"><p class="eyebrow">{{ $l }}</p><p class="num mt-1 text-3xl">{{ $v }}</p></div>
        @endforeach
    </div>
    @if (! empty($sum['prs']))
        <section class="card card-pad"><p class="eyebrow mb-3">Personal records (e1RM)</p>
            @foreach ($sum['prs'] as $pr)<div class="flex items-center justify-between border-b border-line py-2 last:border-0"><span class="flex items-center gap-2 text-sm"><x-icon name="trophy" class="size-4 text-brand" />{{ $pr['exercise'] }}</span><span class="num text-lg">{{ Format::kg($pr['previous']) }} → <span class="text-brand">{{ Format::kg($pr['e1rm']) }}</span></span></div>@endforeach
        </section>
    @endif
    <section class="space-y-3">
        @foreach (\App\Support\Supersets::blocks($s->exercises) as $block)
          <x-superset :block="$block">
          @foreach ($block['items'] as $se)
            <div class="card p-4 {{ $se->status === 'skipped' ? 'opacity-60' : '' }}">
                <div class="flex items-start justify-between gap-3">
                    <div><p class="font-medium"><x-superset-label :block="$block" :exercise="$se" class="mr-1.5 align-text-bottom" />{{ $se->exercise->name }}</p>
                        <p class="text-xs text-mute">Target {{ $se->prescription() }}{{ $se->target_rir ? ' @ RIR '.$se->target_rir : '' }}</p></div>
                    @if ($se->status === 'skipped')<span class="chip">Skipped</span>@endif
                </div>
                @if ($se->replaced_exercise_id)<p class="mt-2 text-xs text-sky">Swapped from {{ $se->replacedExercise?->name }} – {{ config('pt.replacement_reasons')[$se->replacement_reason] ?? $se->replacement_reason }}{{ $se->replacement_notes ? ': '.$se->replacement_notes : '' }}</p>@endif
                @if ($se->skip_reason)<p class="mt-2 text-xs text-mute">Reason: {{ config('pt.replacement_reasons')[$se->skip_reason] ?? $se->skip_reason }}</p>@endif
                @if ($se->sets->isNotEmpty())
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($se->sets as $set)
                            <span class="rounded-lg border px-2.5 py-1 num text-base {{ $set->is_failure ? 'border-rose/40 text-rose' : 'border-line' }}">{{ $set->reps !== null ? Format::kg($set->weight).' × '.$set->reps : Format::duration((int) $set->duration_seconds) }}@if ($set->rir !== null && ! $set->is_failure)<span class="ml-1 text-xs text-mute">@ {{ Format::kg($set->rir) }}</span>@endif</span>
                        @endforeach
                    </div>
                @endif
                @if ($se->knee_pain)<p class="mt-2 text-xs {{ $se->knee_pain > 3 ? 'text-rose' : 'text-amber' }}">Knee {{ $se->knee_pain }}/10</p>@endif
                @if ($se->feedback)<p class="mt-2 text-xs text-dim">“{{ $se->feedback }}”</p>@endif
            </div>
          @endforeach
          </x-superset>
        @endforeach
    </section>
    @if ($s->notes || $s->rating)
        <section class="card card-pad text-sm text-dim">
            @if ($s->rating)<p>Difficulty {{ $s->rating }}/5 · Energy {{ $s->energy ?? '–' }}/5 · Knee {{ $s->knee_pain ?? '–' }}/10</p>@endif
            @if ($s->notes)<p class="mt-2">{{ $s->notes }}</p>@endif
        </section>
    @endif
    <div class="flex justify-between">
        <a href="{{ route('dashboard') }}" wire:navigate class="btn-primary">Back to dashboard</a>
        <button wire:click="delete" wire:confirm="Delete this workout permanently?" class="btn-quiet text-rose">Delete</button>
    </div>
</div>
