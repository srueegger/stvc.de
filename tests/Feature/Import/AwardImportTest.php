<?php

use App\Import\Importers\MemberImporter;
use App\Models\Award;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

/*
 * Alle Werte sind erfunden. Award-Grafiken (winzig, erzeugt):
 * tests/Fixtures/Legacy/public_html/community/graphics/awards/{sponsor_neu.jpg,O_April.jpg,U_Mai.JPG}
 */
beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    config(['stvc.legacy.public_html' => base_path('tests/Fixtures/Legacy/public_html')]);
});

/**
 * Mitglieder und Awards importieren (Reihenfolge wie im Import).
 *
 * @return array<string, mixed>
 */
function awardImportRun(): array
{
    return runImportersOnly(['members', 'awards'], storage_path('framework/testing/award-import.json'));
}

function awardImportMember(string $nickname, ?string $awards): int
{
    return test()->legacyCommunityRow('users', [
        'nickname' => 'raw:'.$nickname,
        'passwort' => 'raw:xyGeheimHash',
        'zeit' => 1_000_000_000,
        'letzterlogin' => 1_100_000_000,
        'awards' => $awards === null ? null : 'raw:'.$awards,
    ]);
}

/** @return list<string> */
function awardImportKeys(int $legacyId): array
{
    return User::findByLegacy(MemberImporter::SOURCE, $legacyId)->awards()->pluck('key')->all();
}

it('imports the graphics as awards with image and name', function () {
    awardImportRun();

    expect(Award::query()->count())->toBe(3)
        ->and(Award::query()->where('key', 'sponsor_neu')->first()->name)->toBe('Sponsor neu')
        ->and(Award::query()->where('key', 'O_April')->first()->getFirstMedia('image'))->not->toBeNull()
        ->and(Award::query()->where('key', 'U_Mai')->first()->getFirstMedia('image')->getCustomProperty('legacy_path'))
        ->toBe('community/graphics/awards/U_Mai.JPG');
});

it('assigns the awards of a member in their old order', function () {
    $id = awardImportMember('Kirk', 'sponsor_neu,O_April');
    $none = awardImportMember('Spock', '0');
    $null = awardImportMember('Uhura', null);

    awardImportRun();

    expect(awardImportKeys($id))->toBe(['sponsor_neu', 'O_April'])
        ->and(awardImportKeys($none))->toBe([])
        ->and(awardImportKeys($null))->toBe([])
        ->and(DB::table('award_user')->count())->toBe(2);
});

it('changes nothing on a second run', function () {
    $id = awardImportMember('Kirk', 'sponsor_neu,O_April');
    awardImportRun();
    $imageId = Award::query()->where('key', 'O_April')->first()->getFirstMedia('image')->id;

    $report = awardImportRun();

    expect($report['counts']['awards']['created'])->toBe(0)
        ->and($report['counts']['awards']['updated'])->toBe(0)
        ->and($report['counts']['awards']['errors'])->toBe(0)
        ->and(Award::query()->count())->toBe(3)
        ->and(DB::table('award_user')->count())->toBe(2)
        ->and(awardImportKeys($id))->toBe(['sponsor_neu', 'O_April'])
        ->and(Award::query()->where('key', 'O_April')->first()->getFirstMedia('image')->id)->toBe($imageId);
});

it('replaces an award image only when the file changed', function () {
    $root = storage_path('framework/testing/award-graphics');
    File::deleteDirectory($root);
    File::ensureDirectoryExists("{$root}/community/graphics/awards");
    File::copy(base_path('tests/Fixtures/Legacy/public_html/community/graphics/awards/O_April.jpg'), "{$root}/community/graphics/awards/O_April.jpg");
    config(['stvc.legacy.public_html' => $root]);

    awardImportRun();
    $first = Award::query()->where('key', 'O_April')->first()->getFirstMedia('image');

    awardImportRun();
    expect(Award::query()->where('key', 'O_April')->first()->getFirstMedia('image')->id)->toBe($first->id);

    File::append("{$root}/community/graphics/awards/O_April.jpg", 'x');
    $report = awardImportRun();

    expect(Award::query()->where('key', 'O_April')->first()->getFirstMedia('image')->id)->not->toBe($first->id)
        ->and($report['counts']['awards']['updated'])->toBe(1);

    File::deleteDirectory($root);
});

it('ignores placeholders and duplicates, matches keys regardless of case and warns about unknown ones', function () {
    $id = awardImportMember('Kirk', 'u_mai,0,-Data-,o_april,U_MAI, ,verschwunden');

    $report = awardImportRun();

    expect(awardImportKeys($id))->toBe(['U_Mai', 'O_April']);

    $warnings = collect($report['warnings'])->where('legacy_ref', "users:{$id}")->pluck('message')->all();
    expect($warnings)->toHaveCount(1)
        ->and($warnings[0])->toContain('2 Award(s)')
        ->and($warnings[0])->not->toContain('Kirk')
        ->and($warnings[0])->not->toContain('verschwunden');
});

it('follows the old data for accounts that are not reclaimed', function () {
    $id = awardImportMember('Kirk', 'sponsor_neu,O_April');
    awardImportRun();

    DB::connection('legacy_community')->table('users')->where('id', $id)->update(['awards' => 'O_April,U_Mai']);
    awardImportRun();

    expect(awardImportKeys($id))->toBe(['O_April', 'U_Mai']);
});

it('adds missing awards to a reclaimed account but never takes one away', function () {
    $id = awardImportMember('Kirk', 'sponsor_neu');
    awardImportRun();
    User::findByLegacy(MemberImporter::SOURCE, $id)->forceFill(['claimed_at' => now()])->save();

    DB::connection('legacy_community')->table('users')->where('id', $id)->update(['awards' => 'O_April']);
    $report = awardImportRun();

    expect(awardImportKeys($id))->toBe(['sponsor_neu', 'O_April'])
        ->and($report['metrics']['awards']['zurueckgeholte_ergaenzt'] ?? null)->toBe(1);
});

it('gives a reclaimed account its awards when the assignment is missing', function () {
    $id = awardImportMember('Kirk', 'sponsor_neu');
    runImportersOnly(['members'], storage_path('framework/testing/award-import.json'));
    User::findByLegacy(MemberImporter::SOURCE, $id)->forceFill(['claimed_at' => now()])->save();

    awardImportRun();

    expect(awardImportKeys($id))->toBe(['sponsor_neu']);
});

it('assigns nothing to anonymized accounts and unknown members', function () {
    $id = awardImportMember('Kirk', 'sponsor_neu');
    awardImportMember('Geloescht', 'O_April');
    test()->legacyCommunityRow('users_geloescht', ['id' => 99, 'nickname' => 'raw:Geloescht']);
    runImportersOnly(['members'], storage_path('framework/testing/award-import.json'));
    User::findByLegacy(MemberImporter::SOURCE, $id)->forceFill(['anonymized_at' => now()])->save();

    awardImportRun();

    expect(DB::table('award_user')->count())->toBe(0);
});
