<?php

namespace App\Http\Controllers\Site;

use App\Models\Universe;
use App\Support\SiteCache;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SeriesIndexController
{
    public function __invoke(): View
    {
        $universes = SiteCache::remember('series.index', fn () => Universe::query()
            ->with(['series' => fn (HasMany $query) => $query->visible()
                ->with('media')
                ->withCount(['episodes as published_episodes_count' => fn ($q) => $q->published()])
                ->reorder()->orderBy('sort')->orderBy('title')])
            ->orderBy('sort')->orderBy('id')
            ->get()
            ->filter(fn (Universe $universe) => $universe->series->isNotEmpty())
            ->values());

        return view('site.series.index', [
            'universes' => $universes,
            'meta' => new PageMeta(
                title: 'Serien',
                description: 'Alle Star-Trek-Serien und Filmreihen im STVC mit Staffeln, Episoden und Bildern.',
                breadcrumbs: [['label' => 'Startseite', 'url' => '/'], ['label' => 'Serien', 'url' => null]],
            ),
        ]);
    }
}
