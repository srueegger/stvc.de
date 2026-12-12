{{-- Konto-Übersicht: Wege zu Profil, Einstellungen und zur eigenen Profilseite. --}}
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
    </div>
</x-layouts.community>
