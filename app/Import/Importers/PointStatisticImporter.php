<?php

namespace App\Import\Importers;

use App\Forum\Legacy\LegacyForumText;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyNickname;
use App\Models\PointStatistic;
use Illuminate\Support\Facades\DB;

/**
 * stvc.punktestatistiken → PointStatistic (one row per member, values 1:1). The old system stores
 * kalenderwoche (ISO week number), monat and jahr (calendar year) of the day of its last update, so
 * the periods are those of the export; the daily job moves them on afterwards. The ISO week-year
 * differs from jahr only at the turn of the year: week 1 in December belongs to jahr+1, week 52/53
 * in January to jahr-1. A zero in kalenderwoche, monat or jahr leaves that period empty (null).
 * Create-only: an imported row is never reset (points earned since stay), one that exists locally
 * (a member earned points before the import) is skipped as lokal_vorhanden.
 * Imports never book points.
 */
class PointStatisticImporter extends Importer
{
    public const SOURCE = 'stvc.punktestatistiken';

    public function key(): string
    {
        return 'point_statistics';
    }

    public function run(ImportReport $report): void
    {
        $unresolved = [];

        foreach (DB::connection(MemberImporter::CONNECTION)->table('punktestatistiken')->lazyById() as $row) {
            $user = LegacyNickname::resolve((string) $row->nickname);

            if ($user === null) {
                $name = LegacyForumText::decode($row->nickname);
                $unresolved[$name] = ($unresolved[$name] ?? 0) + 1;
                $report->skipped($this->key(), 'nickname_unbekannt');

                continue;
            }

            $weekNumber = (int) $row->kalenderwoche;
            $monthNumber = (int) $row->monat;
            $year = (int) $row->jahr;

            $weekYear = $year;

            if ($weekNumber === 1 && $monthNumber === 12) {
                $weekYear++;
            } elseif ($weekNumber >= 52 && $monthNumber === 1) {
                $weekYear--;
            }

            $values = [
                'user_id' => $user->id,
                'week' => $year > 0 && $weekNumber > 0 ? sprintf('%04d-W%02d', $weekYear, $weekNumber) : null,
                'week_points' => (int) $row->k_punkte,
                'prev_week_points' => (int) $row->punkte_vorwoche,
                'month' => $year > 0 && $monthNumber > 0 ? sprintf('%04d-%02d', $year, $monthNumber) : null,
                'month_points' => (int) $row->m_punkte,
                'prev_month_points' => (int) $row->punkte_vormonat,
                'year' => $year > 0 ? $year : null,
                'year_points' => (int) $row->j_punkte,
                'prev_year_points' => (int) $row->punkte_vorjahr,
            ];

            $this->createOnly(
                PointStatistic::class,
                self::SOURCE,
                $row->id,
                "punktestatistiken:{$row->id}",
                fn (PointStatistic $statistic) => $statistic->forceFill($values),
                fn () => PointStatistic::query()->where('user_id', $user->id)->exists(),
            );
        }

        $this->warnUnresolvedNicknames($report, $unresolved, 'Statistiken');
    }
}
