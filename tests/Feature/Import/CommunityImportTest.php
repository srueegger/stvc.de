<?php

use App\Import\ImporterRegistry;
use App\Import\Importers\FriendshipImporter;
use App\Import\Importers\PointStatisticImporter;
use App\Import\Importers\RatingImporter;
use App\Models\Friendship;
use App\Models\MemberRating;
use App\Models\PointStatistic;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LegacyFixtures;

uses(LegacyFixtures::class);

/*
 * Alle Werte sind erfunden. Zeitstempel sind Unix-Sekunden wie in der Altdatenbank.
 */
const COMMUNITY_IMPORT_TIME = 1_200_000_000;

beforeEach(function () {
    $this->loadLegacySchema();
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    config(['stvc.legacy.public_html' => base_path('tests/Fixtures/Legacy/public_html')]);
});

/** @param  list<string>  $nicknames */
function communityImportMembers(array $nicknames): array
{
    foreach ($nicknames as $nickname) {
        test()->legacyCommunityRow('users', [
            'nickname' => 'raw:'.$nickname,
            'passwort' => 'raw:xyGeheimHash',
            'zeit' => 1_000_000_000,
            'letzterlogin' => 1_100_000_000,
        ]);
    }

    runImportersOnly(['members'], storage_path('framework/testing/community-import-members.json'));

    return collect($nicknames)->mapWithKeys(fn (string $nickname) => [$nickname => User::query()->where('name', $nickname)->firstOrFail()])->all();
}

/** @param  array<string, mixed>  $values */
function communityFriendRow(string $from, string $to, int $level, int $approved, array $values = []): int
{
    return test()->legacyCommunityRow('freunde', [
        'nickname' => 'raw:'.$from,
        'freund' => 'raw:'.$to,
        'stufe' => $level,
        'zeit' => COMMUNITY_IMPORT_TIME,
        'zustimmung' => $approved,
        'letzteaenderungen' => COMMUNITY_IMPORT_TIME + 100,
        ...$values,
    ]);
}

/** @param  list<string>  $keys */
function communityImportRun(array $keys): array
{
    return runImportersOnly($keys, storage_path('framework/testing/community-import.json'));
}

function communitySkipReasons(array $report, string $type): array
{
    return collect($report['skip_reasons'])->where('type', $type)->pluck('count', 'reason')->all();
}

it('runs the community importers after the warnings', function () {
    $keys = app(ImporterRegistry::class)->keys();
    $map = app(ImporterRegistry::class)->map();
    $start = array_search('warnings', $keys, true);

    expect(array_slice($keys, $start + 1, 4))->toBe(['friendships', 'ratings', 'point_statistics', 'polls'])
        ->and($map['friendships'])->toBe(FriendshipImporter::class)
        ->and($map['ratings'])->toBe(RatingImporter::class)
        ->and($map['point_statistics'])->toBe(PointStatisticImporter::class);
});

it('merges both directions of a friendship into one pair with the confirmed level', function () {
    $users = communityImportMembers(['Anna', 'Bert', 'Carla']);
    // Anna und Bert: Stufe 3 in beiden Richtungen.
    $first = communityFriendRow('Anna', 'Bert', 3, 1, ['zeit' => COMMUNITY_IMPORT_TIME]);
    $second = communityFriendRow('Bert', 'Anna', 3, 1, ['zeit' => COMMUNITY_IMPORT_TIME + 500]);
    // Carla und Anna: Stufe 1, nur die Richtung mit der hoeheren Stufe bestaetigt.
    communityFriendRow('Carla', 'Anna', 2, 1);
    communityFriendRow('Anna', 'Carla', 1, 1);

    $report = communityImportRun(['friendships']);

    $pair = Friendship::query()->where('user_id', min($users['Anna']->id, $users['Bert']->id))->where('friend_id', max($users['Anna']->id, $users['Bert']->id))->firstOrFail();
    $other = Friendship::query()->involving($users['Carla'])->firstOrFail();

    expect($report['counts']['friendships']['created'])->toBe(2)
        ->and(Friendship::query()->count())->toBe(2)
        ->and($pair->level)->toBe(3)
        ->and($pair->pending_by_id)->toBeNull()
        ->and($pair->is_legacy)->toBeTrue()
        ->and($pair->user_id)->toBeLessThan($pair->friend_id)
        ->and($pair->requested_at->timestamp)->toBe(COMMUNITY_IMPORT_TIME)
        ->and($pair->confirmed_at->timestamp)->toBe(COMMUNITY_IMPORT_TIME + 500)
        ->and(Friendship::findByLegacy(FriendshipImporter::SOURCE, $first)?->is($pair))->toBeTrue()
        ->and(Friendship::findByLegacy(FriendshipImporter::SOURCE, $second))->toBeNull()
        ->and($other->level)->toBe(2)
        ->and($other->pending_by_id)->toBeNull();
});

