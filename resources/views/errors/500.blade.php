{{-- bare: keine Datenbankabfragen, die Seite muss auch bei DB-Ausfall erscheinen. --}}
<x-layouts.site :meta="new \App\View\PageMeta('Ein Fehler ist aufgetreten', index: false)" :bare="true">
    <div class="flex max-w-2xl flex-col gap-6">
        <p class="m-0 font-display text-base font-semibold tracking-[0.08em] text-kicker uppercase">Fehler 500</p>
        <h1 class="m-0 text-4xl nav:text-5xl">Ein Fehler ist aufgetreten</h1>
        <p class="m-0 text-lg text-text3">Auf unserer Seite ist etwas schiefgelaufen. Bitte versuchen Sie es später noch einmal.</p>
        <p class="m-0 font-semibold"><a href="{{ \App\Routing\ContentUrl::overview('home') }}">Zur Startseite</a></p>
    </div>
</x-layouts.site>
