<?php

namespace App\Http\Controllers\Site;

use App\Models\User;
use App\Points\Ranks;
use App\View\PageMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Leaderboard of the community: total character points or the points of the current week, month or year. */
class LeaderboardController
{
    public const PER_PAGE = 50;

    /** Period query value => label; the first one is the default. */
    public const PERIODS = [
        'gesamt' => 'Gesamt',
        'woche' => 'Woche',
        'monat' => 'Monat',
        'jahr' => 'Jahr',
    ];

    public function __invoke(Request $request): View
    {
        $period = $request->query('zeitraum');
        $period = is_string($period) && array_key_exists($period, self::PERIODS) ? $period : 'gesamt';

        $members = $this->query($period)
            ->with('media')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->onEachSide(1);

        abort_if($members->currentPage() > max(1, $members->lastPage()), 404);

        return view('site.members.leaderboard', [
            'members' => $members,
            'period' => $period,
            'periods' => self::PERIODS,
            'meta' => new PageMeta(
                title: 'Rangliste',
                description: 'Die Rangliste der STVC-Community nach Charakterpunkten und Punkten der Woche, des Monats und des Jahres.',
                // Lists from page 2 on and the period variants stay out of the index (like the member list).
                index: $period === 'gesamt' && $members->currentPage() === 1,
                breadcrumbs: [
                    ['label' => 'Startseite', 'url' => '/'],
                    ['label' => 'Mitglieder', 'url' => route('members.index', [], false)],
                    ['label' => 'Rangliste', 'url' => null],
                ],
            ),
        ]);
    }

    /** @return Builder<User> members without admins and anonymized accounts, with the value as `score`, best first */
    private function query(string $period): Builder
    {
        $query = User::query()
            ->select('users.*')
            ->whereNull('users.anonymized_at')
            // NULL-safe: a missing rank is a regular member.
            ->whereRaw('NOT (users.`rank` <=> ?)', [Ranks::SUPERUSER])
            ->whereRaw('NOT (users.legacy_rank <=> ?)', [Ranks::SUPERUSER]);

        if ($period === 'gesamt') {
            return $query->selectRaw('users.character_points as score')
                ->where('users.character_points', '>', 0)
                ->orderByDesc('users.character_points');
        }

        $now = now()->setTimezone(config('app.timezone'));
        [$column, $stored, $current] = match ($period) {
            'woche' => ['week_points', 'week', $now->format('o-\WW')],
            'monat' => ['month_points', 'month', $now->format('Y-m')],
            default => ['year_points', 'year', $now->format('Y')],
        };

        return $query
            ->join('point_statistics', 'point_statistics.user_id', '=', 'users.id')
            ->selectRaw("point_statistics.{$column} as score")
            ->where("point_statistics.{$stored}", $current)
            ->where("point_statistics.{$column}", '>', 0)
            ->orderByDesc("point_statistics.{$column}");
    }
}
