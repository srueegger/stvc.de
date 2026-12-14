<?php

use App\Community\Polls\CastVote;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumThread;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\User;

/**
 * A forum with polls, a thread of another member with a poll (voters public, two votes) and a viewer.
 *
 * @return array{forum: Forum, thread: ForumThread, poll: Poll, member: User}
 */
function forumPollsBrowserFixture(): array
{
    $forum = Forum::factory()->for(ForumCategory::factory()->state(['name' => 'Brücke']), 'category')
        ->create(['name' => 'Umfragen', 'slug' => 'umfragen', 'polls_allowed' => true]);
    $author = User::factory()->create(['name' => 'Fragende Anna']);
    $thread = ForumThread::factory()->for($forum)->createQuietly(['title' => 'Beste Serie', 'author_id' => $author->id]);
    $poll = Poll::factory()->create([
        'thread_id' => $thread->id, 'user_id' => $author->id, 'title' => 'Welche Serie gefällt dir am besten?',
        'voters_public' => true, 'closes_at' => now()->addDays(3),
    ]);

    foreach (['Voyager', 'Deep Space Nine', 'Enterprise'] as $position => $label) {
        PollOption::factory()->create(['poll_id' => $poll->id, 'label' => $label, 'position' => $position, 'needs_majority' => $position === 0]);
    }

    $first = $poll->options()->first();
    foreach (['Erster Wähler', 'Zweite Wählerin'] as $name) {
        app(CastVote::class)->handle(User::factory()->create(['name' => $name]), $poll, $first);
    }

    return ['forum' => $forum, 'thread' => $thread, 'poll' => $poll->refresh(), 'member' => User::factory()->create(['name' => 'Testleser'])];
}

it('starts a thread with a poll, votes and sees the result', function () {
    $forum = Forum::factory()->for(ForumCategory::factory(), 'category')->create(['slug' => 'umfragen', 'polls_allowed' => true]);
    $this->actingAs(User::factory()->create(['name' => 'Testkapitaen']));

    $page = visit('/forum/umfragen/neues-thema')
        ->type('#thread-title', 'Lieblingskapitän')
        ->click('.fi-fo-rich-editor .tiptap')
        ->typeSlowly('.fi-fo-rich-editor .tiptap', 'Wer ist der Beste?', 5)
        ->click('@poll-compose-toggle')
        ->type('#poll-question', 'Wer ist der beste Captain?')
        ->type('#poll-option-0', 'Picard')
        ->type('#poll-option-1', 'Janeway')
        ->click('@poll-option-add')
        ->type('#poll-option-2', 'Sisko')
        ->click('@new-thread-submit')
        ->waitForText('Wer ist der beste Captain?')
        ->assertSee('Picard')
        ->assertSee('Sisko')
        ->assertSee('Endet am')
        ->assertNoJavaScriptErrors();

    $poll = Poll::query()->sole();
    expect($poll->options()->pluck('label')->all())->toBe(['Picard', 'Janeway', 'Sisko']);
    $page->assertPathIs(parse_url($poll->thread->url(), PHP_URL_PATH));
});

it('votes from another account and sees bars with percent and count', function () {
    ['thread' => $thread, 'member' => $member] = forumPollsBrowserFixture();
    $this->actingAs($member);

    visit($thread->url())
        ->assertSee('Welche Serie gefällt dir am besten?')
        ->assertSee('Absolute Mehrheit nötig')
        ->click('Deep Space Nine')
        ->click('@poll-submit')
        ->waitForText('Deine Wahl')
        ->assertSee('67 %')
        ->assertSee('33 %')
        ->assertSee('3 Stimmen')
        ->assertSee('1 Stimme')
        ->assertDontSee('Abstimmen')
        ->click('@poll-voters-toggle')
        ->waitForText('Erster Wähler')
        ->assertSee('Testleser')
        ->assertNoJavaScriptErrors();

    // 5 points, doubled in the happy hour.
    expect($member->fresh()->points)->toBeIn([5, 10]);
});

it('shows poll, results and the new-thread form accessibly in both themes', function (string $page) {
    ['forum' => $forum, 'thread' => $thread, 'member' => $member] = forumPollsBrowserFixture();
    $this->actingAs($member);

    if ($page === 'voted') {
        app(CastVote::class)->handle($member, $thread->poll, $thread->poll->options()->orderByDesc('position')->first());
    }

    assertAccessible($page === 'new' ? '/forum/umfragen/neues-thema' : $thread->url());
    assertAccessible('/forum/umfragen');
})->with(['open', 'voted', 'new']);

it('works on 375 px without horizontal overflow', function (string $page) {
    ['thread' => $thread, 'member' => $member] = forumPollsBrowserFixture();
    $this->actingAs($member);
    $path = $page === 'new' ? '/forum/umfragen/neues-thema' : $thread->url();

    $mobile = visit($path)->on()->mobile();

    if ($page === 'new') {
        $mobile->click('@poll-compose-toggle')->assertSee('Antwort hinzufügen');
    } else {
        $mobile->click('@poll-show-results')->assertSee('Deep Space Nine');
    }

    $mobile->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    visit($path)->on()->mobile()->inDarkMode()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoAccessibilityIssues();
})->with(['thread', 'new']);
