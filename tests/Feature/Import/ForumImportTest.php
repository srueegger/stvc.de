<?php

use App\Forum\Actions\AnonymizeOwnPosts;
use App\Forum\ForumAccess;
use App\Forum\Legacy\LegacyPostConverter;
use App\Import\Importers\ForumPostImporter;
use App\Import\Importers\MemberImporter;
use App\Import\Legacy\LegacyNickname;
use App\Models\Forum;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumSubscription;
use App\Models\ForumThread;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

/*
 * Alle Werte sind erfunden. Zeitstempel sind Unix-Sekunden wie in der Altdatenbank.
 */
const FORUM_IMPORT_TIME = 1_150_000_000;

beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    config(['stvc.legacy.public_html' => base_path('tests/Fixtures/Legacy/public_html')]);
});

/**
 * Mitglieder und Forum importieren (Reihenfolge wie im Import).
 *
 * @return array<string, mixed>
 */
function forumImportRun(): array
{
    return runImportersOnly(
        ['members', 'forum_structure', 'forum_threads', 'forum_posts', 'forum_subscriptions'],
        storage_path('framework/testing/forum-import.json'),
    );
}

function forumImportMember(string $nickname): User
{
    $id = test()->legacyCommunityRow('users', [
        'nickname' => 'raw:'.$nickname,
        'passwort' => 'raw:xyGeheimHash',
        'zeit' => 1_000_000_000,
        'letzterlogin' => 1_100_000_000,
    ]);
    runImportersOnly(['members'], storage_path('framework/testing/forum-import-members.json'));

    return User::findByLegacy(MemberImporter::SOURCE, $id);
}

/**
 * @param  array<string, mixed>  $values
 */
function forumImportForum(int $id, int $category, string $title, array $values = []): void
{
    test()->legacyForumRow('foren', [
        'id' => $id,
        'kategorie_id' => $category,
        'reihenfolge' => 1,
        'titel' => $title,
        'beschreibung' => '',
        'themenanzahl' => 7,
        'beitragsanzahl' => 77,
        'moderatoren' => 'raw:',
        'umfragen_erlauben' => '0',
        'exklusiv' => '0',
        'spezial' => null,
        ...$values,
    ]);
}

/**
 * @param  array<string, mixed>  $values
 */
function forumImportThread(int $id, int $forum, array $values = []): void
{
    test()->legacyForumRow('themen', [
        'id' => $id,
        'forum_id' => $forum,
        'titel' => "Thema {$id}",
        'beschreibung' => '-',
        'autor' => 'raw:altnick',
        'antworten' => 0,
        'aufrufe' => 5,
        'punkteproeintrag' => -1,
        'erstellungszeit' => FORUM_IMPORT_TIME,
        'aktiv' => 1,
        'wichtig' => 0,
        ...$values,
    ]);
}

/**
 * @param  array<string, mixed>  $values
 */
function forumImportPost(int $id, int $thread, string $text, array $values = []): void
{
    test()->legacyForumRow('beitraege', [
        'id' => $id,
        'thema_id' => $thread,
        'autor' => 'raw:altnick',
        'betreff' => '',
        'beitrag' => $text,
        'zeit' => FORUM_IMPORT_TIME + $id,
        'editieren' => null,
        'ersterbeitrag' => 0,
        ...$values,
    ]);
}

/** Kategorie, ein Forum mit Moderator altnick, ein Thema mit zwei Beiträgen. */
function forumImportBasics(): void
{
    test()->legacyForumRow('kategorien', ['id' => 1, 'reihenfolge' => 2, 'kategoriename' => 'Allgemeines']);
    forumImportForum(10, 1, 'Raumschiffe & Technik', ['moderatoren' => 'raw:#altnick#']);
    forumImportThread(100, 10);
    forumImportPost(1000, 100, 'Erster Beitrag');
    forumImportPost(1001, 100, 'Zweiter Beitrag');
}

