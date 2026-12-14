<?php

use App\Points\HappyHour;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

it('applies on saturday between 12:00:00 and 16:59:59', function () {
    expect(HappyHour::applies(CarbonImmutable::parse('2026-12-12 12:00:00', 'Europe/Berlin')))->toBeTrue()
        ->and(HappyHour::applies(CarbonImmutable::parse('2026-12-12 16:59:59', 'Europe/Berlin')))->toBeTrue();
});

it('does not apply outside the hours or on sunday', function () {
    expect(HappyHour::applies(CarbonImmutable::parse('2026-12-12 11:59:59', 'Europe/Berlin')))->toBeFalse()
        ->and(HappyHour::applies(CarbonImmutable::parse('2026-12-12 17:00:00', 'Europe/Berlin')))->toBeFalse()
        ->and(HappyHour::applies(CarbonImmutable::parse('2026-12-13 13:00:00', 'Europe/Berlin')))->toBeFalse();
});

it('converts to Europe/Berlin before checking', function () {
    // Montag 2026-12-14 12:00 UTC = 13:00 Berlin.
    expect(HappyHour::applies(CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC')))->toBeTrue()
        // 16:30 UTC = 17:30 Berlin.
        ->and(HappyHour::applies(CarbonImmutable::parse('2026-12-14 16:30:00', 'UTC')))->toBeFalse();
});