it('keeps an open deepening request and an open first request', function () {
    $users = communityImportMembers(['Anna', 'Bert', 'Carla', 'Dora']);
    // Anna bittet Bert um Vertiefung von Stufe 2.
    communityFriendRow('Anna', 'Bert', 2, 0);
    communityFriendRow('Bert', 'Anna', 2, 1);
    // Carla hat Dora eine Erstanfrage geschickt.
    communityFriendRow('Carla', 'Dora', 0, 0);

    communityImportRun(['friendships']);

    $deepening = Friendship::query()->involving($users['Anna'])->firstOrFail();
    $first = Friendship::query()->involving($users['Dora'])->firstOrFail();

    expect($deepening->level)->toBe(2)
        ->and($deepening->pending_by_id)->toBe($users['Anna']->id)
        ->and($first->level)->toBe(0)
        ->and($first->pending_by_id)->toBe($users['Carla']->id)
        ->and($first->confirmed_at)->toBeNull()
        ->and($first->requested_at->timestamp)->toBe(COMMUNITY_IMPORT_TIME + 100)
        ->and($first->user_id)->toBeLessThan($first->friend_id);
});

it('never produces a level 5 friendship with a pending request', function () {
    $users = communityImportMembers(['Anna', 'Bert']);
    communityFriendRow('Anna', 'Bert', 5, 0);
    communityFriendRow('Bert', 'Anna', 5, 1);

    $report = communityImportRun(['friendships']);
    $pair = Friendship::query()->involving($users['Anna'])->firstOrFail();

    expect($pair->level)->toBe(5)
        ->and($pair->pending_by_id)->toBeNull()
        ->and($report['metrics']['friendships']['anfrage_stufe_5_verworfen'])->toBe(1);
});

it('skips and counts friendships with an unknown nickname', function () {
    communityImportMembers(['Anna', 'Bert']);
    communityFriendRow('Anna', 'Bert', 1, 1);
    communityFriendRow('Bert', 'Anna', 1, 1);
    communityFriendRow('Anna', 'Niemand', 1, 1);
    communityFriendRow('Niemand', 'Anna', 1, 1);
    communityFriendRow('Anna', 'Anna', 1, 1);

    $report = communityImportRun(['friendships']);

    expect(Friendship::query()->count())->toBe(1)
        ->and(communitySkipReasons($report, 'friendships'))->toBe(['nickname_unbekannt' => 1, 'selbst' => 1]);
});

it('imports ratings, keeps unresolved raters as names and the latest of duplicates', function () {
    $users = communityImportMembers(['Anna', 'Bert']);
    $old = test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Anna', 'autor' => 'raw:Bert', 'meinung' => 'Alt und knapp', 'punkte' => 3, 'zeit' => COMMUNITY_IMPORT_TIME]);
    $new = test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Anna', 'autor' => 'raw:Bert', 'meinung' => 'Neu & besser – "super"', 'punkte' => 9, 'zeit' => COMMUNITY_IMPORT_TIME + 60]);
    $guest = test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Bert', 'autor' => 'raw:Ehemaliger', 'meinung' => 'Nett', 'punkte' => 7, 'zeit' => COMMUNITY_IMPORT_TIME]);
    test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Niemand', 'autor' => 'raw:Anna', 'meinung' => 'Weg', 'punkte' => 5, 'zeit' => COMMUNITY_IMPORT_TIME]);

    $report = communityImportRun(['ratings']);

    $winner = MemberRating::query()->where('rated_id', $users['Anna']->id)->firstOrFail();
    $named = MemberRating::query()->where('rated_id', $users['Bert']->id)->firstOrFail();

    expect(MemberRating::query()->count())->toBe(2)
        ->and($report['counts']['ratings']['created'])->toBe(2)
        ->and($winner->rater_id)->toBe($users['Bert']->id)
        ->and($winner->rater_name)->toBeNull()
        ->and($winner->score)->toBe(9)
        ->and($winner->opinion)->toBe('Neu & besser – "super"')
        ->and($winner->is_legacy)->toBeTrue()
        ->and($winner->created_at->timestamp)->toBe(COMMUNITY_IMPORT_TIME + 60)
        ->and(MemberRating::findByLegacy(RatingImporter::SOURCE, $new)?->is($winner))->toBeTrue()
        ->and(MemberRating::findByLegacy(RatingImporter::SOURCE, $old))->toBeNull()
        ->and($named->rater_id)->toBeNull()
        ->and($named->rater_name)->toBe('Ehemaliger')
        ->and(MemberRating::findByLegacy(RatingImporter::SOURCE, $guest)?->is($named))->toBeTrue()
        ->and(communitySkipReasons($report, 'ratings'))->toBe(['doppelt' => 1, 'bewerteter_unbekannt' => 1]);
});

