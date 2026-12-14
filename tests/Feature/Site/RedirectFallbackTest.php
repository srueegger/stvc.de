<?php

use App\Enums\ArticleType;
use App\Models\Article;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Series;
use App\Routing\ContentUrl;
use App\Routing\RedirectResolver;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

/**
 * GET through the HTTP kernel with an unmodified REQUEST_URI (Request::create() and the
 * test helpers would normalise it; a proxy may not).
 */
function getWithRawUri(string $uri): TestResponse
{
    $request = Request::create('/');
    $request->server->set('REQUEST_URI', $uri);

    return TestResponse::fromBaseResponse(app(Kernel::class)->handle($request));
}

it('redirects an exact legacy path', function () {
    Redirect::factory()->create(['from_path' => '/artikel/news/news_1035490412.php', 'to_url' => '/magazin/news/2002/x']);

    $this->get('/artikel/news/news_1035490412.php')->assertStatus(301)->assertHeader('Location', url('/magazin/news/2002/x'));

    $redirect = Redirect::first();
    expect($redirect->hits)->toBe(1)
        ->and($redirect->last_hit_at)->not->toBeNull();
});

it('keeps the stored status code and external targets', function () {
    Redirect::factory()->create(['from_path' => '/forum/index.php', 'to_url' => 'https://alt.stvc.de/forum/index.php', 'status_code' => 302]);

    $this->get('/forum/index.php')->assertStatus(302)->assertHeader('Location', 'https://alt.stvc.de/forum/index.php');
});

it('matches path plus known parameters only', function () {
    Redirect::factory()->create(['from_path' => '/ressorts.stvc?ressortnummer=6', 'to_url' => '/serien']);
    Redirect::factory()->create(['from_path' => '/artikel/news/news_1.php', 'to_url' => '/magazin/news/2002/eins']);

    $this->get('/RESSORTS.stvc?x=y&ressortnummer=6')->assertStatus(301)->assertHeader('Location', url('/serien'));
    $this->get('/artikel/news/news_1.php?sitzungsid=abc')->assertStatus(301)->assertHeader('Location', url('/magazin/news/2002/eins'));
});

it('handles url variants', function () {
    Redirect::factory()->create(['from_path' => '/voyager/episodenguide/der fürsorger.php', 'to_url' => '/serien/voyager']);
    $this->get('/voyager/episodenguide/der%20f%C3%BCrsorger.php')->assertStatus(301)->assertHeader('Location', url('/serien/voyager'));
    $this->get('/voyager/episodenguide/der%20f%C3%BCrsorger.php/')->assertStatus(301)->assertHeader('Location', url('/serien/voyager'));
    $this->get('/Voyager/Episodenguide/Der%20F%C3%9Crsorger.php')->assertStatus(301)->assertHeader('Location', url('/serien/voyager'));

    // Latin-1 encoded like in old links (ruling P7: stored as UTF-8)
    Redirect::factory()->create(['from_path' => '/serienguide/münchen.php', 'to_url' => '/serien']);
    $this->get('/serienguide/m%FCnchen.php')->assertStatus(301)->assertHeader('Location', url('/serien'));
    $this->get('/serienguide/m%C3%BCnchen.php')->assertStatus(301)->assertHeader('Location', url('/serien'));

    // index files (ruling P7) fall back to their directory
    Redirect::factory()->create(['from_path' => '/dossiers/awards', 'to_url' => '/archiv/jahresrueckblicke/awards']);
    $this->get('/dossiers/awards/index.php')->assertStatus(301)->assertHeader('Location', url('/archiv/jahresrueckblicke/awards'));
    $this->get('/dossiers/awards/INDEX.STVC')->assertStatus(301)->assertHeader('Location', url('/archiv/jahresrueckblicke/awards'));
    $this->get('/dossiers/awards/')->assertStatus(301)->assertHeader('Location', url('/archiv/jahresrueckblicke/awards'));

    // unknown file under a known legacy path: nearest ancestor, temporary
    Redirect::factory()->create(['from_path' => '/voyager', 'to_url' => '/serien/voyager']);
    $this->get('/voyager/unbekannt/irgendwas.php')->assertStatus(302)->assertHeader('Location', url('/serien/voyager'));
    $this->get('/voyager/index.php')->assertStatus(301)->assertHeader('Location', url('/serien/voyager'));

    // pages of new-site prefixes stay 404
    $this->get('/serien/gibt-es-nicht')->assertNotFound();
    $this->get('/magazin/news/2002/gibt-es-nicht.php')->assertNotFound();
    $this->get('/admin/gibt-es-nicht')->assertNotFound();
});

