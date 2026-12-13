<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-3xl nav:text-4xl">{{ $thread->title }}</h1>
            @if (filled($thread->description))
                <p class="m-0 text-muted">{{ $thread->description }}</p>
            @endif
            @if ($thread->is_pinned || $thread->is_closed)
                <p class="m-0 flex flex-wrap gap-2">
                    @if ($thread->is_pinned)
                        <span class="forum-badge">Angepinnt</span>
                    @endif
                    @if ($thread->is_closed)
                        <span class="forum-badge">Geschlossen</span>
                    @endif
                </p>
            @endif
        </header>

        @if ($posts->isEmpty())
            <x-empty-state>Dieses Thema enthält keine Beiträge.</x-empty-state>
        @else
            {{ $posts->links() }}
            <ol class="m-0 flex list-none flex-col gap-6 p-0" data-test="post-list">
                @foreach ($posts as $post)
                    @include('site.forum.partials.post', ['post' => $post])
                @endforeach
            </ol>
            {{ $posts->links() }}
        @endif
    </div>
</x-layouts.community>
