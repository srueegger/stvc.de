<?php

use App\Filament\Resources\ArchivePages\ArchivePageResource;
use App\Filament\Resources\ArchivePages\Pages\CreateArchivePage;
use App\Filament\Resources\ArchivePages\Pages\EditArchivePage;
use App\Filament\Resources\ArchiveSections\ArchiveSectionResource;
use App\Filament\Resources\ArchiveSections\Pages\CreateArchiveSection;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\ArticleSeries\ArticleSeriesResource;
use App\Filament\Resources\ArticleSeries\Pages\CreateArticleSeries;
use App\Filament\Resources\Authors\AuthorResource;
use App\Filament\Resources\Authors\Pages\EditAuthor;
use App\Filament\Resources\Authors\Pages\ViewAuthor;
use App\Filament\Resources\Comments\CommentResource;
use App\Filament\Resources\Comments\Pages\ListComments;
use App\Filament\Resources\Redirects\Pages\CreateRedirect;
use App\Filament\Resources\Redirects\Pages\EditRedirect;
use App\Filament\Resources\Redirects\RedirectResource;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Filament\Resources\Tags\TagResource;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\Author;
use App\Models\Comment;
use App\Models\Redirect;
use App\Models\Tag;
use App\Models\User;
use App\Publishing\PublicationStatus;
use Filament\Actions\Testing\TestAction;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

// --- Redirects (brief + ruling 2) -----------------------------------------

it('stores from_path normalized from the redirect form', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    livewire(CreateRedirect::class)
        ->fillForm(['from_path' => 'https://www.stvc.de/News/Detail.php?id=5&a=1', 'to_url' => '/magazin/news', 'status_code' => 301])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Redirect::first()->from_path)->toBe(Redirect::normalizePath('https://www.stvc.de/News/Detail.php?id=5&a=1'))
        ->and(Redirect::first()->from_path)->toBe('/news/detail.php?a=1&id=5');
});

it('forbids redakteure the redirect resource', function () {
    actingAs(User::factory()->withRole('redakteur')->create());

    $this->get(RedirectResource::getUrl('index'))->assertForbidden();
    $this->get(RedirectResource::getUrl('create'))->assertForbidden();
    $this->get(RedirectResource::getUrl('edit', ['record' => Redirect::factory()->create()]))->assertForbidden();
});

it('only allows status codes 301 and 302', function () {
    actingAs(User::factory()->withRole('admin')->create());

    livewire(CreateRedirect::class)
        ->fillForm(['from_path' => '/a', 'to_url' => '/b', 'status_code' => 307])
        ->call('create')
        ->assertHasFormErrors(['status_code']);

    livewire(CreateRedirect::class)
        ->fillForm(['from_path' => '/a', 'to_url' => '/b', 'status_code' => 302])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Redirect::first()->status_code)->toBe(302);
});

it('shows the normalized from_path after saving', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $redirect = Redirect::factory()->create();

    livewire(EditRedirect::class, ['record' => $redirect->getRouteKey()])
        ->fillForm(['from_path' => '/Alt/Seite.PHP/?b=2&a=1'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSchemaStateSet(['from_path' => '/alt/seite.php?a=1&b=2']);
});

it('rejects a duplicate from_path after normalization', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    Redirect::factory()->create(['from_path' => '/alt/seite.php']);

    livewire(CreateRedirect::class)
        ->fillForm(['from_path' => '/ALT/Seite.php/', 'to_url' => '/neu', 'status_code' => 301])
        ->call('create')
        ->assertHasFormErrors(['from_path']);
});

it('rejects a redirect whose target is its own source', function (string $from, string $to) {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    livewire(CreateRedirect::class)
        ->fillForm(['from_path' => $from, 'to_url' => $to, 'status_code' => 301])
        ->call('create')
        ->assertHasFormErrors(['to_url']);

    expect(Redirect::count())->toBe(0);
})->with([
    ['/a', '/a'],
    ['/Alt/Seite.php/', '/alt/seite.php'],
    ['/a?b=2&c=1', '/A?c=1&b=2'],
    ['/a', '/a#oben'],
]);

it('rejects a loop when editing a redirect', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $redirect = Redirect::factory()->create(['from_path' => '/alt.php', 'to_url' => '/serien']);

    livewire(EditRedirect::class, ['record' => $redirect->getRouteKey()])
        ->fillForm(['to_url' => '/ALT.php'])
        ->call('save')
        ->assertHasFormErrors(['to_url']);

    expect($redirect->fresh()->to_url)->toBe('/serien');
});

