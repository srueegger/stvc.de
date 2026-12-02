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

it('decodes only html 4.01 entities', function () {
    expect(LegacyText::plain('a%26colon%3Bb%26NewLine%3Bc%26apos%3Bd'))->toBe('a&colon;b&NewLine;c&apos;d')
        ->and(LegacyText::plain('%26uuml%3B%26quot%3B%26amp%3B'))->toBe('ü"&');
});

it('removes only complete tags in plain text', function () {
    expect(LegacyText::plain('Ich <3 dich und a <b ende'))->toBe('Ich <3 dich und a <b ende')
        ->and(LegacyText::plain('<b>fett</b>'))->toBe('fett')
        ->and(LegacyText::plain('<a href="x">L</a>'))->toBe('L')
        ->and(LegacyText::plain('a<!-- c -->b<br/>c'))->toBe("ab\nc");
});

it('wraps bare text around block tags into paragraphs', function () {
    expect(LegacyText::html("Intro\r\n\r\n<ul><li>A</li></ul>\r\nOutro"))
        ->toBe('<p>Intro</p><ul><li>A</li></ul><p>Outro</p>')
        ->and(LegacyText::html('Text <b>fett</b> und <a href="x">L</a><br>Zeile'))
        ->toBe('<p>Text <b>fett</b> und <a href="x">L</a><br>Zeile</p>')
        ->and(LegacyText::html('<div><p>A</p>x</div>y'))->toBe('<div><p>A</p>x</div><p>y</p>');
});

it('handles utf-8 input, crlf and partial dates', function () {
    expect(LegacyText::plain('%C3%A9'))->toBe('é')
        ->and(LegacyText::plain("A\r\nB"))->toBe("A\nB")
        ->and(LegacyText::html("A\r\nB\r\n\r\nC"))->toBe('<p>A<br>B</p><p>C</p>')
        ->and(LegacyText::germanDate('1996'))->toBeNull()
        ->and(LegacyText::germanDate('06.1996'))->toBeNull()
        ->and(LegacyText::germanDate('00.06.1996'))->toBeNull();
});

it('uses the app timezone for timestamps', function () {
    $ts = LegacyText::timestamp('1035490412');

    expect($ts->format('Y-m-d H:i P'))->toBe('2002-10-24 22:13 +02:00');
});
