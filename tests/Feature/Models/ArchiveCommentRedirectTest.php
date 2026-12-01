<?php

use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\Author;
use App\Models\Character;
use App\Models\Comment;
use App\Models\Episode;
use App\Models\LegacyId;
use App\Models\Redirect;
use App\Models\Season;
use App\Models\Series;
use App\Publishing\PublicationStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('scopes archive page slugs per section', function () {
    $a = ArchiveSection::factory()->create(['title' => 'Technikcenter']);
    $b = ArchiveSection::factory()->create(['title' => 'Kochrezepte']);

    $p1 = ArchivePage::factory()->for($a, 'section')->create(['title' => 'Phaser']);
    $p2 = ArchivePage::factory()->for($a, 'section')->create(['title' => 'Phaser']);
    $p3 = ArchivePage::factory()->for($b, 'section')->create(['title' => 'Phaser']);

    expect($a->slug)->toBe('technikcenter')
        ->and([$p1->slug, $p2->slug, $p3->slug])->toBe(['phaser', 'phaser-2', 'phaser']);
    expect($a->pages)->toHaveCount(2);
});

it('keeps publishing fields of archive pages out of mass assignment', function () {
    $page = ArchivePage::factory()->create();
    $page->fill(['status' => 'published', 'published_at' => now()]);
    expect($page->status)->toBe(PublicationStatus::Draft);
});

it('publishes due scheduled archive pages via command', function () {
    $page = ArchivePage::factory()->create(['status' => PublicationStatus::Scheduled, 'published_at' => now()->subMinute()]);
    $this->artisan('stvc:publish-scheduled')->assertSuccessful();
    expect($page->fresh()->status)->toBe(PublicationStatus::Published);
});

it('hides imported and hidden comments from the visible scope', function () {
    $article = Article::factory()->create();
    $ok = Comment::factory()->for($article, 'commentable')->create();
    Comment::factory()->for($article, 'commentable')->imported()->create();
    Comment::factory()->for($article, 'commentable')->create(['is_hidden' => true]);

    expect(Comment::visible()->pluck('id')->all())->toBe([$ok->id]);
    expect($article->comments)->toHaveCount(3);
});

it('soft deletes comments', function () {
    $c = Comment::factory()->create();
    $c->delete();
    expect(Comment::count())->toBe(0)->and(Comment::withTrashed()->count())->toBe(1);
});

it('stores no email or ip on comments', function () {
    expect(Schema::hasColumn('comments', 'email'))->toBeFalse()
        ->and(Schema::hasColumn('comments', 'ip'))->toBeFalse();
});

it('normalizes redirect paths', function () {
    expect(Redirect::normalizePath('/rubriken.stvc?rubriknummer=9&X=1'))->toBe('/rubriken.stvc?rubriknummer=9&x=1')
        ->and(Redirect::normalizePath('/Artikel/News/news_1037203414.php'))->toBe('/artikel/news/news_1037203414.php')
        ->and(Redirect::normalizePath('/a.php?b=2&a=1'))->toBe('/a.php?a=1&b=2')
        ->and(Redirect::normalizePath('https://www.stvc.de/Foo?B=1'))->toBe('/foo?b=1');
});

it('normalizes from_path on save and enforces uniqueness', function () {
    $r = Redirect::factory()->create(['from_path' => '/Alt/Seite.php?B=1&A=2']);
    expect($r->from_path)->toBe('/alt/seite.php?a=2&b=1')
        ->and($r->hits)->toBe(0)
        ->and($r->status_code)->toBe(301);

    expect(fn () => Redirect::factory()->create(['from_path' => '/ALT/seite.php?a=2&b=1']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('finds models by legacy id', function () {
    $article = Article::factory()->create();
    $article->assignLegacyId('stvcwebsite.struktur_17', 4711);

    expect(Article::findByLegacy('stvcwebsite.struktur_17', 4711)?->is($article))->toBeTrue()
        ->and(Article::findByLegacy('stvcwebsite.struktur_17', 1))->toBeNull()
        ->and(ArchivePage::findByLegacy('stvcwebsite.struktur_17', 4711))->toBeNull();
});

it('rejects a duplicate legacy id mapping', function () {
    Article::factory()->create()->assignLegacyId('stvcwebsite.struktur_17', 4711);
    $other = Article::factory()->create();

    expect(fn () => $other->assignLegacyId('stvcwebsite.struktur_17', '4711'))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('normalizes trailing slashes, encoding, empty queries and protocol-relative urls', function () {
    expect(Redirect::normalizePath('/Foo/'))->toBe('/foo')
        ->and(Redirect::normalizePath('/'))->toBe('/')
        ->and(Redirect::normalizePath('/foo?'))->toBe('/foo')
        ->and(Redirect::normalizePath('/a?x=2&x=1&a=0'))->toBe('/a?a=0&x=1&x=2')
        ->and(Redirect::normalizePath('/K%C3%9Cche?n=%C3%9C'))->toBe(Redirect::normalizePath('/Küche?n=Ü'))
        ->and(Redirect::normalizePath('/Küche'))->toBe('/küche')
        ->and(Redirect::normalizePath('//www.stvc.de/Foo/?B=1'))->toBe('/foo?b=1');
});

it('removes legacy mappings on hard delete so a re-import works', function () {
    $article = Article::factory()->create();
    $article->assignLegacyId('src', 1);
    $article->delete();

    expect(LegacyId::count())->toBe(0)
        ->and(Article::findByLegacy('src', 1))->toBeNull();

    Article::factory()->create()->assignLegacyId('src', 1);
    expect(LegacyId::count())->toBe(1);
});

it('keeps the mapping of a soft-deleted comment and finds the trashed record', function () {
    $comment = Comment::factory()->create();
    $comment->assignLegacyId('src', 7);
    $comment->delete();

    $found = Comment::findByLegacy('src', 7);
    expect($found?->is($comment))->toBeTrue()
        ->and($found->trashed())->toBeTrue();
});

it('removes the mapping when a comment is force deleted', function () {
    $comment = Comment::factory()->create();
    $comment->assignLegacyId('src', 7);
    $comment->forceDelete();

    expect(LegacyId::count())->toBe(0)
        ->and(Comment::findByLegacy('src', 7))->toBeNull();
});

it('assigns and finds legacy ids on all mappable models', function () {
    foreach ([
        Series::class, Season::class, Episode::class, Character::class, Author::class,
        Article::class, ArticleSeries::class, ArchivePage::class, Comment::class,
    ] as $class) {
        $model = $class::factory()->create();
        $model->assignLegacyId('all.'.$class, 99);

        expect($class::findByLegacy('all.'.$class, 99)?->is($model))->toBeTrue();
    }
});
