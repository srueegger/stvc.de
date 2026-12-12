<?php

use App\Enums\ArticleType;
use App\Import\ImporterRegistry;
use App\Import\Importers\Importer;
use App\Import\ImportReport;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Author;
use App\Models\Page;
use App\Models\Series;
use App\Models\Tag;
use App\Models\Universe;
use App\Models\User;
use App\Publishing\PublicationStatus;
use App\Publishing\PublicationWorkflow;
use App\Routing\ContentUrl;
use App\Support\SiteCache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Anzahl der DB-Abfragen eines GET. */
function siteCacheQueryCount(string $path): int
{
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });
    test()->get($path)->assertOk();

    return $queries;
}

/**
 * Laedt eine Konfigurationsdatei mit gezielt gesetzten Umgebungsvariablen neu, unabhaengig
 * von der .env. Wert null entfernt die Variable (aus $_ENV, $_SERVER und putenv).
 *
 * @param  array<string, string|null>  $env
 */
function siteCacheConfigWithEnv(string $file, array $env): array
{
    $previous = [];
    foreach ($env as $name => $value) {
        $previous[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
        if ($value === null) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        } else {
            $_ENV[$name] = $_SERVER[$name] = $value;
            putenv("{$name}={$value}");
        }
    }

    try {
        return require config_path($file);
    } finally {
        foreach ($previous as $name => [$env_, $server, $put]) {
            if ($env_ === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $env_;
            }
            if ($server === null) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $server;
            }
            putenv($put === false ? $name : "{$name}={$put}");
        }
    }
}

// Wie in Produktion (Redis): Werte werden serialisiert, unserialize nur mit den
// serializable_classes aus config/cache.php (false = keine Klassen).
beforeEach(function () {
    config(['cache.stores.array.serialize' => true]);
    Cache::forgetDriver('array');
});

it('renders cached pages from a serializing store with production serializable classes', function () {
    expect(config('cache.serializable_classes'))->toBeFalse();

    $universe = Universe::factory()->create(['name' => 'Cache-Universum']);
    $series = Series::factory()->for($universe)->create(['title' => 'Cache-Serie']);
    $series->addMedia(UploadedFile::fake()->image('s.jpg', 400, 300))->toMediaCollection('cover');
    $tag = Tag::factory()->create(['name' => 'Cache-Tag']);
    $lead = Article::factory()->published(now()->subHour()->toDateTimeString())->create(['title' => 'Cache-Aufmacher']);
    $lead->addMedia(UploadedFile::fake()->image('a.jpg', 1200, 600))->toMediaCollection('cover');
    $lead->series()->attach($series);
    $lead->tags()->attach($tag);
    Article::factory()->published()->review()->create(['title' => 'Cache-Rezension']);
    Article::factory()->published()->create(['type' => ArticleType::Focus, 'title' => 'Cache-Fokus']);
    Article::factory()->published()->news()->create(['title' => 'Cache-News']);
    $section = ArchiveSection::factory()->create(['title' => 'Cache-Archiv']);
    ArchivePage::factory()->for($section, 'section')->published()->create();
    Page::factory()->published()->inFooter()->create(['title' => 'Cache-Fusszeile']);
    Page::factory()->published()->create(['slug' => 'community', 'body' => '<p>Cache-Community</p>']);
    SiteCache::flush();

    foreach ([1, 2] as $round) {
        $this->get('/')->assertOk()
            ->assertSee('Cache-Aufmacher')->assertSee('Cache-Rezension')->assertSee('Cache-Fokus')
            ->assertSee('Cache-News')->assertSee('Cache-Serie')->assertSee('Cache-Archiv')
            ->assertSee('Cache-Community')->assertSee('Cache-Fusszeile');
        $this->get('/serien')->assertOk()->assertSee('Cache-Serie')->assertSee('Cache-Universum');
        $this->get('/magazin')->assertOk()->assertSee('Cache-Serie')->assertSee('Cache-Tag');
        $this->get('/sitemap.xml')->assertOk()->assertSee(url(ContentUrl::for($series)));
    }
});

