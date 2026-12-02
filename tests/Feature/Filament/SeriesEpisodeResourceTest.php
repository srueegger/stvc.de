<?php

use App\Filament\Resources\Characters\CharacterResource;
use App\Filament\Resources\Characters\Pages\CreateCharacter;
use App\Filament\Resources\Characters\Pages\EditCharacter;
use App\Filament\Resources\Episodes\EpisodeResource;
use App\Filament\Resources\Episodes\Pages\CreateEpisode;
use App\Filament\Resources\Episodes\Pages\EditEpisode;
use App\Filament\Resources\Episodes\Pages\ListEpisodes;
use App\Filament\Resources\Episodes\RelationManagers\ViewershipsRelationManager;
use App\Filament\Resources\Series\Pages\CreateSeries;
use App\Filament\Resources\Series\Pages\EditSeries;
use App\Filament\Resources\Series\Pages\ListSeries;
use App\Filament\Resources\Series\RelationManagers\SeasonsRelationManager;
use App\Filament\Resources\Series\SeriesResource;
use App\Filament\Resources\Universes\UniverseResource;
use App\Models\Character;
use App\Models\Episode;
use App\Models\Season;
use App\Models\Series;
use App\Models\Universe;
use App\Models\User;
use App\Publishing\InvalidTransition;
use App\Publishing\PublicationStatus;
use App\Publishing\PublicationWorkflow;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

// --- Brief tests ----------------------------------------------------------

it('lets chefredaktion create a series', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    livewire(CreateSeries::class)->fillForm([
        'universe_id' => Universe::factory()->create()->id,
        'title' => 'The Orville', 'short_title' => 'ORV', 'type' => 'series',
    ])->call('create')->assertHasNoFormErrors();
    expect(Series::where('slug', 'the-orville')->exists())->toBeTrue();
});

it('hides series creation from redakteure', function () {
    actingAs(User::factory()->withRole('redakteur')->create());
    $this->get(SeriesResource::getUrl('create'))->assertForbidden();
});

it('does not offer publish action to redakteure', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $episode = Episode::factory()->inReview()->create(['created_by' => $r->id]);
    livewire(EditEpisode::class, ['record' => $episode->getRouteKey()])->assertActionHidden('publish');
});

it('does not offer publish in the episode list to redakteure', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $episode = Episode::factory()->inReview()->create(['created_by' => $r->id]);
    livewire(ListEpisodes::class)->assertActionHidden(TestAction::make('publish')->table($episode));
});

it('offers publication actions in the episode list to chefredaktion', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $episode = Episode::factory()->inReview()->create();

    livewire(ListEpisodes::class)
        ->assertActionVisible(TestAction::make('publish')->table($episode))
        ->callAction(TestAction::make('publish')->table($episode));

    expect($episode->fresh()->status)->toBe(PublicationStatus::Published);
});

it('rejects a rating outside 0 to 10', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    livewire(EditEpisode::class, ['record' => Episode::factory()->create()->getRouteKey()])
        ->fillForm(['rating' => 11])->call('save')->assertHasFormErrors(['rating']);
});

// --- Publication actions (ruling 1) ---------------------------------------

it('offers unschedule to chefredaktion on a scheduled episode and moves it back to draft', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $episode = Episode::factory()->create([
        'status' => PublicationStatus::Scheduled, 'published_at' => now()->addDay(),
    ]);

    livewire(EditEpisode::class, ['record' => $episode->getRouteKey()])
        ->assertActionVisible('unschedule')
        ->assertActionHidden('submit')
        ->assertActionHidden('archive')
        ->callAction('unschedule')
        ->assertNotified();

    expect($episode->fresh()->status)->toBe(PublicationStatus::Draft)
        ->and($episode->fresh()->published_at)->toBeNull();
});

it('publishes immediately or schedules with a future date', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $now = Episode::factory()->inReview()->create();
    $later = Episode::factory()->draft()->create();

    livewire(EditEpisode::class, ['record' => $now->getRouteKey()])
        ->assertActionVisible('reject')
        ->callAction('publish');
    livewire(EditEpisode::class, ['record' => $later->getRouteKey()])
        ->callAction('publish', data: ['published_at' => now()->addDays(3)->startOfMinute()->toDateTimeString()]);

    expect($now->fresh()->status)->toBe(PublicationStatus::Published)
        ->and($later->fresh()->status)->toBe(PublicationStatus::Scheduled);
});

