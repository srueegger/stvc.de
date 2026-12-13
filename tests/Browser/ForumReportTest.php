<?php

use App\Forum\ForumCounters;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\ForumThread;
use App\Models\User;

/**
 * A forum with a moderator, a thread with one post and one open report with a long reason.
 *
 * @return array{thread: ForumThread, post: ForumPost, moderator: User}
 */
function forumReportBrowserTestFixture(): array
{
    $forum = Forum::factory()->for(ForumCategory::factory()->state(['name' => 'Brücke']), 'category')
        ->create(['name' => 'Allgemeines', 'slug' => 'allgemeines']);
    $forum->moderators()->attach($moderator = User::factory()->create(['name' => 'Testmoderation']), ['confirmed_at' => now()]);

    $author = User::factory()->create(['name' => 'Testautor']);
    $thread = ForumThread::factory()->for($forum)->createQuietly(['title' => 'Die beste Folge', 'author_id' => $author->id]);
    $post = ForumPost::factory()->for($thread, 'thread')->createQuietly([
        'author_id' => $author->id,
        'body' => '<p>Ganz klar „Blink of an Eye“ – '.str_repeat('Warpkern ', 40).'</p>',
    ]);

    ForumCounters::thread($thread);
    ForumCounters::forum($forum);

    ForumReport::factory()->create([
        'post_id' => $post->id,
        'reporter_id' => User::factory()->create(['name' => 'Testmelder'])->id,
        'reason' => 'Ein sehr langer Grund ohne Leerzeichen: '.str_repeat('Beleidigung', 20),
    ]);

    return ['thread' => $thread->refresh(), 'post' => $post, 'moderator' => $moderator];
}

it('shows the report queue accessibly in both themes', function () {
    ['moderator' => $moderator] = forumReportBrowserTestFixture();
    $this->actingAs($moderator);

    assertAccessible('/forum/moderation/meldungen');
});

it('works on 375 px without horizontal overflow and resolves a report', function () {
    ['moderator' => $moderator] = forumReportBrowserTestFixture();
    $this->actingAs($moderator);

    visit('/forum/moderation/meldungen')->on()->mobile()->inDarkMode()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();

    visit('/forum/moderation/meldungen')->on()->mobile()
        ->assertSee('Die beste Folge')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues()
        ->click('@report-resolve')
        ->waitForText('Die Meldung ist erledigt.')
        ->assertSee('Keine offenen Meldungen.')
        ->assertNoJavaScriptErrors();

    expect(ForumReport::query()->sole()->handled_by_id)->toBe($moderator->id);
});

it('lets a member report a post from the thread page', function () {
    ['thread' => $thread] = forumReportBrowserTestFixture();
    $this->actingAs($member = User::factory()->create());

    visit($thread->url())->on()->mobile()
        ->click('@report-toggle')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues()
        ->type('#report-reason-'.$thread->posts()->value('id'), 'Das ist Werbung für eine fremde Seite.')
        ->click('@report-submit')
        ->waitForText('Danke, die Moderation sieht sich das an.')
        ->assertNoJavaScriptErrors();

    expect(ForumReport::query()->where('reporter_id', $member->id)->exists())->toBeTrue();
});
