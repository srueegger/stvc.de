<?php

namespace App\Points;

use App\Models\User;
use Carbon\CarbonInterface;

/** Character points of the legacy formula; they decide the rank. */
final class CharacterPoints
{
    /**
     * @param  CarbonInterface|null  $at  Point in time the warning window is judged at (default: now).
     *                                    With a point in time, later warnings are not counted.
     */
    public static function calculate(User $user, float $activityRate, ?CarbonInterface $at = null): int
    {
        $formula = config('stvc.points.formula');
        $points = max(1, (int) $user->points + (int) $user->family_points);

        $warnings = $user->warnings()
            ->where('is_active', true)
            ->where('issued_at', '>=', ($at ?? now())->copy()->subDays((int) $formula['warning_valid_days']))
            ->when($at !== null, fn ($query) => $query->where('issued_at', '<=', $at))
            ->count();

        $total = $points / 51
            + $activityRate * 51
            + $user->confirmedFriendsCount() * 100
            + ($user->ratingAverage() ?? 0) * 1000
            + (int) $user->bonus_points * 500
            - $warnings * (int) $formula['warning_penalty'];

        return (int) round($total / (float) $formula['divisor']);
    }
}