it('clamps scores outside 1 to 10 and warns', function () {
    $users = communityImportMembers(['Anna', 'Bert', 'Carla']);
    test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Anna', 'autor' => 'raw:Bert', 'meinung' => 'Zu hoch', 'punkte' => 14, 'zeit' => COMMUNITY_IMPORT_TIME]);
    test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Anna', 'autor' => 'raw:Carla', 'meinung' => 'Zu tief', 'punkte' => 0, 'zeit' => COMMUNITY_IMPORT_TIME]);

    $report = communityImportRun(['ratings']);

    expect(MemberRating::query()->where('rater_id', $users['Bert']->id)->value('score'))->toBe(10)
        ->and(MemberRating::query()->where('rater_id', $users['Carla']->id)->value('score'))->toBe(1)
        ->and($report['counts']['ratings']['warnings'])->toBe(2);
});

it('imports point statistics with ISO week, month and year', function () {
    $users = communityImportMembers(['Anna', 'Bert', 'Carla']);
    test()->legacyCommunityRow('punktestatistiken', [
        'nickname' => 'raw:Anna', 'kalenderwoche' => 15, 'k_punkte' => 12, 'punkte_vorwoche' => 30,
        'monat' => 4, 'm_punkte' => 55, 'punkte_vormonat' => 140, 'jahr' => 2026, 'j_punkte' => 400, 'punkte_vorjahr' => 900,
    ]);
    // 29. Dezember 2025 gehoert zur ISO-Woche 1 von 2026; 1. Januar 2027 zur Woche 53 von 2026.
    test()->legacyCommunityRow('punktestatistiken', ['nickname' => 'raw:Bert', 'kalenderwoche' => 1, 'monat' => 12, 'jahr' => 2025]);
    test()->legacyCommunityRow('punktestatistiken', ['nickname' => 'raw:Carla', 'kalenderwoche' => 53, 'monat' => 1, 'jahr' => 2027]);
    test()->legacyCommunityRow('punktestatistiken', ['nickname' => 'raw:Niemand', 'kalenderwoche' => 1, 'monat' => 1, 'jahr' => 2026]);

    $report = communityImportRun(['point_statistics']);

    $anna = PointStatistic::query()->where('user_id', $users['Anna']->id)->firstOrFail();

    expect(PointStatistic::query()->count())->toBe(3)
        ->and($report['counts']['point_statistics']['created'])->toBe(3)
        ->and($anna->week)->toBe('2026-W15')
        ->and($anna->week_points)->toBe(12)
        ->and($anna->prev_week_points)->toBe(30)
        ->and($anna->month)->toBe('2026-04')
        ->and($anna->month_points)->toBe(55)
        ->and($anna->prev_month_points)->toBe(140)
        ->and($anna->year)->toBe(2026)
        ->and($anna->year_points)->toBe(400)
        ->and($anna->prev_year_points)->toBe(900)
        ->and(PointStatistic::query()->where('user_id', $users['Bert']->id)->value('week'))->toBe('2026-W01')
        ->and(PointStatistic::query()->where('user_id', $users['Carla']->id)->value('week'))->toBe('2026-W53')
        ->and(communitySkipReasons($report, 'point_statistics'))->toBe(['nickname_unbekannt' => 1]);
});

