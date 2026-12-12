@php
    use App\Routing\ContentUrl;
    use App\Support\MediaUrls;

    $facts = array_filter([
        'Geburtsdatum' => $character->birth_date_text,
        'Geburtsort' => $character->birth_place,
        'Darsteller geboren am' => $character->actor_birth_date?->locale('de')->isoFormat('D. MMMM YYYY'),
        'Darsteller geboren in' => $character->actor_birth_place,
    ], fn ($v) => filled($v));
@endphp
<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-10">
        <header class="grid gap-6 nav:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="flex min-w-0 flex-col gap-4">
                <p class="m-0 font-display text-sm font-semibold tracking-widest text-kicker uppercase">Charakter</p>
                <h1 class="m-0 text-4xl nav:text-5xl">{{ $character->name }}</h1>
                @if (filled($character->actor_name))
                    <p class="m-0 text-lg">Dargestellt von {{ $character->actor_name }}</p>
                @endif
                @if (filled($character->rank))
                    <p class="m-0 text-muted">{{ $character->rank }}</p>
                @endif
                @if (filled($character->summary))
                    <p class="m-0">{!! nl2br(e($character->summary)) !!}</p>
                @endif
            </div>
            <div class="flex flex-col gap-4">
                <div class="aspect-[4/3] overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                    <x-media.cover :model="$character" :label="$character->name" conversion="hero" sizes="(min-width: 760px) 20rem, 100vw" :eager="true" />
                </div>
                @if ($facts !== [])
                    <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm" data-test="facts">
                        @foreach ($facts as $term => $value)
                            <dt class="text-muted">{{ $term }}</dt><dd class="m-0">{{ $value }}</dd>
                        @endforeach
                    </dl>
                @endif
            </div>
        </header>

        @if (filled($character->biography_character))
            <section class="flex flex-col gap-4" aria-labelledby="character-bio">
                <x-section-heading id="character-bio" :level="2">Biografie</x-section-heading>
                <x-rich-text :html="$character->biography_character" />
            </section>
        @endif

        @if (filled($character->biography_actor))
            <section class="flex flex-col gap-4" aria-labelledby="actor-bio">
                <x-section-heading id="actor-bio" :level="2">Zum Darsteller</x-section-heading>
                <x-rich-text :html="$character->biography_actor" />
            </section>
        @endif

        @if ($gallery->isNotEmpty())
            <section class="flex flex-col gap-4" aria-labelledby="character-gallery">
                <x-section-heading id="character-gallery" :level="2">Galerie</x-section-heading>
                <ul class="m-0 grid list-none grid-cols-2 gap-3 p-0 sm:grid-cols-3 nav:grid-cols-4">
                    @foreach ($gallery as $image)
                        <li class="aspect-video overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                            <a href="{{ MediaUrls::original($image) }}" aria-label="Bild in voller Grösse: {{ MediaUrls::alt($image, $character->name) }}">
                                <x-media.image :media="$image" :alt="$character->name" conversion="thumb" sizes="(min-width: 760px) 14rem, 50vw" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($visibleSeries->isNotEmpty())
            <section class="flex flex-col gap-4" aria-labelledby="character-series">
                <x-section-heading id="character-series" :level="2">Serien</x-section-heading>
                <ul class="m-0 flex list-none flex-col gap-1 p-0">
                    @foreach ($visibleSeries as $item)
                        <li><a href="{{ ContentUrl::for($item) }}">{{ $item->title }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-layouts.site>
