<?php

use App\Models\PointStatistic;
use App\Models\PointTransaction;
use App\Models\User;
use App\Points\PointReason;
use Carbon\Carbon;

afterEach(fn () => Carbon::setTestNow());

it('the first page view of a day books 5 points once', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $member = User::factory()->create(['points' => 10]);

    $this->actingAs($member)->get('/')->assertOk();

    $transaction = PointTransaction::query()->sole();
    expect($transaction->reason)->toBe(PointReason::DailyVisit)
        ->and($transaction->amount)->toBe(5)
        ->and($transaction->counts_toward_limit)->toBeFalse()
        ->and($transaction->note)->toBe('Täglicher Besuch')
        ->and($member->fresh()->points)->toBe(15)
        ->and($member->fresh()->last_visit_bonus_on->toDateString())->toBe('2026-12-14');
});

it('a second view the same day books nothing', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $member = User::factory()->create(['points' => 0]);

    $this->actingAs($member)->get('/')->assertOk();
    $this->actingAs($member->fresh())->get('/')->assertOk();
    expect(PointTransaction::query()->count())->toBe(1);

    Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Europe/Berlin'));
    $this->actingAs($member->fresh())->get('/')->assertOk();

    expect(PointTransaction::query()->count())->toBe(2)
        ->and($member->fresh()->points)->toBe(10);
});

it('guests and unverified members get nothing', function () {
    $unverified = User::factory()->unverified()->create(['points' => 0]);

    $this->get('/')->assertOk();
    $this->actingAs($unverified)->get('/')->assertOk();

    expect(PointTransaction::query()->count())->toBe(0)
        ->and($unverified->fresh()->last_visit_bonus_on)->toBeNull()
        ->and($unverified->fresh()->points)->toBe(0);
});

it('it does not count toward the daily limit', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $member = User::factory()->create(['points' => 0]);

    $this->actingAs($member)->get('/')->assertOk();

    expect(PointTransaction::query()->where('counts_toward_limit', true)->count())->toBe(0)
        ->and(PointStatistic::query()->where('user_id', $member->id)->exists())->toBeFalse();
});

it('a failing booking does not break the request', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'Europe/Berlin'));
    $member = User::factory()->create(['points' => 0]);

    PointTransaction::creating(fn () => throw new RuntimeException('Buchung kaputt'));

    $this->actingAs($member)->get('/')->assertOk();

    expect(PointTransaction::query()->count())->toBe(0)
        ->and($member->fresh()->last_visit_bonus_on)->toBeNull();
});
