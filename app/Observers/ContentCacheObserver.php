<?php

namespace App\Observers;

use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\Author;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Page;
use App\Models\Season;
use App\Models\Series;
use App\Models\Tag;
use App\Models\Universe;
use App\Support\SiteCache;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Raises the site cache version whenever public content changes. Runs after the database
 * commit, so no request can cache the old state under the new version in between.
 */
class ContentCacheObserver implements ShouldHandleEventsAfterCommit
{
    /** Application instance for which the end-of-request bump is already registered. */
    private static ?int $registeredFor = null;

    /**
     * Content models whose changes (and media) invalidate the site cache.
     *
     * @var list<class-string<Model>>
     */
    public const MODELS = [
        Article::class,
        ArticleSeries::class,
        Episode::class,
        Season::class,
        Series::class,
        Character::class,
        ArchivePage::class,
        ArchiveSection::class,
        Page::class,
        Author::class,
        Tag::class,
        Universe::class,
    ];

    public function saved(Model $model): void
    {
        $this->bump($model);
    }

    public function deleted(Model $model): void
    {
        $this->bump($model);
    }

    public function restored(Model $model): void
    {
        $this->bump($model);
    }

    private function bump(Model $model): void
    {
        if ($model instanceof Media && ! $this->ownedByContent($model)) {
            return;
        }

        SiteCache::flush();
        $this->bumpAgainAfterRequest();
    }

    private function ownedByContent(Media $media): bool
    {
        $type = (string) $media->model_type;

        return in_array(Relation::getMorphedModel($type) ?? $type, self::MODELS, true);
    }

    /**
     * Pivot tables (tags, series and authors of an article) change without model events,
     * in the admin right after the record is saved. A second bump at the end of the request
     * covers them; once per request at most.
     */
    private function bumpAgainAfterRequest(): void
    {
        $app = app();
        if ($app->runningInConsole() || self::$registeredFor === spl_object_id($app)) {
            return;
        }

        self::$registeredFor = spl_object_id($app);
        $app->terminating(function (): void {
            self::$registeredFor = null;
            SiteCache::flush();
        });
    }
}
