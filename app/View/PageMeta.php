<?php

namespace App\View;

/**
 * Head and breadcrumb data of a public page, passed to <x-layouts.site :meta>.
 */
final readonly class PageMeta
{
    /**
     * @param  list<array{label: string, url: string|null}>  $breadcrumbs  visible trail, last entry usually without url
     * @param  list<array<string, mixed>>  $jsonLd  structured data blocks, each rendered as its own script tag
     */
    public function __construct(
        public string $title,
        public ?string $description = null,
        public ?string $canonical = null,
        public bool $index = true,
        public string $ogType = 'website',
        public ?string $image = null,
        public array $breadcrumbs = [],
        public array $jsonLd = [],
    ) {}

    /**
     * "{title} – STVC"; the home page (title equals the site name) shows the name only.
     */
    public function fullTitle(): string
    {
        $name = (string) config('stvc.site.name');

        return $this->title === $name ? $name : "{$this->title} – {$name}";
    }
}