it('keeps the relations of cached models without extra queries', function () {
    $universe = Universe::factory()->create();
    Series::factory()->for($universe)->count(3)->create()
        ->each(fn (Series $s) => $s->addMedia(UploadedFile::fake()->image('c.jpg', 40, 40))->toMediaCollection('cover'));
    Article::factory()->published()->count(4)->create()
        ->each(fn (Article $a) => $a->addMedia(UploadedFile::fake()->image('c.jpg', 40, 40))->toMediaCollection('cover'));

    $this->get('/')->assertOk();
    $this->get('/serien')->assertOk();

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });
    $this->get('/')->assertOk();
    $this->get('/serien')->assertOk();

    expect($queries)->toBe(0);
});

it('serves navigation from cache on the second request', function () {
    $universe = Universe::factory()->create();
    Series::factory()->for($universe)->create();
    Page::factory()->published()->inFooter()->create(['title' => 'Impressum-Seite']);
    Article::factory()->published()->count(3)->create();

    $first = siteCacheQueryCount('/');
    $second = siteCacheQueryCount('/');

    expect($second)->toBeLessThan($first);
    $this->get('/')->assertSee('Impressum-Seite');
});

it('caches only under the current content version', function () {
    $calls = 0;
    $compute = function () use (&$calls) {
        return ++$calls;
    };

    expect(SiteCache::remember('probe', $compute))->toBe(1)
        ->and(SiteCache::remember('probe', $compute))->toBe(1);

    SiteCache::flush();

    expect(SiteCache::remember('probe', $compute))->toBe(2);
});

it('shows a newly published article immediately', function () {
    $article = Article::factory()->inReview()->create(['title' => 'Frisch-Veroeffentlicht']);
    $this->get('/')->assertOk()->assertDontSee('Frisch-Veroeffentlicht');
    $this->get('/sitemap.xml')->assertOk()->assertDontSee($article->slug);

    app(PublicationWorkflow::class)->publish($article, User::factory()->withRole('chefredaktion')->create());

    $this->get('/')->assertOk()->assertSee('Frisch-Veroeffentlicht');
    $this->get('/sitemap.xml')->assertOk()->assertSee($article->slug);
});

it('drops an unpublished or deleted article immediately', function () {
    $archived = Article::factory()->published()->create(['title' => 'Bald-Archiviert']);
    $deleted = Article::factory()->published()->create(['title' => 'Bald-Geloescht']);

    $this->get('/')->assertOk()->assertSee('Bald-Archiviert')->assertSee('Bald-Geloescht');
    $this->get('/sitemap.xml')->assertOk()->assertSee($archived->slug)->assertSee($deleted->slug);

    app(PublicationWorkflow::class)->archive($archived, User::factory()->withRole('chefredaktion')->create());
    $deleted->delete();

    $this->get('/')->assertOk()->assertDontSee('Bald-Archiviert')->assertDontSee('Bald-Geloescht');
    $this->get('/sitemap.xml')->assertOk()->assertDontSee($archived->slug)->assertDontSee($deleted->slug);
});

it('reflects a renamed series in the navigation', function () {
    $series = Series::factory()->for(Universe::factory())->create(['title' => 'Alter Serientitel']);

    $this->get('/')->assertOk()->assertSee('Alter Serientitel');
    $this->get('/serien')->assertOk()->assertSee('Alter Serientitel');

    $series->update(['title' => 'Neuer Serientitel']);

    $this->get('/')->assertOk()->assertSee('Neuer Serientitel')->assertDontSee('Alter Serientitel');
    $this->get('/serien')->assertOk()->assertSee('Neuer Serientitel')->assertDontSee('Alter Serientitel');
});

it('reflects footer pages and magazine filter options immediately', function () {
    $page = Page::factory()->published()->inFooter()->create(['title' => 'Fusszeilen-Alt']);
    $series = Series::factory()->for(Universe::factory())->create(['title' => 'Filter-Serie']);
    $article = Article::factory()->published()->create();

    $this->get('/magazin')->assertOk()->assertSee('Fusszeilen-Alt')->assertDontSee('Filter-Serie');

    $page->update(['title' => 'Fusszeilen-Neu']);
    $article->series()->attach($series);
    $article->save();

    $this->get('/magazin')->assertOk()->assertSee('Fusszeilen-Neu')->assertSee('Filter-Serie');
});

