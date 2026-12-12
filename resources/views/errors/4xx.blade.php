{{-- Rückfall für alle 4xx-Status ohne eigene Seite (z. B. 400 bei ungültiger Adresse, 405, 410). --}}
@php
    $status = isset($exception) && method_exists($exception, 'getStatusCode') ? (int) $exception->getStatusCode() : 400;
@endphp
<x-layouts.site :meta="new \App\View\PageMeta('Ungültige Anfrage', index: false)">
    <div class="flex max-w-2xl flex-col gap-6">
        <p class="m-0 font-display text-base font-semibold tracking-[0.08em] text-kicker uppercase">Fehler {{ $status }}</p>
        <h1 class="m-0 text-4xl nav:text-5xl">Ungültige Anfrage</h1>
        <p class="m-0 text-lg text-text3">Diese Anfrage kann nicht bearbeitet werden. Bitte prüfen Sie die Adresse.</p>
        <p class="m-0 font-semibold"><a href="{{ \App\Routing\ContentUrl::overview('home') }}">Zur Startseite</a></p>
    </div>
</x-layouts.site>
