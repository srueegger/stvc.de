<?php

use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use App\Publishing\PublicationStatus;
use App\Publishing\PublicationWorkflow;
use Illuminate\Support\Facades\DB;

it('only indexes published content', function () {
    expect(Article::factory()->draft()->make()->shouldBeSearchable())->toBeFalse()
        ->and(Article::factory()->inReview()->make()->shouldBeSearchable())->toBeFalse()
        ->and(Article::factory()->published()->make()->shouldBeSearchable())->toBeTrue();
});

it('builds a searchable array without html tags', function () {
    $series = Series::factory()->create();
    $article = Article::factory()->published()->create([
        'title' => 'Neuer Trailer',
        'lead' => '<p>Kurz <strong>und</strong> knapp</p>',
        'body' => '<p>Langer <em>Text</em></p>',
    ]);
    $article->series()->attach($series);

    $data = $article->fresh()->toSearchableArray();

    expect($data)->toHaveKeys(['id', 'type', 'title', 'text', 'series_slugs', 'published_at'])
        ->and($data['type'])->toBe('article')
        ->and($data['title'])->toBe('Neuer Trailer')
        ->and($data['series_slugs'])->toBe([$series->slug])
        ->and($data['published_at'])->toBeInt()
        ->and($data['text'])->toContain('Kurz und knapp')
        ->and($data['text'])->not->toMatch('/<[^>]+>/');
});

it('describes every model with its type and series', function () {
    $series = Series::factory()->create();
    $episode = Episode::factory()->published()->create(['series_id' => $series->id]);
    $character = Character::factory()->published()->create();
    $character->series()->attach($series);
    $page = ArchivePage::factory()->published()->create();

    expect($episode->toSearchableArray())->toMatchArray(['type' => 'episode', 'series_slugs' => [$series->slug]])
        ->and($character->toSearchableArray())->toMatchArray(['type' => 'character', 'series_slugs' => [$series->slug]])
        ->and($page->toSearchableArray())->toMatchArray(['type' => 'archive', 'series_slugs' => []]);
});

it('keeps drafts out and published items in the index', function () {
    Article::factory()->draft()->create(['title' => 'Geheimer Entwurf']);
    $live = Article::factory()->published()->create(['title' => 'Oeffentlicher Beitrag']);

    expect(Article::search('Geheimer')->get())->toHaveCount(0)
        ->and(Article::search('Oeffentlicher')->get()->pluck('id')->all())->toBe([$live->id]);
});

it('updates the index through the publication workflow', function () {
    $editor = User::factory()->withRole('chefredaktion')->create();
    $article = Article::factory()->inReview()->create(['title' => 'Workflowartikel']);

    expect(Article::search('Workflowartikel')->get())->toHaveCount(0);

    app(PublicationWorkflow::class)->publish($article, $editor);
    expect(Article::search('Workflowartikel')->get())->toHaveCount(1);

    app(PublicationWorkflow::class)->archive($article, $editor);
    expect(Article::search('Workflowartikel')->get())->toHaveCount(0);
});

it('indexes scheduled items once the release command ran', function () {
    Article::factory()->create([
        'title' => 'Geplanter Beitrag',
        'status' => PublicationStatus::Scheduled,
        'published_at' => now()->subMinute(),
    ]);
    expect(Article::search('Geplanter')->get())->toHaveCount(0);

    $this->artisan('stvc:publish-scheduled')->assertSuccessful();

    expect(Article::search('Geplanter')->get())->toHaveCount(1);
});

it('removes rejected items from the index and keeps unscheduled ones out', function () {
    $editor = User::factory()->withRole('chefredaktion')->create();
    $workflow = app(PublicationWorkflow::class);

    $review = Article::factory()->inReview()->create(['title' => 'Zurueckgewiesen']);
    $workflow->reject($review, $editor);
    expect(Article::search('Zurueckgewiesen')->get())->toHaveCount(0);

    $scheduled = Article::factory()->create([
        'title' => 'Entplant',
        'status' => PublicationStatus::Scheduled,
        'published_at' => now()->addDay(),
    ]);
    $workflow->unschedule($scheduled, $editor);
    expect(Article::search('Entplant')->get())->toHaveCount(0);
});

it('strips entity-encoded markup from the text', function () {
    $article = Article::factory()->published()->create([
        'lead' => '&lt;b&gt;Fett&lt;/b&gt; &amp; mutig',
        'body' => '<p>x</p>',
    ]);

    $text = $article->toSearchableArray()['text'];

    expect($text)->toContain('Fett & mutig')->not->toMatch('/<[^>]+>/');
});

it('syncs the index only after the transaction commits', function () {
    expect(config('scout.after_commit'))->toBeTrue();

    $article = Article::factory()->draft()->create(['title' => 'Rollbackartikel']);

    try {
        DB::transaction(function () use ($article) {
            $article->forceFill(['status' => PublicationStatus::Published, 'published_at' => now()])->save();
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect(Article::search('Rollbackartikel')->get())->toHaveCount(0);
});

it('separates paragraphs in the text', function () {
    $article = Article::factory()->published()->create(['lead' => '<p>Erster.</p><p>Zweiter</p>', 'body' => '<p>x</p>']);

    expect($article->toSearchableArray()['text'])->toContain('Erster. Zweiter');
});

it('eager-loads series when importing', function () {
    $countImportQueries = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Article::makeAllSearchable();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $seed = fn (int $n) => Article::factory()->published()->count($n)->create()
        ->each(fn ($a) => $a->series()->attach(Series::factory()->create()));

    $seed(3);
    $few = $countImportQueries();
    $seed(7);
    $many = $countImportQueries();

    expect($many)->toBe($few);
});

it('keeps comparison signs in the indexed text', function () {
    $article = Article::factory()->published()->create(['lead' => '<p>a &lt; b und c &gt; d</p>', 'body' => 'x < y und z > w']);

    expect($article->toSearchableArray()['text'])->toContain('a < b und c > d')->toContain('x < y und z > w');
});
