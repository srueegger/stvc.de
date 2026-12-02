<?php

use App\Enums\ArticleType;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\Author;
use App\Models\LegacyId;
use App\Models\Series;
use App\Models\Tag;
use App\Publishing\PublicationStatus;
use Database\Seeders\StructureSeeder;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(StructureSeeder::class);

    $this->legacyRow('serien', ['id' => 1, 'titel' => 'Raumschiff Voyager']);
    $this->legacyRow('redakteure', ['id' => 3, 'vorname' => 'Erika', 'nachname' => 'Beispiel']);
    $this->legacyRow('redakteure', ['id' => 4, 'vorname' => 'Max', 'nachname' => 'Muster']);

    foreach ([1 => 'Star Trek', 5 => 'Kolumne', 7 => 'Special'] as $id => $title) {
        $this->legacyRow('rubriken_unterteilungen', ['rubriken_id' => 9, 'unterteilung_id' => $id, 'titel' => $title]);
    }
    $this->legacyRow('rubriken_unterteilungen', ['rubriken_id' => 5, 'unterteilung_id' => 3, 'titel' => 'Voyager']);
});

function news(array $values = []): int
{
    return test()->legacyRow('struktur_17', $values + [
        'rubriken_id' => 9, 'unterteilung_id' => 1, 'schlagtitel' => 'Neu', 'titel' => 'Eine Meldung',
        'einleitung' => 'Kurz', 'inhalt' => '<p>Text</p>', 'quellenauswahl' => 0,
        'erstellungsdatum' => 1051783200, 'redakteur_id' => 3, 'aufrufe' => 12, 'aktiv' => '1',
    ]);
}

/**
 * Imports and returns the warning messages of the articles run keyed by legacy ref.
 *
 * @return array<string, string>
 */
function importArticles(): array
{
    runImport('authors', 'series')->assertSuccessful();

    $path = storage_path('framework/testing/article-import.json');
    @mkdir(dirname($path), 0777, true);
    @unlink($path);
    test()->artisan('stvc:import', ['types' => ['articles'], '--report' => $path])->assertSuccessful();

    return collect(json_decode(file_get_contents($path), true)['warnings'])->pluck('message', 'legacy_ref')->all();
}

it('imports a news item with tag, authors, views and the legacy index id', function () {
    $id = news(['redakteur_id' => 3, 'erstellungsdatum' => 1051783200]);
    importArticles();

    $article = Article::findByLegacy('stvcwebsite.struktur_17', $id);

    expect($article->type)->toBe(ArticleType::News)
        ->and($article->kicker)->toBe('Neu')
        ->and($article->title)->toBe('Eine Meldung')
        ->and($article->lead)->toBe('Kurz')
        ->and($article->views)->toBe(12)
        ->and($article->status)->toBe(PublicationStatus::Published)
        ->and($article->slug_year)->toBe(2003)
        ->and($article->tags->pluck('name')->all())->toBe(['Star Trek'])
        ->and($article->authors->pluck('name')->all())->toBe(['Erika Beispiel'])
        ->and(Article::findByLegacy('stvcwebsite.struktur_17.index', 1051783200)->id)->toBe($article->id);
});

it('turns the Kolumne subdivision into a focus article and Special into special', function () {
    $column = news(['unterteilung_id' => 5, 'titel' => 'Meine Kolumne']);
    $special = news(['unterteilung_id' => 7, 'titel' => 'Ein Special', 'erstellungsdatum' => 1051783201]);
    importArticles();

    $a = Article::findByLegacy('stvcwebsite.struktur_17', $column);

    expect($a->type)->toBe(ArticleType::Focus)
        ->and($a->tags)->toHaveCount(0)
        ->and(Article::findByLegacy('stvcwebsite.struktur_17', $special)->type)->toBe(ArticleType::Special);
});

it('imports inactive news as draft and news without date as draft with a warning', function () {
    $inactive = news(['aktiv' => '0']);
    $undated = news(['erstellungsdatum' => 0, 'titel' => 'Ohne Datum']);
    $warnings = importArticles();

    $a = Article::findByLegacy('stvcwebsite.struktur_17', $inactive);
    $b = Article::findByLegacy('stvcwebsite.struktur_17', $undated);

    expect($a->status)->toBe(PublicationStatus::Draft)
        ->and($b->status)->toBe(PublicationStatus::Draft)
        ->and(LegacyId::where('source', 'stvcwebsite.struktur_17.index')->count())->toBe(1);

    expect($warnings)->toHaveKey("struktur_17:{$undated}")->not->toHaveKey("struktur_17:{$inactive}");
});

it('gives news with the same title in the same year unique slugs', function () {
    $a = news(['titel' => 'Gleicher Titel', 'erstellungsdatum' => 1051783200]);
    $b = news(['titel' => 'Gleicher Titel', 'erstellungsdatum' => 1051783300]);
    importArticles();

    $slugs = [
        Article::findByLegacy('stvcwebsite.struktur_17', $a)->slug,
        Article::findByLegacy('stvcwebsite.struktur_17', $b)->slug,
    ];

    expect($slugs[0])->not->toBe($slugs[1])->and($slugs[0])->toBe('gleicher-titel');
});

