<?php

use App\Enums\ArticleType;
use App\Livewire\MagazineList;
use App\Models\Article;
use App\Models\Series;
use App\Models\Tag;
use App\Models\Universe;
use App\Routing\ContentUrl;
use Illuminate\Http\UploadedFile;

use function Pest\Livewire\livewire;

function magazineSeries(string $slug, string $title = 'Voyager'): Series
{
    return Series::factory()->for(Universe::factory()->create())->create(['slug' => $slug, 'title' => $title, 'is_visible' => true]);
}

it('lists published articles newest first', function () {
    $at = now()->subDay()->startOfSecond()->toDateTimeString();
    $old = Article::factory()->published(now()->subDays(3)->toDateTimeString())->create(['title' => 'Aelter']);
    $tieA = Article::factory()->published($at)->create(['title' => 'Gleichstand A']);
    $tieB = Article::factory()->published($at)->create(['title' => 'Gleichstand B']);
    Article::factory()->draft()->create(['title' => 'Entwurf-Titel']);
    Article::factory()->published(now()->addDay()->toDateTimeString())->create(['title' => 'Geplant-Titel']);

    $this->get('/magazin')->assertOk()
        ->assertSeeInOrder(['Gleichstand B', 'Gleichstand A', 'Aelter'])
        ->assertDontSee('Entwurf-Titel')
        ->assertDontSee('Geplant-Titel');

    livewire(MagazineList::class)->assertSet('type', null);
});

it('filters by type, series and tag', function () {
    $voyager = magazineSeries('voyager');
    $tag = Tag::factory()->create(['name' => 'Rueckblick', 'slug' => 'rueckblick']);
    $match = Article::factory()->published()->review()->create(['title' => 'Treffer']);
    $match->series()->attach($voyager);
    $match->tags()->attach($tag);
    Article::factory()->published()->create(['title' => 'Andere News']);
    Article::factory()->published()->review()->create(['title' => 'Rezension ohne Serie']);

    livewire(MagazineList::class)
        ->set('type', 'rezensionen')->assertSee('Treffer')->assertSee('Rezension ohne Serie')->assertDontSee('Andere News')
        ->set('series', 'voyager')->assertSee('Treffer')->assertDontSee('Rezension ohne Serie')
        ->set('type', null)->set('tag', 'rueckblick')->assertSee('Treffer')->assertDontSee('Andere News');

    $this->get('/magazin?typ=rezensionen&serie=voyager')->assertOk()
        ->assertSee('Treffer')->assertDontSee('Andere News')->assertDontSee('Rezension ohne Serie');
});

it('ignores unknown filter values', function () {
    Article::factory()->published()->create(['title' => 'Eins']);
    Article::factory()->published()->review()->create(['title' => 'Zwei']);
    magazineSeries('verborgen', 'Verborgen')->update(['is_visible' => false]);

    $this->get('/magazin?typ=quatsch&serie=gibtsnicht&tag=nix')->assertOk()->assertSee('Eins')->assertSee('Zwei');
    $this->get('/magazin?serie=verborgen')->assertOk()->assertSee('Eins')->assertSee('Zwei');
    $this->get('/magazin?typ[]=x&serie[]=y')->assertOk();
});

it('locks the type on a type page', function () {
    Article::factory()->published()->create(['type' => ArticleType::Focus, 'title' => 'Fokus-Titel']);
    Article::factory()->published()->create(['title' => 'News-Titel']);

    $this->get('/magazin/kolumnen')->assertOk()
        ->assertSee('Fokus-Titel')->assertDontSee('News-Titel')
        ->assertSee('<h1', false)->assertSeeInOrder(['<h1', 'Kolumnen'], false)
        ->assertDontSee('name="typ"', false);

    $this->get('/magazin')->assertOk()->assertSee('name="typ"', false);
    $this->get('/magazin/kolumnen?typ=news')->assertOk()->assertSee('Fokus-Titel')->assertDontSee('News-Titel');
    $this->get('/magazin/quatsch')->assertNotFound();
});

