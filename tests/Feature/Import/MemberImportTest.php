<?php

use App\Import\Importers\MemberImporter;
use App\Import\Legacy\LegacyNickname;
use App\Members\AvatarFiles;
use App\Models\Profile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

/*
 * Alle Werte sind erfunden. Avatar-Fixture: tests/Fixtures/Legacy/public_html/community/graphics/usergraphics/Kirk.JPG
 */
beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    config(['stvc.legacy.public_html' => base_path('tests/Fixtures/Legacy/public_html')]);
});

/**
 * Fuehrt nur den Mitglieder-Import aus und liefert den Bericht.
 *
 * @return array<string, mixed>
 */
function memberImportRun(): array
{
    return runImportersOnly(['members'], storage_path('framework/testing/member-import.json'));
}

/**
 * Legt ein Altmitglied an; Texte werden wie im Altsystem kodiert, Nickname und E-Mail roh.
 *
 * @param  array<string, mixed>  $values
 */
function memberImportLegacyUser(string $nickname, array $values = []): int
{
    return test()->legacyCommunityRow('users', [
        'nickname' => 'raw:'.$nickname,
        'passwort' => 'raw:xyGeheimHash',
        'zeit' => 1_000_000_000,
        'letzterlogin' => 1_100_000_000,
        ...$values,
    ]);
}

/**
 * @param  array<string, mixed>  $report
 * @return list<string>
 */
function memberImportWarnings(array $report, int $legacyId): array
{
    return collect($report['warnings'])->where('legacy_ref', "users:{$legacyId}")->pluck('message')->values()->all();
}

it('imports a member with all fields and leaves sensitive fields out', function () {
    $id = memberImportLegacyUser('Kirk', [
        'email' => 'raw: Kirk@Example.TEST ',
        'alter_angabe' => 'raw:1980-03-22',
        'wohnort' => 'Raumstation Süd',
        'hobbies' => 'Schach & Lesen',
        'serie' => 'Voyager',
        'film' => 'Der erste Kontakt',
        'charakter' => 'Seven',
        'musik' => 'raw:kirk.mid',
        'musikangabe' => 'Synthwave',
        'homepage' => 'https://kirk.example.test/',
        'homepagename' => 'Kirks Seite',
        'motto' => 'Mutig voran',
        'punkte' => 4321,
        'bonuspunkte' => 12,
        'familiepunkte' => 34,
        'aktivitaetsquote' => 56.4,
        'charakterpunkte' => 78,
        'rang' => 'Commander',
        'administration' => '0',
        'forummoderation' => '1',
        'ip' => 'raw:203.0.113.77',
        'groesse' => 18731,
        'gewicht' => 9377,
        'bmi' => 26.613,
        'geschlecht' => 'raw:maennlich',
        'reset_token' => 'raw:tok3n4711xyz',
        'original_passwort' => 'raw:altesKlartext99',
        'zeit' => 1_000_000_000,
        'letzterlogin' => 1_200_000_000,
    ]);

    $report = memberImportRun();

    $user = User::findByLegacy(MemberImporter::SOURCE, $id);
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Kirk')
        ->and($user->email)->toBe('kirk@example.test')
        ->and($user->password)->toBeNull()
        ->and($user->claimed_at)->toBeNull()
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->is_legacy)->toBeTrue()
        ->and($user->isLegacyUnclaimed())->toBeTrue()
        ->and($user->legacy_registered_at->equalTo(CarbonImmutable::createFromTimestamp(1_000_000_000)))->toBeTrue()
        ->and($user->last_login_at->equalTo(CarbonImmutable::createFromTimestamp(1_200_000_000)))->toBeTrue()
        ->and($user->points)->toBe(4321)
        ->and($user->bonus_points)->toBe(12)
        ->and($user->family_points)->toBe(34)
        ->and($user->activity_rate)->toBe(56.4)
        ->and($user->legacy_character_points)->toBe(78)
        ->and($user->legacy_rank)->toBe('Commander')
        ->and($user->pending_roles)->toBe(['moderator'])
        ->and($user->getRoleNames()->all())->toBe([]);

    $profile = $user->profile;
    expect($profile)->not->toBeNull()
        ->and($profile->birthday->format('Y-m-d'))->toBe('1980-03-22')
        ->and($profile->location)->toBe('Raumstation Süd')
        ->and($profile->hobbies)->toBe('Schach & Lesen')
        ->and($profile->favorite_series)->toBe('Voyager')
        ->and($profile->favorite_film)->toBe('Der erste Kontakt')
        ->and($profile->favorite_character)->toBe('Seven')
        ->and($profile->favorite_music)->toBe('Synthwave')
        ->and($profile->homepage_url)->toBe('https://kirk.example.test/')
        ->and($profile->homepage_name)->toBe('Kirks Seite')
        ->and($profile->motto)->toBe('Mutig voran')
        ->and($profile->birthday_visibility->value)->toBe('private')
        ->and($profile->location_visibility->value)->toBe('private');

    $stored = json_encode([
        DB::table('users')->get()->all(),
        DB::table('profiles')->get()->all(),
    ]);

    foreach (['203.0.113.77', '18731', '9377', '26.61', 'maennlich', 'tok3n4711xyz', 'altesKlartext99', 'xyGeheimHash', 'kirk.mid'] as $secret) {
        expect($stored)->not->toContain($secret);
    }

    expect($report['counts']['members']['created'])->toBe(1)
        ->and($report['counts']['members']['errors'])->toBe(0);
});

