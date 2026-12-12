<?php

namespace App\Routing;

use App\Enums\ArticleType;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Author;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Page;
use App\Models\Season;
use App\Models\Series;
use App\Publishing\PublicationStatus;
use App\Publishing\Publishable;
use Illuminate\Database\Eloquent\Model;

/**
 * Inverse of ContentUrl: finds the model behind a public content path and decides
 * whether it may be shown. The finders deliberately ignore the publication status;
 * callers ask isPublic() (controllers: 404, redirects: fallbackFor()).
 */
class ContentResolver
{
    /** Path segments below a series that are pages, not films. */
    private const SERIES_PAGES = ['charaktere', 'galerie'];

    public function series(string $slug): ?Series
    {
        return Series::query()->where('slug', $slug)->first();
    }

    public function season(Series $series, int $number): ?Season
    {
        return $series->seasons()->where('number', $number)->first();
    }

    /**
     * @param  int|null  $seasonNumber  null = film without season (season_id IS NULL)
     */
    public function episode(Series $series, ?int $seasonNumber, string $slug): ?Episode
    {
        return $series->episodes()
            ->where('slug', $slug)
            ->when(
                $seasonNumber === null,
                fn ($query) => $query->whereNull('season_id'),
                fn ($query) => $query->whereRelation('season', 'number', $seasonNumber),
            )
            ->first();
    }

    public function character(string $slug): ?Character
    {
        return Character::query()->where('slug', $slug)->first();
    }

    public function article(ArticleType $type, int $year, string $slug): ?Article
    {
        return Article::query()
            ->where('type', $type)
            ->where('slug_year', $year)
            ->where('slug', $slug)
            ->first();
    }

    public function archiveSection(string $slug): ?ArchiveSection
    {
        return ArchiveSection::query()->where('slug', $slug)->first();
    }

    public function archivePage(ArchiveSection $section, string $slug): ?ArchivePage
    {
        return $section->pages()->where('slug', $slug)->first();
    }

    public function page(string $slug): ?Page
    {
        return Page::query()->where('slug', $slug)->first();
    }

    public function author(string $slug): ?Author
    {
        return Author::query()->where('slug', $slug)->first();
    }

    /**
     * The model behind a path built by ContentUrl::for() (query, fragment and a
     * trailing slash are ignored), or null for any other path.
     */
    public function resolve(string $path): ?Model
    {
        $path = rawurldecode(preg_split('/[?#]/', $path, 2)[0] ?? '');
        $path = $path === '/' ? $path : rtrim($path, '/');
        $segment = '([^/]+)';

        return match (true) {
            (bool) preg_match("#^/serien/{$segment}/charaktere/{$segment}$#", $path, $m) => $this->characterIn($m[1], $m[2]),
            (bool) preg_match("#^/serien/{$segment}/staffel-(\\d+)/{$segment}$#", $path, $m) => $this->withSeries($m[1], fn (Series $s) => $this->episode($s, (int) $m[2], $m[3])),
            (bool) preg_match("#^/serien/{$segment}/staffel-(\\d+)$#", $path, $m) => $this->withSeries($m[1], fn (Series $s) => $this->season($s, (int) $m[2])),
            (bool) preg_match("#^/serien/{$segment}/{$segment}$#", $path, $m) => in_array($m[2], self::SERIES_PAGES, true)
                ? null
                : $this->withSeries($m[1], fn (Series $s) => $this->episode($s, null, $m[2])),
            (bool) preg_match("#^/serien/{$segment}$#", $path, $m) => $this->series($m[1]),
            (bool) preg_match("#^/magazin/{$segment}/(\\d{4})/{$segment}$#", $path, $m) => ($type = ContentUrl::typeFromSegment($m[1])) === null
                ? null
                : $this->article($type, (int) $m[2], $m[3]),
            (bool) preg_match("#^/archiv/{$segment}/{$segment}$#", $path, $m) => ($section = $this->archiveSection($m[1])) === null
                ? null
                : $this->archivePage($section, $m[2]),
            (bool) preg_match("#^/archiv/{$segment}$#", $path, $m) => $this->archiveSection($m[1]),
            (bool) preg_match("#^/autoren/{$segment}$#", $path, $m) => $this->author($m[1]),
            (bool) preg_match('#^/([a-z0-9-]+)$#', $path, $m) => in_array($m[1], Page::RESERVED_SLUGS, true)
                ? null
                : $this->page($m[1]),
            default => null,
        };
    }

    /**
     * May the model be shown publicly? The single source for this decision.
     */
    public function isPublic(Model $model): bool
    {
        if ($model instanceof Publishable && ! $this->isPublished($model)) {
            return false;
        }

        return match (true) {
            $model instanceof Episode => $model->series?->is_visible === true,
            $model instanceof Character => $model->relationLoaded('series')
                ? $model->series->contains('is_visible', true)
                : $model->series()->visible()->exists(),
            $model instanceof Publishable => true,
            $model instanceof Series => $model->is_visible,
            $model instanceof Season => $model->series?->is_visible === true,
            $model instanceof ArchiveSection => true,
            $model instanceof Page => $model->is_published,
            $model instanceof Author => $model->hasPublicPage(),
            default => false,
        };
    }

    /**
     * The nearest public overview for a model that is not public (redirect target).
     */
    public function fallbackFor(Model $model): string
    {
        $seriesOverview = ContentUrl::overview('series');

        return match (true) {
            $model instanceof Episode, $model instanceof Season => $model->series !== null && $this->isPublic($model->series)
                ? ContentUrl::for($model->series)
                : $seriesOverview,
            $model instanceof Character => ($series = $model->series()->visible()->first()) !== null
                ? ContentUrl::for($series)
                : $seriesOverview,
            $model instanceof Series => $seriesOverview,
            $model instanceof Article => ContentUrl::articleType($model->type),
            $model instanceof ArchivePage => ContentUrl::for($model->section),
            $model instanceof Author => ContentUrl::overview('team'),
            $model instanceof Page => ContentUrl::overview('home'),
            default => ContentUrl::overview('home'),
        };
    }

    private function isPublished(Publishable $model): bool
    {
        return $model->status === PublicationStatus::Published
            && $model->published_at !== null
            && $model->published_at->lte(now());
    }

    private function characterIn(string $seriesSlug, string $slug): ?Character
    {
        return $this->withSeries(
            $seriesSlug,
            fn (Series $series) => $series->characters()->where('characters.slug', $slug)->first(),
        );
    }

    /**
     * @template TModel of Model
     *
     * @param  callable(Series): ?TModel  $find
     * @return TModel|null
     */
    private function withSeries(string $slug, callable $find): ?Model
    {
        $series = $this->series($slug);

        return $series === null ? null : $find($series);
    }
}
