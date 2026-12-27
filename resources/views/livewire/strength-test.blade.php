@php
    use App\Support\Format;
    use App\Support\Joints;
    $painLabel = $athlete->painLabel();
@endphp
<div class="space-y-5" x-init="window.ptClock.offset = Date.parse('{{ $serverNow }}') - Date.now()" x-on:pt-resume.window="$wire.$refresh()">
    <header class="pt-2">
        <p class="eyebrow">Rep-max sets, not 1-rep maxes</p>
        <h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Strength test</h1>
    </header>

    @if (! $active)
        @if ($view)
            {{-- Results --}}
            <section class="card card-pad">
                <div class="mb-3 flex items-center justify-between">
                    <div><p class="eyebrow">Results · {{ $view->date->format('j M Y') }}</p><p class="text-sm text-dim">Estimated 1RM = weight × (1 + (reps + RIR) / 30)</p></div>
                    @if ($history->count() > 1)
                        <select wire:model.live="viewId" class="field h-9 w-auto text-sm">@foreach ($history as $h)<option value="{{ $h->id }}">{{ $h->date->format('j M Y') }}</option>@endforeach</select>
                    @endif
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-[11px] uppercase tracking-wider text-mute"><th class="py-2 font-medium">Lift</th><th class="font-medium">Best set</th><th class="text-right font-medium">e1RM</th></tr></thead>
                        <tbody>
                            @foreach ($view->entries as $e)
                                @php $best = $e->attempts->sortByDesc('e1rm')->first(); @endphp
                                <tr class="border-t border-line">
                                    <td class="py-2.5 pr-2">{{ $e->exercise->name }}@if ($e->machine)<span class="block text-xs text-mute">{{ $e->machine }}</span>@endif</td>
                                    <td class="whitespace-nowrap text-dim">{{ $best ? Format::kg($best->weight).' × '.$best->reps.' @'.Format::kg($best->rir) : ($e->status === 'skipped' ? 'skipped' : '–') }}@if ($best?->pain !== null && $best->pain > 0)<span class="ml-1 text-xs {{ $best->pain > $athlete->painLimit() ? 'text-rose' : 'text-amber' }}">{{ strtolower($athlete->painShortLabel() ?? 'pain') }} {{ $best->pain }}</span>@endif</td>
                                    <td class="text-right num text-lg">{{ $e->best_e1rm ? Format::kg($e->best_e1rm) : ($e->is_amrap && $best ? $best->reps.' reps' : '–') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            @if ($weights)
                <section class="card card-pad">
                    <p class="eyebrow mb-1">Working weights at RIR 2</p>
                    <p class="mb-3 text-sm text-dim">e1RM ÷ (1 + (reps + RIR) / 30), rounded down to a weight you can load</p>
                    <div class="overflow-x-auto"><table class="w-full text-sm">
                        <thead><tr class="text-[11px] uppercase tracking-wider text-mute"><th class="py-2 text-left font-medium">Lift</th><th class="font-medium">×5</th><th class="font-medium">×8</th><th class="font-medium">×10</th><th class="font-medium">×12</th></tr></thead>
                        <tbody>@foreach ($weights as $w)<tr class="border-t border-line text-center"><td class="py-2 text-left">{{ $w['exercise'] }}</td><td class="num text-base">{{ Format::kg($w['x5']) }}</td><td class="num text-base">{{ Format::kg($w['x8']) }}</td><td class="num text-base">{{ Format::kg($w['x10']) }}</td><td class="num text-base">{{ Format::kg($w['x12']) }}</td></tr>@endforeach</tbody>
                    </table></div>
                    <button wire:click="applyResults({{ $view->id }})" class="btn-ghost mt-4 w-full">Re-apply to upcoming workouts</button>
                </section>
            @endif
        @endif

        @if (! $protocol)
            <section class="card card-pad text-center">
                <x-icon name="trophy" class="mx-auto size-10 text-mute" />
                <h2 class="mt-3 text-lg font-semibold">No strength test in your program yet</h2>
                <p class="mx-auto mt-1 max-w-sm text-sm text-dim">Claude adds one when it builds your program, if it suits your goal. It sets your starting weights from a few rep-max sets.</p>
            </section>
        @else
        <section class="card card-pad space-y-4">
            <p class="eyebrow">{{ $view ? 'Retest' : 'Before you start' }}</p>
            <ul class="space-y-2 text-sm text-dim">
                <li class="flex gap-2"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-brand" />Carb + protein meal 2–3 hours before.</li>
                <li class="flex gap-2"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-brand" />Safety pins on the bench, or ask for a spotter.</li>
                <li class="flex gap-2"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-brand" />Note each machine's brand – stacks differ between machines.</li>
                <li class="flex gap-2"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-brand" />Allow about {{ max(30, (int) round(count($protocol) * 7.5 / 10) * 10) }} minutes. {{ count($protocol) }} lifts, in the order shown.</li>
            </ul>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label">Where</label>
                    <select wire:model="gymId" class="field"><option value="">–</option>@foreach ($gyms as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach</select></div>
                <div><label class="label">Body weight (kg)</label><input type="text" inputmode="decimal" wire:model="bodyweight" class="field num text-xl"></div>
            </div>
            <button wire:click="start" class="btn-primary btn-lg w-full"><x-icon name="play" class="size-5" /> Start strength test</button>
        </section>

        <section class="card card-pad">
            <p class="eyebrow mb-3">How each lift is tested</p>
            <ol class="space-y-2 text-sm text-dim">
                <li><b class="text-fg">1. Pick a test weight</b> you think you can lift for the target reps. Unsure? Go lighter – you can retest.</li>
                <li><b class="text-fg">2. Warm up:</b> 10 reps at ~40%, 5 at 60%, 3 at 75%, 1 at 90%. Rest 60–90 s between.</li>
                <li><b class="text-fg">3. Test set:</b> rep until 0–1 reps left with clean form. Stop when the bar slows right down. No grinding, no half reps.</li>
                <li><b class="text-fg">4. Log it:</b> weight, reps and RIR{{ $painLabel ? ', plus '.strtolower($painLabel).' on lifts that load it' : '' }}.</li>
                <li><b class="text-fg">5. Too light?</b> If you beat the top of the range by more than 3 reps, rest 3–4 min, add 5–10% and test once more (max 2 sets).</li>
                <li><b class="text-fg">6. Rest:</b> 3 min after compounds, 2 min after isolation.</li>
            </ol>
        </section>
        @endif
    @else
        {{-- Active test --}}
        <div class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1 no-scrollbar">
            @foreach ($active->entries as $e)
                <button type="button" wire:click="go({{ $e->id }})" class="shrink-0 rounded-lg border px-2.5 py-1.5 text-xs {{ $current?->id === $e->id ? 'border-brand text-brand' : ($e->status === 'done' ? 'border-brand/30 bg-brand/10 text-fg' : ($e->status === 'skipped' ? 'border-line text-mute line-through' : 'border-line text-dim')) }}">{{ $e->position }}. {{ Str::limit($e->exercise->name, 18) }}</button>
            @endforeach
        </div>

        @if ($lastResult)
            <div class="rounded-2xl border p-4 {{ $lastResult['advice'] ? 'border-amber/40 bg-amber/10' : 'border-brand/30 bg-brand/10' }}">
                <p class="text-sm font-semibold">{{ $lastResult['entry'] }}: {{ $lastResult['e1rm'] ? 'e1RM '.Format::kg($lastResult['e1rm']).' kg' : 'logged' }}</p>
                @if ($lastResult['advice'])<p class="mt-1 text-sm text-amber">{{ $lastResult['advice'] }}</p>@endif
            </div>
        @endif

        @if ($current)
            @php $ex = $current->exercise; $prev = $current->attempts->last(); @endphp
            <section class="card overflow-hidden" wire:key="entry-{{ $current->id }}-{{ $current->attempts->count() }}"
                     x-data="{ w: @js($prev?->weight), r: null, rir: 1, k: 0, m: @js($current->machine ?? ''), n: '',
                        get e1() { return (this.w > 0 && this.r > 0) ? Math.round(this.w * (1 + (+this.r + +this.rir) / 30) * 10) / 10 : null },
                        warm(p) { return this.w ? Math.round(this.w * p / {{ $ex->loadStep() }}) * {{ $ex->loadStep() }} : '–' } }">
                <div class="flex gap-4 p-4">
                    <x-exercise-sheet :exercise="$ex" class="shrink-0"><x-demo :exercise="$ex" class="size-28 rounded-2xl" /></x-exercise-sheet>
                    <div class="min-w-0">
                        <p class="eyebrow">Lift {{ $current->position }} of {{ $active->entries->count() }}{{ $current->attempts->count() ? ' · retest' : '' }}</p>
                        <h2 class="mt-1 text-xl font-semibold leading-tight">{{ $ex->name }}</h2>
                        <p class="mt-1 num text-2xl text-brand">{{ $current->is_amrap ? 'Max reps' : $current->target_reps.' reps' }}</p>
                        @if ($current->note)<p class="text-xs text-dim">{{ $current->note }}</p>@endif
                    </div>
                </div>
                @php
                    $stressed = $athlete->stressedJoints($ex);
                    $jointNames = collect($stressed)->keys()->map(fn ($j) => Joints::label($j))->implode(' / ');
                    $painLimit = $stressed ? min(array_map(fn ($j) => $athlete->painLimit($j), array_keys($stressed))) : null;
                @endphp
                @if ($ex->slug === 'hack-squat' && isset($stressed['knee']))
                    <p class="mx-4 mb-3 rounded-xl border border-amber/30 bg-amber/10 p-3 text-xs text-amber">Knee rule: if the hack squat goes above {{ $painLimit }}/10, stop and note the depth where pain started. Leg press becomes your main quad lift.</p>
                @elseif ($stressed)
                    <p class="mx-4 mb-3 rounded-xl border border-amber/30 bg-amber/10 p-3 text-xs text-amber">{{ $jointNames }} rule: if this goes above {{ $painLimit }}/10, stop and note where the pain started (depth, grip, weight). Claude will work around it.</p>
                @endif
                <div class="space-y-4 border-t border-line p-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div><p class="label">{{ $current->is_amrap ? 'Added weight (kg)' : 'Weight ('.$ex->loadLabel().')' }}</p>
                            <div class="stepper h-14"><button type="button" x-on:click="w = Math.max(0, (+w || 0) - {{ $ex->stepperStep() }})">−</button><input type="text" inputmode="decimal" x-model.number="w"><button type="button" x-on:click="w = (+w || 0) + {{ $ex->stepperStep() }}">+</button></div></div>
                        <div><p class="label">Reps</p>
                            <div class="stepper h-14"><button type="button" x-on:click="r = Math.max(0, (+r || 0) - 1)">−</button><input type="number" inputmode="numeric" x-model.number="r"><button type="button" x-on:click="r = (+r || 0) + 1">+</button></div></div>
                    </div>
                    @unless ($current->is_amrap)
                        <div class="rounded-xl bg-sunken p-3">
                            <p class="mb-2 text-[11px] uppercase tracking-wider text-mute">Warm-up for this weight</p>
                            <div class="grid grid-cols-4 gap-2 text-center">
                                <template x-for="[p, reps] in [[.4, 10], [.6, 5], [.75, 3], [.9, 1]]"><div><p class="num text-lg" x-text="warm(p)"></p><p class="text-[10px] text-mute" x-text="reps + ' reps'"></p></div></template>
                            </div>
                        </div>
                    @endunless
                    <div>
                        <p class="label">Reps left (RIR)</p>
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" x-on:click="rir = 0" class="h-11 rounded-xl border text-sm" :class="rir === 0 ? 'border-brand bg-brand/10 text-brand' : 'border-line bg-sunken text-dim'">0 – nothing left</button>
                            <button type="button" x-on:click="rir = 1" class="h-11 rounded-xl border text-sm" :class="rir === 1 ? 'border-brand bg-brand/10 text-brand' : 'border-line bg-sunken text-dim'">1 – one more</button>
                        </div>
                    </div>
                    @if ($stressed)
                        <div><div class="flex justify-between"><span class="label">{{ $jointNames }} pain</span><span class="num text-base" :class="k > {{ $painLimit }} ? 'text-rose' : ''" x-text="k + '/10'"></span></div>
                            <input type="range" min="0" max="10" x-model.number="k" class="w-full accent-brand"></div>
                    @endif
                    <div class="grid gap-3 sm:grid-cols-2">
                        <input x-model="m" placeholder="Machine brand / setting" class="field text-sm">
                        <input x-model="n" placeholder="Notes (depth, grip…)" class="field text-sm">
                    </div>
                    <div class="flex items-center justify-between rounded-xl bg-sunken px-4 py-3" x-show="e1"><span class="text-sm text-dim">Estimated 1RM</span><span class="num text-2xl text-brand" x-text="e1 + ' kg'"></span></div>
                    <div class="flex gap-2">
                        <button type="button" class="btn-primary btn-lg flex-1" x-on:click="$wire.log({{ $current->id }}, w, r, rir, {{ $stressed ? 'k' : 'null' }}, m, n)"><x-icon name="check" class="size-5" /> Log test set</button>
                        <button type="button" class="btn-ghost btn-lg" wire:click="skipEntry({{ $current->id }})" wire:confirm="Skip this lift?">Skip</button>
                    </div>
                </div>
            </section>
        @else
            <section class="card card-pad text-center">
                <x-icon name="trophy" class="mx-auto size-10 text-brand" />
                <h2 class="mt-2 text-xl font-semibold">All lifts tested</h2>
                <p class="mt-1 text-sm text-dim">Saving applies the new working weights to every upcoming workout.</p>
            </section>
        @endif

        <button type="button" wire:click="finish" wire:confirm="Finish the test and apply the results?" class="btn-ghost btn-lg w-full">Finish & apply results</button>

        @if ($active->rest_ends_at && $active->rest_ends_at->gt(now()->subSeconds(5)))
            <div wire:key="trest-{{ $active->rest_ends_at->timestamp }}" x-data="restTimer('{{ $active->rest_ends_at->toIso8601String() }}', 180)" x-show="running" class="fixed inset-x-3 bottom-24 z-40 mx-auto max-w-md lg:bottom-6">
                <div class="flex items-center gap-3 rounded-2xl border border-line-2 bg-raise/95 px-4 py-3 shadow-2xl backdrop-blur">
                    <div class="flex-1"><p class="text-[10px] uppercase tracking-wider text-mute">Rest before next lift</p><p class="num text-4xl leading-none" x-text="text"></p></div>
                    <button type="button" wire:click="skipRest" class="btn-primary h-11">Skip</button>
                </div>
            </div>
        @endif
    @endif
</div>
