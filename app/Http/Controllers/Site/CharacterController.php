<?php

namespace App\Http\Controllers\Site;

use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\Support\MediaUrls;
use App\View\Excerpt;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class CharacterController
{
    public function __invoke(string $series, string $character, ContentResolver $content): View|RedirectResponse
    {
        $seriesModel = $content->series($series);
        abort_if($seriesModel === null || ! $content->isPublic($seriesModel), 404);

        $model = $seriesModel->characters()->where('characters.slug', $character)->first();
        abort_if($model === null || ! $content->isPublic($model), 404);

        $model->load(['media', 'series']);

        $canonical = ContentUrl::canonicalCharacter($model);
        abort_if($canonical === null, 404);

        if ($canonical !== ContentUrl::characterIn($model, $seriesModel)) {
            return redirect($canonical, 301);
        }

        $visibleSeries = $model->series->where('is_visible', true)->sortBy([['sort', 'asc'], ['id', 'asc']])->values();
        $gallery = $model->media->where('collection_name', 'gallery')->sortBy(['order_column', 'id'])->values();

        return view('site.characters.show', [
            'series' => $seriesModel,
            'character' => $model,
            'visibleSeries' => $visibleSeries,
            'gallery' => $gallery,
            'meta' => new PageMeta(
                title: $model->name.' – '.$seriesModel->title,
                description: Excerpt::from($model->summary ?? $model->biography_character, 160),
                image: ($cover = $model->getFirstMedia('cover')) === null ? null : url(MediaUrls::src($cover, 'hero')),
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Serien', 'url' => ContentUrl::overview('series')],
                    ['label' => $seriesModel->title, 'url' => ContentUrl::for($seriesModel)],
                    ['label' => 'Charaktere', 'url' => ContentUrl::seriesCharacters($seriesModel)],
                    ['label' => $model->name, 'url' => null],
                ],
            ),
        ]);
    }
}
