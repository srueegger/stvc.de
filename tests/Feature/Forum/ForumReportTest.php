<?php

use App\Forum\ForumAccess;
use App\Forum\ForumCounters;
use App\Forum\ReportStatus;
use App\Livewire\Forum\ReportPost;
use App\Livewire\Forum\ReportQueue;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\ForumThread;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function forumReportTestForum(array $attributes = []): Forum
{
    return Forum::factory()->for(ForumCategory::factory(), 'category')->create($attributes);
}

/** A thread with one post by $author (body $body) and up-to-date counters; returns the post. */
function forumReportTestPost(Forum $forum, ?User $author = null, string $body = '<p>Ein Beitrag zum Melden</p>', string $title = 'Ein Thema'): ForumPost
{
    $author ??= User::factory()->create();
    $thread = ForumThread::factory()->for($forum)->createQuietly(['author_id' => $author->id, 'title' => $title]);
    $post = ForumPost::factory()->for($thread, 'thread')->createQuietly(['author_id' => $author->id, 'body' => $body]);

    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    return $post->refresh();
}

function forumReportTestModerator(Forum $forum): User
{
    $moderator = User::factory()->create();
    $forum->moderators()->attach($moderator, ['confirmed_at' => now()]);

    return $moderator;
}

const FORUM_REPORT_TEST_REASON = 'Das ist eine Beleidigung gegen andere.';

it('lets a member report a foreign post once', function () {
    $post = forumReportTestPost(forumReportTestForum());
    $member = User::factory()->create();

    Livewire::actingAs($member)->test(ReportPost::class, ['post' => $post])
        ->set('reason', FORUM_REPORT_TEST_REASON)
        ->call('report')
        ->assertHasNoErrors()
        ->assertSee('Danke, die Moderation sieht sich das an.');

    $report = ForumReport::query()->sole();

    expect($report->post_id)->toBe($post->id)
        ->and($report->reporter_id)->toBe($member->id)
        ->and($report->reason)->toBe(FORUM_REPORT_TEST_REASON)
        ->and($report->status)->toBe(ReportStatus::Open);

    Livewire::actingAs($member)->test(ReportPost::class, ['post' => $post])
        ->set('reason', 'Noch einmal gemeldet, bitte ansehen.')
        ->call('report')
        ->assertHasErrors(['reason']);

    expect(ForumReport::query()->count())->toBe(1);
});

it('requires a reason of 10 to 500 characters', function (string $reason) {
    $post = forumReportTestPost(forumReportTestForum());

    Livewire::actingAs(User::factory()->create())->test(ReportPost::class, ['post' => $post])
        ->set('reason', $reason)
        ->call('report')
        ->assertHasErrors(['reason']);

    expect(ForumReport::query()->exists())->toBeFalse();
})->with(['empty' => '', 'too short' => 'Zu kurz', 'too long' => str_repeat('x', 501)]);

it('answers 404 for a post the member cannot see', function () {
    $hiddenForum = forumReportTestForum(['access' => ForumAccess::Moderators]);
    $post = forumReportTestPost($hiddenForum);

    Livewire::actingAs(User::factory()->create())->test(ReportPost::class, ['post' => $post])->assertNotFound();

    $hiddenPost = forumReportTestPost(forumReportTestForum());
    $hiddenPost->forceFill(['is_hidden' => true])->save();

    Livewire::actingAs(User::factory()->create())->test(ReportPost::class, ['post' => $hiddenPost])->assertNotFound();
});

it('does not let members report their own post or unverified accounts report at all', function () {
    $author = User::factory()->create();
    $post = forumReportTestPost(forumReportTestForum(), $author);

    Livewire::actingAs($author)->test(ReportPost::class, ['post' => $post])->assertForbidden();
    Livewire::actingAs(User::factory()->unverified()->create())->test(ReportPost::class, ['post' => $post])->assertForbidden();
});

it('limits a member to 10 reports per hour', function () {
    $forum = forumReportTestForum();
    $member = User::factory()->create();

    foreach (range(1, 10) as $i) {
        Livewire::actingAs($member)->test(ReportPost::class, ['post' => forumReportTestPost($forum)])
            ->set('reason', FORUM_REPORT_TEST_REASON)
            ->call('report')
            ->assertHasNoErrors();
    }

    Livewire::actingAs($member)->test(ReportPost::class, ['post' => forumReportTestPost($forum)])
        ->set('reason', FORUM_REPORT_TEST_REASON)
        ->call('report')
        ->assertHasErrors(['reason']);

    expect(ForumReport::query()->count())->toBe(10);

    RateLimiter::clear('forum-report:'.$member->id);
});

