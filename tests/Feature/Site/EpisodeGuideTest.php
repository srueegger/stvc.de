<?php

use App\Enums\Market;
use App\Models\Comment;
use App\Models\Episode;
use App\Models\EpisodeViewership;
use App\Models\Season;
use App\Models\Series;
use App\Routing\ContentUrl;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

function seasonOf(Series $series, int $number = 1): Season
{
    return Season::factory()->for($series)->create(['number' => $number]);
}

function episodeIn(Series $series, Season $season, int $number, array $attributes = []): Episode
{
    return Episode::factory()->for($series)->for($season)->published()->create(['number_in_season' => $number] + $attributes);
}

it('lists published episodes of a season in order', function () {
    $series = Series::factory()->create();
    $season = seasonOf($series);
    episodeIn($series, $season, 3, ['title' => 'Dritte Folge']);
    episodeIn($series, $season, 1, ['title' => 'Erste Folge']);
    episodeIn($series, $season, 2, ['title' => 'Zweite Folge']);
    Episode::factory()->for($series)->for($season)->draft()->create(['number_in_season' => 4, 'title' => 'Geheimer Entwurf']);
    Episode::factory()->for($series)->for($season)->published(now()->addDay()->toDateTimeString())->create(['number_in_season' => 5, 'title' => 'Zukunftsfolge']);

    $this->get(ContentUrl::for($season->setRelation('series', $series)))->assertOk()
        ->assertSeeInOrder(['Erste Folge', 'Zweite Folge', 'Dritte Folge'])
        ->assertSee('S1 · E1')
        ->assertDontSee('Geheimer Entwurf')
        ->assertDontSee('Zukunftsfolge');
});

it('marks the current season tab', function () {
    $series = Series::factory()->create();
    seasonOf($series, 1);
    $two = seasonOf($series, 2);
    episodeIn($series, $two, 1);

    $html = $this->get('/serien/'.$series->slug.'/staffel-2')->assertOk()->getContent();

    expect($html)->toContain('aria-label="Staffeln"')
        ->and($html)->toMatch('#<a href="/serien/'.$series->slug.'/staffel-2" aria-current="page"#')
        ->and($html)->not->toMatch('#<a href="/serien/'.$series->slug.'/staffel-1" aria-current#');
});

it('shows the series sidebar with air dates', function () {
    $series = Series::factory()->create();
    $season = seasonOf($series);
    episodeIn($series, $season, 1, ['aired_us' => '1987-09-28', 'aired_de' => '1990-01-05']);
    episodeIn($series, $season, 2, ['aired_us' => '1988-05-16', 'aired_de' => '1991-02-01']);

    $this->get('/serien/'.$series->slug.'/staffel-1')->assertOk()
        ->assertSee('Zur Serie')
        ->assertSee('28. September 1987 – 16. Mai 1988')
        ->assertSee('5. Januar 1990 – 1. Februar 1991');
});

it('shows an episode with credits, rating and viewerships', function () {
    $series = Series::factory()->create();
    $season = seasonOf($series);
    $episode = episodeIn($series, $season, 2, [
        'title' => 'Die Reise', 'original_title' => 'The Journey', 'synopsis' => 'Kurz.', 'rating' => 7.5,
        'content' => '<p>Der Inhalt.</p>', 'critique' => '<p>Die Kritik.</p>', 'verdict' => '<p>Das Fazit.</p>',
        'director' => 'Regie Person', 'story_by' => 'Story Person', 'written_by' => 'Buch Person', 'guest_stars' => 'Gast Eins',
    ]);
    EpisodeViewership::factory()->for($episode)->create(['market' => Market::DE, 'viewers' => 4_500_000, 'share' => 15.25]);
    EpisodeViewership::factory()->for($episode)->create(['market' => Market::US, 'viewers' => 12_000_000, 'share' => null, 'rank' => 7]);

    $response = $this->get(ContentUrl::for($episode->setRelation('series', $series)->setRelation('season', $season)))->assertOk();

    $response->assertSee('Die Reise')->assertSee('The Journey')
        ->assertSee('Staffel 1, Episode 2')
        ->assertSee('7,5 von 10')
        ->assertSeeInOrder(['Inhalt', 'Der Inhalt.', 'Kritik', 'Die Kritik.', 'Fazit', 'Das Fazit.'])
        ->assertSee('Episodendaten')
        ->assertSee('Regie Person')->assertSee('Story Person')->assertSee('Buch Person')->assertSee('Gast Eins')
        ->assertSee('Erstausstrahlung')
        ->assertSee('Quoten Deutschland')->assertSee('4.500.000')->assertSee('15,25')
        ->assertSee('Quoten USA')->assertSee('12.000.000')
        ->assertSee('Rang');
});

