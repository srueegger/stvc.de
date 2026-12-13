<?php

namespace App\View;

use Carbon\CarbonInterface;

/**
 * Small display helpers of the forum views: compact counters and dates that read like a
 * conversation ("vor 3 Stunden") while they are recent and like a date afterwards.
 */
class ForumFormat
{
    /** 1'234 stays exact; from 10'000 on "12,3k", from a million "1,2 Mio.". */
    public static function count(int $value): string
    {
        if ($value < 10_000) {
            return number_format($value, 0, ',', '.');
        }

        if ($value < 1_000_000) {
            return rtrim(rtrim(number_format($value / 1000, 1, ',', ''), '0'), ',').'k';
        }

        return rtrim(rtrim(number_format($value / 1_000_000, 1, ',', ''), '0'), ',').' Mio.';
    }

    /** Relative within a week ("vor 3 Stunden", "gestern"), afterwards "14. Aug 2019". */
    public static function when(CarbonInterface $time): string
    {
        $time = $time->copy()->locale('de');

        if ($time->greaterThan(now()->subMinute())) {
            return 'gerade eben';
        }

        if ($time->isToday() || $time->greaterThan(now()->subDay())) {
            return $time->diffForHumans();
        }

        if ($time->isYesterday()) {
            return 'gestern, '.$time->isoFormat('HH:mm');
        }

        if ($time->greaterThan(now()->subWeek())) {
            return $time->diffForHumans();
        }

        return $time->isoFormat('D. MMM YYYY');
    }

    /** The full date for title attributes and post headers. */
    public static function full(CarbonInterface $time): string
    {
        return $time->copy()->locale('de')->isoFormat('D. MMMM YYYY, HH:mm');
    }
}
