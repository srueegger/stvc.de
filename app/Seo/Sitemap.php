<?php

namespace App\Seo;

use App\Enums\ArticleType;
use App\Forum\ForumAccess;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Author;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Forum;
use App\Models\ForumThread;
use App\Models\Page;
use App\Models\Poll;
use App\Models\Season;
use App\Models\Series;
use App\Routing\ContentUrl;
use App\Support\SiteCache;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The URLs of sitemap.xml, built in one place and kept in the site cache (SiteCache).
 *
 * Only what is public: published content, visible series, published pages, authors with a
 * public page. noindex pages (search, previews, list pages from page 2 on) never appear.
 * Large tables are read from the database in chunks (lazyById); the finished list of entries
 * is held in memory and stored as one cache value (a few thousand entries).
 *
 * Forum: the overview, forums open to everyone (access `all`) and their listed threads
 * (lastmod = last post). No moderation, search or subscription pages, no profiles. Forum
 * models do not raise the content version (a new post would empty the whole site cache), so
 * forum changes reach the sitemap through the cache TTL (stvc.cache.ttl).
 */
class Sitemap
{
    private const CHUNK = 500;

    /**
     * @return Generator<int, array{loc: string, lastmod: string|null}>
     */
    public function entries(): Generator
    {
        /** @var list<array{loc: string, lastmod: string|null}> $entries */
        $entries = SiteCache::remember('sitemap', fn (): array => iterator_to_array($this->build(), false));

        yield from $entries;
    }

    /**
     * @return Generator<int, array{loc: string, lastmod: string|null}>
     */
    private function build(): Generator
    {
        foreach (['home', 'series', 'magazine', 'archive', 'team'] as $key) {
            yield $this->entry(ContentUrl::overview($key));
        }
        foreach (ArticleType::cases() as $type) {
            yield $this->entry(ContentUrl::articleType($type));
        }

        foreach (Series::query()->visible()->lazyById(self::CHUNK) as $series) {
            yield $this->entry(ContentUrl::for($series), $series);
            yield $this->entry(ContentUrl::seriesCharacters($series), $series);
            yield $this->entry(ContentUrl::seriesGallery($series), $series);
        }

        $visibleSeries = fn (Builder $query) => $query->where('series.is_visible', true);

        foreach (Season::query()->whereHas('series', $visibleSeries)->with('series')->lazyById(self::CHUNK) as $season) {
            yield $this->entry(ContentUrl::for($season), $season);
        }
        foreach (Episode::query()->published()->whereHas('series', $visibleSeries)->with(['series', 'season'])->lazyById(self::CHUNK) as $episode) {
            yield $this->entry(ContentUrl::for($episode), $episode);
        }
        foreach (Character::query()->published()->whereHas('series', $visibleSeries)->with('series')->lazyById(self::CHUNK) as $character) {
            $path = ContentUrl::canonicalCharacter($character);
            if ($path !== null) {
                yield $this->entry($path, $character);
            }
        }

        foreach (Article::query()->published()->lazyById(self::CHUNK) as $article) {
            yield $this->entry(ContentUrl::for($article), $article);
        }

        foreach (ArchiveSection::query()->lazyById(self::CHUNK) as $section) {
            yield $this->entry(ContentUrl::for($section), $section);
        }
        foreach (ArchivePage::query()->published()->with('section')->lazyById(self::CHUNK) as $page) {
            yield $this->entry(ContentUrl::for($page), $page);
        }

        $publicAuthors = Author::query()
            ->where('is_anonymized', false)
            ->where(fn (Builder $query) => $query
                ->where('is_public_profile', true)
                ->orWhereHas('articles', fn (Builder $articles) => $articles->published()));
        foreach ($publicAuthors->lazyById(self::CHUNK) as $author) {
            yield $this->entry(ContentUrl::for($author), $author);
        }

        foreach (Page::query()->published()->whereNotIn('slug', Page::RESERVED_SLUGS)->lazyById(self::CHUNK) as $page) {
            yield $this->entry(ContentUrl::for($page), $page);
        }

        yield from $this->forum();
        yield from $this->polls();
    }

    /**
     * @return Generator<int, array{loc: string, lastmod: string|null}>
     */
    private function forum(): Generator
    {
        yield $this->entry(route('forum.index', [], false));

        $open = Forum::query()->where('access', ForumAccess::All->value);

        foreach ($open->clone()->lazyById(self::CHUNK) as $forum) {
            yield $this->entry(route('forum.show', $forum, false), $forum);
        }

        $threads = ForumThread::query()->listed()->whereIn('forum_id', $open->clone()->select('id'));

        foreach ($threads->lazyById(self::CHUNK) as $thread) {
            yield $this->entry($thread->url(), lastmod: $thread->last_posted_at);
        }
    }

    /**
     * The poll overview and the current community polls of known members; archived, deleted and forum
     * polls (they belong to their thread) stay out.
     *
     * @return Generator<int, array{loc: string, lastmod: string|null}>
     */
    private function polls(): Generator
    {
        yield $this->entry(route('polls.index', [], false));

        foreach (Poll::query()->listed()->lazyById(self::CHUNK) as $poll) {
            yield $this->entry($poll->url(), $poll);
        }
    }

    /**
     * @return array{loc: string, lastmod: string|null}
     */
    private function entry(string $path, ?Model $model = null, ?CarbonInterface $lastmod = null): array
    {
        $updated = $lastmod ?? $model?->getAttribute('updated_at');

        return ['loc' => url($path), 'lastmod' => $updated instanceof CarbonInterface ? $updated->toAtomString() : null];
    }
}
