<?php

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Models\Page;
use App\Models\User;
use Database\Seeders\StructureSeeder;
use Filament\Actions\Testing\TestAction;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

it('allows only editors', function () {
    actingAs(User::factory()->withRole('redakteur')->create());
    $this->get(PageResource::getUrl('index'))->assertForbidden();

    actingAs(User::factory()->withRole('chefredaktion')->create());
    $this->get(PageResource::getUrl('index'))->assertOk();
});

it('rejects reserved and malformed slugs', function (string $slug) {
    actingAs(User::factory()->withRole('admin')->create());

    livewire(CreatePage::class)
        ->fillForm(['title' => 'Test', 'slug' => $slug, 'sort' => 0])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    expect(Page::count())->toBe(0);
})->with(['serien', 'Impressum', 'a/b']);

it('rejects a taken slug', function () {
    actingAs(User::factory()->withRole('admin')->create());
    Page::factory()->create(['slug' => 'kontakt']);

    livewire(CreatePage::class)
        ->fillForm(['title' => 'Kontakt', 'slug' => 'kontakt', 'sort' => 0])
        ->call('create')
        ->assertHasFormErrors(['slug']);
});

it('sanitizes the body', function () {
    actingAs(User::factory()->withRole('admin')->create());

    livewire(CreatePage::class)
        ->fillForm(['title' => 'Test', 'slug' => 'test', 'body' => '<p>Hallo</p><script>alert(1)</script>', 'sort' => 0])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Page::firstOrFail()->body)->toContain('Hallo')->not->toContain('<script');
});

it('locks the slug of system pages', function (string $slug) {
    actingAs(User::factory()->withRole('admin')->create());
    $page = Page::factory()->create(['slug' => $slug, 'title' => 'Systemseite']);

    livewire(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertFormFieldDisabled('slug')
        ->fillForm(['title' => 'Neuer Titel', 'slug' => 'umbenannt'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($page->fresh())->slug->toBe($slug)->title->toBe('Neuer Titel');
})->with(['impressum', 'datenschutz', 'kontakt', 'community']);

it('cannot delete system pages', function (string $slug) {
    actingAs(User::factory()->withRole('admin')->create());
    $page = Page::factory()->create(['slug' => $slug]);

    livewire(EditPage::class, ['record' => $page->getRouteKey()])->assertActionHidden('delete');
    livewire(ListPages::class)
        ->selectTableRecords([$page->id])
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(Page::find($page->id))->not->toBeNull()
        ->and(auth()->user()->can('delete', $page))->toBeFalse();
})->with(['impressum', 'datenschutz', 'kontakt', 'community']);

it('keeps other pages free to rename and delete', function () {
    actingAs(User::factory()->withRole('admin')->create());
    $page = Page::factory()->create(['slug' => 'aktion']);
    $other = Page::factory()->create(['slug' => 'weg']);

    livewire(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertFormFieldEnabled('slug')
        ->fillForm(['slug' => 'aktion-neu'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($page->fresh()->slug)->toBe('aktion-neu');

    livewire(ListPages::class)
        ->selectTableRecords([$other->id])
        ->callAction(TestAction::make('delete')->table()->bulk());
    expect(Page::find($other->id))->toBeNull();

    livewire(EditPage::class, ['record' => $page->getRouteKey()])->callAction('delete');
    expect(Page::find($page->id))->toBeNull();
});

it('lists exactly the pages of the StructureSeeder as system pages', function () {
    (new StructureSeeder)->run();

    expect(Page::query()->orderBy('slug')->pluck('slug')->all())->toBe(collect(Page::SYSTEM_SLUGS)->sort()->values()->all());
});
