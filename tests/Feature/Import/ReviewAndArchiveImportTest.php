<?php

use App\Enums\ArticleType;
use App\Enums\ReviewSubjectType;
use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\ReviewSubject;
use App\Publishing\PublicationStatus;
use Database\Seeders\StructureSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(StructureSeeder::class);
    $this->legacyRow('redakteure', ['id' => 3, 'vorname' => 'Erika', 'nachname' => 'Beispiel']);
});

/**
 * @return array<string, string> warning messages by legacy ref
 */
function importReviewsAndArchive(string ...$keys): array
{
    runImport('authors')->assertSuccessful();

    $path = storage_path('framework/testing/review-import.json');
    @mkdir(dirname($path), 0777, true);
    @unlink($path);
    test()->artisan('stvc:import', ['types' => $keys, '--report' => $path])->assertSuccessful();

    return collect(json_decode(file_get_contents($path), true)['warnings'])->pluck('message', 'legacy_ref')->all();
}

function film(array $values = []): int
{
    return test()->legacyRow('struktur_4', $values + [
        'titel' => 'Ein Film', 'vorschautext' => 'Kurz', 'inhalt' => '<p>Handlung</p>', 'kritik' => '<p>Gut</p>', 'fazit' => '<p>Ansehen</p>',
        'note' => 12, 'action' => 3, 'spannung' => 4, 'humor' => 0, 'erotik' => 1, 'anspruch' => 5,
        'regie' => 'Jane Doe', 'darsteller' => 'A, B', 'originaltitel' => 'A Movie', 'land' => 'USA', 'spielzeit' => 116, 'jahr' => 2002,
        'erstellungsdatum' => 1051783200, 'redakteur_id' => 3, 'aufrufe' => 5, 'aktiv' => '1',
    ]);
}

it('imports a film review with numeric scores and a rating from 0 to 10', function () {
    $id = film();
    importReviewsAndArchive('reviews');

    $article = Article::findByLegacy('stvcwebsite.struktur_4', $id);
    $subject = $article->reviewSubject;

    expect($article->type)->toBe(ArticleType::Review)
        ->and($article->title)->toBe('Ein Film')
        ->and($article->lead)->toBe('Kurz')
        ->and($article->status)->toBe(PublicationStatus::Published)
        ->and($article->slug_year)->toBe(2003)
        ->and($article->views)->toBe(5)
        ->and($article->authors->pluck('name')->all())->toBe(['Erika Beispiel'])
        ->and($article->body)->toContain('<p>Handlung</p>')
        ->and($article->body)->toContain('<h2>Kritik</h2>')
        ->and($article->body)->toContain('<h2>Fazit</h2>')
        ->and($subject->type)->toBe(ReviewSubjectType::Film)
        ->and($subject->title)->toBe('Ein Film')
        ->and($subject->scores)->toBe(['action' => 3, 'spannung' => 4, 'humor' => 0, 'erotik' => 1, 'anspruch' => 5])
        ->and((float) $subject->overall_score)->toBe(8.0)
        ->and($subject->details)->toMatchArray(['year' => 2002, 'country' => 'USA', 'runtime' => 116, 'director' => 'Jane Doe', 'cast' => 'A, B', 'original_title' => 'A Movie']);
});

it('leaves the rating empty for -1 and NULL and omits missing scores', function () {
    $none = film(['titel' => 'Ohne Note', 'note' => -1, 'humor' => null]);
    $null = film(['titel' => 'Null', 'note' => null, 'erstellungsdatum' => 1051783201]);
    importReviewsAndArchive('reviews');

    $subject = Article::findByLegacy('stvcwebsite.struktur_4', $none)->reviewSubject;

    expect($subject->overall_score)->toBeNull()
        ->and($subject->scores)->not->toHaveKey('humor')
        ->and(Article::findByLegacy('stvcwebsite.struktur_4', $null)->reviewSubject->overall_score)->toBeNull();
});

it('imports a book review with ISBN, publisher, pages, price and volume', function () {
    $id = test()->legacyRow('struktur_2', [
        'titel' => 'Ein Buch', 'vorschautext' => 'Kurz', 'inhalt' => '<p>Inhalt</p>', 'kritik' => '<p>Kritik</p>',
        'verlag' => 'Heyne Verlag', 'isbn' => '3-453-17945-5', 'seitenanzahl' => 218, 'preis' => 7.95, 'bandnummer' => 18,
        'erstellungsdatum' => 1051783200, 'redakteur_id' => 3, 'aktiv' => '1',
    ]);
    importReviewsAndArchive('reviews');

    $subject = Article::findByLegacy('stvcwebsite.struktur_2', $id)->reviewSubject;

    expect($subject->type)->toBe(ReviewSubjectType::Book)
        ->and($subject->details)->toBe(['isbn' => '3-453-17945-5', 'publisher' => 'Heyne Verlag', 'pages' => 218, 'price' => 7.95, 'volume' => 18])
        ->and($subject->scores)->toBeNull()
        ->and($subject->overall_score)->toBeNull();
});

