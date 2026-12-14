<?php

use App\Import\ImporterRegistry;
use App\Import\Importers\PollImporter;
use App\Models\Forum;
use App\Models\ForumThread;
use App\Models\Poll;
use App\Models\PollComment;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

/*
 * Alle Werte sind erfunden. Zeitstempel sind Unix-Sekunden wie in der Altdatenbank.
 */
const POLL_IMPORT_TIME = 1_200_000_000;

beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    config(['stvc.legacy.public_html' => base_path('tests/Fixtures/Legacy/public_html')]);
});

/** @return array<string, User> */
function pollImportMembers(array $nicknames): array
{
    foreach ($nicknames as $nickname) {
        test()->legacyCommunityRow('users', [
            'nickname' => 'raw:'.$nickname,
            'passwort' => 'raw:xyGeheimHash',
            'zeit' => 1_000_000_000,
            'letzterlogin' => 1_100_000_000,
        ]);
    }

    runImportersOnly(['members'], storage_path('framework/testing/poll-import-members.json'));

    return collect($nicknames)->mapWithKeys(fn (string $nickname) => [$nickname => User::query()->where('name', $nickname)->firstOrFail()])->all();
}

/** @param  array<string, mixed>  $values */
function pollImportPoll(array $values = []): int
{
    return test()->legacyPollRow('umfragen', [
        'nickname' => 'raw:Anna',
        'ziel_nickname' => '',
        'forum_thema_id' => 0,
        'titel' => 'Lieblingsserie',
        'optionenanzahl' => 2,
        'teilnahmen' => 0,
        'offenlegung' => 0,
        'zeit' => POLL_IMPORT_TIME,
        ...$values,
    ]);
}

function pollImportOption(int $poll, string $label, string $majority = '0'): int
{
    return test()->legacyPollRow('optionen', ['umfrage_id' => $poll, 'bezeichnung' => $label, 'zustimmungen' => 99, 'mehrheitsentscheidung' => $majority]);
}

function pollImportVote(int $poll, int $option, string $nickname, int $time = POLL_IMPORT_TIME + 10): int
{
    return test()->legacyPollRow('abstimmungen', ['umfrage_id' => $poll, 'optionen_id' => $option, 'nickname' => 'raw:'.$nickname, 'zeit' => $time]);
}

function pollImportComment(int $poll, string $nickname, string $text, int $time = POLL_IMPORT_TIME + 20): int
{
    return test()->legacyPollRow('kommentare', ['umfrage_id' => $poll, 'nickname' => 'raw:'.$nickname, 'kommentar' => $text, 'zeit' => $time]);
}

function pollImportRun(): array
{
    return runImportersOnly(['polls'], storage_path('framework/testing/poll-import.json'));
}

/** @return array<string, int> */
function pollSkipReasons(array $report): array
{
    return collect($report['skip_reasons'])->where('type', 'polls')->pluck('count', 'reason')->all();
}

it('runs after the point statistics', function () {
    $keys = app(ImporterRegistry::class)->keys();

    expect(array_search('polls', $keys, true))->toBe(array_search('point_statistics', $keys, true) + 1)
        ->and(app(ImporterRegistry::class)->map()['polls'])->toBe(PollImporter::class);
});

