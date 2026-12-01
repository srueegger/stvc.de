<?php

use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\User;
use App\Publishing\InvalidTransition;
use App\Publishing\PublicationStatus;
use App\Publishing\PublicationWorkflow;
use Spatie\Activitylog\Models\Activity;

it('lets a redakteur submit but not publish', function () {
    $r = User::factory()->withRole('redakteur')->create();
    $a = Article::factory()->draft()->create(['created_by' => $r->id]);
    app(PublicationWorkflow::class)->submit($a, $r);
    expect($a->fresh()->status)->toBe(PublicationStatus::InReview);
    expect(fn () => app(PublicationWorkflow::class)->publish($a, $r))->toThrow(InvalidTransition::class);
});

it('forbids a redakteur to submit someone elses draft', function () {
    $a = Article::factory()->draft()->create(['created_by' => User::factory()->create()->id]);
    expect(fn () => app(PublicationWorkflow::class)->submit($a, User::factory()->withRole('redakteur')->create()))
        ->toThrow(InvalidTransition::class);
});

it('schedules future publication and publishes past dates immediately', function () {
    $chef = User::factory()->withRole('chefredaktion')->create();
    $future = Article::factory()->inReview()->create();
    $past = Article::factory()->inReview()->create();
    app(PublicationWorkflow::class)->publish($future, $chef, now()->addDay());
    app(PublicationWorkflow::class)->publish($past, $chef, now()->subHour());
    expect($future->fresh()->status)->toBe(PublicationStatus::Scheduled)
        ->and($future->fresh()->published_at->equalTo($future->published_at))->toBeTrue()
        ->and($future->fresh()->published_at->isFuture())->toBeTrue()
        ->and($past->fresh()->status)->toBe(PublicationStatus::Published)
        ->and($past->fresh()->published_at->isPast())->toBeTrue();
});

it('publishes due scheduled items via command', function () {
    $a = Article::factory()->create(['status' => PublicationStatus::Scheduled, 'published_at' => now()->subMinute()]);
    $this->artisan('stvc:publish-scheduled')->assertSuccessful();
    expect($a->fresh()->status)->toBe(PublicationStatus::Published);
});

it('never returns unpublished or future items in published scope', function () {
    Article::factory()->draft()->create();
    Article::factory()->create(['status' => PublicationStatus::Scheduled, 'published_at' => now()->addDay()]);
    Article::factory()->create(['status' => PublicationStatus::Archived]);
    $live = Article::factory()->published()->create();
    expect(Article::published()->pluck('id')->all())->toBe([$live->id]);
});

it('logs every transition', function () {
    $chef = User::factory()->withRole('chefredaktion')->create();
    $a = Article::factory()->inReview()->create();
    app(PublicationWorkflow::class)->publish($a, $chef);
    expect(Activity::inLog('publication')->where('subject_id', $a->id)->count())->toBe(1);
});

it('rejects, archives and records subject and causer', function () {
    $chef = User::factory()->withRole('chefredaktion')->create();
    $w = app(PublicationWorkflow::class);
    $a = Article::factory()->inReview()->create();
    $w->reject($a, $chef);
    expect($a->fresh()->status)->toBe(PublicationStatus::Draft);

    $w->publish($a, $chef);
    expect($a->fresh()->published_at)->not->toBeNull();
    $w->archive($a, $chef);
    expect($a->fresh()->status)->toBe(PublicationStatus::Archived);

    $log = Activity::inLog('publication')->latest('id')->first();
    expect($log->subject_id)->toBe($a->id)->and($log->causer_id)->toBe($chef->id);
});

it('rejects invalid transitions and missing rights', function () {
    $chef = User::factory()->withRole('chefredaktion')->create();
    $r = User::factory()->withRole('redakteur')->create();
    $w = app(PublicationWorkflow::class);
    $draft = Article::factory()->draft()->create(['created_by' => $r->id]);
    $inReview = Article::factory()->inReview()->create();

    expect(fn () => $w->archive($draft, $chef))->toThrow(InvalidTransition::class)
        ->and(fn () => $w->reject($draft, $chef))->toThrow(InvalidTransition::class)
        ->and(fn () => $w->reject($inReview, $r))->toThrow(InvalidTransition::class)
        ->and(fn () => $w->submit($inReview, $chef))->toThrow(InvalidTransition::class);
});

it('works for episodes and characters and records submission data', function () {
    $chef = User::factory()->withRole('admin')->create();
    $w = app(PublicationWorkflow::class);
    $e = Episode::factory()->draft()->create();
    $c = Character::factory()->inReview()->create();
    $w->submit($e, $chef);
    $w->publish($c, $chef);
    expect($e->fresh()->status)->toBe(PublicationStatus::InReview)
        ->and($e->fresh()->submitted_at)->not->toBeNull()
        ->and($c->fresh()->status)->toBe(PublicationStatus::Published)
        ->and($c->fresh()->reviewed_by)->toBe($chef->id)
        ->and(Character::published()->count())->toBe(1);
});

