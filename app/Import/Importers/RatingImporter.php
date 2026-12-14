<?php

namespace App\Import\Importers;

use App\Forum\Legacy\LegacyForumText;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyNickname;
use App\Models\MemberRating;
use Illuminate\Support\Facades\DB;

/**
 * stvc.bewertungen → MemberRating. The rated member must have an account; a rater without account
 * stays as rater_name. One rating per (rated, rater): the newest row wins (time, then id), the older
 * ones are skipped as "doppelt". Scores outside 1–10 are clamped with a warning. legacy_ids: the id of
 * the winning row. Create-only: an imported rating is never updated (members may have edited it), one
 * deleted locally stays deleted (tombstone, lokal_geloescht) and a pair already rated locally is not
 * merged (lokal_vorhanden).
 */
class RatingImporter extends Importer
{
    public const SOURCE = 'stvc.bewertungen';

    public function key(): string
    {
        return 'ratings';
    }

    public function run(ImportReport $report): void
    {
        $type = $this->key();
        $table = fn () => DB::connection(MemberImporter::CONNECTION)->table('bewertungen');

        // First pass: the newest row per (rated, rater) pair.
        /** @var array<string, array{time:int, id:int}> $newest */
        $newest = [];

        foreach ($table()->select(['id', 'nickname', 'autor', 'zeit'])->lazyById() as $row) {
            $key = $this->pairKey($row->nickname, $row->autor);
            $candidate = ['time' => (int) $row->zeit, 'id' => (int) $row->id];

            if (! isset($newest[$key]) || $candidate['time'] >= $newest[$key]['time']) {
                $newest[$key] = $candidate;
            }
        }

        $unresolved = [];

        foreach ($table()->lazyById() as $row) {
            if ($newest[$this->pairKey($row->nickname, $row->autor)]['id'] !== (int) $row->id) {
                $report->skipped($type, 'doppelt');

                continue;
            }

            $rated = LegacyNickname::resolve((string) $row->nickname);

            if ($rated === null) {
                $name = LegacyForumText::decode($row->nickname);
                $unresolved[$name] = ($unresolved[$name] ?? 0) + 1;
                $report->skipped($type, 'bewerteter_unbekannt');

                continue;
            }

            $rater = LegacyNickname::resolve((string) $row->autor);
            $raterName = $rater === null ? (LegacyForumText::decode($row->autor) ?: null) : null;
            $score = (int) $row->punkte;

            if ($score < 1 || $score > 10) {
                $report->warn($type, "bewertungen:{$row->id}", "punkte {$score} ausserhalb 1–10, begrenzt");
                $score = max(1, min(10, $score));
            }

            if ($raterName !== null) {
                $unresolved[$raterName] = ($unresolved[$raterName] ?? 0) + 1;
            }

            // Deterministic fallback for a missing time, so reruns stay unchanged.
            $time = ForumThreadImporter::time($row->zeit) ?? '2000-01-01 00:00:00';

            $this->createOnly(
                MemberRating::class,
                self::SOURCE,
                $row->id,
                "bewertungen:{$row->id}",
                fn (MemberRating $rating) => $rating->forceFill([
                    'rated_id' => $rated->id,
                    'rater_id' => $rater?->id,
                    'rater_name' => $raterName,
                    'score' => $score,
                    'opinion' => LegacyForumText::decode($row->meinung),
                    'is_legacy' => true,
                    'created_at' => $time,
                    'updated_at' => $time,
                ]),
                fn () => $rater !== null && MemberRating::query()->where('rated_id', $rated->id)->where('rater_id', $rater->id)->exists(),
            );
        }

        $this->warnUnresolvedNicknames($report, $unresolved, 'Bewertungen (als bewertetes Mitglied oder Autor)');
    }

    private function pairKey(?string $rated, ?string $rater): string
    {
        return LegacyNickname::normalize((string) $rated)."\0".LegacyNickname::normalize((string) $rater);
    }
}
