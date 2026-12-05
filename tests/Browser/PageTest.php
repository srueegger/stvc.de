<?php

use App\Models\Page;

it('is accessible', function () {
    Page::factory()->published()->inFooter()->create(['slug' => 'kontakt', 'title' => 'Kontakt', 'body' => '<p>Schreib uns.</p>']);

    assertAccessible('/kontakt');
});
