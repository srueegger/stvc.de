@props([
    // "bar": Aufklappmenü in der Leiste über dem Banner (ab "nav"); "menu": flache Liste im mobilen Menü.
    'variant' => 'bar',
])
{{--
    Benutzerabhängig: Diese Komponente wird nie in einem SiteCache-Fragment gerendert,
    nur direkt im Kopf. Im Cache liegen allein für alle Besucher gleiche Daten.
--}}
@php
    /** @var \App\Models\User|null $user */
    $user = auth()->user();
    $isBar = $variant === 'bar';

    if ($user !== null) {
        $avatar = $user->getFirstMedia('avatar');
        $avatarUrl = match (true) {
            $avatar === null => null,
            $avatar->hasGeneratedConversion('thumb') => $avatar->getUrl('thumb'),
            $avatar->mime_type === 'image/gif' => $avatar->getUrl(),
            default => null,
        };
        $name = $user->displayName();
        // Bis zum Rangsystem (Plan 2c) zählt der importierte Rang, sonst "Kadett".
        $rank = filled($user->legacy_rank) ? $user->legacy_rank : 'Kadett';
        $profileUrl = $user->profileUrl();
    }
@endphp
@if ($user === null)
    <nav aria-label="Mitgliederbereich" data-test="user-menu-guest" {{ $attributes->class(['flex-wrap items-center gap-x-4 gap-y-1', 'flex' => ! $isBar]) }}>
        <a href="{{ route('login', [], false) }}" class="font-semibold">Anmelden</a>
        <a href="{{ route('register', [], false) }}" class="font-semibold">Registrieren</a>
    </nav>
@else
    @php
        $identity = function () use ($avatarUrl, $name, $rank): string {
            $picture = $avatarUrl !== null
                ? '<img src="'.e($avatarUrl).'" alt="" width="32" height="32" class="size-8 shrink-0 rounded-full object-cover">'
                : '<span aria-hidden="true" class="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-accent-soft font-bold text-accent">'.e(mb_strtoupper(mb_substr($name, 0, 1))).'</span>';

            return $picture.'<span class="flex min-w-0 flex-col text-left leading-tight"><span class="truncate font-semibold text-text" data-test="user-name">'.e($name).'</span><span class="text-xs text-muted" data-test="user-rank">'.e($rank).'</span></span>';
        };
    @endphp
    @if ($isBar)
        <details data-test="user-menu" {{ $attributes->class(['group relative']) }}>
            <summary class="button-ghost min-h-9 cursor-pointer list-none gap-2 py-1 [&::-webkit-details-marker]:hidden">
                {!! $identity() !!}
                <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="shrink-0 transition-transform group-open:rotate-180"><path d="m6 9 6 6 6-6" /></svg>
            </summary>
            <ul class="absolute right-0 top-full z-30 mt-1 m-0 flex min-w-48 list-none flex-col gap-1 rounded border border-line bg-surface p-2 shadow-lg">
                @if ($profileUrl)
                    <li><a href="{{ $profileUrl }}" class="user-menu-link" data-test="user-menu-profile">Mein Profil</a></li>
                @endif
                <li><a href="{{ route('account.show', [], false) }}" class="user-menu-link" data-test="user-menu-account">Konto</a></li>
                <li>
                    <form method="POST" action="{{ route('logout', [], false) }}">
                        @csrf
                        <button type="submit" class="user-menu-link w-full cursor-pointer border-0 bg-transparent text-left font-[inherit]" data-test="user-menu-logout">Abmelden</button>
                    </form>
                </li>
            </ul>
        </details>
    @else
        <nav aria-label="Mein Bereich" data-test="user-menu-mobile" {{ $attributes->class(['flex flex-col gap-2 border-t border-line pt-4']) }}>
            <p class="m-0 flex items-center gap-3">{!! $identity() !!}</p>
            <ul class="m-0 grid list-none grid-cols-2 gap-2 p-0">
                @if ($profileUrl)
                    <li><a href="{{ $profileUrl }}" class="site-nav-link">Mein Profil</a></li>
                @endif
                <li><a href="{{ route('account.show', [], false) }}" class="site-nav-link">Konto</a></li>
            </ul>
            <form method="POST" action="{{ route('logout', [], false) }}">
                @csrf
                <button type="submit" class="button-ghost w-full">Abmelden</button>
            </form>
        </nav>
    @endif
@endif
