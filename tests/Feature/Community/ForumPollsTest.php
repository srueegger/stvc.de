<?php

use App\Community\Polls\CastVote;
use App\Community\Polls\PollRules;
use App\Livewire\Community\PollBox;
use App\Livewire\Forum\NewThread;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumThread;
use App\Models\PointTransaction;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\User;
use App\Points\PointReason;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function forumPollsTestForum(bool $polls = true): Forum
{
    return Forum::factory()->for(ForumCategory::factory(), 'category')->create(['polls_allowed' => $polls]);
}

/**
 * A thread of $author with a poll (open for 7 days) and the given option labels.
 *
 * @param  list<string>  $labels
 */
function forumPollsTestPoll(?User $author = null, array $labels = ['Ja', 'Nein'], array $attributes = []): Poll
{
    $author ??= User::factory()->create();
    $thread = ForumThread::factory()->for(forumPollsTestForum())->createQuietly(['author_id' => $author->id]);
    $poll = Poll::factory()->create([
        'thread_id' => $thread->id,
        'user_id' => $author->id,
        'title' => 'Welche Folge ist die beste?',
        'closes_at' => now()->addDays(7),
        ...$attributes,
    ]);

    foreach ($labels as $position => $label) {
        PollOption::factory()->create(['poll_id' => $poll->id, 'label' => $label, 'position' => $position]);
    }

    return $poll->refresh();
}

/** @param  array<string, mixed>  $poll */
function forumPollsTestStart(User $member, Forum $forum, array $poll)
{
    $component = Livewire::actingAs($member)->test(NewThread::class, ['forum' => $forum])
        ->set('title', 'Eine Frage an alle')
        ->set('data.body', '<p>Was meint ihr?</p>');

    foreach ($poll as $key => $value) {
        $component->set($key, $value);
    }

    return $component->call('create');
}

function forumPollsTestVote(User $user, Poll $poll, PollOption $option): PollVote
{
    return app(CastVote::class)->handle($user, $poll, $option);
}

function forumPollsTestError(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('a thread with a poll can be started only in forums that allow polls', function () {
    $member = User::factory()->create();
    $allowed = forumPollsTestForum(true);

    forumPollsTestStart($member, $allowed, [
        'withPoll' => true, 'pollQuestion' => '  Lieblingsserie?  ', 'pollOptions' => ['  Voyager ', 'Picard'], 'pollVotersPublic' => true,
    ])->assertHasNoErrors();

    $poll = Poll::query()->sole();
    expect($poll->thread_id)->toBe(ForumThread::query()->sole()->id)
        ->and($poll->user_id)->toBe($member->id)
        ->and($poll->title)->toBe('Lieblingsserie?')
        ->and($poll->voters_public)->toBeTrue()
        ->and($poll->is_legacy)->toBeFalse()
        ->and($poll->closes_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()))->toBeTrue()
        ->and($poll->options()->orderBy('position')->pluck('label')->all())->toBe(['Voyager', 'Picard']);

    $denied = forumPollsTestForum(false);
    forumPollsTestStart($member, $denied, ['withPoll' => true, 'pollQuestion' => 'Frage?', 'pollOptions' => ['A', 'B']])
        ->assertHasErrors(['poll']);

    expect(Poll::query()->count())->toBe(1)
        ->and(ForumThread::query()->count())->toBe(1);
});

it('starts a thread without a poll when the section stays closed', function () {
    forumPollsTestStart(User::factory()->create(), forumPollsTestForum(), ['pollQuestion' => 'ignoriert'])->assertHasNoErrors();

    expect(Poll::query()->count())->toBe(0)->and(ForumThread::query()->count())->toBe(1);
});

