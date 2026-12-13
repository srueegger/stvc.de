<x-layouts.community :meta="$meta">
    <div class="flex flex-col gap-8">
        <header class="flex max-w-3xl flex-col gap-3">
            <h1 class="m-0 text-4xl nav:text-5xl">Forensuche</h1>
            <p class="m-0 text-lg text-muted">Beiträge in den Foren durchsuchen.</p>
        </header>

        <form role="search" aria-label="Forum durchsuchen" method="get" action="{{ route('forum.search', [], false) }}" class="flex max-w-2xl flex-col gap-1">
            <label for="forum-search-input" class="text-sm font-semibold">Suchbegriff</label>
            <div class="flex gap-2">
                <input id="forum-search-input" type="search" name="q" value="{{ $term }}" class="field min-w-0" autocomplete="off" maxlength="{{ \App\Search\GroupedSearch::MAX_LENGTH }}">
                <button type="submit" class="button-primary">Suchen</button>
            </div>
        </form>

        <div class="flex flex-col gap-6" data-test="forum-search-results">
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
                <ol class="m-0 flex list-none flex-col gap-5 p-0">
                    @foreach ($hits as $post)
                        <li class="flex min-w-0 flex-col gap-1" data-test="forum-search-hit">
                            <a href="{{ $post->url() }}" class="text-lg font-semibold break-words">{{ $post->thread->title }}</a>
                            <span class="text-sm text-muted">
                                {{ $post->thread->forum->name }},
                                <time datetime="{{ $post->created_at->toIso8601String() }}">{{ $post->created_at->locale('de')->isoFormat('D. MMM YYYY, HH:mm') }}</time>
                            </span>
                            @php($excerpt = \App\View\Excerpt::from((string) $post->body, 200))
                            @if ($excerpt)
                                <p class="m-0 break-words text-muted">{{ $excerpt }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>

                {{ $hits->onEachSide(1)->links() }}
            @endif
        </div>
    </div>
</x-layouts.community>
