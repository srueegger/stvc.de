<?php

use App\Enums\Market;
use App\Import\Legacy\LegacyRubrics;
use App\Models\Character;
use App\Models\Episode;
use App\Models\EpisodeViewership;
use App\Publishing\PublicationStatus;
use Database\Seeders\StructureSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(StructureSeeder::class);
});

/**
 * ENT (serien 5, rubrics 28/48/49) with episodes 1 and 2, plus VOY (serien 1, rubric 20/46/47).
 */
function entWithEpisodes(): void
{
    test()->legacyRow('serien', ['id' => 5, 'titel' => 'Enterprise']);
    test()->legacyRow('serien', ['id' => 1, 'titel' => 'Raumschiff Voyager']);
    test()->legacyRow('episoden', ['id' => 10, 'serien_id' => 5, 'staffelnummer' => 1, 'episodennummer' => 1, 'titel' => 'Aufbruch']);
    test()->legacyRow('episoden', ['id' => 11, 'serien_id' => 5, 'staffelnummer' => 1, 'episodennummer' => 2, 'titel' => 'Ruhe']);
    test()->legacyRow('episoden', ['id' => 12, 'serien_id' => 1, 'staffelnummer' => 1, 'episodennummer' => 1, 'titel' => 'Der Fürsorger']);
    runImport('series', 'episodes')->assertSuccessful();
}

it('imports German viewership with millions converted to absolute viewers', function () {
    entWithEpisodes();
    $this->legacyRow('struktur_8', [
        'id' => 1, 'rubriken_id' => 48, 'episodennummer' => 2,
        'zuschauer3' => '4.21', 'marktanteil3' => '7.4', 'zuschauer1449' => '1.5', 'marktanteil1449' => '8.8',
        'ausstrahlungsdatum' => '19.10.2003', 'zusatzbemerkung' => 'Serienpremiere', 'mitteilung' => 'Sendezeit: freitags',
    ]);

    runImport('viewerships')->assertSuccessful();

    $episode = Episode::findByLegacy('stvcwebsite.episoden', 11);
    $row = EpisodeViewership::findByLegacy('stvcwebsite.struktur_8', 1);

    expect($row->episode_id)->toBe($episode->id)
        ->and($row->market)->toBe(Market::DE)
        ->and($row->viewers)->toBe(4_210_000)
        ->and($row->share)->toBe('7.40')
        ->and($row->viewers_14_49)->toBe(1_500_000)
        ->and($row->share_14_49)->toBe('8.80')
        ->and($row->aired_on->toDateString())->toBe('2003-10-19')
        ->and($row->note)->toBe("Serienpremiere\nSendezeit: freitags");
});

it('imports US viewership and nulls rank 0 and zero values', function () {
    entWithEpisodes();
    $this->legacyRow('struktur_9', [
        'id' => 1, 'rubriken_id' => 49, 'episodennummer' => 1,
        'nationalrating' => '2.40', 'nationalratingshare' => 4, 'rank' => 0, 'viewers' => '3.90',
        'overnightrating' => '3.40', 'overnightratingshare' => 5, 'ausstrahlungsdatum' => '09.01.2002',
    ]);
    $this->legacyRow('struktur_9', [
        'id' => 2, 'rubriken_id' => 49, 'episodennummer' => 2,
        'nationalrating' => '1.60', 'nationalratingshare' => 3, 'rank' => 104, 'viewers' => '0.00',
        'overnightrating' => '0.00', 'overnightratingshare' => 0,
    ]);

    runImport('viewerships')->assertSuccessful();

    $first = EpisodeViewership::findByLegacy('stvcwebsite.struktur_9', 1);
    expect($first->market)->toBe(Market::US)
        ->and($first->rating)->toBe('2.40')
        ->and($first->rating_share)->toBe('4.00')
        ->and($first->rank)->toBeNull()
        ->and($first->viewers)->toBe(3_900_000)
        ->and($first->overnight_rating)->toBe('3.40')
        ->and($first->overnight_share)->toBe('5.00');

    $second = EpisodeViewership::findByLegacy('stvcwebsite.struktur_9', 2);
    expect($second->rank)->toBe(104)
        ->and($second->viewers)->toBeNull()
        ->and($second->overnight_rating)->toBeNull()
        ->and($second->aired_on)->toBeNull();
});

it('nulls clamped values and invalid dates with a warning', function () {
    entWithEpisodes();
    $this->legacyRow('struktur_8', [
        'id' => 1, 'rubriken_id' => 48, 'episodennummer' => 1,
        'zuschauer3' => '1.25', 'marktanteil3' => '9.99', 'ausstrahlungsdatum' => '17.13.1999',
    ]);

    $path = storage_path('framework/testing/viewership-warnings.json');
    @mkdir(dirname($path), 0777, true);
    @unlink($path);
    test()->artisan('stvc:import', ['types' => ['viewerships'], '--report' => $path])->assertSuccessful();

    $row = EpisodeViewership::findByLegacy('stvcwebsite.struktur_8', 1);
    expect($row->viewers)->toBe(1_250_000)
        ->and($row->share)->toBeNull()
        ->and($row->aired_on)->toBeNull();

    $report = json_decode(file_get_contents($path), true);
    $warnings = collect($report['warnings'] ?? [])->where('legacy_ref', 'struktur_8:1');
    expect($warnings)->not->toBeEmpty()
        ->and($warnings->pluck('message')->implode(' '))->toContain('marktanteil3')->toContain('ausstrahlungsdatum');
});

