<?php

namespace App\Http\Controllers\Site;

use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;

class CharacterIndexController
{
    public function __invoke(string $series, ContentResolver $content): View
    {
        $model = $content->series($series);

        abort_if($model === null || ! $content->isPublic($model), 404);

        $characters = $model->characters()->published()->with(['media', 'series'])
            ->reorder()->orderBy('characters.sort')->orderBy('characters.name')->orderBy('characters.id')
            ->get();

        return view('site.characters.index', [
            'series' => $model,
            'characters' => $characters,
            'meta' => new PageMeta(
                title: 'Charaktere – '.$model->title,
                description: "Die Charaktere von {$model->title}.",
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Serien', 'url' => ContentUrl::overview('series')],
                    ['label' => $model->title, 'url' => ContentUrl::for($model)],
                    ['label' => 'Charaktere', 'url' => null],
                ],
            ),
        ]);
    }
}