it('omits empty sections and columns', function () {
    $series = Series::factory()->create();
    $episode = episodeIn($series, seasonOf($series), 1, ['content' => null, 'critique' => null, 'verdict' => null, 'rating' => null]);
    EpisodeViewership::factory()->for($episode)->create(['market' => Market::DE, 'viewers' => 1_000_000, 'share' => null]);

    $response = $this->get('/serien/'.$series->slug.'/staffel-1/'.$episode->slug)->assertOk();

    $response->assertDontSee('Kritik')->assertDontSee('Fazit')->assertDontSee('von 10')
        ->assertDontSee('Marktanteil')->assertSee('Zuschauer')->assertDontSee('Quoten USA');
});

it('shows a film without season', function () {
    $series = Series::factory()->create();
    $film = Episode::factory()->for($series)->published()->create(['season_id' => null, 'title' => 'Der Film', 'number_in_season' => null, 'number_overall' => 1]);

    $this->get('/serien/'.$series->slug.'/'.$film->slug)->assertOk()->assertSee('Der Film');
    $this->get('/serien/'.$series->slug)->assertOk()->assertSee('Film 1')->assertSee('href="/serien/'.$series->slug.'/'.$film->slug.'"', false);
});

it('404s a seasoned episode under the film url', function () {
    $series = Series::factory()->create();
    $episode = episodeIn($series, seasonOf($series), 1);

    $this->get('/serien/'.$series->slug.'/'.$episode->slug)->assertNotFound();
    $this->get('/serien/'.$series->slug.'/staffel-2/'.$episode->slug)->assertNotFound();
    $this->get('/serien/'.$series->slug.'/staffel-1/'.$episode->slug)->assertOk();
});

it('404s unpublished, future and hidden-series episodes and unknown seasons', function () {
    $series = Series::factory()->create();
    $season = seasonOf($series);
    $draft = Episode::factory()->for($series)->for($season)->draft()->create();
    $future = Episode::factory()->for($series)->for($season)->published(now()->addDay()->toDateTimeString())->create();
    $hidden = Series::factory()->create(['is_visible' => false]);
    $hiddenSeason = seasonOf($hidden);
    $hiddenEpisode = episodeIn($hidden, $hiddenSeason, 1);

    $this->get('/serien/'.$series->slug.'/staffel-1/'.$draft->slug)->assertNotFound();
    $this->get('/serien/'.$series->slug.'/staffel-1/'.$future->slug)->assertNotFound();
    $this->get('/serien/'.$hidden->slug.'/staffel-1/'.$hiddenEpisode->slug)->assertNotFound();
    $this->get('/serien/'.$hidden->slug.'/staffel-1')->assertNotFound();
    $this->get('/serien/'.$series->slug.'/staffel-9')->assertNotFound();
    $this->get('/serien/nicht-da/staffel-1')->assertNotFound();
});

it('keeps character and gallery routes apart from films', function () {
    $series = Series::factory()->create();
    $this->get(ContentUrl::seriesGallery($series))->assertOk()->assertSee('Galerie');
    $this->get('/serien/'.$series->slug.'/charaktere')->assertOk()->assertSee('Charaktere:');
});

it('keeps the film route from matching reserved series pages', function () {
    $route = Route::getRoutes()->getByName('series.film');
    $matches = fn (string $path): bool => $route->matches(Request::create($path));

    expect($matches('/serien/x/charaktere'))->toBeFalse()
        ->and($matches('/serien/x/galerie'))->toBeFalse()
        ->and($matches('/serien/x/ein-film'))->toBeTrue();
});