it('rejects a full url of this site that points back to the source', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    livewire(CreateRedirect::class)
        ->fillForm(['from_path' => '/a', 'to_url' => url('/A/'), 'status_code' => 301])
        ->call('create')
        ->assertHasFormErrors(['to_url']);
});

it('allows a target on another host with the same path', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    livewire(CreateRedirect::class)
        ->fillForm(['from_path' => '/forum', 'to_url' => 'https://alt.example.org/forum', 'status_code' => 301])
        ->call('create')
        ->assertHasNoFormErrors();
});

it('rejects redirect targets that are neither http(s) URLs nor absolute paths', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    livewire(CreateRedirect::class)
        ->fillForm(['from_path' => '/a', 'to_url' => 'javascript:alert(1)', 'status_code' => 301])
        ->call('create')
        ->assertHasFormErrors(['to_url']);
});

it('validates redirect targets with Redirect::TARGET_PATTERN', function (string $target, bool $valid) {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    $form = livewire(CreateRedirect::class)
        ->fillForm(['from_path' => '/a', 'to_url' => $target, 'status_code' => 301])
        ->call('create');

    $valid ? $form->assertHasNoFormErrors() : $form->assertHasFormErrors(['to_url']);
    expect(Redirect::isSafeTarget($target))->toBe($valid);
})->with([
    ['/\\evil.example', false],
    ['//evil.example', false],
    ["/x\n", false],
    ['/serien', true],
    ['https://alt.stvc.de/forum', true],
]);

// --- Comments (ruling 2 + 5) ----------------------------------------------

it('forbids redakteure the comment resource', function () {
    actingAs(User::factory()->withRole('redakteur')->create());

    $this->get(CommentResource::getUrl('index'))->assertForbidden();
});

it('lists and filters comments by imported and hidden', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $imported = Comment::factory()->imported()->create();
    $hidden = Comment::factory()->create(['is_hidden' => true]);
    $plain = Comment::factory()->create();

    livewire(ListComments::class)
        ->assertCanSeeTableRecords([$imported, $hidden, $plain])
        ->filterTable('is_imported', true)
        ->assertCanSeeTableRecords([$imported])->assertCanNotSeeTableRecords([$hidden, $plain])
        ->resetTableFilters()
        ->filterTable('is_hidden', true)
        ->assertCanSeeTableRecords([$hidden])->assertCanNotSeeTableRecords([$imported, $plain]);
});

it('toggles is_hidden on a comment', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $comment = Comment::factory()->create();

    livewire(ListComments::class)
        ->call('updateTableColumnState', 'is_hidden', (string) $comment->getKey(), true);

    expect($comment->fresh()->is_hidden)->toBeTrue();
});

it('soft deletes and restores comments', function () {
    actingAs(User::factory()->withRole('admin')->create());
    $comment = Comment::factory()->create();

    livewire(ListComments::class)->callAction(TestAction::make('delete')->table($comment));
    expect($comment->fresh()->trashed())->toBeTrue();

    livewire(ListComments::class)
        ->assertCanNotSeeTableRecords([$comment])
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$comment])
        ->callAction(TestAction::make('restore')->table($comment));
    expect($comment->fresh()->trashed())->toBeFalse();
});

it('offers no creation or body editing for comments', function () {
    $chef = User::factory()->withRole('chefredaktion')->create();
    actingAs($chef);

    expect(CommentResource::hasPage('create'))->toBeFalse()
        ->and(CommentResource::hasPage('edit'))->toBeFalse()
        ->and($chef->can('create', Comment::class))->toBeFalse();

    livewire(ListComments::class)->assertActionDoesNotExist('create');
});

// --- Tags (ruling 3) ------------------------------------------------------

it('lets redakteure view tags but not create, edit or delete them in the resource', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $tag = Tag::factory()->create();

    $this->get(TagResource::getUrl('index'))->assertOk();
    $this->get(TagResource::getUrl('create'))->assertForbidden();
    $this->get(TagResource::getUrl('edit', ['record' => $tag]))->assertForbidden();
    expect($r->can('delete', $tag))->toBeFalse();
    livewire(ListTags::class)->assertActionHidden(TestAction::make('edit')->table($tag));
});

it('lets chefredaktion manage tags', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    $this->get(TagResource::getUrl('create'))->assertOk();
    $this->get(TagResource::getUrl('edit', ['record' => Tag::factory()->create()]))->assertOk();
});

// --- Authors (ruling 4) ---------------------------------------------------

