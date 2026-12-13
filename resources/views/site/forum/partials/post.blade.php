{{-- Ein Beitrag der Themenseite ($post mit author.media und thread.forum geladen). Der Inhalt ist mit ForumHtml gefiltertes HTML.
     $canReply/$replyUrl: Zitieren führt zum Antwortformular; $deletable: nur der letzte Beitrag der letzten Seite kommt fürs Löschen in Frage.
     $moderates: Menü „Moderation“ und Auswahl zum Zusammenfügen; $firstPostId: der erste Beitrag des Themas.
     $reportedPostIds: Beiträge, die der Betrachter schon gemeldet hat. --}}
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
            <p class="m-0 text-sm text-muted" data-test="post-edited">
                {{ $post->edited_by_id !== null && $post->edited_by_id !== $post->author_id ? 'Bearbeitet von der Moderation am' : 'Bearbeitet am' }}
                {{ $post->edited_at->locale('de')->isoFormat('D. MMMM YYYY, HH:mm') }}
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
            <footer class="flex flex-wrap items-center gap-2">
                @if ($canQuote)
                    <a href="{{ $replyUrl }}{{ str_contains($replyUrl, '?') ? '&' : '?' }}zitat={{ $post->id }}#antworten" class="button-ghost" data-test="post-quote">Zitieren</a>
                @endif
                @if ($canEdit)
                    <a href="{{ route('forum.posts.edit', $post, false) }}" class="button-ghost" data-test="post-edit">Bearbeiten</a>
                @endif
                @if ($canDelete)
                    <form method="POST" action="{{ route('forum.posts.destroy', $post, false) }}" onsubmit="return confirm('Diesen Beitrag wirklich löschen?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="button-ghost" data-test="post-delete">Löschen</button>
                    </form>
                @endif
                @if ($reported)
                    <span class="text-sm text-muted" data-test="post-reported">Gemeldet</span>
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
            </footer>
        @endif
    </article>
</li>
