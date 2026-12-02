@php
    $cover = $author->is_public_profile ? $author->getFirstMedia('cover') : null;
@endphp
<x-layouts.site :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-4 sm:flex-row sm:items-start">
            @if ($cover !== null)
                <div class="size-32 shrink-0 overflow-hidden rounded bg-raised [&_img]:h-full [&_img]:w-full [&_img]:object-cover">
                    <x-media.image :media="$cover" :alt="$author->name" sizes="8rem" />
                </div>
            @endif
            <div class="flex flex-col gap-3">
                <h1 class="m-0 text-4xl nav:text-5xl">{{ $author->name }}</h1>
                @if ($author->is_public_profile)
                    <x-rich-text :html="$author->bio" />
                @endif
            </div>
        </header>

        <section class="flex flex-col gap-4" aria-labelledby="author-articles">
            <h2 id="author-articles" class="m-0 text-2xl">Artikel</h2>
            @if ($articles->isEmpty())
                <x-empty-state>Noch keine Artikel.</x-empty-state>
            @else
                <div class="grid gap-6 sm:grid-cols-2 nav:grid-cols-3" data-test="author-articles">
                    @foreach ($articles as $article)
                        <x-article.card :article="$article" :heading-level="3" />
                    @endforeach
                </div>
                {{ $articles->links() }}
            @endif
        </section>
    </div>
</x-layouts.site>
