<?php

use App\Forum\ForumHtml;
use App\Forum\Smileys;

it('replaces a legacy smiley code without word boundary', function () {
    expect(Smileys::replaceLegacy('Text:lol'))
        ->toBe('Text<img src="/images/forum/smileys/lol.gif" alt=":lol">');
});

it('ignores case', function () {
    expect(Smileys::replaceLegacy(':LOL'))->toBe('<img src="/images/forum/smileys/lol.gif" alt=":lol">');
});

it('does not read haemischlachen as hallo', function () {
    expect(Smileys::replaceLegacy(':haemischlachen'))
        ->toBe('<img src="/images/forum/smileys/haemischlachen.gif" alt=":haemischlachen">');
});

it('replaces mod signs only with the closing colon', function () {
    expect(Smileys::replaceLegacy(':closed:'))
        ->toBe('<img src="/images/forum/modschilder/closed.jpeg" alt="Geschlossen">')
        ->and(Smileys::replaceLegacy(':closed'))->toBe(':closed');
});

it('has a graphic for every code and sign', function () {
    foreach (Smileys::CODES as $code) {
        expect(dirname(__DIR__, 3)."/public/images/forum/smileys/{$code}.gif")->toBeFile();
    }
    foreach (array_keys(Smileys::SIGNS) as $sign) {
        expect(dirname(__DIR__, 3)."/public/images/forum/modschilder/{$sign}.jpeg")->toBeFile();
    }
    expect(Smileys::CODES)->toHaveCount(17);
});

it('survives the sanitizer', function () {
    expect(ForumHtml::clean(Smileys::replaceLegacy('<p>:wallbash :verschoben:</p>')))
        ->toContain('/images/forum/smileys/wallbash.gif')
        ->toContain('/images/forum/modschilder/verschoben.jpeg');
});
