<?php

namespace App\Points;

use App\Models\PointStatistic;
use App\Models\User;

/** Recomputes activity rate, character points and rank of a member. */
final class MemberStanding
{
    public static function refresh(User $user): void
    {
        // E6: unclaimed legacy accounts keep their imported values.
        if ($user->isLegacyUnclaimed()) {
            return;
        }

        if ($user->isForumAdmin()) {
            $user->forceFill(['rank' => Ranks::SUPERUSER])->saveQuietly();

            return;
        }

        $now = now();

        // The stored week, month and year may be stale: look at them as they stand now (not saved).
        $stats = PointStatistic::query()->where('user_id', $user->id)->first()?->replicate();
        $stats?->rollTo($now);

        $rate = ActivityRate::calculate((int) $user->points, $user->legacy_registered_at ?? $user->created_at ?? $now, $stats, $now);
        $characterPoints = CharacterPoints::calculate($user, $rate);

        $user->forceFill([
            'activity_rate' => round($rate, 3),
            'character_points' => $characterPoints,
            'rank' => Ranks::for($characterPoints, $user->rank),
        ])->saveQuietly();
    }
}
