<?php

use App\Models\Article;
use App\Models\Author;
use App\Models\Episode;
use App\Models\Page;
use App\Models\Series;
use App\Routing\ContentUrl;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

/** Alle JSON-LD-Blocks einer Antwort als Arrays. */
function seoJsonLd(string $html): array
{
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

    return array_map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $m[1]);
}

it('renders canonical and open graph for an article', function () {
    $article = Article::factory()->news()->published(now()->subDay()->toDateTimeString())->create(['title' => 'Neue Staffel']);
    $url = url(ContentUrl::for($article));

    $this->get(ContentUrl::for($article))->assertOk()
        ->assertSee('<link rel="canonical" href="'.$url.'">', false)
        ->assertSee('<meta property="og:url" content="'.$url.'">', false)
        ->assertSee('<meta property="og:title" content="Neue Staffel">', false)
        ->assertSee('<meta property="og:type" content="article">', false)
        ->assertSee('<meta property="og:locale" content="de_DE">', false)
        ->assertSee('<meta property="og:site_name" content="'.config('stvc.site.long_name').'">', false)
        ->assertSee('<meta name="twitter:card" content="summary">', false);
});

it('uses the excerpt as description', function () {
    $article = Article::factory()->news()->published(now()->subDay()->toDateTimeString())
        ->create(['lead' => '<p>Ein <b>kurzer</b> Anreisser.</p>']);

    $this->get(ContentUrl::for($article))
        ->assertSee('<meta name="description" content="Ein kurzer Anreisser.">', false)
        ->assertSee('<meta property="og:description" content="Ein kurzer Anreisser.">', false);
});

it('strips tracking queries from canonical', function () {
    $this->get('/serien?utm_source=x&fbclid=1')->assertOk()
        ->assertSee('<link rel="canonical" href="'.url('/serien').'">', false)
        ->assertDontSee('utm_source', false);
});

it('serves trailing slash variants with the canonical url', function () {
    $this->get('/serien/')->assertOk()
        ->assertSee('<link rel="canonical" href="'.url('/serien').'">', false);
});

it('gives noindex pages no canonical', function () {
    $this->get('/suche')->assertOk()->assertDontSee('rel="canonical"', false);
    $this->get('/magazin/news/2020/gibt-es-nicht')->assertNotFound()->assertDontSee('rel="canonical"', false);
});

it('embeds Article, TVEpisode and BreadcrumbList json-ld', function () {
    $article = Article::factory()->news()->published(now()->subDay()->toDateTimeString())->create();
    $article->authors()->attach(Author::factory()->publicProfile()->create(['name' => 'Jane Doe']));

    $blocks = seoJsonLd($this->get(ContentUrl::for($article))->getContent());
    $types = array_column($blocks, '@type');
    expect($types)->toContain('NewsArticle')->toContain('BreadcrumbList');
    $articleBlock = $blocks[array_search('NewsArticle', $types, true)];
    expect($articleBlock['author'][0]['name'])->toBe('Jane Doe');

    $episode = Episode::factory()->published(now()->subDay()->toDateTimeString())->create();
    $types = array_column(seoJsonLd($this->get(ContentUrl::for($episode->fresh(['series', 'season'])))->getContent()), '@type');
    expect($types)->toContain('TVEpisode')->toContain('BreadcrumbList');
});

it('cannot break out of json-ld', function () {
    $title = '</script><script>alert(1)</script>';
    $article = Article::factory()->news()->published(now()->subDay()->toDateTimeString())->create(['title' => $title]);
    $article->authors()->attach(Author::factory()->publicProfile()->create(['name' => $title]));

    $html = $this->get(ContentUrl::for($article))->assertOk()->getContent();

    expect($html)->not->toContain('<script>alert')->and(substr_count($html, '<script type="application/ld+json">'))->toBe(2);
    expect(seoJsonLd($html)[0]['headline'])->toBe($title);
});

it('omits og:image without a cover', function () {
    $series = Series::factory()->create();

    $this->get(ContentUrl::for($series))->assertOk()->assertDontSee('og:image', false);
});

it('does not self-canonicalise page parameters on unpaginated pages', function () {
    $this->get('/serien?page=7')->assertOk()
        ->assertSee('<link rel="canonical" href="'.url('/serien').'">', false);
});

it('builds absolute urls from the configured domain, not the host header', function () {
    $article = Article::factory()->news()->published(now()->subDay()->toDateTimeString())->create();
    $app = rtrim((string) config('app.url'), '/');

    foreach ([ContentUrl::for($article), '/sitemap.xml', '/robots.txt'] as $path) {
        $body = $this->call('GET', 'http://evil.example'.$path)->getContent();
        expect($body)->not->toContain('evil.example')->toContain($app);
    }
});

it('canonicalises magazine pages to themselves with a cleaned query', function () {
    $series = Series::factory()->create(['slug' => 'voyager']);
    Article::factory()->count(30)->news()->published(now()->subDay()->toDateTimeString())
        ->create()->each(fn ($a) => $a->series()->attach($series));
    $link = fn (string $href) => '<link rel="canonical" href="'.e($href).'">';

    $this->get('/magazin')->assertSee($link(url('/magazin')), false);
    $this->get('/magazin?page=2')->assertOk()->assertSee($link(url('/magazin?page=2')), false);
    $this->get('/magazin?serie=voyager&page=2&utm_source=x&evil=1')
        ->assertSee($link(url('/magazin?serie=voyager&page=2')), false)
        ->assertDontSee('utm_source', false)->assertDontSee('evil=1', false);
    $this->get('/magazin?page=99')->assertOk()->assertSee('noindex', false)->assertDontSee('rel="canonical"', false);
});

/** Namen und Ziele der BreadcrumbList einer Antwort. */
function seoBreadcrumbItems(string $html): array
{
    $list = collect(seoJsonLd($html))->firstWhere('@type', 'BreadcrumbList');

    return array_map(fn (array $item) => [$item['name'], $item['item'] ?? null], $list['itemListElement'] ?? []);
}

it('uses the same breadcrumb wording on pages and author pages', function () {
    Page::factory()->published()->create(['slug' => 'kontakt', 'title' => 'Kontakt']);
    $author = Author::factory()->publicProfile()->create(['name' => 'Testautorin']);
    Article::factory()->published(now()->subDay()->toDateTimeString())->create()->authors()->attach($author);

    $page = $this->get('/kontakt')->assertOk()
        ->assertSeeInOrder(['aria-label="Brotkrumen"', '<a href="/">Startseite</a>', 'Kontakt'], false);
    expect(seoBreadcrumbItems($page->getContent()))->toBe([['Startseite', url('/')], ['Kontakt', null]]);

    $profile = $this->get(ContentUrl::for($author))->assertOk()
        ->assertSeeInOrder(['aria-label="Brotkrumen"', '<a href="/">Startseite</a>', '<a href="/team">Team</a>', 'Testautorin'], false);
    expect(seoBreadcrumbItems($profile->getContent()))->toBe([['Startseite', url('/')], ['Team', url('/team')], ['Testautorin', null]]);
});
