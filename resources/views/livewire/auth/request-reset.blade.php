<div class="mx-auto flex w-full max-w-md flex-col gap-6">
    <header class="flex flex-col gap-2">
        <h1 class="m-0 text-4xl nav:text-5xl">Konto zurückholen</h1>
        <p class="m-0 text-lg text-muted">Für dein altes Konto aus der früheren Community und wenn du dein Passwort vergessen hast.</p>
    </header>

    @if ($sent)
        <p class="m-0 rounded border border-accent bg-accent-soft p-4 font-semibold text-text" role="status" data-test="sent">{{ \App\Livewire\Auth\RequestReset::SENT_MESSAGE }}</p>
        <p class="m-0 text-text3">Schau auch im Spam-Ordner nach. Der Link in der E-Mail führt dich zum neuen Passwort.</p>
    @endif

    <form wire:submit="send" class="flex flex-col gap-5 rounded border border-line bg-surface p-5" novalidate>
        <div class="grid gap-1">
            <label for="reset-identifier" class="font-semibold text-text2">Nickname oder E-Mail-Adresse</label>
            <input id="reset-identifier" type="text" wire:model="identifier" class="field" autocomplete="username" autocapitalize="none" spellcheck="false" required
                aria-describedby="reset-identifier-hint @error('identifier') reset-identifier-error @enderror" @error('identifier') aria-invalid="true" @enderror>
            <p id="reset-identifier-hint" class="m-0 text-sm text-muted">Wir schicken dir einen Link an die E-Mail-Adresse, die zu deinem Konto gehört.</p>
            @error('identifier')
                <p id="reset-identifier-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="button-primary self-start" wire:loading.attr="disabled" data-test="reset-request-submit">Link anfordern</button>
    </form>

    <p class="m-0 rounded border border-line bg-raised p-4" data-test="contact-hint">
        Keine E-Mail-Adresse mehr hinterlegt oder kein Zugriff mehr darauf?
        <a href="{{ route('pages.show', 'kontakt') }}" class="font-semibold">Schreib uns über die Kontaktseite</a>, wir helfen dir weiter.
    </p>

    <p class="m-0">Passwort wieder eingefallen? <a href="{{ route('login') }}" class="font-semibold">Anmelden</a></p>
</div>
