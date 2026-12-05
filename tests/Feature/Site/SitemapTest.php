<?php

use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Author;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Page;
use App\Models\Series;
use App\Routing\ContentUrl;
use Illuminate\Support\Facades\DB;

function seoSitemapLocs($test): array
{
    $response = $test->get('/sitemap.xml')->assertOk();
    $xml = simplexml_load_string($response->getContent());
    expect($xml)->not->toBeFalse();

    return array_map(fn ($url) => (string) $url->loc, iterator_to_array($xml->url, false));
}

it('serves valid xml with headers', function () {
    $response = $this->get('/sitemap.xml')->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/xml; charset=UTF-8')
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=3600')
        ->and(simplexml_load_string($response->getContent()))->not->toBeFalse();
    expect(seoSitemapLocs($this))->toContain(url('/'), url('/serien'), url('/magazin'), url('/team'));
});

it('lists published content only', function () {
    $episode = Episode::factory()->published(now()->subDay()->toDateTimeString())->create();
    $draftEpisode = Episode::factory()->draft()->create();
    $article = Article::factory()->news()->published(now()->subDay()->toDateTimeString())->create();
    $draftArticle = Article::factory()->draft()->create();
    $scheduled = Article::factory()->published(now()->addDay()->toDateTimeString())->create();
    $page = Page::factory()->published()->create(['slug' => 'impressum']);
    $hiddenPage = Page::factory()->create(['slug' => 'intern', 'is_published' => false]);
    $archive = ArchivePage::factory()->published(now()->subDay()->toDateTimeString())->create();
    $draftArchive = ArchivePage::factory()->draft()->create();

    $locs = seoSitemapLocs($this);

    expect($locs)->toContain(url(ContentUrl::for($episode->fresh(['series', 'season']))))
        ->toContain(url(ContentUrl::for($article)))
        ->toContain(url('/impressum'))
        ->toContain(url(ContentUrl::for($archive->fresh('section'))))
        ->not->toContain(url(ContentUrl::for($draftEpisode->fresh(['series', 'season']))))
        ->not->toContain(url(ContentUrl::for($draftArticle)))
        ->not->toContain(url(ContentUrl::for($scheduled)))
        ->not->toContain(url('/intern'))
        ->not->toContain(url(ContentUrl::for($draftArchive->fresh('section'))));
});

it('omits invisible series and what hangs below them', function () {
    $hidden = Series::factory()->create(['is_visible' => false, 'title' => 'Versteckte Serie']);
    $episode = Episode::factory()->for($hidden)->published(now()->subDay()->toDateTimeString())->create();
    $character = Character::factory()->published(now()->subDay()->toDateTimeString())->create();
    $character->series()->attach($hidden);
    $visible = Series::factory()->create(['title' => 'Sichtbare Serie']);

    $locs = implode("\n", seoSitemapLocs($this));

    expect($locs)->toContain('/serien/sichtbare-serie/galerie')->toContain('/serien/sichtbare-serie/charaktere')
        ->not->toContain('versteckte-serie');
});

it('lists a published character below its visible series', function () {
    $series = Series::factory()->create();
    $character = Character::factory()->published(now()->subDay()->toDateTimeString())->create();
    $character->series()->attach($series);

    expect(seoSitemapLocs($this))->toContain(url(ContentUrl::characterIn($character, $series)));
});

it('lists public authors, never anonymized ones or authors without page', function () {
    $public = Author::factory()->publicProfile()->create(['name' => 'Jane Doe']);
    $anonymized = Author::factory()->anonymized()->create(['name' => 'Max Geheim']);
    $anonymized->articles()->attach(Article::factory()->news()->published(now()->subDay()->toDateTimeString())->create());
    $silent = Author::factory()->create(['name' => 'Nur Entwurf', 'is_public_profile' => false]);
    $silent->articles()->attach(Article::factory()->draft()->create());

    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
    $locs = seoSitemapLocs($this);

    expect($locs)->toContain(url(ContentUrl::for($public)))
        ->not->toContain(url(ContentUrl::for($anonymized)))
        ->not->toContain(url(ContentUrl::for($silent)))
        ->and($xml)->not->toContain('max-geheim');
});

it('never lists noindex pages', function () {
    $locs = implode("\n", seoSitemapLocs($this));

    expect($locs)->not->toContain('/suche')->not->toContain('/vorschau')->not->toContain('?page=');
});

it('escapes urls and stays valid xml', function () {
    Page::factory()->published()->create(['slug' => 'a-b']);

    expect(simplexml_load_string($this->get('/sitemap.xml')->getContent()))->not->toBeFalse();
});

it('keeps the query count constant with more content', function () {
    $seed = function (int $n) {
        Series::factory()->count($n)->create()->each(function (Series $series) {
            Episode::factory()->for($series)->published(now()->subDay()->toDateTimeString())->create();
            Character::factory()->published(now()->subDay()->toDateTimeString())->create()->series()->attach($series);
        });
        Article::factory()->count($n)->news()->published(now()->subDay()->toDateTimeString())->create();
        ArchivePage::factory()->count($n)->published(now()->subDay()->toDateTimeString())->create();
        Author::factory()->count($n)->publicProfile()->create();
        Page::factory()->count($n)->published()->create();
    };
    $count = function () {
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $this->get('/sitemap.xml')->assertOk();

        return $queries;
    };

    $seed(2);
    $before = $count();
    $seed(6);

    expect($count())->toBe($before);
});

it('serves robots.txt with an absolute sitemap line', function () {
    $response = $this->get('/robots.txt')->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/plain');
    $response->assertSee('User-agent: *', false)
        ->assertSee('Disallow: /admin', false)
        ->assertSee('Disallow: /vorschau', false)
        ->assertSee('Sitemap: '.url('/sitemap.xml'), false);
    expect(file_exists(public_path('robots.txt')))->toBeFalse();
});
