<?php

namespace App\Http\Controllers\Site;

use App\Routing\ContentUrl;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;

class MagazineController
{
    public function __invoke(?string $type = null): View
    {
        $articleType = $type === null ? null : ContentUrl::typeFromSegment($type);

        abort_if($type !== null && $articleType === null, 404);

        $title = $articleType?->pluralLabel() ?? 'Magazin';
        $breadcrumbs = [
            ['label' => 'Startseite', 'url' => '/'],
            ['label' => 'Magazin', 'url' => $articleType === null ? null : ContentUrl::overview('magazine')],
        ];

        if ($articleType !== null) {
            $breadcrumbs[] = ['label' => $title, 'url' => null];
        }

        return view('site.magazine.index', [
            'title' => $title,
            'lockedType' => $type,
            'meta' => new PageMeta(
                title: $title,
                description: $articleType === null
                    ? 'Das Magazin des STVC: News, Kolumnen, Rezensionen und Specials rund um Star Trek.'
                    : "{$title} im STVC-Magazin.",
                breadcrumbs: $breadcrumbs,
            ),
        ]);
    }
}
