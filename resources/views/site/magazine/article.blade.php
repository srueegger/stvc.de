{{--
    Datenvertrag (App\View\ArticlePage::data): article (Article, Relationen geladen; darf unveröffentlicht sein),
    meta (PageMeta), preview (bool), authors (Collection von {name, url|null}), tags, linkedSeries, parts
    (veröffentlichte Teile der Artikelserie), latestNews (5), reviewSubject (?ReviewSubject), typeUrl.
--}}
@php
    use App\Routing\ContentUrl;

    $dateLabel = $article->published_at?->locale('de')->isoFormat('D. MMMM YYYY');
    $kicker = filled($article->kicker) ? $article->kicker : $article->type->label();
    $sourceIsLink = filled($article->source_url) && preg_match('#^https?://\S+$#i', (string) $article->source_url) === 1;
    $sourceLabel = filled($article->source_name) ? $article->source_name : ($sourceIsLink ? $article->source_url : null);
@endphp
<x-layouts.site :meta="$meta" :referrer="$preview ? 'no-referrer' : null">
    @if ($preview)
        <p role="status" class="mb-6 rounded border border-line bg-raised p-3 font-semibold" data-test="preview-note">Vorschau – Status: {{ $article->status->label() }}</p>
    @endif

    <div class="grid gap-10 nav:grid-cols-[minmax(0,1fr)_18rem]">
        <article class="flex min-w-0 flex-col gap-6">
            <header class="flex min-w-0 flex-col gap-4">
                <p class="m-0 font-display text-sm font-semibold tracking-widest text-kicker uppercase">{{ $kicker }}</p>
                <h1 class="m-0 text-4xl [overflow-wrap:anywhere] nav:text-5xl">{{ $article->title }}</h1>
                @if (filled($article->lead))
                    <p class="m-0 text-lg [overflow-wrap:anywhere]">{!! nl2br(e($article->lead)) !!}</p>
                @endif
                <p class="m-0 flex flex-wrap gap-x-3 gap-y-1 text-sm text-muted">
                    @if ($authors->isNotEmpty())
                        <span>Von
                            @foreach ($authors as $author)
                                @if ($author['url'] !== null)<a href="{{ $author['url'] }}" class="underline">{{ $author['name'] }}</a>@else{{ $author['name'] }}@endif{{ $loop->last ? '' : ', ' }}
                            @endforeach
                        </span>
                    @endif
                    @if ($dateLabel !== null)
                        <time datetime="{{ $article->published_at->format('Y-m-d') }}">{{ $dateLabel }}</time>
                    @endif
                </p>
            </header>

            <div class="aspect-video overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                <x-media.cover :model="$article" :label="$article->title" conversion="hero" sizes="(min-width: 760px) 44rem, 100vw" :eager="true" />
            </div>

            @if (filled($article->body))
                <x-rich-text :html="$article->body" />
            @endif

            @if ($sourceLabel !== null)
                <p class="m-0 text-sm text-muted" data-test="source">Quelle:
                    @if ($sourceIsLink)
                        <a href="{{ $article->source_url }}" rel="noopener nofollow" class="underline">{{ $sourceLabel }}</a>
                    @else
                        {{ $sourceLabel }}
                    @endif
                </p>
            @endif

            @if ($reviewSubject !== null)
                <x-review.box :subject="$reviewSubject" />
            @endif

            @if ($linkedSeries->isNotEmpty() || $tags->isNotEmpty())
                <div class="flex flex-col gap-3 text-sm">
                    @if ($linkedSeries->isNotEmpty())
                        <p class="m-0 flex flex-wrap gap-x-3 gap-y-1">
                            <span class="text-muted">Serien:</span>
                            @foreach ($linkedSeries as $item)
                                <a href="{{ ContentUrl::for($item) }}" class="underline">{{ $item->title }}</a>
                            @endforeach
                        </p>
                    @endif
                    @if ($tags->isNotEmpty())
                        <p class="m-0 flex flex-wrap gap-x-3 gap-y-1">
                            <span class="text-muted">Themen:</span>
                            @foreach ($tags as $tag)
                                <a href="{{ ContentUrl::magazine(tag: $tag) }}" class="underline">{{ $tag->name }}</a>
                            @endforeach
                        </p>
                    @endif
                </div>
            @endif

            @if ($article->articleSeries !== null && $parts->isNotEmpty())
                <section class="flex flex-col gap-3" aria-labelledby="article-series" data-test="article-series">
                    <x-section-heading id="article-series" :level="2">{{ $article->articleSeries->title }}</x-section-heading>
                    <ol class="m-0 flex list-none flex-col gap-1 p-0">
                        @foreach ($parts as $part)
                            <li>
                                @if ($part->is($article))
                                    <span aria-current="page" class="font-semibold">{{ $part->part_number !== null ? 'Teil '.$part->part_number.': ' : '' }}{{ $part->title }}</span>
                                @else
                                    <a href="{{ ContentUrl::for($part) }}">{{ $part->part_number !== null ? 'Teil '.$part->part_number.': ' : '' }}{{ $part->title }}</a>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif
        </article>

        <aside class="flex min-w-0 flex-col gap-4" aria-labelledby="latest-news">
            <x-section-heading id="latest-news" :level="2">Aktuelle News</x-section-heading>
            @if ($latestNews->isEmpty())
                <p class="m-0 text-muted">Noch keine weiteren News.</p>
            @else
                <ul class="m-0 flex list-none flex-col gap-3 p-0">
                    @foreach ($latestNews as $news)
                        <li class="flex min-w-0 flex-col gap-1">
                            <a href="{{ ContentUrl::for($news) }}" class="font-semibold [overflow-wrap:anywhere]">{{ $news->title }}</a>
                            @if ($news->published_at)
                                <time class="text-sm text-muted" datetime="{{ $news->published_at->format('Y-m-d') }}">{{ $news->published_at->locale('de')->isoFormat('D. MMMM YYYY') }}</time>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </aside>
    </div>
</x-layouts.site>