it('never sends unknown legacy paths to a 404 (ruling P8)', function () {
    config(['stvc.redirects.legacy_folders' => ['tng' => '/serien', 'artikel' => '/magazin']]);
    Redirect::factory()->create(['from_path' => '/artikel/news', 'to_url' => '/magazin/news']);

    // nearest ancestor wins over the folder mapping
    $this->get('/artikel/news/news_999.php')->assertStatus(302)->assertHeader('Location', url('/magazin/news'));
    // folder mapping
    $this->get('/artikel/kolumnen/kolumne_1.php')->assertStatus(302)->assertHeader('Location', url('/magazin'));
    $this->get('/TNG/episoden/episode_1.php?id=4')->assertStatus(302)->assertHeader('Location', url('/serien'));
    $this->get('/tng/m%FCll.php')->assertStatus(302)->assertHeader('Location', url('/serien'));
    // any other path with a legacy ending: home page
    $this->get('/ganz/unbekannt.stvc')->assertStatus(302)->assertHeader('Location', url('/'));
    $this->get('/ganz/unbekannt.HTML')->assertStatus(302)->assertHeader('Location', url('/'));
});

it('answers unknown paths that are no legacy paths with the 404 page (fix 5 to ruling P8)', function (string $path) {
    config(['stvc.redirects.legacy_folders' => ['tng' => '/serien']]);
    Redirect::factory()->create(['from_path' => '/foo', 'to_url' => '/serien']);

    $this->get($path)->assertNotFound()->assertHeaderMissing('Location')->assertSee('Seite nicht gefunden');
})->with([
    '/gibt-es-nicht',
    '/ganz/unbekannt',
    '/wp-admin/setup',
    '/.well-known/security.txt',
    '/foo/bar',
    '/tngx/episode',
]);

it('keeps the fallback for legacy folders without an ending', function () {
    config(['stvc.redirects.legacy_folders' => ['tng' => '/serien']]);

    $this->get('/tng/episoden')->assertStatus(302)->assertHeader('Location', url('/serien'));
    $this->get('/TNG/Episoden')->assertStatus(302)->assertHeader('Location', url('/serien'));
});

it('lowercases an unknown single segment first and then answers 404', function () {
    $this->get('/Gibt-Es-Nicht')->assertStatus(301)->assertHeader('Location', url('/gibt-es-nicht'));
    $this->get('/gibt-es-nicht')->assertNotFound();
});

it('still sends unpublished pages to the home page (ruling P26)', function () {
    Page::factory()->create(['slug' => 'impressum', 'is_published' => false]);

    $this->get('/impressum')->assertStatus(302)->assertHeader('Location', url('/'));
    $this->get('/impressum/')->assertStatus(302)->assertHeader('Location', url('/'));
});

it('maps the known legacy folders to overview pages', function () {
    expect(config('stvc.redirects.legacy_folders'))->toMatchArray([
        'voyager' => '/serien',
        'tng' => '/serien',
        'ds9' => '/serien',
        'serienguide' => '/serien',
        'artikel' => '/magazin',
        'dossiers' => '/archiv',
        'technikcenter' => '/archiv',
    ]);

    $this->get('/serienguide/irgendwas.php')->assertStatus(302)->assertHeader('Location', url('/serien'));
});

it('keeps endless legacy links of the old site on a page (review F5)', function (string $path, string $target) {
    $this->get($path)->assertStatus(302)->assertHeader('Location', url($target));
})->with([
    ['/community/forum/', '/forum'],
    ['/Community/Forum', '/forum'],
    ['/community/banner/xyz', '/'],
    ['/downloads/desktoptools/', '/'],
    ['/blogs/', '/'],
    ['/diesunddas/', '/'],
    ['/news/123.php', '/magazin/news'],
]);

it('sends every configured legacy folder to its overview', function () {
    $folders = config('stvc.redirects.legacy_folders');

    expect($folders)->toHaveKeys(['community', 'blogs', 'downloads', 'diesunddas', 'fremdeingriffe', 'chat_insider', 'media', 'news']);

    foreach ($folders as $folder => $target) {
        $this->get("/{$folder}/unbekannt")->assertStatus(302)->assertHeader('Location', url($target));
        $this->get("/{$folder}/")->assertStatus(302)->assertHeader('Location', url($target));
    }
});

it('lowercases new urls', function () {
    Route::get('/testseite/unterseite', fn () => 'ok'); // Seitenrouten entstehen erst ab Task 4

    $this->get('/Testseite/Unterseite?x=1')->assertStatus(301)->assertHeader('Location', url('/testseite/unterseite?x=1'));
    $this->get('/Serien/Gibt-Es-Nicht/Unbekannt/Mehr')->assertNotFound();
});

it('never redirects off-site, whatever the raw request uri', function (string $uri) {
    Route::get('/evil.example/up', fn () => 'ok');
    Route::get('/evil.example/gibt/es/nicht', fn () => 'ok');

    $location = getWithRawUri($uri)->headers->get('Location');

    // Either no redirect at all or one to this site's host – never "//host" or "/\\host".
    expect($location === null || parse_url($location, PHP_URL_HOST) === parse_url(url('/'), PHP_URL_HOST))->toBeTrue("Location {$location}");
})->with([
    '//Evil.example/UP',
    '/\\Evil.example/UP',
    '///Evil.example/UP',
    '/\\/Evil.example/UP',
    '//Evil.example/Gibt/Es/Nicht',
    '//Evil.example/gibt-es-nicht.php',
]);

it('lowercases a protocol-relative looking uri to a path on this site', function () {
    Route::get('/evil.example/up', fn () => 'ok');

    getWithRawUri('//Evil.example/UP')->assertStatus(301)->assertHeader('Location', url('/evil.example/up'));
});

