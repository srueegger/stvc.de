<?php

use App\Community\Polls\CastVote;
use App\Livewire\Community\PollComments;
use App\Livewire\Community\PollEditor;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumThread;
use App\Models\Page;
use App\Models\Poll;
use App\Models\PollComment;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\User;
use App\Routing\RedirectResolver;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/**
 * A community poll (no thread) of $author with the given options; created $daysAgo days ago.
 *
 * @param  list<string>  $labels
 * @param  array<string, mixed>  $attributes
 */
function communityPollsTestPoll(?User $author = null, string $title = 'Welche Serie ist die beste?', array $labels = ['Voyager', 'Enterprise'], int $daysAgo = 0, array $attributes = []): Poll
{
    $author ??= User::factory()->create();
    $poll = Poll::factory()->create([
        'user_id' => $author->id,
        'title' => $title,
        'created_at' => now()->subDays($daysAgo),
        'updated_at' => now()->subDays($daysAgo),
        ...$attributes,
    ]);

    foreach ($labels as $position => $label) {
        PollOption::factory()->create(['poll_id' => $poll->id, 'label' => $label, 'position' => $position]);
    }

    return $poll->refresh();
}

/** @param  list<string>  $options */
function communityPollsTestSave(User $member, array $options = ['Ja', 'Nein'], string $question = 'Magst du Raumschiffe?', bool $public = false, ?Poll $poll = null)
{
    return Livewire::actingAs($member)->test(PollEditor::class, ['poll' => $poll?->id])
        ->set('question', $question)
        ->set('options', $options)
        ->set('votersPublic', $public)
        ->call('save');
}

function communityPollsTestVote(User $user, Poll $poll): PollVote
{
    return app(CastVote::class)->handle($user, $poll, $poll->options()->orderBy('position')->first());
}

it('the index lists only the latest poll of each member', function () {
    $anna = User::factory()->create(['name' => 'Anna Fragt']);
    $ben = User::factory()->create(['name' => 'Ben Fragt']);
    communityPollsTestPoll($anna, 'Alte Frage von Anna?', daysAgo: 20);
    communityPollsTestPoll($anna, 'Neue Frage von Anna?', daysAgo: 2);
    communityPollsTestPoll($ben, 'Frage von Ben?', daysAgo: 5);
    // A forum poll is no community poll.
    $thread = ForumThread::factory()->for(Forum::factory()->for(ForumCategory::factory(), 'category'))->createQuietly(['author_id' => $anna->id]);
    Poll::factory()->create(['thread_id' => $thread->id, 'user_id' => $anna->id, 'title' => 'Forenfrage?', 'closes_at' => now()->addDay()]);

    $response = $this->get('/umfragen')->assertOk();

    $response->assertSeeInOrder(['Neue Frage von Anna?', 'Frage von Ben?'])
        ->assertDontSee('Alte Frage von Anna?')
        ->assertDontSee('Forenfrage?');
});

it('polls of unclaimed, anonymized and hidden authors are not listed, but stay reachable', function () {
    $unclaimed = User::factory()->legacyUnclaimed()->create(['name' => 'Altes Konto']);
    $anonymized = User::factory()->anonymized()->create();
    $hidden = User::factory()->create();
    $visible = User::factory()->create(['name' => 'Sichtbare Sybil']);
    $old = communityPollsTestPoll($unclaimed, 'Frage eines Altkontos?');
    communityPollsTestPoll($anonymized, 'Frage eines Ehemaligen?');
    communityPollsTestPoll($hidden, 'Verborgene Frage?', attributes: ['author_hidden' => true]);
    communityPollsTestPoll($visible, 'Sichtbare Frage?');
    communityPollsTestPoll(null, 'Frage ohne Konto?', attributes: ['user_id' => null, 'author_name' => 'Gast']);

    $this->get('/umfragen')->assertOk()
        ->assertSee('Sichtbare Frage?')
        ->assertDontSee('Frage eines Altkontos?')
        ->assertDontSee('Frage eines Ehemaligen?')
        ->assertDontSee('Verborgene Frage?')
        ->assertDontSee('Frage ohne Konto?');

    $this->get("/umfragen/{$old->id}")->assertOk()->assertSee('Frage eines Altkontos?');
});

