<?php

namespace App\Http\Controllers\Site;

use App\Models\Episode;
use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\Seo\StructuredData;
use App\Support\MediaUrls;
use App\View\Excerpt;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class EpisodeController
{
    /** Episode of a season: /serien/{series}/staffel-{season}/{episode}. */
    public function season(string $series, string $season, string $episode, ContentResolver $content): View
    {
        return $this->render($series, (int) $season, $episode, $content);
    }

    /** Film without season: /serien/{series}/{episode}. */
    public function film(string $series, string $episode, ContentResolver $content): View
    {
        return $this->render($series, null, $episode, $content);
    }

    private function render(string $seriesSlug, ?int $seasonNumber, string $slug, ContentResolver $content): View
    {
        $series = $content->series($seriesSlug);
        abort_if($series === null, 404);

        $episode = $content->episode($series, $seasonNumber, $slug);
        abort_if($episode === null || ! $content->isPublic($episode), 404);

        $episode->setRelation('series', $series);
        $season = $seasonNumber === null ? null : $content->season($series, $seasonNumber);
        $episode->setRelation('season', $season);
        $episode->load(['media', 'viewerships' => fn ($query) => $query->orderBy('aired_on')->orderBy('id')]);

        [$previous, $next] = $this->neighbours($episode);
        foreach ([$previous, $next] as $neighbour) {
            $neighbour?->setRelation('series', $series)->load('season');
        }

        $gallery = $episode->media->where('collection_name', 'gallery')->sortBy(['order_column', 'id'])->values();
        $viewerships = $episode->viewerships->groupBy(fn ($row) => $row->market->value);

        $crumbs = [
            ['label' => 'Startseite', 'url' => '/'],
            ['label' => 'Serien', 'url' => ContentUrl::overview('series')],
            ['label' => $series->title, 'url' => ContentUrl::for($series)],
        ];
        if ($season !== null) {
            $crumbs[] = ['label' => filled($season->title) ? $season->title : 'Staffel '.$season->number, 'url' => ContentUrl::for($season)];
        }
        $crumbs[] = ['label' => $episode->title, 'url' => null];

        return view('site.episodes.show', [
            'series' => $series,
            'season' => $season,
            'episode' => $episode,
            'previous' => $previous,
            'next' => $next,
            'gallery' => $gallery,
            'viewerships' => $viewerships,
            'meta' => new PageMeta(
                title: "{$episode->title} – {$series->title}",
                description: Excerpt::from($episode->synopsis, 160),
                ogType: 'video.episode',
                image: ($cover = $episode->getFirstMedia('cover')) === null ? null : url(MediaUrls::src($cover, 'hero')),
                jsonLd: [StructuredData::episode($episode)],
                breadcrumbs: $crumbs,
            ),
        ]);
    }

    /**
     * @param  Builder<Episode>  $query
     */
    private function one(Builder $query): ?Episode
    {
        return $query->first();
    }

    /**
     * @return array{0: ?Episode, 1: ?Episode} published neighbours within the series
     */
    private function neighbours(Episode $episode): array
    {
        /** @var \Closure(): Builder<Episode> $base */
        $base = fn (): Builder => Episode::query()->published()
            ->where('episodes.series_id', $episode->series_id)
            ->select('episodes.*');

        if ($episode->season_id === null) {
            $films = fn (): Builder => $base()->whereNull('episodes.season_id');
            $number = $episode->number_overall;
            $before = fn (Builder $q): Builder => $q->where(fn ($w) => $w->where('episodes.number_overall', '<', $number)
                ->orWhere(fn ($t) => $t->where('episodes.number_overall', $number)->where('episodes.id', '<', $episode->id)));
            $after = fn (Builder $q): Builder => $q->where(fn ($w) => $w->where('episodes.number_overall', '>', $number)
                ->orWhere(fn ($t) => $t->where('episodes.number_overall', $number)->where('episodes.id', '>', $episode->id)));

            return [
                $this->one($before($films())->orderByDesc('episodes.number_overall')->orderByDesc('episodes.id')),
                $this->one($after($films())->orderBy('episodes.number_overall')->orderBy('episodes.id')),
            ];
        }

        $seasoned = fn (): Builder => $base()->join('seasons', 'seasons.id', '=', 'episodes.season_id');
        $sn = $episode->season?->number;
        $nis = $episode->number_in_season;
        if ($sn === null || $nis === null) {
            return [null, null];
        }

        $before = fn (Builder $q): Builder => $q->where(fn ($w) => $w->where('seasons.number', '<', $sn)
            ->orWhere(fn ($t) => $t->where('seasons.number', $sn)->where('episodes.number_in_season', '<', $nis))
            ->orWhere(fn ($t) => $t->where('seasons.number', $sn)->where('episodes.number_in_season', $nis)->where('episodes.id', '<', $episode->id)));
        $after = fn (Builder $q): Builder => $q->where(fn ($w) => $w->where('seasons.number', '>', $sn)
            ->orWhere(fn ($t) => $t->where('seasons.number', $sn)->where('episodes.number_in_season', '>', $nis))
            ->orWhere(fn ($t) => $t->where('seasons.number', $sn)->where('episodes.number_in_season', $nis)->where('episodes.id', '>', $episode->id)));

        return [
            $this->one($before($seasoned())->orderByDesc('seasons.number')->orderByDesc('episodes.number_in_season')->orderByDesc('episodes.id')),
            $this->one($after($seasoned())->orderBy('seasons.number')->orderBy('episodes.number_in_season')->orderBy('episodes.id')),
        ];
    }
}
