<?php

use App\Enums\ArticleType;
use App\Models\Article;
use App\Models\Series;
use App\Models\Tag;
use App\Models\Universe;

function magazineFixtures(): void
{
    $series = Series::factory()->for(Universe::factory()->create())->create(['slug' => 'voyager', 'title' => 'Voyager', 'is_visible' => true]);
    $tag = Tag::factory()->create(['name' => 'Rueckblick', 'slug' => 'rueckblick']);

    foreach (ArticleType::cases() as $i => $type) {
        $article = Article::factory()->published(now()->subHours($i)->toDateTimeString())->create(['type' => $type, 'title' => 'Titel '.$type->label()]);
        $article->series()->attach($series);
        $article->tags()->attach($tag);
    }
}

it('is accessible', function () {
    magazineFixtures();

    assertAccessible('/magazin');
    assertAccessible('/magazin/rezensionen');
});

it('is accessible with an empty result', function () {
    magazineFixtures();

    assertAccessible('/magazin?typ=news&page=99');
});

it('filters without a reload and reflects the filter in the url', function () {
    magazineFixtures();

    visit('/magazin')
        ->assertSee('Titel Rezension')
        ->assertSee('Titel News')
        ->select('typ', 'rezensionen')
        ->waitForText('Titel Rezension')
        ->assertDontSee('Titel News')
        ->assertQueryStringHas('typ', 'rezensionen')
        ->assertNoJavaScriptErrors();
});
