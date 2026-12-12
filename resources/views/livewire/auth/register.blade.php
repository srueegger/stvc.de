<div class="mx-auto flex w-full max-w-md flex-col gap-6">
    <header class="flex flex-col gap-2">
        <h1 class="m-0 text-4xl nav:text-5xl">Registrieren</h1>
        <p class="m-0 text-lg text-muted">Werde Mitglied in der STVC-Community.</p>
    </header>

    <p class="m-0 rounded border border-line bg-raised p-4">
        Warst du schon in der alten Community dabei? Dann hol dein altes Konto zurück, statt ein neues anzulegen:
        <a href="{{ url('/konto-zurueckholen') }}" class="font-semibold">Konto zurückholen</a>
    </p>

    <form wire:submit="register" class="relative flex flex-col gap-5 rounded border border-line bg-surface p-5" novalidate>
        @error('form')
            <p class="m-0 rounded border border-accent bg-accent-soft p-3 font-semibold text-text" role="alert" data-test="form-error">{{ $message }}</p>
        @enderror

        <div class="grid gap-1">
            <label for="register-name" class="font-semibold text-text2">Nickname</label>
            <input id="register-name" type="text" wire:model="name" class="field" autocomplete="nickname" maxlength="30" required
                aria-describedby="register-name-hint @error('name') register-name-error @enderror" @error('name') aria-invalid="true" @enderror>
            <p id="register-name-hint" class="m-0 text-sm text-muted">3 bis 30 Zeichen: Buchstaben, Ziffern, Leerzeichen, - _ und .</p>
            @error('name')
                <p id="register-name-error" class="m-0 text-sm font-semibold text-accent" role="alert">
                    {{ $message }}
                    @if ($message === \App\Livewire\Auth\Register::NAME_TAKEN)
                        <a href="{{ url('/konto-zurueckholen') }}" class="underline">Konto zurückholen</a>
                    @endif
                </p>
            @enderror
        </div>

        <div class="grid gap-1">
            <label for="register-email" class="font-semibold text-text2">E-Mail-Adresse</label>
            <input id="register-email" type="email" wire:model="email" class="field" autocomplete="email" autocapitalize="none" spellcheck="false" required
                aria-describedby="register-email-hint @error('email') register-email-error @enderror" @error('email') aria-invalid="true" @enderror>
            <p id="register-email-hint" class="m-0 text-sm text-muted">Bleibt privat und wird nie angezeigt.</p>
            @error('email')
                <p id="register-email-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-1">
            <label for="register-password" class="font-semibold text-text2">Passwort</label>
            <input id="register-password" type="password" wire:model="password" class="field" autocomplete="new-password" required
                aria-describedby="register-password-hint @error('password') register-password-error @enderror" @error('password') aria-invalid="true" @enderror>
            <p id="register-password-hint" class="m-0 text-sm text-muted">Mindestens 10 Zeichen.</p>
            @error('password')
                <p id="register-password-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-1">
            <label for="register-password-confirmation" class="font-semibold text-text2">Passwort wiederholen</label>
            <input id="register-password-confirmation" type="password" wire:model="password_confirmation" class="field" autocomplete="new-password" required>
        </div>

        {{-- Honeypot: fuer Menschen unsichtbar und nicht erreichbar, Bots fuellen es aus. --}}
        <div class="absolute -left-[9999px] top-0 h-px w-px overflow-hidden" aria-hidden="true">
            <label for="register-website">Website (bitte leer lassen)</label>
            <input id="register-website" type="text" name="website" wire:model="website" tabindex="-1" autocomplete="off">
        </div>

        <button type="submit" class="button-primary self-start" wire:loading.attr="disabled" data-test="register-submit">Konto anlegen</button>
    </form>

    <p class="m-0">Schon Mitglied? <a href="{{ route('login') }}" class="font-semibold">Anmelden</a></p>
</div>