it('sends redirects to unpublished content to the overview', function () {
    $article = Article::factory()->draft()->create(['type' => ArticleType::News]);
    Redirect::factory()->create(['from_path' => '/alt.php', 'to_url' => ContentUrl::for($article)]);

    $this->get('/alt.php')->assertStatus(302)->assertHeader('Location', url('/magazin/news'));
    expect(Redirect::first()->hits)->toBe(1);
});

it('keeps redirects to published content and to hidden series overviews', function () {
    $article = Article::factory()->published(now()->subDay()->toDateTimeString())->create(['type' => ArticleType::Review]);
    $hidden = Series::factory()->create(['title' => 'Versteckt', 'is_visible' => false]);
    Redirect::factory()->create(['from_path' => '/rezension.php', 'to_url' => ContentUrl::for($article)]);
    Redirect::factory()->create(['from_path' => '/versteckt.php', 'to_url' => ContentUrl::for($hidden)]);

    $this->get('/rezension.php')->assertStatus(301)->assertHeader('Location', url(ContentUrl::for($article)));
    $this->get('/versteckt.php')->assertStatus(302)->assertHeader('Location', url('/serien'));
});

it('refuses unsafe targets', function (string $target) {
    Log::spy();
    Redirect::factory()->create(['from_path' => '/serien/boese.php', 'to_url' => $target]);
    Redirect::factory()->create(['from_path' => '/boese.php', 'to_url' => $target]);

    $this->get('/serien/boese.php')->assertNotFound();
    // outside new-site prefixes the home page instead of the unsafe target (ruling P8)
    $this->get('/boese.php')->assertStatus(302)->assertHeader('Location', url('/'));

    Log::shouldHaveReceived('warning')->twice();
})->with(['/\\evil.example', '//evil.example', 'javascript:alert(1)']);

it('does not count hits when disabled', function () {
    config(['stvc.redirects.count_hits' => false]);
    Redirect::factory()->create(['from_path' => '/alt.php', 'to_url' => '/serien']);

    $this->get('/alt.php')->assertStatus(301);

    expect(Redirect::first()->hits)->toBe(0)
        ->and(Redirect::first()->last_hit_at)->toBeNull();
});

it('does not touch updated_at when counting hits', function () {
    $redirect = Redirect::factory()->create(['from_path' => '/alt.php', 'to_url' => '/serien']);
    $redirect->forceFill(['updated_at' => now()->subYear()])->saveQuietly();

    $this->get('/alt.php')->assertStatus(301);

    expect($redirect->fresh()->updated_at->isSameDay(now()->subYear()))->toBeTrue();
});

it('answers HEAD requests', function () {
    Redirect::factory()->create(['from_path' => '/alt.php', 'to_url' => '/serien']);

    $this->call('HEAD', '/alt.php')->assertStatus(301)->assertHeader('Location', url('/serien'));
});

it('ignores non-GET requests', function () {
    Redirect::factory()->create(['from_path' => '/alt.php', 'to_url' => '/serien']);

    $this->post('/alt.php')->assertStatus(404)->assertHeaderMissing('Location');
    $this->post('/ganz/unbekannt.php')->assertStatus(404)->assertHeaderMissing('Location');

    expect(Redirect::first()->hits)->toBe(0);
});

it('exposes the lookup constants', function () {
    expect(RedirectResolver::KNOWN_PARAMS)->toBe(['id', 'ressortnummer', 'rubriknummer'])
        ->and(RedirectResolver::LEGACY_EXTENSIONS)->toBe(['php', 'stvc', 'htm', 'html', 'shtml'])
        ->and(RedirectResolver::SITE_PREFIXES)->toBe(['serien', 'magazin', 'archiv', 'autoren', 'team', 'suche', 'vorschau', 'admin', 'livewire', 'build', 'storage', 'mitglieder', 'konto', 'anmelden', 'abmelden', 'registrieren', 'konto-zurueckholen', 'passwort-zuruecksetzen', 'email-bestaetigen', 'forum', 'umfragen']);
});

it('checks redirect targets', function () {
    expect(Redirect::isSafeTarget('/serien'))->toBeTrue()
        ->and(Redirect::isSafeTarget('/'))->toBeTrue()
        ->and(Redirect::isSafeTarget('https://alt.stvc.de/forum'))->toBeTrue()
        ->and(Redirect::isSafeTarget('HTTP://alt.stvc.de'))->toBeTrue()
        ->and(Redirect::isSafeTarget('//evil.example'))->toBeFalse()
        ->and(Redirect::isSafeTarget('/\\evil.example'))->toBeFalse()
        ->and(Redirect::isSafeTarget('serien'))->toBeFalse()
        ->and(Redirect::isSafeTarget('javascript:alert(1)'))->toBeFalse()
        ->and(Redirect::isSafeTarget('/mit leerzeichen'))->toBeFalse()
        ->and(Redirect::isSafeTarget("/x\n"))->toBeFalse()
        ->and(Redirect::isSafeTarget("https://alt.stvc.de/x\n"))->toBeFalse();
});
