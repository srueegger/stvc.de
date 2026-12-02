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

// Probelauf (Task 12): struktur_3.inhalt enthielt "Wohl oder %26UUML%3Bbel".
it('decodes upper-case umlaut entities', function () {
    expect(LegacyText::html('Wohl%20oder%20%26UUML%3Bbel%2C%20%26AUML%3Bquivalent%2C%20%26OUML%3Bl'))
        ->toBe('<p>Wohl oder Übel, Äquivalent, Öl</p>')
        ->and(LegacyText::html('Wohl%20oder%20%26amp%3BUUML%3Bbel'))->toBe('<p>Wohl oder Übel</p>')
        ->and(LegacyText::html('A%20%26amp%3B%20B'))->toBe('<p>A & B</p>')
        ->and(LegacyText::plain('%26FOO%3B'))->toBe('&FOO;');
});

// Probelauf (Task 12): 148 struktur_17.titel und Bildtexte waren doppelt kodiert ("%26amp%3Bquot%3B").
it('decodes double-encoded entities in plain text', function () {
    expect(LegacyText::plain('%26amp%3Bquot%3BStar%20Trek%26amp%3Bquot%3B-Quoten%20vom%20Wochenende'))
        ->toBe('"Star Trek"-Quoten vom Wochenende')
        ->and(LegacyText::plain('Ji%26amp%3B%23345%3Bi'))->toBe('Jiři')
        ->and(LegacyText::plain('Tom%20%26amp%3Bamp%3B%20Jerry'))->toBe('Tom & Jerry')
        ->and(LegacyText::plain('Tom%20%26amp%3B%20Jerry'))->toBe('Tom & Jerry');
});

// Probelauf (Task 12): 471 Artikel zeigten Formatierungscodes des alten Redaktionssystems als Text,
// z. B. "{l ziel=&quot;http://www.fedcon.de/index_de.php&quot;}FedCon Homepage{.l}".
it('converts the formatting codes of the old editorial system', function () {
    $raw = rawurlencode('Infos: {l ziel=&quot;http://www.fedcon.de/index_de.php&quot;}FedCon Homepage{.l}, {f}fett{.f}, {k}kursiv{.k}, {u}unter{.u}'
        .'{z}{c farbe=&quot;red&quot;}rot{.c} {s zahl=&quot;12&quot;}gross{.s} {email an=&quot;x&#64;example.org&quot;}E-Mail{.email}');

    expect(LegacyText::html($raw))->toBe('<p>Infos: <a href="http://www.fedcon.de/index_de.php">FedCon Homepage</a>, <strong>fett</strong>, '
        .'<em>kursiv</em>, unter<br>rot gross E-Mail</p>');
});

it('converts quote, comment and image codes and flattens table codes', function () {
    expect(LegacyText::html(rawurlencode('A{zt}Zitat{.zt}B')))->toBe('<p>A</p><blockquote>Zitat</blockquote><p>B</p>')
        ->and(LegacyText::html(rawurlencode('{kb}Meinung{.kb}')))->toBe('<blockquote><strong>Kommentar:</strong><br>Meinung</blockquote>')
        ->and(LegacyText::html(rawurlencode('{eb}So geht es{.eb}')))->toBe('<blockquote><strong>Erklärung:</strong><br>So geht es</blockquote>')
        ->and(LegacyText::html(rawurlencode('{b quelle=&quot;http://example.org/a.jpg&quot;}')))->toBe('<p><img src="http://example.org/a.jpg" alt=""></p>')
        ->and(LegacyText::html(rawurlencode('{t}<br />{sp}Warp{.sp}{sp}Faktor{.sp}<br />{ze}Warp 1{.ze}{ze}1{.ze}<br />{.t}')))
        ->toBe('<p><br />Warp | Faktor<br />Warp 1 | 1<br /></p>')
        ->and(LegacyText::html(rawurlencode('{m}3|links{.m} {media}x{.media}')))->toBe('<p>{m}3|links{.m} {media}x{.media}</p>');
});

// Probelauf (Task 12): aeltere Schreibweise "{f Titel f}"/"{k Text k}" (11 Artikel, 1 Rezept) und ein
// Link mit Zeilenumbruch nach "ziel=".
it('converts the older bold and italic codes and links broken after ziel=', function () {
    expect(LegacyText::html(rawurlencode('{f Episoden: f}')))->toBe('<p><strong>Episoden:</strong></p>')
        ->and(LegacyText::html(rawurlencode('{f {k New Worlds k} f}stammt')))->toBe('<p><strong><em>New Worlds</em></strong>stammt</p>')
        ->and(LegacyText::html(rawurlencode("{l ziel=\r\n&quot;http://example.org/a.html&quot;}hier{.l}")))->toBe('<p><a href="http://example.org/a.html">hier</a></p>');
});

it('unwraps raw mailto links in rich text and keeps their text', function () {
    LegacyText::takeRemovedEmails();

    expect(LegacyText::html(rawurlencode('<p>Schreib der <a href="mailto:redaktion@example.org">Redaktion</a>.</p>')))
        ->toBe('<p>Schreib der Redaktion.</p>')
        ->and(LegacyText::html(rawurlencode('Code: {l ziel="mailto:redaktion@example.org"}Kontakt{.l}')))
        ->toBe('<p>Code: Kontakt</p>')
        ->and(LegacyText::takeRemovedEmails())->toBe(2)
        ->and(LegacyText::takeRemovedEmails())->toBe(0);
});

it('removes a mailto link whose text is itself an address', function () {
    $count = 0;

    expect(LegacyText::stripEmails('An <a href="mailto:max@example.org"><b>max@example.org</b></a> senden', $count))
        ->toBe('An  senden')
        ->and($count)->toBe(1)
        ->and(LegacyText::html(rawurlencode('<p>An <a href=\'mailto:max@example.org\'>max@example.org</a></p>')))->toBe('<p>An </p>');
});

it('removes entity- and url-encoded addresses', function () {
    $count = 0;

    expect(LegacyText::stripEmails('a info&#64;example.org b info&#x40;example.org c info%40example.org d info&commat;example.org e', $count))
        ->toBe('a  b  c  d  e')
        ->and($count)->toBe(4)
        // double-encoded "&amp;#64;" survives the first decoding pass
        ->and(LegacyText::html(rawurlencode('<p>Post an info&amp;#64;example.org</p>')))->toBe('<p>Post an </p>')
        ->and(LegacyText::plain(rawurlencode('Post an info&amp;#64;example.org bitte')))->toBe('Post an bitte');
});

it('removes bare addresses from plain text and counts them', function () {
    LegacyText::takeRemovedEmails();

    expect(LegacyText::plain(rawurlencode('Schreibt mir: max@example.org oder mailto:x.y@mail.example.com bitte')))
        ->toBe('Schreibt mir: oder bitte')
        ->and(LegacyText::takeRemovedEmails())->toBe(2)
        ->and(LegacyText::plain('Kein @-Zeichen und kein Name@'))->toBe('Kein @-Zeichen und kein Name@')
        ->and(LegacyText::takeRemovedEmails())->toBe(0);
});
