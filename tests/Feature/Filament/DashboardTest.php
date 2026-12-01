<?php

use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Widgets\InReviewWidget;
use App\Filament\Widgets\RecentChangesWidget;
use App\Filament\Widgets\ScheduledWidget;
use App\Models\Article;
use App\Models\Character;
use App\Models\User;
use App\Publishing\PublicationStatus;
use App\Publishing\PublicationWorkflow;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

it('shows submitted items to the chefredaktion with an edit link', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $article = Article::factory()->inReview()->create(['title' => 'Eingereichter Artikel']);
    Character::factory()->inReview()->create(['name' => 'Eingereichte Figur']);
    Article::factory()->draft()->create(['title' => 'Nur Entwurf']);

    expect(InReviewWidget::canView())->toBeTrue();

    livewire(InReviewWidget::class)
        ->assertSee('Eingereichter Artikel')
        ->assertSee('Eingereichte Figur')
        ->assertDontSee('Nur Entwurf')
        ->assertSee(ArticleResource::getUrl('edit', ['record' => $article]), escape: false);
});

it('hides the review widget from redakteure', function () {
    actingAs(User::factory()->withRole('redakteur')->create());

    expect(InReviewWidget::canView())->toBeFalse();
});

it('lists scheduled items for every team role, soonest first', function (string $role) {
    actingAs(User::factory()->withRole($role)->create());
    Article::factory()->create(['title' => 'Spaeter Beitrag', 'status' => PublicationStatus::Scheduled, 'published_at' => now()->addDays(3)]);
    Article::factory()->create(['title' => 'Frueher Beitrag', 'status' => PublicationStatus::Scheduled, 'published_at' => now()->addDay()]);

    expect(ScheduledWidget::canView())->toBeTrue();

    livewire(ScheduledWidget::class)->assertSeeInOrder(['Frueher Beitrag', 'Spaeter Beitrag']);
})->with(['admin', 'chefredaktion', 'redakteur']);

it('shows the latest activity entries', function () {
    $editor = User::factory()->withRole('chefredaktion')->create();
    actingAs($editor);
    $article = Article::factory()->inReview()->create(['title' => 'Aktiver Artikel']);
    app(PublicationWorkflow::class)->publish($article, $editor);

    livewire(RecentChangesWidget::class)
        ->assertSee('Aktiver Artikel')
        ->assertSee($editor->name);
});

it('renders the dashboard with the new widgets only', function () {
    actingAs(User::factory()->withRole('admin')->create());

    $this->get('/admin')->assertOk()
        ->assertSee('Zur Prüfung')
        ->assertSee('Geplant')
        ->assertSee('Letzte Änderungen')
        ->assertDontSee('Filament v');
});
