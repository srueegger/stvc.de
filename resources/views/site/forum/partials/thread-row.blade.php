{{-- Eine Zeile der Themenliste: $thread (author, lastPost.author geladen), $unread. --}}
@php
    $last = $thread->lastPost;
    $profileUrl = $thread->authorProfileUrl();
@endphp
<li class="forum-row" data-test="thread-row">
    <div class="flex min-w-0 flex-col gap-1">
        <h2 class="m-0 flex flex-wrap items-center gap-2 text-lg">
            @if ($thread->is_pinned)
                <span class="forum-badge" data-test="thread-pinned">Angepinnt</span>
            @endif
            @if ($thread->is_closed)
                <span class="forum-badge" data-test="thread-closed">Geschlossen</span>
            @endif
            <a href="{{ $thread->url() }}">{{ $thread->title }}</a>
            @if ($unread)
                <span class="forum-badge forum-badge-new" data-test="thread-unread">neu</span>
            @endif
        </h2>
        <p class="m-0 text-sm text-muted">
            von
            @if ($profileUrl !== null)
                <a href="{{ $profileUrl }}">{{ $thread->authorLabel() }}</a>
            @else
                {{ $thread->authorLabel() }}
            @endif
        </p>
    </div>
    <dl class="forum-stats">
        <div><dt>Antworten</dt><dd data-test="thread-replies">{{ number_format(max(0, $thread->posts_count - 1), 0, ',', '.') }}</dd></div>
        <div><dt>Aufrufe</dt><dd data-test="thread-views">{{ number_format($thread->views, 0, ',', '.') }}</dd></div>
    </dl>
    <div class="forum-last text-sm">
        @if ($last !== null)
            <a href="{{ $last->url() }}" class="font-semibold">Letzter Beitrag</a>
            <span class="text-muted">
                von {{ $last->authorLabel() }},
                <time datetime="{{ $last->created_at->toIso8601String() }}">{{ $last->created_at->locale('de')->isoFormat('D. MMM YYYY, HH:mm') }}</time>
            </span>
        @else
            <span class="text-muted">Noch keine Beiträge</span>
        @endif
    </div>
</li>
