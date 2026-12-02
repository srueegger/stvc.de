<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex max-w-3xl flex-col gap-3">
            <h1 class="m-0 text-4xl nav:text-5xl">{{ $title }}</h1>
            <p class="m-0 text-lg text-muted">Nachrichten, Kolumnen, Rezensionen und Specials rund um Star Trek.</p>
        </header>

        <livewire:magazine-list :locked-type="$lockedType" />
    </div>
</x-layouts.site>