it('does not create accounts for deleted members', function () {
    memberImportLegacyUser('Weg');
    test()->legacyCommunityRow('users_geloescht', ['nickname' => 'raw:weg ', 'grund' => 'Wunsch', 'zeit' => 1_300_000_000]);

    $report = memberImportRun();

    expect(User::query()->where('name', 'Weg')->exists())->toBeFalse()
        ->and(collect($report['skip_reasons'])->firstWhere('reason', 'geloescht')['count'])->toBe(1);
});

it('gives a duplicate address only to the account with the latest login', function () {
    $old = memberImportLegacyUser('Alt', ['email' => 'raw:Doppelt@Example.test', 'letzterlogin' => 1_100_000_000]);
    $new = memberImportLegacyUser('Neu', ['email' => 'raw:doppelt@example.TEST ', 'letzterlogin' => 1_400_000_000]);

    $report = memberImportRun();

    expect(User::findByLegacy(MemberImporter::SOURCE, $new)->email)->toBe('doppelt@example.test')
        ->and(User::findByLegacy(MemberImporter::SOURCE, $old)->email)->toBeNull();

    $warnings = memberImportWarnings($report, $old);
    expect($warnings)->toHaveCount(1)
        ->and(implode(' ', $warnings))->not->toContain('doppelt@');
});

it('drops invalid addresses with a warning that does not name them', function () {
    $id = memberImportLegacyUser('Kaputt', ['email' => 'raw:kein-at-zeichen.test']);

    $report = memberImportRun();

    expect(User::findByLegacy(MemberImporter::SOURCE, $id)->email)->toBeNull();

    $warnings = memberImportWarnings($report, $id);
    expect($warnings)->toHaveCount(1)
        ->and($warnings[0])->not->toContain('kein-at-zeichen');
});

it('only notes legacy roles as pending', function () {
    $id = memberImportLegacyUser('Chefin', ['administration' => '1']);

    memberImportRun();

    $user = User::findByLegacy(MemberImporter::SOURCE, $id);
    expect($user->pending_roles)->toBe(['admin'])
        ->and($user->hasRole('admin'))->toBeFalse()
        ->and($user->isTeamMember())->toBeFalse();
});

