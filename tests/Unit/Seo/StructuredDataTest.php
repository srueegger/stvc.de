<?php

use App\Enums\ArticleType;
use App\Models\Article;
use App\Models\Author;
use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Seo\StructuredData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('describes a news article as NewsArticle with public authors only', function () {
    $article = Article::factory()->published('2024-05-06 10:00:00')->create(['type' => ArticleType::News, 'title' => 'Neue Staffel']);
    $article->authors()->attach([
        Author::factory()->publicProfile()->create(['name' => 'Jane Doe'])->id,
        Author::factory()->anonymized()->create(['name' => 'Geheimer Name'])->id,
    ]);

    $data = StructuredData::article($article->fresh()->load('authors'));

    expect($data['@context'])->toBe('https://schema.org')
        ->and($data['@type'])->toBe('NewsArticle')
        ->and($data['headline'])->toBe('Neue Staffel')
        ->and($data['datePublished'])->toBe($article->published_at->toIso8601String())
        ->and($data['dateModified'])->toBeString()
        ->and($data['author'])->toHaveCount(1)
        ->and($data['author'][0]['@type'])->toBe('Person')
        ->and($data['author'][0]['name'])->toBe('Jane Doe')
        ->and($data['publisher'])->toMatchArray(['@type' => 'Organization', 'name' => config('stvc.site.long_name')])
        ->and($data['mainEntityOfPage'])->toBe(url('/magazin/news/2024/neue-staffel'))
        ->and(json_encode($data))->not->toContain('Geheimer Name');
});

it('omits authors without public page (draft article, no profile)', function () {
    $draft = Article::factory()->draft()->create();
    $draft->authors()->attach(Author::factory()->create(['name' => 'Ohne Profil', 'is_public_profile' => false]));

    $data = StructuredData::article($draft->load('authors'));

    expect($data)->not->toHaveKey('author')->and(json_encode($data))->not->toContain('Ohne Profil');
});

it('uses Article for other types and omits authors when none is public', function () {
    $article = Article::factory()->published('2024-05-06')->create(['type' => ArticleType::Review]);

    $data = StructuredData::article($article->load('authors'));

    expect($data['@type'])->toBe('Article')->and($data)->not->toHaveKey('author');
});

it('describes an episode as TVEpisode', function () {
    $series = Series::factory()->create(['title' => 'Raumschiff Voyager']);
    $season = Season::factory()->for($series)->create(['number' => 2]);
    $episode = Episode::factory()->for($series)->create([
        'season_id' => $season->id, 'title' => 'Tuvix', 'original_title' => 'Tuvix',
        'number_in_season' => 3, 'director' => 'Cliff Bole', 'aired_de' => null, 'aired_us' => '1996-10-09',
    ]);

    $data = StructuredData::episode($episode->fresh(['series', 'season']));

    expect($data)->toMatchArray([
        '@type' => 'TVEpisode', 'name' => 'Tuvix', 'alternateName' => 'Tuvix', 'episodeNumber' => 3,
        'datePublished' => '1996-10-09', 'director' => ['@type' => 'Person', 'name' => 'Cliff Bole'],
    ])->and($data['partOfSeason'])->toBe(['@type' => 'TVSeason', 'seasonNumber' => 2])
        ->and($data['partOfSeries'])->toMatchArray(['@type' => 'TVSeries', 'name' => 'Raumschiff Voyager']);
});

it('builds absolute breadcrumbs without item on the last entry', function () {
    $data = StructuredData::breadcrumbs([
        ['label' => 'Startseite', 'url' => '/'],
        ['label' => 'Serien', 'url' => '/serien'],
        ['label' => 'Voyager', 'url' => null],
    ]);

    expect($data['@type'])->toBe('BreadcrumbList')
        ->and($data['itemListElement'][0])->toBe(['@type' => 'ListItem', 'position' => 1, 'name' => 'Startseite', 'item' => url('/')])
        ->and($data['itemListElement'][1]['item'])->toBe(url('/serien'))
        ->and($data['itemListElement'][2])->toBe(['@type' => 'ListItem', 'position' => 3, 'name' => 'Voyager']);
});
