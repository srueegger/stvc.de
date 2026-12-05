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
