<?php

namespace App\Points;

use App\Models\PointStatistic;
use Carbon\CarbonInterface;

/**
 * Activity rate of the legacy system (0-100): week 50 %, month 25 %, year 15 %, total 10 %,
 * each part capped at 100. 1'000 points per day count as 100 %.
 */
final class ActivityRate
{
    private const PER_DAY = 1000;

    public static function calculate(int $points, CarbonInterface $registeredAt, ?PointStatistic $stats, CarbonInterface $now): float
    {
        $parts = self::parts($points, $registeredAt, $stats, $now);

        $rate = 0.5 * $parts['week'] + 0.25 * $parts['month'] + 0.15 * $parts['year'] + 0.1 * $parts['total'];

        return max(0.0, min(100.0, $rate));
    }

    /** @return array{week: float, month: float, year: float, total: float} */
    public static function parts(int $points, CarbonInterface $registeredAt, ?PointStatistic $stats, CarbonInterface $now): array
    {
        $days = (int) round(($now->getTimestamp() - $registeredAt->getTimestamp()) / 86400);

        if ($days <= 1) {
            return ['week' => 0.0, 'month' => 0.0, 'year' => 0.0, 'total' => 0.0];
        }

        $local = $now->copy()->setTimezone(config('app.timezone'));

        return [
            'week' => self::part(($stats->week_points ?? 0) + ($stats->prev_week_points ?? 0), self::PER_DAY * (int) $local->format('N')),
            'month' => self::part(($stats->month_points ?? 0) + ($stats->prev_month_points ?? 0), self::PER_DAY * (int) $local->format('j')),
            'year' => self::part(($stats->year_points ?? 0) + ($stats->prev_year_points ?? 0), self::PER_DAY * max(1, (int) $local->format('z'))),
            'total' => self::part($points, self::PER_DAY * $days),
        ];
    }

    private static function part(int $points, int $base): float
    {
        return max(0.0, min(100.0, $points / $base * 100));
    }
}
