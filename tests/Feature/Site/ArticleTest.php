<?php

use App\Enums\ArticleType;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\Author;
use App\Models\Comment;
use App\Models\ReviewSubject;
use App\Models\Series;
use App\Models\Tag;
use App\Publishing\PublicationStatus;
use App\Routing\ContentUrl;
use App\View\ArticlePage;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

function articlePagePublished(array $attributes = [], ?ArticleType $type = null): Article
{
    return Article::factory()->published(now()->subDay()->toDateTimeString())->create($attributes + ['type' => $type ?? ArticleType::News]);
}

it('shows a news article', function () {
    $article = articlePagePublished([
        'kicker' => 'Neu im Stream', 'title' => 'Neue Staffel', 'lead' => "Erste Zeile\nZweite Zeile",
        'body' => '<p>Haupttext</p><script>x</script>', 'source_name' => 'Quelle AG', 'source_url' => 'https://example.org/q',
    ]);
    $article->authors()->attach(Author::factory()->publicProfile()->create(['name' => 'Jane Doe']));
    $tag = Tag::factory()->create(['name' => 'Rückblick', 'slug' => 'rueckblick']);
    $article->tags()->attach($tag);

    $this->get(ContentUrl::for($article))->assertOk()
        ->assertSee('<h1', false)->assertSee('Neue Staffel')->assertSee('Neu im Stream')
        ->assertSee("Erste Zeile<br />\nZweite Zeile", false)
        ->assertSee('Haupttext')->assertDontSee('<script>x</script>', false)
        ->assertSee('Jane Doe')->assertSee('Quelle AG')
        ->assertSee('href="https://example.org/q"', false)
        ->assertSee('href="'.e(ContentUrl::magazine(tag: $tag)).'"', false)
        ->assertSee('Aktuelle News')
        ->assertDontSee('Zur Serie');
    expect($article->fresh()->views)->toBe(0);
});

it('404s wrong type segment or year', function () {
    $article = articlePagePublished();
    $year = $article->slug_year;

    $this->get("/magazin/kolumnen/{$year}/{$article->slug}")->assertNotFound();
    $this->get('/magazin/news/'.($year - 1).'/'.$article->slug)->assertNotFound();
    $this->get("/magazin/news/{$year}/gibt-es-nicht")->assertNotFound();
    $this->get("/magazin/news/{$year}/{$article->slug}")->assertOk();
});

it('404s drafts, scheduled and archived articles', function () {
    $draft = Article::factory()->draft()->create();
    $scheduled = Article::factory()->published(now()->addDay()->toDateTimeString())->create();
    $archived = Article::factory()->published(now()->subDay()->toDateTimeString())->create();
    $archived->forceFill(['status' => PublicationStatus::Archived])->save();

    foreach ([$draft, $scheduled, $archived] as $article) {
        $this->get('/magazin/news/'.($article->slug_year).'/'.$article->slug)->assertNotFound();
    }
});

it('shows a review with scale', function () {
    $article = articlePagePublished(['title' => 'Kritik'], ArticleType::Review);
    ReviewSubject::factory()->film()->create([
        'article_id' => $article->id, 'title' => 'Der Film',
        'details' => ['country' => 'USA', 'runtime' => 100, 'website' => 'javascript:alert(1)'],
        'scores' => ['action' => 4, 'humor' => 'gut'], 'overall_score' => 8.0,
    ]);

    $this->get(ContentUrl::for($article))->assertOk()
        ->assertSee('Der Film')->assertSee('Film')
        ->assertSee('4 von 5')->assertSee('gut')->assertSee('100 Min.')
        ->assertSee('aria-label="8 von 10"', false)
        ->assertDontSee('href="javascript', false);
});

it('shows a review without subject details', function () {
    $article = articlePagePublished([], ArticleType::Review);
    ReviewSubject::factory()->game()->create(['article_id' => $article->id, 'title' => 'Spiel', 'overall_score' => null]);

    $this->get(ContentUrl::for($article))->assertOk()->assertSee('Spiel');
});

it('links only public authors', function () {
    $article = articlePagePublished();
    $anon = Author::factory()->anonymized()->create(['name' => 'Max Geheim']);
    $public = Author::factory()->publicProfile()->create(['name' => 'Anna Öffentlich']);
    $hidden = Author::factory()->create(['name' => 'Karl Verborgen']);
    $article->authors()->attach([$anon->id, $public->id, $hidden->id]);

    $response = $this->get(ContentUrl::for($article))->assertOk()
        ->assertSee('Ehemaliges Redaktionsmitglied')->assertDontSee('Max Geheim')
        ->assertSee('href="'.ContentUrl::for($public).'"', false)
        ->assertSee('Karl Verborgen')
        ->assertDontSee('href="'.ContentUrl::for($anon).'"', false);

    // Karl hat kein öffentliches Profil und keinen veröffentlichten Artikel ausser diesem: der Artikel
    // zählt, also ist er öffentlich (ContentResolver::isPublic) – wichtig ist: anonymisierte nie.
    expect($response->getContent())->not->toContain('Max Geheim');
});

