<div class="space-y-5">
    <header class="pt-2"><p class="eyebrow">Connections & account</p><h1 class="mt-1 font-display text-4xl tracking-tight sm:text-5xl">Settings</h1></header>

    <x-install-app />

    <section class="card card-pad space-y-3">
        <div><p class="font-semibold">Appearance</p><p class="text-sm text-dim">Auto follows your phone's light/dark setting.</p></div>
        <x-theme-switch />
    </section>

    <section class="card card-pad space-y-4" x-data="{ show: false, copied: null, copy(t, k) { navigator.clipboard.writeText(t); this.copied = k; setTimeout(() => this.copied = null, 1500) } }">
        <div class="flex items-center gap-2"><x-icon name="sparkles" class="size-5 text-violet" /><p class="font-semibold">Claude (MCP server)</p>
            <span class="{{ $token ? 'chip-brand' : 'chip-rose' }} ml-auto">{{ $token ? 'Enabled' : 'No MCP_TOKEN set' }}</span></div>
        <p class="text-sm text-dim">Claude reads your logs, photos and scans, and writes workouts, weights, nutrition targets and coach notes straight into this app.</p>
        @if ($token)
            <div>
                <p class="label">claude.ai / Claude app → Settings → Connectors → Add custom connector</p>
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
        <div class="rounded-xl bg-base p-3.5 text-sm text-dim">
            <p class="font-semibold text-fg">Things to ask Claude</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                <li>“Run the gym equipment questionnaire for my gyms.”</li>
                <li>“No gym today – I have dumbbells to 20 kg and a bench. Build today's workout.”</li>
                <li>“Do my Monday weekly check-in and adjust calories.”</li>
                <li>“Analyse my latest progress photos against Day 1.”</li>
                <li>“Read my new body scan screenshots and compare with November.”</li>
                <li>“My knee was 5/10 on hack squats – adjust the next two weeks.”</li>
            </ul>
        </div>
    </section>

    <section class="card card-pad space-y-2">
        <div class="flex items-center justify-between"><p class="font-semibold">In-app AI analysis</p><span class="{{ $aiEnabled ? 'chip-brand' : 'chip' }}">{{ $aiEnabled ? 'On · '.$model : 'Off' }}</span></div>
        <p class="text-sm text-dim">{{ $aiEnabled ? 'Photo analysis and scan screenshot reading run inside the app with the Claude API.' : 'Add ANTHROPIC_API_KEY to the server .env to analyse photos and read scan screenshots with one tap. Without it, ask Claude to do it over MCP.' }}</p>
    </section>

    <section class="card card-pad space-y-3">
        <p class="font-semibold">Program</p>
        <p class="text-sm text-dim">Rebuild upcoming days from the 7-day template and the phase rules (uses your latest strength test). Days Claude changed, and days you've trained, are kept.</p>
        <button wire:click="regenerate" wire:confirm="Rebuild all upcoming days from the template?" class="btn-ghost">Rebuild upcoming days</button>
    </section>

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