it('has plural labels and magazine urls', function () {
    expect(collect(ArticleType::cases())->map->pluralLabel()->all())->toBe(['News', 'Kolumnen', 'Rezensionen', 'Specials']);

    $series = magazineSeries('voyager');
    $tag = Tag::factory()->create(['name' => 'A B', 'slug' => 'a-b']);

    expect(ContentUrl::magazine())->toBe('/magazin')
        ->and(ContentUrl::magazine(ArticleType::Focus))->toBe('/magazin/kolumnen')
        ->and(ContentUrl::magazine(series: $series))->toBe('/magazin?serie=voyager')
        ->and(ContentUrl::magazine(ArticleType::Review, $series, $tag))->toBe('/magazin/rezensionen?serie=voyager&tag=a-b')
        ->and(ContentUrl::magazine(tag: $tag))->toBe('/magazin?tag=a-b');
});

it('handles pagination edges', function () {
    foreach (range(1, 25) as $i) {
        Article::factory()->published(now()->subMinutes($i)->toDateTimeString())->create(['title' => sprintf('Artikel Nr %02d', $i)]);
    }

    $this->get('/magazin')->assertOk()->assertSee('Artikel Nr 01')->assertSee('Artikel Nr 24')->assertDontSee('Artikel Nr 25');
    $this->get('/magazin?page=2')->assertOk()->assertSee('Artikel Nr 25')->assertDontSee('Artikel Nr 01');

    foreach (['abc', '0', '-1', '1.5', ''] as $bad) {
        $this->get('/magazin?page='.$bad)->assertOk()->assertSee('Artikel Nr 01');
    }
    $this->get('/magazin?page[]=2')->assertOk();

    $this->get('/magazin?page=99999')->assertOk()
        ->assertSee('Zur ersten Seite')->assertDontSee('Artikel Nr 01');
    $this->get('/magazin?page=99999999999999999999')->assertOk();
});

it('shows one neighbour page per side plus the first and last two', function () {
    foreach (range(1, 24 * 12) as $i) {
        Article::factory()->published(now()->subMinutes($i)->toDateTimeString())->create();
    }

    $html = $this->get('/magazin?page=6')->assertOk()->getContent();
    preg_match_all('/<(?:a|span)[^>]*>\s*<span class="visually-hidden">Seite <\/span>(\d+)<\/(?:a|span)>/', $html, $m);

    expect($m[1])->toBe(['1', '2', '5', '6', '7', '11', '12']);
});

it('paginates inside livewire and resets the page on filter changes', function () {
    foreach (range(1, 25) as $i) {
        Article::factory()->published(now()->subMinutes($i)->toDateTimeString())->create(['title' => sprintf('Artikel Nr %02d', $i)]);
    }

    livewire(MagazineList::class)
        ->call('gotoPage', 2)->assertSee('Artikel Nr 25')
        ->set('type', 'news')->assertSet('paginators.page', 1)->assertSee('Artikel Nr 01')
        ->call('gotoPage', -3)->assertSee('Artikel Nr 01')
        ->call('gotoPage', 500)->assertSee('Zur ersten Seite')
        ->call('resetPage')->assertSee('Artikel Nr 01');
});

it('shows an empty state for filters without results', function () {
    Article::factory()->published()->create(['title' => 'Nur News']);
    magazineSeries('voyager');

    livewire(MagazineList::class)
        ->set('type', 'specials')
        ->assertSee('Keine Artikel gefunden')
        ->assertDontSee('Nur News')
        ->assertSee('Filter zurücksetzen');

    $this->get('/magazin?typ=specials')->assertOk()->assertSee('Keine Artikel gefunden');
    $this->get('/magazin/specials')->assertOk()->assertSee('Keine Artikel gefunden');
});