it('imports community and forum polls with options, votes and comments and recounts the counters', function () {
    $users = pollImportMembers(['Anna', 'Bert', 'Carla']);
    $thread = ForumThread::factory()->for(Forum::factory())->createQuietly(['id' => 4711]);

    $community = pollImportPoll(['offenlegung' => 1]);
    $one = pollImportOption($community, 'Voyager');
    $two = pollImportOption($community, 'Enterprise', '1');
    pollImportVote($community, $one, 'Bert');
    pollImportVote($community, $one, 'Carla');
    pollImportVote($community, $two, 'Gast');
    pollImportComment($community, 'Bert', 'Gute Frage');
    pollImportComment($community, 'Unbekannt', 'Ohne Konto');

    $forum = pollImportPoll(['forum_thema_id' => 4711, 'titel' => 'Welche Folge?', 'nickname' => 'raw:Ehemalig', 'zeit' => POLL_IMPORT_TIME + 1000]);
    $folge = pollImportOption($forum, 'Folge 1');
    pollImportOption($forum, 'Folge 2');
    pollImportVote($forum, $folge, 'Anna');

    $report = pollImportRun();

    $communityPoll = Poll::findByLegacy(PollImporter::SOURCE, $community);
    $forumPoll = Poll::findByLegacy(PollImporter::SOURCE, $forum);

    expect($report['counts']['polls']['created'])->toBe(2)
        ->and($communityPoll->user_id)->toBe($users['Anna']->id)
        ->and($communityPoll->author_name)->toBeNull()
        ->and($communityPoll->thread_id)->toBeNull()
        ->and($communityPoll->title)->toBe('Lieblingsserie')
        ->and($communityPoll->voters_public)->toBeTrue()
        ->and($communityPoll->closes_at)->toBeNull()
        ->and($communityPoll->is_legacy)->toBeTrue()
        ->and($communityPoll->created_at->timestamp)->toBe(POLL_IMPORT_TIME)
        ->and($communityPoll->votes_count)->toBe(3)
        ->and($communityPoll->options->pluck('label')->all())->toBe(['Voyager', 'Enterprise'])
        ->and($communityPoll->options->pluck('votes_count')->all())->toBe([2, 1])
        ->and($communityPoll->options->pluck('needs_majority')->all())->toBe([false, true])
        ->and($communityPoll->votes->whereNotNull('user_id')->pluck('user_id')->sort()->values()->all())->toBe(collect([$users['Bert']->id, $users['Carla']->id])->sort()->values()->all())
        ->and($communityPoll->votes->firstWhere('voter_name', 'Gast')->user_id)->toBeNull()
        ->and($communityPoll->votes->firstWhere('voter_name', 'Gast')->created_at->timestamp)->toBe(POLL_IMPORT_TIME + 10)
        ->and($communityPoll->comments->pluck('body')->all())->toBe(['Gute Frage', 'Ohne Konto'])
        ->and($communityPoll->comments->first()->user_id)->toBe($users['Bert']->id)
        ->and($communityPoll->comments->last()->user_id)->toBeNull()
        ->and($communityPoll->comments->last()->author_name)->toBe('Unbekannt')
        ->and($communityPoll->comments->last()->is_legacy)->toBeTrue()
        ->and($forumPoll->thread_id)->toBe($thread->id)
        ->and($forumPoll->user_id)->toBeNull()
        ->and($forumPoll->author_name)->toBe('Ehemalig')
        ->and($forumPoll->voters_public)->toBeFalse()
        ->and($forumPoll->closes_at->timestamp)->toBe(POLL_IMPORT_TIME + 1000 + 7 * 86400)
        ->and($forumPoll->votes_count)->toBe(1)
        ->and(PollOption::query()->count())->toBe(4)
        ->and(PollVote::query()->count())->toBe(4);
});

it('falls back to a community poll when the forum thread does not exist and reports threads without poll', function () {
    pollImportMembers(['Anna']);
    $poll = pollImportPoll(['forum_thema_id' => 999, 'titel' => 'Verwaist']);
    pollImportOption($poll, 'Ja');

    $forum = Forum::factory()->create();
    // Alt-Forum: zwei Themen mit Umfrage-Optionen, eines davon ohne umfragen-Zeile; eines ohne Umfrage.
    $this->legacyForumRow('themen', ['forum_id' => $forum->id, 'titel' => 'Mit Umfrage', 'umfrageoptionen' => 2]);
    $orphan = $this->legacyForumRow('themen', ['forum_id' => $forum->id, 'titel' => 'Ohne Umfrage', 'umfrageoptionen' => 3]);
    $this->legacyForumRow('themen', ['forum_id' => $forum->id, 'titel' => 'Normal', 'umfrageoptionen' => 0]);
    pollImportPoll(['forum_thema_id' => 1, 'titel' => 'Zum ersten Thema']);

    $report = pollImportRun();

    $imported = Poll::findByLegacy(PollImporter::SOURCE, $poll);
    $warnings = collect($report['warnings'] ?? [])->where('type', 'polls');

    expect($imported->thread_id)->toBeNull()
        ->and($imported->closes_at)->toBeNull()
        ->and($warnings->contains(fn (array $w) => str_contains($w['message'], '999')))->toBeTrue()
        ->and($report['metrics']['polls']['themen_ohne_umfrage'])->toBe(1)
        ->and($warnings->contains(fn (array $w) => $w['legacy_ref'] === 'themen_ohne_umfrage' && str_contains($w['message'], (string) $orphan)))->toBeTrue();
});

it('decodes urlencoded latin1 texts', function () {
    pollImportMembers(['Anna']);
    $poll = pollImportPoll(['titel' => 'raw:Gr%FCn%20%26amp%3B%20Gold%3F']);
    $option = pollImportOption($poll, 'raw:K%E4se%20%26uuml%3Bberall');
    pollImportVote($poll, $option, 'Anna');
    pollImportComment($poll, 'Anna', 'raw:Sch%F6ne%20Gr%FC%DFe');

    pollImportRun();

    $imported = Poll::findByLegacy(PollImporter::SOURCE, $poll);

    expect($imported->title)->toBe('Grün & Gold?')
        ->and($imported->options->first()->label)->toBe('Käse überall')
        ->and($imported->comments->first()->body)->toBe('Schöne Grüße');
});

it('skips votes whose option belongs to another poll and counts them', function () {
    $users = pollImportMembers(['Anna', 'Bert']);
    $first = pollImportPoll();
    $a = pollImportOption($first, 'A');
    $second = pollImportPoll(['titel' => 'Zweite']);
    $b = pollImportOption($second, 'B');
    pollImportVote($first, $a, 'Bert');
    pollImportVote($first, $b, 'Anna');
    // Zweite Stimme desselben Mitglieds in derselben Umfrage.
    pollImportVote($first, $a, 'Bert');

    $report = pollImportRun();

    expect(PollVote::query()->count())->toBe(1)
        ->and(Poll::findByLegacy(PollImporter::SOURCE, $first)->votes_count)->toBe(1)
        ->and(Poll::findByLegacy(PollImporter::SOURCE, $second)->votes_count)->toBe(0)
        ->and(pollSkipReasons($report))->toBe(['stimme_falsche_option' => 1, 'stimme_doppelt' => 1]);
});

