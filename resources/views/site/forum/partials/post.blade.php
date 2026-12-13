{{-- Ein Beitrag der Themenseite ($post mit author.media und thread.forum geladen). Der Inhalt ist mit ForumHtml gefiltertes HTML.
     $number: laufende Nummer im Thema; $postCounts: sichtbare Beiträge je Autor.
     $canReply/$replyUrl: Zitieren führt zum Antwortformular; $deletable: nur der letzte Beitrag der letzten Seite kommt fürs Löschen in Frage.
     $moderates: Menü „Moderation“ und Auswahl zum Zusammenfügen; $firstPostId: der erste Beitrag des Themas.
     $reportedPostIds: Beiträge, die der Betrachter schon gemeldet hat. --}}
<li id="beitrag-{{ $post->id }}" @class(['forum-post', 'forum-post-hidden' => $post->is_hidden]) data-test="post">
    @include('site.forum.partials.author', [
        'post' => $post,
        'isThreadAuthor' => $post->author_id !== null && $post->author_id === $thread->author_id && ! $post->author_hidden && ! $thread->author_hidden,
        'postCount' => $post->author_id !== null ? ($postCounts[$post->author_id] ?? null) : null,
    ])
    <article class="forum-post-main" aria-labelledby="beitrag-{{ $post->id }}-nummer">
        <header class="forum-post-top">
            <span class="flex flex-wrap items-center gap-2">
                <time datetime="{{ $post->created_at->toIso8601String() }}">{{ \App\View\ForumFormat::full($post->created_at) }}</time>
                @if ($post->is_hidden)
                    <span class="forum-badge" data-test="post-hidden"><x-heroicon-s-eye-slash aria-hidden="true" class="size-3.5" />Ausgeblendet</span>
                @endif
            </span>
            <a id="beitrag-{{ $post->id }}-nummer" href="{{ $post->url() }}" class="forum-post-number" title="Link zu diesem Beitrag">
                <span class="sr-only">Beitrag</span>#{{ $number }}
            </a>
        </header>
        @if (filled($post->subject))
            <h2 class="m-0 text-lg">{{ $post->subject }}</h2>
        @endif
        <div class="rich-text forum-body">{!! $post->body !!}</div>
        @if ($post->edited_at !== null)
            <p class="forum-post-edited" data-test="post-edited">
                {{ $post->edited_by_id !== null && $post->edited_by_id !== $post->author_id ? 'Bearbeitet von der Moderation am' : 'Bearbeitet am' }}
                {{ \App\View\ForumFormat::full($post->edited_at) }}
            </p>
        @endif
        @php
            $canQuote = $canReply && ! $post->is_hidden;
            $canEdit = auth()->user()?->can('update', $post) ?? false;
            $canDelete = $deletable && $canEdit && auth()->user()->can('delete', $post);
            $canReport = auth()->user()?->can('report', $post) ?? false;
            $reported = $canReport && in_array($post->id, $reportedPostIds, true);
        @endphp
        @if ($canQuote || $canEdit || $canReport || $moderates)
            <footer class="forum-post-foot">
                @if ($reported)
                    <span class="inline-flex min-h-11 items-center gap-1 text-sm text-muted" data-test="post-reported"><x-heroicon-s-flag aria-hidden="true" class="size-4" />Gemeldet</span>
                @elseif ($canReport)
                    <livewire:forum.report-post :post="$post" :key="'report-post-'.$post->id" />
                @endif
                @if ($moderates)
                    <livewire:forum.thread-moderation :thread="$post->thread" :post="$post" :first="$post->id === $firstPostId" :key="'moderation-post-'.$post->id" />
                    <label class="forum-merge-select" hidden x-bind:hidden="! selecting">
                        <input type="checkbox" value="{{ $post->id }}" x-model.number="selected" data-merge-post>
                        Zum Zusammenfügen auswählen
                    </label>
                @endif
                @if ($canDelete)
                    <form method="POST" action="{{ route('forum.posts.destroy', $post, false) }}" onsubmit="return confirm('Diesen Beitrag wirklich löschen?')" class="m-0">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="button-ghost" data-test="post-delete"><x-heroicon-o-trash aria-hidden="true" class="size-5" />Löschen</button>
                    </form>
                @endif
                @if ($canEdit)
                    <a href="{{ route('forum.posts.edit', $post, false) }}" class="button-ghost" data-test="post-edit"><x-heroicon-o-pencil-square aria-hidden="true" class="size-5" />Bearbeiten</a>
                @endif
                @if ($canQuote)
                    <a href="{{ $replyUrl }}{{ str_contains($replyUrl, '?') ? '&' : '?' }}zitat={{ $post->id }}#antworten" class="button-ghost" data-test="post-quote"><x-heroicon-o-chat-bubble-bottom-center-text aria-hidden="true" class="size-5" />Zitieren</a>
                @endif
            </footer>
        @endif
    </article>
</li>
