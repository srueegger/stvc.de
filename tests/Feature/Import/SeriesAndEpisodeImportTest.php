<?php

use App\Enums\SeriesType;
use App\Import\Legacy\LegacyRubrics;
use App\Models\Author;
use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Publishing\PublicationStatus;
use Database\Seeders\StructureSeeder;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(StructureSeeder::class);
});

/**
 * VOY (serien 1, Episodenguide-Rubrik 21) with two episodes; review only for episode 2.
 *
 * @param  array<string, mixed>  $review
 */
function voyagerWithReview(array $review = []): void
{
    test()->legacyRow('serien', ['id' => 1, 'titel' => 'Raumschiff Voyager']);
    test()->legacyRow('rubriken', ['id' => 21, 'titel' => 'Episodenguide', 'serien_id' => 1]);
    test()->legacyRow('episoden', [
        'id' => 1, 'serien_id' => 1, 'staffelnummer' => 1, 'episodennummer' => 1,
        'titel' => 'Der Fürsorger, Teil 1', 'erstausstrahlung_deutsch' => '21.06.1996',
    ]);
    test()->legacyRow('episoden', [
        'id' => 2, 'serien_id' => 1, 'staffelnummer' => 1, 'episodennummer' => 2,
        'titel' => 'Der Fürsorger, Teil 2', 'kurzinhalt' => 'Die Crew strandet.',
        'erstausstrahlung_deutsch' => '28.06.1996', 'erstausstrahlung_us' => '16.01.1995',
    ]);
    test()->legacyRow('struktur_3', [
        'id' => 501, 'rubriken_id' => 21, 'episodennummer' => 2,
        'inhalt' => 'Die Voyager wird verschleppt.',
        'kritik' => "Absatz eins\n\nAbsatz zwei",
        'fazit' => 'Gelungen.',
        'note' => 12,
        'originaltitel' => '"Caretaker, Part 2"',
        'regie' => 'Winrich Kolbe',
        'story' => 'Rick Berman',
        'drehbuch' => 'Michael Piller',
        'gaststars' => 'Basil Langton',
        'erstellungsdatum' => 1_000_000_000,
        'aktiv' => '1',
        ...$review,
    ]);
}

function importReportPath(string $name): string
{
    $path = storage_path("framework/testing/{$name}.json");
    @mkdir(dirname($path), 0777, true);
    @unlink($path);

    return $path;
}

it('imports series into the configured universes', function () {
    $this->legacyRow('serien', ['id' => 6, 'titel' => 'Farscape']);
    $this->legacyRow('serien', ['id' => 7, 'titel' => '"Star Trek"-Filme']);

    runImport('series')->assertSuccessful();

    $farscape = Series::findByLegacy('stvcwebsite.serien', 6);
    expect($farscape->universe->slug)->toBe('weitere-sci-fi')
        ->and($farscape->title)->toBe('Farscape')
        ->and($farscape->short_title)->toBe('FAR')
        ->and($farscape->type)->toBe(SeriesType::Series)
        ->and($farscape->year_start)->toBe(1999)
        ->and($farscape->is_visible)->toBeTrue();

    $films = Series::findByLegacy('stvcwebsite.serien', 7);
    expect($films->title)->toBe('"Star Trek"-Filme')
        ->and($films->type)->toBe(SeriesType::FilmSeries)
        ->and($films->universe->slug)->toBe('star-trek');
});

it('imports authors with their name only', function () {
    $this->legacyRow('redakteure', ['id' => 3, 'vorname' => 'Jürgen', 'nachname' => 'Muster', 'kuerzel' => 'jm']);

    runImport('authors')->assertSuccessful();

    $author = Author::findByLegacy('stvcwebsite.redakteure', 3);
    expect($author->name)->toBe('Jürgen Muster')
        ->and($author->is_public_profile)->toBeFalse()
        ->and($author->slug)->toBe('juergen-muster');
});

