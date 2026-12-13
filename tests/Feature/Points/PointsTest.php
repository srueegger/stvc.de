<?php

use App\Models\PointStatistic;
use App\Models\PointTransaction;
use App\Models\Tag;
use App\Models\User;
use App\Points\PointReason;
use App\Points\Points;
use Carbon\Carbon;
use Spatie\Permission\Models\Role;

/** Montag 2026-12-14 10:00 Berlin: ausserhalb der Happy Hour. */
function pointsTestFreeze(string $at = '2026-12-14 10:00:00'): void
{
    Carbon::setTestNow(Carbon::parse($at, 'Europe/Berlin'));
}

function pointsTestSubject(): Tag
{
    return Tag::factory()->create();
}

/** Bucht direkt einen limitierten Tagesbetrag, ohne den Service. */
function pointsTestSeedDay(User $user, int $amount, ?string $at = null): void
{
    PointTransaction::factory()->create([
        'user_id' => $user->id,
        'amount' => $amount,
        'base_amount' => $amount,
        'created_at' => $at ? Carbon::parse($at, 'Europe/Berlin') : now(),
    ]);
}

afterEach(fn () => Carbon::setTestNow());

it('awards 50 points for a forum post outside happy hour', function () {
    pointsTestFreeze();
    $user = User::factory()->create();

    $transaction = Points::award($user, PointReason::ForumPost, 50, pointsTestSubject());

    expect($transaction->amount)->toBe(50)
        ->and($transaction->base_amount)->toBe(50)
        ->and($transaction->happy_hour)->toBeFalse()
        ->and($transaction->counts_toward_limit)->toBeTrue()
        ->and($user->fresh()->points)->toBe(50)
        ->and($user->points)->toBe(50);

    $stat = PointStatistic::where('user_id', $user->id)->first();
    expect($stat->week_points)->toBe(50)
        ->and($stat->month_points)->toBe(50)
        ->and($stat->year_points)->toBe(50)
        ->and($stat->week)->toBe('2026-W51')
        ->and($stat->month)->toBe('2026-12')
        ->and($stat->year)->toBe(2026);
});

it('doubles in happy hour', function () {
    pointsTestFreeze('2026-12-14 13:00:00');
    $user = User::factory()->create();

    $transaction = Points::award($user, PointReason::ForumPost, 50);

    expect($transaction->amount)->toBe(100)
        ->and($transaction->happy_hour)->toBeTrue()
        ->and($transaction->base_amount)->toBe(50)
        ->and($user->fresh()->points)->toBe(100);
});

it('does not double bookings that do not count toward the limit', function () {
    pointsTestFreeze('2026-12-14 13:00:00');
    $user = User::factory()->create();

    $transaction = Points::adjust($user, 5, PointReason::DailyVisit, null, 'Täglicher Besuch');

    expect($transaction->amount)->toBe(5)
        ->and($transaction->happy_hour)->toBeFalse()
        ->and($transaction->counts_toward_limit)->toBeFalse()
        ->and(PointStatistic::where('user_id', $user->id)->exists())->toBeFalse();
});

it('skips a booking that would exceed the daily limit', function () {
    pointsTestFreeze();
    $user = User::factory()->create();
    pointsTestSeedDay($user, 2960);

    expect(Points::award($user, PointReason::ForumPost, 50))->toBeNull()
        ->and(PointTransaction::where('user_id', $user->id)->count())->toBe(1);

    $other = User::factory()->create();
    pointsTestSeedDay($other, 2950);

    expect(Points::award($other, PointReason::ForumPost, 50))->not->toBeNull()
        ->and($other->fresh()->points)->toBe(50);
});

it('resets the limit at midnight Europe/Berlin', function () {
    $user = User::factory()->create();
    pointsTestSeedDay($user, 3000, '2026-12-14 23:59:00');

    pointsTestFreeze('2026-12-14 23:59:30');
    expect(Points::award($user, PointReason::ForumPost, 50))->toBeNull();

    pointsTestFreeze('2026-12-15 00:00:00');
    expect(Points::award($user, PointReason::ForumPost, 50))->not->toBeNull();
});

it('does not limit forum admins', function () {
    pointsTestFreeze();
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
    pointsTestSeedDay($admin, 3000);

    expect(Points::award($admin, PointReason::ForumPost, 50))->not->toBeNull();
});

