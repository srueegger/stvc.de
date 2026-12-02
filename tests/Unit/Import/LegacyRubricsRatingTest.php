<?php

use App\Import\Legacy\LegacyRubrics;
use Tests\TestCase;

uses(TestCase::class);

it('maps the legacy 0-15 points scale onto 0-10 in half steps', function (int|string $note, float $rating) {
    expect(LegacyRubrics::rating($note))->toBe($rating);
})->with([
    'points 15 (1+)' => [15, 10.0],
    'points 14 (1)' => [14, 9.5],
    'points 13 (1-)' => [13, 8.5],
    'points 12 (2+)' => [12, 8.0],
    'points 11 (2)' => [11, 7.5],
    'points 10 (2-)' => [10, 6.5],
    'points 9 (3+)' => [9, 6.0],
    'points 8 (3)' => [8, 5.5],
    'points 7 (3-)' => [7, 4.5],
    'points 6 (4+)' => [6, 4.0],
    'points 5 (4)' => [5, 3.5],
    'points 4 (4-)' => [4, 2.5],
    'points 1 (5-)' => [1, 0.5],
    'points 0 (6)' => [0, 0.0],
    'string from the database' => ['12', 8.0],
]);

it('treats missing ratings as null without flagging them', function (int|string|null $note) {
    expect(LegacyRubrics::rating($note))->toBeNull()
        ->and(LegacyRubrics::ratingOutOfRange($note))->toBeFalse();
})->with([[null], [-1], ['-1'], ['']]);

it('flags ratings outside the legacy scale', function (int|string $note) {
    expect(LegacyRubrics::rating($note))->toBeNull()
        ->and(LegacyRubrics::ratingOutOfRange($note))->toBeTrue();
})->with([[16], [99], [-2], ['abc']]);

it('keeps every mapped rating on a half step within 0-10', function () {
    foreach (range(0, 15) as $points) {
        $rating = LegacyRubrics::rating($points);
        expect($rating)->toBeGreaterThanOrEqual(0.0)->toBeLessThanOrEqual(10.0)
            ->and(fmod($rating * 2, 1.0))->toBe(0.0);
    }
});
