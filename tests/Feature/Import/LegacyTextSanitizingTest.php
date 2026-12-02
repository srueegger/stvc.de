<?php

use App\Import\Legacy\LegacyText;
use App\Models\Article;
use App\Models\Character;

it('leaves no javascript: link or image source after saving legacy codes through the SanitizedHtml cast', function () {
    $html = LegacyText::html(rawurlencode(
        'Klick {l ziel="javascript:alert(1)"}hier{.l} und {l ziel=&quot;JaVaScRiPt:alert(2)&quot;}da{.l}.'
        .'{z}Bild: {b quelle="javascript:alert(3)"} {b quelle=&quot; javascript:alert(4)&quot;}'
    ));

    expect($html)->toContain('javascript:'); // the codes themselves are converted unchanged

    $article = Article::factory()->create(['body' => $html]);
    $character = Character::factory()->create(['biography_character' => $html]);

    foreach ([$article->fresh()->body, $character->fresh()->biography_character] as $stored) {
        expect(strtolower($stored))->not->toContain('javascript:')
            ->and($stored)->toContain('hier')
            ->and($stored)->toContain('da');
    }
});