it('offers only series and tags with published articles', function () {
    $voyager = magazineSeries('voyager', 'Voyager');
    $leer = magazineSeries('leer', 'Leere Serie');
    $nurEntwurf = magazineSeries('entwurf', 'Entwurfsserie');
    $tagA = Tag::factory()->create(['name' => 'Zebra', 'slug' => 'zebra']);
    $tagB = Tag::factory()->create(['name' => 'Affe', 'slug' => 'affe']);
    $tagC = Tag::factory()->create(['name' => 'Ohne', 'slug' => 'ohne']);

    $live = Article::factory()->published()->create();
    $live->series()->attach($voyager);
    $live->tags()->attach([$tagA->id, $tagB->id]);
    $draft = Article::factory()->draft()->create();
    $draft->series()->attach($nurEntwurf);
    $draft->tags()->attach($tagC);

    $html = $this->get('/magazin')->assertOk()->getContent();

    expect($html)->toContain('Voyager')->not->toContain('Leere Serie')->not->toContain('Entwurfsserie')
        ->and($html)->not->toContain('Ohne</option>');
    $this->get('/magazin')->assertSeeInOrder(['>Affe<', '>Zebra<'], false);
});

it('escapes plain text', function () {
    $xss = xss();
    $series = magazineSeries('voyager', $xss);
    $tag = Tag::factory()->create(['name' => $xss, 'slug' => 'xss']);
    $article = Article::factory()->published()->create(['title' => $xss, 'lead' => $xss]);
    $article->series()->attach($series);
    $article->tags()->attach($tag);

    assertEscaped($this->get('/magazin')->assertOk());
});

it('does not run n+1 queries', function () {
    $series = magazineSeries('voyager');
    $tag = Tag::factory()->create();
    $make = function () use ($series, $tag) {
        $article = Article::factory()->published()->create();
        $article->addMedia(UploadedFile::fake()->image('c.jpg', 800, 400))->toMediaCollection('cover');
        $article->series()->attach($series);
        $article->tags()->attach($tag);
    };
    $make();

    assertQueryCountStable('/magazin', fn () => collect(range(1, 10))->each($make));
});

it('keeps only valid filters in the pagination links', function () {
    $voyager = magazineSeries('voyager');
    $tag = Tag::factory()->create(['slug' => 'rueckblick']);
    foreach (range(1, 25) as $i) {
        $article = Article::factory()->published(now()->subMinutes($i)->toDateTimeString())->review()->create();
        $article->series()->attach($voyager);
        $article->tags()->attach($tag);
    }

    $html = $this->get('/magazin?typ=rezensionen&serie=voyager&tag=rueckblick&x=evil')->assertOk()->getContent();
    expect($html)->toContain('href="/magazin?typ=rezensionen&amp;serie=voyager&amp;tag=rueckblick&amp;page=2"')->not->toContain('evil');

    $html = $this->get('/magazin/rezensionen?serie=voyager')->assertOk()->getContent();
    expect($html)->toContain('href="/magazin/rezensionen?serie=voyager&amp;page=2"')->not->toContain('typ=');

    $html = $this->get('/magazin?serie=gibtsnicht&typ=quatsch')->assertOk()->getContent();
    expect($html)->not->toMatch('~href="[^"]*(gibtsnicht|quatsch)~');
});

it('marks out-of-range pages as noindex', function () {
    Article::factory()->published()->count(25)->create();

    $this->get('/magazin?page=99999')->assertOk()->assertSee('<meta name="robots" content="noindex">', false);
    $this->get('/magazin?page=2')->assertOk()->assertDontSee('noindex', false);
    $this->get('/magazin')->assertOk()->assertDontSee('noindex', false);
});

it('ignores filter values with invalid utf-8 instead of failing', function () {
    Article::factory()->published()->create(['title' => 'Bleibt sichtbar']);

    foreach (['tag', 'serie', 'typ'] as $param) {
        $this->get('/magazin?'.$param.'=%FF')->assertOk()->assertSee('Bleibt sichtbar');
    }
    $this->get('/magazin/news?tag=%C3%BC%FF')->assertOk();
    $this->get('/magazin?tag[]=%FF')->assertOk();
});
