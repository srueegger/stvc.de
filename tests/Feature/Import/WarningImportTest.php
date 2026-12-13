<?php

use App\Import\ImporterRegistry;
use App\Import\Importers\MemberImporter;
use App\Import\Importers\WarningImporter;
use App\Models\MemberWarning;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

/*
 * Alle Werte sind erfunden. Zeitstempel sind Unix-Sekunden wie in der Altdatenbank.
 */
const WARNING_IMPORT_TIME = 1_200_000_000;

beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    config(['stvc.legacy.public_html' => base_path('tests/Fixtures/Legacy/public_html')]);
});

/** A legacy member, imported. */
function warningImportMember(string $nickname): User
{
    $id = test()->legacyCommunityRow('users', [
        'nickname' => 'raw:'.$nickname,
        'passwort' => 'raw:xyGeheimHash',
        'zeit' => 1_000_000_000,
        'letzterlogin' => 1_100_000_000,
    ]);
    runImportersOnly(['members'], storage_path('framework/testing/warning-import-members.json'));

    return User::findByLegacy(MemberImporter::SOURCE, $id);
}

/** @param  array<string, mixed>  $values */
function warningImportRow(array $values): int
{
    return test()->legacyCommunityRow('users_delikte', [
        'nickname' => 'raw:warnnick',
        'stufe' => 1,
        'begruendung' => 'Beleidigung',
        'gueltig' => '1',
        'zeit' => WARNING_IMPORT_TIME,
        'moderator' => 'raw:warnmod',
        ...$values,
    ]);
}

/** @return array<string, mixed> */
function warningImportRun(): array
{
    return runImportersOnly(['warnings'], storage_path('framework/testing/warning-import.json'));
}

it('runs after the forum subscriptions', function () {
    $keys = app(ImporterRegistry::class)->keys();

    expect(array_search('warnings', $keys, true))->toBe(array_search('forum_subscriptions', $keys, true) + 1)
        ->and(app(ImporterRegistry::class)->map()['warnings'])->toBe(WarningImporter::class);
});

it('imports warnings with level, decoded reason, validity, time and moderator', function () {
    $warnnick = warningImportMember('warnnick');
    $warnmod = warningImportMember('warnmod');
    $active = warningImportRow(['stufe' => 2, 'begruendung' => 'Spam & Werbung im "Forum" – zweimal']);
    $old = warningImportRow(['stufe' => 1, 'gueltig' => '0', 'moderator' => 'raw:ohnekonto', 'zeit' => WARNING_IMPORT_TIME - 3600]);

    $report = warningImportRun();

    $first = MemberWarning::findByLegacy(WarningImporter::SOURCE, $active);
    $second = MemberWarning::findByLegacy(WarningImporter::SOURCE, $old);

    expect($report['counts']['warnings']['created'])->toBe(2)
        ->and($first->user_id)->toBe($warnnick->id)
        ->and($first->level)->toBe(2)
        ->and($first->reason)->toBe('Spam & Werbung im "Forum" – zweimal')
        ->and($first->is_active)->toBeTrue()
        ->and($first->issued_at->timestamp)->toBe(WARNING_IMPORT_TIME)
        ->and($first->issued_by_id)->toBe($warnmod->id)
        ->and($first->issued_by_name)->toBeNull()
        ->and($first->post_id)->toBeNull()
        ->and($second->is_active)->toBeFalse()
        ->and($second->issued_by_id)->toBeNull()
        ->and($second->issued_by_name)->toBe('ohnekonto');
});

it('leaves warnings unchanged on a second run', function () {
    warningImportMember('warnnick');
    warningImportRow([]);
    warningImportRow(['gueltig' => '0']);

    warningImportRun();
    $before = MemberWarning::query()->orderBy('id')->get()->toArray();
    $report = warningImportRun();

    expect($report['counts']['warnings']['created'])->toBe(0)
        ->and($report['counts']['warnings']['updated'])->toBe(0)
        ->and(collect($report['skip_reasons'])->where('type', 'warnings')->pluck('count', 'reason')->all())->toBe(['unchanged' => 2])
        ->and(MemberWarning::query()->orderBy('id')->get()->toArray())->toBe($before);
});

it('skips and counts warnings of nicknames without account', function () {
    warningImportMember('warnnick');
    warningImportRow([]);
    warningImportRow(['nickname' => 'raw:niemand']);
    warningImportRow(['nickname' => 'raw:niemand']);

    $report = warningImportRun();

    expect(MemberWarning::query()->count())->toBe(1)
        ->and(collect($report['skip_reasons'])->where('type', 'warnings')->pluck('count', 'reason')->all())->toBe(['nickname_unbekannt' => 2]);
});
