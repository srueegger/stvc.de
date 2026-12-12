<?php

use App\View\Excerpt;

it('builds a plain-text excerpt', function () {
    expect(Excerpt::from('<p>Erster &amp; <b>zweiter</b></p><p>Absatz</p>'))->toBe('Erster & zweiter Absatz')
        ->and(Excerpt::from(str_repeat('Wort ', 100), 20))->toBe('Wort Wort Wort Wort…')
        ->and(Excerpt::from('Kurz', 20))->toBe('Kurz')
        ->and(Excerpt::from('&lt;b&gt;fett&lt;/b&gt;'))->toBe('fett')
        ->and(Excerpt::from('  '))->toBeNull()
        ->and(Excerpt::from('<p> </p>'))->toBeNull()
        ->and(Excerpt::from(null))->toBeNull();
});

it('keeps comparison signs that are no markup', function () {
    expect(Excerpt::from('a < b und c > d'))->toBe('a < b und c > d')
        ->and(Excerpt::from('<p>a &lt; b und c &gt; d</p>'))->toBe('a < b und c > d')
        ->and(Excerpt::from('3<4 und 5>2'))->toBe('3<4 und 5>2')
        ->and(Excerpt::from('<p>Warp &lt;&gt; Impuls</p><!-- Kommentar -->'))->toBe('Warp <> Impuls');
});

it('never exceeds the limit, not even for a single long word', function () {
    $word = str_repeat('x', 50);

    expect(Excerpt::from($word, 20))->toBe(str_repeat('x', 19).'…')
        ->and(mb_strlen(Excerpt::from($word, 20)))->toBe(20)
        ->and(mb_strlen(Excerpt::from('Wort Wort Wort Wort Wort', 19)))->toBeLessThanOrEqual(19)
        ->and(mb_strlen(Excerpt::from(str_repeat('Wort ', 100), 20)))->toBeLessThanOrEqual(20);
});
