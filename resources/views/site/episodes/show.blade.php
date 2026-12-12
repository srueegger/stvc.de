@php
    use App\Routing\ContentUrl;
    use App\Support\MediaUrls;
    use Illuminate\Support\Number;

    $markets = ['de' => 'Deutschland', 'us' => 'USA'];
    $columns = [
        'viewers' => ['Zuschauer', fn ($v) => Number::format($v, locale: 'de')],
        'share' => ['Marktanteil %', fn ($v) => Number::format((float) $v, maxPrecision: 2, locale: 'de')],
        'viewers_14_49' => ['Zuschauer 14–49', fn ($v) => Number::format($v, locale: 'de')],
        'share_14_49' => ['Marktanteil 14–49 %', fn ($v) => Number::format((float) $v, maxPrecision: 2, locale: 'de')],
        'rating' => ['Rating', fn ($v) => Number::format((float) $v, maxPrecision: 2, locale: 'de')],
        'rating_share' => ['Rating-Share', fn ($v) => Number::format((float) $v, maxPrecision: 2, locale: 'de')],
        'rank' => ['Rang', fn ($v) => Number::format($v, locale: 'de')],
        'overnight_rating' => ['Overnight-Rating', fn ($v) => Number::format((float) $v, maxPrecision: 2, locale: 'de')],
        'overnight_share' => ['Overnight-Share', fn ($v) => Number::format((float) $v, maxPrecision: 2, locale: 'de')],
    ];
    $date = fn ($d): string => $d->locale('de')->isoFormat('D. MMMM YYYY');
    $facts = array_filter([
        'Regie' => $episode->director,
        'Story' => $episode->story_by,
        'Drehbuch' => $episode->written_by,
        'Gaststars' => $episode->guest_stars,
    ], fn ($v) => filled($v));
    $label = $season === null ? 'Film' : 'Staffel '.$season->number.', Episode '.$episode->number_in_season;
    $hasAired = $episode->aired_de || $episode->aired_us || $viewerships->isNotEmpty();
