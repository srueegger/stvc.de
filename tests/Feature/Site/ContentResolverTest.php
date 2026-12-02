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
use App\Publishing\PublicationStatus;
use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use Illuminate\Database\Eloquent\Model;

function resolver(): ContentResolver
{
    return app(ContentResolver::class);
}

it('is a singleton', function () {
    expect(app(ContentResolver::class))->toBe(app(ContentResolver::class));
});

it('builds the additional series urls and maps segments back to types', function () {
    $voy = Series::factory()->create(['title' => 'Raumschiff Voyager']);
    $season = Season::factory()->for($voy)->create(['number' => 3]);

    expect(ContentUrl::for($season))->toBe('/serien/raumschiff-voyager/staffel-3')
        ->and(ContentUrl::seriesCharacters($voy))->toBe('/serien/raumschiff-voyager/charaktere')
        ->and(ContentUrl::seriesGallery($voy))->toBe('/serien/raumschiff-voyager/galerie')
        ->and(collect(ArticleType::cases())->every(fn (ArticleType $type) => ContentUrl::typeFromSegment(substr(ContentUrl::articleType($type), 9)) === $type))->toBeTrue()
        ->and(ContentUrl::typeFromSegment('focus'))->toBeNull()
        ->and(ContentUrl::typeFromSegment('unbekannt'))->toBeNull();
});

it('resolves every ContentUrl pattern back to its model', function () {
    $voy = Series::factory()->create(['title' => 'Raumschiff Voyager', 'sort' => 1]);
    $films = Series::factory()->create(['title' => 'Star Trek Filme', 'sort' => 2]);
    $season = Season::factory()->for($voy)->create(['number' => 1]);
    $episode = Episode::factory()->for($voy)->create(['season_id' => $season->id, 'title' => 'Der Fürsorger']);
    $film = Episode::factory()->for($films)->create(['season_id' => null, 'title' => 'Der Film']);
    $character = Character::factory()->create(['name' => 'Kathryn Janeway']);
    $character->series()->attach([$voy->id, $films->id]);
    $section = ArchiveSection::factory()->create(['title' => 'Technikcenter']);
    $page = ArchivePage::factory()->for($section, 'section')->create(['title' => 'Warpantrieb']);
    $author = Author::factory()->create(['name' => 'Erika Beispiel']);
    $articles = collect(ArticleType::cases())->map(fn (ArticleType $type) => Article::factory()->published('2010-04-01')->create(['type' => $type, 'title' => 'Gleicher Titel']));

    $models = [$voy, $films, $season, $episode, $film, $character, $section, $page, $author, ...$articles];

    foreach ($models as $model) {
        /** @var Model $model */
        $path = ContentUrl::for($model);
        expect(resolver()->resolve($path)?->is($model))->toBeTrue("{$path} löst nicht auf ".$model::class.' auf')
            ->and(resolver()->resolve($path.'/?x=1')?->is($model))->toBeTrue("{$path}/?x=1 löst nicht auf");
    }
});

it('returns null for unknown paths and reserved segments', function (string $path) {
    $voy = Series::factory()->create(['title' => 'Raumschiff Voyager']);
    Episode::factory()->for($voy)->create(['season_id' => null, 'title' => 'Charaktere']);
    Season::factory()->for($voy)->create(['number' => 1]);

    expect(resolver()->resolve($path))->toBeNull();
})->with([
    '/',
    '/serien',
    '/serien/gibt-es-nicht',
    '/serien/raumschiff-voyager/charaktere',
    '/serien/raumschiff-voyager/galerie',
    '/serien/raumschiff-voyager/staffel-2',
    '/serien/raumschiff-voyager/staffel-1/gibt-es-nicht',
    '/serien/raumschiff-voyager/charaktere/niemand',
    '/magazin/focus/2010/gleicher-titel',
    '/magazin/news/10/x',
    '/archiv/nichts',
    '/autoren/niemand',
    '/voyager/episode_1.php',
]);

it('requires the character to belong to the series of the path', function () {
    $voy = Series::factory()->create(['title' => 'Raumschiff Voyager']);
    Series::factory()->create(['title' => 'Deep Space Nine']);
    $character = Character::factory()->create(['name' => 'Kathryn Janeway']);
    $character->series()->attach($voy->id);

    expect(resolver()->resolve('/serien/deep-space-nine/charaktere/kathryn-janeway'))->toBeNull()
        ->and(resolver()->character('kathryn-janeway')?->is($character))->toBeTrue();
});

it('finds models regardless of their publication status', function () {
    $series = Series::factory()->create(['title' => 'Versteckt', 'is_visible' => false]);
    $article = Article::factory()->draft()->create(['type' => ArticleType::News, 'title' => 'Entwurf']);

    expect(resolver()->series('versteckt')?->is($series))->toBeTrue()
        ->and(resolver()->article(ArticleType::News, $article->slug_year, 'entwurf')?->is($article))->toBeTrue()
        ->and(resolver()->resolve(ContentUrl::for($article))?->is($article))->toBeTrue();
});

