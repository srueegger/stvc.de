<?php

use App\Livewire\SiteSearch;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Models\Universe;
use App\Publishing\PublicationStatus;
use App\Search\GroupedSearch;
use App\Search\SearchUnavailable;
use Illuminate\Support\Facades\Log;
use Laravel\Scout\Builder as ScoutBuilder;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\CollectionEngine;

use function Pest\Livewire\livewire;

function searchSeries(string $slug = 'voyager', bool $visible = true): Series
{
    return Series::factory()->for(Universe::factory()->create())->create(['slug' => $slug, 'title' => ucfirst($slug), 'is_visible' => $visible]);
}

/** Je ein veroeffentlichter Treffer pro Typ. */
function searchSeedBorg(?Series $series = null): array
{
    $series ??= searchSeries();
    $season = Season::factory()->create(['series_id' => $series->id, 'number' => 1]);
    $episode = Episode::factory()->published()->create(['series_id' => $series->id, 'season_id' => $season->id, 'title' => 'Borg-Episode', 'synopsis' => 'Die Borg greifen an.']);
    $article = Article::factory()->published()->create(['title' => 'Borg-Artikel', 'lead' => 'Neues zu den Borg.']);
    $character = Character::factory()->published()->create(['name' => 'Borg-Charakter', 'summary' => 'Ein Borg.']);
    $character->series()->attach($series);
    $page = ArchivePage::factory()->published()->for(ArchiveSection::factory()->create(['title' => 'Technik']), 'section')->create(['title' => 'Borg-Archiv', 'body' => '<p>Borg Technik.</p>']);

    return compact('episode', 'article', 'character', 'page');
}

it('finds published content grouped by type', function () {
    searchSeedBorg();

    $this->get('/suche?q=Borg')->assertOk()
        ->assertSeeInOrder(['Episoden', 'Borg-Episode', 'Magazin', 'Borg-Artikel', 'Charaktere', 'Borg-Charakter', 'Archiv', 'Borg-Archiv'])
        ->assertSee('/serien/voyager/staffel-1/borg-episode', false);

    $groups = app(GroupedSearch::class)->search('Borg');
    expect(array_keys($groups))->toBe(['episode', 'article', 'character', 'archive'])
        ->and($groups['episode'])->toHaveCount(1);
});

it('never finds unpublished content', function () {
    $series = searchSeries();
    $hidden = searchSeries('verborgen', false);
    $season = Season::factory()->create(['series_id' => $series->id, 'number' => 1]);
    $hiddenSeason = Season::factory()->create(['series_id' => $hidden->id, 'number' => 1]);
    Article::factory()->draft()->create(['title' => 'Borg-Entwurf']);
    Article::factory()->published(now()->addDay()->toDateTimeString())->create(['title' => 'Borg-Geplant']);
    Episode::factory()->draft()->create(['series_id' => $series->id, 'season_id' => $season->id, 'title' => 'Borg-Episodenentwurf']);
    Episode::factory()->published()->create(['series_id' => $hidden->id, 'season_id' => $hiddenSeason->id, 'title' => 'Borg-Unsichtbar']);
    $character = Character::factory()->published()->create(['name' => 'Borg-Ohne-Serie']);
    $character->series()->attach($hidden);
    ArchivePage::factory()->draft()->create(['title' => 'Borg-Archiventwurf']);

    $this->get('/suche?q=Borg')->assertOk()
        ->assertDontSee('Borg-Entwurf')->assertDontSee('Borg-Geplant')->assertDontSee('Borg-Episodenentwurf')
        ->assertDontSee('Borg-Unsichtbar')->assertDontSee('Borg-Ohne-Serie')->assertDontSee('Borg-Archiventwurf')
        ->assertSee('Keine Treffer');
});

it('drops stale index entries that are no longer public', function () {
    $article = Article::factory()->published()->create(['title' => 'Borg-Veraltet']);
    // Der Index kennt den Treffer noch; in der Datenbank ist er laengst ein Entwurf.
    Article::withoutSyncingToSearch(fn () => $article->forceFill(['status' => PublicationStatus::Draft])->save());

    expect(app(GroupedSearch::class)->search('Borg')['article'])->toBeEmpty();
});

it('ignores too short terms', function () {
    searchSeedBorg();

    $this->get('/suche?q=a')->assertOk()
        ->assertSee('Bitte mindestens 2 Zeichen eingeben.')
        ->assertDontSee('Borg-Episode')->assertDontSee('data-test="group-', false);

    expect(collect(app(GroupedSearch::class)->search(' a '))->flatten()->all())->toBeEmpty();
});

it('shows a hint without a term', function () {
    $this->get('/suche')->assertOk()->assertSee('Was möchtest du im STVC finden?')->assertDontSee('Keine Treffer');
});

it('shows an empty state without results', function () {
    searchSeedBorg();

    $this->get('/suche?q=Romulaner')->assertOk()->assertSee('Keine Treffer für „Romulaner“')->assertDontSee('Borg-Episode');
});

it('reads the term from the url', function () {
    searchSeedBorg();

    $this->get('/suche?q=Borg')->assertOk()->assertSee('Borg-Artikel')->assertSee('value="Borg"', false);

    livewire(SiteSearch::class, ['q' => 'Borg'])->assertSee('Borg-Artikel');
    livewire(SiteSearch::class)->set('q', 'Borg')->assertSee('Borg-Artikel')->set('q', '')->assertDontSee('Borg-Artikel');
});

it('escapes the term and results', function () {
    Article::factory()->published()->create(['title' => 'Borg '.xss()]);

    assertEscaped($this->get('/suche?q='.urlencode(xss())));
    assertEscaped($this->get('/suche?q=Borg'));
    $this->get('/suche?q='.urlencode(xss()))->assertDontSee(xss(), false);
});