it('paginates the index with 20 polls per page', function () {
    foreach (range(1, 21) as $i) {
        communityPollsTestPoll(null, "Frage Nummer {$i}?", daysAgo: 0, attributes: ['created_at' => now()->subMinutes($i)]);
    }

    $this->get('/umfragen')->assertOk()->assertSee('Frage Nummer 20?')->assertDontSee('Frage Nummer 21?');
    $this->get('/umfragen?page=2')->assertOk()->assertSee('Frage Nummer 21?');
});

it('shows the new-poll button or the next possible date on the index', function () {
    $member = User::factory()->create();

    $this->actingAs($member)->get('/umfragen')->assertOk()->assertSee('Neue Umfrage')->assertDontSee('Deine nächste Umfrage ab');

    communityPollsTestPoll($member, daysAgo: 2);
    $next = now()->subDays(2)->addDays(7);

    $this->actingAs($member)->get('/umfragen')->assertOk()
        ->assertSee('Deine nächste Umfrage ab '.$next->copy()->locale('de')->isoFormat('D. MMMM YYYY'))
        ->assertDontSee('Neue Umfrage');
});

it('a member creates a poll with 2 to 20 options at most once per 7 days', function () {
    $member = User::factory()->create();

    communityPollsTestSave($member, [' Ja ', 'Nein'], '  Magst du Raumschiffe?  ', true)->assertHasNoErrors()->assertRedirect();

    $poll = Poll::query()->sole();
    expect($poll->thread_id)->toBeNull()
        ->and($poll->user_id)->toBe($member->id)
        ->and($poll->title)->toBe('Magst du Raumschiffe?')
        ->and($poll->voters_public)->toBeTrue()
        ->and($poll->closes_at)->toBeNull()
        ->and($poll->is_legacy)->toBeFalse()
        ->and($poll->options()->pluck('label')->all())->toBe(['Ja', 'Nein']);

    // Second poll within 7 days: refused.
    $this->travel(6)->days();
    Livewire::actingAs($member)->test(PollEditor::class)->assertSee('Deine nächste Umfrage ab');
    Livewire::actingAs($member)->test(PollEditor::class)->set('question', 'Noch eine?')->set('options', ['A', 'B'])->call('save')->assertHasErrors(['poll']);
    expect(Poll::query()->count())->toBe(1);

    // After 7 days: 20 options pass, 21 do not.
    $this->travel(2)->days();
    communityPollsTestSave($member, array_map(fn ($n) => "Antwort {$n}", range(1, 21)))->assertHasErrors(['poll_options']);
    communityPollsTestSave($member, ['Nur eine'])->assertHasErrors(['poll_options']);
    communityPollsTestSave($member, ['', 'B'])->assertHasErrors(['poll_options.0']);
    communityPollsTestSave($member, ['A', 'B'], '   ')->assertHasErrors(['poll_question']);
    expect(Poll::query()->count())->toBe(1);

    communityPollsTestSave($member, array_map(fn ($n) => "Antwort {$n}", range(1, 20)))->assertHasNoErrors();
    expect(Poll::query()->count())->toBe(2)->and(PollOption::query()->where('poll_id', Poll::query()->latest('id')->first()->id)->count())->toBe(20);
});

it('only confirmed members get to the editor', function () {
    $this->get('/umfragen/neu')->assertRedirect('/anmelden');
    $this->actingAs(User::factory()->unverified()->create())->get('/umfragen/neu')->assertRedirect();
    $this->actingAs(User::factory()->create())->get('/umfragen/neu')->assertOk()->assertSee('Neue Umfrage');
});

