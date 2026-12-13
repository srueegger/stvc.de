<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">{{ $forum->name }}</h1>
            @if (filled($forum->description))
                <p class="m-0 text-muted">{{ $forum->description }}</p>
            @endif
        </header>

        @if ($threads->isEmpty())
            <x-empty-state>In diesem Forum gibt es noch keine Themen.</x-empty-state>
        @else
            <ul class="forum-list m-0 list-none p-0" data-test="thread-list">
                @foreach ($threads as $thread)
                    @include('site.forum.partials.thread-row', ['thread' => $thread, 'unread' => isset($unread[$thread->id])])
                @endforeach
            </ul>
            {{ $threads->links() }}
        @endif
    </div>
</x-layouts.community>
