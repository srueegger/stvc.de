<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use App\Import\Legacy\LegacyNickname;
use App\Models\Friendship;
use Illuminate\Support\Facades\DB;

/**
 * stvc.freunde → Friendship, one row per pair (user_id < friend_id) merged from both directions.
 *
 * Level: the highest stufe of the rows with zustimmung=1; a pair without confirmed row is an open
 * first request (level 0). A row with zustimmung=0 is an open request by that row's nickname (first
 * request at stufe 0, deepening request of the current level above that). With several open rows the
 * one with the lowest legacy id wins. A request at level 5 cannot exist (Friendship rule) and is
 * dropped (counted as metric). legacy_ids: smaller legacy id of the pair's rows. Imports never book
 * points.
 */
class FriendshipImporter extends Importer
{
    public const SOURCE = 'stvc.freunde';

    public function key(): string
    {
        return 'friendships';
    }

    public function run(ImportReport $report): void
    {
        $type = $this->key();

        /** @var array<string, list<array{id:int, from:int|null, to:int|null, level:int, approved:bool, time:int, changed:int}>> $pairs */
        $pairs = [];
        $unresolved = [];

        foreach (DB::connection(MemberImporter::CONNECTION)->table('freunde')->lazyById() as $row) {
            $from = LegacyNickname::resolve((string) $row->nickname)?->id;
            $to = LegacyNickname::resolve((string) $row->freund)?->id;

            if ($from === null || $to === null) {
                $names = [LegacyNickname::normalize((string) $row->nickname), LegacyNickname::normalize((string) $row->freund)];
                sort($names);
                $key = 'x:'.implode('|', $names);
            } else {
                $key = min($from, $to).'-'.max($from, $to);
            }

            $pairs[$key][] = [
                'id' => (int) $row->id,
                'from' => $from,
                'to' => $to,
                'level' => (int) $row->stufe,
                'approved' => (int) $row->zustimmung === 1,
                'time' => (int) $row->zeit,
                'changed' => (int) $row->letzteaenderungen,
            ];

            if ($from === null || $to === null) {
                $unresolved[$key] = true;
            }
        }

        foreach ($pairs as $key => $rows) {
            if (isset($unresolved[$key])) {
                $report->skipped($type, 'nickname_unbekannt');

                continue;
            }

            $this->importPair($report, $rows);
        }
    }

    /**
     * @param  list<array{id:int, from:int|null, to:int|null, level:int, approved:bool, time:int, changed:int}>  $rows
     */
    private function importPair(ImportReport $report, array $rows): void
    {
        $type = $this->key();
        $a = (int) $rows[0]['from'];
        $b = (int) $rows[0]['to'];

        if ($a === $b) {
            $report->skipped($type, 'selbst');

            return;
        }

        usort($rows, fn (array $x, array $y) => $x['id'] <=> $y['id']);

        $confirmed = array_values(array_filter($rows, fn (array $row) => $row['approved']));
        $open = array_values(array_filter($rows, fn (array $row) => ! $row['approved']));
        $pending = $open[0] ?? null;
        $level = $confirmed === [] ? 0 : max(array_column($confirmed, 'level'));

        if ($confirmed === [] && $pending !== null && $pending['level'] > 0) {
            // Open deepening request whose confirmed counterpart row is missing: keep its level.
            $level = $pending['level'];
        }

        $level = max(0, min(5, $level));

        if ($pending !== null && $level >= 5) {
            $report->metric($type, 'anfrage_stufe_5_verworfen', 1);
            $pending = null;
        }

        if ($level === 0 && $pending === null) {
            $report->skipped($type, 'ohne_anfrage');

            return;
        }

        $legacyId = min(array_column($rows, 'id'));
        $requestedAt = $pending !== null
            ? ForumThreadImporter::time($pending['changed'] > 0 ? $pending['changed'] : $pending['time'])
            : ForumThreadImporter::time(min(array_column($rows, 'time')));
        $confirmedAt = $level > 0 && $confirmed !== [] ? ForumThreadImporter::time(max(array_column($confirmed, 'time'))) : null;
        $pendingById = $pending === null ? null : (int) $pending['from'];

        $this->upsertByLegacy(Friendship::class, self::SOURCE, $legacyId, fn (Friendship $friendship) => $friendship->forceFill([
            'user_id' => min($a, $b),
            'friend_id' => max($a, $b),
            'level' => $level,
            'pending_by_id' => $pendingById,
            'requested_at' => $requestedAt,
            'confirmed_at' => $confirmedAt,
            'is_legacy' => true,
        ]));
    }
}
