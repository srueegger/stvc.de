<?php

use App\Models\PointStatistic;
use App\Points\ActivityRate;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

function activityRateTestStats(array $values): PointStatistic
{
    return new PointStatistic($values + [
        'week_points' => 0, 'prev_week_points' => 0,
        'month_points' => 0, 'prev_month_points' => 0,
        'year_points' => 0, 'prev_year_points' => 0,
    ]);
}

it('is zero for members registered one day ago or less', function () {
    $now = CarbonImmutable::parse('2026-12-16 12:00:00', 'Europe/Berlin');
    $stats = activityRateTestStats(['week_points' => 5000, 'month_points' => 5000, 'year_points' => 5000]);

    expect(ActivityRate::calculate(100000, $now->subDay(), $stats, $now))->toBe(0.0)
        ->and(ActivityRate::calculate(100000, $now->subHours(5), $stats, $now))->toBe(0.0)
        ->and(ActivityRate::calculate(100000, $now->subDays(2), $stats, $now))->toBeGreaterThan(0.0);
});

it('weights week month year and total 0.5 0.25 0.15 0.1', function () {
    // Mittwoch 2026-12-16 (Wochentag 3, Tag 16 des Monats, Tag 349 des Jahres 0-basiert).
    $now = CarbonImmutable::parse('2026-12-16 12:00:00', 'Europe/Berlin');
    $stats = activityRateTestStats(['week_points' => 1500, 'month_points' => 8000, 'year_points' => 50000]);
    $registered = $now->subDays(1000);

    $parts = ActivityRate::parts(100000, $registered, $stats, $now);

    expect($parts['week'])->toEqualWithDelta(50.0, 0.01)
        ->and($parts['month'])->toEqualWithDelta(50.0, 0.01)
        ->and($parts['year'])->toEqualWithDelta(14.33, 0.01)
        ->and($parts['total'])->toEqualWithDelta(10.0, 0.01)
        ->and(ActivityRate::calculate(100000, $registered, $stats, $now))->toEqualWithDelta(40.65, 0.01);
});

it('adds the previous period to the running one', function () {
    $now = CarbonImmutable::parse('2026-12-16 12:00:00', 'Europe/Berlin');
    $stats = activityRateTestStats(['week_points' => 1000, 'prev_week_points' => 500]);

    expect(ActivityRate::parts(0, $now->subDays(10), $stats, $now)['week'])->toEqualWithDelta(50.0, 0.01);
});

it('caps each part at 100', function () {
    $now = CarbonImmutable::parse('2026-12-16 12:00:00', 'Europe/Berlin');
    $stats = activityRateTestStats(['week_points' => 999999, 'month_points' => 999999, 'year_points' => 999999]);

    $parts = ActivityRate::parts(99999999, $now->subDays(10), $stats, $now);

    expect($parts)->toBe(['week' => 100.0, 'month' => 100.0, 'year' => 100.0, 'total' => 100.0])
        ->and(ActivityRate::calculate(99999999, $now->subDays(10), $stats, $now))->toBe(100.0);
});

it('counts sunday as day 7 and january first as day 1', function () {
    // Sonntag 2026-12-13: 3500 Punkte / (1000 * 7) = 50.
    $sunday = CarbonImmutable::parse('2026-12-13 12:00:00', 'Europe/Berlin');
    $stats = activityRateTestStats(['week_points' => 3500]);
    expect(ActivityRate::parts(0, $sunday->subDays(30), $stats, $sunday)['week'])->toEqualWithDelta(50.0, 0.01);

    // 1. Januar: Tag des Monats 1, Tag des Jahres 0 zählt als 1: 500 / 1000 = 50.
    $newYear = CarbonImmutable::parse('2026-01-01 12:00:00', 'Europe/Berlin');
    $stats = activityRateTestStats(['month_points' => 500, 'year_points' => 500]);
    $parts = ActivityRate::parts(0, $newYear->subDays(30), $stats, $newYear);

    expect($parts['month'])->toEqualWithDelta(50.0, 0.01)
        ->and($parts['year'])->toEqualWithDelta(50.0, 0.01);
});

it('treats a missing statistic as zero', function () {
    $now = CarbonImmutable::parse('2026-12-16 12:00:00', 'Europe/Berlin');

    expect(ActivityRate::parts(0, $now->subDays(10), null, $now))->toBe(['week' => 0.0, 'month' => 0.0, 'year' => 0.0, 'total' => 0.0]);
});