it('labels the rating for assistive technology', function () {
    $series = Series::factory()->create();
    $episode = episodeIn($series, seasonOf($series), 1, ['rating' => 7.5]);

    $this->get('/serien/'.$series->slug.'/staffel-1/'.$episode->slug)->assertOk()
        ->assertSee('role="img" aria-label="7,5 von 10"', false);
});

it('escapes plain text', function () {
    $series = Series::factory()->create();
    $episode = episodeIn($series, seasonOf($series), 1, [
        'title' => xss(), 'original_title' => xss(), 'synopsis' => xss(), 'director' => xss(),
        'guest_stars' => xss()."\nZweite Zeile",
    ]);

    assertEscaped($this->get('/serien/'.$series->slug.'/staffel-1'));
    $response = $this->get('/serien/'.$series->slug.'/staffel-1/'.$episode->slug);
    assertEscaped($response);
    $response->assertSee(e(xss()).'<br />', false);
});

it('never shows comments', function () {
    $series = Series::factory()->create();
    $episode = episodeIn($series, seasonOf($series), 1);
    Comment::factory()->for($episode, 'commentable')->create(['body' => 'Sichtbarer Kommentartext']);
    Comment::factory()->for($episode, 'commentable')->create(['body' => 'Importierter Kommentartext']);

    $this->get('/serien/'.$series->slug.'/staffel-1/'.$episode->slug)->assertOk()
        ->assertDontSee('Sichtbarer Kommentartext')->assertDontSee('Importierter Kommentartext');
});

it('links previous and next published episodes', function () {
    $series = Series::factory()->create();
    $one = seasonOf($series, 1);
    $two = seasonOf($series, 2);
    $a = episodeIn($series, $one, 1, ['title' => 'Folge A']);
    $b = episodeIn($series, $one, 2, ['title' => 'Folge B']);
    Episode::factory()->for($series)->for($one)->draft()->create(['number_in_season' => 3, 'title' => 'Entwurfsfolge']);
    $c = episodeIn($series, $two, 1, ['title' => 'Folge C']);

    $page = fn (Episode $e) => $this->get(ContentUrl::for($e->setRelation('series', $series)->load('season')))->assertOk();

    $page($a)->assertDontSee('Vorherige Episode')->assertSee('Nächste Episode')->assertSee('Folge B');
    $page($b)->assertSee('Vorherige Episode')->assertSee('Folge A')->assertSee('Nächste Episode')->assertSee('Folge C')->assertDontSee('Entwurfsfolge');
    $page($c)->assertSee('Vorherige Episode')->assertSee('Folge B')->assertDontSee('Nächste Episode');
});

it('shows an empty state for a season without published episodes', function () {
    $series = Series::factory()->create();
    $season = seasonOf($series);
    Episode::factory()->for($series)->for($season)->draft()->create();

    $this->get('/serien/'.$series->slug.'/staffel-1')->assertOk()->assertSee('Noch keine Episoden veröffentlicht.');
});

it('does not run n+1 queries on the season page', function () {
    $series = Series::factory()->create();
    $season = seasonOf($series);
    episodeIn($series, $season, 1);

    assertQueryCountStable('/serien/'.$series->slug.'/staffel-1', function () use ($series, $season) {
        foreach (range(2, 5) as $n) {
            $episode = episodeIn($series, $season, $n);
            $episode->addMedia(UploadedFile::fake()->image("c{$n}.jpg", 200, 100))->toMediaCollection('cover');
        }
        seasonOf($series, 2);
    });
});

it('does not run n+1 queries on the episode page', function () {
    $series = Series::factory()->create();
    $season = seasonOf($series);
    $episode = episodeIn($series, $season, 1);
    EpisodeViewership::factory()->for($episode)->create(['market' => Market::DE]);

    assertQueryCountStable('/serien/'.$series->slug.'/staffel-1/'.$episode->slug, function () use ($episode) {
        EpisodeViewership::factory()->for($episode)->count(3)->create(['market' => Market::US]);
        foreach (range(1, 3) as $n) {
            $episode->addMedia(UploadedFile::fake()->image("g{$n}.jpg", 200, 100))->toMediaCollection('gallery');
        }
    });
});