it('imports episodes with seasons, review and running number', function () {
    voyagerWithReview();

    runImport('series', 'episodes')->assertSuccessful();

    $e2 = Episode::findByLegacy('stvcwebsite.episoden', 2);
    expect($e2->number_overall)->toBe(2)
        ->and($e2->number_in_season)->toBe(2)
        ->and($e2->season->number)->toBe(1)
        ->and($e2->title)->toBe('Der Fürsorger, Teil 2')
        ->and($e2->synopsis)->toBe('Die Crew strandet.')
        ->and($e2->critique)->toContain('<p>')
        ->and($e2->critique)->toContain('Absatz zwei')
        ->and($e2->content)->toContain('verschleppt')
        ->and($e2->verdict)->toContain('Gelungen.')
        ->and((float) $e2->rating)->toBe(8.0)
        ->and($e2->original_title)->toBe('Caretaker, Part 2')
        ->and($e2->director)->toBe('Winrich Kolbe')
        ->and($e2->story_by)->toBe('Rick Berman')
        ->and($e2->written_by)->toBe('Michael Piller')
        ->and($e2->guest_stars)->toBe('Basil Langton')
        ->and($e2->aired_de->toDateString())->toBe('1996-06-28')
        ->and($e2->aired_us->toDateString())->toBe('1995-01-16')
        ->and($e2->status)->toBe(PublicationStatus::Published)
        ->and($e2->published_at->timestamp)->toBe(1_000_000_000)
        ->and($e2->created_by)->toBeNull()
        ->and(Episode::findByLegacy('stvcwebsite.struktur_3', 501)?->is($e2))->toBeTrue();
});

it('publishes episodes without review on their german air date', function () {
    voyagerWithReview();

    runImport('series', 'episodes')->assertSuccessful();

    $e1 = Episode::findByLegacy('stvcwebsite.episoden', 1);
    expect($e1->status)->toBe(PublicationStatus::Published)
        ->and($e1->published_at->toDateString())->toBe('1996-06-21')
        ->and($e1->critique)->toBeNull()
        ->and($e1->rating)->toBeNull();
});

it('keeps inactive reviews as drafts', function () {
    voyagerWithReview(['aktiv' => '0']);

    runImport('series', 'episodes')->assertSuccessful();

    expect(Episode::findByLegacy('stvcwebsite.episoden', 2)->status)->toBe(PublicationStatus::Draft)
        ->and(Episode::findByLegacy('stvcwebsite.episoden', 1)->status)->toBe(PublicationStatus::Published);
});

it('numbers episodes by the legacy episode number and matches reviews by it', function () {
    // Like TOS (starts at 0) and ENT (ids not in broadcast order).
    $this->legacyRow('serien', ['id' => 2, 'titel' => 'Raumschiff Enterprise']);
    $this->legacyRow('rubriken', ['id' => 45, 'titel' => 'Episodenguide', 'serien_id' => 2]);
    $this->legacyRow('episoden', ['id' => 351, 'serien_id' => 2, 'staffelnummer' => 1, 'episodennummer' => 0, 'titel' => 'Der Käfig']);
    $this->legacyRow('episoden', ['id' => 352, 'serien_id' => 2, 'staffelnummer' => 1, 'episodennummer' => 1, 'titel' => 'Das Letzte seiner Art']);
    $this->legacyRow('episoden', ['id' => 360, 'serien_id' => 2, 'staffelnummer' => 2, 'episodennummer' => 3, 'titel' => 'Dritte']);
    $this->legacyRow('episoden', ['id' => 355, 'serien_id' => 2, 'staffelnummer' => 2, 'episodennummer' => 2, 'titel' => 'Zweite']);
    $this->legacyRow('struktur_3', ['id' => 1, 'rubriken_id' => 45, 'episodennummer' => 1, 'originaltitel' => 'The Man Trap', 'note' => -1]);
    $this->legacyRow('struktur_3', ['id' => 2, 'rubriken_id' => 45, 'episodennummer' => 2, 'originaltitel' => 'Second']);

    runImport('series', 'episodes')->assertSuccessful();

    $byTitle = Episode::all()->keyBy('title');
    expect($byTitle['Der Käfig']->number_overall)->toBe(1)
        ->and($byTitle['Das Letzte seiner Art']->number_overall)->toBe(2)
        ->and($byTitle['Das Letzte seiner Art']->original_title)->toBe('The Man Trap')
        ->and($byTitle['Das Letzte seiner Art']->rating)->toBeNull()
        ->and($byTitle['Der Käfig']->original_title)->toBeNull()
        ->and($byTitle['Zweite']->number_overall)->toBe(3)
        ->and($byTitle['Zweite']->number_in_season)->toBe(1)
        ->and($byTitle['Zweite']->original_title)->toBe('Second')
        ->and($byTitle['Dritte']->number_overall)->toBe(4)
        ->and($byTitle['Dritte']->number_in_season)->toBe(2)
        ->and($byTitle['Dritte']->season->number)->toBe(2);

    $rubrics = new LegacyRubrics;
    $tos = $rubrics->seriesForRubric(45);
    expect($tos->is(Series::findByLegacy('stvcwebsite.serien', 2)))->toBeTrue()
        ->and($rubrics->episodeByNumber($tos, 0)->is($byTitle['Der Käfig']))->toBeTrue()
        ->and($rubrics->episodeByNumber($tos, 3)->is($byTitle['Dritte']))->toBeTrue()
        ->and($rubrics->episodeByNumber($tos, 99))->toBeNull()
        ->and($rubrics->seriesForRubric(9999))->toBeNull();
});

