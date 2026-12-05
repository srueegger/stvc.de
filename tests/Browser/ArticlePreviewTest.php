<?php

use App\Models\Article;
use Illuminate\Support\Facades\URL;

it('has an accessible signed preview', function () {
    $article = Article::factory()->draft()->create(['title' => 'Entwurf', 'body' => '<p>Text</p>']);
    $url = URL::temporarySignedRoute('preview.article', now()->addHour(), ['article' => $article]);

    assertAccessible($url);
});
