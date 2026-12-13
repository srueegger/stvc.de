<?php

namespace App\Points;

use App\Models\User;

/** Character points of the legacy formula; they decide the rank. */
final class CharacterPoints
{
    public static function calculate(User $user, float $activityRate): int
    {
        $formula = config('stvc.points.formula');
        $points = max(1, (int) $user->points + (int) $user->family_points);

        $warnings = $user->warnings()
            ->where('is_active', true)
            ->where('issued_at', '>=', now()->subDays((int) $formula['warning_valid_days']))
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
