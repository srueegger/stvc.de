<?php

namespace App\Models;

use App\Support\HasLegacyId;
use App\Support\LegacyMapped;
use Carbon\CarbonInterface;
use Database\Factories\PointStatisticFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Week, month and year points of a member (one row per member) plus the previous periods. */
class PointStatistic extends Model implements LegacyMapped
{
    /** @use HasFactory<PointStatisticFactory> */
    use HasFactory, HasLegacyId;

    /** Imported once, never updated; the mapping outlives a delete (tombstone). */
    public static function keepsLegacyIdsOnDelete(): bool
    {
        return true;
    }

    protected $fillable = [
        'user_id', 'week', 'week_points', 'month', 'month_points', 'year', 'year_points',
        'prev_week_points', 'prev_month_points', 'prev_year_points',
    ];

    protected function casts(): array
    {
        return [
            'week_points' => 'integer',
            'month_points' => 'integer',
            'year' => 'integer',
            'year_points' => 'integer',
            'prev_week_points' => 'integer',
            'prev_month_points' => 'integer',
            'prev_year_points' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Switch to the period of $now: on a change of ISO week, month or year the running value moves
     * into the previous one (never below 0) and restarts at 0. A new year switches all three.
     */
    public function rollTo(CarbonInterface $now): void
    {
        $now = $now->copy()->setTimezone(config('app.timezone'));
        $week = $now->format('o-\WW');
        $month = $now->format('Y-m');
        $year = (int) $now->format('Y');
        $newYear = $this->year !== $year;

        if ($newYear || $this->week !== $week) {
            $this->prev_week_points = max(0, $this->prev_week_points + $this->week_points);
            $this->week_points = 0;
            $this->week = $week;
        }

        if ($newYear || $this->month !== $month) {
            $this->prev_month_points = max(0, $this->prev_month_points + $this->month_points);
            $this->month_points = 0;
            $this->month = $month;
        }

        if ($newYear) {
            $this->prev_year_points = max(0, $this->prev_year_points + $this->year_points);
            $this->year_points = 0;
            $this->year = $year;
        }
    }
}
