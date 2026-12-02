@php
    use App\Routing\ContentUrl;

    $total = $articles->total();
@endphp
<div class="flex flex-col gap-8">
    <form method="get" action="{{ $baseUrl }}" wire:submit="$refresh" class="flex flex-wrap items-end gap-4" data-test="magazine-filters">
        @if ($lockedType === null)
            <div class="flex min-w-48 flex-col gap-1">
                <label for="filter-typ" class="text-sm font-semibold">Art</label>
                <select id="filter-typ" name="typ" class="field" wire:model.live="type">
                    <option value="">Alle Arten</option>
                    @foreach ($types as $option)
                        <option value="{{ basename(ContentUrl::articleType($option)) }}" @selected($activeType === $option)>{{ $option->pluralLabel() }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="flex min-w-48 flex-col gap-1">
            <label for="filter-serie" class="text-sm font-semibold">Serie</label>
            <select id="filter-serie" name="serie" class="field" wire:model.live="series">
                <option value="">Alle Serien</option>
                @foreach ($seriesOptions as $option)
                    <option value="{{ $option->slug }}" @selected($activeSeries?->is($option))>{{ $option->title }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex min-w-48 flex-col gap-1">
            <label for="filter-tag" class="text-sm font-semibold">Schlagwort</label>
            <select id="filter-tag" name="tag" class="field" wire:model.live="tag">
                <option value="">Alle Schlagwörter</option>
                @foreach ($tagOptions as $option)
                    <option value="{{ $option->slug }}" @selected($activeTag?->is($option))>{{ $option->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="button-primary">Filtern</button>
    </form>

    <div id="magazin-liste" class="flex flex-col gap-6">
        <p class="m-0 text-muted" aria-live="polite" data-test="result-count">{{ number_format($total, 0, ',', '.') }} Artikel</p>

        @unless ($articles->isEmpty() && $total > 0)
            @push('canonical'){!! $canonicalUrl !!}@endpush
        @endunless

        @if ($articles->isEmpty())
            <x-empty-state>
                @if ($total > 0)
                    @push('head')
                        <meta name="robots" content="noindex">
                    @endpush
                    <p class="m-0">Diese Seite gibt es nicht.</p>
                    <p class="mt-2 mb-0"><a href="{{ $firstPageUrl }}" wire:click.prevent="resetPage">Zur ersten Seite</a></p>
                @elseif ($hasFilters)
                    <p class="m-0">Keine Artikel gefunden. Für diese Auswahl gibt es noch nichts im Magazin.</p>
                    <p class="mt-2 mb-0"><a href="{{ $baseUrl }}" wire:click.prevent="resetFilters">Filter zurücksetzen</a></p>
                @else
                    <p class="m-0">Keine Artikel gefunden. Im Magazin ist noch nichts veröffentlicht.</p>
                @endif
            </x-empty-state>
        @else
            <ul class="m-0 grid list-none gap-8 p-0 sm:grid-cols-2 nav:grid-cols-3">
                @foreach ($articles as $article)
                    <li wire:key="article-{{ $article->id }}">
                        <x-article.card :article="$article" :heading-level="2" />
                    </li>
                @endforeach
            </ul>
        @endif

        {{ $articles->links() }}
    </div>
</div>
