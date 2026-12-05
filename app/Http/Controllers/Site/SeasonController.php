<?php

namespace App\Http\Controllers\Site;

use App\Models\Episode;
use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

class SeasonController
{
    public function __invoke(string $series, string $season, ContentResolver $content): View
    {
        $model = $content->series($series);
        abort_if($model === null, 404);

        $current = $content->season($model, (int) $season);
        abort_if($current === null || ! $content->isPublic($current), 404);

        $current->setRelation('series', $model);

        $episodes = $current->episodes()->published()
            ->orderBy('number_in_season')->orderBy('id')
            ->get()
            ->each(fn (Episode $episode) => $episode->setRelation('series', $model)->setRelation('season', $current));

        $seasons = $model->seasons()->orderBy('number')->orderBy('id')->get()
            ->each(fn ($item) => $item->setRelation('series', $model));

        $published = $model->episodes()->published();
        $title = filled($current->title) ? $current->title : 'Staffel '.$current->number;

        return view('site.series.season', [
            'series' => $model,
            'season' => $current,
            'seasonTitle' => $title,
            'seasons' => $seasons,
            'episodes' => $episodes,
            'airedUs' => $this->range((clone $published)->min('aired_us'), (clone $published)->max('aired_us')),
            'airedDe' => $this->range((clone $published)->min('aired_de'), (clone $published)->max('aired_de')),
            'meta' => new PageMeta(
                title: "{$model->title} – {$title}",
                description: "Episodenguide zu {$model->title}, {$title}.",
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Serien', 'url' => ContentUrl::overview('series')],
                    ['label' => $model->title, 'url' => ContentUrl::for($model)],
                    ['label' => $title, 'url' => null],
                ],
            ),
        ]);
    }

    private function range(mixed $first, mixed $last): ?string
    {
        if ($first === null || $last === null) {
            return null;
        }

        $format = fn ($date): string => Carbon::parse($date)->locale('de')->isoFormat('D. MMMM YYYY');

        return $format($first) === $format($last) ? $format($first) : $format($first).' – '.$format($last);
    }
}
