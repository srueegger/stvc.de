<?php

namespace App\Points;

use Carbon\CarbonInterface;

class HappyHour
{
    /** Monday to Saturday, 12:00:00 to 16:59:59 Europe/Berlin (config values). */
    public static function applies(CarbonInterface $at): bool
    {
        $local = $at->copy()->setTimezone(config('app.timezone'));
        $config = config('stvc.points.happy_hour');

        return in_array($local->isoWeekday(), $config['days'], true)
            && in_array($local->hour, $config['hours'], true);
    }
}
