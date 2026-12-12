<?php

namespace App\Http\Controllers\Site;

use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\View\Excerpt;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;

class ArchivePageController
{
    public function __invoke(string $section, string $page, ContentResolver $content): View
    {
        $sectionModel = $content->archiveSection($section);

        abort_if($sectionModel === null, 404);

        $model = $content->archivePage($sectionModel, $page);

        abort_if($model === null || ! $content->isPublic($model), 404);

        $model->setRelation('section', $sectionModel);
        $model->load('media');

        $byCollection = $model->media->groupBy('collection_name');

        return view('site.archive.page', [
            'section' => $sectionModel,
            'page' => $model,
            'galleryImages' => ($byCollection['gallery'] ?? collect())->sortBy([['order_column', 'asc'], ['id', 'asc']])->values(),
            'attachments' => ($byCollection['attachments'] ?? collect())->sortBy([['order_column', 'asc'], ['id', 'asc']])->values(),
            'meta' => new PageMeta(
                title: $model->title.' – '.$sectionModel->title,
                description: Excerpt::from($model->body),
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Archiv', 'url' => ContentUrl::overview('archive')],
                    ['label' => $sectionModel->title, 'url' => ContentUrl::for($sectionModel)],
                    ['label' => $model->title, 'url' => null],
                ],
            ),
        ]);
    }
}
