<?php

use App\Import\Legacy\LegacyText;
use Tests\TestCase;

uses(TestCase::class);

it('decodes url encoding, windows-1252 and entities', function () {
    expect(LegacyText::plain('Der%20F%26uuml%3Brsorger%2C%20Teil%201'))->toBe('Der Fürsorger, Teil 1')
        ->and(LegacyText::plain('f%26uuml%3Br%2099%80'))->toBe('für 99€')
        ->and(LegacyText::plain('M%FCnchen'))->toBe('München')
        ->and(LegacyText::plain('C%2B%2B+Code'))->toBe('C+++Code'); // literales '+' bleibt, kein Leerzeichen
});

it('turns entity-encoded html into real html', function () {
    expect(LegacyText::html('%26lt%3Ba%20href%3D%26quot%3Bhttp%3A%2F%2Fx.de%26quot%3B%26gt%3BLink%26lt%3B%2Fa%26gt%3B'))
        ->toBe('<p><a href="http://x.de">Link</a></p>');
});

it('builds paragraphs and line breaks from plain text', function () {
    expect(LegacyText::html(rawurlencode("Erster Absatz.\nZweite Zeile.\n\nZweiter Absatz.")))
        ->toBe('<p>Erster Absatz.<br>Zweite Zeile.</p><p>Zweiter Absatz.</p>');
});

it('maps empty timestamps and dates to null', function () {
    expect(LegacyText::timestamp(0))->toBeNull()
        ->and(LegacyText::timestamp(1035490412)->toDateString())->toBe('2002-10-24')
        ->and(LegacyText::germanDate('21.06.1996')->toDateString())->toBe('1996-06-21')
        ->and(LegacyText::germanDate('00.00.0000'))->toBeNull();
});

it('detects leftover encoding', function () {
    expect(LegacyText::hasResidue('Text %26 mehr'))->toBeTrue()
        ->and(LegacyText::hasResidue('Café & Bar'))->toBeFalse();
});

it('returns null for empty input and keeps existing block tags', function () {
    expect(LegacyText::plain(null))->toBeNull()
        ->and(LegacyText::plain(''))->toBeNull()
        ->and(LegacyText::html(null))->toBeNull()
        ->and(LegacyText::html('%3Cp%3EHallo%3C%2Fp%3E'))->toBe('<p>Hallo</p>')
        ->and(LegacyText::plain('%3Cp%3EA%3C%2Fp%3E%0A%3Cp%3EB%3C%2Fp%3E'))->toBe("A\nB")
        ->and(LegacyText::germanDate('31.02.2000'))->toBeNull()
        ->and(LegacyText::germanDate('abc'))->toBeNull();
});
