<x-layouts.site :meta="$meta">
    <div class="mx-auto flex w-full max-w-md flex-col gap-6">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">E-Mail bestätigen</h1>
        </header>

        @if (filled($error))
            <p class="m-0 rounded border border-accent bg-accent-soft p-4 font-semibold text-text" role="alert" data-test="link-error">{{ $error }}</p>
        @endif

        @if (session('status'))
            <p class="m-0 rounded border border-accent bg-accent-soft p-4 font-semibold text-text" role="status" data-test="status">{{ session('status') }}</p>
        @endif

        @if (filled($info))
            <p class="m-0 rounded border border-line bg-raised p-4 text-lg" role="status" data-test="info">{{ $info }}</p>
            <p class="m-0 font-semibold"><a href="{{ $user === null ? route('login') : url('/') }}">{{ $user === null ? 'Zur Anmeldung' : 'Zur Startseite' }}</a></p>
        @elseif ($user?->hasVerifiedEmail())
            <p class="m-0 text-lg text-text3">Deine E-Mail-Adresse ist bestätigt. Viel Spass in der Community!</p>
            <p class="m-0 font-semibold"><a href="{{ url('/') }}">Zur Startseite</a></p>
        @elseif ($user !== null)
            <p class="m-0 text-lg text-text3">Bitte bestätige deine E-Mail-Adresse über den Link, den wir dir geschickt haben. Erst danach steht dir der Mitgliederbereich offen.</p>
            <form method="post" action="{{ route('verification.send') }}" class="flex flex-col gap-2">
                @csrf
                <p class="m-0 text-muted">Keine E-Mail bekommen? Schau auch im Spam-Ordner nach.</p>
                <button type="submit" class="button-primary self-start">Bestätigungslink erneut senden</button>
            </form>
        @else
            <p class="m-0 text-lg text-text3">Bitte öffne den Link in der E-Mail, die wir dir geschickt haben. Damit ist deine Adresse bestätigt und du bist angemeldet. Der Link ist 60 Minuten gültig.</p>

            <form method="post" action="{{ route('verification.send') }}" class="flex flex-col gap-4 rounded border border-line bg-surface p-5" novalidate>
                @csrf
                <h2 class="m-0 text-xl">Keine E-Mail bekommen?</h2>
                <p class="m-0 text-muted">Schau auch im Spam-Ordner nach. Oder fordere den Link hier noch einmal an.</p>
                <div class="grid gap-1">
                    <label for="resend-email" class="font-semibold text-text2">E-Mail-Adresse</label>
                    <input id="resend-email" type="email" name="email" value="{{ old('email') }}" class="field" autocomplete="email" autocapitalize="none" spellcheck="false" required
                        @error('email') aria-invalid="true" aria-describedby="resend-email-error" @enderror>
                    @error('email')
                        <p id="resend-email-error" class="m-0 text-sm font-semibold text-accent" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="button-primary self-start" data-test="resend-submit">Bestätigungslink erneut senden</button>
            </form>

            <p class="m-0">Schon bestätigt? <a href="{{ route('login') }}" class="font-semibold">Zur Anmeldung</a></p>
        @endif
    </div>
</x-layouts.site>