it('offers reporting on the thread page to members for foreign posts only', function () {
    $author = User::factory()->create();
    $post = forumReportTestPost(forumReportTestForum(), $author);
    $thread = $post->thread;

    $this->get($thread->url())->assertOk()->assertDontSee('data-test="post-report"', false);
    $this->actingAs($author)->get($thread->url())->assertOk()->assertDontSee('data-test="post-report"', false);

    $member = User::factory()->create();
    $this->actingAs($member)->get($thread->url())->assertOk()->assertSee('data-test="post-report"', false);

    ForumReport::factory()->create(['post_id' => $post->id, 'reporter_id' => $member->id]);

    $this->actingAs($member)->get($thread->url())->assertOk()
        ->assertDontSee('data-test="post-report"', false)
        ->assertSee('data-test="post-reported"', false);
});

it('shows a moderator of forum A only the open reports of forum A', function () {
    $a = forumReportTestForum();
    $b = forumReportTestForum();
    $moderator = forumReportTestModerator($a);
    $inA = forumReportTestPost($a, title: 'Thema in A');
    $inB = forumReportTestPost($b, title: 'Thema in B');
    ForumReport::factory()->create(['post_id' => $inA->id, 'reason' => 'Meldung aus Forum A bitte']);
    ForumReport::factory()->create(['post_id' => $inB->id, 'reason' => 'Meldung aus Forum B bitte']);
    ForumReport::factory()->create(['post_id' => $inA->id, 'reason' => 'Schon erledigte Meldung', 'status' => ReportStatus::Resolved]);

    $this->actingAs($moderator)->get(route('forum.moderation.reports'))
        ->assertOk()
        ->assertSee('Thema in A')
        ->assertSee('Meldung aus Forum A bitte')
        ->assertSee($inA->url())
        ->assertDontSee('Thema in B')
        ->assertDontSee('Meldung aus Forum B bitte')
        ->assertDontSee('Schon erledigte Meldung')
        ->assertSee('<meta name="robots" content="noindex', false);
});

it('forbids the report queue to members who moderate no forum', function () {
    $this->get(route('forum.moderation.reports'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('forum.moderation.reports'))->assertForbidden();
});

it('shows reason and excerpt as escaped plain text', function () {
    $forum = forumReportTestForum();
    $moderator = forumReportTestModerator($forum);
    $post = forumReportTestPost($forum, body: '<p>Text mit <strong>fett</strong> und a = b @ c + d '.str_repeat('lang ', 60).'</p>');
    ForumReport::factory()->create(['post_id' => $post->id, 'reason' => xss()]);

    $response = $this->actingAs($moderator)->get(route('forum.moderation.reports'))->assertOk();

    assertEscaped($response);
    $response->assertSee('Text mit fett und a = b @ c + d', false)
        ->assertDontSee('<strong>fett</strong>', false);
});

it('resolves and dismisses a report and logs it', function (string $method, ReportStatus $status, string $event) {
    $forum = forumReportTestForum();
    $moderator = forumReportTestModerator($forum);
    $report = ForumReport::factory()->create(['post_id' => forumReportTestPost($forum)->id]);

    Livewire::actingAs($moderator)->test(ReportQueue::class)
        ->call($method, $report->id)
        ->assertHasNoErrors();

    $report->refresh();
    $activity = Activity::query()->where('log_name', 'forum')->where('description', $event)->sole();

    expect($report->status)->toBe($status)
        ->and($report->handled_by_id)->toBe($moderator->id)
        ->and($report->handled_at)->not->toBeNull()
        ->and($activity->causer_id)->toBe($moderator->id)
        ->and($activity->subject_id)->toBe($report->id)
        ->and($activity->properties->all())->toBe(['report_id' => $report->id, 'post_id' => $report->post_id]);
})->with([
    'resolve' => ['resolve', ReportStatus::Resolved, 'report-resolved'],
    'dismiss' => ['dismiss', ReportStatus::Dismissed, 'report-dismissed'],
]);

it('does not let a moderator handle reports of other forums', function () {
    $a = forumReportTestForum();
    $moderator = forumReportTestModerator($a);
    $report = ForumReport::factory()->create(['post_id' => forumReportTestPost(forumReportTestForum())->id]);

    Livewire::actingAs($moderator)->test(ReportQueue::class)
        ->call('resolve', $report->id)
        ->assertNotFound();

    expect($report->refresh()->status)->toBe(ReportStatus::Open);
});

it('shows moderators the moderation entry with the number of open reports', function () {
    $forum = forumReportTestForum();
    $moderator = forumReportTestModerator($forum);
    ForumReport::factory()->count(2)->create(['post_id' => forumReportTestPost($forum)->id]);
    ForumReport::factory()->create(['post_id' => forumReportTestPost(forumReportTestForum())->id]);

    $this->actingAs($moderator)->get('/forum')
        ->assertOk()
        ->assertSee('href="'.route('forum.moderation.reports', [], false).'"', false)
        ->assertSeeInOrder(['Moderation', '2', 'offene Meldungen']);

    $global = User::factory()->withRole('moderator')->create();
    $this->actingAs($global)->get('/forum')->assertSeeInOrder(['Moderation', '3', 'offene Meldungen']);

    $this->actingAs(User::factory()->create())->get('/forum')
        ->assertOk()
        ->assertDontSee(route('forum.moderation.reports', [], false));
});
