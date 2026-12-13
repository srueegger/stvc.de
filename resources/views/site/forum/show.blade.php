<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="forum-head">
            <div class="flex min-w-0 flex-col gap-1">
                <h1 class="m-0 text-4xl nav:text-5xl">{{ $forum->name }}</h1>
                @if (filled($forum->description))
                    <p class="m-0 max-w-[65ch] text-muted">{{ $forum->description }}</p>
                @endif
            </div>
            @can('createThread', $forum)
                <div class="forum-toolbar">
                    <a href="{{ route('forum.threads.create', $forum, false) }}" class="button-primary gap-2" data-test="new-thread">
                        <x-heroicon-m-plus aria-hidden="true" class="size-5" />
                        Neues Thema
                    </a>
                </div>
            @endcan
        </header>

        @if ($threads->isEmpty())
            <x-empty-state>In diesem Forum gibt es noch keine Themen.</x-empty-state>
        @else
            <ul class="forum-threads" data-test="thread-list">
                @foreach ($threads as $thread)
                    @include('site.forum.partials.thread-row', ['thread' => $thread, 'unread' => isset($unread[$thread->id])])
                @endforeach
            </ul>
            {{ $threads->links() }}
        @endif
    </div>
</x-layouts.community>
