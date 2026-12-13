@php
    use App\Routing\ContentUrl;
    use App\View\Excerpt;
@endphp
<x-layouts.site :meta="$meta">
    <h1 class="visually-hidden">{{ config('stvc.site.long_name') }}</h1>

    <div class="grid gap-10 nav:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="flex min-w-0 flex-col gap-10">
            @if ($lead === null)
                <x-empty-state>Noch keine Artikel veröffentlicht.</x-empty-state>
            @else
                <article data-test="lead" class="flex flex-col gap-4">
                    <div class="aspect-video overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                        <x-media.cover :model="$lead" :label="$lead->type->label()" :alt="$lead->title" conversion="hero" sizes="(min-width: 760px) 48rem, 100vw" :eager="true" />
                    </div>
                    <p class="m-0 font-display text-sm font-semibold tracking-widest text-kicker uppercase">{{ $lead->type->label() }}</p>
                    <h2 class="m-0 text-3xl leading-tight nav:text-4xl"><a href="{{ ContentUrl::for($lead) }}">{{ $lead->title }}</a></h2>
                    @if ($lead->published_at)
                        <time class="text-sm text-muted" datetime="{{ $lead->published_at->toIso8601String() }}">{{ $lead->published_at->locale('de')->isoFormat('LL') }}</time>
                    @endif
                    @if ($teaser = Excerpt::from(filled($lead->lead) ? $lead->lead : $lead->body, 280))
                        <p class="m-0 text-lg text-muted">{{ $teaser }}</p>
                    @endif
                </article>

                @if ($news->isNotEmpty())
                    <section class="flex flex-col gap-6" aria-labelledby="home-news">
                        <x-section-heading id="home-news" :level="2">Aktuelle News</x-section-heading>
                        <div class="grid gap-8 sm:grid-cols-2">
                            @foreach ($news as $article)
                                <x-article.card :article="$article" :heading-level="3" :show-lead="true" />
                            @endforeach
                        </div>
                        <p class="m-0"><a href="{{ ContentUrl::overview('magazine') }}">Alle Artikel im Magazin</a></p>
                    </section>
                @endif
            @endif
            </div>

            <aside class="flex flex-col gap-10" aria-label="Rezension, Fokus und Community">
                @if ($latestReview)
                    <section class="flex flex-col gap-4" aria-labelledby="home-review">
                        <x-section-heading id="home-review" :level="2">Neue Rezension</x-section-heading>
                        <x-article.card :article="$latestReview" :heading-level="3" :show-lead="true" />
                    </section>
                @endif
                @if ($latestFocus)
                    <section class="flex flex-col gap-4" aria-labelledby="home-focus">
                        <x-section-heading id="home-focus" :level="2">Im Fokus</x-section-heading>
                        <x-article.card :article="$latestFocus" :heading-level="3" :show-lead="true" />
                    </section>
                @endif
                @if ($community)
                    <section class="flex flex-col gap-3 rounded border border-line bg-surface p-5" aria-labelledby="home-community" data-test="community">
                        <x-section-heading id="home-community" :level="2">Community</x-section-heading>
                        <p class="m-0 text-muted">{{ Excerpt::from($community->body, 240) }}</p>
                        <p class="m-0"><a href="{{ ContentUrl::for($community) }}">Mehr zur Community</a></p>
                        <p class="m-0"><a data-test="community-forum" class="font-semibold" href="{{ route('forum.index', [], false) }}">Zum Forum</a></p>
                        @auth
                            <p class="m-0"><a data-test="community-profile" class="font-semibold" href="{{ auth()->user()->profileUrl() ?? route('account.show', [], false) }}">Zu deinem Profil</a></p>
                        @else
                            <p class="m-0 flex flex-wrap gap-x-4 gap-y-1 font-semibold">
                                <a data-test="community-register" href="{{ route('register', [], false) }}">Registrieren</a>
                                <a data-test="community-login" href="{{ route('login', [], false) }}">Anmelden</a>
                            </p>
                        @endauth
                        @if ($legacyUrl)
                            <p class="m-0"><a data-test="legacy-link" href="{{ $legacyUrl }}" rel="noopener">Zur archivierten alten Community-Seite</a></p>
                        @endif
                    </section>
                @endif
            </aside>
        </div>

    @if ($universes->isNotEmpty())
        <section class="mt-14 flex flex-col gap-8" aria-labelledby="home-series">
            <x-section-heading id="home-series" :level="2">Serien</x-section-heading>
            @foreach ($universes as $universe)
                <div class="flex flex-col gap-4">
                    <h3 class="m-0 text-xl">{{ $universe->name }}</h3>
                    <ul class="m-0 grid list-none gap-4 p-0 sm:grid-cols-2 nav:grid-cols-4">
                        @foreach ($universe->series as $series)
                            <li class="flex flex-col gap-2">
                                <div class="aspect-video overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                                    <x-media.cover :model="$series" :label="$series->title" />
                                </div>
                                <a href="{{ ContentUrl::for($series) }}" class="font-semibold">{{ $series->title }}</a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </section>
    @endif

    @if ($archiveSections->isNotEmpty())
        <section class="mt-14 flex flex-col gap-6" aria-labelledby="home-archive">
            <x-section-heading id="home-archive" :level="2">Archiv</x-section-heading>
            <ul class="m-0 grid list-none gap-4 p-0 sm:grid-cols-2 nav:grid-cols-3">
                @foreach ($archiveSections as $section)
                    <li class="flex flex-col gap-1 rounded border border-line bg-surface p-4">
                        <a href="{{ ContentUrl::for($section) }}" class="font-semibold">{{ $section->title }}</a>
                        @if (filled($section->description))
                            <span class="text-muted">{{ Excerpt::from($section->description, 120) }}</span>
                        @endif
                        <span class="text-sm text-muted">{{ $section->pages_count }} {{ $section->pages_count === 1 ? 'Beitrag' : 'Beiträge' }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.site>