@endphp
<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-10">
        <header class="flex flex-col gap-3">
            <p class="m-0 font-display text-sm font-semibold tracking-widest text-kicker uppercase">{{ $series->title }} · {{ $label }}</p>
            <h1 class="m-0 text-4xl nav:text-5xl">{{ $episode->title }}</h1>
            @if (filled($episode->original_title))
                <p class="m-0 text-lg text-muted">{{ $episode->original_title }}</p>
            @endif
            <x-rating :value="$episode->rating" :max="10" />
        </header>

        <div class="grid gap-8 nav:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="flex min-w-0 flex-col gap-8">
                @if ($episode->getFirstMedia('cover'))
                    <div class="aspect-video overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                        <x-media.cover :model="$episode" :label="$episode->title" conversion="hero" sizes="(min-width: 760px) 40rem, 100vw" :eager="true" />
                    </div>
                @endif

                @if (filled($episode->synopsis))
                    <p class="m-0 text-lg">{!! nl2br(e($episode->synopsis)) !!}</p>
                @endif

                @if (filled($episode->content))
                    <section class="flex flex-col gap-3" aria-labelledby="episode-content">
                        <x-section-heading id="episode-content" :level="2">Inhalt</x-section-heading>
                        <x-rich-text :html="$episode->content" />
                    </section>
                @endif
                @if (filled($episode->critique))
                    <section class="flex flex-col gap-3" aria-labelledby="episode-critique">
                        <x-section-heading id="episode-critique" :level="2">Kritik</x-section-heading>
                        <x-rich-text :html="$episode->critique" />
                    </section>
                @endif
                @if (filled($episode->verdict))
                    <section class="flex flex-col gap-3" aria-labelledby="episode-verdict">
                        <x-section-heading id="episode-verdict" :level="2">Fazit</x-section-heading>
                        <x-rich-text :html="$episode->verdict" />
                    </section>
                @endif

                @if ($gallery->isNotEmpty())
                    <section class="flex flex-col gap-4" aria-labelledby="episode-gallery">
                        <x-section-heading id="episode-gallery" :level="2">Galerie</x-section-heading>
                        <ul class="m-0 grid list-none grid-cols-2 gap-3 p-0 sm:grid-cols-3">
                            @foreach ($gallery as $image)
                                <li class="aspect-video overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                                    <a href="{{ MediaUrls::original($image) }}" aria-label="Bild in voller Grösse: {{ MediaUrls::alt($image, $episode->title) }}">
                                        <x-media.image :media="$image" :alt="$episode->title" conversion="thumb" sizes="(min-width: 760px) 14rem, 50vw" />
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>

            <aside class="flex flex-col gap-8">
                @if ($facts !== [])
                    <section aria-labelledby="episode-facts" class="flex flex-col gap-3">
                        <x-section-heading id="episode-facts" :level="2">Episodendaten</x-section-heading>
                        <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                            @foreach ($facts as $term => $value)
                                <dt class="text-muted">{{ $term }}</dt><dd class="m-0">{!! nl2br(e($value)) !!}</dd>
                            @endforeach
                        </dl>
                    </section>
                @endif

                @if ($hasAired)
                    <section aria-labelledby="episode-aired" class="flex flex-col gap-3">
                        <x-section-heading id="episode-aired" :level="2">Erstausstrahlung</x-section-heading>
                        <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                            @if ($episode->aired_de)
                                <dt class="text-muted">Deutschland</dt><dd class="m-0"><time datetime="{{ $episode->aired_de->format('Y-m-d') }}">{{ $date($episode->aired_de) }}</time></dd>
                            @endif
                            @if ($episode->aired_us)
                                <dt class="text-muted">USA</dt><dd class="m-0"><time datetime="{{ $episode->aired_us->format('Y-m-d') }}">{{ $date($episode->aired_us) }}</time></dd>
                            @endif
                        </dl>
                        @foreach ($markets as $key => $marketLabel)
                            @php
                                $rows = $viewerships->get($key, collect());
                                $used = collect($columns)->filter(fn ($c, $field) => $rows->contains(fn ($r) => $r->{$field} !== null));
                            @endphp
                            @if ($rows->isNotEmpty() && $used->isNotEmpty())
                                <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Quoten {{ $marketLabel }}">
                                    <table class="w-full border-collapse text-left text-sm" data-test="viewership-{{ $key }}">
                                        <caption class="pb-1 text-left font-semibold">Quoten {{ $marketLabel }}</caption>
                                        <thead>
                                            <tr>
                                                <th scope="col" class="border-b border-line p-1">Datum</th>
                                                @foreach ($used as $field => $column)
                                                    <th scope="col" class="border-b border-line p-1">{{ $column[0] }}</th>
                                                @endforeach
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($rows as $row)
                                                <tr>
                                                    <th scope="row" class="border-b border-line p-1 font-normal">{{ $row->aired_on ? $date($row->aired_on) : '–' }}</th>
                                                    @foreach ($used as $field => $column)
                                                        <td class="border-b border-line p-1">{{ $row->{$field} === null ? '–' : $column[1]($row->{$field}) }}</td>
                                                    @endforeach
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        @endforeach
                    </section>
                @endif
            </aside>
        </div>

        @if ($previous || $next)
            <nav aria-label="Episodennavigation" class="flex flex-wrap justify-between gap-4 border-t border-line pt-6">
                @if ($previous)
                    <a href="{{ ContentUrl::for($previous) }}" rel="prev">Vorherige Episode: {{ $previous->title }}</a>
                @endif
                @if ($next)
                    <a href="{{ ContentUrl::for($next) }}" rel="next" class="ml-auto">Nächste Episode: {{ $next->title }}</a>
                @endif
            </nav>
        @endif
    </div>
</x-layouts.site>