it('it requires 2 to 10 distinct non-empty options', function () {
    $member = User::factory()->create();
    $forum = forumPollsTestForum();
    $try = fn (array $poll) => forumPollsTestStart($member, $forum, ['withPoll' => true, 'pollQuestion' => 'Frage?', ...$poll]);

    $try(['pollOptions' => ['Nur eine']])->assertHasErrors(['poll_options']);
    $try(['pollOptions' => ['A', '   ']])->assertHasErrors(['poll_options.1']);
    $try(['pollOptions' => ['Voyager', ' voyager ']])->assertHasErrors(['poll_options.1']);
    $try(['pollOptions' => range(1, 11)])->assertHasErrors(['poll_options']);
    $try(['pollOptions' => ['A', str_repeat('x', 256)]])->assertHasErrors(['poll_options.1']);
    $try(['pollOptions' => ['A', 'B'], 'pollQuestion' => ''])->assertHasErrors(['poll_question']);
    $try(['pollOptions' => ['A', 'B'], 'pollQuestion' => str_repeat('x', 256)])->assertHasErrors(['poll_question']);
    $try(['pollOptions' => ['A', 'B', 'C'], 'pollMajority' => '1'])->assertHasErrors(['poll_majority']);
    $try(['pollOptions' => ['A', 'B'], 'pollMajority' => '5'])->assertHasErrors(['poll_majority']);

    expect(Poll::query()->count())->toBe(0)->and(ForumThread::query()->count())->toBe(0);

    $try(['pollOptions' => range(1, 10)])->assertHasNoErrors();
    expect(PollOption::query()->count())->toBe(10);
    expect(PollRules::OPTIONS_FORUM)->toBe([2, 10])->and(PollRules::OPTIONS_COMMUNITY)->toBe([2, 20]);
});

it('stores needs_majority on the chosen option with exactly two options', function () {
    forumPollsTestStart(User::factory()->create(), forumPollsTestForum(), [
        'withPoll' => true, 'pollQuestion' => 'Ändern?', 'pollOptions' => ['Ja', 'Nein'], 'pollMajority' => '0',
    ])->assertHasNoErrors();

    expect(PollOption::query()->orderBy('position')->pluck('needs_majority')->all())->toBe([true, false]);
});

it('a member votes once and earns 5 points', function () {
    $poll = forumPollsTestPoll();
    $member = User::factory()->create(['points' => 0]);
    $option = $poll->options()->orderBy('position')->first();

    $vote = forumPollsTestVote($member, $poll, $option);

    expect($vote->user_id)->toBe($member->id)
        ->and($vote->option_id)->toBe($option->id)
        ->and($option->refresh()->votes_count)->toBe(1)
        ->and($poll->refresh()->votes_count)->toBe(1)
        ->and($member->fresh()->points)->toBe(5);

    $booking = PointTransaction::query()->sole();
    expect($booking->reason)->toBe(PointReason::PollVote)
        ->and($booking->subject_type)->toBe($vote->getMorphClass())
        ->and($booking->subject_id)->toBe($vote->id);
});

it('it rejects votes after 7 days, in closed threads, by the author, twice or for a foreign option', function () {
    $member = User::factory()->create(['points' => 0]);

    $expired = forumPollsTestPoll(attributes: ['closes_at' => now()->subMinute()]);
    $closedThread = forumPollsTestPoll();
    $closedThread->thread->update(['is_closed' => true]);
    $own = forumPollsTestPoll();
    $voted = forumPollsTestPoll();
    $foreign = forumPollsTestPoll();
    $unverified = forumPollsTestPoll();

    $first = fn (Poll $poll) => $poll->options()->orderBy('position')->first();
    forumPollsTestVote($member, $voted, $first($voted));

    expect(forumPollsTestError(fn () => forumPollsTestVote($member, $expired, $first($expired))))->toHaveKey('poll')
        ->and(forumPollsTestError(fn () => forumPollsTestVote($member, $closedThread, $first($closedThread))))->toHaveKey('poll')
        ->and(forumPollsTestError(fn () => forumPollsTestVote($own->author, $own, $first($own))))->toHaveKey('poll')
        ->and(forumPollsTestError(fn () => forumPollsTestVote($member, $voted, $voted->options()->orderByDesc('position')->first())))->toHaveKey('poll')
        ->and(forumPollsTestError(fn () => forumPollsTestVote($member, $foreign, $first($expired))))->toHaveKey('option')
        ->and(forumPollsTestError(fn () => forumPollsTestVote(User::factory()->unverified()->create(), $unverified, $first($unverified))))->toHaveKey('poll');

    expect(PollVote::query()->count())->toBe(1)
        ->and(PointTransaction::query()->count())->toBe(1)
        ->and($member->fresh()->points)->toBe(5)
        ->and($voted->refresh()->votes_count)->toBe(1);
});

