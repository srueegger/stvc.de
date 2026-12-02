{{-- bare: keine Datenbankabfragen (Wartungsmodus). --}}
<x-layouts.site :meta="new \App\View\PageMeta('Wartungsarbeiten', index: false)" :bare="true">
    <div class="flex max-w-2xl flex-col gap-6">
        <p class="m-0 font-display text-base font-semibold tracking-[0.08em] text-kicker uppercase">Fehler 503</p>
        <h1 class="m-0 text-4xl nav:text-5xl">Wartungsarbeiten</h1>
        <p class="m-0 text-lg text-text3">Das {{ config('stvc.site.name') }} wird gerade gewartet und ist bald wieder erreichbar.</p>
    </div>
</x-layouts.site>