it('takes the source from newsquellen and rejects non-http urls', function () {
    $this->legacyRow('newsquellen', ['id' => 2, 'quellenname' => 'TrekWeb', 'quellenurl' => 'http://www.trekweb.com']);
    $fromTable = news(['quellenauswahl' => 2]);
    $own = news(['quellenauswahl' => 0, 'quellenname' => 'Eigene', 'quellenurl' => 'https://example.org/a', 'erstellungsdatum' => 1051783201]);
    $evil = news(['quellenauswahl' => 0, 'quellenname' => 'Böse', 'quellenurl' => 'javascript:alert(1)', 'erstellungsdatum' => 1051783202]);
    $warnings = importArticles();

    $a = Article::findByLegacy('stvcwebsite.struktur_17', $fromTable);
    $b = Article::findByLegacy('stvcwebsite.struktur_17', $own);
    $c = Article::findByLegacy('stvcwebsite.struktur_17', $evil);

    expect($a->source_name)->toBe('TrekWeb')->and($a->source_url)->toBe('http://www.trekweb.com')
        ->and($b->source_url)->toBe('https://example.org/a')
        ->and($c->source_name)->toBe('Böse')->and($c->source_url)->toBeNull()
        ->and($warnings)->toHaveKey("struktur_17:{$evil}")->not->toHaveKey("struktur_17:{$own}");
});

it('warns about a duplicate file index and keeps the first mapping', function () {
    $first = news(['erstellungsdatum' => 1051783200]);
    $second = news(['erstellungsdatum' => 1051783200, 'titel' => 'Zweite']);
    $warnings = importArticles();

    expect($warnings)->toHaveKey("struktur_17:{$second}")->not->toHaveKey("struktur_17:{$first}")
        ->and(Article::findByLegacy('stvcwebsite.struktur_17', $second))->not->toBeNull()
        ->and(Article::findByLegacy('stvcwebsite.struktur_17.index', 1051783200)->id)
        ->toBe(Article::findByLegacy('stvcwebsite.struktur_17', $first)->id);
});

it('imports struktur_5 focus articles with tag and series', function () {
    $voy = $this->legacyRow('struktur_5', [
        'rubriken_id' => 5, 'unterteilung_id' => 3, 'titel' => 'Voyager-Focus', 'einleitung' => 'E', 'inhalt' => '<p>I</p>',
        'erstellungsdatum' => 1051783200, 'redakteur_id' => 4, 'aufrufe' => 5, 'aktiv' => '1',
    ]);
    $guide = $this->legacyRow('struktur_5', [
        'rubriken_id' => 20, 'unterteilung_id' => 2, 'titel' => 'Charakterguide', 'inhalt' => 'x',
        'erstellungsdatum' => 1051783201, 'aktiv' => '1',
    ]);
    $this->legacyRow('struktur_5', ['rubriken_id' => 12, 'unterteilung_id' => 0, 'titel' => 'Nicht importieren', 'erstellungsdatum' => 1051783202, 'aktiv' => '1']);
    importArticles();

    $a = Article::findByLegacy('stvcwebsite.struktur_5', $voy);
    $b = Article::findByLegacy('stvcwebsite.struktur_5', $guide);

    expect($a->type)->toBe(ArticleType::Focus)
        ->and($a->tags->pluck('name')->all())->toBe(['Voyager'])
        ->and($a->series->pluck('short_title')->all())->toBe(['VOY'])
        ->and($a->authors->pluck('name')->all())->toBe(['Max Muster'])
        ->and($b->series->pluck('short_title')->all())->toBe(['VOY'])
        ->and(Article::where('title', 'Nicht importieren')->exists())->toBeFalse()
        ->and(Series::count())->toBeGreaterThan(0);
});

it('imports an article series with its parts in order', function () {
    $series = $this->legacyRow('artikelserien', ['id' => 3, 'rubriken_id' => 6, 'unterteilung_id' => 2, 'titel' => '"Goodbye Voyager"', 'folgenanzahl' => 3]);

    foreach ([2, 1, 3] as $part) {
        $this->legacyRow('struktur_6', [
            'artikelserien_id' => $series, 'teilnummer' => $part, 'titel' => "Teil {$part}", 'inhalt' => 'x',
            'erstellungsdatum' => 1051783200 + $part, 'redakteur_id' => 3, 'redakteur_id_zusatz' => 4, 'aktiv' => '1',
        ]);
    }
    importArticles();

    $articleSeries = ArticleSeries::findByLegacy('stvcwebsite.artikelserien', $series);
    $parts = $articleSeries->articles;

    expect($articleSeries->title)->toBe('"Goodbye Voyager"')
        ->and($parts)->toHaveCount(3)
        ->and($parts->pluck('part_number')->all())->toBe([1, 2, 3])
        ->and($parts->pluck('title')->all())->toBe(['Teil 1', 'Teil 2', 'Teil 3'])
        ->and($parts->first()->type)->toBe(ArticleType::Focus)
        ->and($parts->first()->authors->pluck('name')->sort()->values()->all())->toBe(['Erika Beispiel', 'Max Muster']);
});

it('is idempotent', function () {
    news();
    news(['unterteilung_id' => 5, 'titel' => 'Kolumne', 'erstellungsdatum' => 1051783201]);
    $series = $this->legacyRow('artikelserien', ['id' => 3, 'rubriken_id' => 6, 'titel' => 'Serie']);
    $this->legacyRow('struktur_6', ['artikelserien_id' => $series, 'teilnummer' => 1, 'titel' => 'T1', 'erstellungsdatum' => 1051783300, 'aktiv' => '1']);
    $this->legacyRow('struktur_5', ['rubriken_id' => 5, 'unterteilung_id' => 3, 'titel' => 'F', 'erstellungsdatum' => 1051783400, 'aktiv' => '1']);
    importArticles();

    $counts = [Article::count(), ArticleSeries::count(), LegacyId::count(), Author::count(), Tag::count()];
    runImport('articles')->assertSuccessful();

    expect([Article::count(), ArticleSeries::count(), LegacyId::count(), Author::count(), Tag::count()])->toBe($counts);
});