it('turns a unique violation of a concurrent vote into the duplicate message without points', function () {
    $poll = forumPollsTestPoll();
    $member = User::factory()->create(['points' => 0]);
    $option = $poll->options()->first();

    // The guard passed; a concurrent request commits its vote right before ours is inserted.
    Event::listen('eloquent.creating: '.PollVote::class, function () use ($poll, $option, $member): void {
        DB::table('poll_votes')->insert(['poll_id' => $poll->id, 'option_id' => $option->id, 'user_id' => $member->id, 'created_at' => now()]);
    });

    try {
        $errors = forumPollsTestError(fn () => forumPollsTestVote($member, $poll, $option));
    } finally {
        Event::forget('eloquent.creating: '.PollVote::class);
    }

    expect($errors)->toHaveKey('poll')
        ->and($errors['poll'][0])->toBe('Du hast in dieser Umfrage schon abgestimmt.')
        ->and(PointTransaction::query()->count())->toBe(0)
        ->and($member->fresh()->points)->toBe(0);
});

it('keeps no vote and no counter when the point booking fails', function () {
    $poll = forumPollsTestPoll();
    $member = User::factory()->create(['points' => 0]);
    $option = $poll->options()->first();

    Event::listen('eloquent.creating: '.PointTransaction::class, fn () => throw new RuntimeException('Buchung fehlgeschlagen'));

    try {
        expect(fn () => forumPollsTestVote($member, $poll, $option))->toThrow(RuntimeException::class);
    } finally {
        Event::forget('eloquent.creating: '.PointTransaction::class);
    }

    expect(PollVote::query()->count())->toBe(0)
        ->and($option->fresh()->votes_count)->toBe(0)
        ->and($poll->fresh()->votes_count)->toBe(0);

    // The member can vote afterwards.
    forumPollsTestVote($member, $poll, $option);
    expect(PollVote::query()->count())->toBe(1)->and($member->fresh()->points)->toBeGreaterThanOrEqual(5);
});

it('results are visible after voting, after closing and on request', function () {
    $poll = forumPollsTestPoll(labels: ['Ja', 'Nein']);
    $member = User::factory()->create();
    $other = User::factory()->create();
    $option = $poll->options()->orderBy('position')->first();

    Livewire::actingAs($member)->test(PollBox::class, ['poll' => $poll])
        ->assertSee('Welche Folge ist die beste?')
        ->assertSeeHtml('data-test="poll-form"')
        ->assertDontSeeHtml('data-test="poll-results"')
        ->set('choice', (string) $option->id)
        ->call('vote')
        ->assertHasNoErrors()
        ->assertSeeHtml('data-test="poll-results"')
        ->assertDontSeeHtml('data-test="poll-form"')
        ->assertSee('Deine Wahl')
        ->assertSeeText('100 %')
        ->assertSeeText('1 Stimme');

    Livewire::actingAs($other)->test(PollBox::class, ['poll' => $poll])
        ->assertDontSeeHtml('data-test="poll-results"')
        ->call('showResults')
        ->assertSeeHtml('data-test="poll-results"');

    $poll->update(['closes_at' => now()->subMinute()]);
    Livewire::actingAs($other)->test(PollBox::class, ['poll' => $poll->fresh()])
        ->assertSeeHtml('data-test="poll-results"')
        ->assertDontSeeHtml('data-test="poll-form"')
        ->assertSee('Beendet');

    Livewire::test(PollBox::class, ['poll' => $poll->fresh()])->assertSeeHtml('data-test="poll-results"');
});

it('shows the end date while open and asks guests to log in', function () {
    $poll = forumPollsTestPoll();

    Livewire::test(PollBox::class, ['poll' => $poll])
        ->assertSee('Endet am')
        ->assertSee('Melde dich an')
        ->assertDontSeeHtml('data-test="poll-submit"');
});

it('percentages refer to the votes cast', function () {
    $poll = forumPollsTestPoll(labels: ['Eins', 'Zwei', 'Drei']);
    [$one, $two, $three] = $poll->options()->orderBy('position')->get()->all();

    foreach ([$one, $one, $one, $two] as $option) {
        forumPollsTestVote(User::factory()->create(), $poll, $option);
    }

    $html = Livewire::actingAs(User::factory()->create())->test(PollBox::class, ['poll' => $poll->fresh()])
        ->call('showResults')
        ->assertSeeText('75 %')
        ->assertSeeText('25 %')
        ->assertSeeText('0 %')
        ->assertSeeText('3 Stimmen')
        ->assertSeeText('1 Stimme')
        ->assertSeeText('0 Stimmen');

    expect($poll->fresh()->votes_count)->toBe(4)->and($three->fresh()->votes_count)->toBe(0);
});

