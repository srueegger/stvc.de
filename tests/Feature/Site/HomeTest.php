<?php

use App\Enums\ArticleType;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\Page;
use App\Models\Series;
use App\Models\Universe;
use App\Routing\ContentUrl;
use Illuminate\Http\UploadedFile;

it('shows the newest published article with image as lead', function () {
    $newer = Article::factory()->published(now()->subHour()->toDateTimeString())->create(['title' => 'Neuer ohne Bild']);
    $older = Article::factory()->published(now()->subDay()->toDateTimeString())->create(['title' => 'Aelterer mit Bild']);
    $older->addMedia(UploadedFile::fake()->image('a.jpg', 1200, 600))->toMediaCollection('cover');

    $response = $this->get('/')->assertOk();

    $response->assertSeeInOrder(['data-test="lead"', 'Aelterer mit Bild'], false);
    expect($response->viewData('lead')->is($older))->toBeTrue()
        ->and($response->viewData('news')->pluck('id')->all())->toBe([$newer->id]);
});

it('falls back to the newest article as lead when none has an image', function () {
    Article::factory()->published(now()->subDay()->toDateTimeString())->create(['title' => 'Alt']);
    Article::factory()->published(now()->subHour()->toDateTimeString())->create(['title' => 'Neu']);

    $this->get('/')->assertOk()->assertSeeInOrder(['data-test="lead"', 'Neu'], false);
});

it('never shows unpublished articles', function () {
    Article::factory()->draft()->create(['title' => 'Entwurf-Titel']);
    Article::factory()->inReview()->create(['title' => 'Pruefung-Titel']);
    Article::factory()->published(now()->addDay()->toDateTimeString())->create(['title' => 'Geplant-Titel']);
    Article::factory()->published()->review()->create(['title' => 'Sichtbar-Titel']);

    $this->get('/')->assertOk()
        ->assertSee('Sichtbar-Titel')
        ->assertDontSee('Entwurf-Titel')
        ->assertDontSee('Pruefung-Titel')
        ->assertDontSee('Geplant-Titel');
});

it('shows the latest review and focus article in the sidebar', function () {
    Article::factory()->published(now()->subDays(3)->toDateTimeString())->review()->create(['title' => 'Alte Rezension']);
    $review = Article::factory()->published(now()->subDays(2)->toDateTimeString())->review()->create(['title' => 'Neue Rezension']);
    $focus = Article::factory()->published(now()->subDays(2)->toDateTimeString())->create(['type' => ArticleType::Focus, 'title' => 'Fokus-Stueck']);

    $response = $this->get('/')->assertOk();

    expect($response->viewData('latestReview')->is($review))->toBeTrue()
        ->and($response->viewData('latestFocus')->is($focus))->toBeTrue();
});

it('shows series tiles per universe', function () {
    $universe = Universe::factory()->create(['name' => 'Raumschiff-Universum', 'sort' => 1]);
    $visible = Series::factory()->for($universe)->create(['title' => 'Sichtbare Serie']);
    Series::factory()->for($universe)->create(['title' => 'Versteckte Serie', 'is_visible' => false]);

    $this->get('/')->assertOk()
        ->assertSee('Raumschiff-Universum')
        ->assertSee('Sichtbare Serie')
        ->assertDontSee('Versteckte Serie')
        ->assertSee('href="'.ContentUrl::for($visible).'"', false);
});

it('shows archive sections with the number of published pages', function () {
    $section = ArchiveSection::factory()->create(['title' => 'Technikcenter']);
    ArchivePage::factory()->published()->for($section, 'section')->count(2)->create();
    ArchivePage::factory()->for($section, 'section')->create();

    $response = $this->get('/')->assertOk()->assertSee('Technikcenter');

    expect($response->viewData('archiveSections')->first()->pages_count)->toBe(2);
});

it('shows the community box only when its page is published', function () {
    Page::factory()->create(['slug' => 'community', 'body' => '<p>Geheimer Entwurfstext</p>']);
    $this->get('/')->assertOk()->assertDontSee('Geheimer Entwurfstext');

    Page::query()->where('slug', 'community')->firstOrFail()->forceFill(['is_published' => true])->save();

    config(['stvc.legacy_site_url' => null]);
    $this->get('/')->assertOk()->assertSee('Geheimer Entwurfstext')->assertDontSee('data-test="legacy-link"', false);

    config(['stvc.legacy_site_url' => 'https://alt.example.org/']);
    $this->get('/')->assertOk()
        ->assertSee('data-test="legacy-link"', false)
        ->assertSee('href="https://alt.example.org/"', false)
        ->assertSee('rel="noopener"', false);
});

it('ignores a legacy site url that is not http or https', function () {
    Page::factory()->published()->create(['slug' => 'community', 'body' => '<p>Text</p>']);
    config(['stvc.legacy_site_url' => 'javascript:alert(1)']);

    $this->get('/')->assertOk()->assertDontSee('data-test="legacy-link"', false)->assertDontSee('javascript:alert');
});

it('escapes plain text', function () {
    Article::factory()->published()->create(['title' => xss(), 'lead' => xss()]);

    assertEscaped($this->get('/'));
});

it('renders an empty state without content', function () {
    $this->get('/')->assertOk()
        ->assertSee('Noch keine Artikel veröffentlicht.')
        ->assertSee(config('stvc.site.description'));
});

it('does not run n+1 queries', function () {
    $universe = Universe::factory()->create();
    Series::factory()->for($universe)->count(2)->create();
    Article::factory()->published()->count(3)->create();
    ArchiveSection::factory()->create();

    assertQueryCountStable('/', function () use ($universe) {
        Article::factory()->published()->count(10)->create();
        Series::factory()->for($universe)->count(3)->create();
        Universe::factory()->has(Series::factory()->count(2))->create();
        ArchiveSection::factory()->count(2)->create();
    });
});
