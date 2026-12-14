{{-- Eine Zeile der Themenliste: $thread (author, lastPost.author.media geladen, poll_exists per withExists), $unread. --}}
@php
    $last = $thread->lastPost;
    $profileUrl = $thread->authorProfileUrl();
    $perPage = (int) config('stvc.forum.posts_per_page');
    $pages = max(1, (int) ceil($thread->posts_count / max(1, $perPage)));
    $pageLinks = $pages <= 4 ? range(2, max(2, $pages)) : [2, 3, null, $pages];
@endphp
<li @class(['forum-thread', 'is-new' => $unread, 'is-pinned' => $thread->is_pinned]) data-test="thread-row">
    <span class="forum-status" @if ($unread) title="Neue Beiträge" @endif>
        @if ($thread->is_closed)
            <x-heroicon-o-lock-closed aria-hidden="true" />
        @elseif ($unread)
            <x-heroicon-s-chat-bubble-left-right aria-hidden="true" />
        @else
            <x-heroicon-o-chat-bubble-left-right aria-hidden="true" />
        @endif
    </span>
    <div class="min-w-0">
        <h2 class="forum-thread-title">
            <a href="{{ $thread->url() }}">{{ $thread->title }}</a>
        </h2>
        <p class="forum-thread-meta">
            @if ($thread->is_pinned)
                <span class="forum-badge" data-test="thread-pinned"><x-heroicon-s-bookmark aria-hidden="true" class="size-3.5" />Angepinnt</span>
            @endif
            @if ($thread->is_closed)
                <span class="forum-badge" data-test="thread-closed"><x-heroicon-s-lock-closed aria-hidden="true" class="size-3.5" />Geschlossen</span>
            @endif
            @if ($thread->poll_exists ?? false)
                <span class="forum-badge" data-test="thread-poll"><x-heroicon-s-chart-bar aria-hidden="true" class="size-3.5" />Umfrage</span>
            @endif
            @if ($unread)
                <span class="forum-badge forum-badge-new" data-test="thread-unread">neu</span>
            @endif
            <span>
                von <x-forum.author-name :url="$profileUrl" :label="$thread->authorLabel()" /><x-forum.when :time="$thread->created_at" prefix=", " />
            </span>
            @if ($pages > 1)
                <span class="forum-pages" aria-label="Seiten">
                    <a href="{{ $thread->url() }}">1</a>
                    @foreach ($pageLinks as $page)
                        @if ($page === null)
                            <span aria-hidden="true">…</span>
                        @else
                            <a href="{{ $thread->url($page) }}">{{ $page }}</a>
                        @endif
                    @endforeach
                </span>
            @endif
        </p>
    </div>
    <dl class="forum-thread-figures">
        <div><dt>Antworten</dt><dd data-test="thread-replies">{{ number_format(max(0, $thread->posts_count - 1), 0, ',', '.') }}</dd></div>
        <div><dt>Aufrufe</dt><dd data-test="thread-views">{{ number_format($thread->views, 0, ',', '.') }}</dd></div>
    </dl>
    <div class="forum-thread-last">
        @if ($last !== null)
            <x-forum.avatar :user="$last->authorProfileUrl() !== null ? $last->author : null" :label="$last->authorLabel()" :size="36" />
            <span class="flex min-w-0 flex-col">
                <span class="truncate">{{ $last->authorLabel() }}</span>
                <a href="{{ $last->url() }}" title="Letzter Beitrag, {{ \App\View\ForumFormat::full($last->created_at) }}">
                    <span class="sr-only">Letzter Beitrag,</span>
                    <time datetime="{{ $last->created_at->toIso8601String() }}">{{ \App\View\ForumFormat::when($last->created_at) }}</time>
                </a>
            </span>
        @else
            <span class="text-muted">Noch keine Beiträge</span>
        @endif
    </div>
</li>