/**
 * @param  array<string, mixed>  $report
 * @return array{created:int, updated:int, skipped:int, warnings:int, errors:int}
 */
function forumImportCounts(array $report, string $type): array
{
    return $report['counts'][$type] ?? ['created' => 0, 'updated' => 0, 'skipped' => 0, 'warnings' => 0, 'errors' => 0];
}

it('imports categories and forums with ids, order and access', function () {
    test()->legacyForumRow('kategorien', ['id' => 1, 'reihenfolge' => 2, 'kategoriename' => 'Allgemeines']);
    test()->legacyForumRow('kategorien', ['id' => 2, 'reihenfolge' => 1, 'kategoriename' => 'Intern & Mehr']);
    forumImportForum(10, 1, 'Raumschiffe & Technik', ['reihenfolge' => 3, 'beschreibung' => 'Über Warp']);
    forumImportForum(11, 2, 'Rat', ['spezial' => 'schiffsrat', 'exklusiv' => '1', 'umfragen_erlauben' => '1']);
    forumImportForum(12, 2, 'Moderation', ['spezial' => 'moderation', 'exklusiv' => '1']);
    forumImportForum(13, 2, 'Verwaltung', ['spezial' => 'administration', 'exklusiv' => '1']);
    forumImportForum(14, 2, 'Geheim', ['spezial' => '', 'exklusiv' => '1']);
    forumImportForum(15, 1, 'Events', ['spezial' => 'event']);

    $report = forumImportRun();

    $category = ForumCategory::query()->find(2);
    $forum = Forum::query()->find(10);

    expect(ForumCategory::query()->count())->toBe(2)
        ->and($category->name)->toBe('Intern & Mehr')
        ->and($category->position)->toBe(1)
        ->and($category->is_legacy)->toBeTrue()
        ->and($forum->category_id)->toBe(1)
        ->and($forum->name)->toBe('Raumschiffe & Technik')
        ->and($forum->description)->toBe('Über Warp')
        ->and($forum->slug)->toBe('raumschiffe-technik')
        ->and($forum->position)->toBe(3)
        ->and($forum->polls_allowed)->toBeFalse()
        ->and($forum->is_legacy)->toBeTrue()
        ->and(Forum::query()->find(11)->polls_allowed)->toBeTrue()
        ->and(Forum::query()->orderBy('id')->pluck('access', 'id')->all())->toBe([
            10 => ForumAccess::All,
            11 => ForumAccess::Admins,
            12 => ForumAccess::Moderators,
            13 => ForumAccess::Admins,
            14 => ForumAccess::Moderators,
            15 => ForumAccess::All,
        ])
        ->and(forumImportCounts($report, 'forum_categories')['created'])->toBe(2)
        ->and(forumImportCounts($report, 'forum_structure')['created'])->toBe(6);
});

it('keeps name, description and position of a locally modified category', function () {
    forumImportBasics();
    forumImportRun();

    ForumCategory::query()->whereKey(1)->update([
        'name' => 'Lokal', 'description' => 'Lokale Beschreibung', 'position' => 7, 'locally_modified_at' => now(),
    ]);
    DB::connection('legacy_forum')->table('kategorien')->where('id', 1)->update(['kategoriename' => 'Anders', 'reihenfolge' => 4]);

    $report = forumImportRun();

    $category = ForumCategory::query()->find(1);
    expect($category->name)->toBe('Lokal')
        ->and($category->description)->toBe('Lokale Beschreibung')
        ->and($category->position)->toBe(7)
        ->and(forumImportCounts($report, 'forum_categories')['updated'])->toBe(0)
        ->and(collect($report['skip_reasons'])->where('type', 'forum_categories')->pluck('count', 'reason')->all())
        ->toBe(['locally_modified' => 1]);
});

it('assigns forum moderators by nickname', function () {
    $altnick = forumImportMember('altnick');
    forumImportBasics();

    forumImportRun();

    expect(Forum::query()->find(10)->moderators()->pluck('users.id')->all())->toBe([$altnick->id]);
});

