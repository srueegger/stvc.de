<?php

use App\Members\Visibility;
use App\Models\Profile;
use App\Models\User;
use App\Support\LegacyMapped;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\UniqueConstraintViolationException;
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

it('marks existing team accounts as verified in the migration', function () {
    $team = User::factory()->unverified()->withRole('redakteur')->create();
    $other = User::factory()->unverified()->create();

    $migration = require database_path('migrations/2026_12_12_100000_extend_users_for_members.php');
    // Only the data fix is re-run: the schema part would fail on existing columns.
    $reflection = new ReflectionMethod($migration, 'verifyTeamAccounts');
    $reflection->invoke($migration);

    expect($team->fresh()->email_verified_at)->not->toBeNull()
        ->and($other->fresh()->email_verified_at)->toBeNull()
        ->and(Schema::hasColumn('users', 'claimed_at'))->toBeTrue();
});

it('marks team members created by the command as verified', function () {
    Notification::fake();

    $this->artisan('stvc:team-member', ['email' => 'neu@example.test', 'name' => 'Neu'])->assertSuccessful();

    expect(User::query()->where('email', 'neu@example.test')->first()->hasVerifiedEmail())->toBeTrue();
});