it('leaves everything unchanged on a second run', function () {
    pollImportMembers(['Anna', 'Bert']);
    ForumThread::factory()->for(Forum::factory())->createQuietly(['id' => 4711]);
    $community = pollImportPoll();
    $one = pollImportOption($community, 'Voyager');
    pollImportOption($community, 'Enterprise');
    pollImportVote($community, $one, 'Bert');
    pollImportVote($community, $one, 'Gast');
    pollImportComment($community, 'Bert', 'Hallo');
    pollImportPoll(['forum_thema_id' => 4711, 'titel' => 'Forum']);

    pollImportRun();
    $before = [Poll::query()->orderBy('id')->get()->toArray(), PollOption::query()->orderBy('id')->get()->toArray(), PollVote::query()->orderBy('id')->get()->toArray(), PollComment::query()->orderBy('id')->get()->toArray()];
    $report = pollImportRun();

    expect($report['counts']['polls']['created'])->toBe(0)
        ->and($report['counts']['polls']['updated'])->toBe(0)
        ->and($report['counts']['polls']['errors'])->toBe(0)
        ->and(pollSkipReasons($report))->toBe(['unchanged' => 2])
        ->and([Poll::query()->orderBy('id')->get()->toArray(), PollOption::query()->orderBy('id')->get()->toArray(), PollVote::query()->orderBy('id')->get()->toArray(), PollComment::query()->orderBy('id')->get()->toArray()])->toBe($before);
});

it('does not restore a soft-deleted poll or its comments', function () {
    pollImportMembers(['Anna', 'Bert']);
    $legacy = pollImportPoll();
    pollImportOption($legacy, 'A');
    pollImportComment($legacy, 'Bert', 'Hallo');
    $other = pollImportPoll(['titel' => 'Andere']);
    pollImportOption($other, 'B');
    pollImportComment($other, 'Bert', 'Zweiter');

    pollImportRun();

    Poll::findByLegacy(PollImporter::SOURCE, $legacy)->delete();
    PollComment::query()->where('poll_id', Poll::findByLegacy(PollImporter::SOURCE, $other)->id)->first()->delete();

    $report = pollImportRun();

    expect(Poll::query()->count())->toBe(1)
        ->and(Poll::withTrashed()->count())->toBe(2)
        ->and(Poll::findByLegacy(PollImporter::SOURCE, $legacy)->trashed())->toBeTrue()
        ->and(PollComment::withTrashed()->count())->toBe(2)
        ->and(PollComment::query()->count())->toBe(1)
        ->and(pollSkipReasons($report))->toBe(['deleted' => 1, 'unchanged' => 1]);
});

it('keeps local votes in the counters of a rerun', function () {
    $users = pollImportMembers(['Anna', 'Bert', 'Carla']);
    $poll = pollImportPoll();
    $option = pollImportOption($poll, 'A');
    pollImportVote($poll, $option, 'Bert');

    pollImportRun();

    $imported = Poll::findByLegacy(PollImporter::SOURCE, $poll);
    PollVote::query()->create(['poll_id' => $imported->id, 'option_id' => $imported->options->first()->id, 'user_id' => $users['Carla']->id, 'created_at' => now()]);

    pollImportRun();

    expect($imported->fresh()->votes_count)->toBe(2)
        ->and($imported->options()->first()->votes_count)->toBe(2);
});

it('imports votes and comments with an empty nickname as anonymous, stable on rerun', function () {
    pollImportMembers(['Anna']);
    $poll = pollImportPoll(['zeit' => 0]);
    $option = pollImportOption($poll, 'A');
    pollImportVote($poll, $option, '', 0);
    pollImportVote($poll, $option, '', 0);
    pollImportComment($poll, '', 'Anonym', 0);

    $first = pollImportRun();
    $second = pollImportRun();

    $imported = Poll::findByLegacy(PollImporter::SOURCE, $poll);

    expect(PollVote::query()->count())->toBe(2)
        ->and($imported->votes_count)->toBe(2)
        ->and(PollVote::query()->whereNull('voter_name')->whereNull('user_id')->count())->toBe(2)
        ->and(PollComment::query()->count())->toBe(1)
        ->and(PollComment::query()->first()->author_name)->toBeNull()
        ->and(pollSkipReasons($first))->toBe([])
        ->and($second['counts']['polls']['updated'])->toBe(0)
        ->and(pollSkipReasons($second))->toBe(['unchanged' => 1])
        ->and(collect($first['warnings'])->pluck('legacy_ref')->all())->not->toContain('nickname:Unbekannt');
});
