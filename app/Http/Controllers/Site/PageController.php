<?php

namespace App\Http\Controllers\Site;

use App\Routing\ContentResolver;
use App\View\Excerpt;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;

class PageController
{
    public function __invoke(string $page, ContentResolver $content): View
    {
        $model = $content->page($page);

        abort_if($model === null || ! $content->isPublic($model), 404);

        return view('site.page', [
            'page' => $model,
            'meta' => new PageMeta(
                title: $model->title,
                description: Excerpt::from($model->body, 160),
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => $model->title, 'url' => null],
                ],
            ),
        ]);
    }
}
