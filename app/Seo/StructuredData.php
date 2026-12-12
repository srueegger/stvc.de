<?php

namespace App\Seo;

use App\Enums\ArticleType;
use App\Models\Article;
use App\Models\Episode;
use App\Routing\ContentUrl;
use App\Support\MediaUrls;

/**
 * Schema.org data (JSON-LD blocks as arrays; encoded by the layout).
 *
 * Privacy: authors appear only with a public page (never anonymized ones, never their real name).
 */
final class StructuredData
{
    /**
     * @return array<string, mixed>
     */
    public static function article(Article $article): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => $article->type === ArticleType::News ? 'NewsArticle' : 'Article',
            'headline' => $article->title,
        ];

        if ($article->published_at !== null) {
            $data['datePublished'] = $article->published_at->toIso8601String();
        }
        $data['dateModified'] = ($article->updated_at ?? $article->published_at)?->toIso8601String();
        if ($data['dateModified'] === null) {
            unset($data['dateModified']);
        }

        $authors = [];
        foreach ($article->authors as $author) {
            if (! $author->hasPublicPage()) {
                continue;
            }
            $authors[] = [
                '@type' => 'Person',
                'name' => $author->display_name,
                'url' => url(ContentUrl::for($author)),
            ];
        }
        if ($authors !== []) {
            $data['author'] = $authors;
        }

        $cover = $article->getFirstMedia('cover');
        if ($cover !== null) {
            $data['image'] = url(MediaUrls::src($cover, 'hero'));
        }

        $data['publisher'] = [
            '@type' => 'Organization',
            'name' => (string) config('stvc.site.long_name'),
            'url' => url('/'),
        ];

        if (filled($article->getAttribute('slug')) && filled($article->getAttribute('slug_year'))) {
            $data['mainEntityOfPage'] = url(ContentUrl::for($article));
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function episode(Episode $episode): array
    {
        $series = $episode->series;
        $season = $episode->season;

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'TVEpisode',
            'name' => $episode->title,
        ];
        if (filled($episode->original_title)) {
            $data['alternateName'] = $episode->original_title;
        }
        $number = $episode->number_in_season ?? $episode->number_overall;
        $data['episodeNumber'] = (int) $number;
        if ($season !== null) {
            $data['partOfSeason'] = ['@type' => 'TVSeason', 'seasonNumber' => (int) $season->number];
        }
        if ($series !== null) {
            $data['partOfSeries'] = ['@type' => 'TVSeries', 'name' => $series->title, 'url' => url(ContentUrl::for($series))];
        }
        $aired = $episode->aired_de ?? $episode->aired_us;
        if ($aired !== null) {
            $data['datePublished'] = $aired->toDateString();
        }
        if (filled($episode->director)) {
            $data['director'] = ['@type' => 'Person', 'name' => $episode->director];
        }
        if ($series !== null) {
            $data['url'] = url(ContentUrl::for($episode));
        }

        return $data;
    }

    /**
     * @param  list<array{label: string, url: string|null}>  $items  the last one is the current page (no "item")
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $items): array
    {
        $last = count($items) - 1;
        $list = [];

        foreach ($items as $index => $item) {
            $entry = ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $item['label']];
            if ($index !== $last && filled($item['url'] ?? null)) {
                $entry['item'] = url($item['url']);
            }
            $list[] = $entry;
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list];
    }
}
