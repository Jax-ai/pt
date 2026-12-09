@php use App\Support\Format; @endphp
<div class="space-y-5">
    <header class="flex items-end justify-between pt-2">
        <div><p class="eyebrow">Technogym body scans</p><h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Body scans</h1></div>
        @unless ($adding)<button wire:click="add" class="btn-primary"><x-icon name="plus" class="size-4" /> Add scan</button>@endunless
    </header>

    @if ($adding)
        <section class="card card-pad space-y-5">
            <div class="flex items-center justify-between"><p class="eyebrow">{{ $editingId ? 'Edit scan' : 'New scan' }}</p><button wire:click="$set('adding', false)" class="btn-quiet h-9">Cancel</button></div>

            <div>
                <p class="label">Screenshots from the Mywellness app</p>
                <div x-data="imageUploader('uploads', { max: 2400, quality: 0.9, multiple: true, noun: 'screenshot' })">
                    <label class="btn-ghost w-full cursor-pointer" :class="busy && 'opacity-60 pointer-events-none'">
                        <x-icon name="camera" class="size-4" /> <span x-text="busy ? 'Uploading ' + progress + '%' : 'Upload screenshots'"></span>
                        <input type="file" accept="image/*" multiple class="hidden" x-on:change="pick">
                    </label>
                </div>
                @if ($shots)
                    <div class="mt-3 flex gap-2 overflow-x-auto no-scrollbar">
                        @foreach ($shots as $i => $p)<span class="chip shrink-0">Screenshot {{ $i + 1 }}</span>@endforeach
                    </div>
                    @if ($aiEnabled)
                        <button wire:click="extract" wire:loading.attr="disabled" class="btn-primary mt-3 w-full"><x-icon name="sparkles" class="size-4" /><span wire:loading.remove wire:target="extract">Read values with AI</span><span wire:loading wire:target="extract">Reading screenshots…</span></button>
                    @else
                        <p class="mt-2 text-xs text-mute">Save the screenshots now and ask Claude “read my latest body scan screenshots” – or type the values below.</p>
                    @endif
                @endif
                <p class="mt-2 text-xs text-mute">Technogym's Mywellness API is only open to gym operators, so screenshots (or typing) is the way in.</p>
            </div>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <div class="col-span-2 sm:col-span-1"><label class="label">Date</label><input type="date" wire:model="form.date" class="field"></div>
                @foreach ($fields as $k => [$label, $unit])
                    <div><label class="label">{{ $label }} {{ $unit ? '('.$unit.')' : '' }}</label><input type="number" step="any" inputmode="decimal" wire:model="form.{{ $k }}" class="field num text-lg"></div>
                @endforeach
            </div>
            <textarea wire:model="form.notes" rows="2" placeholder="Conditions: time, fasted, after toilet, creatine…" class="field text-sm"></textarea>
            <button wire:click="save" class="btn-primary btn-lg w-full">Save scan</button>
        </section>
    @endif

    @if ($latest)
        {{-- Latest headline --}}
        <section class="card card-pad">
            <div class="mb-4 flex items-center justify-between"><div><p class="eyebrow">Latest · {{ $latest->date->format('j M Y') }}</p>@if ($latest->score)<p class="num text-5xl">{{ $latest->score }}<span class="text-xl text-mute">/100</span></p>@endif</div>
                <button wire:click="edit({{ $latest->id }})" class="btn-quiet h-9 text-xs"><x-icon name="edit" class="size-4" /> Edit</button></div>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach (['weight' => 'Weight', 'body_fat_pct' => 'Body fat', 'smm' => 'Muscle (SMM)', 'ffm' => 'Fat-free', 'fat_mass' => 'Fat mass', 'phase_angle' => 'Phase angle', 'bmr' => 'BMR', 'tbw' => 'Body water'] as $k => $l)
                    <div class="rounded-xl bg-sunken p-3"><p class="text-[11px] uppercase tracking-wider text-mute">{{ $l }}</p>
                        <p class="num text-2xl">{{ $latest->{$k} !== null ? Format::kg($latest->{$k}) : '–' }}<span class="ml-0.5 text-sm text-mute">{{ $fields[$k][1] }}</span></p>
                        @if (($analysis['previous'] ?? null) && in_array($k, ['weight', 'smm', 'ffm', 'fat_mass', 'body_fat_pct']))
                            @php $dk = ['weight' => 'weight', 'smm' => 'smm', 'ffm' => 'ffm', 'fat_mass' => 'fat', 'body_fat_pct' => 'bf_pct'][$k]; $dv = $analysis['previous'][$dk]; @endphp
                            <p class="text-xs {{ ($k === 'fat_mass' || $k === 'body_fat_pct') ? ($dv > 0 ? 'text-amber' : 'text-mint') : ($dv >= 0 ? 'text-mint' : 'text-rose') }}">{{ Format::signed($dv) }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Analysis --}}
        <section class="card card-pad space-y-4">
            <div class="flex items-center gap-2"><x-icon name="sparkles" class="size-4 text-violet" /><p class="eyebrow">Analysis</p></div>
            @foreach ($analysis['flags'] as $f)<div class="flex gap-2 rounded-xl border border-amber/30 bg-amber/10 p-3 text-sm text-amber"><x-icon name="alert" class="mt-0.5 size-4 shrink-0" />{{ $f }}</div>@endforeach
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($analysis['insights'] as $in)
                    <div class="rounded-xl bg-sunken p-3.5">
                        <div class="flex items-center justify-between"><span class="text-sm font-medium">{{ $in['label'] }}</span><span class="num text-xl {{ $in['status'] === 'good' ? 'text-mint' : ($in['status'] === 'warn' ? 'text-amber' : 'text-fg') }}">{{ $in['value'] }}</span></div>
                        <p class="mt-1 text-xs leading-relaxed text-dim">{{ $in['text'] }}</p>
                    </div>
                @endforeach
            </div>
            <div>
                <p class="label">{{ $athlete->hasProgram() ? 'Day-'.$athlete->program_days.' targets' : 'Targets' }}</p>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach ($analysis['targets'] as $t)
                        <div class="rounded-xl border p-3 {{ $t['status'] === 'hit' ? 'border-mint/30 bg-mint/5' : 'border-line bg-sunken' }}">
                            <p class="text-[11px] uppercase tracking-wider text-mute">{{ $t['label'] }}</p>
                            <p class="num text-xl">{{ Format::kg($t['value']) }}</p><p class="text-xs text-mute">target {{ $t['min'] !== null && $t['max'] !== null ? Format::kg($t['min']).'–'.Format::kg($t['max']) : ($t['min'] !== null ? '≥ '.Format::kg($t['min']) : '≤ '.Format::kg($t['max'])) }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
            @if ($latest->analysis)<div class="rounded-xl border border-violet/25 bg-violet/5 p-4 text-sm leading-relaxed text-dim">{!! nl2br(e($latest->analysis)) !!}</div>@endif
        </section>

        @if ($scans->count() > 1)
            <section class="card card-pad">
                <p class="eyebrow mb-3">Trend</p>
                <div class="h-56" wire:ignore x-data x-init="const d = @js($chart); ptChart($refs.c, () => ({ type: 'line', data: { labels: d.labels, datasets: [
                    { label: 'Weight', data: d.weight, borderColor: ptc('sky'), tension: .3 }, { label: 'Fat-free mass', data: d.ffm, borderColor: ptc('brand'), tension: .3 },
                    { label: 'Skeletal muscle', data: d.smm, borderColor: ptc('mint'), tension: .3 }, { label: 'Fat mass', data: d.fat, borderColor: ptc('amber'), tension: .3, yAxisID: 'y2' } ] },
                    options: { plugins: { legend: { display: true, position: 'bottom', labels: { boxWidth: 10 } } }, scales: { y: { ticks: { callback: v => v + ' kg' } }, y2: { position: 'right', grid: { display: false } } } } }))"><canvas x-ref="c"></canvas></div>
            </section>
        @endif

        {{-- All scans --}}
        <section class="card card-pad">
            <p class="eyebrow mb-3">All scans</p>
            <div class="overflow-x-auto">
                <table class="w-full whitespace-nowrap text-sm">
                    <thead><tr class="text-left text-[11px] uppercase tracking-wider text-mute"><th class="py-2 pr-4 font-medium">Metric</th>@foreach ($scans as $s)<th class="pr-4 font-medium">{{ $s->date->format('j M y') }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($fields as $k => [$label, $unit])
                            @continue($scans->every(fn ($s) => $s->{$k} === null))
                            <tr class="border-t border-line"><td class="py-2 pr-4 text-dim">{{ $label }} <span class="text-mute">{{ $unit }}</span></td>@foreach ($scans as $s)<td class="pr-4 num text-base">{{ $s->{$k} !== null ? Format::kg($s->{$k}) : '–' }}</td>@endforeach</tr>
                        @endforeach
                        <tr class="border-t border-line"><td class="py-2 pr-4 text-dim">ECW / TBW</td>@foreach ($scans as $s)<td class="pr-4 num text-base">{{ $s->ecwTbw() ?? '–' }}</td>@endforeach</tr>
                        <tr class="border-t border-line"><td class="py-2 pr-4 text-dim">FFMI</td>@foreach ($scans as $s)<td class="pr-4 num text-base">{{ $s->ffmi() ?? '–' }}</td>@endforeach</tr>
                        <tr class="border-t border-line"><td></td>@foreach ($scans as $s)<td class="pr-4 pt-2"><button wire:click="edit({{ $s->id }})" class="text-xs text-brand">Edit</button> <button wire:click="delete({{ $s->id }})" wire:confirm="Delete this scan?" class="ml-2 text-xs text-rose">Delete</button>
                            @foreach ($s->screenshotUrls() as $u)<a href="{{ $u }}" target="_blank" class="ml-2 text-xs text-dim underline">img{{ $loop->iteration }}</a>@endforeach</td>@endforeach</tr>
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <p class="text-center text-xs text-mute">
        {{ $rescans ? 'Scan on '.collect($rescans)->map(fn ($r) => 'Day '.$r['day'].' ('.$r['date']->format('j M').')')->implode(' and ').' under' : 'Scan' }} the same conditions{{ $firstScan ? ' as '.$firstScan->date->format('j M') : '' }}: morning, after the toilet, before eating, drinking or training.
        Creatine{{ $athlete->isFemale() ? ' and the days around a period' : '' }} can raise body-water readings – that's expected, not fat.
    </p>
</div>
