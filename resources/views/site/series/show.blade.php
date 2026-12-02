@php
    use App\Routing\ContentUrl;
    use App\Support\MediaUrls;
    use App\View\SeriesRuntime;

    $runtime = SeriesRuntime::label($series);
    $count = fn (int $n): string => $n.' '.($n === 1 ? 'Episode' : 'Episoden');
@endphp
<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-12">
        <header class="grid gap-6 nav:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="flex min-w-0 flex-col gap-4">
                <p class="m-0 font-display text-sm font-semibold tracking-widest text-kicker uppercase">{{ $series->type->label() }}</p>
                <h1 class="m-0 text-4xl nav:text-5xl">{{ $series->title }}</h1>
                @if (filled($series->description))
                    <x-rich-text :html="$series->description" />
                @endif
            </div>
            <div class="flex flex-col gap-4">
                <div class="aspect-video overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                    <x-media.cover :model="$series" :label="$series->title" conversion="hero" sizes="(min-width: 760px) 20rem, 100vw" :eager="true" />
                </div>
                <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm" data-test="facts">
                    <dt class="text-muted">Typ</dt><dd class="m-0">{{ $series->type->label() }}</dd>
                    @if (filled($series->short_title))
                        <dt class="text-muted">Kürzel</dt><dd class="m-0">{{ $series->short_title }}</dd>
                    @endif
                    @if ($runtime)
                        <dt class="text-muted">Laufzeit</dt><dd class="m-0">{{ $runtime }}</dd>
                    @endif
                    @if ($series->universe)
                        <dt class="text-muted">Universum</dt><dd class="m-0">{{ $series->universe->name }}</dd>
                    @endif
                    @if ($seasons->isNotEmpty())
                        <dt class="text-muted">Staffeln</dt><dd class="m-0">{{ $seasons->count() }}</dd>
                    @endif
                    <dt class="text-muted">Episoden</dt><dd class="m-0">{{ $publishedEpisodeCount }}</dd>
                </dl>
            </div>
        </header>

        @if ($seasons->isEmpty() && $films->isEmpty())
            <x-empty-state>Noch keine Episoden veröffentlicht.</x-empty-state>
        @endif

        @if ($seasons->isNotEmpty())
            <section class="flex flex-col gap-5" aria-labelledby="series-seasons">
                <x-section-heading id="series-seasons" :level="2">Staffeln</x-section-heading>
                <ul class="m-0 grid list-none gap-4 p-0 sm:grid-cols-2 nav:grid-cols-3">
                    @foreach ($seasons as $season)
                        <li class="flex flex-col gap-1 rounded border border-line bg-surface p-4">
                            <span class="text-sm text-muted">Staffel {{ $season->number }}</span>
                            <a href="{{ ContentUrl::for($season) }}" class="font-semibold">{{ filled($season->title) ? $season->title : 'Staffel '.$season->number }}</a>
                            <span class="text-sm text-muted">{{ $count($season->published_episodes_count) }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($films->isNotEmpty())
            <section class="flex flex-col gap-5" aria-labelledby="series-films">
                <x-section-heading id="series-films" :level="2">Filme</x-section-heading>
                <ul class="m-0 flex list-none flex-col gap-3 p-0" data-test="films">
                    @foreach ($films as $film)
                        <x-episode.row :episode="$film" />
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($characters->isNotEmpty())
            <section class="flex flex-col gap-5" aria-labelledby="series-characters">
                <x-section-heading id="series-characters" :level="2">Charaktere</x-section-heading>
                <ul class="m-0 grid list-none gap-2 p-0 sm:grid-cols-2 nav:grid-cols-4">
                    @foreach ($characters as $character)
                        <li>
                            @if ($url = ContentUrl::canonicalCharacter($character))
                                <a href="{{ $url }}">{{ $character->name }}</a>
                            @else
                                {{ $character->name }}
                            @endif
                        </li>
                    @endforeach
                </ul>
                <p class="m-0"><a href="{{ ContentUrl::seriesCharacters($series) }}">Alle Charaktere</a></p>
            </section>
        @endif

        @if ($galleryImages->isNotEmpty())
            <section class="flex flex-col gap-5" aria-labelledby="series-gallery">
                <x-section-heading id="series-gallery" :level="2">Bilder</x-section-heading>
                <ul class="m-0 grid list-none gap-3 p-0 grid-cols-2 sm:grid-cols-3 nav:grid-cols-6">
                    @foreach ($galleryImages as $image)
                        <li class="aspect-video overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                            <a href="{{ MediaUrls::original($image) }}" aria-label="Bild in voller Grösse: {{ MediaUrls::alt($image, $series->title) }}">
                                <x-media.image :media="$image" :alt="$series->title" conversion="thumb" sizes="(min-width: 760px) 10rem, 50vw" />
                            </a>
                        </li>
                    @endforeach
                </ul>
                <p class="m-0"><a href="{{ ContentUrl::seriesGallery($series) }}">Alle Bilder ({{ $galleryCount }})</a></p>
            </section>
        @endif

        @if ($articles->isNotEmpty())
            <section class="flex flex-col gap-5" aria-labelledby="series-articles">
                <x-section-heading id="series-articles" :level="2">Aktuelle Artikel</x-section-heading>
                <div class="grid gap-8 sm:grid-cols-2 nav:grid-cols-3">
                    @foreach ($articles as $article)
                        <x-article.card :article="$article" :heading-level="3" :show-lead="true" />
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-layouts.site>