it('imports a game review, keeping only http(s) websites and an ISO release date', function () {
    $ok = test()->legacyRow('struktur_13', [
        'titel' => 'Ein Spiel', 'vorschautext' => 'Kurz', 'beschreibung' => '<p>Beschreibung</p>', 'kritik' => '<p>K</p>', 'fazit' => '<p>F</p>',
        'note' => 9, 'grafik' => 3, 'sound' => 2, 'bedienung' => 3, 'spieltiefe' => 4, 'multiplayer' => 0,
        'genre' => 'Action', 'entwickler' => 'Dev', 'publisher' => 'Pub', 'mindeste_hardware' => 'P3', 'empfohlene_hardware' => 'P4',
        'releasetermin' => '21.09.2001', 'offiziellewebsite' => 'https://example.org/spiel',
        'erstellungsdatum' => 1051783200, 'redakteur_id' => 3, 'aktiv' => '1',
    ]);
    $bad = test()->legacyRow('struktur_13', [
        'titel' => 'Zweites Spiel', 'releasetermin' => 'bald', 'offiziellewebsite' => 'www.example.org', 'note' => 15,
        'erstellungsdatum' => 1051783201, 'aktiv' => '1',
    ]);
    $warnings = importReviewsAndArchive('reviews');

    $subject = Article::findByLegacy('stvcwebsite.struktur_13', $ok)->reviewSubject;

    expect($subject->type)->toBe(ReviewSubjectType::Game)
        ->and($subject->details)->toMatchArray([
            'developer' => 'Dev', 'publisher' => 'Pub', 'genre' => 'Action', 'release' => '2001-09-21',
            'website' => 'https://example.org/spiel', 'min_hardware' => 'P3', 'recommended_hardware' => 'P4',
        ])
        ->and($subject->scores)->toBe(['grafik' => 3, 'sound' => 2, 'bedienung' => 3, 'spieltiefe' => 4, 'multiplayer' => 0])
        ->and((float) $subject->overall_score)->toBe(6.0);

    $other = Article::findByLegacy('stvcwebsite.struktur_13', $bad)->reviewSubject;
    expect($other->details)->not->toHaveKey('website')
        ->and($other->details)->not->toHaveKey('release')
        ->and((float) $other->overall_score)->toBe(10.0)
        ->and($warnings)->toHaveKey("struktur_13:{$bad}");
});

// Probelauf (Task 12): struktur_13.titel ist nur "Review"/"Preview", das Spiel steht in der Artikelserie.
it('names game reviews after their game', function () {
    test()->legacyRow('artikelserien', ['id' => 15, 'titel' => '&quot;Elite Force&quot;-Addon']);
    runImport('articles')->assertSuccessful();
    $id = test()->legacyRow('struktur_13', ['titel' => 'Review', 'artikelserien_id' => 15, 'beschreibung' => 'Text', 'erstellungsdatum' => 1051783200, 'aktiv' => '1']);
    $plain = test()->legacyRow('struktur_13', ['titel' => 'Review', 'beschreibung' => 'Text', 'erstellungsdatum' => 1051783201, 'aktiv' => '1']);
    importReviewsAndArchive('reviews');

    $article = Article::findByLegacy('stvcwebsite.struktur_13', $id);

    expect($article->title)->toBe('Review ("Elite Force"-Addon)')
        ->and($article->reviewSubject->title)->toBe('"Elite Force"-Addon')
        ->and(Article::findByLegacy('stvcwebsite.struktur_13', $plain)->title)->toBe('Review');
});

it('imports reviews without title as skipped and inactive ones as drafts', function () {
    film(['titel' => '']);
    $draft = film(['titel' => 'Entwurf', 'aktiv' => '0', 'erstellungsdatum' => 1051783201]);
    importReviewsAndArchive('reviews');

    expect(Article::where('type', 'review')->count())->toBe(1)
        ->and(Article::findByLegacy('stvcwebsite.struktur_4', $draft)->status)->toBe(PublicationStatus::Draft);
});

it('does not create a second review subject and updates changed values', function () {
    $id = film();
    importReviewsAndArchive('reviews');
    runImport('reviews')->assertSuccessful();

    expect(ReviewSubject::count())->toBe(1);

    DB::connection('legacy')->table('struktur_4')->where('id', $id)->update(['note' => rawurlencode('15')]);
    runImport('reviews')->assertSuccessful();

    expect(ReviewSubject::count())->toBe(1)
        ->and((float) ReviewSubject::first()->overall_score)->toBe(10.0);
});

