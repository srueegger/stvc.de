<?php

namespace App\Import\Legacy;

use App\Models\Author;
use App\Models\Episode;
use App\Models\Series;
use Illuminate\Support\Facades\DB;

/**
 * Lookups from legacy rubric/editor/episode references to the new models.
 *
 * Every table is loaded once per instance on first use, so create one
 * instance per import run (after the referenced models were imported).
 */
class LegacyRubrics
{
    /** @var array<int, Series|null> */
    private array $seriesByLegacyId = [];

    /** @var array<int, array<int, int>>|null serien_id => episodennummer => episoden.id */
    private ?array $episodeIds = null;

    /** @var array<int, int|null> series.id => legacy serien.id */
    private array $seriesLegacyIds = [];

    /** @var array<int, Episode|null> legacy episoden.id => Episode */
    private array $episodes = [];

    /** @var array<int, Author|null> */
    private array $authors = [];

    /** @var array<int, array{rubric:int, subdivision:int, title:?string}>|null */
    private ?array $subdivisions = null;

    /**
     * Maps a legacy points value (0-15, see config stvc-import.rating_scale) onto
     * 0-10 in 0.5 steps. Missing ("none" values, NULL, '') and invalid values → null.
     */
    public static function rating(int|string|null $note): ?float
    {
        $points = self::ratingPoints($note);
        ['min' => $min, 'max' => $max, 'none' => $none] = config('stvc-import.rating_scale');

        if ($points === null || in_array($points, $none, true) || $points < $min || $points > $max) {
            return null;
        }

        return round(($points - $min) / ($max - $min) * 20) / 2;
    }

    /**
     * True if the value is neither a "no rating" marker nor a value on the legacy scale.
     */
    public static function ratingOutOfRange(int|string|null $note): bool
    {
        if ($note === null || trim((string) $note) === '') {
            return false;
        }

        $points = self::ratingPoints($note);

        if ($points === null) {
            return true;
        }

        $scale = config('stvc-import.rating_scale');

        if (in_array($points, $scale['none'], true)) {
            return false;
        }

        return $points < $scale['min'] || $points > $scale['max'];
    }

    private static function ratingPoints(int|string|null $note): ?int
    {
        if ($note === null) {
            return null;
        }

        $value = trim((string) $note);

        return preg_match('/^-?\d+$/', $value) ? (int) $value : null;
    }

    public function seriesForRubric(int $rubricId): ?Series
    {
        $legacySeriesId = config('stvc-import.rubric_series')[$rubricId] ?? null;

        if ($legacySeriesId === null) {
            return null;
        }

        if (! array_key_exists($legacySeriesId, $this->seriesByLegacyId)) {
            $this->seriesByLegacyId[$legacySeriesId] = Series::findByLegacy('stvcwebsite.serien', $legacySeriesId);
        }

        return $this->seriesByLegacyId[$legacySeriesId];
    }

    /**
     * Episode by the legacy episodennummer of the series (as used by struktur_3/8/9/15).
     * This is the legacy number, not number_overall (TOS starts at 0, for example).
     * Results (including misses) are cached, so repeated lookups cost no queries.
     */
    public function episodeByNumber(Series $series, int $episodennummer): ?Episode
    {
        if (! array_key_exists($series->id, $this->seriesLegacyIds)) {
            $legacyId = $series->legacyIds()->where('source', 'stvcwebsite.serien')->value('legacy_id');
            $this->seriesLegacyIds[$series->id] = $legacyId === null ? null : (int) $legacyId;
        }

        $legacySeriesId = $this->seriesLegacyIds[$series->id];

        if ($legacySeriesId === null) {
            return null;
        }

        $this->episodeIds ??= $this->loadEpisodeIds();
        $episodeId = $this->episodeIds[$legacySeriesId][$episodennummer] ?? null;

        if ($episodeId === null) {
            return null;
        }

        if (! array_key_exists($episodeId, $this->episodes)) {
            $this->episodes[$episodeId] = Episode::findByLegacy('stvcwebsite.episoden', $episodeId);
        }

        return $this->episodes[$episodeId];
    }

    public function authorForEditor(?int $redakteurId): ?Author
    {
        if ($redakteurId === null || $redakteurId <= 0) {
            return null;
        }

        if (! array_key_exists($redakteurId, $this->authors)) {
            $this->authors[$redakteurId] = Author::findByLegacy('stvcwebsite.redakteure', $redakteurId);
        }

        return $this->authors[$redakteurId];
    }

    /**
     * Decoded title of a rubric subdivision: by rubriken_unterteilungen.id, or, with
     * $rubricId, by the per-rubric unterteilung_id (as stored in struktur_* rows).
     */
    public function subdivisionTitle(int $id, ?int $rubricId = null): ?string
    {
        $this->subdivisions ??= $this->loadSubdivisions();

        if ($rubricId === null) {
            return $this->subdivisions[$id]['title'] ?? null;
        }

        foreach ($this->subdivisions as $row) {
            if ($row['rubric'] === $rubricId && $row['subdivision'] === $id) {
                return $row['title'];
            }
        }

        return null;
    }

    /**
     * @return array<int, array<int, int>>
     */
    private function loadEpisodeIds(): array
    {
        $map = [];

        foreach (DB::connection('legacy')->table('episoden')->select(['id', 'serien_id', 'episodennummer'])->orderBy('id')->cursor() as $row) {
            if ($row->serien_id !== null && $row->episodennummer !== null) {
                $map[(int) $row->serien_id][(int) $row->episodennummer] ??= (int) $row->id;
            }
        }

        return $map;
    }

    /**
     * @return array<int, array{rubric:int, subdivision:int, title:?string}>
     */
    private function loadSubdivisions(): array
    {
        $map = [];

        foreach (DB::connection('legacy')->table('rubriken_unterteilungen')->select(['id', 'rubriken_id', 'unterteilung_id', 'titel'])->orderBy('id')->cursor() as $row) {
            $map[(int) $row->id] = [
                'rubric' => (int) $row->rubriken_id,
                'subdivision' => (int) $row->unterteilung_id,
                'title' => LegacyText::plain($row->titel),
            ];
        }

        return $map;
    }
}