it('imports films without seasons', function () {
    $this->legacyRow('serien', ['id' => 7, 'titel' => '"Star Trek"-Filme']);
    $this->legacyRow('episoden', ['id' => 771, 'serien_id' => 7, 'staffelnummer' => 1, 'episodennummer' => 1, 'titel' => 'Star Trek: Der Film']);

    runImport('series', 'episodes')->assertSuccessful();

    $film = Episode::findByLegacy('stvcwebsite.episoden', 771);
    expect($film->season_id)->toBeNull()
        ->and($film->number_in_season)->toBeNull()
        ->and($film->number_overall)->toBe(1)
        ->and(Season::count())->toBe(0);
});

it('is idempotent', function () {
    voyagerWithReview();
    $this->legacyRow('redakteure', ['id' => 3, 'vorname' => 'Anna', 'nachname' => 'Beispiel']);

    runImport('authors', 'series', 'episodes')->assertSuccessful();
    $path = importReportPath('report-episodes-idem');
    $this->artisan('stvc:import', ['types' => ['authors', 'series', 'episodes'], '--report' => $path])->assertSuccessful();

    expect(Episode::count())->toBe(2)
        ->and(Season::count())->toBe(1)
        ->and(Series::count())->toBe(1)
        ->and(Author::count())->toBe(1);

    $counts = json_decode(file_get_contents($path), true)['counts'];
    foreach (['authors', 'series', 'episodes'] as $type) {
        expect($counts[$type]['created'])->toBe(0)
            ->and($counts[$type]['updated'])->toBe(0)
            ->and($counts[$type]['errors'])->toBe(0);
    }
    @unlink($path);
});

it('warns about ratings outside the scale', function () {
    voyagerWithReview(['note' => 99]);
    $path = importReportPath('report-episodes-rating');

    $this->artisan('stvc:import', ['types' => ['series', 'episodes'], '--report' => $path])->assertSuccessful();

    expect(Episode::findByLegacy('stvcwebsite.episoden', 2)->rating)->toBeNull();
    $data = json_decode(file_get_contents($path), true);
    expect($data['counts']['episodes']['warnings'])->toBe(1)
        ->and($data['warnings'][0]['legacy_ref'])->toBe('struktur_3:501')
        ->and($data['warnings'][0]['message'])->toContain('99');
    @unlink($path);
});

it('looks up authors and subdivisions', function () {
    $this->legacyRow('redakteure', ['id' => 3, 'vorname' => 'Anna', 'nachname' => 'Beispiel']);
    $this->legacyRow('rubriken_unterteilungen', ['id' => 184, 'rubriken_id' => 2, 'unterteilung_id' => 1, 'titel' => 'Raumschiff Voyager']);
    $this->legacyRow('rubriken_unterteilungen', ['id' => 177, 'rubriken_id' => 9, 'unterteilung_id' => 1, 'titel' => 'Star Trek']);

    runImport('authors')->assertSuccessful();

    $rubrics = new LegacyRubrics;
    expect($rubrics->authorForEditor(3)->name)->toBe('Anna Beispiel')
        ->and($rubrics->authorForEditor(null))->toBeNull()
        ->and($rubrics->authorForEditor(0))->toBeNull()
        ->and($rubrics->subdivisionTitle(184))->toBe('Raumschiff Voyager')
        ->and($rubrics->subdivisionTitle(1, rubricId: 9))->toBe('Star Trek')
        ->and($rubrics->subdivisionTitle(999))->toBeNull();
});
