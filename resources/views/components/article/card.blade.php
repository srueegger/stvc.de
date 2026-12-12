@props([
    'article',
    'headingLevel' => 3,
    'showLead' => true,
])
@php
    use App\Routing\ContentUrl;
    use App\View\Excerpt;

    /** @var \App\Models\Article $article */
    $tag = 'h'.max(2, min(6, (int) $headingLevel));
    $kicker = $article->type->label();
    $teaser = $showLead ? Excerpt::from(filled($article->lead) ? $article->lead : $article->body, 140) : null;
@endphp
<article {{ $attributes->class('flex flex-col gap-3') }}>
    <div class="aspect-video overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
        <x-media.cover :model="$article" :label="$kicker" :alt="$article->title" sizes="(min-width: 760px) 24rem, 100vw" />
    </div>
    <p class="m-0 font-display text-sm font-semibold tracking-widest text-kicker uppercase">{{ $kicker }}</p>
    <{{ $tag }} class="m-0 text-xl leading-snug"><a href="{{ ContentUrl::for($article) }}">{{ $article->title }}</a></{{ $tag }}>
    @if ($article->published_at)
        <time class="text-sm text-muted" datetime="{{ $article->published_at->toIso8601String() }}">{{ $article->published_at->locale('de')->isoFormat('LL') }}</time>
    @endif
    @if ($teaser)
        <p class="m-0 text-muted">{{ $teaser }}</p>
    @endif
</article>