it('drops invalid birthdays with a warning that does not name them', function () {
    $zero = memberImportLegacyUser('Nullig');
    DB::connection('legacy_community')->statement("SET SESSION sql_mode = ''");
    DB::connection('legacy_community')->table('users')->where('id', $zero)->update(['alter_angabe' => '0000-00-00']);
    // Das Altsystem setzt bei der Anmeldung das Anmeldedatum als Geburtsdatum.
    $placeholder = memberImportLegacyUser('Platzhalter', ['zeit' => 1_000_000_000, 'alter_angabe' => 'raw:'.CarbonImmutable::createFromTimestamp(1_000_000_000, config('app.timezone'))->format('Y-m-d')]);

    $report = memberImportRun();

    foreach ([$zero, $placeholder] as $id) {
        expect(User::findByLegacy(MemberImporter::SOURCE, $id)->profile->birthday)->toBeNull();
        $warnings = memberImportWarnings($report, $id);
        expect($warnings)->toHaveCount(1)
            ->and($warnings[0])->not->toMatch('/\d{4}/');
    }
});

it('attaches the avatar regardless of the file name case', function () {
    $id = memberImportLegacyUser('kirk');
    $other = memberImportLegacyUser('Spock');

    memberImportRun();

    $media = User::findByLegacy(MemberImporter::SOURCE, $id)->getFirstMedia('avatar');
    expect($media)->not->toBeNull()
        ->and($media->getCustomProperty('legacy_path'))->toBe('community/graphics/usergraphics/Kirk.JPG')
        ->and(User::findByLegacy(MemberImporter::SOURCE, $other)->getFirstMedia('avatar'))->toBeNull();

    // P13: private original, random file name, never the nickname.
    expect($media->disk)->toBe(AvatarFiles::DISK)
        ->and($media->file_name)->toMatch('/^[0-9a-f]{32}\.jpg$/')
        ->and($media->name)->toBe('avatar')
        ->and(Storage::disk('public')->allFiles())->each->not->toContain('irk');
});

it('replaces the avatar only when the file changed', function () {
    $root = storage_path('framework/testing/member-avatars');
    File::deleteDirectory($root);
    File::ensureDirectoryExists("{$root}/community/graphics/usergraphics");
    File::copy(base_path('tests/Fixtures/Legacy/public_html/community/graphics/usergraphics/Kirk.JPG'), "{$root}/community/graphics/usergraphics/kirk.jpg");
    config(['stvc.legacy.public_html' => $root]);
    $id = memberImportLegacyUser('Kirk');

    memberImportRun();
    $first = User::findByLegacy(MemberImporter::SOURCE, $id)->getFirstMedia('avatar');

    $report = memberImportRun();
    expect(User::findByLegacy(MemberImporter::SOURCE, $id)->getFirstMedia('avatar')->id)->toBe($first->id)
        ->and($report['counts']['members']['updated'])->toBe(0);

    File::append("{$root}/community/graphics/usergraphics/kirk.jpg", 'x');
    $report = memberImportRun();

    expect(User::findByLegacy(MemberImporter::SOURCE, $id)->getFirstMedia('avatar')->id)->not->toBe($first->id)
        ->and($report['counts']['members']['updated'])->toBe(1);

    File::deleteDirectory($root);
});

it('changes nothing on a second run', function () {
    memberImportLegacyUser('Kirk', ['email' => 'raw:kirk@example.test', 'motto' => 'Mutig voran', 'alter_angabe' => 'raw:1980-03-22']);
    memberImportLegacyUser('Janeway', ['email' => 'raw:janeway@example.test', 'administration' => '1']);

    memberImportRun();
    $report = memberImportRun();

    expect($report['counts']['members']['created'])->toBe(0)
        ->and($report['counts']['members']['updated'])->toBe(0)
        ->and($report['counts']['members']['errors'])->toBe(0)
        ->and(collect($report['skip_reasons'])->firstWhere('reason', 'unchanged')['count'])->toBe(2)
        ->and(User::query()->count())->toBe(2)
        ->and(Profile::query()->count())->toBe(2);
});

it('leaves a reclaimed account untouched', function () {
    $id = memberImportLegacyUser('Kirk', ['email' => 'raw:kirk@example.test', 'motto' => 'Mutig voran']);
    memberImportRun();

    $user = User::findByLegacy(MemberImporter::SOURCE, $id);
    $user->forceFill(['claimed_at' => now(), 'email' => 'neu@example.test'])->save();
    $user->profile->update(['motto' => 'Neues Motto']);

    memberImportRun();

    $user->refresh();
    expect($user->profile->motto)->toBe('Neues Motto')
        ->and($user->email)->toBe('neu@example.test')
        ->and($user->claimed_at)->not->toBeNull();
});

