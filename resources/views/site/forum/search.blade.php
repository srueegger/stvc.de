<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="forum-head">
            <div class="flex min-w-0 flex-col gap-1">
                <h1 class="m-0 text-4xl nav:text-5xl">Forensuche</h1>
                <p class="m-0 text-muted">Beiträge in allen Foren durchsuchen, die du lesen darfst.</p>
            </div>
        </header>

        <form role="search" aria-label="Forum durchsuchen" method="get" action="{{ route('forum.search', [], false) }}" class="forum-search forum-search-large">
            <label for="forum-search-input" class="sr-only">Suchbegriff</label>
            <x-heroicon-o-magnifying-glass aria-hidden="true" class="forum-search-icon" />
            <input id="forum-search-input" type="search" name="q" value="{{ $term }}" class="field min-w-0" placeholder="Suchbegriff" autocomplete="off" maxlength="{{ \App\Search\GroupedSearch::MAX_LENGTH }}">
            <button type="submit" class="button-primary">Suchen</button>
        </form>

        <div class="flex flex-col gap-4" data-test="forum-search-results">
            @if ($term === '')
                <x-empty-state>
                    <p class="m-0">Was suchst du im Forum? Gib einen Suchbegriff ein.</p>
                </x-empty-state>
            @elseif ($tooShort)
                <x-empty-state>
                    <p class="m-0">Bitte mindestens {{ (int) config('stvc.search.min_length') }} Zeichen eingeben.</p>
                </x-empty-state>
            @elseif ($unavailable)
                <x-empty-state>
                    <p class="m-0">Die Suche ist gerade nicht verfügbar.</p>
                    <p class="mt-2 mb-0">Bitte versuche es später noch einmal oder stöbere in den Foren.</p>
                </x-empty-state>
            @elseif ($hits->isEmpty())
                <x-empty-state>
                    <p class="m-0">Keine Treffer für „{{ $term }}“.</p>
                    <p class="mt-2 mb-0">Prüfe die Schreibweise oder versuche einen allgemeineren Begriff.</p>
                </x-empty-state>
            @else
                <p class="m-0 text-muted" data-test="forum-search-total">
                    {{ number_format($hits->total(), 0, ',', '.') }} Treffer für „{{ $term }}“
                </p>
                <ol class="forum-panel forum-hits">
                    @foreach ($hits as $post)
                        @php
                            $label = $post->authorLabel();
                            $member = $post->authorProfileUrl() !== null ? $post->author : null;
                            $excerpt = \App\View\Excerpt::from((string) $post->body, 220);
                        @endphp
                        <li class="forum-hit" data-test="forum-search-hit">
                            <x-forum.avatar :user="$member" :label="$label" :size="44" />
                            <div class="min-w-0">
                                <h2 class="forum-thread-title">
                                    <a href="{{ $post->url() }}">{{ $post->thread->title }}</a>
                                </h2>
                                <p class="forum-thread-meta">
                                    <span class="forum-badge">
                                        <x-heroicon-o-folder aria-hidden="true" class="size-3.5" />{{ $post->thread->forum->name }}
                                    </span>
                                    <span>
                                        von <x-forum.author-name :url="$post->authorProfileUrl()" :label="$label" />, <time datetime="{{ $post->created_at->toIso8601String() }}">{{ $post->created_at->locale('de')->isoFormat('D. MMM YYYY, HH:mm') }}</time>
                                    </span>
                                </p>
                                @if ($excerpt)
                                    <p class="forum-hit-excerpt">{{ $excerpt }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>

                {{ $hits->onEachSide(1)->links() }}
            @endif
        </div>
    </div>
</x-layouts.community>