it('lets chefredaktion reject and archive', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $review = Episode::factory()->inReview()->create();
    $live = Episode::factory()->published()->create();

    livewire(EditEpisode::class, ['record' => $review->getRouteKey()])->callAction('reject');
    livewire(EditEpisode::class, ['record' => $live->getRouteKey()])
        ->assertActionHidden('publish')
        ->callAction('archive');

    expect($review->fresh()->status)->toBe(PublicationStatus::Draft)
        ->and($live->fresh()->status)->toBe(PublicationStatus::Archived);
});

it('lets a redakteur submit an own draft but offers no editor actions', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $episode = Episode::factory()->draft()->create(['created_by' => $r->id]);

    livewire(EditEpisode::class, ['record' => $episode->getRouteKey()])
        ->assertActionHidden('publish')
        ->assertActionHidden('reject')
        ->assertActionHidden('archive')
        ->assertActionHidden('unschedule')
        ->assertActionHidden('delete')
        ->callAction('submit')
        ->assertNoRedirect();

    expect($episode->fresh()->status)->toBe(PublicationStatus::InReview);
});

it('catches an invalid transition and shows a danger notification', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $episode = Episode::factory()->draft()->create();

    // Simulates a concurrent change: visibility still allows it, the locked re-read refuses.
    $this->partialMock(PublicationWorkflow::class)
        ->shouldReceive('submit')
        ->andThrow(new InvalidTransition('Aktion "submit" ist im Status "Archiviert" nicht möglich.'));

    livewire(EditEpisode::class, ['record' => $episode->getRouteKey()])
        ->callAction('submit')
        ->assertNotified(
            Notification::make()->danger()->title('Aktion nicht möglich')
                ->body('Aktion "submit" ist im Status "Archiviert" nicht möglich.'),
        );

    expect($episode->fresh()->status)->toBe(PublicationStatus::Draft);
});

it('shows the status label on the edit page and in the list', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $episode = Episode::factory()->inReview()->create();

    livewire(EditEpisode::class, ['record' => $episode->getRouteKey()])->assertSee('Zur Prüfung');
    livewire(ListEpisodes::class)->assertCanSeeTableRecords([$episode])->assertSee('Zur Prüfung');
});

it('keeps publishing columns out of the episode form', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());

    livewire(EditEpisode::class, ['record' => Episode::factory()->create()->getRouteKey()])
        ->assertFormFieldDoesNotExist('status')
        ->assertFormFieldDoesNotExist('published_at')
        ->assertFormFieldDoesNotExist('created_by');
});

// --- Episode form: seasons belong to the chosen series (ruling 2) ---------

it('offers only seasons of the selected series', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $series = Series::factory()->create();
    $own = Season::factory()->create(['series_id' => $series->id, 'number' => 1]);
    Season::factory()->create(['number' => 1]);

    livewire(CreateEpisode::class)
        ->fillForm(['series_id' => $series->id])
        ->assertFormFieldExists('season_id', fn (Select $field) => array_keys($field->getOptions()) === [$own->id]);
});

it('rejects a season that belongs to another series', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $series = Series::factory()->create();
    $foreign = Season::factory()->create();

    livewire(CreateEpisode::class)->fillForm([
        'series_id' => $series->id,
        'season_id' => $foreign->id,
        'number_overall' => 1,
        'title' => 'Fremde Staffel',
    ])->call('create')->assertHasFormErrors(['season_id']);

    expect(Episode::count())->toBe(0);
});

it('lets a redakteur create an episode as own draft', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $series = Series::factory()->create();
    $season = Season::factory()->create(['series_id' => $series->id]);

    livewire(CreateEpisode::class)->fillForm([
        'series_id' => $series->id,
        'season_id' => $season->id,
        'number_in_season' => 1,
        'number_overall' => 1,
        'title' => 'Encounter at Farpoint',
        'rating' => 7.5,
    ])->call('create')->assertHasNoFormErrors();

    $episode = Episode::firstOrFail();
    expect($episode->created_by)->toBe($r->id)
        ->and($episode->status)->toBe(PublicationStatus::Draft)
        ->and($episode->rating)->toBe('7.5');
});

