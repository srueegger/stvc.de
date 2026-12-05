<?php

use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Models\Universe;
use App\Routing\ContentUrl;
use Illuminate\Http\UploadedFile;

function seriesWithContent(): Series
{
    $series = Series::factory()->for(Universe::factory()->create())->create([
        'description' => '<p>Beschreibung der Serie.</p>',
    ]);
    $season = Season::factory()->for($series)->create(['number' => 1]);
    Episode::factory()->for($series)->for($season)->published()->create();
    Character::factory()->published()->create()->series()->attach($series);
    Article::factory()->published()->create()->series()->attach($series);
    $series->addMedia(UploadedFile::fake()->image('cover.jpg', 800, 450))->toMediaCollection('cover');
    $series->addMedia(UploadedFile::fake()->image('galerie.jpg', 800, 450))->toMediaCollection('gallery');

    return $series;
}

it('has an accessible series overview', function () {
    seriesWithContent();
    Series::factory()->for(Universe::factory()->create())->create();

    assertAccessible('/serien');
});

it('has an accessible series page', function () {
    assertAccessible(ContentUrl::for(seriesWithContent()));
});

it('has an accessible empty series page', function () {
    assertAccessible(ContentUrl::for(Series::factory()->create()));
});

it('has an accessible gallery', function () {
    assertAccessible(ContentUrl::seriesGallery(seriesWithContent()));
});
