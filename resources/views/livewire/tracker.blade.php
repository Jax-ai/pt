@php
    use App\Support\Format;
    use App\Support\Joints;
    use App\Support\Supersets;
    use App\Support\SwapReasons;
    $blocks = Supersets::blocks($session->exercises);
    $painLabel = $athlete->painLabel();
@endphp
<div class="space-y-4"
     x-data="{ wake: localStorage.getItem('pt.wake') === '1', finishing: false, sheet: null, sheetSe: null, reason: null, notes: '',
               open(kind, se) { this.sheet = kind; this.sheetSe = se; this.reason = null; this.notes = ''; },
               close() { this.sheet = null; this.sheetSe = null; this.$wire.set('search', '') } }"
     x-init="window.ptClock.offset = Date.parse('{{ $serverNow }}') - Date.now(); ptQueue.flush(); if (wake) ptWake.on();"
     x-on:pt-synced.window="$wire.$refresh()"
     x-on:pt-resume.window="ptQueue.count() || $wire.$refresh()">

    {{-- Sticky session header --}}
    <header data-workout-header class="sticky top-0 z-30 -mx-4 border-b border-line bg-ink/90 px-4 pb-3 pt-[max(env(safe-area-inset-top),0.75rem)] backdrop-blur-xl sm:-mx-6 sm:px-6 lg:top-0">
        <div class="flex items-center gap-3">
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold">{{ $session->title }}</p>
                <p class="flex items-center gap-1.5 text-xs text-mute">
                    @if ($gym)<x-icon name="pin" class="size-3.5" />{{ $gym->name }} ·@endif
                    {{ $doneCount }}/{{ $session->exercises->count() }} exercises
                </p>
            </div>
            <div class="text-right" x-data="elapsed('{{ $session->started_at->toIso8601String() }}')">
                <p class="num text-2xl leading-none" x-text="text">0:00</p><p class="text-[10px] uppercase tracking-wider text-mute">elapsed</p>
            </div>
            <button type="button" class="btn-ghost size-10 p-0" :class="wake && 'text-brand border-brand/40'" title="Keep screen on"
                    x-on:click="wake = !wake; localStorage.setItem('pt.wake', wake ? '1' : '0'); wake ? ptWake.on() : ptWake.off()">
                <x-icon name="phone" class="size-5" />
            </button>
            <x-refresh-button class="lg:hidden" />
        </div>
        <div class="mt-3 flex gap-1">
            @foreach ($session->exercises as $se)
                <button type="button" wire:click="setCurrent({{ $se->id }})" class="h-1.5 flex-1 rounded-full {{ $se->status === 'done' ? 'bg-brand' : ($se->status === 'skipped' ? 'bg-line-2' : ($current?->id === $se->id ? 'bg-fg' : 'bg-raise')) }}" title="{{ $se->exercise->name }}"></button>
            @endforeach
        </div>
    </header>

    {{-- Current exercise --}}
    @if ($current)
        @php
            $ex = $current->exercise; $i = $info[$current->id]; $sg = $i['suggest']; $last = $i['last'];
            $timed = $ex->isTimed(); $dur = $ex->measure === 'duration';
            $currentBlock = $blocks->first(fn ($b) => $b['items']->contains('id', $current->id));
        @endphp
        <section class="card overflow-hidden {{ $currentBlock['superset'] ? '!border-2 !border-violet/60' : '' }}" wire:key="current-{{ $current->id }}">
            @if ($currentBlock['superset'])
                <div class="border-b border-violet/40 bg-violet/10 p-3">
                    <p class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-violet"><x-icon name="link" class="size-4" /> Superset {{ $currentBlock['superset'] }}</p>
                    <p class="mt-1 text-xs text-dim">Alternate one set of each, then rest.</p>
                    <div class="mt-2 space-y-1.5">
                        @foreach ($currentBlock['members'] as $label => $member)
                            @php $isNow = $member->id === $current->id; @endphp
                            <button type="button" wire:key="ss-{{ $member->id }}" wire:click="setCurrent({{ $member->id }})" @if ($isNow) aria-current="true" @endif
                                    class="flex w-full items-center gap-2.5 rounded-xl border p-2 text-left {{ $isNow ? 'border-violet bg-card' : 'border-transparent opacity-70' }}">
                                <x-superset-label :block="$currentBlock" :exercise="$member" />
                                <span class="min-w-0 flex-1 truncate text-sm {{ $isNow ? 'font-semibold' : '' }}">{{ $member->exercise->name }}</span>
                                <span class="shrink-0 text-xs text-mute">{{ $member->status === 'skipped' ? 'Skipped' : $member->sets->count().'/'.$member->target_sets.' sets' }}</span>
                                <span class="w-8 shrink-0 text-right text-[10px] font-bold uppercase text-violet">{{ $isNow ? 'Now' : '' }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="flex gap-4 p-4">
                <x-exercise-sheet :exercise="$ex" class="shrink-0">
                    <div class="relative">
                        <x-demo :exercise="$ex" class="size-28 rounded-2xl sm:size-36" />
                        <span class="absolute bottom-1.5 right-1.5 rounded-md bg-black/70 px-1.5 py-0.5 text-[10px] font-semibold text-white">FORM</span>
                    </div>
                </x-exercise-sheet>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap gap-1.5">
                        @if ($current->replaced_exercise_id)<span class="chip-sky"><x-icon name="swap" class="size-3" /> for {{ $current->replacedExercise?->name }}</span>@endif
                    </div>
                    <h2 class="mt-1 text-xl font-semibold leading-tight">{{ $ex->name }}</h2>
                    <p class="mt-1 num text-2xl text-brand">{{ $current->prescription() }}@if ($current->target_rir)<span class="ml-2 text-base text-dim">RIR {{ $current->target_rir }}</span>@endif</p>
                    @if ($current->technique)<p class="mt-1 text-xs font-medium text-amber">{{ $current->technique }}</p>@endif
                </div>
            </div>

            @if (! $timed)
                <div class="mx-4 mb-3 space-y-1.5 rounded-xl bg-sunken p-3 text-sm">
                    @if ($sg['weight'])
                        <div class="flex items-center justify-between gap-2"><span class="text-dim">{{ $sg['kind'] === 'plan' ? 'Planned' : 'Suggested' }}</span><span class="num text-lg">{{ Format::kg($sg['weight']) }} <span class="text-xs text-mute">{{ $ex->loadLabel() }}</span></span></div>
                    @endif
                    @if ($sg['kind'] !== 'plan')<p class="text-xs {{ ['up' => 'text-mint', 'down' => 'text-rose', 'deload' => 'text-sky', 'cap' => 'text-amber'][$sg['kind']] ?? 'text-mute' }}">{{ $sg['reason'] }}</p>@endif
                    @if (isset($sg['alt']))<p class="text-xs text-mute">Going by your last workout: {{ Format::kg($sg['alt']) }} kg. {{ $sg['alt_reason'] }}</p>@endif
                    @if ($last)<p class="text-xs text-mute">Last ({{ $last['date']->format('j M') }}): <span class="text-dim">{{ $last['text'] }}</span></p>@endif
                </div>
            @endif

            @if (! empty($i['missing']))
                <div class="mx-4 mb-3 flex items-center gap-2 rounded-xl border border-amber/30 bg-amber/10 p-3 text-xs text-amber">
                    <x-icon name="alert" class="size-4 shrink-0" /> Not on {{ $gym->name }}'s equipment list. Swap it?
                </div>
            @endif
            @if ($current->plan_notes)<p class="mx-4 mb-3 text-xs text-dim">{{ $current->plan_notes }}</p>@endif
            @php
                $stressed = $athlete->stressedJoints($ex);
                $jointNames = collect($stressed)->keys()->map(fn ($j) => Joints::label($j))->implode(' / ');
                $painLimit = $stressed ? min(array_map(fn ($j) => $athlete->painLimit($j), array_keys($stressed))) : null;
                $avoidedFor = $athlete->avoidsExercise($ex);
            @endphp
            @if ($avoidedFor)<p class="mx-4 mb-3 text-xs text-rose">Not for your {{ strtolower($avoidedFor) }} right now – swap it.</p>@endif
            @if ($stressed)<p class="mx-4 mb-3 text-xs text-amber">{{ $jointNames }} rule: up to {{ $painLimit }}/10 is OK if gone by tomorrow. More than that → swap it this week.</p>@endif

            {{-- Sets --}}
            @php
                $repTarget = $current->rep_min && $current->rep_max && $current->rep_min !== $current->rep_max ? $current->rep_min.'–'.$current->rep_max : ($current->rep_max ?? $current->rep_min);
                preg_match_all('/\d+/', (string) $current->target_rir, $rirDigits);
                $rirTarget = $rirDigits[0] ? [min(array_map('intval', $rirDigits[0])), max(array_map('intval', $rirDigits[0]))] : null;
                $repGoal = $current->rep_max ?? $current->rep_min;
                $othersPending = $session->exercises->contains(fn ($e) => $e->status === 'pending' && $e->id !== $current->id);
                $weightLabel = $ex->load_type === 'bodyweight' ? 'Added weight' : 'Weight';
            @endphp
            <div class="border-t border-line pb-2">
                <div class="flex items-baseline justify-between gap-2 px-4 pb-1 pt-3.5">
                    <p class="eyebrow">Sets</p>
                    <p class="text-xs text-dim">{{ $current->sets->count() }} of {{ $current->target_sets }} logged</p>
                </div>
                @for ($n = 1; $n <= $current->target_sets; $n++)
                    @php
                        $log = $current->sets->firstWhere('set_number', $n);
                        $prevLog = $current->sets->firstWhere('set_number', $n - 1);
                        $lastSet = $last ? $last['sets']->firstWhere('set_number', $n) : null;
                        $firstOpen = ! $log && $current->sets->count() === $n - 1;
                        // Start from today's plan. Only a weight changed on an earlier set carries over to the next one.
                        $cfg = [
                            'se' => $current->id, 'n' => $n, 'logged' => (bool) $log, 'isNext' => $firstOpen, 'timed' => $timed, 'dur' => $dur,
                            'weight' => $log?->weight ?? $prevLog?->weight ?? $sg['weight'] ?? $lastSet?->weight,
                            'reps' => $log?->reps ?? $repGoal ?? $prevLog?->reps ?? $lastSet?->reps, 'repGoal' => $repGoal,
                            'secs' => $log?->duration_seconds ?? ($dur ? ($current->minutes_min ?? 20) * 60 : ($current->seconds ?? 45)),
                            'rir' => $log?->rir ?? null, 'fail' => (bool) $log?->is_failure, 'step' => $ex->stepperStep(),
                            'rest' => $n >= $current->target_sets && ! $othersPending ? 0 : $current->rest_seconds ?? $ex->defaultRest(), 'superset' => (bool) $current->superset, 'rirTarget' => $rirTarget,
                        ];
                        $lastText = $lastSet ? ($timed ? ($dur ? round($lastSet->duration_seconds / 60).' min' : $lastSet->duration_seconds.' s') : Format::kg($lastSet->weight).' × '.$lastSet->reps) : null;
                    @endphp
                    <div wire:key="set-{{ $current->id }}-{{ $n }}-{{ $log?->updated_at?->timestamp ?? 'new-'.$ex->id.'-'.$sg['weight'].'x'.$repGoal }}"
                         x-data="{ ...@js($cfg), editing: @js($firstOpen), queued: false,
                            {{-- A set saved on the phone but not yet on the server wins over what the server rendered. --}}
                            init() {
                                const mine = ptQueue.find(this.se, this.n), prev = ptQueue.find(this.se, this.n - 1);
                                if (mine) { this.fill(mine.data, true); this.logged = true; this.queued = true; this.editing = false; }
                                else if (!this.logged && prev) { this.fill(prev.data); this.editing = true; }
                            },
                            {{-- full: everything that was logged; otherwise just carry the load over to the next set, whose reps or time stay as planned. --}}
                            fill(d, full = false) {
                                if (this.timed) { if (full) this.secs = d.duration_seconds ?? this.secs; return; }
                                this.weight = d.weight ?? this.weight;
                                if (full || !this.repGoal) this.reps = d.reps ?? this.reps;
                                if (full) { this.rir = d.rir ?? null; this.fail = !!d.is_failure; }
                            },
                            get mins() { return Math.round(this.secs / 60) },
                            get summary() { return this.timed ? (this.dur ? this.mins + ' min' : this.secs + ' s') : (parseFloat(this.weight) || 0) + ' × ' + (parseInt(this.reps) || 0) },
                            get effort() {
                                if (this.fail) return 'Failed a rep';
                                return this.rir === null ? 'Optional' : ['Nothing left', '1 more rep', '2 more reps', '3 more reps', '4 or more – easy'][this.rir] ?? '';
                            },
                            inTarget(v) { return !!this.rirTarget && v >= this.rirTarget[0] && v <= this.rirTarget[1] },
                            stepW(d) { this.weight = Math.max(0, Math.round(((parseFloat(this.weight) || 0) + d) * 100) / 100) },
                            stepR(d) { this.reps = Math.max(0, (parseInt(this.reps) || 0) + d) },
                            stepS(d) { this.secs = Math.max(0, (parseInt(this.secs) || 0) + d) },
                            {{-- Saved to the phone first (instant, survives a dead connection), then synced by ptQueue. --}}
                            async save() {
                                const data = { weight: this.timed ? null : this.weight, reps: this.timed ? null : this.reps, rir: this.fail ? 0 : this.rir, is_failure: this.fail, duration_seconds: this.timed ? this.secs : null };
                                const isNew = !this.logged, savedAt = Date.now();
                                this.logged = true; this.editing = false; this.queued = true; navigator.vibrate?.(25);
                                this.$dispatch('pt-set-saved', { se: this.se, n: this.n, data, isNew });
                                await ptQueue.push({ se: this.se, n: this.n, data });
                                this.queued = !!ptQueue.find(this.se, this.n);
                                if (this.queued && isNew && !this.superset && this.rest > 0) this.$dispatch('pt-rest-local', { seconds: this.rest, from: savedAt });
                            } }"
                         x-on:pt-set-saved.window="if ($event.detail.se === se && $event.detail.n === n - 1 && !logged) { fill($event.detail.data); editing = true }"
                         x-on:pt-queue.window="queued = logged && !!ptQueue.find(se, n)"
                         class="px-3 py-1">
                        {{-- Compact (logged / still to do) --}}
                        <button type="button" x-show="!editing" x-on:click="editing = true" class="flex w-full items-center gap-3 rounded-xl px-1 py-2 text-left active:bg-raise">
                            <span class="grid size-9 shrink-0 place-items-center rounded-full num text-lg"
                                  :class="logged ? (queued && !$store.net.syncing ? 'bg-amber/15 text-amber' : 'bg-brand text-brand-ink') : 'border-2 border-dashed border-line-2 text-dim'">{{ $n }}</span>
                            <span class="min-w-0 flex-1 truncate num text-2xl" :class="!logged && 'text-mute'">
                                <template x-if="timed"><span x-text="dur ? mins + ' min' : secs + ' s'"></span></template>
                                <template x-if="!timed"><span><span x-text="weight ?? '–'"></span><span class="font-sans text-xs"> kg</span><span class="mx-1.5 text-base text-mute">×</span><span x-text="reps ?? '–'"></span></span></template>
                                <span x-show="!timed && logged && rir !== null && !fail" class="ml-1 font-sans text-xs text-dim" x-text="(rir >= 4 ? '4+' : rir) + ' left'"></span>
                                <span x-show="fail" class="ml-1 font-sans text-xs font-semibold text-rose">failed</span>
                            </span>
                            <span class="grid size-10 shrink-0 place-items-center rounded-xl" :title="queued ? 'Saved on this phone – waiting to sync' : ''"
                                  :class="logged ? (queued && !$store.net.syncing ? 'bg-amber/15 text-amber' : 'bg-brand/10 text-brand') : 'bg-raise text-fg'">
                                <template x-if="logged && !queued"><x-icon name="check" class="size-5" /></template>
                                <template x-if="queued && $store.net.syncing"><x-icon name="check" class="size-5 animate-pulse opacity-60" /></template>
                                <template x-if="queued && !$store.net.syncing"><x-icon name="clock" class="size-5" /></template>
                                <template x-if="!logged"><x-icon name="edit" class="size-4" /></template>
                            </span>
                        </button>

                        {{-- Entry: one big, labelled control per value, then a single Log button that says what it saves. --}}
                        <div x-show="editing" x-cloak class="my-1 space-y-4 rounded-2xl border-2 border-brand/50 bg-sunken p-3.5">
                            <div class="flex items-baseline justify-between gap-2">
                                <p class="text-base font-semibold">Set {{ $n }} <span class="text-sm font-normal text-dim">of {{ $current->target_sets }}</span></p>
                                @if ($lastText)<p class="text-xs text-dim">Last time <span class="num ml-0.5 text-base text-fg">{{ $lastText }}</span></p>@endif
                            </div>
                            <template x-if="!timed">
                                <div class="space-y-3.5">
                                    <div>
                                        <div class="mb-1.5 flex items-baseline justify-between text-xs"><span class="font-semibold uppercase tracking-wider text-dim">{{ $weightLabel }}</span><span class="text-dim">{{ $ex->loadLabel() }} · hold ± to jump</span></div>
                                        <div class="stepper-lg">
                                            <button type="button" x-repeat="stepW(-step)" aria-label="Less weight">−</button>
                                            <input type="text" inputmode="decimal" x-model="weight" placeholder="0" x-on:focus="$event.target.select()" aria-label="{{ $weightLabel }} ({{ $ex->loadLabel() }})">
                                            <button type="button" x-repeat="stepW(step)" aria-label="More weight">+</button>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="mb-1.5 flex items-baseline justify-between text-xs"><span class="font-semibold uppercase tracking-wider text-dim">Reps</span>@if ($repTarget)<span class="text-dim">target {{ $repTarget }}</span>@endif</div>
                                        <div class="stepper-lg">
                                            <button type="button" x-repeat="stepR(-1)" aria-label="One rep fewer">−</button>
                                            <input type="number" inputmode="numeric" x-model="reps" placeholder="0" x-on:focus="$event.target.select()" aria-label="Reps">
                                            <button type="button" x-repeat="stepR(1)" aria-label="One rep more">+</button>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="mb-1.5 flex items-baseline justify-between gap-2 text-xs"><span class="font-semibold uppercase tracking-wider text-dim">Reps left in the tank</span><span class="font-semibold" :class="fail ? 'text-rose' : (rir === null ? 'text-mute' : 'text-brand')" x-text="effort"></span></div>
                                        <div class="grid grid-cols-6 gap-1.5">
                                            <template x-for="v in [0,1,2,3,4]" :key="v">
                                                <button type="button" x-on:click="rir = rir === v && !fail ? null : v; fail = false" class="relative h-12 rounded-lg border num text-xl"
                                                        :class="rir === v && !fail ? 'border-brand bg-brand text-brand-ink' : 'border-line-2 bg-card text-fg'" :aria-pressed="rir === v && !fail">
                                                    <span x-text="v === 4 ? '4+' : v"></span>
                                                    <span x-show="inTarget(v)" class="absolute inset-x-3 bottom-1.5 h-0.5 rounded-full" :class="rir === v && !fail ? 'bg-brand-ink/70' : 'bg-brand'"></span>
                                                </button>
                                            </template>
                                            <button type="button" x-on:click="fail = !fail" class="h-12 rounded-lg border text-xs font-semibold" :class="fail ? 'border-rose bg-rose text-white' : 'border-line-2 bg-card text-fg'" :aria-pressed="fail">Fail</button>
                                        </div>
                                        @if ($rirTarget)<p class="mt-1.5 text-[11px] text-dim">Underlined: your target today ({{ $current->target_rir }} left)</p>@endif
                                    </div>
                                </div>
                            </template>
                            <template x-if="timed">
                                <div>
                                    <div class="mb-1.5 flex items-baseline justify-between text-xs"><span class="font-semibold uppercase tracking-wider text-dim">{{ $dur ? 'Minutes' : 'Seconds' }}</span><span class="text-dim">hold ± to jump</span></div>
                                    <div class="stepper-lg">
                                        <button type="button" x-repeat="stepS(dur ? -300 : -5)" aria-label="Less time">−</button>
                                        <input type="number" inputmode="numeric" :value="dur ? mins : secs" x-on:input="secs = dur ? $event.target.value * 60 : $event.target.value" x-on:focus="$event.target.select()" aria-label="Duration">
                                        <button type="button" x-repeat="stepS(dur ? 300 : 5)" aria-label="More time">+</button>
                                    </div>
                                </div>
                            </template>
                            <div class="flex gap-2">
                                <button type="button" x-on:click="save()" class="btn-primary h-14 flex-1 text-base">
                                    <x-icon name="check" class="size-5" /> <span x-text="logged ? 'Update set' : 'Log set {{ $n }}'"></span><span class="num text-lg font-normal opacity-85" x-text="'· ' + summary"></span>
                                </button>
                                <button type="button" x-show="logged" x-on:click="editing = false" class="btn-ghost h-14">Cancel</button>
                            </div>
                            @if ($log)<button type="button" wire:click="unlogSet({{ $current->id }}, {{ $n }})" wire:confirm="Delete set {{ $n }}?" class="w-full text-center text-xs font-semibold text-rose">Delete this set</button>@endif
                        </div>
                    </div>
                @endfor
            </div>

            @if ($stressed)
                <div class="border-t border-line px-4 py-3" x-data="{ k: {{ (int) $current->pain }}, limit: {{ $painLimit }} }">
                    <div class="mb-1 flex justify-between text-xs"><span class="text-dim">{{ $jointNames }} pain</span><span class="num text-base" :class="k > limit ? 'text-rose' : 'text-fg'" x-text="k + '/10'"></span></div>
                    <input type="range" min="0" max="10" x-model.number="k" x-on:change="$wire.savePain({{ $current->id }}, k)" class="w-full accent-brand">
                    <p x-show="k > limit" class="mt-1 text-xs text-rose">Above {{ $painLimit }}/10 – stop and swap this exercise for the week.</p>
                </div>
            @endif

            <div class="grid grid-cols-4 gap-px border-t border-line bg-line">
                <button type="button" wire:click="addSet({{ $current->id }})" class="flex flex-col items-center gap-1 bg-card py-3 text-xs text-dim active:bg-raise"><x-icon name="plus" class="size-5" />Add set</button>
                <button type="button" wire:click="removeSet({{ $current->id }})" class="flex flex-col items-center gap-1 bg-card py-3 text-xs text-dim active:bg-raise"><x-icon name="minus" class="size-5" />Remove set</button>
                <button type="button" x-on:click="open('replace', {{ $current->id }})" class="flex flex-col items-center gap-1 bg-card py-3 text-xs text-dim active:bg-raise"><x-icon name="swap" class="size-5" />Swap</button>
                <button type="button" x-on:click="open('skip', {{ $current->id }})" class="flex flex-col items-center gap-1 bg-card py-3 text-xs text-dim active:bg-raise"><x-icon name="skip" class="size-5" />Skip</button>
            </div>
            <div class="border-t border-line p-3" x-data="{ t: @js($current->feedback ?? '') }">
                <textarea x-model="t" x-on:blur="$wire.saveFeedback({{ $current->id }}, t)" rows="1" placeholder="Note for Claude (felt easy, seat setting 4, elbow niggle…)" class="field min-h-11 resize-none py-2.5 text-sm"></textarea>
            </div>
        </section>
    @else
        <section class="card card-pad text-center">
            <x-icon name="trophy" class="mx-auto size-10 text-brand" />
            <h2 class="mt-3 text-xl font-semibold">All exercises done</h2>
            <p class="mt-1 text-sm text-dim">Add something extra, or finish and log how it went.</p>
            <button type="button" x-on:click="finishing = true" class="btn-primary btn-lg mt-5 w-full">Finish workout</button>
        </section>
    @endif

    {{-- Exercise list (reorder / do next) --}}
    <section>
        <div class="mb-2 flex items-center justify-between px-1"><p class="eyebrow">Order</p><p class="text-xs text-mute">Machine taken? Tap <b>Next</b> on another exercise.</p></div>
        <div class="space-y-2">
            @foreach ($blocks as $block)
              <x-superset :block="$block" wire:key="block-{{ $block['items']->first()->id }}">
              @foreach ($block['items'] as $se)
                @php $isCur = $current?->id === $se->id; $doneSets = $se->sets->count(); @endphp
                <div wire:key="row-{{ $se->id }}" class="card flex items-center gap-3 p-2.5 {{ $isCur ? '!border-brand/50' : '' }} {{ $se->status === 'skipped' ? 'opacity-50' : '' }}">
                    <button type="button" wire:click="setCurrent({{ $se->id }})" class="flex min-w-0 flex-1 items-center gap-3 text-left">
                        <x-demo :exercise="$se->exercise" class="size-12 shrink-0 rounded-lg" />
                        <div class="min-w-0">
                            <p class="flex items-center gap-1.5 text-sm font-medium"><x-superset-label :block="$block" :exercise="$se" /><span class="truncate">{{ $se->exercise->name }}</span></p>
                            <p class="text-xs text-mute">
                                @if ($se->status === 'done')<span class="text-brand">Done</span> · {{ $doneSets }} sets
                                @elseif ($se->status === 'skipped')Skipped{{ $se->skip_reason ? ' · '.SwapReasons::label($se->skip_reason) : '' }}
                                @else {{ $doneSets }}/{{ $se->target_sets }} sets · {{ $se->prescription() }}@endif
                            </p>
                        </div>
                    </button>
                    @if ($se->status === 'pending' && ! $isCur)
                        <button type="button" wire:click="doNext({{ $se->id }})" class="btn-ghost h-9 px-3 text-xs">Next</button>
                    @endif
                    <div class="flex flex-col">
                        <button type="button" wire:click="move({{ $se->id }}, -1)" class="grid h-6 w-8 place-items-center text-mute active:text-fg" aria-label="Move up"><x-icon name="chevron-up" class="size-4" /></button>
                        <button type="button" wire:click="move({{ $se->id }}, 1)" class="grid h-6 w-8 place-items-center text-mute active:text-fg" aria-label="Move down"><x-icon name="chevron-down" class="size-4" /></button>
                    </div>
                </div>
              @endforeach
              </x-superset>
            @endforeach
        </div>
        <div class="mt-3 grid grid-cols-2 gap-2">
            <button type="button" x-on:click="open('add', null)" class="btn-ghost"><x-icon name="plus" class="size-4" /> Add exercise</button>
            <button type="button" x-on:click="finishing = true" class="btn-ghost"><x-icon name="check" class="size-4" /> Finish</button>
        </div>
        <div class="mt-6 flex items-center justify-between px-1 text-xs text-mute">
            <label class="flex items-center gap-2">Body weight
                <input type="text" inputmode="decimal" value="{{ $session->bodyweight }}" x-on:change="$wire.updateBodyweight($event.target.value)" class="field h-9 w-24 text-sm"> kg</label>
            <button type="button" wire:click="abandon" wire:confirm="Discard this workout? Logged sets will be ignored." class="text-rose">Discard workout</button>
        </div>
    </section>

    {{-- Rest timer: closes itself at zero (with a beep), back to the set logger. --}}
    @if ($session->rest_ends_at && $session->rest_ends_at->isFuture())
        @php
            $total = max(1, (int) $session->rest_started_at?->diffInSeconds($session->rest_ends_at));
            $nextUp = null;
            if ($current) {
                $nextBlock = $blocks->first(fn ($b) => $b['items']->contains('id', $current->id));
                $lastLogged = $current->sets->sortByDesc('set_number')->first();
                $nextWeight = $lastLogged?->weight ?? $info[$current->id]['suggest']['weight'];
                $nextReps = $current->rep_max ?? $current->rep_min ?? $lastLogged?->reps;
                $nextUp = [
                    'name' => $current->exercise->name,
                    'label' => $nextBlock['superset'] ? $nextBlock['members']->search(fn ($m) => $m->id === $current->id) : null,
                    'set' => min($current->sets->count() + 1, $current->target_sets),
                    'of' => $current->target_sets,
                    'hint' => match (true) {
                        $nextReps === null || $current->exercise->isTimed() => null,
                        ! $nextWeight => $nextReps.' reps',
                        default => Format::kg($nextWeight).' kg × '.$nextReps,
                    },
                ];
            }
        @endphp
        <x-rest-timer wire:key="rest-{{ $session->rest_ends_at->timestamp }}" :end="$session->rest_ends_at" :total="$total"
                      :rest-key="$session->rest_started_at?->timestamp ?? $session->rest_ends_at->timestamp" :next="$nextUp" />
    @else
        {{-- Offline: the server can't start the rest timer, so the phone runs one until the set syncs. --}}
        <x-rest-timer wire:key="rest-local" local
                      x-on:pt-rest-local.window="startLocal($event.detail.seconds, $event.detail.from)" x-on:pt-synced.window="end = null" />
    @endif

    {{-- Sheets: replace / skip / add --}}
    <template x-teleport="body">
        <div x-show="sheet" x-cloak class="fixed inset-0 z-[60] flex items-end justify-center sm:items-center">
            <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" x-on:click="close()"></div>
            <div class="safe-bottom relative max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-t-3xl border border-line bg-card p-5 sm:rounded-3xl">
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="text-lg font-semibold" x-text="{ replace: 'Swap exercise', skip: 'Skip exercise', add: 'Add exercise' }[sheet]"></h3>
                    <button type="button" class="btn-quiet size-10 p-0" x-on:click="close()"><x-icon name="x" /></button>
                </div>

                <template x-if="sheet === 'replace' || sheet === 'skip'">
                    <div class="mb-4">
                        <p class="label">Why?</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($reasons as $k => $label)
                                <button type="button" x-on:click="reason = '{{ $k }}'" class="rounded-xl border px-3 h-9 text-sm" :class="reason === '{{ $k }}' ? 'border-brand bg-brand/10 text-brand' : 'border-line bg-sunken text-dim'">{{ $label }}</button>
                            @endforeach
                        </div>
                        <textarea x-model="notes" rows="2" placeholder="Details for Claude (optional): which machine, what hurt, how busy…" class="field mt-3 text-sm"></textarea>
                    </div>
                </template>

                <template x-if="sheet === 'skip'">
                    <button type="button" class="btn-primary btn-lg w-full" :disabled="!reason" x-on:click="$wire.skip(sheetSe, reason, notes); close()">Skip it</button>
                </template>

                <div x-show="sheet === 'replace' || sheet === 'add'">
                    @foreach ($session->exercises as $se)
                        <div x-show="sheet === 'replace' && sheetSe === {{ $se->id }}">
                            @php $alts = $se->exercise->alternativeModels(); @endphp
                            @if ($alts->isNotEmpty())
                                <p class="label">Suggested swaps for {{ $se->exercise->name }}</p>
                                <div class="mb-4 space-y-2">
                                    @foreach ($alts as $alt)
                                        @php $miss = $gym ? $gym->missingFor($alt) : []; @endphp
                                        <button type="button" :disabled="!reason" x-on:click="$wire.replace({{ $se->id }}, {{ $alt->id }}, reason, notes); close()" class="flex w-full items-center gap-3 rounded-xl border border-line bg-sunken p-2.5 text-left disabled:opacity-40">
                                            <x-demo :exercise="$alt" class="size-12 shrink-0 rounded-lg" />
                                            <div class="min-w-0 flex-1"><p class="truncate text-sm font-medium">{{ $alt->name }}</p>
                                                <p class="text-xs {{ $miss ? 'text-amber' : 'text-mute' }}">{{ $miss ? 'Not listed here: '.implode(', ', $miss) : $alt->muscleLabel() }}</p></div>
                                            <x-icon name="chevron-right" class="size-4 text-mute" />
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                    <p class="label" x-text="sheet === 'add' ? 'Search the library' : 'Or search for anything'"></p>
                    <input type="search" wire:model.live.debounce.250ms="search" placeholder="e.g. dumbbell press, lats, calves" class="field">
                    <p x-show="sheet === 'replace' && !reason" class="mt-2 text-xs text-amber">Pick a reason first – it helps Claude plan around it.</p>
                    <div class="mt-3 space-y-2">
                        @foreach ($searchResults as $r)
                            <button type="button" wire:key="sr-{{ $r->id }}" :disabled="sheet === 'replace' && !reason"
                                    x-on:click="sheet === 'add' ? $wire.addExercise({{ $r->id }}) : $wire.replace(sheetSe, {{ $r->id }}, reason, notes); close()"
                                    class="flex w-full items-center gap-3 rounded-xl border border-line bg-sunken p-2.5 text-left disabled:opacity-40">
                                <x-demo :exercise="$r" class="size-12 shrink-0 rounded-lg" />
                                <div class="min-w-0 flex-1"><p class="truncate text-sm font-medium">{{ $r->name }}</p><p class="text-xs text-mute">{{ $r->muscleLabel() }}</p></div>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </template>

    {{-- Finish sheet --}}
    <template x-teleport="body">
        <div x-show="finishing" x-cloak class="fixed inset-0 z-[60] flex items-end justify-center sm:items-center" x-data="{ rating: null, energy: null, pain: {{ $painLabel ? 0 : 'null' }}, limit: {{ $athlete->painLimit() }}, n: '' }">
            <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" x-on:click="finishing = false"></div>
            <div class="safe-bottom relative w-full max-w-xl rounded-t-3xl border border-line bg-card p-5 sm:rounded-3xl">
                <h3 class="text-lg font-semibold">Finish workout</h3>
                <p class="mt-1 text-sm text-dim">This goes to Claude with your sets.</p>
                <p class="label mt-4">How hard was it overall?</p>
                <div class="grid grid-cols-5 gap-2">
                    <template x-for="(l, v) in ['Easy', 'Moderate', 'Hard', 'Very hard', 'Max']" :key="v">
                        <button type="button" x-on:click="rating = v + 1" class="h-12 rounded-xl border text-xs" :class="rating === v + 1 ? 'border-brand bg-brand/10 text-brand' : 'border-line bg-sunken text-dim'" x-text="l"></button>
                    </template>
                </div>
                <p class="label mt-4">Energy</p>
                <div class="grid grid-cols-5 gap-2">
                    <template x-for="v in [1,2,3,4,5]" :key="v">
                        <button type="button" x-on:click="energy = v" class="h-11 rounded-xl border num text-lg" :class="energy === v ? 'border-brand bg-brand/10 text-brand' : 'border-line bg-sunken text-dim'" x-text="v"></button>
                    </template>
                </div>
                @if ($painLabel)
                    <div class="mt-4"><div class="flex justify-between"><span class="label">{{ $painLabel }} (worst today)</span><span class="num text-base" :class="pain > limit ? 'text-rose' : ''" x-text="pain + '/10'"></span></div>
                        <input type="range" min="0" max="10" x-model.number="pain" class="w-full accent-brand"></div>
                @endif
                <textarea x-model="n" rows="3" placeholder="Anything Claude should know? Sleep, pumps, busy gym, PR feelings…" class="field mt-4 text-sm"></textarea>
                <button type="button" class="btn-primary btn-lg mt-4 w-full" x-on:click="ptQueue.flush().then((ok) => ok ? $wire.finish(rating, energy, pain, n) : $dispatch('toast', { message: 'Some sets are still on this phone – connect to the internet to save the workout.', kind: 'error' }))">Save workout</button>
            </div>
        </div>
    </template>
</div>
