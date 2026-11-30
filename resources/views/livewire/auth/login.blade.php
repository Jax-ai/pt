<div class="flex min-h-[85vh] items-center justify-center">
    <div class="w-full max-w-sm">
        <div class="mb-8 flex flex-col items-center text-center">
            <span class="mb-4 grid size-14 place-items-center rounded-2xl bg-lime text-lime-ink"><x-icon name="bolt" class="size-7" /></span>
            <h1 class="font-display text-3xl font-bold tracking-wide">PT COACH</h1>
            <p class="mt-1 text-sm text-dim">100-day lean bulk · your personal trainer</p>
        </div>
        <form wire:submit="login" class="card card-pad space-y-4">
            <div>
                <label class="label" for="email">Email</label>
                <input id="email" type="email" wire:model="email" autocomplete="username" class="field" autofocus>
                @error('email') <p class="mt-1.5 text-xs text-rose">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="password">Password</label>
                <input id="password" type="password" wire:model="password" autocomplete="current-password" class="field">
            </div>
            <button class="btn-primary btn-lg w-full" type="submit"><span wire:loading.remove>Sign in</span><span wire:loading>Signing in…</span></button>
        </form>
        <p class="mt-4 text-center text-xs text-mute">You stay signed in on this device for 30 days.</p>
    </div>
</div>
