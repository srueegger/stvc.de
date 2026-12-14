<?php

use App\Models\MemberWarning;
use App\Models\PointStatistic;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;

afterEach(fn () => Carbon::setTestNow());

it('it melts previous periods by 1000 without going below zero', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 00:05:00', 'Europe/Berlin'));
    $a = PointStatistic::factory()->create([
        'prev_week_points' => 2500, 'prev_month_points' => 400, 'prev_year_points' => 1000,
    ]);

    $this->artisan('stvc:points-daily')->assertSuccessful();

    $fresh = $a->fresh();
    expect($fresh->prev_week_points)->toBe(1500)
        ->and($fresh->prev_month_points)->toBe(0)
        ->and($fresh->prev_year_points)->toBe(0);
});

it('it rolls week, month and year', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 00:05:00', 'Europe/Berlin'));
    $stat = PointStatistic::factory()->create([
        'week' => '2026-W49', 'month' => '2026-11', 'year' => 2025,
        'week_points' => 300, 'month_points' => 700, 'year_points' => 9000,
        'prev_week_points' => 5000, 'prev_month_points' => 5000, 'prev_year_points' => 5000,
    ]);

    $this->artisan('stvc:points-daily')->assertSuccessful();

    // Erst um 1000 geschmolzen (4000), dann der laufende Wert dazu.
    $fresh = $stat->fresh();
    expect($fresh->week)->toBe('2026-W51')
        ->and($fresh->month)->toBe('2026-12')
        ->and($fresh->year)->toBe(2026)
        ->and($fresh->week_points)->toBe(0)
        ->and($fresh->prev_week_points)->toBe(4300)
        ->and($fresh->prev_month_points)->toBe(4700)
        ->and($fresh->prev_year_points)->toBe(13000);
});

it('it expires warnings older than 91 days', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 00:05:00', 'Europe/Berlin'));
    $old = MemberWarning::factory()->create(['issued_at' => now()->subDays(92)]);
    $recent = MemberWarning::factory()->create(['issued_at' => now()->subDays(90)]);

    $this->artisan('stvc:points-daily')->assertSuccessful();

    expect($old->fresh()->is_active)->toBeFalse()
        ->and($recent->fresh()->is_active)->toBeTrue();
});

it('it refreshes claimed members and skips unclaimed legacy accounts', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 00:05:00', 'Europe/Berlin'));
    $member = User::factory()->create(['points' => 0, 'bonus_points' => 23, 'character_points' => 0, 'rank' => 'Kadett']);
    $admin = User::factory()->withRole('admin')->create(['rank' => 'Kadett']);
    $legacy = User::factory()->legacyUnclaimed()->create(['character_points' => 4321, 'rank' => 'Lieutenant', 'points' => 99]);

    $this->artisan('stvc:points-daily')->expectsOutputToContain('2')->assertSuccessful();

    expect($member->fresh()->rank)->toBe('Fähnrich')
        ->and($admin->fresh()->rank)->toBe('Superuser')
        ->and($legacy->fresh()->character_points)->toBe(4321)
        ->and($legacy->fresh()->rank)->toBe('Lieutenant');
});

it('it is scheduled daily at 00:05', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains($e->command, 'stvc:points-daily'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('5 0 * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->timezone)->toBe(config('app.timezone'));
});

it('it melts only once per day when run twice', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 00:05:00', 'Europe/Berlin'));
    $stat = PointStatistic::factory()->create([
        'prev_week_points' => 5000, 'prev_month_points' => 5000, 'prev_year_points' => 5000,
    ]);

    $this->artisan('stvc:points-daily')->assertSuccessful();
    $this->artisan('stvc:points-daily')->assertSuccessful();

    expect($stat->fresh()->prev_week_points)->toBe(4000);

    Carbon::setTestNow(Carbon::parse('2026-12-15 00:05:00', 'Europe/Berlin'));
    $this->artisan('stvc:points-daily')->assertSuccessful();

    expect($stat->fresh()->prev_week_points)->toBe(3000);
});
