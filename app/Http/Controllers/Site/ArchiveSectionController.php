<?php

namespace App\Http\Controllers\Site;

use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\View\Excerpt;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;

class ArchiveSectionController
{
    public function __invoke(string $section, ContentResolver $content): View
    {
        $model = $content->archiveSection($section);

        abort_if($model === null || ! $content->isPublic($model), 404);

        $pages = $model->pages()->published()
            ->orderBy('sort')->orderBy('title')->orderBy('id')
            ->paginate(max(1, (int) config('stvc.per_page.archive')))
            ->withQueryString()
            ->onEachSide(1);

        abort_if($pages->currentPage() > max(1, $pages->lastPage()), 404);

        return view('site.archive.section', [
            'section' => $model,
            'pages' => $pages,
            'meta' => new PageMeta(
                title: 'Archiv: '.$model->title,
                description: Excerpt::from($model->description),
                index: $pages->currentPage() === 1,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Archiv', 'url' => ContentUrl::overview('archive')],
                    ['label' => $model->title, 'url' => null],
                ],
            ),
        ]);
    }
}
