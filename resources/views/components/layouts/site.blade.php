@props([
    'meta',
    'bare' => false,
    'referrer' => null,
])
@php
    /** @var \App\View\PageMeta $meta */
    $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    // Kanonische URL: explizit, sonst die aktuelle ohne Query (Tracking-Parameter fallen weg), nur ab Seite 2 mit ?page.
    // Nicht indexierbare Seiten (Vorschau, Suche, Fehler) bekommen keine.
    $pageParam = request()->query('page');
    $pageNumber = is_scalar($pageParam) ? max(1, (int) $pageParam) : 1;
    $canonical = $meta->canonical
        ?? ($meta->index ? url()->current().($pageNumber > 1 ? '?page='.$pageNumber : '') : null);
    $breadcrumbLd = $meta->breadcrumbs === [] ? null : \App\Seo\StructuredData::breadcrumbs($meta->breadcrumbs);
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Vor den Stylesheets: gespeichertes Farbschema setzen, damit nichts aufblitzt. --}}
    <script>(function(){var d=document.documentElement;d.classList.add('js');try{var t=localStorage.getItem('stvc-theme');if(t==='light'||t==='dark'){d.setAttribute('data-theme',t);}}catch(e){}})();</script>
    <title>{{ $meta->fullTitle() }}</title>
    @if (filled($meta->description))
        <meta name="description" content="{{ $meta->description }}">
    @endif
    @if (filled($referrer))
        <meta name="referrer" content="{{ $referrer }}">
    @endif
    @unless ($meta->index)
        <meta name="robots" content="noindex">
    @endunless
    @if (filled($canonical))
        <link rel="canonical" href="{{ $canonical }}">
    @endif
    <meta property="og:site_name" content="{{ config('stvc.site.long_name') }}">
    <meta property="og:locale" content="de_DE">
    <meta property="og:type" content="{{ $meta->ogType }}">
    <meta property="og:title" content="{{ $meta->title }}">
    @if (filled($meta->description))
        <meta property="og:description" content="{{ $meta->description }}">
    @endif
    @if (filled($canonical))
        <meta property="og:url" content="{{ $canonical }}">
    @endif
    @if (filled($meta->image))
        <meta property="og:image" content="{{ $meta->image }}">
    @endif
    <meta name="twitter:card" content="{{ filled($meta->image) ? 'summary_large_image' : 'summary' }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @foreach ($meta->jsonLd as $block)
        <script type="application/ld+json">{!! json_encode($block, $jsonFlags) !!}</script>
    @endforeach
    @if ($breadcrumbLd !== null)
        <script type="application/ld+json">{!! json_encode($breadcrumbLd, $jsonFlags) !!}</script>
    @endif
    {{ $head ?? '' }}
    @stack('head')
</head>
<body>
    <a href="#inhalt" class="skip-link" data-test="skip-link">Zum Inhalt springen</a>

    <x-site.header />

    <main id="inhalt" tabindex="-1" class="container-site flex-1 py-8 nav:py-10">
        @if ($meta->breadcrumbs !== [])
            <x-breadcrumbs :items="$meta->breadcrumbs" class="mb-6" />
        @endif

        {{ $slot }}
    </main>

    <x-site.footer :bare="$bare" />
</body>
</html>
