<?php

use App\Models\PointStatistic;
use App\Models\User;
use Carbon\Carbon;

afterEach(fn () => Carbon::setTestNow());

it('ranks by character points with continuous places across pages', function () {
    foreach (range(1, 55) as $i) {
        User::factory()->create(['name' => sprintf('Kadett %02d', $i), 'character_points' => 1000 - $i]);
    }

    $first = $this->get(route('members.leaderboard'))->assertOk();
    $first->assertSeeInOrder(['Kadett 01', 'Kadett 02', 'Kadett 50']);
    $first->assertDontSee('Kadett 51');
    expect(substr_count($first->getContent(), 'data-test="leaderboard-row"'))->toBe(50);

    $second = $this->get(route('members.leaderboard', ['page' => 2]))->assertOk();
    $second->assertSee('Kadett 51')->assertDontSee('Kadett 50');
    $second->assertSeeInOrder(['data-place="51"', 'Kadett 51'], false);
    $second->assertSeeInOrder(['data-place="55"', 'Kadett 55'], false);
});

it('excludes admins and anonymized accounts', function () {
    User::factory()->create(['name' => 'Normalo', 'character_points' => 10]);
    User::factory()->withRole('admin')->create(['name' => 'Chefin', 'rank' => 'Superuser', 'character_points' => 99999]);
    User::factory()->anonymized()->create(['character_points' => 5000]);

    $this->get(route('members.leaderboard'))
        ->assertOk()
        ->assertSee('Normalo')
        ->assertDontSee('Chefin')
        ->assertDontSee('Gelöscht')
        ->assertSee('data-place="1"', false)
        ->assertDontSee('data-place="2"', false);
});

it('lists weekly, monthly and yearly points of the current period only', function () {
    Carbon::setTestNow('2026-12-14 10:00:00');

    $current = PointStatistic::factory()->create(['week_points' => 300, 'month_points' => 700, 'year_points' => 9000]);
    $current->user->update(['name' => 'Aktuell']);
    $stale = PointStatistic::factory()->create(['week' => '2026-W49', 'week_points' => 900, 'month' => '2026-11', 'month_points' => 900, 'year' => 2025, 'year_points' => 900]);
    $stale->user->update(['name' => 'Veraltet']);
    $zero = PointStatistic::factory()->create(['week_points' => 0, 'month_points' => 0, 'year_points' => 0]);
    $zero->user->update(['name' => 'Null']);

    foreach (['woche' => '300', 'monat' => '700', 'jahr' => '9.000'] as $period => $value) {
        $this->get(route('members.leaderboard', ['zeitraum' => $period]))
            ->assertOk()
            ->assertSee('Aktuell')
            ->assertSee($value)
            ->assertDontSee('Veraltet')
            ->assertDontSee('Null');
    }
});

it('marks the selected period and falls back to the total for unknown values', function () {
    $this->get(route('members.leaderboard', ['zeitraum' => 'woche']))
        ->assertOk()
        ->assertSee('aria-current="page"', false);

    $this->get(route('members.leaderboard', ['zeitraum' => 'unsinn']))->assertOk();
});

it('is not shadowed by a member called rangliste', function () {
    User::factory()->create(['name' => 'rangliste']);

    $this->get('/mitglieder/rangliste')->assertOk()->assertSee('Rangliste');
});

it('does not link profiles that must stay closed', function () {
    User::factory()->create(['name' => 'Offen', 'character_points' => 30]);
    User::factory()->legacyUnclaimed()->create(['name' => 'Altkonto', 'character_points' => 20]);
    User::factory()->unverified()->create(['name' => 'Unbestaetigt', 'character_points' => 10]);

    $html = $this->get(route('members.leaderboard'))->assertOk()->getContent();

    expect($html)->toContain('href="/mitglieder/Offen"')
        ->toContain('href="/mitglieder/Altkonto"')
        ->not->toContain('/mitglieder/Unbestaetigt');
});

it('runs with a constant number of queries for 50 rows', function () {
    User::factory()->count(3)->create();

    assertQueryCountStable('/mitglieder/rangliste', fn () => User::factory()->count(47)->create());
    PointStatistic::factory()->count(3)->create(['week_points' => 5]);
    assertQueryCountStable('/mitglieder/rangliste?zeitraum=woche', fn () => PointStatistic::factory()->count(20)->create(['week_points' => 5]));
});
