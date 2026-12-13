{{-- Ein Beitrag der Themenseite ($post mit author.media geladen). Der Inhalt ist mit ForumHtml gefiltertes HTML. --}}
<li id="beitrag-{{ $post->id }}" @class(['forum-post', 'forum-post-hidden' => $post->is_hidden]) data-test="post">
    <article class="flex flex-col gap-4">
        <header class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            @include('site.forum.partials.author', ['post' => $post])
            <span class="flex flex-wrap items-center gap-2 text-sm text-muted">
                @if ($post->is_hidden)
                    <span class="forum-badge" data-test="post-hidden">Ausgeblendet</span>
                @endif
                <a href="{{ $post->url() }}" class="text-muted" title="Link zu diesem Beitrag">
                    <time datetime="{{ $post->created_at->toIso8601String() }}">{{ $post->created_at->locale('de')->isoFormat('D. MMMM YYYY, HH:mm') }}</time>
                </a>
            </span>
        </header>
        @if (filled($post->subject))
            <h2 class="m-0 text-lg">{{ $post->subject }}</h2>
        @endif
        <div class="rich-text forum-body">{!! $post->body !!}</div>
        @if ($post->edited_at !== null)
            <p class="m-0 text-sm text-muted" data-test="post-edited">Bearbeitet am {{ $post->edited_at->locale('de')->isoFormat('D. MMMM YYYY, HH:mm') }}</p>
        @endif
    </article>
</li>