it('the author edits or deletes only while nobody has voted', function () {
    $author = User::factory()->create();
    $voter = User::factory()->create();
    $poll = communityPollsTestPoll($author, 'Alte Frage?');

    communityPollsTestSave($author, ['Eins', 'Zwei', 'Drei'], 'Neue Frage?', true, $poll)->assertHasNoErrors()->assertRedirect();

    $poll->refresh();
    expect($poll->title)->toBe('Neue Frage?')
        ->and($poll->voters_public)->toBeTrue()
        ->and($poll->options()->pluck('label')->all())->toBe(['Eins', 'Zwei', 'Drei']);

    // Another member may not edit.
    $this->actingAs($voter)->get("/umfragen/{$poll->id}/bearbeiten")->assertForbidden();

    communityPollsTestVote($voter, $poll);

    $this->actingAs($author)->get("/umfragen/{$poll->id}/bearbeiten")->assertForbidden();
    expect($author->can('update', $poll))->toBeFalse()
        ->and($author->can('delete', $poll))->toBeFalse();

    // Without votes the author deletes.
    $other = communityPollsTestPoll(User::factory()->create(), 'Frage ohne Stimme?');
    $owner = $other->author;
    expect($owner->can('delete', $other))->toBeTrue();

    $this->actingAs($author)->delete("/umfragen/{$other->id}")->assertForbidden();
    $this->actingAs($owner)->delete("/umfragen/{$other->id}")->assertRedirect('/umfragen');
    expect(Poll::query()->find($other->id))->toBeNull()
        ->and(Poll::withTrashed()->find($other->id)->trashed())->toBeTrue()
        ->and(Activity::query()->where('description', 'poll-deleted')->exists())->toBeFalse();
});

it('admins and global moderators delete a poll with votes, and it is logged', function () {
    $poll = communityPollsTestPoll(User::factory()->create(['name' => 'Autorin Anja']));
    communityPollsTestVote(User::factory()->create(), $poll);
    $admin = User::factory()->withRole('admin')->create();
    $moderator = User::factory()->withRole('moderator')->create();
    $plain = User::factory()->create();

    expect($plain->can('delete', $poll))->toBeFalse()
        ->and($moderator->can('delete', $poll))->toBeTrue()
        ->and($admin->can('delete', $poll))->toBeTrue();

    Livewire::actingAs($moderator)->test(PollEditor::class, ['poll' => $poll->id])->assertForbidden();

    $this->actingAs($plain)->delete("/umfragen/{$poll->id}")->assertForbidden();
    $this->actingAs($moderator)->delete("/umfragen/{$poll->id}")->assertRedirect('/umfragen');

    expect(Poll::query()->find($poll->id))->toBeNull();
    $activity = Activity::query()->where('log_name', 'forum')->where('description', 'poll-deleted')->sole();
    expect($activity->causer_id)->toBe($moderator->id)
        ->and($activity->properties->all())->toBe(['poll_id' => $poll->id, 'user_id' => $poll->user_id])
        ->and(json_encode($activity->properties))->not->toContain('Welche Serie');

    $this->get("/umfragen/{$poll->id}")->assertNotFound();
});

it('an older poll is archived: results visible, no voting, no comments', function () {
    $author = User::factory()->create();
    $voter = User::factory()->create();
    $old = communityPollsTestPoll($author, 'Archivierte Frage?', daysAgo: 30);
    communityPollsTestVote($voter, $old);
    $current = communityPollsTestPoll($author, 'Aktuelle Frage?');
    $viewer = User::factory()->create();

    $this->actingAs($viewer)->get("/umfragen/{$old->id}")->assertOk()
        ->assertSee('Archiviert')
        ->assertSee('100 %')
        ->assertDontSee('Abstimmen')
        ->assertDontSee('Kommentar schreiben');

    $this->actingAs($viewer)->get("/umfragen/{$current->id}")->assertOk()
        ->assertDontSee('Archiviert')
        ->assertSee('Abstimmen')
        ->assertSee('Kommentar schreiben');

    expect(fn () => communityPollsTestVote($viewer, $old))->toThrow(ValidationException::class);

    Livewire::actingAs($viewer)->test(PollComments::class, ['poll' => $old])
        ->set('body', 'Zu spät.')->call('save')->assertHasErrors(['comment']);
    expect(PollComment::query()->count())->toBe(0);
});

it('voting earns 5 points once', function () {
    // Sunday: no happy hour.
    $this->travelTo(Carbon::parse('2026-12-13 20:00'));
    $poll = communityPollsTestPoll();
    $voter = User::factory()->create(['points' => 0]);

    communityPollsTestVote($voter, $poll);

    expect($voter->fresh()->points)->toBe(5);
    expect(fn () => communityPollsTestVote($voter, $poll))->toThrow(ValidationException::class);
    expect($voter->fresh()->points)->toBe(5)->and(PollVote::query()->count())->toBe(1);
});

it('nobody votes in the poll of an unclaimed account', function () {
    $poll = communityPollsTestPoll(User::factory()->legacyUnclaimed()->create());

    expect($poll->isOpen())->toBeFalse()
        ->and(fn () => communityPollsTestVote(User::factory()->create(), $poll))->toThrow(ValidationException::class);
});

