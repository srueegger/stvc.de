<?php

namespace App\View;

use App\Models\Series;

/**
 * Display text for the run time of a series: "1995–2001", "seit 2017" (open end) or null.
 */
final class SeriesRuntime
{
    public static function label(Series $series): ?string
    {
        $start = $series->year_start;
        $end = $series->year_end;

        return match (true) {
            $start !== null && $end !== null && $end !== $start => "{$start}–{$end}",
            $start !== null && $end !== null => (string) $start,
            $start !== null => "seit {$start}",
            $end !== null => "bis {$end}",
            default => null,
        };
    }
}