it('releases scheduled content through the command', function () {
    $article = Article::factory()->create([
        'title' => 'Geplant-Erschienen',
        'status' => PublicationStatus::Scheduled,
        'published_at' => now()->addMinutes(5),
    ]);
    $this->get('/')->assertOk()->assertDontSee('Geplant-Erschienen');
    $before = Cache::get(SiteCache::VERSION_KEY);

    $this->travel(6)->minutes();
    $this->artisan('stvc:publish-scheduled')->assertSuccessful();

    expect(Cache::get(SiteCache::VERSION_KEY))->toBe($before + 1);
    $this->get('/')->assertOk()->assertSee('Geplant-Erschienen');
    expect($article->fresh()->status)->toBe(PublicationStatus::Published);
});

it('keeps the version when the scheduler finds nothing due', function () {
    Article::factory()->create([
        'status' => PublicationStatus::Scheduled,
        'published_at' => now()->addHour(),
    ]);
    SiteCache::flush();
    $before = Cache::get(SiteCache::VERSION_KEY);

    $this->artisan('stvc:publish-scheduled')->assertSuccessful();
    $this->artisan('stvc:publish-scheduled')->assertSuccessful();

    expect(Cache::get(SiteCache::VERSION_KEY))->toBe($before);
});

it('bumps once at the end of a deferred block only when something changed', function () {
    SiteCache::flush();
    $before = SiteCache::version();

    SiteCache::deferred(fn () => null);
    expect(SiteCache::version())->toBe($before);

    SiteCache::deferred(function () {
        SiteCache::flush();
        SiteCache::deferred(fn () => SiteCache::flush());
        SiteCache::flush();
    });
    expect(SiteCache::version())->toBe($before + 1);

    SiteCache::deferred(fn () => null);
    expect(SiteCache::version())->toBe($before + 1);
});

it('bounds the delay of a published article with a future date by the ttl', function () {
    config(['stvc.cache.ttl' => 600]);
    Article::factory()->create([
        'title' => 'Zukunfts-Datum',
        'status' => PublicationStatus::Published,
        'published_at' => now()->addMinutes(5),
    ]);
    $this->get('/')->assertOk()->assertDontSee('Zukunfts-Datum');

    $this->travel(6)->minutes();
    $this->get('/')->assertOk()->assertDontSee('Zukunfts-Datum');

    $this->travel(5)->minutes();
    $this->get('/')->assertOk()->assertSee('Zukunfts-Datum');
});

it('bumps the version when media of a content model changes', function () {
    $article = Article::factory()->published()->create();
    $this->get('/')->assertOk();
    $before = Cache::get(SiteCache::VERSION_KEY);

    $media = $article->addMedia(UploadedFile::fake()->image('cover.jpg', 800, 400))->toMediaCollection('cover');
    expect(Cache::get(SiteCache::VERSION_KEY))->toBeGreaterThan($before);

    $afterAdd = Cache::get(SiteCache::VERSION_KEY);
    $media->markAsConversionGenerated('card');
    $media->save();
    expect(Cache::get(SiteCache::VERSION_KEY))->toBeGreaterThan($afterAdd);
});

it('bumps the version once per import run', function () {
    $importer = new class extends Importer
    {
        public function key(): string
        {
            return 'authors';
        }

        public function run(ImportReport $report): void
        {
            foreach (['Anna', 'Bert', 'Cora'] as $i => $name) {
                $this->upsertByLegacy(Author::class, 'cache-test', $i + 1, fn (Author $author) => $author->fill(['name' => $name]));
            }
        }
    };
    $registry = new ImporterRegistry;
    $registry->register('authors', $importer::class);
    app()->instance(ImporterRegistry::class, $registry);
    app()->instance($importer::class, $importer);

    SiteCache::flush();
    $before = Cache::get(SiteCache::VERSION_KEY);

    $this->artisan('stvc:import', ['types' => ['authors'], '--report' => storage_path('framework/testing/report-cache.json'), '--no-reindex' => true])
        ->assertSuccessful();
    @unlink(storage_path('framework/testing/report-cache.json'));

    expect(Author::count())->toBe(3)
        ->and(Cache::get(SiteCache::VERSION_KEY))->toBe($before + 1);
});

