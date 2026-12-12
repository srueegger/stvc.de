<?php

use App\Models\Article;
use App\Models\Tag;
use App\View\PageMeta;
use Illuminate\Foundation\Vite;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use PHPUnit\Framework\ExpectationFailedException;

// Unbekannte Pfade ausserhalb der neuen Seite leiten auf eine Seite weiter (Ruling P8);
// 404 gibt es nur unter Praefixen der neuen Seite.
it('renders the 404 page in the site layout', function () {
    $this->get('/serien/gibt-es-nicht')->assertNotFound()
        ->assertSee('<html lang="de"', false)
        ->assertSee('Zum Inhalt springen')
        ->assertSee('aria-label="Hauptnavigation"', false)
        ->assertSee('action="/suche"', false)
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertSee('<title>Seite nicht gefunden – STVC</title>', false)
        ->assertSee('Seite nicht gefunden');
});

it('sets the theme before any stylesheet loads', function () {
    // Marker instead of the empty withoutVite() output, so the position is testable.
    $this->swap(Vite::class, new class extends Vite
    {
        public function __invoke($entrypoints, $buildDirectory = null)
        {
            return new HtmlString('<!-- vite-assets -->');
        }
    });

    $html = $this->get('/serien/gibt-es-nicht')->getContent();

    expect(strpos($html, 'stvc-theme'))->toBeInt()
        ->toBeLessThan(strpos($html, '<!-- vite-assets -->'))
        ->and(strpos($html, '<!-- vite-assets -->'))->toBeLessThan(strpos($html, '</head>'))
        ->and($html)->not->toMatch('#(fonts\.bunny\.net|fonts\.googleapis\.com|cdn\.)#');
});

it('renders a bare 500 page without touching the database', function () {
    config(['app.debug' => false]);
    Route::get('/_kaputt', fn () => throw new RuntimeException('x'));
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $this->get('/_kaputt')->assertStatus(500)
        ->assertSee('Zum Inhalt springen')
        ->assertSee('Ein Fehler ist aufgetreten');

    expect($queries)->toBe(0);
});

it('renders the other error pages', function (int $status, string $heading) {
    config(['app.debug' => false]);
    Route::get('/_fehler', fn () => abort($status));

    $this->get('/_fehler')->assertStatus($status)
        ->assertSee('Zum Inhalt springen')
        ->assertSee($heading);
})->with([
    [403, 'Kein Zugriff'],
    [419, 'Sitzung abgelaufen'],
    [503, 'Wartungsarbeiten'],
]);

it('renders the 4xx fallback page in the site layout', function () {
    config(['app.debug' => false]);

    $this->get('/serien/raumschiff-voyager/charaktere/%FF')->assertStatus(400)
        ->assertSee('<html lang="de">', false)
        ->assertSee('Zum Inhalt springen')
        ->assertSee('Fehler 400')
        ->assertSee('Ungültige Anfrage')
        ->assertSee('<meta name="robots" content="noindex">', false);

    Route::get('/_weg', fn () => abort(410));
    $this->get('/_weg')->assertStatus(410)
        ->assertSee('Zum Inhalt springen')
        ->assertSee('Fehler 410')
        ->assertSee('Ungültige Anfrage');
});

it('renders the 5xx fallback page in the site layout without touching the database', function () {
    config(['app.debug' => false]);
    Route::get('/_gateway', fn () => abort(502));
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $this->get('/_gateway')->assertStatus(502)
        ->assertSee('<html lang="de">', false)
        ->assertSee('Zum Inhalt springen')
        ->assertSee('Fehler 502')
        ->assertSee('Ein Fehler ist aufgetreten');

    expect($queries)->toBe(0);
});

it('marks the active navigation entry by path prefix', function () {
    // /serienguide leitet weiter (Altordner, Catch-all fuer Seiten); die 404-Seite unter einem Pfad darunter direkt rendern.
    Route::get('/serienguide/x', fn () => response()->view('errors.404', [], 404));

    $this->get('/serienguide/x')->assertNotFound()
        ->assertDontSee('aria-current="page"', false);

    $this->get('/serien/gibt-es-nicht')->assertNotFound()
        ->assertSee('<a href="/serien" aria-current="page"', false)
        ->assertDontSee('<a href="/" aria-current="page"', false);
});