it('skips viewership of unknown episodes, unknown rubrics and inactive rows', function () {
    entWithEpisodes();
    $this->legacyRow('struktur_8', ['id' => 1, 'rubriken_id' => 48, 'episodennummer' => 99, 'zuschauer3' => '1.0']);
    $this->legacyRow('struktur_8', ['id' => 2, 'rubriken_id' => 999, 'episodennummer' => 1, 'zuschauer3' => '1.0']);
    $this->legacyRow('struktur_8', ['id' => 3, 'rubriken_id' => 48, 'episodennummer' => 1, 'zuschauer3' => '1.0', 'aktiv' => '0']);

    runImport('viewerships')->assertSuccessful();

    expect(EpisodeViewership::count())->toBe(0);
});

it('does not duplicate viewership on a second run and updates changes', function () {
    entWithEpisodes();
    $this->legacyRow('struktur_8', ['id' => 1, 'rubriken_id' => 48, 'episodennummer' => 1, 'zuschauer3' => '1.00']);
    $this->legacyRow('struktur_9', ['id' => 1, 'rubriken_id' => 49, 'episodennummer' => 1, 'nationalrating' => '2.00']);

    runImport('viewerships')->assertSuccessful();
    runImport('viewerships')->assertSuccessful();

    expect(EpisodeViewership::count())->toBe(2);

    DB::connection('legacy')->table('struktur_8')->where('id', 1)->update(['zuschauer3' => '2.00']);
    runImport('viewerships')->assertSuccessful();

    expect(EpisodeViewership::count())->toBe(2)
        ->and(EpisodeViewership::findByLegacy('stvcwebsite.struktur_8', 1)->viewers)->toBe(2_000_000);
});

it('imports characters and attaches them to the series of their rubric', function () {
    entWithEpisodes();
    $this->legacyRow('struktur_7', [
        'id' => 1, 'rubriken_id' => 28, 'reihenfolge' => 3,
        'charaktername' => 'Malcolm Reed', 'schauspielername' => 'Dominic Keating',
        'vorschautext' => 'Der <b>Taktische</b> Offizier.',
        'biografie_charakter' => "Erster Absatz\n\nZweiter Absatz", 'biografie_schauspieler' => 'Geboren in Leicester.',
        'charakter_geburtsdatum' => '2117', 'charakter_geburtsort' => 'Erde', 'charakter_rang' => 'Lieutenant',
        'schauspieler_geburtsdatum' => '25.01.1969', 'schauspieler_geburtsort' => 'Leicester/England/UK',
        'erstellungsdatum' => 1_000_000_000, 'aktiv' => '1',
    ]);
    $this->legacyRow('struktur_7', [
        'id' => 2, 'rubriken_id' => 28, 'charaktername' => 'Entwurf', 'aktiv' => '0',
    ]);

    runImport('characters')->assertSuccessful();

    $reed = Character::findByLegacy('stvcwebsite.struktur_7', 1);
    expect($reed->name)->toBe('Malcolm Reed')
        ->and($reed->slug)->toBe('malcolm-reed')
        ->and($reed->actor_name)->toBe('Dominic Keating')
        ->and($reed->summary)->toBe('Der Taktische Offizier.')
        ->and($reed->biography_character)->toBe('<p>Erster Absatz</p><p>Zweiter Absatz</p>')
        ->and($reed->biography_actor)->toBe('<p>Geboren in Leicester.</p>')
        ->and($reed->birth_date_text)->toBe('2117')
        ->and($reed->birth_place)->toBe('Erde')
        ->and($reed->rank)->toBe('Lieutenant')
        ->and($reed->actor_birth_date->toDateString())->toBe('1969-01-25')
        ->and($reed->actor_birth_place)->toBe('Leicester/England/UK')
        ->and($reed->sort)->toBe(3)
        ->and($reed->status)->toBe(PublicationStatus::Published)
        ->and($reed->published_at)->not->toBeNull()
        ->and($reed->series->pluck('short_title')->all())->toBe(['ENT']);

    expect(Character::findByLegacy('stvcwebsite.struktur_7', 2)->status)->toBe(PublicationStatus::Draft);

    runImport('characters')->assertSuccessful();
    expect(Character::count())->toBe(2)
        ->and($reed->fresh()->series()->count())->toBe(1);
});

it('skips characters of unknown rubrics or without a name', function () {
    entWithEpisodes();
    $this->legacyRow('struktur_7', ['id' => 1, 'rubriken_id' => 999, 'charaktername' => 'Niemand']);
    $this->legacyRow('struktur_7', ['id' => 2, 'rubriken_id' => 28, 'charaktername' => '']);

    runImport('characters')->assertSuccessful();

    expect(Character::count())->toBe(0);
});

it('resolves episodes without queries after warm-up', function () {
    entWithEpisodes();
    $rubrics = new LegacyRubrics;
    $series = $rubrics->seriesForRubric(28);
    $expected = $rubrics->episodeByNumber($series, 2);
    expect($expected)->not->toBeNull();

    DB::connection()->enableQueryLog();
    DB::connection('legacy')->enableQueryLog();

    for ($i = 0; $i < 100; $i++) {
        expect($rubrics->episodeByNumber($series, 2)?->id)->toBe($expected->id);
        $rubrics->episodeByNumber($series, 77);
        $rubrics->seriesForRubric(28);
    }

    $count = count(DB::connection()->getQueryLog()) + count(DB::connection('legacy')->getQueryLog());
    // 77 is a new miss: at most the legacy-id map load was already done, so no query at all.
    expect($count)->toBe(0);
});