it('imports Technikcenter rows of rubric 12 into the technikcenter section', function () {
    $id = test()->legacyRow('struktur_5', [
        'rubriken_id' => 12, 'unterteilung_id' => 0, 'titel' => 'Ein Techniktext', 'einleitung' => 'x', 'inhalt' => '<p>Technik</p>',
        'erstellungsdatum' => 1051783200, 'aktiv' => '1',
    ]);
    test()->legacyRow('struktur_5', ['rubriken_id' => 4, 'titel' => 'Fokus', 'inhalt' => '<p>x</p>', 'erstellungsdatum' => 1051783200, 'aktiv' => '1']);
    importReviewsAndArchive('archive');

    $page = ArchivePage::findByLegacy('stvcwebsite.struktur_5', $id);

    expect(ArchivePage::count())->toBe(1)
        ->and($page->section->slug)->toBe('technikcenter')
        ->and($page->title)->toBe('Ein Techniktext')
        ->and($page->body)->toContain('<p>Technik</p>')
        ->and($page->status)->toBe(PublicationStatus::Published)
        ->and($page->published_at->year)->toBe(2003)
        ->and($page->slug)->toBe('ein-techniktext');

    runImport('archive')->assertSuccessful();
    expect(ArchivePage::count())->toBe(1);
});

it('imports recipes with Zutaten between both parts', function () {
    $id = test()->legacyRow('struktur_11', [
        'rubriken_id' => 22, 'titel' => 'Suppe', 'inhalt_teil1' => '<p>Vorwort</p>', 'zutatenliste' => '<ul><li>Wasser</li></ul>', 'inhalt_teil2' => '<p>Zubereitung</p>',
        'erstellungsdatum' => 1051783200, 'aktiv' => '1',
    ]);
    importReviewsAndArchive('archive');

    $page = ArchivePage::findByLegacy('stvcwebsite.struktur_11', $id);
    $body = (string) $page->body;

    expect($page->section->slug)->toBe('kochrezepte')
        ->and(strpos($body, 'Vorwort'))->toBeLessThan(strpos($body, 'Zutaten'))
        ->and(strpos($body, 'Zutaten'))->toBeLessThan(strpos($body, 'Wasser'))
        ->and(strpos($body, 'Wasser'))->toBeLessThan(strpos($body, 'Zubereitung'))
        ->and($body)->toContain('<h2>Zutaten</h2>');
});

it('prepends the Technikcenter intro to the body and stays unchanged on rerun', function () {
    $id = test()->legacyRow('struktur_5', [
        'rubriken_id' => 12, 'titel' => 'Mit Intro', 'einleitung' => 'Intro.', 'inhalt' => '<p>Text.</p>',
        'erstellungsdatum' => 1051783200, 'aktiv' => '1',
    ]);
    importReviewsAndArchive('archive');

    $body = (string) ArchivePage::findByLegacy('stvcwebsite.struktur_5', $id)->body;
    expect($body)->toStartWith('<p>Intro.</p>')->and($body)->toContain('Text.');

    $before = ArchivePage::findByLegacy('stvcwebsite.struktur_5', $id)->updated_at;
    runImport('archive')->assertSuccessful();
    expect(ArchivePage::count())->toBe(1)
        ->and((string) ArchivePage::findByLegacy('stvcwebsite.struktur_5', $id)->body)->toBe($body)
        ->and(ArchivePage::findByLegacy('stvcwebsite.struktur_5', $id)->updated_at->equalTo($before))->toBeTrue();
});

it('warns about an out-of-range note and leaves the rating empty', function () {
    $id = film(['note' => 99]);
    $warnings = importReviewsAndArchive('reviews');

    expect(Article::findByLegacy('stvcwebsite.struktur_4', $id)->reviewSubject->overall_score)->toBeNull()
        ->and($warnings["struktur_4:{$id}"])->toContain('Note 99 ausserhalb der Altskala');
});

it('omits the Zutaten heading without ingredients and the Kritik heading without critique', function () {
    $recipe = test()->legacyRow('struktur_11', [
        'titel' => 'Brot', 'inhalt_teil1' => '<p>Eins</p>', 'zutatenliste' => '', 'inhalt_teil2' => '<p>Zwei</p>',
        'erstellungsdatum' => 1051783200, 'aktiv' => '1',
    ]);
    $book = test()->legacyRow('struktur_2', [
        'titel' => 'Buch', 'inhalt' => '<p>Inhalt</p>', 'kritik' => '',
        'erstellungsdatum' => 1051783200, 'aktiv' => '1',
    ]);
    importReviewsAndArchive('archive', 'reviews');

    expect((string) ArchivePage::findByLegacy('stvcwebsite.struktur_11', $recipe)->body)->not->toContain('Zutaten')
        ->and((string) Article::findByLegacy('stvcwebsite.struktur_2', $book)->body)->not->toContain('Kritik');
});
