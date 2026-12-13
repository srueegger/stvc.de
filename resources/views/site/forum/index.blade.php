<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-10">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">Forum</h1>
            <form role="search" aria-label="Forum durchsuchen" method="get" action="{{ route('forum.search', [], false) }}" class="mt-2 flex max-w-xl flex-col gap-1">
                <label for="forum-index-search" class="text-sm font-semibold">Forum durchsuchen</label>
                <div class="flex gap-2">
                    <input id="forum-index-search" type="search" name="q" class="field min-w-0" autocomplete="off" maxlength="{{ \App\Search\GroupedSearch::MAX_LENGTH }}">
                    <button type="submit" class="button-primary">Suchen</button>
                </div>
            </form>
            @if (auth()->user()?->isVerifiedMember())
                <div class="mt-2 flex flex-wrap items-center gap-3">
                    <a href="{{ route('forum.subscriptions', [], false) }}" class="button-ghost" data-test="forum-subscriptions">Meine Abos</a>
                    <form method="POST" action="{{ route('forum.read-all', [], false) }}" class="m-0">
                        @csrf
                        <button type="submit" class="button-ghost" data-test="forum-read-all">Alle als gelesen markieren</button>
                    </form>
                </div>
            @endif
        </header>

        @if ($categories->isEmpty())
            <x-empty-state>Noch keine Foren.</x-empty-state>
        @endif

        @foreach ($categories as $category)
            <section class="flex flex-col gap-4" aria-labelledby="forum-category-{{ $category->id }}" data-test="forum-category">
                <x-section-heading id="forum-category-{{ $category->id }}" :level="2">{{ $category->name }}</x-section-heading>
                @if (filled($category->description))
                    <p class="m-0 text-muted">{{ $category->description }}</p>
                @endif

                <ul class="forum-list m-0 list-none p-0">
                    @foreach ($category->forums as $forum)
                        @php($last = $forum->lastPost)
                        <li class="forum-row" data-test="forum-row">
                            <div class="flex min-w-0 flex-col gap-1">
                                <h3 class="m-0 flex flex-wrap items-center gap-2 text-xl">
                                    <a href="{{ route('forum.show', $forum, false) }}">{{ $forum->name }}</a>
                                    @isset($unread[$forum->id])
                                        <span class="forum-badge forum-badge-new" data-test="forum-unread">neu</span>
                                    @endisset
                                </h3>
                                @if (filled($forum->description))
                                    <p class="m-0 text-sm text-muted">{{ $forum->description }}</p>
                                @endif
                            </div>
                            <dl class="forum-stats">
                                <div><dt>Themen</dt><dd>{{ number_format($forum->threads_count, 0, ',', '.') }}</dd></div>
                                <div><dt>Beiträge</dt><dd>{{ number_format($forum->posts_count, 0, ',', '.') }}</dd></div>
                            </dl>
                            <div class="forum-last text-sm">
                                @if ($last !== null && $last->thread !== null)
                                    <span class="text-muted">Letzter Beitrag</span>
                                    <a href="{{ $last->url() }}" class="block truncate font-semibold">{{ $last->thread->title }}</a>
                                    <span class="text-muted">
                                        von {{ $last->authorLabel() }},
                                        <time datetime="{{ $last->created_at->toIso8601String() }}">{{ $last->created_at->locale('de')->isoFormat('D. MMM YYYY, HH:mm') }}</time>
                                    </span>
                                @else
                                    <span class="text-muted">Noch keine Beiträge</span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</x-layouts.community>
