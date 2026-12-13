<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="forum-head">
            <div class="flex min-w-0 flex-col gap-1">
                <h1 class="m-0 text-4xl nav:text-5xl">Forum</h1>
                <p class="m-0 text-muted">Diskussionen rund um Star Trek und alles, was die Crew sonst bewegt.</p>
            </div>
            <div class="forum-toolbar">
                <form role="search" aria-label="Forum durchsuchen" method="get" action="{{ route('forum.search', [], false) }}" class="forum-search">
                    <label for="forum-index-search" class="sr-only">Forum durchsuchen</label>
                    <input id="forum-index-search" type="search" name="q" class="field min-w-0" placeholder="Forum durchsuchen" autocomplete="off" maxlength="{{ \App\Search\GroupedSearch::MAX_LENGTH }}">
                    <button type="submit" class="forum-search-button" title="Suchen">
                        <x-heroicon-o-magnifying-glass aria-hidden="true" class="size-5" />
                        <span class="sr-only">Suchen</span>
                    </button>
                </form>
                @if (auth()->user()?->isVerifiedMember())
                    <a href="{{ route('forum.subscriptions', [], false) }}" class="button-ghost" data-test="forum-subscriptions">
                        <x-heroicon-o-bookmark aria-hidden="true" class="size-5" />
                        Meine Abos
                    </a>
                    <form method="POST" action="{{ route('forum.read-all', [], false) }}" class="m-0">
                        @csrf
                        <button type="submit" class="button-ghost" data-test="forum-read-all">
                            <x-heroicon-o-check-circle aria-hidden="true" class="size-5" />
                            Alle als gelesen markieren
                        </button>
                    </form>
                @endif
            </div>
        </header>

        @if ($categories->isEmpty())
            <x-empty-state>Noch keine Foren.</x-empty-state>
        @endif

        @foreach ($categories as $category)
            <details class="forum-category" open data-test="forum-category">
                <summary class="forum-category-head">
                    <h2 id="forum-category-{{ $category->id }}" class="m-0">{{ $category->name }}</h2>
                    <x-heroicon-m-chevron-up aria-hidden="true" class="forum-category-chevron" />
                </summary>
                @if (filled($category->description))
                    <p class="forum-category-text">{{ $category->description }}</p>
                @endif

                <ul class="m-0 list-none p-0" aria-labelledby="forum-category-{{ $category->id }}">
                    @foreach ($category->forums as $forum)
                        @php($new = isset($unread[$forum->id]))
                        @php($restricted = $forum->access !== \App\Forum\ForumAccess::All)
                        <li @class(['forum-entry', 'is-new' => $new]) data-test="forum-row">
                            <span class="forum-status" @if ($new) title="Neue Beiträge" @endif>
                                @if ($restricted)
                                    <x-heroicon-o-lock-closed aria-hidden="true" />
                                @elseif ($new)
                                    <x-heroicon-s-folder-open aria-hidden="true" />
                                @else
                                    <x-heroicon-o-folder aria-hidden="true" />
                                @endif
                            </span>
                            <div class="forum-entry-main">
                                <h3 class="forum-entry-title">
                                    <a href="{{ route('forum.show', $forum, false) }}">{{ $forum->name }}</a>
                                    @if ($new)
                                        <span class="forum-badge forum-badge-new" data-test="forum-unread">neu</span>
                                    @endif
                                    @if ($restricted)
                                        <span class="forum-badge">{{ $forum->access === \App\Forum\ForumAccess::Admins ? 'Nur Admins' : 'Nur Moderation' }}</span>
                                    @endif
                                </h3>
                                @if (filled($forum->description))
                                    <p class="forum-entry-text">{{ $forum->description }}</p>
                                @endif
                                <dl class="forum-figures">
                                    <div><dt>Themen</dt><dd>{{ \App\View\ForumFormat::count($forum->threads_count) }}</dd></div>
                                    <div><dt>Beiträge</dt><dd>{{ \App\View\ForumFormat::count($forum->posts_count) }}</dd></div>
                                </dl>
                            </div>
                            <ul class="forum-latest" aria-label="Neueste Themen in {{ $forum->name }}">
                                @forelse ($latest[$forum->id] ?? [] as $recent)
                                    @php($last = $recent->lastPost)
                                    <li>
                                        <x-forum.avatar :user="$last?->authorProfileUrl() !== null ? $last->author : null" :label="$last?->authorLabel() ?? ''" :size="36" />
                                        <span class="min-w-0">
                                            <a href="{{ $last?->url() ?? $recent->url() }}" class="forum-latest-title">{{ $recent->title }}</a>
                                            @if ($last !== null)
                                                <span class="forum-latest-meta">
                                                    {{ $last->authorLabel() }},
                                                    <time datetime="{{ $last->created_at->toIso8601String() }}" title="{{ \App\View\ForumFormat::full($last->created_at) }}">{{ \App\View\ForumFormat::when($last->created_at) }}</time>
                                                </span>
                                            @endif
                                        </span>
                                    </li>
                                @empty
                                    <li class="text-sm text-muted">Noch keine Beiträge</li>
                                @endforelse
                            </ul>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endforeach
    </div>
</x-layouts.community>
