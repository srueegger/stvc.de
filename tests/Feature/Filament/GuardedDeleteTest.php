<?php

use App\Filament\Resources\ArchiveSections\Pages\EditArchiveSection;
use App\Filament\Resources\ArchiveSections\Pages\ListArchiveSections;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Redirects\Pages\CreateRedirect;
use App\Filament\Resources\Universes\Pages\EditUniverse;
use App\Filament\Resources\Universes\Pages\ListUniverses;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Models\Series;
use App\Models\Universe;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\QueryException;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(fn () => actingAs(User::factory()->withRole('admin')->create()));

it('restricts deleting a universe that still has series at DB level', function () {
    $series = Series::factory()->create();

    expect(fn () => $series->universe->delete())->toThrow(QueryException::class);
    expect(Series::find($series->id))->not->toBeNull();
});

it('restricts deleting an archive section that still has pages at DB level', function () {
    $page = ArchivePage::factory()->create();

    expect(fn () => $page->section->delete())->toThrow(QueryException::class);
    expect(ArchivePage::find($page->id))->not->toBeNull();
});

it('hides the universe delete action while series exist and works when empty', function () {
    $full = Series::factory()->create()->universe;
    $empty = Universe::factory()->create();

    livewire(EditUniverse::class, ['record' => $full->getRouteKey()])->assertActionHidden('delete');
    livewire(ListUniverses::class)->assertActionHidden(TestAction::make('delete')->table($full));

    livewire(EditUniverse::class, ['record' => $empty->getRouteKey()])->callAction('delete');
    expect(Universe::find($empty->id))->toBeNull()->and(Universe::find($full->id))->not->toBeNull();
});

it('bulk delete keeps universes with series and removes empty ones', function () {
    $full = Series::factory()->create()->universe;
    $empty = Universe::factory()->create();

    livewire(ListUniverses::class)
        ->selectTableRecords([$full->id, $empty->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified('Bitte zuerst die zugehörigen Inhalte entfernen.');

    expect(Universe::find($full->id))->not->toBeNull()->and(Universe::find($empty->id))->toBeNull()
        ->and(Series::count())->toBe(1);
});

it('hides the archive section delete action while pages exist and works when empty', function () {
    $full = ArchivePage::factory()->create()->section;
    $empty = ArchiveSection::factory()->create();

    livewire(EditArchiveSection::class, ['record' => $full->getRouteKey()])->assertActionHidden('delete');
    livewire(ListArchiveSections::class)->assertActionHidden(TestAction::make('delete')->table($full));

    livewire(EditArchiveSection::class, ['record' => $empty->getRouteKey()])->callAction('delete');
    expect(ArchiveSection::find($empty->id))->toBeNull()->and(ArchiveSection::find($full->id))->not->toBeNull();
});

it('only accepts http(s) article source urls', function (string $url, bool $valid) {
    $series = Series::factory()->create();
    $data = ['type' => 'news', 'kicker' => 'K', 'title' => 'T', 'body' => '<p>x</p>', 'series' => [$series->id], 'source_url' => $url];

    $t = livewire(CreateArticle::class)->fillForm($data)->call('create');
    $valid ? $t->assertHasNoFormErrors() : $t->assertHasFormErrors(['source_url']);
})->with([
    'data' => ['data:text/html,x', false],
    'javascript' => ['javascript:alert(1)', false],
    'https' => ['https://example.com', true],
]);

it('rejects protocol-relative redirect targets', function (string $to, bool $valid) {
    $t = livewire(CreateRedirect::class)
        ->fillForm(['from_path' => '/alt', 'to_url' => $to, 'status_code' => 301])->call('create');
    $valid ? $t->assertHasNoFormErrors() : $t->assertHasFormErrors(['to_url']);
})->with([
    'protocol-relative' => ['//evil.example', false],
    'path' => ['/magazin/news', true],
    'https' => ['https://example.com/x', true],
]);