it('decides publicity', function () {
    $visible = Series::factory()->create();
    $hidden = Series::factory()->create(['is_visible' => false]);
    $published = fn (array $attributes = []) => Article::factory()->published(now()->subDay()->toDateTimeString())->create($attributes);

    // Publishable
    expect(resolver()->isPublic($published()))->toBeTrue()
        ->and(resolver()->isPublic(Article::factory()->draft()->create()))->toBeFalse()
        ->and(resolver()->isPublic(Article::factory()->create(['status' => PublicationStatus::Scheduled, 'published_at' => now()->addDay()])))->toBeFalse()
        ->and(resolver()->isPublic(Article::factory()->published(now()->addDay()->toDateTimeString())->create()))->toBeFalse()
        ->and(resolver()->isPublic(ArchivePage::factory()->published(now()->subDay()->toDateTimeString())->create()))->toBeTrue()
        ->and(resolver()->isPublic(ArchivePage::factory()->draft()->create()))->toBeFalse();

    // Episodes need a visible series
    expect(resolver()->isPublic(Episode::factory()->for($visible)->published(now()->subDay()->toDateTimeString())->create()))->toBeTrue()
        ->and(resolver()->isPublic(Episode::factory()->for($hidden)->published(now()->subDay()->toDateTimeString())->create()))->toBeFalse()
        ->and(resolver()->isPublic(Episode::factory()->for($visible)->draft()->create()))->toBeFalse();

    // Characters need at least one visible series
    $inHidden = Character::factory()->published(now()->subDay()->toDateTimeString())->create();
    $inHidden->series()->attach($hidden->id);
    $inBoth = Character::factory()->published(now()->subDay()->toDateTimeString())->create();
    $inBoth->series()->attach([$hidden->id, $visible->id]);
    expect(resolver()->isPublic($inHidden))->toBeFalse()
        ->and(resolver()->isPublic($inBoth))->toBeTrue();

    // Series, seasons, archive sections
    expect(resolver()->isPublic($visible))->toBeTrue()
        ->and(resolver()->isPublic($hidden))->toBeFalse()
        ->and(resolver()->isPublic(Season::factory()->for($visible)->create()))->toBeTrue()
        ->and(resolver()->isPublic(Season::factory()->for($hidden)->create()))->toBeFalse()
        ->and(resolver()->isPublic(ArchiveSection::factory()->create()))->toBeTrue();

    // Authors (ruling P4: flags set per create)
    $withArticle = Author::factory()->create(['is_public_profile' => false, 'is_anonymized' => false]);
    $published()->authors()->attach($withArticle);
    $withDraft = Author::factory()->create(['is_public_profile' => false, 'is_anonymized' => false]);
    Article::factory()->draft()->create()->authors()->attach($withDraft);
    $anonymized = Author::factory()->create(['is_public_profile' => true, 'is_anonymized' => true]);
    $published()->authors()->attach($anonymized);

    expect(resolver()->isPublic(Author::factory()->create(['is_public_profile' => true, 'is_anonymized' => false])))->toBeTrue()
        ->and(resolver()->isPublic($withArticle))->toBeTrue()
        ->and(resolver()->isPublic($withDraft))->toBeFalse()
        ->and(resolver()->isPublic(Author::factory()->create(['is_public_profile' => false, 'is_anonymized' => false])))->toBeFalse()
        ->and(resolver()->isPublic($anonymized))->toBeFalse();
});

it('finds fallbacks', function () {
    $visible = Series::factory()->create(['title' => 'Raumschiff Voyager']);
    $hidden = Series::factory()->create(['title' => 'Versteckt', 'is_visible' => false]);
    $section = ArchiveSection::factory()->create(['title' => 'Technikcenter']);

    $character = Character::factory()->create();
    $character->series()->attach([$hidden->id, $visible->id]);
    $orphanedCharacter = Character::factory()->create();
    $orphanedCharacter->series()->attach($hidden->id);

    expect(resolver()->fallbackFor(Episode::factory()->for($visible)->create()))->toBe('/serien/raumschiff-voyager')
        ->and(resolver()->fallbackFor(Episode::factory()->for($hidden)->create()))->toBe('/serien')
        ->and(resolver()->fallbackFor(Season::factory()->for($visible)->create()))->toBe('/serien/raumschiff-voyager')
        ->and(resolver()->fallbackFor(Season::factory()->for($hidden)->create()))->toBe('/serien')
        ->and(resolver()->fallbackFor($character))->toBe('/serien/raumschiff-voyager')
        ->and(resolver()->fallbackFor($orphanedCharacter))->toBe('/serien')
        ->and(resolver()->fallbackFor($hidden))->toBe('/serien')
        ->and(resolver()->fallbackFor(Article::factory()->create(['type' => ArticleType::Focus])))->toBe('/magazin/kolumnen')
        ->and(resolver()->fallbackFor(ArchivePage::factory()->for($section, 'section')->create()))->toBe('/archiv/technikcenter')
        ->and(resolver()->fallbackFor(Author::factory()->create()))->toBe('/team')
        ->and(resolver()->fallbackFor($section))->toBe('/');
});
