<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <script>
        (function () { try { var m = localStorage.getItem('pt.theme') || 'system'; var d = m === 'dark' || (m === 'system' && matchMedia('(prefers-color-scheme: dark)').matches); document.documentElement.dataset.theme = d ? 'dark' : 'light'; } catch (e) { document.documentElement.dataset.theme = 'dark'; } })();
    </script>
    <title>Connect {{ $client->name }} · PT Coach</title>
    <link rel="icon" href="/app-icons/icon.svg" type="image/svg+xml">
    @fonts
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-full">
<main class="mx-auto max-w-5xl px-4 py-6">
    <div class="flex min-h-[85vh] items-center justify-center">
        <div class="w-full max-w-sm">
            <div class="mb-8 flex flex-col items-center text-center">
                <span class="mb-4 grid size-14 place-items-center rounded-2xl bg-brand text-brand-ink"><x-icon name="bolt" class="size-7" /></span>
                <h1 class="font-display text-3xl tracking-tight">Connect {{ $client->name }}</h1>
                <p class="mt-1 text-sm text-dim">It will be able to read and update your training, nutrition and progress in PT Coach.</p>
            </div>

            <div class="card card-pad space-y-4">
                <div>
                    <p class="label">Signed in as</p>
                    <p class="font-medium">{{ $user->email }}</p>
                </div>

                @php($redirectUri = request()->query('redirect_uri', $client->redirect_uris[0] ?? null))
                @if ($redirectUri)
                    <p class="text-xs break-all text-mute">You'll return to {{ $redirectUri }}</p>
                @endif

                <div class="flex gap-3">
                    <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="state" value="">
                        <input type="hidden" name="client_id" value="{{ $client->id }}">
                        <input type="hidden" name="auth_token" value="{{ $authToken }}">
                        <button type="submit" class="btn-ghost btn-lg w-full">Cancel</button>
                    </form>
                    <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1">
                        @csrf
                        <input type="hidden" name="state" value="">
                        <input type="hidden" name="client_id" value="{{ $client->id }}">
                        <input type="hidden" name="auth_token" value="{{ $authToken }}">
                        <button type="submit" class="btn-primary btn-lg w-full">Allow</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>
</body>
</html>
