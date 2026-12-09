@php
    use App\Support\Format;
    use App\Support\Joints;
    use App\Support\SwapReasons;
    $sum = $s->summary ?? [];
    $athlete = auth()->user();
@endphp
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
    @if ($s->status === 'completed')
        <section id="strava" class="card card-pad space-y-4" @if ($stravaPolling) wire:poll.2s="checkStrava" @endif>
            <div class="flex items-center gap-2">
                <x-icon name="share" class="size-5 text-[#FC5200]" /><p class="font-semibold">Strava</p>
                @if ($s->strava_status === 'posted')<span class="chip-brand ml-auto">Posted</span>
                @elseif ($s->strava_status === 'processing')<span class="chip-sky ml-auto">Processing</span>
                @elseif ($s->strava_status === 'failed')<span class="chip-rose ml-auto">Not posted</span>@endif
            </div>

            @if (! $strava)
                <p class="text-sm text-dim">Share this workout to Strava with every exercise, set and Strava's muscle map, plus estimated calories and time.</p>
                <a href="{{ route('settings') }}#strava" wire:navigate class="btn-ghost">Connect Strava in Settings</a>
            @elseif ($s->strava_status === 'posted')
                <p class="text-sm text-dim">On Strava as Weight Training{{ $s->strava_posted_at ? ' · posted '.$s->strava_posted_at->diffForHumans() : '' }}.</p>
                <a href="{{ $s->stravaUrl() }}" target="_blank" rel="noopener" class="btn h-11 bg-[#FC5200] text-white hover:bg-[#E34A00]">View on Strava</a>
            @elseif ($s->strava_status === 'processing')
                <p class="flex items-center gap-2 text-sm text-dim">
                    @if ($stravaPolling)<span class="size-4 animate-spin rounded-full border-2 border-[#FC5200] border-t-transparent"></span> Strava is processing your workout…
                    @else Strava is taking longer than usual. @endif
                </p>
                @unless ($stravaPolling)<button type="button" wire:click="checkStrava" class="btn-ghost">Check again</button>@endunless
            @else
                @if ($s->strava_error)<p class="rounded-xl border border-rose/30 bg-rose/10 p-3 text-sm text-rose">{{ $s->strava_error }}</p>@endif
                @if ($stravaPreview)
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ([['Calories', '≈ '.$stravaPreview['calories'].' kcal'], ['Time', \App\Support\Format::duration($stravaPreview['elapsed_seconds'])],
                            ['Active', \App\Support\Format::duration($stravaPreview['active_seconds'])], ['Sets', $stravaPreview['set_count']]] as [$label, $value])
                            <div class="rounded-xl bg-sunken p-3" wire:key="sp-{{ $label }}"><p class="eyebrow">{{ $label }}</p><p class="num mt-1 text-2xl">{{ $value }}</p></div>
                        @endforeach
                    </div>
                    @if ($stravaPreview['muscles'])
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($stravaPreview['muscles'] as $muscle)<span class="chip" wire:key="m-{{ $muscle }}">{{ $muscle }}</span>@endforeach
                        </div>
                    @endif
                    @if ($stravaPreview['set_count'] === 0)
                        <p class="text-xs text-mute">No sets were logged, so this goes up as a plain Weight Training activity without the exercise list or muscle map.</p>
                    @endif
                @endif
                @if ($strava->canPost())
                    <form wire:submit="postToStrava" class="space-y-3">
                        <div><label for="strava-name" class="label">Title</label><input id="strava-name" wire:model="stravaName" class="field" maxlength="250">
                            @error('stravaName')<p class="mt-1 text-xs text-rose">{{ $message }}</p>@enderror</div>
                        <div><label for="strava-description" class="label">Description</label><textarea id="strava-description" wire:model="stravaDescription" rows="7" class="field text-sm"></textarea>
                            @error('stravaDescription')<p class="mt-1 text-xs text-rose">{{ $message }}</p>@enderror</div>
                        <div><label for="strava-visibility" class="label">Who can see it</label>
                            <select id="strava-visibility" wire:model="stravaVisibility" class="field">
                                @foreach (\App\Models\StravaAccount::VISIBILITIES as $value => $label)<option value="{{ $value }}" wire:key="sv-{{ $value ?: 'default' }}">{{ $label }}</option>@endforeach
                            </select></div>
                        <button class="btn h-12 w-full bg-[#FC5200] text-white hover:bg-[#E34A00]" wire:loading.attr="disabled" wire:target="postToStrava">
                            <span wire:loading.remove wire:target="postToStrava">{{ $s->strava_status === 'failed' ? 'Try posting again' : 'Post to Strava' }}</span>
                            <span wire:loading wire:target="postToStrava">Posting…</span>
                        </button>
                        <p class="text-xs text-mute">Calories are an estimate from your bodyweight and session time. Strava draws the muscle map from the exercises.</p>
                    </form>
                @else
                    <p class="text-sm text-amber">Strava didn't grant upload access. <a href="{{ route('strava.connect') }}" class="font-semibold underline">Reconnect Strava</a> and keep “Upload your activities” ticked.</p>
                @endif
            @endif
        </section>
    @endif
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
                @if ($se->replaced_exercise_id)<p class="mt-2 text-xs text-sky">Swapped from {{ $se->replacedExercise?->name }} – {{ SwapReasons::label($se->replacement_reason) }}{{ $se->replacement_notes ? ': '.$se->replacement_notes : '' }}</p>@endif
                @if ($se->skip_reason)<p class="mt-2 text-xs text-mute">Reason: {{ SwapReasons::label($se->skip_reason) }}</p>@endif
                @if ($se->sets->isNotEmpty())
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($se->sets as $set)
                            <span class="rounded-lg border px-2.5 py-1 num text-base {{ $set->is_failure ? 'border-rose/40 text-rose' : 'border-line' }}">{{ $set->reps !== null ? Format::kg($set->weight).' × '.$set->reps : Format::duration((int) $set->duration_seconds) }}@if ($set->rir !== null && ! $set->is_failure)<span class="ml-1 text-xs text-mute">@ {{ Format::kg($set->rir) }}</span>@endif</span>
                        @endforeach
                    </div>
                @endif
                @if ($se->pain)<p class="mt-2 text-xs {{ $se->pain > $athlete->painLimit() ? 'text-rose' : 'text-amber' }}">{{ collect($athlete->stressedJoints($se->exercise))->keys()->map(fn ($j) => Joints::label($j))->implode(' / ') ?: ($athlete->painShortLabel() ?? 'Pain') }} {{ $se->pain }}/10</p>@endif
                @if ($se->feedback)<p class="mt-2 text-xs text-dim">“{{ $se->feedback }}”</p>@endif
            </div>
          @endforeach
          </x-superset>
        @endforeach
    </section>
    @if ($s->notes || $s->rating)
        <section class="card card-pad text-sm text-dim">
            @if ($s->rating)
                @php $painNote = $athlete->painShortLabel() || $s->pain !== null ? ' · '.($athlete->painShortLabel() ?? 'Pain').' '.($s->pain ?? '–').'/10' : ''; @endphp
                <p>Difficulty {{ $s->rating }}/5 · Energy {{ $s->energy ?? '–' }}/5{{ $painNote }}</p>
            @endif
            @if ($s->notes)<p class="mt-2">{{ $s->notes }}</p>@endif
        </section>
    @endif
    <div class="flex justify-between">
        <a href="{{ route('dashboard') }}" wire:navigate class="btn-primary">Back to dashboard</a>
        <button wire:click="delete" wire:confirm="Delete this workout permanently?" class="btn-quiet text-rose">Delete</button>
    </div>
</div>
