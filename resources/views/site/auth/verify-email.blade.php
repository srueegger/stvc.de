<x-layouts.site :meta="$meta">
    <div class="mx-auto flex w-full max-w-md flex-col gap-6">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">E-Mail bestätigen</h1>
        </header>

        @if (session('status'))
            <p class="m-0 rounded border border-accent bg-accent-soft p-4 font-semibold text-text" role="status" data-test="status">{{ session('status') }}</p>
        @endif

        @if ($user?->hasVerifiedEmail())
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
            <p class="m-0 text-lg text-text3">Bitte öffne den Link in der E-Mail, die wir dir geschickt haben. Danach kannst du dich anmelden.</p>
            <p class="m-0 font-semibold"><a href="{{ route('login') }}">Zur Anmeldung</a></p>
        @endif
    </div>
</x-layouts.site>