it('leaves friendships, ratings and statistics unchanged on a second run', function () {
    communityImportMembers(['Anna', 'Bert']);
    communityFriendRow('Anna', 'Bert', 2, 0);
    communityFriendRow('Bert', 'Anna', 2, 1);
    test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Anna', 'autor' => 'raw:Bert', 'meinung' => 'Gut', 'punkte' => 8, 'zeit' => COMMUNITY_IMPORT_TIME]);
    test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Anna', 'autor' => 'raw:Fremd', 'meinung' => 'Auch gut', 'punkte' => 8, 'zeit' => COMMUNITY_IMPORT_TIME]);
    test()->legacyCommunityRow('punktestatistiken', ['nickname' => 'raw:Anna', 'kalenderwoche' => 15, 'monat' => 4, 'jahr' => 2026, 'k_punkte' => 3]);

    communityImportRun(['friendships', 'ratings', 'point_statistics']);
    $before = [Friendship::query()->orderBy('id')->get()->toArray(), MemberRating::query()->orderBy('id')->get()->toArray(), PointStatistic::query()->orderBy('id')->get()->toArray()];
    $report = communityImportRun(['friendships', 'ratings', 'point_statistics']);

    foreach (['friendships', 'ratings', 'point_statistics'] as $type) {
        expect($report['counts'][$type]['created'])->toBe(0)
            ->and($report['counts'][$type]['updated'])->toBe(0)
            ->and($report['counts'][$type]['errors'])->toBe(0);
    }

    expect(communitySkipReasons($report, 'friendships'))->toBe(['unchanged' => 1])
        ->and(communitySkipReasons($report, 'ratings'))->toBe(['unchanged' => 2])
        ->and(communitySkipReasons($report, 'point_statistics'))->toBe(['unchanged' => 1])
        ->and([Friendship::query()->orderBy('id')->get()->toArray(), MemberRating::query()->orderBy('id')->get()->toArray(), PointStatistic::query()->orderBy('id')->get()->toArray()])->toBe($before);
});

it('keeps a locally deepened friendship on a rerun', function () {
    $users = communityImportMembers(['Anna', 'Bert']);
    communityFriendRow('Anna', 'Bert', 2, 0);
    communityFriendRow('Bert', 'Anna', 2, 1);

    communityImportRun(['friendships']);
    $pair = Friendship::query()->firstOrFail();
    $pair->forceFill(['level' => 3, 'pending_by_id' => null])->save();

    $report = communityImportRun(['friendships']);

    expect(Friendship::query()->firstOrFail()->level)->toBe(3)
        ->and(Friendship::query()->firstOrFail()->pending_by_id)->toBeNull()
        ->and($report['counts']['friendships']['updated'])->toBe(0)
        ->and(communitySkipReasons($report, 'friendships'))->toBe(['unchanged' => 1]);
});

it('does not recreate a friendship that was ended locally', function () {
    communityImportMembers(['Anna', 'Bert']);
    communityFriendRow('Anna', 'Bert', 2, 1);
    communityFriendRow('Bert', 'Anna', 2, 1);

    communityImportRun(['friendships']);
    Friendship::query()->firstOrFail()->delete();

    $report = communityImportRun(['friendships']);

    expect(Friendship::query()->count())->toBe(0)
        ->and($report['counts']['friendships']['created'])->toBe(0)
        ->and(communitySkipReasons($report, 'friendships'))->toBe(['lokal_geloescht' => 1]);
});

it('skips a friendship that already exists locally without mapping', function () {
    $users = communityImportMembers(['Anna', 'Bert']);
    $local = Friendship::query()->create([
        'user_id' => min($users['Anna']->id, $users['Bert']->id),
        'friend_id' => max($users['Anna']->id, $users['Bert']->id),
        'level' => 1,
    ]);
    communityFriendRow('Anna', 'Bert', 4, 1);
    communityFriendRow('Bert', 'Anna', 4, 1);

    $report = communityImportRun(['friendships']);

    expect(Friendship::query()->count())->toBe(1)
        ->and($local->fresh()->level)->toBe(1)
        ->and($report['counts']['friendships']['errors'])->toBe(0)
        ->and($report['counts']['friendships']['warnings'])->toBe(1)
        ->and(communitySkipReasons($report, 'friendships'))->toBe(['lokal_vorhanden' => 1]);
});

