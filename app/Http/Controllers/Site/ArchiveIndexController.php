<?php

namespace App\Http\Controllers\Site;

use App\Models\ArchiveSection;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;

class ArchiveIndexController
{
    public function __invoke(): View
    {
        $sections = ArchiveSection::query()
            ->withCount(['pages as published_pages_count' => fn ($query) => $query->published()])
            ->orderBy('sort')->orderBy('id')
            ->get();

        return view('site.archive.index', [
            'sections' => $sections,
            'meta' => new PageMeta(
                title: 'Archiv',
                description: 'Technikcenter, Jahresrückblicke, Kochrezepte, Geschichte und Newsletter des STVC im Archiv.',
                breadcrumbs: [['label' => 'Startseite', 'url' => '/'], ['label' => 'Archiv', 'url' => null]],
            ),
        ]);
    }
}