it('keeps legacy moderator assignments pending until confirmed, and the confirmation on a re-import', function () {
    $altnick = forumImportMember('altnick');
    forumImportBasics();

    forumImportRun();

    $confirmed = fn (): array => DB::table('forum_moderator')->where('forum_id', 10)->pluck('confirmed_at', 'user_id')->all();
    expect($confirmed())->toBe([$altnick->id => null]);

    DB::table('forum_moderator')->where('forum_id', 10)->update(['confirmed_at' => '2026-12-01 10:00:00']);
    forumImportRun();

    expect($confirmed())->toBe([$altnick->id => '2026-12-01 10:00:00']);
});

it('keeps everything the backend edits on a locally modified forum, only counters change', function () {
    forumImportMember('altnick');
    forumImportBasics();
    test()->legacyForumRow('kategorien', ['id' => 2, 'reihenfolge' => 1, 'kategoriename' => 'Andere']);
    forumImportRun();

    Forum::query()->whereKey(10)->update([
        'name' => 'Neu benannt', 'description' => 'Lokal', 'access' => 'admins', 'position' => 9,
        'category_id' => 2, 'polls_allowed' => true, 'points_per_post' => 70, 'locally_modified_at' => now(),
    ]);
    DB::table('forum_moderator')->delete();
    DB::connection('legacy_forum')->table('foren')->where('id', 10)->update([
        'titel' => 'Anders', 'beschreibung' => 'Alt', 'reihenfolge' => 5, 'kategorie_id' => 1,
        'umfragen_erlauben' => '0', 'spezial' => 'moderation',
    ]);
    forumImportPost(1002, 100, 'Neuer Beitrag');

    $report = forumImportRun();

    $forum = Forum::query()->find(10);
    expect($forum->name)->toBe('Neu benannt')
        ->and($forum->description)->toBe('Lokal')
        ->and($forum->access)->toBe(ForumAccess::Admins)
        ->and($forum->position)->toBe(9)
        ->and($forum->category_id)->toBe(2)
        ->and($forum->polls_allowed)->toBeTrue()
        ->and($forum->points_per_post)->toBe(70)
        ->and($forum->slug)->toBe('raumschiffe-technik')
        ->and($forum->moderators()->count())->toBe(0)
        ->and($forum->posts_count)->toBe(3)
        ->and(forumImportCounts($report, 'forum_structure')['updated'])->toBe(0);
});

it('imports threads with state, points and author', function () {
    $altnick = forumImportMember('altnick');
    forumImportBasics();
    forumImportThread(101, 10, [
        'titel' => 'Geschlossen & wichtig', 'beschreibung' => 'Logbuch', 'aktiv' => 0, 'wichtig' => 1,
        'punkteproeintrag' => 20, 'autor' => 'raw:unbekannt', 'aufrufe' => 1234,
    ]);
    forumImportPost(1010, 101, 'Text');
    forumImportThread(102, 10);

    $report = forumImportRun();

    $open = ForumThread::query()->find(100);
    $closed = ForumThread::query()->find(101);

    expect($open->is_closed)->toBeFalse()
        ->and($open->is_pinned)->toBeFalse()
        ->and($open->points_per_post)->toBeNull()
        ->and($open->description)->toBeNull()
        ->and($open->author_id)->toBe($altnick->id)
        ->and($open->author_name)->toBeNull()
        ->and($open->is_legacy)->toBeTrue()
        ->and($open->created_at->getTimestamp())->toBe(FORUM_IMPORT_TIME)
        ->and($closed->title)->toBe('Geschlossen & wichtig')
        ->and($closed->description)->toBe('Logbuch')
        ->and($closed->is_closed)->toBeTrue()
        ->and($closed->is_pinned)->toBeTrue()
        ->and($closed->points_per_post)->toBe(20)
        ->and($closed->views)->toBe(1234)
        ->and($closed->author_id)->toBeNull()
        ->and($closed->author_name)->toBe('unbekannt')
        ->and(ForumThread::query()->find(102))->toBeNull()
        ->and(collect($report['skip_reasons'])->firstWhere('reason', 'ohne_beitraege')['count'])->toBe(1);
});