it('survives untrusted input', function () {
    searchSeedBorg();

    foreach ([
        '/suche?q[]=a&q[]=b',
        '/suche?q[x][y]=1',
        '/suche?q='.urlencode(str_repeat('Borg ', 2000)),
        '/suche?q='.urlencode('type = "episode" OR 1 = 1'),
        '/suche?q='.urlencode('" ] OR title EXISTS'),
        '/suche?q='.urlencode("\0\xff"),
        '/suche?q=%',
        '/suche?q=%00',
    ] as $url) {
        $this->get($url)->assertOk();
    }

    livewire(SiteSearch::class)->set('q', str_repeat('x', 5000))->assertOk();
});

it('is not indexed', function () {
    $this->get('/suche')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    $this->get('/suche?q=Borg')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
});

it('limits results per type', function () {
    Article::factory()->count(4)->published()->create(['lead' => 'Borg']);

    expect(app(GroupedSearch::class)->search('Borg', 2)['article'])->toHaveCount(2);

    config(['stvc.search.per_type' => 3]);
    expect(app(GroupedSearch::class)->search('Borg')['article'])->toHaveCount(3);
});

it('does not run n+1 queries', function () {
    $series = searchSeries();
    searchSeedBorg($series);

    // Der Collection-Treiber laedt zum "Indexieren" jedes Modell einzeln (Test-Artefakt, in Meilisearch
    // nicht vorhanden); gezaehlt werden nur Abfragen ausserhalb der Engine.
    $queries = 0;
    DB::listen(function () use (&$queries) {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            if (($frame['class'] ?? null) === CollectionEngine::class) {
                return;
            }
        }
        $queries++;
    });
    $count = function () use (&$queries): int {
        $queries = 0;
        $this->get('/suche?q=Borg')->assertOk();

        return $queries;
    };

    $before = $count();

    foreach (range(1, 4) as $i) {
        $other = searchSeries("serie-{$i}");
        $season = Season::factory()->create(['series_id' => $other->id, 'number' => 1]);
        Episode::factory()->published()->create(['series_id' => $other->id, 'season_id' => $season->id, 'title' => "Borg Folge {$i}"]);
        Article::factory()->published()->create(['title' => "Borg Artikel {$i}"]);
        $character = Character::factory()->published()->create(['name' => "Borg Figur {$i}"]);
        $character->series()->attach($other);
        ArchivePage::factory()->published()->for(ArchiveSection::factory()->create(), 'section')->create(['title' => "Borg Archiv {$i}"]);
    }

    expect($count())->toBe($before);
});

it('registers the route above the catch-all', function () {
    expect(route('search', [], false))->toBe('/suche');
});

it('keeps visible hits when hidden ones rank first', function () {
    config(['stvc.search.per_type' => 2]);
    $visible = searchSeries();
    $hidden = searchSeries('verborgen', false);
    $visibleSeason = Season::factory()->create(['series_id' => $visible->id, 'number' => 1]);
    $hiddenSeason = Season::factory()->create(['series_id' => $hidden->id, 'number' => 1]);

    foreach (['Eins', 'Zwei'] as $name) {
        Episode::factory()->published()->create(['series_id' => $visible->id, 'season_id' => $visibleSeason->id, 'title' => "Borg Sichtbar {$name}"]);
        $character = Character::factory()->published()->create(['name' => "Borg Figur {$name}"]);
        $character->series()->attach($visible);
    }

    foreach (range(1, 3) as $i) {
        Episode::factory()->published()->create(['series_id' => $hidden->id, 'season_id' => $hiddenSeason->id, 'title' => "Borg Versteckt {$i}"]);
        $character = Character::factory()->published()->create(['name' => "Borg Versteckte Figur {$i}"]);
        $character->series()->attach($hidden);
    }

    $groups = app(GroupedSearch::class)->search('Borg');

    expect($groups['episode']->pluck('title')->all())->toHaveCount(2)->each->toStartWith('Borg Sichtbar')
        ->and($groups['character'])->toHaveCount(2);
});

it('shows only the visible series of a character', function () {
    $visible = searchSeries('voyager');
    $hidden = searchSeries('verborgen', false);
    $character = Character::factory()->published()->create(['name' => 'Borg Doppelrolle']);
    $character->series()->attach([$hidden->id, $visible->id]);

    $this->get('/suche?q=Borg')->assertOk()
        ->assertSee('Borg Doppelrolle')->assertSee('/serien/voyager/charaktere/', false)
        ->assertSee('Voyager')->assertDontSee('Verborgen')->assertDontSee('/serien/verborgen/', false);
});

/** Scout-Treiber, dessen Suche wie ein nicht erreichbares Meilisearch scheitert. */
function searchUseFailingEngine(): void
{
    app(EngineManager::class)->extend('stvc-failing', fn () => new class extends CollectionEngine
    {
        public function search(ScoutBuilder $builder): mixed
        {
            throw new RuntimeException('Meilisearch nicht erreichbar');
        }
    });
    config(['scout.driver' => 'stvc-failing']);
}

it('shows a friendly hint when the search engine is unavailable', function () {
    Log::spy();
    searchUseFailingEngine();

    $this->get('/suche?q=Borg')->assertOk()
        ->assertSee('Die Suche ist gerade nicht verfügbar')
        ->assertDontSee('Keine Treffer');

    livewire(SiteSearch::class)->set('q', 'Borg')->assertOk()
        ->assertSee('Die Suche ist gerade nicht verfügbar');

    Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_contains($message, 'Suche'))->atLeast()->once();
});

it('reports engine failures as SearchUnavailable', function () {
    searchUseFailingEngine();

    expect(fn () => app(GroupedSearch::class)->search('Borg'))->toThrow(SearchUnavailable::class);
});
