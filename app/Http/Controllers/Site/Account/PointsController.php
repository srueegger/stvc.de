<?php

namespace App\Http\Controllers\Site\Account;

use App\Models\PointStatistic;
use App\Models\PointTransaction;
use App\Models\User;
use App\Points\ActivityRate;
use App\Points\Points;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** The member's own points: standing, activity rate, today against the daily limit and the latest bookings. */
class PointsController
{
    public const PER_PAGE = 30;

    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $now = now();

        // The stored period may be stale: look at it as it stands now (not saved), like MemberStanding.
        $stats = PointStatistic::query()->where('user_id', $user->id)->first();
        $stats?->rollTo($now);

        $bookings = PointTransaction::query()
            ->where('user_id', $user->id)
            ->with('subject')
            ->latest('created_at')
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->onEachSide(1);

        abort_if($bookings->currentPage() > max(1, $bookings->lastPage()), 404);

        $characterPoints = (int) $user->character_points;
        $next = null;
        foreach (config('stvc.points.ranks') as $threshold => $name) {
            if ($threshold > $characterPoints) {
                $next = ['name' => (string) $name, 'missing' => $threshold - $characterPoints];
                break;
            }
        }

        return view('site.account.points', [
            'user' => $user,
            'next' => $next,
            'rate' => (float) $user->activity_rate,
            'parts' => ActivityRate::parts((int) $user->points, $user->legacy_registered_at ?? $user->created_at ?? $now, $stats, $now),
            'today' => Points::bookedToday($user),
            'limit' => (int) config('stvc.points.daily_limit'),
            'happyHour' => config('stvc.points.happy_hour'),
            'bookings' => $bookings,
            'meta' => new PageMeta(
                title: 'Meine Punkte',
                description: 'Punkte, Rang und Buchungen deines STVC-Kontos.',
                index: false,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Konto', 'url' => route('account.show', [], false)],
                    ['label' => 'Meine Punkte', 'url' => null],
                ],
            ),
        ]);
    }
}