it('comments are escaped, limited and rate limited', function () {
    $poll = communityPollsTestPoll();
    $member = User::factory()->create();

    Livewire::actingAs($member)->test(PollComments::class, ['poll' => $poll])
        ->set('body', "  <script>alert(1)</script>\nzweite Zeile  ")->call('save')->assertHasNoErrors()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);

    $comment = PollComment::query()->sole();
    expect($comment->body)->toBe("<script>alert(1)</script>\nzweite Zeile")
        ->and($comment->user_id)->toBe($member->id)
        ->and($comment->is_legacy)->toBeFalse();

    $component = Livewire::actingAs($member)->test(PollComments::class, ['poll' => $poll]);
    $component->set('body', '   ')->call('save')->assertHasErrors(['body']);
    $component->set('body', str_repeat('ä', 1001))->call('save')->assertHasErrors(['body']);
    $component->set('body', str_repeat('ä', 1000))->call('save')->assertHasNoErrors();
    expect(PollComment::query()->count())->toBe(2);
});

it('limits comments to 10 per 10 minutes', function () {
    $poll = communityPollsTestPoll();
    $member = User::factory()->create();
    $component = Livewire::actingAs($member)->test(PollComments::class, ['poll' => $poll]);

    foreach (range(1, 10) as $i) {
        $component->set('body', "Kommentar {$i}")->call('save')->assertHasNoErrors();
    }

    $component->set('body', 'Kommentar 11')->call('save')->assertHasErrors(['comment']);
    expect(PollComment::query()->count())->toBe(10);

    $this->travel(11)->minutes();
    $component->set('body', 'Kommentar 11')->call('save')->assertHasNoErrors();
    expect(PollComment::query()->count())->toBe(11);
});

it('guests and unconfirmed members do not comment', function () {
    $poll = communityPollsTestPoll();

    Livewire::test(PollComments::class, ['poll' => $poll])->assertDontSee('Kommentar schreiben')->set('body', 'Hallo')->call('save')->assertForbidden();
    Livewire::actingAs(User::factory()->unverified()->create())->test(PollComments::class, ['poll' => $poll])->set('body', 'Hallo')->call('save')->assertForbidden();
    expect(PollComment::query()->count())->toBe(0);
});

it('lists comments oldest first, 20 per page', function () {
    $poll = communityPollsTestPoll();

    foreach (range(1, 21) as $i) {
        PollComment::factory()->create(['poll_id' => $poll->id, 'body' => "Kommentar Nr {$i}.", 'created_at' => now()->subMinutes(30 - $i)]);
    }

    $this->get("/umfragen/{$poll->id}")->assertOk()
        ->assertSeeInOrder(['Kommentar Nr 1.', 'Kommentar Nr 2.', 'Kommentar Nr 20.'])
        ->assertDontSee('Kommentar Nr 21.');
    $this->get("/umfragen/{$poll->id}?kommentare=2")->assertOk()->assertSee('Kommentar Nr 21.')->assertDontSee('Kommentar Nr 1.');
});

it('comments are deletable by author, admins and global moderators only', function () {
    $poll = communityPollsTestPoll();
    $author = User::factory()->create();
    $stranger = User::factory()->create();
    $admin = User::factory()->withRole('admin')->create();
    $moderator = User::factory()->withRole('moderator')->create();
    $own = PollComment::factory()->create(['poll_id' => $poll->id, 'user_id' => $author->id]);

    Livewire::actingAs($stranger)->test(PollComments::class, ['poll' => $poll])->call('delete', $own->id)->assertForbidden();
    expect(PollComment::query()->count())->toBe(1);

    Livewire::actingAs($author)->test(PollComments::class, ['poll' => $poll])->call('delete', $own->id)->assertHasNoErrors();
    expect(PollComment::query()->count())->toBe(0)
        ->and(Activity::query()->where('description', 'poll-comment-deleted')->exists())->toBeFalse();

    foreach ([$moderator, $admin] as $by) {
        $comment = PollComment::factory()->create(['poll_id' => $poll->id, 'user_id' => $author->id]);
        Livewire::actingAs($by)->test(PollComments::class, ['poll' => $poll])->call('delete', $comment->id)->assertHasNoErrors();
        expect(PollComment::query()->find($comment->id))->toBeNull()
            ->and(PollComment::withTrashed()->find($comment->id)->trashed())->toBeTrue();
    }

    $logged = Activity::query()->where('log_name', 'forum')->where('description', 'poll-comment-deleted')->get();
    expect($logged)->toHaveCount(2)
        ->and($logged->first()->properties->all())->toHaveKeys(['comment_id', 'poll_id', 'user_id']);

    // A comment of another poll is not reachable through this component.
    $foreign = PollComment::factory()->create();
    Livewire::actingAs($admin)->test(PollComments::class, ['poll' => $poll])->call('delete', $foreign->id);
    expect(PollComment::query()->find($foreign->id))->not->toBeNull();
});

