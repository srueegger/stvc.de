<?php

use App\Members\ClaimAccount;
use App\Models\PointStatistic;
use App\Models\User;
use App\Points\MemberStanding;
use App\Points\PointReason;
use App\Points\Points;
use Carbon\Carbon;

afterEach(fn () => Carbon::setTestNow());

it('promotes to Fähnrich at 2000 character points', function () {
    // Neu registriert: Quote 0. 22 Bonuspunkte = 11000 / 5.7238 = 1922, 23 = 11500 / 5.7238 = 2009.
    $below = User::factory()->create(['points' => 0, 'bonus_points' => 22]);
    $above = User::factory()->create(['points' => 0, 'bonus_points' => 23]);

    MemberStanding::refresh($below);
    MemberStanding::refresh($above);

    expect($below->fresh()->character_points)->toBe(1922)
        ->and($below->fresh()->rank)->toBe('Kadett')
        ->and($above->fresh()->character_points)->toBe(2009)
        ->and($above->fresh()->rank)->toBe('Fähnrich');
});

it('never demotes back to Kadett but demotes between higher ranks', function () {
    // 92 Bonuspunkte = 46000 / 5.7238 = 8037 Charakterpunkte.
    $captain = User::factory()->create(['rank' => 'Captain', 'points' => 0, 'bonus_points' => 92]);
    MemberStanding::refresh($captain);
    expect($captain->fresh()->rank)->toBe('Commander');

    $fahnrich = User::factory()->create(['rank' => 'Fähnrich', 'points' => 0, 'bonus_points' => 0]);
    MemberStanding::refresh($fahnrich);
    expect($fahnrich->fresh()->rank)->toBe('Fähnrich');

    $new = User::factory()->create(['points' => 0, 'bonus_points' => 0]);
    MemberStanding::refresh($new);
    expect($new->fresh()->rank)->toBe('Kadett');
});

it('marks admins as Superuser', function () {
    $admin = User::factory()->withRole('admin')->create(['character_points' => 77, 'points' => 1000]);

    MemberStanding::refresh($admin);

    expect($admin->fresh()->rank)->toBe('Superuser')
        ->and($admin->fresh()->character_points)->toBe(77);
});

it('leaves unclaimed legacy accounts untouched', function () {
    $legacy = User::factory()->legacyUnclaimed()->create([
        'character_points' => 4321, 'rank' => 'Lieutenant', 'activity_rate' => 12.5, 'points' => 999999,
    ]);

    MemberStanding::refresh($legacy);

    $fresh = $legacy->fresh();
    expect($fresh->character_points)->toBe(4321)
        ->and($fresh->rank)->toBe('Lieutenant')
        ->and($fresh->activity_rate)->toBe(12.5);
});

it('stores the activity rate from the statistic and does not fire model events', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-16 12:00:00', 'Europe/Berlin'));
    $user = User::factory()->create(['points' => 100000, 'created_at' => now()->subDays(1000)]);
    PointStatistic::factory()->create([
        'user_id' => $user->id, 'week' => '2026-W51', 'week_points' => 1500, 'month' => '2026-12', 'month_points' => 8000,
        'year' => 2026, 'year_points' => 50000,
    ]);
    $fired = false;
    User::updated(function () use (&$fired) {
        $fired = true;
    });

    MemberStanding::refresh($user);

    expect($user->fresh()->activity_rate)->toEqualWithDelta(40.65, 0.01)
        ->and($fired)->toBeFalse();
});

it('refreshes after each booking', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $user = User::factory()->create(['points' => 0, 'created_at' => now()->subDays(100), 'bonus_points' => 0]);

    Points::adjust($user, 51000, PointReason::Adjustment, null, 'Test');

    // 51000/51 = 1000 / 5.7238 = 175 plus Quote.
    expect($user->fresh()->character_points)->toBeGreaterThanOrEqual(175);

    $before = $user->fresh()->character_points;
    Points::adjust($user, 51000, PointReason::Adjustment, null, 'Test');
    expect($user->fresh()->character_points)->toBeGreaterThan($before);
});

it('recalculates when a legacy account is claimed', function () {
    $legacy = User::factory()->legacyUnclaimed()->create([
        'character_points' => 4321, 'rank' => 'Lieutenant', 'points' => 0, 'bonus_points' => 0, 'legacy_registered_at' => now()->subYears(3),
    ]);

    (new ClaimAccount)->handle($legacy, 'ein-neues-Passwort-123');

    $fresh = $legacy->fresh();
    expect($fresh->character_points)->not->toBe(4321)
        ->and($fresh->rank)->toBe('Lieutenant');
});

it('shows the new rank on the profile and in the user menu', function () {
    $user = User::factory()->create(['name' => 'Rangtest', 'rank' => 'Captain', 'legacy_rank' => 'Commander']);

    $this->get('/mitglieder/Rangtest')->assertSeeText('Captain')->assertDontSeeText('Commander');
    $this->actingAs($user)->get('/')->assertSee('data-test="user-rank">Captain<', false);
});

it('still shows the legacy rank for unclaimed legacy accounts', function () {
    User::factory()->legacyUnclaimed()->create(['name' => 'Altrang', 'legacy_rank' => 'Fähnrich', 'rank' => null]);

    $this->get('/mitglieder/Altrang')->assertSeeText('Fähnrich');
});

it('sorts the member list by character points with admins last', function () {
    User::factory()->create(['name' => 'Wenig', 'character_points' => 10]);
    User::factory()->create(['name' => 'Viel', 'character_points' => 5000]);
    User::factory()->withRole('admin')->create(['name' => 'Admin', 'character_points' => 99999, 'rank' => 'Superuser']);

    $this->get('/mitglieder?sortierung=rang')->assertSeeInOrder(['Viel', 'Wenig', 'Admin']);
});

it('sorts members without a rank by character points and keeps the Superuser last', function () {
    User::factory()->create(['name' => 'Ohnerang', 'character_points' => 9000, 'rank' => null]);
    User::factory()->create(['name' => 'Mitrang', 'character_points' => 3000, 'rank' => 'Fähnrich']);
    User::factory()->create(['name' => 'Garnichts', 'character_points' => 100, 'rank' => null]);
    User::factory()->withRole('admin')->create(['name' => 'Oberadmin', 'character_points' => 99999, 'rank' => 'Superuser']);

    $this->get('/mitglieder?sortierung=rang')->assertSeeInOrder(['Ohnerang', 'Mitrang', 'Garnichts', 'Oberadmin']);
});