it('keeps an edited rating and does not recreate a deleted one', function () {
    $users = communityImportMembers(['Anna', 'Bert', 'Carla']);
    test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Anna', 'autor' => 'raw:Bert', 'meinung' => 'Alt', 'punkte' => 5, 'zeit' => COMMUNITY_IMPORT_TIME]);
    test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Anna', 'autor' => 'raw:Carla', 'meinung' => 'Auch alt', 'punkte' => 6, 'zeit' => COMMUNITY_IMPORT_TIME]);

    communityImportRun(['ratings']);
    MemberRating::query()->where('rater_id', $users['Bert']->id)->update(['score' => 9, 'opinion' => 'Geaendert']);
    MemberRating::query()->where('rater_id', $users['Carla']->id)->firstOrFail()->delete();
    // Carla bewertet neu, der Import darf daran nichts aendern.
    MemberRating::query()->create(['rated_id' => $users['Anna']->id, 'rater_id' => $users['Carla']->id, 'score' => 2, 'opinion' => 'Neu']);

    $report = communityImportRun(['ratings']);

    expect(MemberRating::query()->where('rater_id', $users['Bert']->id)->first()->score)->toBe(9)
        ->and(MemberRating::query()->where('rater_id', $users['Bert']->id)->first()->opinion)->toBe('Geaendert')
        ->and(MemberRating::query()->where('rater_id', $users['Carla']->id)->value('opinion'))->toBe('Neu')
        ->and(MemberRating::query()->count())->toBe(2)
        ->and($report['counts']['ratings']['errors'])->toBe(0)
        ->and(communitySkipReasons($report, 'ratings'))->toBe(['unchanged' => 1, 'lokal_geloescht' => 1]);
});

it('skips a rating that already exists locally for the pair', function () {
    $users = communityImportMembers(['Anna', 'Bert']);
    MemberRating::query()->create(['rated_id' => $users['Anna']->id, 'rater_id' => $users['Bert']->id, 'score' => 4, 'opinion' => 'Lokal']);
    test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Anna', 'autor' => 'raw:Bert', 'meinung' => 'Alt', 'punkte' => 8, 'zeit' => COMMUNITY_IMPORT_TIME]);

    $report = communityImportRun(['ratings']);

    expect(MemberRating::query()->count())->toBe(1)
        ->and(MemberRating::query()->first()->opinion)->toBe('Lokal')
        ->and($report['counts']['ratings']['errors'])->toBe(0)
        ->and(communitySkipReasons($report, 'ratings'))->toBe(['lokal_vorhanden' => 1]);
});

it('keeps a statistic with points earned since and skips members with a local one', function () {
    $users = communityImportMembers(['Anna', 'Bert']);
    test()->legacyCommunityRow('punktestatistiken', ['nickname' => 'raw:Anna', 'kalenderwoche' => 15, 'monat' => 4, 'jahr' => 2026, 'k_punkte' => 3]);
    PointStatistic::query()->create(['user_id' => $users['Bert']->id, 'week_points' => 7]);
    test()->legacyCommunityRow('punktestatistiken', ['nickname' => 'raw:Bert', 'kalenderwoche' => 15, 'monat' => 4, 'jahr' => 2026, 'k_punkte' => 99]);

    $first = communityImportRun(['point_statistics']);
    PointStatistic::query()->where('user_id', $users['Anna']->id)->update(['week_points' => 20]);
    $report = communityImportRun(['point_statistics']);

    expect($first['counts']['point_statistics']['errors'])->toBe(0)
        ->and(PointStatistic::query()->where('user_id', $users['Anna']->id)->value('week_points'))->toBe(20)
        ->and(PointStatistic::query()->where('user_id', $users['Bert']->id)->value('week_points'))->toBe(7)
        ->and(communitySkipReasons($report, 'point_statistics'))->toBe(['unchanged' => 1, 'lokal_vorhanden' => 1]);
});

it('warns once per unresolved nickname of friendships and raters', function () {
    communityImportMembers(['Anna']);
    communityFriendRow('Anna', 'Niemand', 1, 1);
    communityFriendRow('Niemand', 'Anna', 1, 1);
    test()->legacyCommunityRow('bewertungen', ['nickname' => 'raw:Anna', 'autor' => 'raw:Fremd', 'meinung' => 'x', 'punkte' => 5, 'zeit' => COMMUNITY_IMPORT_TIME]);

    $report = communityImportRun(['friendships', 'ratings']);
    $refs = collect($report['warnings'])->pluck('legacy_ref')->all();

    expect($refs)->toContain('nickname:Niemand')->toContain('nickname:Fremd');
});
