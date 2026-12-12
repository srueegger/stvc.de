<?php

use App\Models\Article;
use App\Models\Author;
use App\Routing\ContentResolver;
use App\Routing\ContentUrl;
use App\View\ArticlePage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

function authorPageArticle(Author $author, array $attributes = [], ?string $at = null): Article
{
    $article = Article::factory()->published($at ?? now()->subDay()->toDateTimeString())->create($attributes);
    $article->authors()->attach($author);

    return $article;
}

it('shows name and articles of a legacy author without bio', function () {
    $author = Author::factory()->create(['name' => 'Alt Autor', 'bio' => '<p>Geheime Biografie</p>']);
    authorPageArticle($author, ['title' => 'Alter Beitrag']);

    $this->get(ContentUrl::for($author))->assertOk()
        ->assertSee('<h1', false)->assertSee('Alt Autor')->assertSee('Alter Beitrag')
        ->assertDontSee('Geheime Biografie');
});

it('shows bio and image for public profiles', function () {
    $author = Author::factory()->publicProfile()->create(['name' => 'Jane Doe', 'bio' => '<p>Ihre Biografie</p>']);
    $author->addMedia(UploadedFile::fake()->image('cover.jpg', 400, 400))->toMediaCollection('cover');

    $this->get(ContentUrl::for($author))->assertOk()
        ->assertSee('Ihre Biografie')->assertSee('<img', false)
        ->assertSee('Noch keine Artikel.');
});

it('does not show the image of an author without public profile', function () {
    $author = Author::factory()->create();
    $author->addMedia(UploadedFile::fake()->image('cover.jpg', 400, 400))->toMediaCollection('cover');
    authorPageArticle($author);

    $this->get(ContentUrl::for($author))->assertOk()->assertDontSee('<img src="'.url('/storage'), false)
        ->assertDontSee('alt="'.$author->name.'"', false);
});

it('404s anonymized authors and authors without articles or profile', function () {
    $anon = Author::factory()->anonymized()->publicProfile()->create(['name' => 'Max Geheim']);
    authorPageArticle($anon);
    $empty = Author::factory()->create();
    $draftOnly = Author::factory()->create();
    authorPageArticle($draftOnly, ['status' => 'draft'], null);
    $future = Author::factory()->create();
    authorPageArticle($future, [], now()->addDay()->toDateTimeString());

    foreach ([$anon, $empty, $draftOnly, $future] as $author) {
        $this->get(ContentUrl::for($author))->assertNotFound();
    }
    $this->get('/autoren/gibt-es-nicht')->assertNotFound();
});

it('lists only published articles, newest first with id tiebreak', function () {
    $author = Author::factory()->publicProfile()->create();
    $same = now()->subDay()->toDateTimeString();
    authorPageArticle($author, ['title' => 'Aelter'], now()->subDays(3)->toDateTimeString());
    authorPageArticle($author, ['title' => 'Gleich A'], $same);
    authorPageArticle($author, ['title' => 'Gleich B'], $same);
    $draft = Article::factory()->draft()->create(['title' => 'Entwurf']);
    $draft->authors()->attach($author);
    Article::factory()->published()->create(['title' => 'Fremd']);

    $this->get(ContentUrl::for($author))->assertOk()
        ->assertSeeInOrder(['Gleich B', 'Gleich A', 'Aelter'])
        ->assertDontSee('Entwurf')->assertDontSee('Fremd');
});

it('lists only public authors in the team', function () {
    Author::factory()->publicProfile()->create(['name' => 'Zora Zett', 'bio' => '<p>Kurzbio <b>fett</b></p>']);
    Author::factory()->publicProfile()->create(['name' => 'Anna Ab']);
    Author::factory()->create(['name' => 'Privat Person']);
    Author::factory()->publicProfile()->anonymized()->create(['name' => 'Max Geheim']);

    $response = $this->get('/team')->assertOk()
        ->assertSeeInOrder(['Anna Ab', 'Zora Zett'])
        ->assertSee('Kurzbio fett')
        ->assertDontSee('Privat Person')->assertDontSee('Max Geheim');
    expect($response->getContent())->not->toContain('max-geheim')->toContain('/autoren/anna-ab');
});

it('shows an empty team state', function () {
    $this->get('/team')->assertOk()->assertSee('Noch keine Teammitglieder.');
});

it('names the site by its configured long name in the team description', function () {
    config(['stvc.site.long_name' => 'Testname Center']);

    $this->get('/team')->assertOk()
        ->assertSee('<meta name="description" content="Die Menschen hinter dem Testname Center.">', false)
        ->assertDontSee('Star Trek Virtual Club');
});

it('redirects /autoren to /team', function () {
    $this->get('/autoren')->assertRedirect('/team')->assertStatus(301);
});

it('handles pagination edges', function () {
    $author = Author::factory()->publicProfile()->create();
    foreach (range(1, 21) as $i) {
        authorPageArticle($author, [], now()->subDays($i)->toDateTimeString());
    }

    $this->get(ContentUrl::for($author).'?page=2')->assertOk();
    $this->get(ContentUrl::for($author).'?page=3')->assertNotFound();
    $this->get(ContentUrl::for($author).'?page=abc')->assertOk();
});

it('escapes plain text', function () {
    $author = Author::factory()->publicProfile()->create(['name' => xss()]);

    assertEscaped($this->get(ContentUrl::for($author)));
    assertEscaped($this->get('/team'));
});

it('does not run n+1 queries', function () {
    $author = Author::factory()->publicProfile()->create();
    authorPageArticle($author);

    assertQueryCountStable(ContentUrl::for($author), function () use ($author) {
        foreach (range(1, 3) as $ignored) {
            authorPageArticle($author);
        }
    });

    assertQueryCountStable('/team', function () {
        Author::factory()->publicProfile()->count(3)->create();
    });
});

it('agrees between resolver and article page on which authors are linked', function () {
    // Preview-Artikel (Entwurf): zaehlt nicht als veroeffentlichter Artikel der Autoren.
    $article = Article::factory()->draft()->create();
    $authors = [
        'public' => Author::factory()->publicProfile()->create(),
        'published' => Author::factory()->create(),
        'draftOnly' => Author::factory()->create(),
        'future' => Author::factory()->create(),
        'anonymized' => Author::factory()->anonymized()->create(),
        'anonymizedPublic' => Author::factory()->anonymized()->publicProfile()->create(),
    ];
    $article->authors()->attach(collect($authors)->pluck('id'));
    authorPageArticle($authors['published']);
    authorPageArticle($authors['future'], [], now()->addDay()->toDateTimeString());

    $content = app(ContentResolver::class);
    $linked = collect(ArticlePage::data($article, preview: true)['authors'])->filter(fn ($a) => $a['url'] !== null)->pluck('url')->all();
    $expected = collect($authors)->filter(fn ($a) => $content->isPublic($a))->map(fn ($a) => ContentUrl::for($a))->values()->all();

    expect($linked)->toEqualCanonicalizing($expected)->and($expected)->toHaveCount(2);

    foreach ($linked as $url) {
        $this->get($url)->assertOk();
    }
    expect($content->isPublic($authors['draftOnly']))->toBeFalse()->and($content->isPublic($authors['future']))->toBeFalse();
});
