{{-- Konto-Übersicht: Wege zu Profil, Einstellungen und zur eigenen Profilseite, dazu die eigenen Verwarnungen. --}}
<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8" data-test="account-overview">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">Dein Konto</h1>
            <p class="m-0 text-lg text-muted">Angemeldet als <strong class="text-text">{{ $user->name }}</strong></p>
        </header>

        <ul class="m-0 grid list-none gap-4 p-0 sm:grid-cols-2">
            <li class="flex flex-col gap-2 rounded border border-line bg-surface p-5">
                <h2 class="m-0 text-xl"><a href="{{ route('account.profile', [], false) }}">Profil bearbeiten</a></h2>
                <p class="m-0 text-muted">Profilbild, Angaben über dich und wer Geburtstag und Wohnort sehen darf.</p>
            </li>
            <li class="flex flex-col gap-2 rounded border border-line bg-surface p-5">
                <h2 class="m-0 text-xl"><a href="{{ route('account.settings', [], false) }}">Einstellungen</a></h2>
                <p class="m-0 text-muted">E-Mail-Adresse, Passwort und Konto löschen.</p>
            </li>
            <li class="flex flex-col gap-2 rounded border border-line bg-surface p-5">
                <h2 class="m-0 text-xl"><a href="{{ route('account.friends', [], false) }}">Freunde und Anfragen</a></h2>
                <p class="m-0 text-muted">Wer dich um eine Freundschaft bittet und worum du selbst gebeten hast.</p>
            </li>
        </ul>

        <dl class="m-0 grid gap-x-8 gap-y-3 sm:grid-cols-2">
            <div class="flex flex-col gap-0.5">
                <dt class="text-sm text-muted">E-Mail-Adresse (privat)</dt>
                <dd class="m-0 break-all font-semibold">{{ $user->email }}</dd>
            </div>
            @if ($user->profileUrl())
                <div class="flex flex-col gap-0.5">
                    <dt class="text-sm text-muted">Öffentliches Profil</dt>
                    <dd class="m-0 font-semibold"><a href="{{ $user->profileUrl() }}">So sehen andere dein Profil</a></dd>
                </div>
            @endif
        </dl>

        @if ($warnings->isNotEmpty())
            <section class="flex flex-col gap-4" aria-labelledby="warnings-heading" data-test="account-warnings">
                <h2 id="warnings-heading" class="m-0 text-2xl">Deine Verwarnungen</h2>
                <p class="m-0 text-muted">Nur du und die Administration sehen sie.</p>
                <ol class="m-0 flex list-none flex-col gap-3 p-0">
                    @foreach ($warnings as $warning)
                        <li class="flex flex-col gap-1 rounded border border-line bg-surface p-4">
                            <p class="m-0 flex flex-wrap items-center gap-x-3 gap-y-1">
                                <strong>Stufe {{ $warning->level }}</strong>
                                <time datetime="{{ $warning->issued_at->toIso8601String() }}" class="text-sm text-muted">{{ $warning->issued_at->locale('de')->isoFormat('D. MMMM YYYY') }}</time>
                                @unless ($warning->is_active)
                                    <span class="forum-badge">Nicht mehr gültig</span>
                                @endunless
                            </p>
                            <p class="m-0 whitespace-pre-line break-words">{{ $warning->reason }}</p>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </div>
</x-layouts.community>
