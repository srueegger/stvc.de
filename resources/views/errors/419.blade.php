<x-layouts.site :meta="new \App\View\PageMeta('Sitzung abgelaufen', index: false)">
    <div class="flex max-w-2xl flex-col gap-6">
        <p class="m-0 font-display text-base font-semibold tracking-[0.08em] text-kicker uppercase">Fehler 419</p>
        <h1 class="m-0 text-4xl nav:text-5xl">Sitzung abgelaufen</h1>
        <p class="m-0 text-lg text-text3">Die Seite war zu lange offen. Bitte laden Sie sie neu und versuchen Sie es noch einmal.</p>
        <p class="m-0 font-semibold"><a href="{{ \App\Routing\ContentUrl::overview('home') }}">Zur Startseite</a></p>
    </div>
</x-layouts.site>
