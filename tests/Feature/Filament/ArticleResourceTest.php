<?php

use App\Enums\ArticleType;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Articles\Pages\ListArticles;
use App\Models\Article;
use App\Models\Author;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use App\Publishing\PublicationStatus;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

// --- Brief tests ----------------------------------------------------------

it('lets a redakteur save an own draft', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $article = Article::factory()->draft()->create(['created_by' => $r->id]);

    livewire(EditArticle::class, ['record' => $article->getRouteKey()])
        ->fillForm(['title' => 'Neuer Titel'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($article->fresh()->title)->toBe('Neuer Titel');
});

it('forbids a redakteur editing someone else\'s draft', function () {
    actingAs(User::factory()->withRole('redakteur')->create());
    $article = Article::factory()->draft()->create(['created_by' => User::factory()->create()->id]);

    $this->get(ArticleResource::getUrl('edit', ['record' => $article]))->assertForbidden();
});

it('saves the review subject for review articles', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    livewire(CreateArticle::class)
        ->fillForm([
            'type' => 'review',
            'title' => 'Rezension: Star Trek Picard Roman',
            'lead' => 'Ein Roman im Test.',
            'body' => '<p>Text</p>',
            'reviewSubject' => [
                'type' => 'book',
                'title' => 'Die letzte Hoffnung',
                'details' => ['Autor' => 'Una McCormack', 'Verlag' => 'Cross Cult'],
                'scores' => ['Story' => '8', 'Figuren' => '7'],
                'overall_score' => 7.5,
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $subject = Article::where('title', 'Rezension: Star Trek Picard Roman')->firstOrFail()->reviewSubject;

    expect($subject)->not->toBeNull()
        ->and($subject->title)->toBe('Die letzte Hoffnung')
        ->and($subject->details)->toBe(['Autor' => 'Una McCormack', 'Verlag' => 'Cross Cult'])
        ->and($subject->scores)->toBe(['Story' => '8', 'Figuren' => '7'])
        ->and((float) $subject->overall_score)->toBe(7.5);
});

it('removes script tags from the body on save', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $article = Article::factory()->create();

    livewire(EditArticle::class, ['record' => $article->getRouteKey()])
        ->fillForm(['body' => '<p>Hallo</p><script>alert(1)</script>'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($article->fresh()->body)->not->toContain('<script')->toContain('Hallo');
});

it('rejects preview URLs without a valid signature', function () {
    $article = Article::factory()->draft()->create(['title' => 'Geheimer Entwurf']);

    $this->get(route('preview.article', $article))->assertForbidden();
    $this->get(URL::temporarySignedRoute('preview.article', now()->subMinute(), ['article' => $article]))->assertForbidden();
});

it('shows a draft through a signed preview URL', function () {
    $article = Article::factory()->draft()->create([
        'title' => 'Geheimer Entwurf', 'lead' => 'Die Einleitung', 'body' => '<p>Der Text</p>',
    ]);

    $this->get(URL::temporarySignedRoute('preview.article', now()->addHour(), ['article' => $article]))
        ->assertOk()
        ->assertSee('Geheimer Entwurf')
        ->assertSee('Die Einleitung')
        ->assertSee('<p>Der Text</p>', escape: false);
});

// --- Further behaviour ----------------------------------------------------

it('offers a preview action with a signed one-hour URL on the edit page', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $article = Article::factory()->draft()->create();

    $component = livewire(EditArticle::class, ['record' => $article->getRouteKey()])
        ->assertActionVisible('preview');

    $url = $component->instance()->getAction('preview')->getUrl();

    expect($url)->toContain('signature=')->toContain('expires=');
    $this->get($url)->assertOk()->assertSee($article->title);
});

it('drops the review subject section for non-review articles', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    livewire(CreateArticle::class)
        ->fillForm(['type' => 'news', 'title' => 'Eine Meldung', 'body' => '<p>x</p>'])
        ->assertSchemaComponentHidden('reviewSubjectSection')
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Article::where('title', 'Eine Meldung')->first()->reviewSubject)->toBeNull();
});

it('lets a redakteur create an article as own draft with series, authors and tags', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $series = Series::factory()->create();
    $author = Author::factory()->create();
    $tag = Tag::factory()->create();

    livewire(CreateArticle::class)
        ->fillForm([
            'type' => 'news', 'kicker' => 'Star Trek', 'title' => 'Neue Staffel angekündigt',
            'body' => '<p>x</p>', 'series' => [$series->id], 'authors' => [$author->id], 'tags' => [$tag->id],
            'source_name' => 'StarTrek.com', 'source_url' => 'https://www.startrek.com/news',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = Article::where('title', 'Neue Staffel angekündigt')->firstOrFail();
    expect($article->status)->toBe(PublicationStatus::Draft)
        ->and($article->created_by)->toBe($r->id)
        ->and($article->series->pluck('id')->all())->toBe([$series->id])
        ->and($article->authors->pluck('id')->all())->toBe([$author->id])
        ->and($article->tags->pluck('id')->all())->toBe([$tag->id]);
});

it('lets a redakteur create a tag inline in the article form', function () {
    actingAs(User::factory()->withRole('redakteur')->create());

    livewire(CreateArticle::class)
        ->callAction(TestAction::make('createOption')->schemaComponent('tags'), data: ['name' => 'Strange New Worlds'])
        ->assertHasNoActionErrors();

    expect(Tag::where('name', 'Strange New Worlds')->exists())->toBeTrue();
});

it('has no status or publishing fields in the article form', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    livewire(CreateArticle::class)
        ->assertFormFieldDoesNotExist('status')
        ->assertFormFieldDoesNotExist('published_at')
        ->assertFormFieldDoesNotExist('created_by');
});

it('validates the article type against the four types', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    livewire(CreateArticle::class)
        ->fillForm(['type' => 'interview', 'title' => 'X'])
        ->call('create')
        ->assertHasFormErrors(['type']);

    expect(collect(ArticleType::cases())->map->value->all())->toBe(['news', 'focus', 'review', 'special']);
});

