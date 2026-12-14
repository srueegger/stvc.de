<?php

use App\Community\Polls\CastVote;
use App\Models\Poll;
use App\Models\PollComment;
use App\Models\PollOption;
use App\Models\User;

/**
 * A member with an archived and a current poll, voters and 22 comments on the current one, a second member
 * with a poll, and a viewer.
 *
 * @return array{author: User, old: Poll, current: Poll, viewer: User}
 */
function communityPollsBrowserFixture(): array
{
    $author = User::factory()->create(['name' => 'Fragende Frida']);
    $viewer = User::factory()->create(['name' => 'Testleser']);
    $make = function (User $user, string $title, int $daysAgo): Poll {
        $poll = Poll::factory()->create(['user_id' => $user->id, 'title' => $title, 'voters_public' => true, 'created_at' => now()->subDays($daysAgo)]);

        foreach (['Voyager', 'Deep Space Nine', 'Enterprise'] as $position => $label) {
            PollOption::factory()->create(['poll_id' => $poll->id, 'label' => $label, 'position' => $position]);
        }

        return $poll->refresh();
    };

    $vote = function (Poll $poll) {
        foreach (['Erster Wähler', 'Zweite Wählerin'] as $name) {
            app(CastVote::class)->handle(User::factory()->create(['name' => $name.' '.$poll->id]), $poll, $poll->options()->first());
        }
    };

    // The older poll gets its votes while it is still the current one.
    $old = $make($author, 'Welche Serie ist die beste?', 30);
    $vote($old);
    $current = $make($author, 'Welcher Captain ist der beste?', 1);
    $vote($current);
    $make(User::factory()->create(['name' => 'Fragender Franz']), 'Wie oft schaust du Star Trek?', 3);

    foreach (range(1, 22) as $i) {
        PollComment::factory()->create(['poll_id' => $current->id, 'body' => "Mein Kommentar Nummer {$i}\nin zwei Zeilen.", 'created_at' => now()->subMinutes(60 - $i)]);
    }

    return ['author' => $author, 'old' => $old, 'current' => $current, 'viewer' => $viewer];
}

it('shows the poll overview accessibly', function () {
    communityPollsBrowserFixture();

    assertAccessible('/umfragen');
});

it('shows the overview with the new-poll button for a member', function () {
    communityPollsBrowserFixture();
    $this->actingAs(User::factory()->create());

    assertAccessible('/umfragen');
    visit('/umfragen')->assertSee('Neue Umfrage')->assertSee('Welcher Captain ist der beste?')->assertDontSee('Welche Serie ist die beste?');
});

it('shows a poll with comments accessibly for guests and members', function () {
    ['current' => $current, 'viewer' => $viewer] = communityPollsBrowserFixture();

    assertAccessible("/umfragen/{$current->id}");
    assertAccessible("/umfragen/{$current->id}?kommentare=2");

    $this->actingAs($viewer);
    assertAccessible("/umfragen/{$current->id}");
});

it('shows an archived poll and the archive of a member accessibly', function () {
    ['old' => $old, 'author' => $author, 'viewer' => $viewer] = communityPollsBrowserFixture();
    $this->actingAs($viewer);

    assertAccessible("/umfragen/{$old->id}");
    visit("/umfragen/{$old->id}")->assertSee('Archiviert')->assertSee('Zur aktuellen Umfrage')->assertDontSee('Kommentar schreiben');

    assertAccessible($author->profileUrl().'/umfragen');
    assertAccessible($author->profileUrl());
    visit($author->profileUrl())->assertSee('Welcher Captain ist der beste?')->assertSee('Alle Umfragen');
});

it('shows the editor accessibly', function () {
    ['current' => $current, 'author' => $author, 'viewer' => $viewer] = communityPollsBrowserFixture();
    $this->actingAs($viewer);
    assertAccessible('/umfragen/neu');

    // The author has no votes on a fresh poll: the edit page opens.
    $fresh = Poll::factory()->create(['user_id' => $viewer->id, 'title' => 'Frische Frage?']);
    PollOption::factory()->count(2)->create(['poll_id' => $fresh->id]);
    assertAccessible("/umfragen/{$fresh->id}/bearbeiten");
});

it('asks a poll, votes and comments in one flow', function () {
    $this->actingAs(User::factory()->create(['name' => 'Testkapitaen']));

    visit('/umfragen/neu')
        ->type('#poll-question', 'Wer fliegt die Voyager?')
        ->type('#poll-option-0', 'Janeway')
        ->type('#poll-option-1', 'Chakotay')
        ->click('@poll-option-add')
        ->type('#poll-option-2', 'Paris')
        ->click('@poll-editor-submit')
        ->waitForText('Umfrage von Testkapitaen')
        ->assertSee('Wer fliegt die Voyager?')
        ->assertSee('Paris')
        ->assertSee('Bei deiner eigenen Umfrage kannst du nicht abstimmen.')
        ->assertNoJavaScriptErrors();

    $poll = Poll::query()->sole();
    expect($poll->options()->count())->toBe(3);

    $this->actingAs(User::factory()->create(['name' => 'Testleser']));

    visit("/umfragen/{$poll->id}")
        ->click('label.poll-option:first-of-type')
        ->click('@poll-submit')
        ->waitForText('Deine Wahl')
        ->type('#poll-comment-body', 'Klarer Fall: <b>Janeway</b>!')
        ->click('@poll-comment-submit')
        ->waitForText('Klarer Fall')
        ->assertSee('<b>Janeway</b>')
        ->assertNoJavaScriptErrors();

    expect(PollComment::query()->sole()->body)->toBe('Klarer Fall: <b>Janeway</b>!');
});

it('works on 375 px without horizontal overflow', function () {
    ['current' => $current, 'old' => $old, 'author' => $author, 'viewer' => $viewer] = communityPollsBrowserFixture();
    $this->actingAs($viewer);

    foreach (['/umfragen', "/umfragen/{$current->id}", "/umfragen/{$old->id}", '/umfragen/neu', $author->profileUrl().'/umfragen'] as $path) {
        visit($path)->on()->mobile()
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
            ->assertNoJavaScriptErrors()
            ->assertNoAccessibilityIssues();

        visit($path)->on()->mobile()->inDarkMode()
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
            ->assertNoAccessibilityIssues();
    }
});
