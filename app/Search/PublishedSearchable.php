<?php

namespace App\Search;

use App\Publishing\PublicationStatus;
use App\Support\PlainText;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Scout\Searchable;

/**
 * Makes a publishable model searchable: only published items live in the index.
 * Scout's model observer re-evaluates shouldBeSearchable() on every save, so
 * status changes through PublicationWorkflow add or remove index entries.
 */
trait PublishedSearchable
{
    use Searchable;

    /** Index type: episode|article|archive|character. */
    abstract public function searchType(): string;

    abstract public function searchTitle(): string;

    /**
     * Rich-text / plain-text parts of the searchable body.
     *
     * @return list<string|null>
     */
    abstract protected function searchTextParts(): array;

    /** @return array<int, string> */
    public function searchSeriesSlugs(): array
    {
        return [];
    }

    /**
     * Eager-loads series for scout:import (avoids N+1 in searchSeriesSlugs()).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->with($this->searchEagerLoads());
    }

    /** @return list<string> */
    protected function searchEagerLoads(): array
    {
        return ['series'];
    }

    public function shouldBeSearchable(): bool
    {
        return $this->status === PublicationStatus::Published;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        $text = collect($this->searchTextParts())
            ->filter()
            ->map(fn ($part) => PlainText::from((string) $part))
            ->filter()
            ->implode(' ');

        return [
            'id' => $this->getKey(),
            'type' => $this->searchType(),
            'title' => $this->searchTitle(),
            'text' => $text,
            'series_slugs' => array_values($this->searchSeriesSlugs()),
            'published_at' => $this->published_at?->getTimestamp(),
        ];
    }
}