it('forum polls redirect to their thread', function () {
    $forum = Forum::factory()->for(ForumCategory::factory(), 'category')->create(['polls_allowed' => true]);
    $thread = ForumThread::factory()->for($forum)->createQuietly(['title' => 'Beste Serie']);
    $poll = Poll::factory()->create(['thread_id' => $thread->id, 'user_id' => $thread->author_id, 'closes_at' => now()->addDay()]);

    $this->get("/umfragen/{$poll->id}")->assertStatus(301)->assertRedirect($thread->url());
    $this->get('/umfragen/99999')->assertNotFound();
});

it('lists the archive of a member and links the current poll from the profile', function () {
    $member = User::factory()->create(['name' => 'Archiv Axel']);
    $old = communityPollsTestPoll($member, 'Erste Frage?', daysAgo: 30);
    $current = communityPollsTestPoll($member, 'Zweite Frage?');
    communityPollsTestPoll(User::factory()->create(), 'Fremde Frage?');

    $this->get('/mitglieder/Archiv%20Axel/umfragen')->assertOk()
        ->assertSee('Erste Frage?')->assertSee('Zweite Frage?')->assertDontSee('Fremde Frage?');

    $this->get('/mitglieder/Archiv%20Axel')->assertOk()
        ->assertSee('Zweite Frage?')
        ->assertSee("/umfragen/{$current->id}", false)
        ->assertSee('Alle Umfragen');

    $this->get('/mitglieder/archiv%20axel/umfragen')->assertStatus(301);
    $this->get('/mitglieder/Niemand/umfragen')->assertNotFound();

    $unclaimed = User::factory()->legacyUnclaimed()->create(['name' => 'Altkonto Alf']);
    communityPollsTestPoll($unclaimed, 'Altfrage?');
    $this->get('/mitglieder/Altkonto%20Alf/umfragen')->assertNotFound();
    $this->get('/mitglieder/Altkonto%20Alf')->assertOk()->assertDontSee('Altfrage?');
    expect($old->isOpen())->toBeFalse();
});

it('the sitemap lists current polls only', function () {
    $author = User::factory()->create();
    $old = communityPollsTestPoll($author, daysAgo: 30);
    $current = communityPollsTestPoll($author);
    $deleted = communityPollsTestPoll(User::factory()->create());
    $deleted->delete();
    $forum = Forum::factory()->for(ForumCategory::factory(), 'category')->create(['polls_allowed' => true]);
    $thread = ForumThread::factory()->for($forum)->createQuietly();
    $forumPoll = Poll::factory()->create(['thread_id' => $thread->id, 'user_id' => $thread->author_id, 'closes_at' => now()->addDay()]);
    $unclaimed = communityPollsTestPoll(User::factory()->legacyUnclaimed()->create());

    $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
    $locs = array_map(fn ($url) => (string) $url->loc, iterator_to_array($xml->url, false));

    expect($locs)->toContain(url('/umfragen'), url("/umfragen/{$current->id}"))
        ->not->toContain(url("/umfragen/{$old->id}"))
        ->not->toContain(url("/umfragen/{$deleted->id}"))
        ->not->toContain(url("/umfragen/{$forumPoll->id}"))
        ->not->toContain(url("/umfragen/{$unclaimed->id}"));
});

it('reserves the prefix umfragen for pages and redirects', function () {
    expect(Page::RESERVED_SLUGS)->toContain('umfragen')
        ->and(RedirectResolver::SITE_PREFIXES)->toContain('umfragen');
});

it('offers the polls in the community navigation', function () {
    $this->get('/umfragen')->assertSee('data-test="community-nav"', false)->assertSee('href="/umfragen"', false);
});
