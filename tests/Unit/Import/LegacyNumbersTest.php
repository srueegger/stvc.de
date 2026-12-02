<?php

use App\Import\Legacy\LegacyNumbers;

it('parses decimals in dot and comma notation', function (mixed $input, ?float $expected) {
    expect(LegacyNumbers::decimal($input))->toBe($expected);
})->with([
    'db string' => ['4.21', 4.21],
    'comma' => ['3,45', 3.45],
    'percent' => ['12,3 %', 12.3],
    'thousands' => ['1.234,5', 1234.5],
    'float' => [7.4, 7.4],
    'int' => [3, 3.0],
    'blank' => ['  ', null],
    'null' => [null, null],
    'garbage' => ['n/a', null],
]);

it('parses viewers into absolute numbers', function (mixed $input, ?int $expected) {
    expect(LegacyNumbers::viewers($input))->toBe($expected);
})->with([
    'db decimal in millions' => ['4.21', 4_210_000],
    'comma millions' => ['4,21', 4_210_000],
    'mio suffix' => ['1,2 Mio.', 1_200_000],
    'mio without dot' => ['2 Mio', 2_000_000],
    'absolute' => ['1250000', 1_250_000],
    'zero' => ['0.00', 0],
    'blank' => ['', null],
    'garbage' => ['n/a', null],
    'negative' => ['-1', null],
]);

it('accepts only whole ranks of at least 1', function (mixed $input, ?int $expected) {
    expect(LegacyNumbers::rank($input))->toBe($expected);
})->with([
    ['86', 86], [86, 86], ['n/a', null], ['3,5', null], ['0', null], [null, null], ['', null],
]);

it('detects the clamp value of the old decimal(3,2) columns', function () {
    expect(LegacyNumbers::isClamped(9.99))->toBeTrue()
        ->and(LegacyNumbers::isClamped(9.98))->toBeFalse()
        ->and(LegacyNumbers::isClamped(null))->toBeFalse();
});
