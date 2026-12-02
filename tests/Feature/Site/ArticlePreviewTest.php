<?php

use App\Enums\ArticleType;
use App\Models\Article;
use App\Models\ReviewSubject;
use Illuminate\Support\Facades\URL;

function previewUrlFor(Article $article): string
{
    return URL::temporarySignedRoute('preview.article', now()->addHour(), ['article' => $article]);
}

it('renders a draft in the site layout', function () {
    $article = Article::factory()->draft()->create(['title' => 'Geheimer Entwurf']);

    $this->get(previewUrlFor($article))
        ->assertOk()
        ->assertSee('Geheimer Entwurf')
        ->assertSee('data-test="skip-link"', false)
        ->assertSee('<nav', false)
        ->assertSee('role="status"', false)
        ->assertSee('Vorschau – Status: Entwurf');
});

it('is noindex and no-referrer', function () {
    $article = Article::factory()->draft()->create();

    $response = $this->get(previewUrlFor($article))->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertSee('<meta name="referrer" content="no-referrer">', false)
        ->assertDontSee('rel="canonical"', false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

it('escapes plain text in preview', function () {
    $article = Article::factory()->draft()->create(['kicker' => xss(), 'title' => xss(), 'lead' => xss()]);

    assertEscaped($this->get(previewUrlFor($article)));
});

it('shows a review box in preview', function () {
    $article = Article::factory()->draft()->create(['type' => ArticleType::Review]);
    ReviewSubject::factory()->film()->create(['article_id' => $article->id, 'title' => 'Der Film', 'overall_score' => 7.5]);

    $this->get(previewUrlFor($article))->assertOk()->assertSee('data-test="review-box"', false)->assertSee('Der Film');
});
