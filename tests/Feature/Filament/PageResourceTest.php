<?php

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Models\Page;
use App\Models\User;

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
