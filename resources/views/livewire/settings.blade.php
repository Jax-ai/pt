<div class="space-y-5">
    <header class="pt-2"><p class="eyebrow">Connections & account</p><h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Settings</h1></header>

    <x-install-app />

    <section class="card card-pad space-y-3">
        <div><p class="font-semibold">Appearance</p><p class="text-sm text-dim">Auto follows your phone's light/dark setting.</p></div>
        <x-theme-switch />
    </section>

    <section id="profile" class="card card-pad space-y-4">
        <div><p class="font-semibold">Profile & goal</p><p class="text-sm text-dim">Claude builds your program from this. Sex sets body-composition norms and the muscle map's physique levels.</p></div>
        <form wire:submit="saveProfile" class="space-y-4">
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="p-name">Name</label><input id="p-name" wire:model="profile.name" class="field" autocomplete="name"></div>
                <div><label class="label" for="p-sex">Sex</label>
                    <select id="p-sex" wire:model="profile.sex" class="field"><option value="">–</option>@foreach ($sexes as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                <div><label class="label" for="p-birth">Birth date</label><input id="p-birth" type="date" wire:model="profile.birth_date" class="field"></div>
                <div><label class="label" for="p-height">Height (cm)</label><input id="p-height" type="number" step="0.5" inputmode="decimal" wire:model="profile.height_cm" class="field num text-lg"></div>
            </div>
            <div>
                <p class="label">Goal</p>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($goals as $goal)
                        <label wire:key="goal-{{ $goal->value }}" class="flex cursor-pointer gap-3 rounded-xl border p-3 has-[:checked]:border-brand has-[:checked]:bg-brand/10 border-line bg-sunken">
                            <input type="radio" wire:model="profile.goal" value="{{ $goal->value }}" class="mt-1 size-4 accent-brand">
                            <span><span class="block text-sm font-medium">{{ $goal->label() }}</span><span class="block text-xs text-dim">{{ $goal->description() }}</span></span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="p-start">Start weight (kg)</label><input id="p-start" type="number" step="0.05" inputmode="decimal" wire:model="profile.start_weight" class="field num text-lg"></div>
                <div><label class="label" for="p-rate">Weekly change (kg/week)</label><input id="p-rate" type="number" step="0.05" inputmode="decimal" wire:model="profile.weekly_rate" placeholder="Goal default" class="field num text-lg">
                    <p class="mt-1 text-xs text-mute">Negative to lose, e.g. −0.4. Leave empty for your goal's default.</p></div>
                <div><label class="label" for="p-tmin">Target weight from (kg)</label><input id="p-tmin" type="number" step="0.5" inputmode="decimal" wire:model="profile.target_weight_min" class="field num text-lg"></div>
                <div><label class="label" for="p-tmax">to (kg)</label><input id="p-tmax" type="number" step="0.5" inputmode="decimal" wire:model="profile.target_weight_max" class="field num text-lg"></div>
            </div>
            @foreach (['name', 'sex', 'birth_date', 'height_cm', 'goal', 'weekly_rate', 'start_weight', 'target_weight_min', 'target_weight_max'] as $field)
                @error('profile.'.$field)<p class="text-xs text-rose">{{ $message }}</p>@enderror
            @endforeach
            <button class="btn-primary w-full sm:w-auto">Save profile</button>
        </form>
    </section>

    <section id="limitations" class="card card-pad space-y-4">
        <div><p class="font-semibold">Injuries & limitations</p>
            <p class="text-sm text-dim">Add a joint that needs care (after surgery or an injury). Exercises that load it get a pain check while you train, and Claude plans around it: lighter loads, swaps, or avoiding a lift.</p></div>
        @foreach ($limitations as $i => $l)
            <div wire:key="limitation-{{ $i }}" class="space-y-3 rounded-xl border border-line bg-sunken p-3.5">
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <div><label class="label" for="l-joint-{{ $i }}">Joint</label>
                        <select id="l-joint-{{ $i }}" wire:model="limitations.{{ $i }}.joint" class="field">@foreach ($joints as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                    <div><label class="label" for="l-side-{{ $i }}">Side</label>
                        <select id="l-side-{{ $i }}" wire:model="limitations.{{ $i }}.side" class="field">@foreach ($sides as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                    <div class="col-span-2 sm:col-span-1"><label class="label" for="l-pain-{{ $i }}">Max pain while training (0–10)</label>
                        <input id="l-pain-{{ $i }}" type="number" min="0" max="10" inputmode="numeric" wire:model="limitations.{{ $i }}.pain_limit" class="field num text-lg"></div>
                </div>
                <div><label class="label" for="l-notes-{{ $i }}">Notes for Claude</label>
                    <textarea id="l-notes-{{ $i }}" wire:model="limitations.{{ $i }}.notes" rows="3" placeholder="e.g. Wrist surgery in 2025. No heavy pressing or heavy grip; push-ups only on handles. Light dumbbells are fine." class="field text-sm"></textarea></div>
                @if (! empty($l['caps']) || ! empty($l['avoid']))
                    <div class="flex flex-wrap gap-1.5 text-xs">
                        @foreach ($l['avoid'] ?? [] as $slug)<span class="chip-rose">Avoid {{ str_replace('-', ' ', $slug) }}</span>@endforeach
                        @foreach ($l['caps'] ?? [] as $slug => $kg)<span class="chip-amber">{{ str_replace('-', ' ', $slug) }} ≤ {{ \App\Support\Format::kg((float) $kg) }} kg</span>@endforeach
                    </div>
                    <p class="text-xs text-mute">Avoids and load caps are set by Claude.</p>
                @endif
                <button type="button" wire:click="removeLimitation({{ $i }})" class="btn-quiet -ml-3 text-rose"><x-icon name="x" class="size-4" /> Remove</button>
            </div>
        @endforeach
        @foreach ($errors->getMessages() as $key => $messages)
            @if (str_starts_with($key, 'limitations'))<p class="text-xs text-rose">{{ $messages[0] }}</p>@endif
        @endforeach
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="addLimitation" class="btn-ghost"><x-icon name="plus" class="size-4" /> Add a joint</button>
            <button type="button" wire:click="saveLimitations" class="btn-primary">Save limitations</button>
        </div>
    </section>

    <section id="strava" class="card card-pad space-y-4">
        <div class="flex items-center gap-2">
            <x-icon name="share" class="size-5 text-[#FC5200]" /><p class="font-semibold">Strava</p>
            @if ($strava)
                <span class="{{ $strava->canPost() ? 'chip-brand' : 'chip-amber' }} ml-auto">{{ $strava->canPost() ? 'Connected' : 'Upload not allowed' }}</span>
            @else
                <span class="chip ml-auto">{{ $stravaConfigured ? 'Not connected' : 'Not set up' }}</span>
            @endif
        </div>

        @if ($stravaNotice)
            <p @class(['rounded-xl border p-3 text-sm', 'border-mint/30 bg-mint/10 text-mint' => $stravaNotice['level'] === 'success',
                'border-amber/30 bg-amber/10 text-amber' => $stravaNotice['level'] === 'warning', 'border-rose/30 bg-rose/10 text-rose' => $stravaNotice['level'] === 'error'])>{{ $stravaNotice['message'] }}</p>
        @endif

        @if ($strava)
            <div class="flex items-center gap-3">
                @if ($strava->profile_url)
                    <img src="{{ $strava->profile_url }}" alt="" class="size-11 rounded-full object-cover">
                @else
                    <span class="grid size-11 place-items-center rounded-full bg-[#FC5200]/15 font-semibold text-[#FC5200]">{{ mb_substr($strava->displayName(), 0, 1) }}</span>
                @endif
                <div class="min-w-0">
                    <p class="truncate font-medium">{{ $strava->displayName() }}</p>
                    <a href="{{ $strava->profileLink() }}" target="_blank" rel="noopener" class="text-xs font-semibold text-[#FC5200] hover:underline">View on Strava</a>
                </div>
            </div>
            @unless ($strava->canPost())
                <div class="rounded-xl border border-amber/30 bg-amber/10 p-3 text-sm text-amber">
                    Strava didn't grant upload access, so workouts can't be posted.
                    <a href="{{ route('strava.connect') }}" class="font-semibold underline">Reconnect</a> and keep “Upload your activities” ticked.
                </div>
            @endunless
            <label class="flex cursor-pointer items-start gap-3">
                <input type="checkbox" wire:model.live="stravaAutoPost" class="mt-0.5 size-5 accent-brand">
                <span><span class="block text-sm font-medium">Post automatically when I finish a workout</span>
                    <span class="block text-xs text-dim">Otherwise, post from the summary screen after training.</span></span>
            </label>
            <div>
                <label for="strava-visibility" class="label">Who sees workouts posted from here</label>
                <select id="strava-visibility" wire:model.live="stravaVisibility" class="field">
                    @foreach (\App\Models\StravaAccount::VISIBILITIES as $value => $label)
                        <option value="{{ $value }}" wire:key="vis-{{ $value ?: 'default' }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button type="button" wire:click="disconnectStrava" wire:confirm="Disconnect Strava? Workouts already on Strava stay there." class="btn-ghost">Disconnect Strava</button>
        @elseif ($stravaConfigured)
            <p class="text-sm text-dim">Post finished workouts to Strava as Weight Training: every exercise and set, Strava's muscle map, estimated calories and time.</p>
            <a href="{{ route('strava.connect') }}" class="btn h-12 w-full bg-[#FC5200] text-white hover:bg-[#E34A00] sm:w-auto">Connect with Strava</a>
        @else
            <div class="space-y-2 text-sm text-dim">
                <p>Post finished workouts to Strava with exercises, sets, muscle map, calories and time. One-time setup on the server:</p>
                <ol class="list-decimal space-y-1 pl-5">
                    <li>Create an API app at <a href="https://www.strava.com/settings/api" target="_blank" rel="noopener" class="font-medium text-fg underline">strava.com/settings/api</a> with Authorization Callback Domain <code class="rounded bg-raise px-1 font-mono text-xs">{{ $stravaCallbackDomain }}</code>.</li>
                    <li>Add <code class="rounded bg-raise px-1 font-mono text-xs">STRAVA_CLIENT_ID</code> and <code class="rounded bg-raise px-1 font-mono text-xs">STRAVA_CLIENT_SECRET</code> to the server .env.</li>
                    <li>Reload this page to link your Strava account.</li>
                </ol>
            </div>
        @endif
    </section>

    <section id="claude" class="card card-pad space-y-4" x-data="{ show: false, copied: null, copy(t, k) { navigator.clipboard.writeText(t); this.copied = k; setTimeout(() => this.copied = null, 1500) } }">
        <div class="flex items-center gap-2"><x-icon name="sparkles" class="size-5 text-violet" /><p class="font-semibold">Claude (MCP server)</p></div>
        <p class="text-sm text-dim">Claude reads your logs, photos and scans, and writes your program, workouts, weights, nutrition targets and coach notes straight into this app. It only ever sees your own data.</p>
        <div>
            <p class="label">claude.ai / Claude app → Settings → Connectors → Add custom connector</p>
            <div class="flex gap-2"><input readonly value="{{ $mcpUrl }}" class="field font-mono text-xs">
                <button type="button" x-on:click="copy(@js($mcpUrl), 'o')" class="btn-ghost shrink-0"><span x-text="copied === 'o' ? 'Copied' : 'Copy'"></span></button></div>
            <p class="mt-1.5 text-xs text-mute">Name it “PT Coach”, paste this URL and connect. You'll sign in here with your own email and password, so Claude works on your account.</p>
        </div>
        @if ($token)
            <div>
                <p class="label">Legacy secret URL (no sign-in, this account only)</p>
                <div class="flex gap-2"><input readonly :type="show ? 'text' : 'password'" value="{{ $secretUrl }}" class="field font-mono text-xs">
                    <button type="button" x-on:click="show = !show" class="btn-ghost shrink-0" x-text="show ? 'Hide' : 'Show'"></button>
                    <button type="button" x-on:click="copy(@js($secretUrl), 'a')" class="btn-ghost shrink-0"><span x-text="copied === 'a' ? 'Copied' : 'Copy'"></span></button></div>
                <p class="mt-1.5 text-xs text-mute">This URL contains your secret token – treat it like a password.</p>
            </div>
            <div>
                <p class="label">Claude Code (terminal)</p>
                @php $cmd = 'claude mcp add --transport http pt-coach '.$mcpUrl.' --header "Authorization: Bearer '.$token.'"'; @endphp
                <div class="flex gap-2"><input readonly :type="show ? 'text' : 'password'" value="{{ $cmd }}" class="field font-mono text-xs">
                    <button type="button" x-on:click="copy(@js($cmd), 'b')" class="btn-ghost shrink-0"><span x-text="copied === 'b' ? 'Copied' : 'Copy'"></span></button></div>
            </div>
        @endif
        <div class="rounded-xl bg-sunken p-3.5 text-sm text-dim">
            <p class="font-semibold text-fg">Things to ask Claude</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                @unless ($athlete->hasProgram())<li>“Read my body scan and photos, then build my program.”</li>@endunless
                <li>“Run the gym equipment questionnaire for my gyms.”</li>
                <li>“No gym today – I have dumbbells to 20 kg and a bench. Build today's workout.”</li>
                <li>“Do my weekly check-in and adjust calories.”</li>
                <li>“Analyse my latest progress photos against my first ones.”</li>
                <li>“Read my new body scan screenshots and compare with my last scan.”</li>
                @if ($athlete->painShortLabel())<li>“My {{ strtolower($athlete->painShortLabel()) }} was 5/10 today – adjust the next two weeks.”</li>@endif
            </ul>
        </div>
    </section>

    <section class="card card-pad space-y-2">
        <div class="flex items-center justify-between"><p class="font-semibold">In-app AI analysis</p><span class="{{ $aiEnabled ? 'chip-brand' : 'chip' }}">{{ $aiEnabled ? 'On · '.$model : 'Off' }}</span></div>
        <p class="text-sm text-dim">{{ $aiEnabled ? 'Photo analysis and scan screenshot reading run inside the app with the Claude API.' : 'Add ANTHROPIC_API_KEY to the server .env to analyse photos and read scan screenshots with one tap. Without it, ask Claude to do it over MCP.' }}</p>
    </section>

    @if ($athlete->hasProgram())
        <section class="card card-pad space-y-3">
            <p class="font-semibold">Program</p>
            <p class="text-sm text-dim">Rebuild upcoming days from the weekly template and the phase rules (uses your latest strength test). Days Claude changed, and days you've trained, are kept.</p>
            <button wire:click="regenerate" wire:confirm="Rebuild all upcoming days from the template?" class="btn-ghost">Rebuild upcoming days</button>
        </section>
    @endif

    <section class="card card-pad">
        <p class="mb-3 font-semibold">Change password</p>
        <form wire:submit="changePassword" class="grid gap-3 sm:grid-cols-3">
            <input type="password" wire:model="current" placeholder="Current password" autocomplete="current-password" class="field">
            <input type="password" wire:model="password" placeholder="New password (10+ characters)" autocomplete="new-password" class="field">
            <button class="btn-ghost h-12">Update</button>
        </form>
        @error('current')<p class="mt-2 text-xs text-rose">{{ $message }}</p>@enderror @error('password')<p class="mt-2 text-xs text-rose">{{ $message }}</p>@enderror
    </section>

    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn-danger w-full"><x-icon name="logout" class="size-4" /> Sign out</button></form>
</div>
