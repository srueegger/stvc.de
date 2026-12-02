<?php

use App\Enums\ArticleType;
use App\Models\Article;
use App\Models\Page;
use App\Models\Series;
use App\Models\Universe;

it('is accessible', function () {
    foreach (ArticleType::cases() as $i => $type) {
        Article::factory()->published(now()->subHours($i)->toDateTimeString())->create(['type' => $type]);
    }
    Series::factory()->for(Universe::factory()->create())->create();
    Page::factory()->published()->create(['slug' => 'community', 'body' => '<p>Willkommen in der Community.</p>']);

    assertAccessible('/');
});