it('builds the full title and renders meta data', function () {
    expect((new PageMeta('Voyager'))->fullTitle())->toBe('Voyager – STVC')
        ->and((new PageMeta(config('stvc.site.name')))->fullTitle())->toBe('STVC');

    $meta = new PageMeta(
        title: 'Voyager',
        description: 'Beschreibung & mehr',
        canonical: 'https://example.test/serien/voyager',
        image: 'https://example.test/bild.webp',
        breadcrumbs: [['label' => 'Serien', 'url' => '/serien'], ['label' => 'Voyager', 'url' => null]],
        jsonLd: [['@type' => 'Thing', 'name' => '</script><script>alert(1)</script>']],
    );

    $html = Blade::render('<x-layouts.site :meta="$meta"><h1>Voyager</h1></x-layouts.site>', ['meta' => $meta]);

    expect($html)->toContain('<title>Voyager – STVC</title>')
        ->toContain('<meta name="description" content="Beschreibung &amp; mehr">')
        ->toContain('<link rel="canonical" href="https://example.test/serien/voyager">')
        ->toContain('<meta property="og:image" content="https://example.test/bild.webp">')
        ->toContain('aria-label="Brotkrumen"')
        ->toContain('<a href="/serien">Serien</a>')
        ->toContain('<span aria-current="page">Voyager</span>')
        ->toContain('</script>')
        ->not->toContain('<script>alert(1)')
        ->not->toContain('name="robots"');
});

it('escapes user content in the page meta', function () {
    $html = Blade::render('<x-layouts.site :meta="$meta"><h1>x</h1></x-layouts.site>', [
        'meta' => new PageMeta(xss(), description: xss()),
    ]);

    expect($html)->toContain(e(xss()))->not->toContain(xss());
});

it('renders rich text sanitized and nothing for empty input', function () {
    expect(Blade::render('<x-rich-text :html="$h" />', ['h' => '<p>Hallo</p><script>alert(1)</script>']))
        ->toContain('<div class="rich-text"><p>Hallo</p></div>')
        ->not->toContain('script')
        ->and(trim(Blade::render('<x-rich-text :html="$h" />', ['h' => null])))->toBe('')
        ->and(trim(Blade::render('<x-rich-text :html="$h" />', ['h' => '  '])))->toBe('');
});

it('shows the placeholder for a cover without media', function () {
    $article = Article::factory()->create()->load('media');

    $html = Blade::render('<x-media.cover :model="$m" label="Titel" />', ['m' => $article]);

    expect($html)->toContain('media-placeholder')
        ->toContain('aria-hidden="true"')
        ->not->toContain('<img');
});

it('renders the site pagination view', function () {
    $paginator = new LengthAwarePaginator(range(1, 10), 100, 10, 3, ['path' => '/magazin']);

    $html = (string) $paginator->onEachSide(1)->links();

    expect($html)->toContain('aria-label="Seitennavigation"')
        ->toContain('aria-current="page"')
        ->toContain('/magazin?page=2')
        ->toContain('Weiter');
});

it('keeps long words from overflowing via css', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect(Str::squish($css))->toContain('overflow-wrap: anywhere');
});

it('detects growing query counts with assertQueryCountStable', function () {
    Route::get('/_stabil', fn () => Tag::query()->get()->count());
    Route::get('/_n-plus-1', fn () => Tag::query()->get()->each(fn ($tag) => $tag->fresh())->count());
    Tag::factory()->create();

    assertQueryCountStable('/_stabil', fn () => Tag::factory()->count(2)->create());

    expect(fn () => assertQueryCountStable('/_n-plus-1', fn () => Tag::factory()->count(2)->create()))
        ->toThrow(ExpectationFailedException::class);
});

it('provides escaping helpers', function () {
    Route::get('/_escaped', fn () => e(xss()));

    assertEscaped($this->get('/_escaped'));
});

it('names every search landmark uniquely (axe landmark-unique)', function (string $path, int $status) {
    $html = $this->get($path)->assertStatus($status)->getContent();

    preg_match_all('#<form\b[^>]*\brole="search"[^>]*>#', $html, $forms);
    $labels = array_map(fn (string $form) => preg_match('#\baria-label="([^"]+)"#', $form, $m) ? $m[1] : null, $forms[0]);

    expect($forms[0])->toHaveCount(2)
        ->and($labels)->not->toContain(null)
        ->and(array_unique($labels))->toHaveCount(count($labels));
})->with([
    '404-Seite' => ['/serien/gibt-es-nicht', 404],
    'Suchseite' => ['/suche', 200],
]);
