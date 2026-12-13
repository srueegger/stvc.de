<x-layouts.community :meta="$meta">
    @if ($moderates)
        @include('site.forum.partials.editor-assets')
    @endif
    {{-- Moderationsmodus: ausgewählte Beiträge zum Zusammenfügen (nur für Moderatoren). --}}
    <div class="flex flex-col gap-8" @if ($moderates) x-data="{ selecting: false, selected: [] }" @endif>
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
            @if ($subscribed !== null)
                <form method="POST" action="{{ route('forum.subscribe', $thread, false) }}" class="m-0 mt-2">
                    @csrf
                    @if ($subscribed)
                        @method('DELETE')
                        <button type="submit" class="button-ghost" data-test="thread-unsubscribe">Abo beenden</button>
                    @else
                        <button type="submit" class="button-ghost" data-test="thread-subscribe">Abonnieren</button>
                    @endif
                </form>
            @endif
            @if ($moderates)
                <livewire:forum.thread-moderation :thread="$thread" :key="'moderation-thread-'.$thread->id" />
            @endif
        </header>

        @if ($posts->isEmpty())
            <x-empty-state>Dieses Thema enthält keine Beiträge.</x-empty-state>
        @else
            {{ $posts->links() }}
            <ol class="m-0 flex list-none flex-col gap-6 p-0" data-test="post-list">
                @foreach ($posts as $post)
                    @include('site.forum.partials.post', ['post' => $post, 'deletable' => $loop->last && $posts->onLastPage()])
                @endforeach
            </ol>
            {{ $posts->links() }}
        @endif

        @if ($showReplyForm)
            @include('site.forum.partials.editor-assets')
            <livewire:forum.reply-form :thread="$thread" :quote="$quote" />
        @elseif ($canReply)
            <p class="m-0"><a href="{{ $replyUrl }}#antworten" class="font-semibold" data-test="reply-link">Antworten auf der letzten Seite</a></p>
        @elseif ($thread->is_closed)
            <p class="m-0 text-muted" data-test="thread-closed">Dieses Thema ist geschlossen. Antworten ist nicht mehr möglich.</p>
        @elseif (auth()->guest())
            <p class="m-0 text-muted" data-test="reply-login"><a href="{{ route('login', [], false) }}" class="font-semibold">Melde dich an</a>, um zu antworten.</p>
        @endif
    </div>
</x-layouts.community>
