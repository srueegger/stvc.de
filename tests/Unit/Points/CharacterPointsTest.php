<?php

use App\Models\MemberWarning;
use App\Models\User;
use App\Points\CharacterPoints;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** User with fixed friends and rating; the foreign key stays user_id. */
class CharacterPointsTestUser extends User
{
    protected $table = 'users';

    public function getForeignKey(): string
    {
        return 'user_id';
    }

    public function confirmedFriendsCount(): int
    {
        return 3;
    }

    public function ratingAverage(): ?float
    {
        return 7.5;
    }
}

afterEach(fn () => Carbon::setTestNow());

it('applies the legacy formula', function () {
    $user = new CharacterPointsTestUser;
    $user->forceFill(['points' => 51000, 'family_points' => 0, 'bonus_points' => 2]);

    // round((1000 + 2550 + 300 + 7500 + 1000) / 5.7238) = 2158
    expect(CharacterPoints::calculate($user, 50.0))->toBe(2158);
});

it('counts a warning younger than 91 days as minus 5000 and ignores older or inactive ones', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-16 12:00:00', 'Europe/Berlin'));
    $user = User::factory()->create(['points' => 306000, 'family_points' => 0, 'bonus_points' => 0]);
    $base = CharacterPoints::calculate($user, 0.0);

    MemberWarning::factory()->create(['user_id' => $user->id, 'is_active' => true, 'issued_at' => now()->subDays(90)]);
    expect(CharacterPoints::calculate($user->fresh(), 0.0))->toBe((int) round((306000 / 51 - 5000) / 5.7238));

    MemberWarning::factory()->create(['user_id' => $user->id, 'is_active' => true, 'issued_at' => now()->subDays(92)]);
    MemberWarning::factory()->create(['user_id' => $user->id, 'is_active' => false, 'issued_at' => now()->subDays(1)]);
    expect(CharacterPoints::calculate($user->fresh(), 0.0))->toBe((int) round((306000 / 51 - 5000) / 5.7238))
        ->and($base)->toBe((int) round(306000 / 51 / 5.7238));
});

it('uses one point when points plus family points are zero or negative', function () {
    $zero = User::factory()->create(['points' => 0, 'family_points' => 0]);
    $negative = User::factory()->create(['points' => -400, 'family_points' => 100]);
    $expected = (int) round((1 / 51) / 5.7238);

    expect(CharacterPoints::calculate($zero, 0.0))->toBe($expected)
        ->and(CharacterPoints::calculate($negative, 0.0))->toBe($expected);
});

it('adds family points to the points', function () {
    $user = User::factory()->create(['points' => 25500, 'family_points' => 25500]);

    expect(CharacterPoints::calculate($user, 0.0))->toBe((int) round(1000 / 5.7238));
});
