<?php

use App\Enums\Market;
use App\Models\Episode;
use App\Models\EpisodeViewership;
use App\Models\Season;
use App\Models\Series;

function guideEpisode(): array
{
    $series = Series::factory()->create();
    $season = Season::factory()->for($series)->create(['number' => 1]);
    $episode = Episode::factory()->for($series)->for($season)->published()->create([
        'number_in_season' => 1, 'rating' => 7.5, 'critique' => '<p>Kritik.</p>', 'verdict' => '<p>Fazit.</p>',
    ]);
    Episode::factory()->for($series)->for($season)->published()->create(['number_in_season' => 2]);
    EpisodeViewership::factory()->for($episode)->create(['market' => Market::DE]);
    EpisodeViewership::factory()->for($episode)->create(['market' => Market::US, 'share' => null, 'rank' => 3]);

    return [$series, $episode];
}

it('has an accessible season page', function () {
    [$series] = guideEpisode();

    assertAccessible('/serien/'.$series->slug.'/staffel-1');
});

it('has an accessible episode page', function () {
    [$series, $episode] = guideEpisode();

    assertAccessible('/serien/'.$series->slug.'/staffel-1/'.$episode->slug);
});
