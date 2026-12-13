<?php

use App\Forum\ForumAccess;
use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Author;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumThread;
use App\Models\Page;
use App\Models\Series;
use App\Routing\ContentUrl;
use App\Support\SiteCache;
use Illuminate\Support\Carbon;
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

it('lists the forum, open forums and their listed threads with the last post time', function () {
    $category = ForumCategory::factory()->create();
    $open = Forum::factory()->for($category, 'category')->create(['access' => ForumAccess::All, 'slug' => 'allgemeines']);
    $mods = Forum::factory()->for($category, 'category')->create(['access' => ForumAccess::Moderators, 'slug' => 'moderation-intern']);
    $admins = Forum::factory()->for($category, 'category')->create(['access' => ForumAccess::Admins, 'slug' => 'admin-intern']);
    $public = ForumThread::factory()->for($open)->createQuietly(['title' => 'Oeffentliches Thema']);
    $public->forceFill(['last_posted_at' => Carbon::parse('2026-11-02 10:00:00')])->saveQuietly();
    $adminThread = ForumThread::factory()->for($admins)->createQuietly(['title' => 'Admin Thema']);
    $modThread = ForumThread::factory()->for($mods)->createQuietly(['title' => 'Moderatoren Thema']);
    $merged = ForumThread::factory()->for($open)->createQuietly(['title' => 'Zusammengefuehrtes Thema', 'merged_into_id' => $public->id]);
    $deleted = ForumThread::factory()->for($open)->createQuietly(['title' => 'Geloeschtes Thema']);
    $deleted->delete();

    $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
    $lastmod = [];
    foreach ($xml->url as $url) {
        $lastmod[(string) $url->loc] = isset($url->lastmod) ? (string) $url->lastmod : null;
    }
    $locs = array_keys($lastmod);
    $all = implode("\n", $locs);

    expect($locs)->toContain(url('/forum'), url('/forum/allgemeines'), url($public->url()))
        ->not->toContain(url('/forum/moderation-intern'))
        ->not->toContain(url('/forum/admin-intern'))
        ->not->toContain(url($adminThread->url()))
        ->not->toContain(url($modThread->url()))
        ->not->toContain(url($merged->url()))
        ->not->toContain(url($deleted->url()))
        ->and($lastmod[url($public->url())])->toBe(Carbon::parse('2026-11-02 10:00:00')->toAtomString())
        ->and($all)->not->toContain('/forum/suche')->not->toContain('/forum/abo')->not->toContain('/forum/moderation/')
        ->not->toContain('/forum/beitrag/')->not->toContain('/mitglieder/');
});

it('keeps the query count constant with more forum threads', function () {
    $seed = function (int $n) {
        $forum = Forum::factory()->for(ForumCategory::factory(), 'category')->create(['access' => ForumAccess::All]);
        ForumThread::factory()->count($n)->for($forum)->createQuietly();
    };
    $count = function () {
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        SiteCache::flush();
        $this->get('/sitemap.xml')->assertOk();

        return $queries;
    };

    $seed(2);
    $before = $count();
    $seed(6);

    expect($count())->toBe($before);
});
