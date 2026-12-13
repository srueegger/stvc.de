<?php

namespace App\Points;

/** Rank from the character points; the admin rank is a special rank. */
final class Ranks
{
    public const SUPERUSER = 'Superuser';

    /**
     * Highest rank whose threshold is reached. A result of Kadett never demotes a member who
     * already holds another regular rank (legacy behaviour: there is no branch below 2'000).
     */
    public static function for(int $characterPoints, ?string $current): string
    {
        $ranks = config('stvc.points.ranks');
        $lowest = (string) reset($ranks);
        $result = $lowest;

        foreach ($ranks as $threshold => $name) {
            if ($characterPoints >= $threshold) {
                $result = $name;
            }
        }

        if ($result === $lowest && $current !== null && $current !== $lowest && in_array($current, $ranks, true)) {
            return $current;
        }

        return $result;
    }
}
