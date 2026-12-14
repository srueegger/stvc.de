<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Points\PointReason;
use App\Points\Points;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Books 5 points for the first page view of a day (day of config('app.timezone')) of a verified
 * member. The day is claimed with one conditional UPDATE, so parallel requests book only once.
 */
class AwardDailyVisit
{
    public const POINTS = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isVerifiedMember()) {
            $today = now()->setTimezone(config('app.timezone'))->toDateString();

            if ($user->last_visit_bonus_on?->toDateString() !== $today) {
                // A failing booking (rolled back with the claim) must never break the page view.
                try {
                    DB::transaction(function () use ($user, $today): void {
                        $claimed = User::query()->whereKey($user->getKey())
                            ->where(fn ($q) => $q->whereNull('last_visit_bonus_on')->orWhere('last_visit_bonus_on', '<', $today))
                            ->toBase()
                            ->update(['last_visit_bonus_on' => $today]);

                        if ($claimed === 1) {
                            Points::adjust($user, self::POINTS, PointReason::DailyVisit, null, 'Täglicher Besuch');
                        }
                    });

                    $user->setAttribute('last_visit_bonus_on', $today)->syncOriginalAttribute('last_visit_bonus_on');
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return $next($request);
    }
}
