@php
    use App\Routing\ContentUrl;
@endphp
<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <p class="m-0 font-display text-sm font-semibold tracking-widest text-kicker uppercase">{{ $series->title }}</p>
            <h1 class="m-0 text-4xl nav:text-5xl">{{ $seasonTitle }}</h1>
        </header>

        <nav aria-label="Staffeln">
            <ul class="m-0 flex list-none flex-wrap gap-2 p-0">
                @foreach ($seasons as $tab)
                    <li>
                        <a href="{{ ContentUrl::for($tab) }}"{!! $tab->is($season) ? ' aria-current="page"' : '' !!} class="inline-block rounded border border-line bg-surface px-3 py-1 {{ $tab->is($season) ? 'font-bold underline' : '' }}">Staffel {{ $tab->number }}</a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="grid gap-8 nav:grid-cols-[minmax(0,1fr)_18rem]">
            <section aria-labelledby="season-episodes" class="flex min-w-0 flex-col gap-4">
                <x-section-heading id="season-episodes" :level="2">Episoden</x-section-heading>
                @if (filled($season->description))
                    <x-rich-text :html="$season->description" />
                @endif
                @if ($episodes->isEmpty())
                    <x-empty-state>Noch keine Episoden veröffentlicht.</x-empty-state>
                @else
                    <ol class="m-0 flex list-none flex-col gap-3 p-0" data-test="episodes">
                        @foreach ($episodes as $episode)
                            <x-episode.row :episode="$episode" />
                        @endforeach
                    </ol>
                @endif
            </section>

            <aside aria-labelledby="season-aside" class="flex flex-col gap-3">
                <x-section-heading id="season-aside" :level="2">Zur Serie</x-section-heading>
                <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                    <dt class="text-muted">Serie</dt><dd class="m-0"><a href="{{ ContentUrl::for($series) }}">{{ $series->title }}</a></dd>
                    <dt class="text-muted">Staffeln</dt><dd class="m-0">{{ $seasons->count() }}</dd>
                    @if ($airedUs)
                        <dt class="text-muted">Originalausstrahlung USA</dt><dd class="m-0">{{ $airedUs }}</dd>
                    @endif
                    @if ($airedDe)
                        <dt class="text-muted">Originalausstrahlung Deutschland</dt><dd class="m-0">{{ $airedDe }}</dd>
                    @endif
                </dl>
            </aside>
        </div>
    </div>
</x-layouts.site>