it('shows authors to redakteure read-only without the profile flags', function () {
    actingAs(User::factory()->withRole('redakteur')->create());
    $author = Author::factory()->create();

    $this->get(AuthorResource::getUrl('index'))->assertOk();
    $this->get(AuthorResource::getUrl('create'))->assertForbidden();
    $this->get(AuthorResource::getUrl('edit', ['record' => $author]))->assertForbidden();

    livewire(ViewAuthor::class, ['record' => $author->getRouteKey()])
        ->assertSchemaComponentHidden('is_public_profile')
        ->assertSchemaComponentHidden('is_anonymized');
});

it('lets chefredaktion set the author profile flags', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $author = Author::factory()->create();

    livewire(EditAuthor::class, ['record' => $author->getRouteKey()])
        ->assertSchemaComponentVisible('is_public_profile')
        ->fillForm(['is_public_profile' => true, 'is_anonymized' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($author->fresh())
        ->is_public_profile->toBeTrue()
        ->is_anonymized->toBeTrue();
});

it('sanitizes the author bio from the form', function () {
    actingAs(User::factory()->withRole('admin')->create());
    $author = Author::factory()->create();

    livewire(EditAuthor::class, ['record' => $author->getRouteKey()])
        ->fillForm(['bio' => '<p onclick="x()">Trekkie</p>'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($author->fresh()->bio)->toBe('<p>Trekkie</p>');
});

// --- Archive --------------------------------------------------------------

it('lets a redakteur create and edit own archive pages, but not others', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $section = ArchiveSection::factory()->create();

    livewire(CreateArchivePage::class)
        ->fillForm(['archive_section_id' => $section->id, 'title' => 'Die Borg', 'body' => '<p>Widerstand</p><script>x</script>', 'sort' => 0])
        ->call('create')
        ->assertHasNoFormErrors();

    $page = ArchivePage::where('title', 'Die Borg')->firstOrFail();
    expect($page->created_by)->toBe($r->id)
        ->and($page->status)->toBe(PublicationStatus::Draft)
        ->and($page->body)->not->toContain('<script');

    $this->get(ArchivePageResource::getUrl('edit', ['record' => $page]))->assertOk();
    $foreign = ArchivePage::factory()->draft()->create(['created_by' => User::factory()->create()->id]);
    $this->get(ArchivePageResource::getUrl('edit', ['record' => $foreign]))->assertForbidden();
});

it('offers publication actions on archive pages to chefredaktion', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $page = ArchivePage::factory()->inReview()->create();

    livewire(EditArchivePage::class, ['record' => $page->getRouteKey()])->callAction('publish');

    expect($page->fresh()->status)->toBe(PublicationStatus::Published);
});

it('keeps archive sections and article series as editor master data', function () {
    actingAs(User::factory()->withRole('redakteur')->create());

    $this->get(ArchiveSectionResource::getUrl('index'))->assertOk();
    $this->get(ArchiveSectionResource::getUrl('create'))->assertForbidden();
    $this->get(ArticleSeriesResource::getUrl('index'))->assertOk();
    $this->get(ArticleSeriesResource::getUrl('create'))->assertForbidden();
});

it('lets chefredaktion create archive sections and article series', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    livewire(CreateArchiveSection::class)
        ->fillForm(['title' => 'Raumschiffe', 'sort' => 1])
        ->call('create')->assertHasNoFormErrors();
    livewire(CreateArticleSeries::class)
        ->fillForm(['title' => 'Trek-Geschichte', 'description' => '<p>Teil <b>eins</b></p><iframe src="x"></iframe>'])
        ->call('create')->assertHasNoFormErrors();

    expect(ArchiveSection::where('slug', 'raumschiffe')->exists())->toBeTrue()
        ->and(ArticleSeries::first()->description)->not->toContain('iframe');
});

// --- Smoke: every page renders for chefredaktion ---------------------------

it('renders all new resource pages for chefredaktion', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $urls = [
        ArticleResource::getUrl('index'),
        ArticleResource::getUrl('create'),
        ArticleResource::getUrl('edit', ['record' => Article::factory()->review()->create()]),
        ArticleSeriesResource::getUrl('index'),
        ArticleSeriesResource::getUrl('edit', ['record' => ArticleSeries::factory()->create()]),
        AuthorResource::getUrl('index'),
        AuthorResource::getUrl('create'),
        TagResource::getUrl('index'),
        ArchiveSectionResource::getUrl('index'),
        ArchiveSectionResource::getUrl('edit', ['record' => ArchiveSection::factory()->create()]),
        ArchivePageResource::getUrl('index'),
        ArchivePageResource::getUrl('create'),
        ArchivePageResource::getUrl('edit', ['record' => ArchivePage::factory()->create()]),
        RedirectResource::getUrl('index'),
        RedirectResource::getUrl('create'),
        CommentResource::getUrl('index'),
    ];

    foreach ($urls as $url) {
        $this->get($url)->assertOk();
    }
});
