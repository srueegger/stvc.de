@php
    use App\Routing\ContentUrl;

    $items = [
        ['label' => 'Startseite', 'url' => ContentUrl::overview('home')],
        ['label' => 'Serien', 'url' => ContentUrl::overview('series')],
        ['label' => 'Magazin', 'url' => ContentUrl::overview('magazine')],
        ['label' => 'Archiv', 'url' => ContentUrl::overview('archive')],
        ['label' => 'Suche', 'url' => ContentUrl::overview('search')],
    ];

    // Aktiv per Präfix des Pfads; die Startseite nur bei exaktem Treffer.
    $path = '/'.ltrim(request()->path(), '/');
    $isActive = fn (string $url): bool => $url === '/'
        ? $path === '/'
        : ($path === $url || str_starts_with($path, $url.'/'));
@endphp
<nav aria-label="Hauptnavigation" {{ $attributes }}>
    <ul class="site-nav-list">
        @foreach ($items as $item)
            <li>
                <a href="{{ $item['url'] }}"{!! $isActive($item['url']) ? ' aria-current="page"' : '' !!} class="site-nav-link">{{ $item['label'] }}</a>
            </li>
        @endforeach
    </ul>
</nav>