it('imports posts with converted body, subject, times and author', function () {
    $altnick = forumImportMember('altnick');
    forumImportBasics();
    forumImportPost(1002, 100, '{f}x{.f}', [
        'autor' => 'raw:gastnick', 'betreff' => 'Meldung vom Moderator', 'editieren' => FORUM_IMPORT_TIME + 5000,
    ]);

    $report = forumImportRun();

    $post = ForumPost::query()->find(1002);
    $first = ForumPost::query()->find(1000);

    expect($post->body)->toContain('<strong>x</strong>')
        ->and($post->thread_id)->toBe(100)
        ->and($post->subject)->toBe('Meldung vom Moderator')
        ->and($post->author_id)->toBeNull()
        ->and($post->author_name)->toBe('gastnick')
        ->and($post->created_at->getTimestamp())->toBe(FORUM_IMPORT_TIME + 1002)
        ->and($post->edited_at->getTimestamp())->toBe(FORUM_IMPORT_TIME + 5000)
        ->and($post->is_legacy)->toBeTrue()
        ->and($first->author_id)->toBe($altnick->id)
        ->and($first->author_name)->toBeNull()
        ->and($first->subject)->toBeNull()
        ->and($first->edited_at)->toBeNull()
        ->and(forumImportCounts($report, 'forum_posts')['created'])->toBe(3)
        ->and(collect($report['warnings'])->where('type', 'forum_posts')->pluck('legacy_ref')->all())->toBe(['nickname:gastnick']);
});

it('skips and counts orphaned posts', function () {
    forumImportBasics();
    forumImportPost(1003, 999, 'Verwaist');

    $report = forumImportRun();

    expect(ForumPost::withTrashed()->find(1003))->toBeNull()
        ->and($report['metrics']['forum_posts']['verwaiste_beitraege'])->toBe(1)
        ->and(collect($report['skip_reasons'])->firstWhere('reason', 'verwaist')['count'])->toBe(1);
});

it('rebuilds the counters regardless of the legacy reply count', function () {
    forumImportBasics();
    DB::connection('legacy_forum')->table('themen')->where('id', 100)->update(['antworten' => 42]);

    forumImportRun();

    $thread = ForumThread::query()->find(100);
    $forum = Forum::query()->find(10);

    expect($thread->posts_count)->toBe(2)
        ->and($thread->last_post_id)->toBe(1001)
        ->and($thread->last_posted_at->getTimestamp())->toBe(FORUM_IMPORT_TIME + 1001)
        ->and($forum->threads_count)->toBe(1)
        ->and($forum->posts_count)->toBe(2)
        ->and($forum->last_post_id)->toBe(1001);
});

it('changes nothing on a second run and updates exactly a changed post', function () {
    forumImportMember('altnick');
    forumImportBasics();
    test()->legacyForumRow('status', ['nickname' => 'raw:altnick', 'statustyp' => '1', 'statuswert' => 100, 'zusatzangaben' => 0, 'zeit' => FORUM_IMPORT_TIME]);
    forumImportRun();

    $second = forumImportRun();

    foreach (['forum_categories', 'forum_structure', 'forum_threads', 'forum_posts', 'forum_subscriptions'] as $type) {
        expect(forumImportCounts($second, $type)['created'])->toBe(0, $type)
            ->and(forumImportCounts($second, $type)['updated'])->toBe(0, $type)
            ->and(forumImportCounts($second, $type)['errors'])->toBe(0, $type);
    }

    DB::connection('legacy_forum')->table('beitraege')->where('id', 1001)->update(['beitrag' => 'Ge%26auml%3Bndert']);

    $third = forumImportRun();

    expect(forumImportCounts($third, 'forum_posts')['updated'])->toBe(1)
        ->and(forumImportCounts($third, 'forum_posts')['created'])->toBe(0)
        ->and(ForumPost::query()->find(1001)->body)->toContain('Geändert');
});