it('skips a legacy account whose nickname belongs to a team account with another address', function () {
    $admin = User::factory()->withRole('admin')->create(['name' => 'Admin', 'email' => 'team@example.test']);
    $id = memberImportLegacyUser('aDMIN', ['email' => 'raw:alt@example.test', 'motto' => 'Altes Motto']);

    $report = memberImportRun();

    expect(User::findByLegacy(MemberImporter::SOURCE, $id))->toBeNull()
        ->and(User::query()->count())->toBe(1)
        ->and($admin->fresh()->email)->toBe('team@example.test')
        ->and($admin->fresh()->is_legacy)->toBeFalse()
        ->and($admin->fresh()->profile)->toBeNull()
        ->and(memberImportWarnings($report, $id))->toHaveCount(1);
});

it('merges a legacy account into the team account with the same nickname and address', function () {
    $admin = User::factory()->withRole('admin')->create(['name' => 'Admin', 'email' => 'team@example.test', 'claimed_at' => null]);
    $password = $admin->password;
    $id = memberImportLegacyUser('aDMIN', [
        'email' => 'raw: Team@Example.TEST',
        'motto' => 'Altes Motto',
        'punkte' => 777,
        'forummoderation' => '1',
    ]);

    $report = memberImportRun();

    $merged = User::findByLegacy(MemberImporter::SOURCE, $id);
    expect($merged?->id)->toBe($admin->id)
        ->and(User::query()->count())->toBe(1)
        ->and($merged->name)->toBe('Admin')
        ->and($merged->email)->toBe('team@example.test')
        ->and($merged->password)->toBe($password)
        ->and($merged->email_verified_at)->not->toBeNull()
        ->and($merged->is_legacy)->toBeTrue()
        ->and($merged->claimed_at)->not->toBeNull()
        ->and($merged->points)->toBe(777)
        ->and($merged->pending_roles)->toBe(['moderator'])
        ->and($merged->getRoleNames()->all())->toBe(['admin'])
        ->and($merged->profile->motto)->toBe('Altes Motto')
        ->and($report['metrics']['members']['mit_teamkonto_zusammengefuehrt'])->toBe(1);

    $second = memberImportRun();

    expect($second['counts']['members']['created'])->toBe(0)
        ->and($second['counts']['members']['updated'])->toBe(0)
        ->and($second['counts']['members']['errors'])->toBe(0)
        ->and(User::query()->count())->toBe(1)
        ->and(Profile::query()->count())->toBe(1);
});

it('merges the avatar into the team account', function () {
    User::factory()->withRole('redakteur')->create(['name' => 'Kirk', 'email' => 'kirk@example.test']);
    $id = memberImportLegacyUser('kirk', ['email' => 'raw:kirk@example.test']);

    memberImportRun();

    expect(User::findByLegacy(MemberImporter::SOURCE, $id)->getFirstMedia('avatar'))->not->toBeNull();
});

it('names no nickname in avatar warnings', function () {
    $root = storage_path('framework/testing/member-avatars-broken');
    File::deleteDirectory($root);
    File::ensureDirectoryExists("{$root}/community/graphics/usergraphics");
    File::put("{$root}/community/graphics/usergraphics/Pillenknick.jpg", 'kein Bild');
    config(['stvc.legacy.public_html' => $root]);
    $id = memberImportLegacyUser('Pillenknick');

    $report = memberImportRun();

    expect(memberImportWarnings($report, $id))->toHaveCount(1)
        ->and(strtolower(json_encode($report)))->not->toContain('pillenknick');

    File::deleteDirectory($root);
});

it('resolves legacy nicknames to imported accounts', function () {
    memberImportLegacyUser('kirk');
    memberImportRun();

    expect(LegacyNickname::normalize(' KIRK '))->toBe('kirk')
        ->and(LegacyNickname::resolve(' KIRK ')?->name)->toBe('kirk')
        ->and(LegacyNickname::resolve('Unbekannt'))->toBeNull();
});