it('awards nothing to unverified or anonymized members', function () {
    pointsTestFreeze();

    foreach ([User::factory()->unverified()->create(), User::factory()->anonymized()->create(), User::factory()->legacyUnclaimed()->create()] as $user) {
        expect(Points::award($user, PointReason::ForumPost, 50))->toBeNull();
    }

    expect(PointTransaction::count())->toBe(0);
});

it('awards nothing for a non-positive base amount', function () {
    pointsTestFreeze();
    $user = User::factory()->create();

    expect(Points::award($user, PointReason::ForumPost, 0))->toBeNull()
        ->and(Points::award($user, PointReason::ForumPost, -5))->toBeNull();
});

it('never books twice under concurrency', function () {
    pointsTestFreeze();
    $user = User::factory()->create();
    pointsTestSeedDay($user, 2950);

    $results = [
        Points::award(User::find($user->id), PointReason::ForumPost, 50),
        Points::award(User::find($user->id), PointReason::ForumPost, 50),
    ];

    expect(collect($results)->filter()->count())->toBe(1)
        ->and(collect($results)->whereNull()->count())->toBe(1)
        ->and(PointTransaction::where('user_id', $user->id)->where('amount', 50)->count())->toBe(1)
        ->and($user->fresh()->points)->toBe(50);
});

it('reverses exactly the booked amount once', function () {
    pointsTestFreeze('2026-12-14 13:00:00');
    $user = User::factory()->create();
    $subject = pointsTestSubject();
    $original = Points::award($user, PointReason::ForumPost, 50, $subject);

    $reversal = Points::reverse($subject, PointReason::ForumPost, null);
    $again = Points::reverse($subject, PointReason::ForumPost, null);

    expect($original->amount)->toBe(100)
        ->and($reversal->amount)->toBe(-100)
        ->and($reversal->reason)->toBe(PointReason::Reversal)
        ->and($reversal->reverses_id)->toBe($original->id)
        ->and($reversal->counts_toward_limit)->toBeFalse()
        ->and($again)->toBeNull()
        ->and(PointTransaction::where('reverses_id', $original->id)->count())->toBe(1)
        ->and($user->fresh()->points)->toBe(0);

    // Statistik bleibt unveraendert.
    expect(PointStatistic::where('user_id', $user->id)->first()->week_points)->toBe(100);
});

it('reverses a fallback for legacy subjects without booking', function () {
    pointsTestFreeze();
    $user = User::factory()->create(['points' => 500]);
    $subject = pointsTestSubject();
    $subject->forceFill(['author_id' => $user->id]);

    $reversal = Points::reverse($subject, PointReason::ForumPost, null, fallback: 50);
    $again = Points::reverse($subject, PointReason::ForumPost, null, fallback: 50);

    expect($reversal->amount)->toBe(-50)
        ->and($reversal->user_id)->toBe($user->id)
        ->and($again)->toBeNull()
        ->and($user->fresh()->points)->toBe(450);
});

it('books nothing without booking and without fallback', function () {
    pointsTestFreeze();

    expect(Points::reverse(pointsTestSubject(), PointReason::ForumPost, null))->toBeNull();
});

it('does not floor points at zero', function () {
    pointsTestFreeze();
    $user = User::factory()->create(['points' => 20]);
    $subject = pointsTestSubject();
    $subject->forceFill(['author_id' => $user->id]);

    Points::reverse($subject, PointReason::ForumPost, null, fallback: 50);

    expect($user->fresh()->points)->toBe(-30);
});

it('adjusts without limit and optionally with statistics', function () {
    pointsTestFreeze();
    $user = User::factory()->create();
    $admin = User::factory()->create();
    pointsTestSeedDay($user, 3000);

    $plain = Points::adjust($user, 200, PointReason::Adjustment, $admin, 'Korrektur');
    expect($plain->by_id)->toBe($admin->id)
        ->and($plain->note)->toBe('Korrektur')
        ->and(PointStatistic::where('user_id', $user->id)->exists())->toBeFalse();

    Points::adjust($user, -80, PointReason::Adjustment, $admin, 'Korrektur', statistics: true);

    expect($user->fresh()->points)->toBe(120)
        ->and(PointStatistic::where('user_id', $user->id)->first()->week_points)->toBe(-80);
});

