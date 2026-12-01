<?php

namespace App\Search;

use App\Publishing\PublicationStatus;
use Illuminate\Support\Str;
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

    /** Rich-text / plain-text parts of the searchable body. */
    abstract protected function searchTextParts(): array;

    /** @return list<string> */
    public function searchSeriesSlugs(): array
    {
        return [];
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
            ->map(fn ($part) => self::plainText((string) $part))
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

    /**
     * Tags are replaced by spaces so adjacent paragraphs do not run together.
     */
    private static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags(preg_replace('/<[^>]*>/', ' ', $html)), ENT_QUOTES | ENT_HTML5);

        return Str::squish($text);
    }
}
