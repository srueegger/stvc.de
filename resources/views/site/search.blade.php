<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex max-w-3xl flex-col gap-3">
            <h1 class="m-0 text-4xl nav:text-5xl">Suche</h1>
            <p class="m-0 text-lg text-muted">Episoden, Magazin, Charaktere und Archiv durchsuchen.</p>
        </header>

        <livewire:site-search />
    </div>
</x-layouts.site>