it('offers publication actions to chefredaktion but not publish to redakteure', function () {
    $r = User::factory()->withRole('redakteur')->create();
    $article = Article::factory()->draft()->create(['created_by' => $r->id]);

    actingAs($r);
    livewire(EditArticle::class, ['record' => $article->getRouteKey()])
        ->assertActionHidden('publish')
        ->callAction('submit');
    expect($article->fresh()->status)->toBe(PublicationStatus::InReview);

    actingAs(User::factory()->withRole('chefredaktion')->create());
    livewire(EditArticle::class, ['record' => $article->getRouteKey()])->callAction('publish');
    expect($article->fresh()->status)->toBe(PublicationStatus::Published);
});

it('forbids a redakteur editing an own published article and deleting own drafts', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $published = Article::factory()->published()->create(['created_by' => $r->id]);
    $draft = Article::factory()->draft()->create(['created_by' => $r->id]);

    $this->get(ArticleResource::getUrl('edit', ['record' => $published]))->assertForbidden();
    expect($r->can('delete', $draft))->toBeFalse();
});

it('lists all articles for redakteure, sorted by published_at descending', function () {
    actingAs(User::factory()->withRole('redakteur')->create());
    $old = Article::factory()->published()->create(['published_at' => now()->subYear()]);
    $new = Article::factory()->published()->create(['published_at' => now()->subDay()]);
    $foreign = Article::factory()->draft()->create(['created_by' => User::factory()->create()->id]);

    livewire(ListArticles::class)
        ->assertCanSeeTableRecords([$new, $old], inOrder: true)
        ->assertCanSeeTableRecords([$foreign]);
});

it('filters the article list by type, status, series and author', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $series = Series::factory()->create();
    $author = Author::factory()->create();
    $review = Article::factory()->review()->published()->create();
    $news = Article::factory()->news()->draft()->create();
    $news->series()->attach($series);
    $news->authors()->attach($author);

    livewire(ListArticles::class)
        ->filterTable('type', 'review')
        ->assertCanSeeTableRecords([$review])->assertCanNotSeeTableRecords([$news])
        ->resetTableFilters()
        ->filterTable('status', 'draft')
        ->assertCanSeeTableRecords([$news])->assertCanNotSeeTableRecords([$review])
        ->resetTableFilters()
        ->filterTable('series', $series->id)
        ->assertCanSeeTableRecords([$news])->assertCanNotSeeTableRecords([$review])
        ->resetTableFilters()
        ->filterTable('authors', $author->id)
        ->assertCanSeeTableRecords([$news])->assertCanNotSeeTableRecords([$review]);
});
