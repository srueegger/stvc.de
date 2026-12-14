{{-- Alle Umfragen eines Mitglieds, neueste zuerst; die erste ist die aktuelle, alle anderen sind archiviert. --}}
<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 break-words text-4xl nav:text-5xl">Umfragen von {{ $owner->name }}</h1>
            <p class="m-0"><a href="{{ $owner->profileUrl() }}" class="font-semibold">Zurück zum Profil</a></p>
        </header>

        @if ($polls->isEmpty())
            <x-empty-state>{{ $owner->name }} hat noch keine Umfrage gestellt.</x-empty-state>
        @else
            <section class="forum-panel" aria-labelledby="poll-archive-heading">
                <h2 id="poll-archive-heading" class="forum-panel-head">
                    <x-heroicon-o-archive-box aria-hidden="true" class="size-6" />
                    {{ \App\View\ForumFormat::count($polls->total()) }} {{ $polls->total() === 1 ? 'Umfrage' : 'Umfragen' }}
                </h2>
                <ul class="poll-list" data-test="poll-archive-list">
                    @foreach ($polls as $poll)
                        <li class="poll-row poll-row-plain" data-test="poll-row">
                            <div class="poll-row-main">
                                <p class="poll-row-title">
                                    <a href="{{ $poll->url() }}" data-test="poll-row-title">{{ $poll->title }}</a>
                                    @if ($poll->id === $currentId)
                                        <span class="forum-badge forum-badge-author" data-test="poll-current">Aktuell</span>
                                    @else
                                        <span class="forum-badge" data-test="poll-archived">Archiviert</span>
                                    @endif
                                </p>
                                <p class="poll-row-meta">
                                    <time datetime="{{ $poll->created_at->toIso8601String() }}" title="{{ \App\View\ForumFormat::full($poll->created_at) }}">{{ \App\View\ForumFormat::when($poll->created_at) }}</time>
                                </p>
                            </div>
                            <p class="poll-row-counts">
                                <span class="inline-flex items-center gap-1"><x-heroicon-o-chart-bar aria-hidden="true" class="size-5" />{{ \App\View\ForumFormat::count($poll->votes_count) }}<span class="sr-only"> {{ $poll->votes_count === 1 ? 'Stimme' : 'Stimmen' }}</span></span>
                                <span class="inline-flex items-center gap-1"><x-heroicon-o-chat-bubble-left-right aria-hidden="true" class="size-5" />{{ \App\View\ForumFormat::count($poll->comments_count) }}<span class="sr-only"> {{ $poll->comments_count === 1 ? 'Kommentar' : 'Kommentare' }}</span></span>
                            </p>
                        </li>
                    @endforeach
                </ul>
            </section>
            {{ $polls->links() }}
        @endif
    </div>
</x-layouts.community>
