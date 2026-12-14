{{-- Community-Umfragen: je Mitglied die aktuelle (neueste) Umfrage, neueste zuerst. $polls (Seite), $canCreate, $next, $viewer. --}}
<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="forum-head">
            <div class="flex min-w-0 flex-col gap-1">
                <h1 class="m-0 text-4xl nav:text-5xl">Umfragen</h1>
                <p class="forum-context m-0">
                    <x-heroicon-o-chart-bar aria-hidden="true" class="size-5" />
                    <span>Die aktuelle Umfrage jedes Mitglieds</span>
                </p>
            </div>
            <div class="flex flex-col items-start gap-1 nav:items-end" data-test="poll-create-box">
                @if ($canCreate)
                    <a href="{{ route('polls.create', [], false) }}" class="button-primary gap-2" data-test="poll-create">
                        <x-heroicon-m-plus aria-hidden="true" class="size-5" />
                        Neue Umfrage
                    </a>
                @elseif ($next !== null)
                    <p class="m-0 text-muted" data-test="poll-next">Deine nächste Umfrage ab {{ app(\App\Community\Polls\CommunityPolls::class)->when($next) }}</p>
                @elseif ($viewer === null)
                    <p class="m-0 text-muted"><a href="{{ route('login', [], false) }}" class="font-semibold">Melde dich an</a>, um selbst eine Umfrage zu stellen.</p>
                @endif
            </div>
        </header>

        @if ($polls->isEmpty())
            <x-empty-state>Noch keine Umfragen.</x-empty-state>
        @else
            <section class="forum-panel" aria-labelledby="poll-list-heading">
                <h2 id="poll-list-heading" class="forum-panel-head">
                    <x-heroicon-o-chart-bar aria-hidden="true" class="size-6" />
                    {{ \App\View\ForumFormat::count($polls->total()) }} {{ $polls->total() === 1 ? 'Umfrage' : 'Umfragen' }}
                </h2>
                <ul class="poll-list" data-test="poll-list">
                    @foreach ($polls as $poll)
                        <li class="poll-row" data-test="poll-row">
                            <x-forum.avatar :user="$poll->author" :label="$poll->authorLabel()" :size="40" />
                            <div class="poll-row-main">
                                <p class="poll-row-title"><a href="{{ $poll->url() }}" data-test="poll-row-title">{{ $poll->title }}</a></p>
                                <p class="poll-row-meta">
                                    <span>von <x-forum.author-name :url="$poll->authorProfileUrl()" :label="$poll->authorLabel()" /></span>
                                    <span aria-hidden="true">·</span>
                                    <time datetime="{{ $poll->created_at->toIso8601String() }}" title="{{ \App\View\ForumFormat::full($poll->created_at) }}">{{ \App\View\ForumFormat::when($poll->created_at) }}</time>
                                </p>
                            </div>
                            <p class="poll-row-counts">
                                <span class="inline-flex items-center gap-1" data-test="poll-row-votes"><x-heroicon-o-chart-bar aria-hidden="true" class="size-5" />{{ \App\View\ForumFormat::count($poll->votes_count) }}<span class="sr-only"> {{ $poll->votes_count === 1 ? 'Stimme' : 'Stimmen' }}</span></span>
                                <span class="inline-flex items-center gap-1" data-test="poll-row-comments"><x-heroicon-o-chat-bubble-left-right aria-hidden="true" class="size-5" />{{ \App\View\ForumFormat::count($poll->comments_count) }}<span class="sr-only"> {{ $poll->comments_count === 1 ? 'Kommentar' : 'Kommentare' }}</span></span>
                            </p>
                        </li>
                    @endforeach
                </ul>
            </section>
            {{ $polls->links() }}
        @endif
    </div>
</x-layouts.community>