it('renders the source link only for http urls', function () {
    $article = articlePagePublished(['source_name' => 'Quelle', 'source_url' => 'javascript:alert(1)']);

    $this->get(ContentUrl::for($article))->assertOk()
        ->assertSee('Quelle')->assertDontSee('href="javascript', false);

    $http = articlePagePublished(['source_name' => 'Quelle', 'source_url' => 'http://example.org/a']);
    $this->get(ContentUrl::for($http))->assertSee('rel="noopener nofollow"', false);
});

it('escapes plain text', function () {
    $article = articlePagePublished(['kicker' => xss(), 'title' => xss(), 'lead' => xss(), 'source_name' => xss(), 'source_url' => 'https://example.org']);

    assertEscaped($this->get(ContentUrl::for($article)));

    $review = articlePagePublished([], ArticleType::Review);
    ReviewSubject::factory()->game()->create([
        'article_id' => $review->id, 'title' => xss(), 'details' => ['developer' => xss()], 'scores' => ['grafik' => xss()],
    ]);

    assertEscaped($this->get(ContentUrl::for($review)));
});

it('escapes an ampersand exactly once', function () {
    $article = articlePagePublished(['title' => 'Tom & Jerry „Zitat“']);

    $html = $this->get(ContentUrl::for($article))->assertOk()->getContent();

    expect($html)->toContain('Tom &amp; Jerry')->not->toContain('&amp;amp;');
});

it('never shows comments', function () {
    $article = articlePagePublished();
    Comment::factory()->create(['commentable_type' => $article->getMorphClass(), 'commentable_id' => $article->id, 'body' => 'Geheimer Kommentar']);

    $this->get(ContentUrl::for($article))->assertOk()->assertDontSee('Geheimer Kommentar');
});

it('lists published parts of an article series', function () {
    $series = ArticleSeries::factory()->create(['title' => 'Grosse Reihe']);
    $one = articlePagePublished(['title' => 'Teil Eins', 'article_series_id' => $series->id, 'part_number' => 1]);
    articlePagePublished(['title' => 'Teil Zwei', 'article_series_id' => $series->id, 'part_number' => 2]);
    Article::factory()->draft()->create(['title' => 'Teil Entwurf', 'article_series_id' => $series->id, 'part_number' => 3]);

    $this->get(ContentUrl::for($one))->assertOk()
        ->assertSee('Grosse Reihe')
        ->assertSeeInOrder(['Teil Eins', 'Teil Zwei'])
        ->assertDontSee('Teil Entwurf')
        ->assertSee('aria-current="page"', false);
});

it('lists the five latest published news in the sidebar', function () {
    foreach (range(1, 6) as $i) {
        articlePagePublished(['title' => "Nachricht {$i}"])->forceFill(['published_at' => now()->subHours(10 - $i)])->save();
    }
    Article::factory()->draft()->create(['title' => 'Entwurfsnews']);
    $current = articlePagePublished(['title' => 'Aktueller Artikel']);

    $this->get(ContentUrl::for($current))->assertOk()
        ->assertSee('Nachricht 6')->assertSee('Nachricht 2')->assertDontSee('Nachricht 1')
        ->assertDontSee('Entwurfsnews');
});

it('renders without cover and shows the placeholder', function () {
    $article = articlePagePublished();

    $this->get(ContentUrl::for($article))->assertOk()->assertSee('media-placeholder', false);
});

it('renders an unpublished article in preview mode without date or canonical', function () {
    $article = Article::factory()->draft()->create(['title' => 'Entwurf']);
    $article->forceFill(['slug_year' => null, 'slug' => null]);

    $html = view('site.magazine.article', ArticlePage::data($article, preview: true))->render();

    expect($html)->toContain('Entwurf')->toContain('noindex')->not->toContain('rel="canonical"');
});

it('does not run extra queries for authors, tags, series and parts', function () {
    $series = ArticleSeries::factory()->create();
    $article = articlePagePublished(['article_series_id' => $series->id, 'part_number' => 1]);

    assertQueryCountStable(ContentUrl::for($article), function () use ($article, $series) {
        foreach (range(1, 3) as $i) {
            $article->authors()->attach(Author::factory()->create());
            $article->tags()->attach(Tag::factory()->create());
            $article->series()->attach(Series::factory()->create());
            articlePagePublished(['article_series_id' => $series->id, 'part_number' => $i + 1]);
            articlePagePublished();
        }
    });
});
