<?php

use App\Members\Visibility;
use App\Models\Profile;
use App\Models\User;
use App\Support\LegacyMapped;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Permission\Models\Role;

it('keeps nicknames unique regardless of case', function () {
    User::factory()->create(['name' => 'kirk']);

    expect(fn () => User::factory()->create(['name' => 'Kirk']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('allows several users without email', function () {
    User::factory()->legacyUnclaimed()->create(['name' => 'alpha']);
    User::factory()->legacyUnclaimed()->create(['name' => 'beta']);

    expect(User::query()->whereNull('email')->count())->toBe(2);
});

it('resolves visibility for guests, members and the owner', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();

    expect(Visibility::Members->isVisibleTo(null, $owner))->toBeFalse()
        ->and(Visibility::Members->isVisibleTo($member, $owner))->toBeTrue()
        ->and(Visibility::Private->isVisibleTo($member, $owner))->toBeFalse()
        ->and(Visibility::Private->isVisibleTo($owner, $owner))->toBeTrue()
        ->and(Visibility::Public->isVisibleTo(null, $owner))->toBeTrue();
});

it('treats only verified, active accounts as members for visibility (I1)', function () {
    $owner = User::factory()->create();
    $viewers = [
        'unbestaetigt' => User::factory()->unverified()->create(),
        'altkonto' => User::factory()->legacyUnclaimed()->create(),
        'anonymisiert' => User::factory()->anonymized()->create(),
    ];

    foreach ($viewers as $label => $viewer) {
        expect($viewer->isVerifiedMember())->toBeFalse($label)
            ->and(Visibility::Members->isVisibleTo($viewer, $owner))->toBeFalse($label)
            ->and(Visibility::Public->isVisibleTo($viewer, $owner))->toBeTrue($label);
    }

    expect(User::factory()->create()->isVerifiedMember())->toBeTrue()
        ->and(User::factory()->claimed()->create()->isVerifiedMember())->toBeTrue();
});

it('models unclaimed legacy accounts', function () {
    $user = User::factory()->legacyUnclaimed()->create();

    expect($user->isLegacyUnclaimed())->toBeTrue()
        ->and($user->isClaimed())->toBeFalse()
        ->and($user->password)->toBeNull();

    $claimed = User::factory()->claimed()->create();
    expect($claimed->isClaimed())->toBeTrue()
        ->and($claimed->isLegacyUnclaimed())->toBeFalse();
});

it('hides anonymized members', function () {
    $user = User::factory()->anonymized()->create(['name' => 'ehemalig-1']);

    expect($user->displayName())->toBe('Ehemaliges Mitglied')
        ->and($user->profileUrl())->toBeNull();

    $plain = User::factory()->create(['name' => 'Spock Jr']);
    expect($plain->displayName())->toBe('Spock Jr')
        ->and($plain->profileUrl())->toBe('/mitglieder/Spock%20Jr');
});

it('defaults profile visibilities to private', function () {
    $user = User::factory()->create();
    $profile = Profile::factory()->for($user)->create()->fresh();

    expect($profile->birthday_visibility)->toBe(Visibility::Private)
        ->and($profile->location_visibility)->toBe(Visibility::Private)
        ->and($user->profile->is($profile))->toBeTrue();
});

it('requires verified email and registers the avatar collection', function () {
    $user = User::factory()->create();

    expect($user)->toBeInstanceOf(MustVerifyEmail::class)
        ->and($user)->toBeInstanceOf(HasMedia::class)
        ->and($user)->toBeInstanceOf(LegacyMapped::class);

    $user->registerMediaCollections();
    expect(collect($user->mediaCollections)->pluck('name')->all())->toContain('avatar');
});

it('seeds the member and moderator roles', function () {
    $this->seed(RoleSeeder::class);

    expect(Role::query()->whereIn('name', ['mitglied', 'moderator'])->count())->toBe(2);
});

it('keeps accents significant but ignores case in nicknames', function () {
    User::factory()->create(['name' => 'Müller']);
    User::factory()->create(['name' => 'Muller']);

    expect(User::query()->whereIn('name', ['Müller', 'Muller'])->count())->toBe(2)
        ->and(fn () => User::factory()->create(['name' => 'MÜLLER']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('trims nicknames on save', function () {
    expect(User::factory()->create(['name' => ' kirk '])->fresh()->name)->toBe('kirk');
});

it('rejects a duplicate nickname in the team member command', function () {
    User::factory()->create(['name' => 'Kirk']);

    $this->artisan('stvc:team-member', ['email' => 'x@example.test', 'name' => 'kirk'])->assertFailed();
});

it('refers to reclaiming when the team member command hits an unclaimed legacy account', function () {
    User::factory()->legacyUnclaimed()->create(['name' => 'Kirk']);

    $this->artisan('stvc:team-member', ['email' => 'x@example.test', 'name' => 'KIRK'])
        ->expectsOutputToContain('Altkonto vorhanden: Konto zurückholen und Rolle im Backend vergeben')
        ->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('derives legacy-unclaimed state from the is_legacy flag without queries', function () {
    $user = User::factory()->legacyUnclaimed()->create();
    DB::enableQueryLog();

    expect($user->isLegacyUnclaimed())->toBeTrue()
        ->and(DB::getQueryLog())->toBeEmpty()
        ->and(User::factory()->create()->isLegacyUnclaimed())->toBeFalse();
});

it('drops the old nickname column', function () {
    expect(Schema::hasColumn('users', 'nickname'))->toBeFalse()
        ->and(Schema::hasColumn('users', 'is_legacy'))->toBeTrue();
});

it('runs the team verification and duplicate check of the migration', function () {
    $team = User::factory()->unverified()->withRole('redakteur')->create();
    $other = User::factory()->unverified()->create();

    $migration = require database_path('migrations/2026_12_12_100000_extend_users_for_members.php');
    $migration->verifyTeamAccounts();
    $migration->assertNoDuplicateNames();

    expect($team->fresh()->email_verified_at)->not->toBeNull()
        ->and($other->fresh()->email_verified_at)->toBeNull();

    // Same collation as the unique index, applied to data that predates it.
    $dropped = false;

    try {
        Schema::table('users', fn ($t) => $t->dropUnique(['name']));
        $dropped = true;
        User::factory()->create(['name' => 'dupe']);
        DB::table('users')->insert(['name' => 'DUPE', 'email' => 'dupe2@example.test']);

        expect(fn () => $migration->assertNoDuplicateNames())->toThrow(RuntimeException::class, 'Betroffene IDs');
    } finally {
        // DDL commits implicitly in MariaDB: restore the schema and data by hand.
        DB::table('users')->delete();
        if ($dropped) {
            Schema::table('users', fn ($t) => $t->unique('name'));
        }
    }
});

it('marks team members created by the command as verified', function () {
    Notification::fake();

    $this->artisan('stvc:team-member', ['email' => 'neu@example.test', 'name' => 'Neu'])->assertSuccessful();

    expect(User::query()->where('email', 'neu@example.test')->first()->hasVerifiedEmail())->toBeTrue();
});
