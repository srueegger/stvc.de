<x-layouts.community :meta="$meta">
    @if ($moderates)
        @include('site.forum.partials.editor-assets')
    @endif
    {{-- Moderationsmodus: ausgewählte Beiträge zum Zusammenfügen (nur für Moderatoren). --}}
    <div class="flex flex-col gap-8" @if ($moderates) x-data="{ selecting: false, selected: [] }" @endif>
        <header class="forum-thread-head">
            <div class="flex min-w-0 flex-col gap-2">
                <h1 class="m-0 text-3xl nav:text-4xl [overflow-wrap:anywhere]">{{ $thread->title }}</h1>
                @if (filled($thread->description))
                    <p class="m-0 max-w-[65ch] text-muted">{{ $thread->description }}</p>
                @endif
                <p class="forum-thread-meta m-0">
                    @if ($thread->is_pinned)
                        <span class="forum-badge"><x-heroicon-s-bookmark aria-hidden="true" class="size-3.5" />Angepinnt</span>
                    @endif
                    @if ($thread->is_closed)
                        <span class="forum-badge"><x-heroicon-s-lock-closed aria-hidden="true" class="size-3.5" />Geschlossen</span>
                    @endif
                    <span>{{ number_format(max(0, $thread->posts_count - 1), 0, ',', '.') }} Antworten</span>
                    <span>{{ number_format($thread->views, 0, ',', '.') }} Aufrufe</span>
                </p>
            </div>
            <div class="forum-actions">
                @if ($subscribed !== null)
                    <form method="POST" action="{{ route('forum.subscribe', $thread, false) }}" class="m-0">
                        @csrf
                        @if ($subscribed)
                            @method('DELETE')
                            <button type="submit" class="button-ghost" data-test="thread-unsubscribe" title="Abo beenden">
                                <x-heroicon-s-bookmark aria-hidden="true" class="size-5 text-accent" />
                                Abonniert<span class="sr-only">, Abo beenden</span>
                            </button>
                        @else
                            <button type="submit" class="button-ghost" data-test="thread-subscribe">
                                <x-heroicon-o-bookmark aria-hidden="true" class="size-5" />
                                Abonnieren
                            </button>
                        @endif
                    </form>
                @endif
                @if ($canReply)
                    <a href="{{ $replyUrl }}#antworten" class="button-primary gap-2" data-test="thread-reply">
                        <x-heroicon-m-arrow-uturn-left aria-hidden="true" class="size-5" />
                        Antworten
                    </a>
                @endif
            </div>
            @if ($moderates)
                <div class="w-full">
                    <livewire:forum.thread-moderation :thread="$thread" :key="'moderation-thread-'.$thread->id" />
                </div>
            @endif
        </header>

        @if ($poll !== null)
            <livewire:community.poll-box :poll="$poll" :key="'poll-'.$poll->id" />
        @endif

        @if ($posts->isEmpty())
            <x-empty-state>Dieses Thema enthält keine Beiträge.</x-empty-state>
        @else
            {{ $posts->links() }}
            <ol class="m-0 flex list-none flex-col gap-6 p-0" data-test="post-list">
                @foreach ($posts as $post)
                    @include('site.forum.partials.post', ['post' => $post, 'number' => $posts->firstItem() + $loop->index, 'deletable' => $loop->last && $posts->onLastPage()])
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
