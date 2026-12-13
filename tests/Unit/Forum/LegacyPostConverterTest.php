<?php

use App\Forum\Legacy\LegacyForumText;
use App\Forum\Legacy\LegacyPostConverter;

/**
 * Builds the legacy storage format: rawurlencode() of already escaped text, CRLF newlines.
 */
function legacyRaw(string $escaped): string
{
    return str_replace('%0A', '%0D%0A', rawurlencode($escaped));
}

function legacyHtml(string $escaped): string
{
    return LegacyPostConverter::toHtml(legacyRaw($escaped));
}

function legacyDom(string $html): DOMXPath
{
    $doc = new DOMDocument;
    expect($doc->loadXML('<root>'.$html.'</root>'))->toBeTrue();

    return new DOMXPath($doc);
}

it('converts bold codes in old and new style', function () {
    expect(legacyHtml('{f}fett{.f}'))->toContain('<strong>fett</strong>')
        ->and(LegacyPostConverter::toHtml('%26lt%3Bfett%26gt%3Ba%26lt%3B%2Ffett%26gt%3B'))->toContain('<strong>a</strong>')
        ->and(legacyHtml('{K}schief{.k} &lt;Unterstrichen&gt;u&lt;/unterstrichen&gt;'))
        ->toContain('<em>schief</em>')
        ->toContain('<u>u</u>');
});

it('nests quotes', function () {
    $xpath = legacyDom(legacyHtml('{zt}a{zt}b{zt}c{.zt}{.zt}{.zt}'));

    expect($xpath->query('//blockquote/blockquote/blockquote')->length)->toBe(1)
        ->and($xpath->query('//blockquote')->length)->toBe(3);
});

it('closes an unclosed quote at the end', function () {
    expect(legacyHtml('{zt}a'))->toBe('<blockquote>a</blockquote>');
});

it('keeps a closing code without opening as text', function () {
    expect(legacyHtml('a{.zt}'))->toBe('<p>a{.zt}</p>');
});

it('resolves crossed nesting into well-formed html', function () {
    $html = legacyHtml('{f}{k}x{.f}y{.k}');
    $xpath = legacyDom($html);

    expect($html)->toBe('<p><strong><em>x</em></strong><em>y</em></p>')
        ->not->toContain('{.k}')
        ->and($xpath->query('//strong/em[.="x"]')->length)->toBe(1)
        ->and($xpath->query('//em[not(ancestor::strong)][.="y"]')->length)->toBe(1);
});

it('re-opens inner elements across several crossed closers', function () {
    $html = legacyHtml('{zt}{f}{k}a{.zt}b{.f}c{.k}d');
    $xpath = legacyDom($html);

    expect($html)->not->toContain('{.')
        ->and($xpath->query('//blockquote//strong//em[.="a"]')->length)->toBe(1)
        ->and($xpath->query('//strong[not(ancestor::blockquote)]//em[.="b"]')->length)->toBe(1)
        ->and($xpath->query('//em[not(ancestor::strong)][.="c"]')->length)->toBe(1)
        ->and($html)->toEndWith('d</p>');
});

it('keeps a closer without any open element as text after crossed nesting', function () {
    expect(legacyHtml('{f}x{.f}{.k}'))->toBe('<p><strong>x</strong>{.k}</p>');
});

it('drops links with forbidden schemes', function () {
    $html = legacyHtml('{l ziel=&quot;javascript:alert(1)&quot;}klick{.l}');

    expect($html)->toBe('<p>klick</p>');
});

it('keeps escaped ampersands in link targets', function () {
    // The sanitizer writes "=" as "&#61;": compare the parsed attribute value.
    $html = legacyHtml('{l ziel=&quot;https://a.test/?a=1&amp;b=2&quot;}x{.l}');
    $link = legacyDom($html)->query('//a')->item(0);

    expect($link?->getAttribute('href'))->toBe('https://a.test/?a=1&b=2')
        ->and($html)->toContain('&amp;b')
        ->toContain('rel="nofollow ugc noopener"')
        ->toContain('>x</a>');
});

it('converts old style links', function () {
    expect(legacyHtml('&lt;url name=&quot;Seite&quot;&gt;https://a.test/s&lt;/url&gt;'))
        ->toContain('href="https://a.test/s"')
        ->toContain('>Seite</a>');
});

it('shows https images and links other images', function () {
    expect(legacyHtml('{b quelle=&quot;https://a.test/x.png&quot;}'))
        ->toContain('<img src="https://a.test/x.png" alt="Bild"')
        ->and(legacyHtml('{b quelle=&quot;http://a.test/x.png&quot;}'))
        ->toContain('<a href="http://a.test/x.png"')
        ->toContain('>Bild: http://a.test/x.png</a>')
        ->not->toContain('<img');
});

it('cannot inject attributes through image urls', function () {
    $html = legacyHtml('&lt;bild&gt;https://a.test/&quot; onerror=&quot;x&lt;/bild&gt;');

    expect($html)->not->toContain('onerror="')
        ->and(legacyDom($html)->query('//@onerror')->length)->toBe(0);
});

