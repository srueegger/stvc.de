<?php

namespace App\Http\Controllers\Site;

use App\Models\Author;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;

class TeamController
{
    public function __invoke(): View
    {
        $authors = Author::query()
            ->where('is_public_profile', true)->where('is_anonymized', false)
            ->with('media')
            ->orderBy('name')->orderBy('id')
            ->get();

        return view('site.team', [
            'authors' => $authors,
            'meta' => new PageMeta(
                title: 'Team',
                description: 'Die Menschen hinter dem '.(string) config('stvc.site.long_name').'.',
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Team', 'url' => null],
                ],
            ),
        ]);
    }
}
