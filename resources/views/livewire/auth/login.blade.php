<div class="mx-auto flex w-full max-w-md flex-col gap-6">
    <header class="flex flex-col gap-2">
        <h1 class="m-0 text-4xl nav:text-5xl">Anmelden</h1>
        <p class="m-0 text-lg text-muted">Mit deinem Nickname oder deiner E-Mail-Adresse.</p>
    </header>

    <p class="m-0 rounded border border-line bg-raised p-4" data-test="reclaim-hint">
        Altes STVC-Konto? <a href="{{ url('/konto-zurueckholen') }}" class="font-semibold">Konto zurückholen</a>
    </p>

    <form wire:submit="login" class="flex flex-col gap-5 rounded border border-line bg-surface p-5" novalidate>
        <div class="grid gap-1">
            <label for="login-identifier" class="font-semibold text-text2">Nickname oder E-Mail-Adresse</label>
            <input id="login-identifier" type="text" wire:model="identifier" class="field" autocomplete="username" autocapitalize="none" spellcheck="false" required
                @error('identifier') aria-invalid="true" aria-describedby="login-identifier-error" @enderror>
            @error('identifier')
                <p id="login-identifier-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-1">
            <label for="login-password" class="font-semibold text-text2">Passwort</label>
            <input id="login-password" type="password" wire:model="password" class="field" autocomplete="current-password" required
                @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror>
            @error('password')
                <p id="login-password-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <label class="flex items-center gap-2">
            <input type="checkbox" wire:model="remember" class="size-5 accent-accent-bg">
            Angemeldet bleiben
        </label>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <button type="submit" class="button-primary" wire:loading.attr="disabled" data-test="login-submit">Anmelden</button>
            <a href="{{ url('/konto-zurueckholen') }}" class="text-sm">Passwort vergessen?</a>
        </div>
    </form>

    <p class="m-0">Noch kein Konto? <a href="{{ route('register') }}" class="font-semibold">Jetzt registrieren</a></p>
</div>