it('drops colour and size styles', function () {
    expect(legacyHtml('{c farbe=&quot;red;background:url(x)&quot;}rot{.c}'))->toBe('<p>rot</p>')
        ->and(legacyHtml('{s zahl=&quot;20&quot;}gross{.s} {s art=&quot;Verdana&quot;}schrift{.s}'))
        ->toBe('<p>gross schrift</p>');
});

it('turns spoilers into details', function () {
    expect(legacyHtml('{sp}geheim{.sp}'))
        ->toBe('<details><summary>Spoiler anzeigen</summary>geheim</details>');
});

it('rewrites links to old posts and threads', function () {
    expect(legacyHtml('{l ziel=&quot;https://www.voyager-center.de/community/forum/beitragid-123.stvc&quot;}x{.l}'))
        ->toContain('href="/forum/beitrag/123"')
        ->and(legacyHtml('{l ziel=&quot;http://voyager-center.de/community/forum/themaid-45-seite-3.stvc&quot;}x{.l}'))
        ->toContain('href="/forum/thema/45"')
        ->and(legacyHtml('{l ziel=&quot;http://www.voyager-center.de/serien/index.stvc&quot;}x{.l}'))
        ->toContain('href="/serien/index.stvc"');
});

it('uses the given post url resolver', function () {
    $raw = legacyRaw('{l ziel=&quot;https://www.voyager-center.de/community/forum/beitragid-7.stvc&quot;}x{.l}');

    expect(LegacyPostConverter::toHtml($raw, fn (int $id) => "/p/{$id}"))->toContain('href="/p/7"');
});

it('decodes windows-1252 bytes and entities', function () {
    expect(LegacyForumText::decode('B%E4r%20%84zitiert%93'))->toBe('Bär „zitiert“')
        ->and(LegacyForumText::decode('M%26uuml%3Bhle%0D%0Azwei%5C'))->toBe("Mühle\nzwei")
        ->and(LegacyForumText::decode('5%26curren%3B'))->toBe('5€')
        ->and(LegacyForumText::decode('%26curren%3B%20allein'))->toBe('¤ allein')
        ->and(LegacyForumText::decode(null))->toBe('')
        ->and(legacyHtml('B&auml;r'))->toBe('<p>Bär</p>');
});

it('shows typed html as text', function () {
    $html = legacyHtml('&lt;script&gt;alert(1)&lt;/script&gt;');

    expect($html)->toContain('&lt;script&gt;')
        ->and(legacyDom($html)->query('//script')->length)->toBe(0);
});

it('replaces smileys and signs in text only', function () {
    expect(legacyHtml('Hallo:lol'))
        ->toContain('Hallo<img src="/images/forum/smileys/lol.gif" alt=":lol"')
        ->and(legacyHtml(':closed:'))->toContain('src="/images/forum/modschilder/closed.jpeg"')
        ->and(legacyHtml('{l ziel=&quot;https://a.test/:lol&quot;}x{.l}'))
        ->toContain('href="https://a.test/:lol"');
});

it('keeps only the text of e-mail codes', function () {
    $html = legacyHtml('{email an=&quot;a@b.test&quot;}schreib mir{.email} &lt;email name=&quot;hier&quot;&gt;c@d.test&lt;/email&gt;');

    expect($html)->toBe('<p>schreib mir hier</p>');
});

it('removes plain addresses from the text', function () {
    expect(legacyHtml('Mail an a@b.test bitte'))->not->toContain('a@b.test');
});

it('splits paragraphs on blank lines', function () {
    expect(legacyHtml("eins\nzwei\n\ndrei"))->toBe('<p>eins<br />zwei</p><p>drei</p>');
});

it('converts line codes and rules', function () {
    expect(legacyHtml('a{z}b&lt;br /&gt;c{ln}d&lt;linie&gt;'))
        ->toBe('<p>a<br />b<br />c</p><hr /><p>d</p><hr />');
});

it('links media and drops banners and easter eggs', function () {
    expect(legacyHtml('{media}https://a.test/v{/media}{banner}b.png{.banner}&thorn;.12&thorn;'))
        ->toContain('<a href="https://a.test/v"')
        ->toContain('>https://a.test/v</a>')
        ->not->toContain('b.png')
        ->not->toContain('12');
});

it('converts the quote header of the old quote button', function () {
    $html = legacyHtml('{zt}{f}{l ziel=&quot;https://www.voyager-center.de/community/forum/beitragid-9.stvc&quot;}Testnutzer{.l} schrieb am 01.01.2006:{.f}{z}Zitat{.zt}{z}Antwort');

    expect($html)->toBe(
        '<blockquote><strong><a href="/forum/beitrag/9" rel="nofollow ugc noopener">Testnutzer</a> schrieb am 01.01.2006:</strong><br />Zitat</blockquote><p>Antwort</p>'
    );
});

it('returns an empty string for empty input', function () {
    expect(LegacyPostConverter::toHtml(null))->toBe('')
        ->and(LegacyPostConverter::toHtml(''))->toBe('');
});
