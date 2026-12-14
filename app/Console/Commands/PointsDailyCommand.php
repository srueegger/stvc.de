<?php

namespace App\Console\Commands;

use App\Models\MemberWarning;
use App\Models\PointStatistic;
use App\Models\User;
use App\Points\MemberStanding;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

#[Signature('stvc:points-daily')]
#[Description('Tageswartung der Punkte: Vorperioden abschmelzen, Perioden wechseln, Verwarnungen verfallen lassen, Ränge neu berechnen')]
class PointsDailyCommand extends Command
{
    /** Every day the previous periods lose this many points (old system). */
    public const MELT = 1000;

    /** Days after which a warning no longer counts. */
    public const WARNING_DAYS = 91;

    /** Cache key holding the day (app timezone) of the last melt, so a re-run melts nothing. */
    private const MELT_KEY = 'points-daily.last-melt';

    private const CHUNK = 200;

    public function handle(): int
    {
        $now = now();

        // 1. Melt the previous periods, not below 0 (one statement), once per day.
        $today = $now->copy()->setTimezone(config('app.timezone'))->toDateString();

        if (Cache::get(self::MELT_KEY) !== $today) {
            $melt = fn (string $column) => DB::raw(
                "CASE WHEN {$column} > ".self::MELT." THEN {$column} - ".self::MELT.' ELSE 0 END'
            );
            PointStatistic::query()->toBase()->update([
                'prev_week_points' => $melt('prev_week_points'),
                'prev_month_points' => $melt('prev_month_points'),
                'prev_year_points' => $melt('prev_year_points'),
            ]);
            Cache::forever(self::MELT_KEY, $today);
        }

        // 2. Roll week, month and year.
        PointStatistic::query()->chunkById(self::CHUNK, function ($statistics) use ($now): void {
            foreach ($statistics as $statistic) {
                $statistic->rollTo($now);

                if ($statistic->isDirty()) {
                    $statistic->save();
                }
            }
        });

        // 3. Warnings expire.
        MemberWarning::query()->where('is_active', true)
            ->where('issued_at', '<', $now->copy()->subDays(self::WARNING_DAYS))
            ->update(['is_active' => false]);

        // 4. Activity rate, character points and rank (unclaimed legacy accounts are skipped
        // inside; admins become Superuser).
        $refreshed = 0;
        User::query()
            ->whereNull('anonymized_at')
            ->where(fn ($q) => $q->where('is_legacy', false)->orWhereNotNull('claimed_at'))
            ->chunkById(self::CHUNK, function ($users) use (&$refreshed): void {
                foreach ($users as $user) {
                    MemberStanding::refresh($user);
                    $refreshed++;
                }
            });

        $this->info("{$refreshed} Mitglieder neu berechnet.");

        return self::SUCCESS;
    }
}
