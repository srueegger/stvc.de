<?php

namespace App\Http\Controllers\Site;

use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\Support\MediaUrls;
use App\View\Excerpt;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;

class SeriesController
{
    public function __invoke(string $series, ContentResolver $content): View
    {
        $model = $content->series($series);

        abort_if($model === null || ! $content->isPublic($model), 404);

        $model->load(['universe', 'media']);

        $published = fn ($query) => $query->published();

        $seasons = $model->seasons()
            ->withCount(['episodes as published_episodes_count' => $published])
            ->orderBy('number')->orderBy('id')
            ->get()
            ->each(fn ($season) => $season->setRelation('series', $model));

        $films = $model->episodes()->published()->whereNull('season_id')
            ->orderBy('number_overall')->orderBy('id')
            ->get()
            ->each(fn ($film) => $film->setRelation('series', $model)->setRelation('season', null));

        $gallery = fn () => $model->media()->where('collection_name', 'gallery')->orderBy('order_column')->orderBy('id');

        return view('site.series.show', [
            'series' => $model,
            'seasons' => $seasons,
            'films' => $films,
            'publishedEpisodeCount' => $seasons->sum('published_episodes_count') + $films->count(),
            'characters' => $model->characters()->published()
                ->with('series')->reorder()->orderBy('characters.sort')->orderBy('characters.name')->orderBy('characters.id')
                ->limit(8)->get(),
            'galleryImages' => $gallery()->limit(12)->get(),
            'galleryCount' => $gallery()->count(),
            'articles' => $model->articles()->published()->with('media')
                ->orderByDesc('articles.published_at')->orderByDesc('articles.id')
                ->limit(5)->get(),
            'meta' => new PageMeta(
                title: $model->title,
                description: Excerpt::from($model->description, 160),
                image: ($cover = $model->getFirstMedia('cover')) === null ? null : url(MediaUrls::src($cover, 'hero')),
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Serien', 'url' => ContentUrl::overview('series')],
                    ['label' => $model->title, 'url' => null],
                ],
            ),
        ]);
    }
}
