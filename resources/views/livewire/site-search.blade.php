<div class="flex flex-col gap-8">
    <form role="search" aria-label="Suchbegriff für die Ergebnisse" method="get" action="{{ \App\Routing\ContentUrl::overview('search') }}" wire:submit="$refresh" class="flex max-w-2xl flex-col gap-1">
        <label for="search-page-input" class="text-sm font-semibold">Suchbegriff</label>
        <div class="flex gap-2">
            <input id="search-page-input" type="search" name="q" value="{{ $term }}" class="field" autocomplete="off" maxlength="{{ \App\Search\GroupedSearch::MAX_LENGTH }}" wire:model.live.debounce.300ms="q">
            <button type="submit" class="button-primary">Suchen</button>
        </div>
    </form>

    <div class="flex flex-col gap-10" aria-live="polite" data-test="search-results">
        @if ($term === '')
            <x-empty-state>
                <p class="m-0">Was möchtest du im STVC finden? Gib einen Suchbegriff ein.</p>
            </x-empty-state>
        @elseif ($tooShort)
            <x-empty-state>
                <p class="m-0">Bitte mindestens {{ (int) config('stvc.search.min_length') }} Zeichen eingeben.</p>
            </x-empty-state>
        @elseif ($unavailable)
            <x-empty-state>
                <p class="m-0">Die Suche ist gerade nicht verfügbar.</p>
                <p class="mt-2 mb-0">Bitte versuche es später noch einmal oder nutze die Navigation.</p>
            </x-empty-state>
        @elseif ($sections === [])
            <x-empty-state>
                <p class="m-0">Keine Treffer für „{{ $term }}“.</p>
                <p class="mt-2 mb-0">Prüfe die Schreibweise oder versuche einen allgemeineren Begriff.</p>
            </x-empty-state>
        @else
            @foreach ($sections as $section)
                <section aria-labelledby="search-group-{{ $section['key'] }}" wire:key="group-{{ $section['key'] }}" data-test="group-{{ $section['key'] }}">
                    <x-section-heading :level="2" id="search-group-{{ $section['key'] }}">{{ $section['label'] }} <span class="text-muted">({{ $section['count'] }})</span></x-section-heading>
                    <ul class="m-0 mt-4 flex list-none flex-col gap-5 p-0">
                        @foreach ($section['items'] as $item)
                            <li class="flex flex-col gap-1">
                                <a href="{{ $item['url'] }}" class="text-lg font-semibold">{{ $item['title'] }}</a>
                                @if ($item['context'])
                                    <span class="text-sm text-muted">{{ $item['context'] }}</span>
                                @endif
                                @if ($item['excerpt'])
                                    <p class="m-0 text-muted">{{ $item['excerpt'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        @endif
    </div>
</div>
