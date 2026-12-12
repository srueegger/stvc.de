<div class="mx-auto flex w-full max-w-md flex-col gap-6">
    <header class="flex flex-col gap-2">
        <h1 class="m-0 text-4xl nav:text-5xl">Neues Passwort setzen</h1>
    </header>

    @if (! $valid)
        @error('password')
            <p class="m-0 rounded border border-accent bg-accent-soft p-4 font-semibold text-text" role="alert" data-test="throttle-error">{{ $message }}</p>
        @enderror
        <p class="m-0 rounded border border-accent bg-accent-soft p-4 font-semibold text-text" role="alert" data-test="link-error">{{ \App\Livewire\Auth\ResetPassword::INVALID_MESSAGE }}</p>
        <p class="m-0 font-semibold"><a href="{{ route('password.request') }}">Neuen Link anfordern</a></p>
    @else
        <p class="m-0 text-lg text-text3">Wähle ein neues Passwort. Danach bist du gleich angemeldet.</p>

        <form wire:submit="resetPassword" class="flex flex-col gap-5 rounded border border-line bg-surface p-5" novalidate>
            <div class="grid gap-1">
                <label for="reset-password" class="font-semibold text-text2">Neues Passwort</label>
                <input id="reset-password" type="password" wire:model="password" class="field" autocomplete="new-password" required
                    aria-describedby="reset-password-hint @error('password') reset-password-error @enderror" @error('password') aria-invalid="true" @enderror>
                <p id="reset-password-hint" class="m-0 text-sm text-muted">Mindestens 10 Zeichen.</p>
                @error('password')
                    <p id="reset-password-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid gap-1">
                <label for="reset-password-confirmation" class="font-semibold text-text2">Passwort wiederholen</label>
                <input id="reset-password-confirmation" type="password" wire:model="password_confirmation" class="field" autocomplete="new-password" required>
            </div>

            <button type="submit" class="button-primary self-start" wire:loading.attr="disabled" data-test="reset-submit">Passwort speichern</button>
        </form>
    @endif
</div>
