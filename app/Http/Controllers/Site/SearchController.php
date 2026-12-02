<?php

namespace App\Http\Controllers\Site;

use App\View\PageMeta;
use Illuminate\Contracts\View\View;

class SearchController
{
    public function __invoke(): View
    {
        return view('site.search', [
            'meta' => new PageMeta(
                title: 'Suche',
                description: 'Suche in Episoden, Magazin, Charakteren und Archiv des STVC.',
                index: false,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Suche', 'url' => null],
                ],
            ),
        ]);
    }
}
