<?php

use App\Enums\SeriesType;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Models\Universe;
use App\Routing\ContentUrl;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

function addGalleryImages(Series $series, int $count, ?string $caption = null): void
{
    for ($i = 1; $i <= $count; $i++) {
        $adder = $series->addMedia(UploadedFile::fake()->image("bild-{$i}.jpg", 200, 100));

        if ($caption !== null) {
            $adder->withCustomProperties(['caption' => $caption]);
        }

        $adder->toMediaCollection('gallery');
    }
}

it('lists visible series grouped by universe', function () {
    $second = Universe::factory()->create(['name' => 'Zweites Universum', 'sort' => 2]);
    $first = Universe::factory()->create(['name' => 'Erstes Universum', 'sort' => 1]);
    Series::factory()->for($first)->create(['title' => 'Beta Serie', 'short_title' => 'BET', 'sort' => 1]);
    Series::factory()->for($first)->create(['title' => 'Alpha Serie', 'short_title' => 'ALP', 'sort' => 1]);
    Series::factory()->for($first)->create(['title' => 'Zuerst Serie', 'sort' => 0, 'year_start' => 2017]);
    Series::factory()->for($first)->create(['title' => 'Versteckte Serie', 'is_visible' => false]);
    Series::factory()->for($second)->create(['title' => 'Film Reihe', 'type' => SeriesType::FilmSeries, 'year_start' => 1979, 'year_end' => 1991]);

    $response = $this->get('/serien')->assertOk();

    $response->assertSeeInOrder([
        'Erstes Universum', 'Zuerst Serie', 'Alpha Serie', 'Beta Serie', 'Zweites Universum', 'Film Reihe',
    ])->assertDontSee('Versteckte Serie')
        ->assertSee('seit 2017')
        ->assertSee('1979–1991')
        ->assertSee('Filmreihe')
        ->assertSee('BET');
    $response->assertSee('href="/serien/zuerst-serie"', false);
});

it('shows published episode counts on the overview', function () {
    $series = Series::factory()->create(['title' => 'Zaehl Serie']);
    $season = Season::factory()->for($series)->create(['number' => 1]);
    Episode::factory()->for($series)->for($season)->published()->count(2)->create();
    Episode::factory()->for($series)->for($season)->draft()->create();

    $this->get('/serien')->assertOk()->assertSee('2 Episoden');
});

it('shows a series with its seasons and published episode counts', function () {
    $series = Series::factory()->create(['title' => 'Raumschiff Test', 'description' => '<p>Eine <strong>lange</strong> Reise.</p>']);
    $two = Season::factory()->for($series)->create(['number' => 2, 'title' => 'Zweite Staffel']);
    $one = Season::factory()->for($series)->create(['number' => 1, 'title' => 'Erste Staffel']);
    Episode::factory()->for($series)->for($one)->published()->count(2)->create();
    Episode::factory()->for($series)->for($one)->draft()->create();
    Episode::factory()->for($series)->for($two)->published()->create();

    $response = $this->get(ContentUrl::for($series))->assertOk();

    $response->assertSee('Eine <strong>lange</strong> Reise.', false)
        ->assertSeeInOrder(['Erste Staffel', '2 Episoden', 'Zweite Staffel', '1 Episode'])
        ->assertSee('href="/serien/raumschiff-test/staffel-1"', false)
        ->assertSee('Serien');
});

it('lists films without seasons directly', function () {
    $series = Series::factory()->create(['title' => 'Kinofilme', 'type' => SeriesType::FilmSeries]);
    Episode::factory()->for($series)->published()->create(['season_id' => null, 'title' => 'Der erste Film']);
    Episode::factory()->for($series)->draft()->create(['season_id' => null, 'title' => 'Geheimer Entwurf']);

    $this->get(ContentUrl::for($series))->assertOk()
        ->assertSee('Der erste Film')
        ->assertDontSee('Geheimer Entwurf');
});

it('returns 404 for hidden or unknown series', function () {
    $hidden = Series::factory()->create(['is_visible' => false]);

    $this->get(ContentUrl::for($hidden))->assertNotFound();
    $this->get(ContentUrl::seriesGallery($hidden))->assertNotFound();
    $this->get('/serien/gibt-es-nicht')->assertNotFound();
    $this->get('/serien/gibt-es-nicht/galerie')->assertNotFound();
});

