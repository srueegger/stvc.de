@props([
    'meta',
    'bare' => false,
    'referrer' => null,
])
@php
    // Einträge aus config('stvc.community.nav'); "auth" => true nur für Angemeldete,
    // "{profile}" steht für die Profil-Adresse des Angemeldeten, "route" für eine benannte Route,
    // "moderation" => true nur für Moderatoren, mit der Zahl offener Meldungen ("count");
    // "subscriptions" => true mit der Zahl abonnierter Themen mit ungelesenen Beiträgen.
    // "friend_requests" => true mit der Zahl der Freundschaftsanfragen, die auf eine Antwort warten.
    // Alle Zahlen je Anfrage gelesen, nie im Seiten-Cache.
    $user = auth()->user();
    $items = collect(config('stvc.community.nav', []))
        ->filter(fn (array $item): bool => ! ($item['auth'] ?? false) || $user !== null)
        ->filter(fn (array $item): bool => ! ($item['moderation'] ?? false) || ($user !== null && \App\Forum\OpenReports::available($user)))
        ->map(fn (array $item): array => ($item['moderation'] ?? false) ? [...$item, 'count' => \App\Forum\OpenReports::count($user), 'countLabel' => 'offene Meldungen'] : $item)
        ->map(fn (array $item): array => ($item['subscriptions'] ?? false) && $user?->isVerifiedMember()
            ? [...$item, 'count' => app(\App\Forum\ThreadReads::class)->unreadSubscriptionCount($user), 'countLabel' => 'abonnierte Themen mit neuen Beiträgen']
            : $item)
        ->map(fn (array $item): array => ($item['friend_requests'] ?? false) && $user?->isVerifiedMember()
            ? [...$item, 'count' => $user->pendingFriendRequestsCount(), 'countLabel' => 'offene Freundschaftsanfragen']
            : $item)
        ->map(function (array $item) use ($user): ?array {
            if (isset($item['route'])) {
                return [...$item, 'url' => route($item['route'], [], false)];
            }

            if ($item['url'] === '{profile}') {
                $url = $user?->profileUrl();

                return $url === null ? null : [...$item, 'url' => $url];
            }

            return $item;
        })
        ->filter()
        ->values();

    // Aktiv ist nur der Eintrag mit dem längsten passenden Pfad (Profil liegt unter /mitglieder).
    $path = '/'.ltrim(rawurldecode(request()->path()), '/');
    $activeUrl = $items
        ->map(fn (array $item): string => rawurldecode($item['url']))
        ->filter(fn (string $url): bool => $path === $url || str_starts_with($path, $url.'/'))
        ->sortByDesc(fn (string $url): int => strlen($url))
        ->first();
@endphp
<x-layouts.site :meta="$meta" :bare="$bare" :referrer="$referrer">
    @if (isset($head))
        <x-slot:head>{{ $head }}</x-slot:head>
    @endif

    @if ($items->isNotEmpty())
        <nav aria-label="Community" class="mb-8 border-b border-line" data-test="community-nav">
            <ul class="m-0 flex list-none flex-wrap gap-x-1 p-0">
                @foreach ($items as $item)
                    <li>
                        <a href="{{ $item['url'] }}"{!! $activeUrl === rawurldecode($item['url']) ? ' aria-current="page"' : '' !!} class="community-nav-link">{{ $item['label'] }}@if (($item['count'] ?? 0) > 0)
                            <span class="community-nav-count" data-test="community-nav-count">{{ $item['count'] }}<span class="sr-only"> {{ $item['countLabel'] }}</span></span>
                        @endif</a>
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif

    {{ $slot }}
</x-layouts.site>