it('has german labels', function () {
    expect(PublicationStatus::InReview->label())->toBe('Zur Prüfung')
        ->and(PublicationStatus::Archived->label())->toBe('Archiviert');
});

it('does not allow mass assignment of workflow fields', function () {
    $a = Article::factory()->draft()->create();
    $a->update(['status' => 'published', 'published_at' => now(), 'reviewed_by' => 1, 'created_by' => 1, 'submitted_at' => now()]);
    $a->fill(['status' => 'published']);
    $fresh = $a->fresh();
    expect($fresh->status)->toBe(PublicationStatus::Draft)
        ->and($fresh->published_at)->toBeNull()
        ->and($fresh->reviewed_by)->toBeNull();
});

it('sets created_by from the authenticated user without overwriting explicit values', function () {
    $u = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($u);
    expect(Article::factory()->create()->created_by)->toBe($u->id)
        ->and(Article::factory()->create(['created_by' => $other->id])->created_by)->toBe($other->id);
});

it('reschedules or publishes a scheduled item', function () {
    $chef = User::factory()->withRole('chefredaktion')->create();
    $w = app(PublicationWorkflow::class);
    $a = Article::factory()->inReview()->create();
    $w->publish($a, $chef, now()->addDay());
    $w->publish($a, $chef, now()->addDays(3));
    expect($a->fresh()->status)->toBe(PublicationStatus::Scheduled)
        ->and($a->fresh()->published_at->isSameDay(now()->addDays(3)))->toBeTrue();
    $w->publish($a, $chef);
    expect($a->fresh()->status)->toBe(PublicationStatus::Published);
});

it('unschedules to draft, clears the date and logs it', function () {
    $chef = User::factory()->withRole('admin')->create();
    $r = User::factory()->withRole('redakteur')->create();
    $w = app(PublicationWorkflow::class);
    $a = Article::factory()->create(['status' => PublicationStatus::Scheduled, 'published_at' => now()->addDay()]);
    expect(fn () => $w->unschedule($a, $r))->toThrow(InvalidTransition::class);
    $w->unschedule($a, $chef);
    expect($a->fresh()->status)->toBe(PublicationStatus::Draft)
        ->and($a->fresh()->published_at)->toBeNull()
        ->and(Activity::inLog('publication')->where('description', 'unschedule')->count())->toBe(1);
    expect(fn () => $w->unschedule($a, $chef))->toThrow(InvalidTransition::class);
});

it('denies users without role and redakteure the editor actions', function () {
    $w = app(PublicationWorkflow::class);
    $none = User::factory()->create();
    $r = User::factory()->withRole('redakteur')->create();
    $other = Article::factory()->draft()->create(['created_by' => User::factory()->create()->id]);
    $own = Article::factory()->draft()->create(['created_by' => $r->id]);
    $live = Article::factory()->published()->create();

    expect(fn () => $w->submit($other, $none))->toThrow(InvalidTransition::class)
        ->and(fn () => $w->publish($other, $none))->toThrow(InvalidTransition::class)
        ->and(fn () => $w->publish($own, $r))->toThrow(InvalidTransition::class)
        ->and(fn () => $w->archive($live, $r))->toThrow(InvalidTransition::class);
});

it('rejects replayed transitions from stale models', function () {
    $chef = User::factory()->withRole('chefredaktion')->create();
    $w = app(PublicationWorkflow::class);
    $a = Article::factory()->inReview()->create();
    $stale = Article::find($a->id);
    $w->publish($a, $chef);
    expect(fn () => $w->reject($stale, $chef))->toThrow(InvalidTransition::class);
    expect($a->fresh()->status)->toBe(PublicationStatus::Published);
});

it('keeps releasing after a failing item and exits with failure', function () {
    $bad = Article::factory()->create(['status' => PublicationStatus::Scheduled, 'published_at' => now()->subMinute()]);
    $good = Character::factory()->create(['status' => PublicationStatus::Scheduled, 'published_at' => now()->subMinute()]);
    $this->mock(PublicationWorkflow::class, function ($m) use ($bad) {
        $m->shouldReceive('release')->withArgs(fn ($i) => $i->is($bad))->andThrow(new RuntimeException('boom'));
        $m->shouldReceive('release')->withArgs(fn ($i) => ! $i->is($bad))->once();
    });
    $this->artisan('stvc:publish-scheduled')->assertFailed();
});