it('escapes plain text', function () {
    $series = Series::factory()->create(['title' => xss(), 'short_title' => xss()]);
    addGalleryImages($series, 1, xss());
    Character::factory()->published()->create(['name' => xss()])->series()->attach($series);

    assertEscaped($this->get('/serien'));
    assertEscaped($this->get(ContentUrl::for($series)));
    assertEscaped($this->get(ContentUrl::seriesGallery($series)));
});

it('shows an empty state for a series without episodes', function () {
    $series = Series::factory()->create(['title' => 'Leere Serie']);

    $this->get(ContentUrl::for($series))->assertOk()
        ->assertSee('Noch keine Episoden veröffentlicht.');
});

it('shows up to eight characters, twelve gallery images and five articles', function () {
    $series = Series::factory()->create();
    Character::factory()->published()->count(9)->create()->each(fn ($c) => $c->series()->attach($series));
    Character::factory()->draft()->create(['name' => 'Unsichtbar Figur'])->series()->attach($series);
    addGalleryImages($series, 13);
    Article::factory()->published()->count(6)->create()->each(fn ($a) => $a->series()->attach($series));
    Article::factory()->draft()->create(['title' => 'Entwurf Artikel'])->series()->attach($series);

    $response = $this->get(ContentUrl::for($series))->assertOk();

    expect($response->viewData('characters'))->toHaveCount(8)
        ->and($response->viewData('galleryImages'))->toHaveCount(12)
        ->and($response->viewData('articles'))->toHaveCount(5);
    $response->assertDontSee('Unsichtbar Figur')->assertDontSee('Entwurf Artikel')
        ->assertSee('href="'.ContentUrl::seriesGallery($series).'"', false)
        ->assertSee('href="'.ContentUrl::seriesCharacters($series).'"', false);
});

it('paginates the gallery and 404s beyond the last page', function () {
    $series = Series::factory()->create();
    addGalleryImages($series, 49);
    $url = ContentUrl::seriesGallery($series);

    $first = $this->get($url)->assertOk();
    $second = $this->get($url.'?page=2')->assertOk();

    expect($first->viewData('images'))->toHaveCount(48)
        ->and($second->viewData('images'))->toHaveCount(1);
    $second->assertSee('<figure', false);
    $this->get($url.'?page=3')->assertNotFound();
});

it('links gallery images to the original', function () {
    $series = Series::factory()->create();
    addGalleryImages($series, 1);
    $media = $series->getFirstMedia('gallery');

    $this->get(ContentUrl::seriesGallery($series))->assertOk()
        ->assertSee('href="'.$media->getUrl().'"', false);
});

it('shows an empty gallery', function () {
    $series = Series::factory()->create();

    $this->get(ContentUrl::seriesGallery($series))->assertOk()->assertSee('Noch keine Bilder.');
});

it('does not run n+1 queries on the overview', function () {
    $universe = Universe::factory()->create();
    Series::factory()->for($universe)->count(2)->create();

    assertQueryCountStable('/serien', function () use ($universe) {
        Series::factory()->for($universe)->count(3)->create()->each(
            fn (Series $s) => Episode::factory()->for($s)->published()->create(),
        );
        Universe::factory()->has(Series::factory()->count(2))->create();
    });
});

it('does not run n+1 queries on the series page', function () {
    $series = Series::factory()->create();
    Season::factory()->for($series)->create(['number' => 1]);
    Character::factory()->published()->create()->series()->attach($series);
    Article::factory()->published()->create()->series()->attach($series);

    assertQueryCountStable(ContentUrl::for($series), function () use ($series) {
        foreach (range(2, 4) as $n) {
            $season = Season::factory()->for($series)->create(['number' => $n]);
            Episode::factory()->for($series)->for($season)->published()->create();
        }
        Character::factory()->published()->count(3)->create()->each(fn ($c) => $c->series()->attach($series));
        Article::factory()->published()->count(3)->create()->each(fn ($a) => $a->series()->attach($series));
    });
});
