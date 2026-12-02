<?php

namespace App\Import\Importers;

use App\Enums\Market;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyNumbers;
use App\Import\Legacy\LegacyRubrics;
use App\Import\Legacy\LegacyText;
use App\Import\SkipRecord;
use App\Models\EpisodeViewership;
use Carbon\CarbonImmutable;

/**
 * struktur_8 (German ratings) and struktur_9 (US ratings) → EpisodeViewership.
 *
 * The legacy columns are DECIMAL(3,2): viewers in millions, shares in percent, both
 * clamped at 9.99 (the real figure was larger), and 0 means "unknown". Clamped and
 * zero values are therefore imported as null (clamped ones with a warning).
 * Episodes are resolved by rubric and the legacy episodennummer (not number_overall).
 * One legacy row (premiere, each repeat) becomes one viewership row.
 */
class ViewershipImporter extends Importer
{
    public const SOURCE_DE = 'stvcwebsite.struktur_8';

    public const SOURCE_US = 'stvcwebsite.struktur_9';

    private LegacyRubrics $rubrics;

    public function key(): string
    {
        return 'viewerships';
    }

    public function run(ImportReport $report): void
    {
        $this->rubrics = new LegacyRubrics;

        foreach ($this->legacy()->table('struktur_8')->lazyById() as $row) {
            $this->import($row, Market::DE, self::SOURCE_DE, 'struktur_8', $report, fn (array &$problems) => [
                'viewers' => $this->viewers($row->zuschauer3, 'zuschauer3', $problems),
                'share' => $this->decimal($row->marktanteil3, 'marktanteil3', $problems),
                'viewers_14_49' => $this->viewers($row->zuschauer1449, 'zuschauer1449', $problems),
                'share_14_49' => $this->decimal($row->marktanteil1449, 'marktanteil1449', $problems),
            ]);
        }

        foreach ($this->legacy()->table('struktur_9')->lazyById() as $row) {
            $this->import($row, Market::US, self::SOURCE_US, 'struktur_9', $report, fn (array &$problems) => [
                'rating' => $this->decimal($row->nationalrating, 'nationalrating', $problems),
                'rating_share' => $this->decimal($row->nationalratingshare, 'nationalratingshare', $problems),
                'rank' => $this->rank($row->rank, $problems),
                'viewers' => $this->viewers($row->viewers, 'viewers', $problems),
                'overnight_rating' => $this->decimal($row->overnightrating, 'overnightrating', $problems),
                'overnight_share' => $this->decimal($row->overnightratingshare, 'overnightratingshare', $problems),
            ]);
        }
    }

    /**
     * @param  callable(array<int, string>&): array<string, mixed>  $values
     */
    private function import(object $row, Market $market, string $source, string $table, ImportReport $report, callable $values): void
    {
        $this->upsertByLegacy(
            EpisodeViewership::class,
            $source,
            $row->id,
            function (EpisodeViewership $viewership) use ($row, $market, $table, $report, $values) {
                if ((string) $row->aktiv === '0') {
                    throw new SkipRecord('inaktiv');
                }

                $series = $row->rubriken_id === null ? null : $this->rubrics->seriesForRubric((int) $row->rubriken_id);

                if ($series === null) {
                    throw new SkipRecord('Rubrik ohne Serie');
                }

                $episode = $row->episodennummer === null ? null : $this->rubrics->episodeByNumber($series, (int) $row->episodennummer);

                if ($episode === null) {
                    throw new SkipRecord('Episode nicht gefunden');
                }

                $problems = [];
                $attributes = $values($problems);

                $viewership->fill([
                    'episode_id' => $episode->id,
                    'market' => $market,
                    'aired_on' => $this->airedOn($row->ausstrahlungsdatum, $problems),
                    'note' => $this->note($row),
                    ...$attributes,
                ]);

                if ($problems !== []) {
                    $report->warn($this->key(), "{$table}:{$row->id}", implode('; ', $problems));
                }
            },
        );
    }

    /**
     * @param  array<int, string>  $problems
     */
    private function decimal(mixed $raw, string $column, array &$problems): ?float
    {
        if (LegacyNumbers::isBlank($raw)) {
            return null;
        }

        $value = LegacyNumbers::decimal($raw);

        if ($value === null) {
            $problems[] = "{$column} '{$raw}' nicht lesbar, ohne Wert importiert";

            return null;
        }

        return $this->usable($value, $column, $problems);
    }

    /**
     * @param  array<int, string>  $problems
     */
    private function viewers(mixed $raw, string $column, array &$problems): ?int
    {
        if (LegacyNumbers::isBlank($raw)) {
            return null;
        }

        $value = LegacyNumbers::viewers($raw);

        if ($value === null) {
            $problems[] = "{$column} '{$raw}' nicht lesbar, ohne Wert importiert";

            return null;
        }

        $millions = $this->usable($value / 1_000_000, $column, $problems);

        return $millions === null ? null : $value;
    }

    /**
     * Zero means "unknown" in the old data, the clamp value 9.99 an unknown larger figure.
     *
     * @param  array<int, string>  $problems
     */
    private function usable(float $value, string $column, array &$problems): ?float
    {
        if ($value <= 0) {
            return null;
        }

        if (LegacyNumbers::isClamped($value)) {
            $problems[] = "{$column} auf 9.99 abgeschnitten, ohne Wert importiert";

            return null;
        }

        return $value;
    }

    /**
     * @param  array<int, string>  $problems
     */
    private function rank(mixed $raw, array &$problems): ?int
    {
        $rank = LegacyNumbers::rank($raw);

        if ($rank === null && ! LegacyNumbers::isBlank($raw) && (string) (int) $raw !== '0') {
            $problems[] = "rank '{$raw}' nicht ganzzahlig, ohne Wert importiert";
        }

        return $rank;
    }

    /**
     * @param  array<int, string>  $problems
     */
    private function airedOn(?string $raw, array &$problems): ?CarbonImmutable
    {
        if (LegacyNumbers::isBlank($raw)) {
            return null;
        }

        $date = is_numeric($raw) ? LegacyText::timestamp($raw) : LegacyText::germanDate($raw);

        if ($date === null) {
            $problems[] = "ausstrahlungsdatum '{$raw}' ungueltig, ohne Datum importiert";
        }

        return $date?->startOfDay();
    }

    private function note(object $row): ?string
    {
        $parts = array_filter([LegacyText::plain($row->zusatzbemerkung), LegacyText::plain($row->mitteilung)]);

        return $parts === [] ? null : implode("\n", $parts);
    }
}