it('re-converts an unchanged post written by an older converter version', function () {
    forumImportBasics();
    forumImportRun();

    $row = DB::connection('legacy_forum')->table('beitraege')->find(1000);
    $current = ForumPostImporter::legacyHash($row, 100, null);
    $older = ForumPostImporter::legacyHash($row, 100, null, LegacyPostConverter::VERSION - 1);
    expect(ForumPost::query()->find(1000)->legacy_hash)->toBe($current);

    ForumPost::query()->whereKey(1000)->update(['legacy_hash' => $older, 'body' => '<p>Alt konvertiert</p>']);

    $report = forumImportRun();

    expect(forumImportCounts($report, 'forum_posts')['updated'])->toBe(1)
        ->and(ForumPost::query()->find(1000)->legacy_hash)->toBe($current)
        ->and(ForumPost::query()->find(1000)->body)->toContain('Erster Beitrag');
});

it('leaves locally modified and soft-deleted posts and threads alone', function () {
    forumImportBasics();
    forumImportRun();

    ForumPost::query()->whereKey(1000)->update(['body' => '<p>Lokal</p>', 'locally_modified_at' => now()]);
    ForumPost::query()->find(1001)->delete();
    ForumThread::query()->whereKey(100)->update(['title' => 'Lokal', 'locally_modified_at' => now()]);
    DB::connection('legacy_forum')->table('beitraege')->update(['beitrag' => 'Neu']);
    DB::connection('legacy_forum')->table('themen')->update(['titel' => 'Neu']);

    $report = forumImportRun();

    expect(ForumPost::query()->find(1000)->body)->toBe('<p>Lokal</p>')
        ->and(ForumPost::query()->find(1001))->toBeNull()
        ->and(ForumPost::withTrashed()->find(1001)->trashed())->toBeTrue()
        ->and(ForumThread::query()->find(100)->title)->toBe('Lokal')
        ->and(forumImportCounts($report, 'forum_posts')['updated'])->toBe(0)
        ->and(forumImportCounts($report, 'forum_threads')['updated'])->toBe(0);
});

it('puts a new legacy post of a merged thread into the target thread', function () {
    forumImportBasics();
    forumImportThread(103, 10);
    forumImportPost(1030, 103, 'Im Quellthema');
    forumImportRun();

    ForumThread::query()->whereKey(103)->update(['merged_into_id' => 100]);
    forumImportPost(1031, 103, 'Neu im Quellthema');

    forumImportRun();

    expect(ForumPost::query()->find(1031)->thread_id)->toBe(100);
});

it('hides the author of legacy posts and threads that arrive after the member anonymized the own posts', function () {
    $altnick = forumImportMember('altnick');
    forumImportBasics();
    forumImportThread(101, 10, ['autor' => 'raw:zweitnick']);
    forumImportPost(1010, 101, 'Von Zweitnick', ['autor' => 'raw:zweitnick']);
    forumImportRun();

    app(AnonymizeOwnPosts::class)->handle($altnick);

    // Later run: a new thread and new posts of altnick, a new post of somebody else.
    forumImportThread(104, 10);
    forumImportPost(1040, 104, 'Neues Thema von altnick');
    forumImportPost(1002, 100, 'Neue Antwort von altnick');
    forumImportPost(1011, 101, 'Neue Antwort von zweitnick', ['autor' => 'raw:zweitnick']);
    DB::connection('legacy_forum')->table('beitraege')->where('id', 1000)->update(['beitrag' => 'Geaendert']);

    forumImportRun();

    expect(ForumThread::query()->find(104)->author_hidden)->toBeTrue()
        ->and(ForumThread::query()->find(100)->author_hidden)->toBeTrue()
        ->and(ForumThread::query()->find(101)->author_hidden)->toBeFalse()
        ->and(ForumPost::query()->find(1040)->author_hidden)->toBeTrue()
        ->and(ForumPost::query()->find(1002)->author_hidden)->toBeTrue()
        ->and(ForumPost::query()->find(1000)->author_hidden)->toBeTrue()
        ->and(ForumPost::query()->find(1011)->author_hidden)->toBeFalse()
        ->and(ForumPost::query()->find(1010)->author_hidden)->toBeFalse()
        // Anonymizing does not freeze the legacy post: the import still takes over changes.
        ->and(ForumPost::query()->find(1000)->body)->toContain('Geaendert');
});

