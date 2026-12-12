<?php

namespace App\Http\Controllers\Site;

use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;

class SeriesGalleryController
{
    public function __invoke(string $series, ContentResolver $content): View
    {
        $model = $content->series($series);

        abort_if($model === null || ! $content->isPublic($model), 404);

        $perPage = max(1, (int) config('stvc.per_page.gallery'));

        $images = $model->media()->where('collection_name', 'gallery')
            ->orderBy('order_column')->orderBy('id')
            ->paginate($perPage)->withQueryString()->onEachSide(1);

        abort_if($images->currentPage() > max(1, $images->lastPage()), 404);

        return view('site.series.gallery', [
            'series' => $model,
            'images' => $images,
            'meta' => new PageMeta(
                title: 'Galerie – '.$model->title,
                description: "Bilder zu {$model->title}.",
                index: $images->currentPage() === 1,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Serien', 'url' => ContentUrl::overview('series')],
                    ['label' => $model->title, 'url' => ContentUrl::for($model)],
                    ['label' => 'Galerie', 'url' => null],
                ],
            ),
        ]);
    }
}
