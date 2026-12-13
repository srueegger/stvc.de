<?php

use App\Forum\ForumHtml;

it('removes scripts with their content', function () {
    expect(ForumHtml::clean('<script>alert(1)</script><p>x</p>'))->toBe('<p>x</p>');
});

it('drops javascript hrefs', function () {
    expect(ForumHtml::clean('<a href="javascript:alert(1)">x</a>'))->not->toContain('href');
});

it('forces rel on links', function () {
    expect(ForumHtml::clean('<a href="https://a.test">x</a>'))
        ->toContain('href="https://a.test"')
        ->toContain('rel="nofollow ugc noopener"');
});

it('removes http images', function () {
    expect(ForumHtml::clean('<p>a<img src="http://a.test/b.png">b</p>'))->toBe('<p>ab</p>');
});

it('keeps https images with forced attributes only', function () {
    $out = ForumHtml::clean('<img src="https://a.test/b.png" onerror="x" alt="b" class="c">');

    expect($out)->toContain('src="https://a.test/b.png"')
        ->toContain('alt="b"')
        ->toContain('loading="lazy"')
        ->toContain('referrerpolicy="no-referrer"')
        ->not->toContain('onerror')
        ->not->toContain('class');
});

it('removes relative images outside the forum image folder', function (string $src) {
    expect(ForumHtml::clean('<img src="'.$src.'">'))->toBe('');
})->with([
    '/konto/einstellungen',
    'bild.png',
    '//evil.test/x.png',
    '/images/forum/../../x.png',
    '/images/forum/%2e%2e/x.png',
    '/images/other/x.png',
]);

it('keeps legacy smiley images', function () {
    expect(ForumHtml::clean('<img src="/images/forum/smileys/lol.gif" alt=":lol">'))
        ->toContain('src="/images/forum/smileys/lol.gif"');
});

it('strips style and class attributes', function () {
    expect(ForumHtml::clean('<p style="color:red" class="x">a</p>'))->toBe('<p>a</p>');
});

it('removes iframes', function () {
    expect(ForumHtml::clean('<iframe src="https://a.test"></iframe><p>x</p>'))->toBe('<p>x</p>');
});

it('keeps details with summary', function () {
    $html = '<details><summary>Spoiler</summary><p>x</p></details>';

    expect(ForumHtml::clean($html))->toBe($html);
});

it('unwraps unknown elements and keeps their text', function () {
    expect(ForumHtml::clean('<p><span onclick="x">text</span></p>'))->toBe('<p>text</p>');
});

it('keeps emojis unchanged', function () {
    $html = '<p>Hallo 🖖🏽 👨‍🚀</p>';

    expect(ForumHtml::clean($html))->toBe($html);
});