it('rejects ratings that are not in half steps', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    livewire(EditEpisode::class, ['record' => Episode::factory()->create()->getRouteKey()])
        ->fillForm(['rating' => 7.3])->call('save')->assertHasFormErrors(['rating']);
});

// --- Rights (ruling 5) ----------------------------------------------------

it('forbids a redakteur editing someone else\'s episode', function () {
    actingAs(User::factory()->withRole('redakteur')->create());
    $episode = Episode::factory()->draft()->create(['created_by' => User::factory()->create()->id]);

    $this->get(EpisodeResource::getUrl('edit', ['record' => $episode]))->assertForbidden();
});

it('forbids a redakteur editing an own episode once it is scheduled, published or archived', function (string $status) {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $episode = Episode::factory()->create([
        'created_by' => $r->id,
        'status' => PublicationStatus::from($status),
        'published_at' => $status === 'scheduled' ? now()->addDay() : now(),
    ]);

    $this->get(EpisodeResource::getUrl('edit', ['record' => $episode]))->assertForbidden();
})->with(['scheduled', 'published', 'archived']);

it('lets a redakteur open and save an own episode in review', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $episode = Episode::factory()->inReview()->create(['created_by' => $r->id]);

    $this->get(EpisodeResource::getUrl('edit', ['record' => $episode]))->assertOk();
    livewire(EditEpisode::class, ['record' => $episode->getRouteKey()])
        ->fillForm(['title' => 'Überarbeiteter Titel'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($episode->fresh()->title)->toBe('Überarbeiteter Titel')
        ->and($episode->fresh()->status)->toBe(PublicationStatus::InReview);
});

it('forbids a redakteur editing someone else\'s episode in review', function () {
    actingAs(User::factory()->withRole('redakteur')->create());
    $episode = Episode::factory()->inReview()->create(['created_by' => User::factory()->create()->id]);

    $this->get(EpisodeResource::getUrl('edit', ['record' => $episode]))->assertForbidden();
});

it('lets a redakteur open and save an own character in review', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $character = Character::factory()->inReview()->create(['created_by' => $r->id]);

    $this->get(CharacterResource::getUrl('edit', ['record' => $character]))->assertOk();
    livewire(EditCharacter::class, ['record' => $character->getRouteKey()])
        ->fillForm(['name' => 'Kathryn Janeway'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($character->fresh()->name)->toBe('Kathryn Janeway');
});

it('forbids a redakteur editing an own published character', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $character = Character::factory()->published()->create(['created_by' => $r->id]);

    $this->get(CharacterResource::getUrl('edit', ['record' => $character]))->assertForbidden();
});

it('lets a redakteur edit an own draft and view all lists', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);
    $episode = Episode::factory()->draft()->create(['created_by' => $r->id]);

    $this->get(EpisodeResource::getUrl('edit', ['record' => $episode]))->assertOk();
    $this->get(EpisodeResource::getUrl('index'))->assertOk();
    $this->get(SeriesResource::getUrl('index'))->assertOk();
    $this->get(UniverseResource::getUrl('index'))->assertOk();
    $this->get(CharacterResource::getUrl('index'))->assertOk();
});

it('forbids a redakteur changing series and universes', function () {
    actingAs(User::factory()->withRole('redakteur')->create());

    $this->get(SeriesResource::getUrl('edit', ['record' => Series::factory()->create()]))->assertForbidden();
    $this->get(UniverseResource::getUrl('create'))->assertForbidden();
    $this->get(UniverseResource::getUrl('edit', ['record' => Universe::factory()->create()]))->assertForbidden();
});

it('lets a redakteur create a character but not edit others\' characters', function () {
    $r = User::factory()->withRole('redakteur')->create();
    actingAs($r);

    livewire(CreateCharacter::class)->fillForm(['name' => 'Jean-Luc Picard'])
        ->call('create')->assertHasNoFormErrors();

    expect(Character::firstOrFail()->created_by)->toBe($r->id);

    $foreign = Character::factory()->draft()->create(['created_by' => User::factory()->create()->id]);
    $this->get(CharacterResource::getUrl('edit', ['record' => $foreign]))->assertForbidden();
});