it('imports deduplicated subscriptions once per member', function () {
    $altnick = forumImportMember('altnick');
    forumImportBasics();
    foreach ([[100, 0], [100, 1], [999, 1]] as [$thread, $email]) {
        test()->legacyForumRow('status', ['nickname' => 'raw:altnick', 'statustyp' => '1', 'statuswert' => $thread, 'zusatzangaben' => $email, 'zeit' => FORUM_IMPORT_TIME]);
    }
    test()->legacyForumRow('status', ['nickname' => 'raw:unbekannt', 'statustyp' => '1', 'statuswert' => 100, 'zusatzangaben' => 0, 'zeit' => FORUM_IMPORT_TIME]);

    $report = forumImportRun();

    $subscription = ForumSubscription::query()->sole();

    expect($subscription->user_id)->toBe($altnick->id)
        ->and($subscription->thread_id)->toBe(100)
        ->and($subscription->notify_by_email)->toBeTrue()
        ->and($altnick->fresh()->forum_legacy_subscriptions_imported_at)->not->toBeNull()
        ->and(forumImportCounts($report, 'forum_subscriptions')['created'])->toBe(1)
        ->and(collect($report['skip_reasons'])->where('type', 'forum_subscriptions')->pluck('count', 'reason')->all())
        ->toMatchArray(['thema_unbekannt' => 1, 'nickname_unbekannt' => 1]);

    // Im neuen System gekündigt: der nächste Lauf legt das Abo nicht neu an.
    $subscription->delete();
    forumImportRun();

    expect(ForumSubscription::query()->count())->toBe(0);
});

it('maps a legacy nickname to an account through the alias list', function () {
    $new = User::factory()->create(['name' => 'neunick']);
    $path = storage_path('framework/testing/nickname-aliases.json');
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, json_encode(['altnick' => 'neunick']));
    config(['stvc.legacy.nickname_aliases' => $path]);
    forumImportBasics();
    forumImportPost(1002, 100, 'Von altnick', ['autor' => 'raw:AltNick']);

    forumImportRun();

    expect(ForumPost::query()->find(1002)->author_id)->toBe($new->id)
        ->and(ForumPost::query()->find(1002)->author_name)->toBeNull();
});

it('aborts the import with a clear error when the alias list is invalid', function () {
    $path = storage_path('framework/testing/nickname-aliases-invalid.json');
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, '{kaputt');
    config(['stvc.legacy.nickname_aliases' => $path]);
    forumImportBasics();

    runImport('forum_structure')
        ->expectsOutputToContain('Zuordnungsliste STVC_NICKNAME_ALIASES')
        ->assertFailed();

    expect(Forum::query()->count())->toBe(0);
});

it('treats a missing alias file as an error and an empty setting as no aliases', function () {
    config(['stvc.legacy.nickname_aliases' => storage_path('framework/testing/fehlt.json')]);
    expect(fn () => LegacyNickname::aliases())->toThrow(RuntimeException::class);

    LegacyNickname::flush();
    config(['stvc.legacy.nickname_aliases' => '']);
    expect(LegacyNickname::aliases())->toBe([]);
});