it('marks the option that needs an absolute majority', function () {
    $poll = forumPollsTestPoll();
    $poll->options()->orderBy('position')->first()->update(['needs_majority' => true]);

    Livewire::actingAs(User::factory()->create())->test(PollBox::class, ['poll' => $poll])
        ->assertSee('Absolute Mehrheit nötig')
        ->call('showResults')
        ->assertSee('Absolute Mehrheit nötig');
});

it('the voter list appears only when voters are public', function () {
    $public = forumPollsTestPoll(attributes: ['voters_public' => true]);
    $private = forumPollsTestPoll();
    $anna = User::factory()->create(['name' => 'Anna Abstimmerin']);
    $hidden = User::factory()->unverified()->create(['name' => 'Ohne Profil']);

    forumPollsTestVote($anna, $public, $public->options()->first());
    forumPollsTestVote($anna, $private, $private->options()->first());
    PollVote::factory()->create(['poll_id' => $public->id, 'option_id' => $public->options()->first()->id, 'user_id' => $hidden->id]);
    PollVote::factory()->create(['poll_id' => $public->id, 'option_id' => $public->options()->first()->id, 'user_id' => null, 'voter_name' => 'Gast <b>x</b>']);

    Livewire::actingAs($anna)->test(PollBox::class, ['poll' => $public->fresh()])
        ->assertSeeHtml('data-test="poll-voters-toggle"')
        ->assertDontSee('Anna Abstimmerin')
        ->call('toggleVoters')
        ->assertSeeHtml('data-test="poll-voters"')
        ->assertSee('Anna Abstimmerin')
        ->assertSeeHtml('href="'.$anna->profileUrl().'"')
        ->assertDontSeeHtml('href="/mitglieder/Ohne')
        ->assertSee('Gast &lt;b&gt;x&lt;/b&gt;', false);

    Livewire::actingAs($anna)->test(PollBox::class, ['poll' => $private->fresh()])
        ->assertDontSeeHtml('data-test="poll-voters-toggle"')
        ->call('toggleVoters')
        ->assertDontSee('Anna Abstimmerin');
});

it('the thread list marks threads with a poll', function () {
    $poll = forumPollsTestPoll();
    $other = ForumThread::factory()->for($poll->thread->forum)->createQuietly(['title' => 'Ohne Abstimmung']);

    $html = $this->get('/forum/'.$poll->thread->forum->slug)->assertOk()->getContent();

    expect(substr_count($html, 'data-test="thread-poll"'))->toBe(1);
    $this->get($poll->thread->url())->assertOk()->assertSee('Welche Folge ist die beste?');
});

it('poll texts are escaped', function () {
    $poll = forumPollsTestPoll(labels: ['<script>alert(1)</script>', '<b>fett</b>'], attributes: ['title' => '<img src=x onerror=alert(2)>']);

    $response = Livewire::actingAs(User::factory()->create())->test(PollBox::class, ['poll' => $poll])->call('showResults');
    $html = $response->html();

    expect($html)->not->toContain('<script>alert(1)')
        ->and($html)->not->toContain('<img src=x')
        ->and($html)->not->toContain('<b>fett</b>')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('a poll uses the forum author display', function () {
    $author = User::factory()->create(['name' => 'Autorin Anna']);
    $poll = forumPollsTestPoll($author);

    expect($poll->authorLabel())->toBe('Autorin Anna')
        ->and($poll->authorProfileUrl())->toBe($author->profileUrl());
});

it('a community poll is open only while it is the newest of its author', function () {
    $author = User::factory()->create();
    $old = Poll::factory()->create(['user_id' => $author->id, 'thread_id' => null, 'created_at' => now()->subDays(8)]);
    expect($old->isOpen())->toBeTrue();

    $new = Poll::factory()->create(['user_id' => $author->id, 'thread_id' => null]);
    expect($new->isOpen())->toBeTrue()->and($old->fresh()->isOpen())->toBeFalse();
});

it('keeps the query count of the thread list constant with polls', function () {
    $forum = forumPollsTestForum();
    $make = fn () => Poll::factory()->create(['thread_id' => ForumThread::factory()->for($forum)->createQuietly()->id]);
    $make();

    assertQueryCountStable('/forum/'.$forum->slug, fn () => collect(range(1, 5))->each($make));
});