it('uses the redis session connection when configured', function () {
    // Fallback: SESSION_CONNECTION nicht gesetzt -> eigene Verbindung "session".
    $fallback = siteCacheConfigWithEnv('session.php', ['SESSION_DRIVER' => 'redis', 'SESSION_CONNECTION' => null]);
    expect($fallback['driver'])->toBe('redis')
        ->and($fallback['connection'])->toBe('session');

    // Gesetzt: der Env-Wert gilt.
    $explicit = siteCacheConfigWithEnv('session.php', ['SESSION_DRIVER' => 'redis', 'SESSION_CONNECTION' => 'session']);
    expect($explicit['connection'])->toBe('session');
    $custom = siteCacheConfigWithEnv('session.php', ['SESSION_DRIVER' => 'redis', 'SESSION_CONNECTION' => 'eigene']);
    expect($custom['connection'])->toBe('eigene');

    // Anderer Treiber ohne SESSION_CONNECTION: keine Verbindung.
    $databaseDriver = siteCacheConfigWithEnv('session.php', ['SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => null]);
    expect($databaseDriver['connection'])->toBeNull();

    // Standard-DBs ohne REDIS_*-Angaben: 0 Queue, 1 Cache, 2 Sessions.
    $redisDefaults = siteCacheConfigWithEnv('database.php', ['REDIS_DB' => null, 'REDIS_CACHE_DB' => null, 'REDIS_SESSION_DB' => null]);
    expect((int) $redisDefaults['redis']['session']['database'])->toBe(2)
        ->and((int) $redisDefaults['redis']['cache']['database'])->toBe(1)
        ->and((int) $redisDefaults['redis']['default']['database'])->toBe(0);

    $redisSession = siteCacheConfigWithEnv('database.php', ['REDIS_SESSION_DB' => '5']);
    expect((int) $redisSession['redis']['session']['database'])->toBe(5);
});

it('never takes the session redis url from REDIS_URL', function () {
    // REDIS_URL mit Datenbankpfad (Queue-DB 0) darf die Sessions nicht in diese DB lenken.
    $shared = siteCacheConfigWithEnv('database.php', ['REDIS_URL' => 'redis://redis.example:6379/0', 'REDIS_SESSION_URL' => null, 'REDIS_SESSION_DB' => null]);
    expect($shared['redis']['session']['url'])->toBeNull()
        ->and((int) $shared['redis']['session']['database'])->toBe(2);

    $own = siteCacheConfigWithEnv('database.php', ['REDIS_URL' => 'redis://redis.example:6379/0', 'REDIS_SESSION_URL' => 'redis://sessions.example:6379/3']);
    expect($own['redis']['session']['url'])->toBe('redis://sessions.example:6379/3');
});

it('never takes the cache redis url from REDIS_URL', function () {
    // Sonst landet der Cache in der Queue-DB 0 und cache:clear leert Queue-Auftraege.
    $shared = siteCacheConfigWithEnv('database.php', ['REDIS_URL' => 'redis://redis.example:6379/0', 'REDIS_CACHE_URL' => null, 'REDIS_CACHE_DB' => null]);
    expect($shared['redis']['cache']['url'])->toBeNull()
        ->and((int) $shared['redis']['cache']['database'])->toBe(1);

    $own = siteCacheConfigWithEnv('database.php', ['REDIS_URL' => 'redis://redis.example:6379/0', 'REDIS_CACHE_URL' => 'redis://cache.example:6379/4']);
    expect($own['redis']['cache']['url'])->toBe('redis://cache.example:6379/4');
});
