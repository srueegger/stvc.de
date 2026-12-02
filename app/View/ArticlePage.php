<?php

namespace App\View;

use App\Enums\ArticleType;
use App\Models\Article;
use App\Models\ReviewSubject;
use App\Models\Series;
use App\Models\Tag;
use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\Seo\StructuredData;
use App\Support\MediaUrls;
use Illuminate\Support\Collection;

/**
 * Data contract of the view site.magazine.article (public page and editor preview).
 *
 * The article may be unpublished (preview): date, slug and canonical are then null-safe.
 */
final class ArticlePage
{
    /**
     * @return array{
     *     article: Article,
     *     meta: PageMeta,
     *     preview: bool,
     *     authors: Collection<int, array{name: string, url: string|null}>,
     *     tags: Collection<int, Tag>,
     *     linkedSeries: Collection<int, Series>,
     *     parts: Collection<int, Article>,
     *     latestNews: Collection<int, Article>,
     *     reviewSubject: ReviewSubject|null,
     *     typeUrl: string,
     * }
     */
    public static function data(Article $article, bool $preview = false): array
    {
        $content = app(ContentResolver::class);

        $article->load([
            'authors' => fn ($q) => $q->withExists(['articles as has_published_articles' => fn ($a) => $a->published()]),
            'media', 'tags', 'series', 'reviewSubject', 'articleSeries']);

        $authors = $article->authors->map(fn ($author) => [
            'name' => $author->display_name,
            // Eine Regel (ContentResolver::isPublic), ohne Abfrage je Autor dank has_published_articles.
            'url' => $content->isPublic($author) ? ContentUrl::for($author) : null,
        ])->values();

        $parts = $article->articleSeries === null
            ? collect()
            : $article->articleSeries->articles()->published()->reorder()->orderBy('part_number')->orderBy('id')->get();

        $latestNews = Article::query()->published()
            ->where('type', ArticleType::News)
            ->when($article->exists, fn ($q) => $q->whereKeyNot($article->getKey()))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->limit(5)->get();

        $path = filled($article->getAttribute('slug')) && filled($article->getAttribute('slug_year')) && filled($article->getAttribute('published_at'))
            ? url(ContentUrl::for($article))
            : null;
        $cover = $article->getFirstMedia('cover');

        $meta = new PageMeta(
            title: $article->title,
            description: Excerpt::from(filled($article->lead) ? $article->lead : $article->body, 160),
            canonical: $preview ? null : $path,
            index: ! $preview,
            ogType: 'article',
            image: $cover !== null ? url(MediaUrls::src($cover, 'hero')) : null,
            jsonLd: $preview ? [] : [StructuredData::article($article)],
            breadcrumbs: [
                ['label' => 'Startseite', 'url' => '/'],
                ['label' => 'Magazin', 'url' => ContentUrl::overview('magazine')],
                ['label' => $article->type->pluralLabel(), 'url' => ContentUrl::articleType($article->type)],
                ['label' => $article->title, 'url' => null],
            ],
        );

        return [
            'article' => $article,
            'meta' => $meta,
            'preview' => $preview,
            'authors' => $authors,
            'tags' => $article->tags->sortBy([['name', 'asc'], ['id', 'asc']])->values(),
            'linkedSeries' => $article->series->where('is_visible', true)->sortBy([['sort', 'asc'], ['title', 'asc']])->values(),
            'parts' => $parts,
            'latestNews' => $latestNews,
            'reviewSubject' => $article->reviewSubject,
            'typeUrl' => ContentUrl::articleType($article->type),
        ];
    }
}
