@php
    use App\Routing\ContentUrl;
@endphp
<x-layouts.site :meta="new \App\View\PageMeta('Seite nicht gefunden', index: false)">
    <div class="flex max-w-2xl flex-col gap-6">
        <p class="m-0 font-display text-base font-semibold tracking-[0.08em] text-kicker uppercase">Fehler 404</p>
        <h1 class="m-0 text-4xl nav:text-5xl">Seite nicht gefunden</h1>
        <p class="m-0 text-lg text-text3">Diese Seite gibt es nicht (mehr). Vielleicht hilft die Suche weiter – oder einer dieser Einstiege:</p>

        <x-site.search-form id="error-search" name="Nach der gesuchten Seite suchen" />

        <ul class="m-0 flex list-none flex-wrap gap-x-6 gap-y-2 p-0 font-semibold">
            <li><a href="{{ ContentUrl::overview('home') }}">Zur Startseite</a></li>
            <li><a href="{{ ContentUrl::overview('series') }}">Serien</a></li>
            <li><a href="{{ ContentUrl::overview('magazine') }}">Magazin</a></li>
        </ul>
    </div>
</x-layouts.site>
