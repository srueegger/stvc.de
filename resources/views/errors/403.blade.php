<x-layouts.site :meta="new \App\View\PageMeta('Kein Zugriff', index: false)">
    <div class="flex max-w-2xl flex-col gap-6">
        <p class="m-0 font-display text-base font-semibold tracking-[0.08em] text-kicker uppercase">Fehler 403</p>
        <h1 class="m-0 text-4xl nav:text-5xl">Kein Zugriff</h1>
        <p class="m-0 text-lg text-text3">Diese Seite ist nicht öffentlich zugänglich.</p>
        <p class="m-0 font-semibold"><a href="{{ \App\Routing\ContentUrl::overview('home') }}">Zur Startseite</a></p>
    </div>
</x-layouts.site>
