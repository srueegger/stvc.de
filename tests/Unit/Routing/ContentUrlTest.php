<?php

use App\Enums\ArticleType;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Author;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Routing\ContentUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('builds the public url contract', function () {
    $voy = Series::factory()->create(['title' => 'Raumschiff Voyager']);
    $s1 = Season::factory()->for($voy)->create(['number' => 1]);
    $ep = Episode::factory()->for($voy)->create(['season_id' => $s1->id, 'title' => 'Der Fürsorger, Teil 1']);
    expect(ContentUrl::for($ep))->toBe('/serien/raumschiff-voyager/staffel-1/der-fuersorger-teil-1');
    $a = Article::factory()->news()->published('2015-02-27')->create(['title' => 'Tod einer Legende']);
    expect(ContentUrl::for($a))->toBe('/magazin/news/2015/tod-einer-legende');
});

it('builds series, film, character, archive and author urls', function () {
    $films = Series::factory()->create(['title' => 'Star Trek Filme', 'sort' => 7]);
    $voy = Series::factory()->create(['title' => 'Raumschiff Voyager', 'sort' => 1]);
    $film = Episode::factory()->for($films)->create(['season_id' => null, 'title' => 'Der Film']);
    $character = Character::factory()->create(['name' => 'Kathryn Janeway']);
    $character->series()->attach([$films->id, $voy->id]);
    $section = ArchiveSection::factory()->create(['title' => 'Technikcenter']);
    $page = ArchivePage::factory()->for($section, 'section')->create(['title' => 'Warpantrieb']);
    $author = Author::factory()->create(['name' => 'Erika Beispiel']);

    expect(ContentUrl::for($voy))->toBe('/serien/raumschiff-voyager')
        ->and(ContentUrl::for($film))->toBe('/serien/star-trek-filme/der-film')
        ->and(ContentUrl::for($character))->toBe('/serien/raumschiff-voyager/charaktere/kathryn-janeway')
        ->and(ContentUrl::for($section))->toBe('/archiv/technikcenter')
        ->and(ContentUrl::for($page))->toBe('/archiv/technikcenter/warpantrieb')
        ->and(ContentUrl::for($author))->toBe('/autoren/erika-beispiel');
});

it('maps every article type to its magazine segment', function (ArticleType $type, string $segment) {
    $article = Article::factory()->published('2003-05-01')->create(['type' => $type, 'title' => 'Ein Titel']);

    expect(ContentUrl::for($article))->toBe("/magazin/{$segment}/2003/ein-titel")
        ->and(ContentUrl::articleType($type))->toBe("/magazin/{$segment}");
})->with([
    [ArticleType::News, 'news'],
    [ArticleType::Focus, 'kolumnen'],
    [ArticleType::Review, 'rezensionen'],
    [ArticleType::Special, 'specials'],
]);

it('knows the overview pages', function () {
    expect(collect(['home', 'series', 'magazine', 'archive', 'community', 'imprint', 'search', 'team'])->mapWithKeys(fn ($k) => [$k => ContentUrl::overview($k)])->all())
        ->toBe(['home' => '/', 'series' => '/serien', 'magazine' => '/magazin', 'archive' => '/archiv', 'community' => '/community', 'imprint' => '/impressum', 'search' => '/suche', 'team' => '/team']);
});

it('rejects unknown overviews and models without url', function () {
    expect(fn () => ContentUrl::overview('nope'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => ContentUrl::for(Character::factory()->create()))->toThrow(InvalidArgumentException::class);
});
