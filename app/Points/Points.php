<?php

namespace App\Points;

use App\Models\PointStatistic;
use App\Models\PointTransaction;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Every movement of `users.points` goes through here: one booking, one row in `point_transactions`,
 * one change of the running sum, all in one transaction with the member row locked.
 */
class Points
{
    /** Called with the User after every successful booking (MemberStanding::refresh() from task 2). */
    public static ?Closure $afterBooking = null;

    /**
     * Book action points: doubled in the happy hour (before the limit), all or nothing against the
     * daily limit (forum admins are exempt). Returns null when nothing was booked.
     */
    public static function award(User $user, PointReason $reason, int $base, ?Model $subject = null): ?PointTransaction
    {
        if ($base <= 0) {
            return null;
        }

        $transaction = DB::transaction(function () use ($user, $reason, $base, $subject): ?PointTransaction {
            $locked = self::lock($user);

            if (! $locked->isVerifiedMember()) {
                return null;
            }

            $now = now();
            $limited = $reason->countsTowardLimit();
            $happyHour = $limited && HappyHour::applies($now);
            $amount = $happyHour ? $base * (int) config('stvc.points.happy_hour.factor') : $base;

            if ($limited && ! $locked->isForumAdmin() && self::bookedToday($locked) + $amount > (int) config('stvc.points.daily_limit')) {
                return null;
            }

            $transaction = self::book($locked, [
                'reason' => $reason,
                'amount' => $amount,
                'base_amount' => $base,
                'happy_hour' => $happyHour,
                'counts_toward_limit' => $limited,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
            ]);

            if ($limited) {
                self::addToStatistics($locked, $amount);
            }

            self::sync($user, $locked);

            return $transaction;
        });

        self::notify($user, $transaction);

        return $transaction;
    }

    /**
     * Undo the booking for $subject and $reason exactly once with the opposite amount. Without a
     * booking (legacy subject) book -$fallback on the subject's author, also once per subject.
     * Statistics stay untouched, no floor at 0.
     */
    public static function reverse(Model $subject, PointReason $reason, ?User $by, ?int $fallback = null): ?PointTransaction
    {
        // Resolve the member first (plain read, outside the transaction), then lock the member row
        // as the first statement of the transaction: every later read sees what a concurrent
        // reversal committed, so a duplicate returns null instead of throwing or double-booking.
        $existing = self::originalFor($subject, $reason);
        $userId = $existing !== null
            ? $existing->user_id
            : ($fallback !== null && $fallback > 0 ? $subject->getAttribute('author_id') ?? $subject->getAttribute('user_id') : null);

        if ($userId === null) {
            return null;
        }

        $transaction = DB::transaction(function () use ($subject, $reason, $by, $fallback, $userId): ?PointTransaction {
            $locked = self::lock(User::findOrFail($userId));
            $original = self::originalFor($subject, $reason);

            if ($original !== null) {
                if (PointTransaction::where('reverses_id', $original->id)->exists()) {
                    return null;
                }

                $transaction = self::book($locked, [
                    'reason' => PointReason::Reversal,
                    'amount' => -$original->amount,
                    'base_amount' => -$original->base_amount,
                    'happy_hour' => $original->happy_hour,
                    'counts_toward_limit' => false,
                    'subject_type' => $original->subject_type,
                    'subject_id' => $original->subject_id,
                    'reverses_id' => $original->id,
                    'by_id' => $by?->id,
                ]);

                return $transaction;
            }

            $marked = PointTransaction::query()
                ->where('subject_type', $subject->getMorphClass())
                ->where('subject_id', $subject->getKey())
                ->where('reason', PointReason::Reversal->value)
                ->whereNull('reverses_id')
                ->exists();

            if ($fallback === null || $fallback <= 0 || $marked) {
                return null;
            }

            return self::book($locked, [
                'reason' => PointReason::Reversal,
                'amount' => -$fallback,
                'base_amount' => -$fallback,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'by_id' => $by?->id,
            ]);
        });

        if ($transaction !== null) {
            self::notify($transaction->user, $transaction);
        }

        return $transaction;
    }

    /**
     * Book without limit and happy hour (backend correction, bonus, daily visit). With $statistics
     * the week, month and year points change as well (backend correction of the legacy system).
     */
    public static function adjust(User $user, int $amount, PointReason $reason, ?User $by, string $note, bool $statistics = false): PointTransaction
    {
        if ($amount === 0) {
            throw new InvalidArgumentException('A point adjustment needs a non-zero amount.');
        }

        $transaction = DB::transaction(function () use ($user, $amount, $reason, $by, $note, $statistics): PointTransaction {
            $locked = self::lock($user);

            $transaction = self::book($locked, [
                'reason' => $reason,
                'amount' => $amount,
                'base_amount' => $amount,
                'by_id' => $by?->id,
                'note' => mb_substr($note, 0, 255),
            ]);

            if ($statistics) {
                self::addToStatistics($locked, $amount);
            }

            self::sync($user, $locked);

            return $transaction;
        });

        self::notify($user, $transaction);

        return $transaction;
    }

    private static function originalFor(Model $subject, PointReason $reason): ?PointTransaction
    {
        return PointTransaction::query()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('reason', $reason->value)
            ->whereNull('reverses_id')
            ->orderBy('id')
            ->first();
    }

    private static function lock(User $user): User
    {
        return User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $attributes */
    private static function book(User $locked, array $attributes): PointTransaction
    {
        $transaction = PointTransaction::create($attributes + [
            'user_id' => $locked->id,
            'happy_hour' => false,
            'counts_toward_limit' => false,
            'created_at' => now(),
        ]);

        $locked->increment('points', $transaction->amount);

        return $transaction;
    }

    /** Sum of today's limited bookings (day of config('app.timezone')). */
    private static function bookedToday(User $locked): int
    {
        $now = now()->setTimezone(config('app.timezone'));

        return (int) PointTransaction::query()
            ->where('user_id', $locked->id)
            ->where('counts_toward_limit', true)
            ->whereBetween('created_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])
            ->sum('amount');
    }

    private static function addToStatistics(User $locked, int $amount): void
    {
        $statistic = PointStatistic::query()->firstOrCreate(['user_id' => $locked->id]);
        $statistic->rollTo(now());
        $statistic->week_points += $amount;
        $statistic->month_points += $amount;
        $statistic->year_points += $amount;
        $statistic->save();
    }

    /** Carry the new sum over to the caller's instance. */
    private static function sync(User $user, User $locked): void
    {
        $user->setAttribute('points', $locked->points);
        $user->syncOriginalAttribute('points');
    }

    private static function notify(User $user, ?PointTransaction $transaction): void
    {
        if ($transaction !== null && self::$afterBooking !== null) {
            (self::$afterBooking)($user);
        }
    }
}
