<?php

use App\Enums\SeriesType;
use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Models\Universe;
use Illuminate\Database\QueryException;

it('transliterates german umlauts in slugs', function () {
    $e = Episode::factory()->create(['title' => 'Der Fürsorger, Teil 1']);
    expect($e->slug)->toBe('der-fuersorger-teil-1');
    expect(Series::factory()->create(['title' => "'Star Trek'-Filme"])->slug)->toBe('star-trek-filme');
});

it('keeps episode slugs unique per series only', function () {
    [$voy, $ent] = Series::factory()->count(2)->create();
    $a = Episode::factory()->for($voy)->create(['title' => 'Unimatrix Zero']);
    $b = Episode::factory()->for($voy)->create(['title' => 'Unimatrix Zero']);
    $c = Episode::factory()->for($ent)->create(['title' => 'Unimatrix Zero']);
    expect([$a->slug, $b->slug, $c->slug])->toBe(['unimatrix-zero', 'unimatrix-zero-2', 'unimatrix-zero']);
});

it('does not change the slug when the title changes', function () {
    $e = Episode::factory()->create(['title' => 'Alt']);
    $e->update(['title' => 'Neu']);
    expect($e->fresh()->slug)->toBe('alt');
});

it('allows film series episodes without season', function () {
    $films = Series::factory()->create(['type' => SeriesType::FilmSeries]);
    $film = Episode::factory()->for($films)->create(['season_id' => null, 'number_overall' => 10]);
    expect($film->season)->toBeNull();
});

it('lists only visible series in sort order', function () {
    Series::factory()->create(['title' => 'B', 'sort' => 2]);
    Series::factory()->create(['title' => 'A', 'sort' => 1]);
    Series::factory()->create(['title' => 'Versteckt', 'is_visible' => false]);
    expect(Series::visible()->pluck('title')->all())->toBe(['A', 'B']);
});

it('wires up the relations between universe, series, season and episode', function () {
    $universe = Universe::factory()->create();
    $series = Series::factory()->for($universe)->create();
    $season = Season::factory()->for($series)->create(['number' => 1]);
    $episode = Episode::factory()->for($series)->for($season)->create();

    expect($universe->series->pluck('id')->all())->toBe([$series->id])
        ->and($series->universe->is($universe))->toBeTrue()
        ->and($series->seasons->pluck('id')->all())->toBe([$season->id])
        ->and($series->episodes->pluck('id')->all())->toBe([$episode->id])
        ->and($season->episodes->pluck('id')->all())->toBe([$episode->id])
        ->and($episode->series->is($series))->toBeTrue()
        ->and($series->type)->toBe(SeriesType::Series);
});

it('enforces unique season numbers per series', function () {
    $series = Series::factory()->create();
    Season::factory()->for($series)->create(['number' => 1]);
    Season::factory()->for($series)->create(['number' => 1]);
})->throws(QueryException::class);