it('calls the afterBooking hook with the user', function () {
    pointsTestFreeze();
    $user = User::factory()->create();
    $seen = [];
    Points::$afterBooking = function (User $u) use (&$seen) {
        $seen[] = $u->id;
    };

    Points::award($user, PointReason::ForumPost, 50);
    Points::adjust($user, 5, PointReason::DailyVisit, null, 'Besuch');
    Points::$afterBooking = null;

    expect($seen)->toBe([$user->id, $user->id]);
});

it('rolls statistics into the previous period on a new week, month and year', function () {
    $stat = PointStatistic::factory()->create([
        'week' => '2026-W49', 'week_points' => 100, 'prev_week_points' => 10,
        'month' => '2026-11', 'month_points' => 400, 'prev_month_points' => 0,
        'year' => 2026, 'year_points' => 900, 'prev_year_points' => 5,
    ]);

    // Neue Woche, gleicher Monat und Jahr.
    $stat->rollTo(Carbon::parse('2026-12-07 10:00:00', 'Europe/Berlin'));
    expect($stat->week)->toBe('2026-W50')
        ->and($stat->week_points)->toBe(0)
        ->and($stat->prev_week_points)->toBe(110)
        // Monat November -> Dezember wechselt mit.
        ->and($stat->month)->toBe('2026-12')
        ->and($stat->month_points)->toBe(0)
        ->and($stat->prev_month_points)->toBe(400)
        ->and($stat->year_points)->toBe(900)
        ->and($stat->prev_year_points)->toBe(5);

    // Neues Jahr schaltet alles.
    $stat->week_points = 30;
    $stat->month_points = 30;
    $stat->rollTo(Carbon::parse('2027-01-04 10:00:00', 'Europe/Berlin'));
    expect($stat->year)->toBe(2027)
        ->and($stat->year_points)->toBe(0)
        ->and($stat->prev_year_points)->toBe(905)
        ->and($stat->prev_week_points)->toBe(140)
        ->and($stat->prev_month_points)->toBe(430)
        ->and($stat->week)->toBe('2027-W01')
        ->and($stat->month)->toBe('2027-01');
});

it('does not push a previous period below zero when rolling', function () {
    $stat = PointStatistic::factory()->create([
        'week' => '2026-W49', 'week_points' => -100, 'prev_week_points' => 10,
        'month' => '2026-12', 'year' => 2026,
    ]);

    $stat->rollTo(Carbon::parse('2026-12-07 10:00:00', 'Europe/Berlin'));

    expect($stat->prev_week_points)->toBe(0);
});

it('returns null for a duplicate reverse on a real booking, also when the reversal already exists', function () {
    pointsTestFreeze();
    $user = User::factory()->create();
    $subject = pointsTestSubject();
    $original = Points::award($user, PointReason::ForumPost, 50, $subject);
    // Gegenbuchung, die "dazwischen" von einem anderen Prozess committed wurde.
    PointTransaction::factory()->create([
        'user_id' => $user->id, 'reason' => PointReason::Reversal, 'amount' => -50, 'base_amount' => -50,
        'counts_toward_limit' => false, 'reverses_id' => $original->id,
        'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(),
    ]);

    expect(Points::reverse($subject, PointReason::ForumPost, null))->toBeNull()
        ->and(PointTransaction::where('reverses_id', $original->id)->count())->toBe(1);
});

it('returns null for a duplicate fallback reverse when the marker already exists', function () {
    pointsTestFreeze();
    $user = User::factory()->create(['points' => 100]);
    $subject = pointsTestSubject();
    $subject->forceFill(['author_id' => $user->id]);
    PointTransaction::factory()->create([
        'user_id' => $user->id, 'reason' => PointReason::Reversal, 'amount' => -50, 'base_amount' => -50,
        'counts_toward_limit' => false,
        'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(),
    ]);

    expect(Points::reverse($subject, PointReason::ForumPost, null, fallback: 50))->toBeNull()
        ->and($user->fresh()->points)->toBe(100);
});

it('rejects a zero adjustment', function () {
    pointsTestFreeze();

    Points::adjust(User::factory()->create(), 0, PointReason::Adjustment, null, 'nichts');
})->throws(InvalidArgumentException::class);
