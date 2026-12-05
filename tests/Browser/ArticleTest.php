<?php

use App\Enums\ArticleType;
use App\Models\Article;
use App\Models\Author;
use App\Models\ReviewSubject;
use App\Routing\ContentUrl;

function articlePageBrowser(array $attributes = [], ArticleType $type = ArticleType::News): Article
{
    return Article::factory()->published(now()->subDay()->toDateTimeString())->create($attributes + ['type' => $type]);
}

it('has an accessible news article without image', function () {
    $article = articlePageBrowser(['kicker' => 'Kicker', 'source_name' => 'Quelle', 'source_url' => 'https://example.org']);
    $article->authors()->attach(Author::factory()->publicProfile()->create());

    assertAccessible(ContentUrl::for($article));
});

it('has an accessible review with scores', function () {
    $article = articlePageBrowser(['title' => 'Kritik'], ArticleType::Review);
    ReviewSubject::factory()->film()->create([
        'article_id' => $article->id, 'title' => 'Der Film', 'overall_score' => 7.5,
        'details' => ['country' => 'USA', 'director' => 'X', 'website' => 'https://example.org'],
        'scores' => ['action' => 4, 'humor' => 'gut', 'spannung' => 2],
    ]);

    assertAccessible(ContentUrl::for($article));
});

it('does not scroll horizontally with a very long title at 375 px', function () {
    $title = 'Föderationsraumschiffsklassifikationsverzeichnisaktualisierung & „Anführungszeichen“';
    $article = articlePageBrowser(['title' => $title, 'kicker' => $title, 'lead' => $title]);
    $review = articlePageBrowser(['title' => $title], ArticleType::Review);
    ReviewSubject::factory()->film()->create([
        'article_id' => $review->id, 'title' => $title, 'overall_score' => 9,
        'details' => ['original_title' => $title, 'cast' => str_repeat('Donaudampfschifffahrtsgesellschaft ', 2)],
        'scores' => ['action' => 5],
    ]);

    visit(ContentUrl::for($article))->on()->mobile()
        ->assertSee('Föderationsraumschiff')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    visit(ContentUrl::for($review))->on()->mobile()
        ->assertSee('Föderationsraumschiff')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
});
