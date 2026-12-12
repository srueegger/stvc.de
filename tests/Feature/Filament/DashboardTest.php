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

it('shows scheduled items and recent changes to redakteure', function () {
    actingAs(User::factory()->withRole('redakteur')->create());
    Article::factory()->create(['title' => 'Redakteursplan', 'status' => PublicationStatus::Scheduled, 'published_at' => now()->addDay()]);

    $this->get('/admin')->assertOk()
        ->assertSee('Geplant')
        ->assertSee('Redakteursplan')
        ->assertSee('Letzte Änderungen')
        ->assertDontSee('Zur Prüfung');
});

it('does not list published items under review', function () {
    actingAs(User::factory()->withRole('admin')->create());
    Article::factory()->published()->create(['title' => 'Schon veroeffentlicht']);

    livewire(InReviewWidget::class)->assertDontSee('Schon veroeffentlicht');
});

it('limits recent changes to 20 entries', function () {
    actingAs(User::factory()->withRole('admin')->create());
    $article = Article::factory()->draft()->create();
    foreach (range(1, 25) as $i) {
        activity()->performedOn($article)->log("Eintrag {$i}");
    }

    livewire(RecentChangesWidget::class)
        ->assertViewHas('entries', fn ($entries) => $entries->count() === 20);
});

it('shows member administration entries to admins only', function () {
    $admin = User::factory()->withRole('admin')->create();
    $member = User::factory()->create(['name' => 'Verwaltetes Mitglied']);
    activity('members')->performedOn($member)->causedBy($admin)->log('roles-changed');
    $article = Article::factory()->draft()->create(['title' => 'Redaktioneller Eintrag']);
    activity()->performedOn($article)->log('updated');

    actingAs(User::factory()->withRole('redakteur')->create());
    livewire(RecentChangesWidget::class)
        ->assertSee('Redaktioneller Eintrag')
        ->assertDontSee('Verwaltetes Mitglied')
        ->assertDontSee('roles-changed')
        ->assertViewHas('entries', fn ($entries) => $entries->count() === 1);

    actingAs($admin);
    livewire(RecentChangesWidget::class)
        ->assertSee('Verwaltetes Mitglied')
        ->assertViewHas('entries', fn ($entries) => $entries->count() === 2);
});