it('denies delete to redakteure and allows it to chefredaktion', function () {
    $r = User::factory()->withRole('redakteur')->create();
    $chef = User::factory()->withRole('chefredaktion')->create();
    $episode = Episode::factory()->draft()->create(['created_by' => $r->id]);

    expect($r->can('delete', $episode))->toBeFalse()
        ->and($chef->can('delete', $episode))->toBeTrue()
        ->and($r->can('delete', Series::factory()->create()))->toBeFalse()
        ->and($chef->can('update', Universe::factory()->create()))->toBeTrue();
});

it('gives admins full access', function () {
    actingAs(User::factory()->withRole('admin')->create());
    $episode = Episode::factory()->published()->create();

    $this->get(EpisodeResource::getUrl('edit', ['record' => $episode]))->assertOk();
    $this->get(SeriesResource::getUrl('create'))->assertOk();
});

it('renders all series, episode, character and universe pages for chefredaktion', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $episode = Episode::factory()->published()->create();
    $episode->viewerships()->create(['market' => 'de', 'viewers' => 1200000]);
    $character = Character::factory()->create();
    $character->series()->attach($episode->series_id);

    foreach ([UniverseResource::class, SeriesResource::class, EpisodeResource::class, CharacterResource::class] as $resource) {
        $this->get($resource::getUrl('index'))->assertOk();
        $this->get($resource::getUrl('create'))->assertOk();
    }

    $this->get(UniverseResource::getUrl('edit', ['record' => $episode->series->universe]))->assertOk();
    $this->get(SeriesResource::getUrl('edit', ['record' => $episode->series]))->assertOk();
    $this->get(EpisodeResource::getUrl('edit', ['record' => $episode]))->assertOk();
    $this->get(CharacterResource::getUrl('edit', ['record' => $character]))->assertOk();
});

it('manages seasons and viewerships through the relation managers', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $episode = Episode::factory()->create();

    livewire(SeasonsRelationManager::class, ['ownerRecord' => $episode->series, 'pageClass' => EditSeries::class])
        ->callAction(TestAction::make('create')->table(), data: ['number' => 42, 'title' => 'Neue Staffel'])
        ->assertHasNoFormErrors();
    livewire(ViewershipsRelationManager::class, ['ownerRecord' => $episode, 'pageClass' => EditEpisode::class])
        ->callAction(TestAction::make('create')->table(), data: ['market' => 'us', 'viewers' => 5000000])
        ->assertHasNoFormErrors();

    expect($episode->series->seasons()->where('number', 42)->exists())->toBeTrue()
        ->and($episode->viewerships()->where('market', 'us')->exists())->toBeTrue();
});

it('makes the viewership relation manager read-only for users who cannot edit the episode', function () {
    actingAs(User::factory()->withRole('redakteur')->create());
    $episode = Episode::factory()->published()->create();

    livewire(ViewershipsRelationManager::class, ['ownerRecord' => $episode, 'pageClass' => EditEpisode::class])
        ->assertActionHidden(TestAction::make('create')->table());
});

it('filters the episode list by series, season and status', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $draft = Episode::factory()->draft()->create();
    $live = Episode::factory()->published()->create();

    livewire(ListEpisodes::class)
        ->filterTable('status', 'draft')
        ->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$live])
        ->resetTableFilters()
        ->filterTable('series_id', $live->series_id)
        ->assertCanSeeTableRecords([$live])->assertCanNotSeeTableRecords([$draft])
        ->resetTableFilters()
        ->filterTable('season_id', $draft->season_id)
        ->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$live]);
});

it('shows episode and season counts in the series list', function () {
    actingAs(User::factory()->withRole('chefredaktion')->create());
    $series = Series::factory()->create();
    $seasons = Season::factory()->count(2)->create(['series_id' => $series->id]);
    Episode::factory()->count(3)->create(['series_id' => $series->id, 'season_id' => $seasons[0]->id]);

    livewire(ListSeries::class)
        ->assertTableColumnStateSet('episodes_count', 3, $series)
        ->assertTableColumnStateSet('seasons_count', 2, $series);
});
