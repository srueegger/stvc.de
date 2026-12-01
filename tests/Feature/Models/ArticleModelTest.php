<?php

use App\Enums\ArticleType;
use App\Enums\ReviewSubjectType;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\Author;
use App\Models\Series;
use App\Models\Tag;
use App\Publishing\PublicationStatus;

it('scopes article slugs by type and year', function () {
    $a = Article::factory()->news()->published('2003-05-01')->create(['title' => 'Neuer Trailer']);
    $b = Article::factory()->news()->published('2003-09-01')->create(['title' => 'Neuer Trailer']);
    $c = Article::factory()->news()->published('2004-01-01')->create(['title' => 'Neuer Trailer']);
    expect([$a->slug, $b->slug, $c->slug])->toBe(['neuer-trailer', 'neuer-trailer-2', 'neuer-trailer']);
});

it('scopes article slugs by type as well', function () {
    $news = Article::factory()->news()->published('2003-05-01')->create(['title' => 'Nemesis']);
    $review = Article::factory()->review()->published('2003-05-01')->create(['title' => 'Nemesis']);
    expect([$news->slug, $review->slug])->toBe(['nemesis', 'nemesis']);
});

it('stores the slug year once and keeps it stable', function () {
    $article = Article::factory()->news()->published('2003-05-01')->create();
    expect($article->slug_year)->toBe(2003);

    $article->update(['published_at' => '2010-01-01']);
    expect($article->fresh()->slug_year)->toBe(2003);

    $draft = Article::factory()->create();
    expect($draft->slug_year)->toBe((int) now()->year);
});

it('applies defaults to articles', function () {
    $article = Article::factory()->create()->fresh();
    expect($article->views)->toBe(0)
        ->and($article->status)->toBe(PublicationStatus::Draft)
        ->and($article->published_at)->toBeNull()
        ->and($article->type)->toBe(ArticleType::News);
});

it('shows anonymized authors without name', function () {
    $author = Author::factory()->create(['name' => 'Max Muster', 'is_anonymized' => true]);
    expect($author->display_name)->toBe('Ehemaliges Redaktionsmitglied');

    $named = Author::factory()->create(['name' => 'Erika Muster']);
    expect($named->display_name)->toBe('Erika Muster')
        ->and($named->fresh()->is_public_profile)->toBeFalse()
        ->and($named->fresh()->is_anonymized)->toBeFalse();
});

it('links articles to authors', function () {
    $author = Author::factory()->create();
    $article = Article::factory()->create();
    $article->authors()->attach($author);

    expect($author->articles()->count())->toBe(1)
        ->and($article->authors->first()->is($author))->toBeTrue();
});

it('links articles to tv series and tags', function () {
    $voy = Series::factory()->create();
    $article = Article::factory()->create();
    $article->series()->attach($voy);
    $article->tags()->attach(Tag::factory()->create(['name' => 'Kate Mulgrew']));
    expect($voy->articles()->count())->toBe(1)->and($article->tags->first()->slug)->toBe('kate-mulgrew');
});

it('keeps tag slugs globally unique', function () {
    $a = Tag::factory()->create(['name' => 'Borg']);
    $b = Tag::factory()->create(['name' => 'Borg']);
    expect([$a->slug, $b->slug])->toBe(['borg', 'borg-2']);
});

it('groups articles in a focus series', function () {
    $series = ArticleSeries::factory()->create(['title' => 'Zeitreisen im Rueckblick']);
    $article = Article::factory()->create(['article_series_id' => $series->id, 'part_number' => 2]);

    expect($article->articleSeries->is($series))->toBeTrue()
        ->and($article->part_number)->toBe(2)
        ->and($series->articles()->count())->toBe(1)
        ->and($series->slug)->toBe('zeitreisen-im-rueckblick');
});

it('stores review subjects with scores', function () {
    $review = Article::factory()->review()->create();
    $review->reviewSubject()->create(['type' => ReviewSubjectType::Film, 'title' => 'Nemesis', 'scores' => ['action' => 4], 'overall_score' => 3.5]);
    expect($review->reviewSubject->scores['action'])->toBe(4);
});

it('stores review subject details and casts the type', function () {
    $review = Article::factory()->review()->create();
    $review->reviewSubject()->create(['type' => 'book', 'title' => 'Roman', 'details' => ['isbn' => '123', 'pages' => 300]]);
    $subject = $review->fresh()->reviewSubject;

    expect($subject->type)->toBe(ReviewSubjectType::Book)
        ->and($subject->details['pages'])->toBe(300)
        ->and($subject->overall_score)->toBeNull();
});

it('sets slug_year even when an explicit slug is given', function () {
    $dated = Article::factory()->create(['slug' => 'x', 'published_at' => '2003-05-01']);
    expect($dated->slug)->toBe('x')->and($dated->slug_year)->toBe(2003);

    $undated = Article::factory()->create(['slug' => 'y']);
    expect($undated->slug)->toBe('y')->and($undated->slug_year)->toBe((int) now()->year);
});
