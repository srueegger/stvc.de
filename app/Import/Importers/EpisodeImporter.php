<?php

namespace App\Import\Importers;

use App\Enums\SeriesType;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyRubrics;
use App\Import\Legacy\LegacyText;
use App\Import\SkipRecord;
use App\Models\Episode;
use App\Models\LegacyId;
use App\Models\Season;
use App\Models\Series;
use App\Publishing\PublicationStatus;

/**
 * episoden (+ review from struktur_3) → Season and Episode.
 *
 * Numbering: episoden.episodennummer is the running number within the series
 * (not within the season) and the key struktur_3/8/9/15 refer to. It does not
 * always follow episoden.id (ENT) and starts at 0 for TOS, so number_overall and
 * number_in_season are 1-based positions in (episodennummer, id) order, and
 * reviews are matched on the legacy episodennummer.
 */
class EpisodeImporter extends Importer
{
    public const SOURCE = 'stvcwebsite.episoden';

    public const REVIEW_SOURCE = 'stvcwebsite.struktur_3';

    /** @var array<int, array{overall:int, in_season:?int}> episoden.id => numbers */
    private array $numbers = [];

    /** @var array<int, array<int, int>> serien_id => episodennummer => struktur_3.id */
    private array $reviewIds = [];

    /** @var array<int, Series|null> */
    private array $series = [];

    public function key(): string
    {
        return 'episodes';
    }

    public function searchableModels(): array
    {
        return [Episode::class];
    }

    public function run(ImportReport $report): void
    {
        $this->numbers = [];
        $this->reviewIds = [];
        $this->series = [];

        $episodeNumbers = $this->computeNumbers();
        $this->indexReviews($report, $episodeNumbers);

        foreach ($this->legacy()->table('episoden')->lazyById() as $row) {
            $review = null;

            if ($row->serien_id !== null && $row->episodennummer !== null) {
                $reviewId = $this->reviewIds[(int) $row->serien_id][(int) $row->episodennummer] ?? null;
                $found = $reviewId === null ? null : $this->legacy()->table('struktur_3')->find($reviewId);
                // Rows come back as stdClass (default fetch mode), never as arrays.
                $review = is_object($found) ? $found : null;
            }

            $this->upsertByLegacy(
                Episode::class,
                self::SOURCE,
                $row->id,
                fn (Episode $episode) => $this->fill($episode, $row, $review, $report),
                fn (Episode $episode) => $review !== null && $this->linkReview($episode, (int) $review->id),
            );
        }
    }

    private function fill(Episode $episode, object $row, ?object $review, ImportReport $report): void
    {
        $series = $this->seriesFor($row->serien_id);
        $title = LegacyText::plain($row->titel);

        if ($title === null || $title === '') {
            throw new SkipRecord('ohne Titel');
        }

        $isFilm = $series->type === SeriesType::FilmSeries;
        $season = null;

        if (! $isFilm && $row->staffelnummer !== null) {
            $season = Season::firstOrCreate(['series_id' => $series->id, 'number' => (int) $row->staffelnummer]);
        } elseif (! $isFilm) {
            $report->warn($this->key(), "episoden:{$row->id}", 'ohne Staffelnummer, ohne Staffel importiert');
        }

        $airedDe = LegacyText::germanDate($row->erstausstrahlung_deutsch);

        $episode->fill([
            'series_id' => $series->id,
            'season_id' => $season?->id,
            'number_overall' => $this->numbers[$row->id]['overall'],
            'number_in_season' => $season === null ? null : $this->numbers[$row->id]['in_season'],
            'title' => $title,
            'synopsis' => LegacyText::plain($row->kurzinhalt),
            'aired_de' => $airedDe,
            'aired_us' => LegacyText::germanDate($row->erstausstrahlung_us),
            'original_title' => $review ? $this->originalTitle($review->originaltitel) : null,
            'content' => $review ? LegacyText::html($review->inhalt) : null,
            'critique' => $review ? LegacyText::html($review->kritik) : null,
            'verdict' => $review ? LegacyText::html($review->fazit) : null,
            'rating' => $review ? $this->rating($review, $report) : null,
            'director' => $review ? $this->blankToNull(LegacyText::plain($review->regie)) : null,
            'story_by' => $review ? $this->blankToNull(LegacyText::plain($review->story)) : null,
            'written_by' => $review ? $this->blankToNull(LegacyText::plain($review->drehbuch)) : null,
            'guest_stars' => $review ? $this->blankToNull(LegacyText::plain($review->gaststars)) : null,
        ]);

        // Base data is public; only an inactive review keeps the episode as draft.
        $published = $review === null || (string) $review->aktiv === '1';
        $publishedAt = ($review ? LegacyText::timestamp($review->erstellungsdatum) : null)
            ?? $airedDe
            ?? $episode->published_at
            ?? now();

        $episode->forceFill([
            'status' => $published ? PublicationStatus::Published : PublicationStatus::Draft,
            'published_at' => $publishedAt,
            'created_by' => null,
        ]);
    }

    /**
     * Registers struktur_3.id as second legacy id of the episode.
     */
    private function linkReview(Episode $episode, int $reviewId): bool
    {
        $mapping = LegacyId::query()
            ->where('source', self::REVIEW_SOURCE)
            ->where('legacy_id', (string) $reviewId)
            ->first();

        if ($mapping === null) {
            $episode->assignLegacyId(self::REVIEW_SOURCE, $reviewId);

            return true;
        }

        if ($mapping->model_type !== $episode->getMorphClass() || (int) $mapping->model_id !== $episode->id) {
            $mapping->forceFill(['model_type' => $episode->getMorphClass(), 'model_id' => $episode->id])->save();

            return true;
        }

        return false;
    }

    private function rating(object $review, ImportReport $report): ?float
    {
        if (LegacyRubrics::ratingOutOfRange($review->note)) {
            $report->warn($this->key(), "struktur_3:{$review->id}", "Note {$review->note} ausserhalb der Altskala, ohne Note importiert");
        }

        return LegacyRubrics::rating($review->note);
    }

    private function originalTitle(?string $raw): ?string
    {
        $title = $this->blankToNull(LegacyText::plain($raw));

        // The old site wrapped many original titles in quotes ("Parallax").
        if ($title !== null && preg_match('/^"([^"]+)"$/', $title, $m)) {
            return trim($m[1]);
        }

        return $title;
    }

    private function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }

    private function seriesFor(int|string|null $legacySeriesId): Series
    {
        if ($legacySeriesId === null) {
            throw new SkipRecord('ohne Serie');
        }

        $id = (int) $legacySeriesId;

        if (! array_key_exists($id, $this->series)) {
            $this->series[$id] = Series::findByLegacy(SeriesImporter::SOURCE, $id);
        }

        return $this->series[$id] ?? throw new SkipRecord('Serie nicht importiert');
    }

    /**
     * Positions in (episodennummer, id) order per series and per season.
     *
     * @return array<int, array<int, true>> serien_id => episodennummer => true
     */
    private function computeNumbers(): array
    {
        $overall = [];
        $inSeason = [];
        $known = [];

        $rows = $this->legacy()->table('episoden')
            ->select(['id', 'serien_id', 'staffelnummer', 'episodennummer'])
            ->orderBy('serien_id')
            ->orderByRaw('episodennummer IS NULL')
            ->orderBy('episodennummer')
            ->orderBy('id')
            ->cursor();

        foreach ($rows as $row) {
            $series = (int) $row->serien_id;
            $seasonKey = $series.':'.($row->staffelnummer ?? '-');

            $overall[$series] = ($overall[$series] ?? 0) + 1;
            $inSeason[$seasonKey] = ($inSeason[$seasonKey] ?? 0) + 1;

            $this->numbers[(int) $row->id] = [
                'overall' => $overall[$series],
                'in_season' => $row->staffelnummer === null ? null : $inSeason[$seasonKey],
            ];

            if ($row->episodennummer !== null) {
                $known[$series][(int) $row->episodennummer] = true;
            }
        }

        return $known;
    }

    /**
     * Indexes struktur_3 by (legacy series, episodennummer); warns about reviews
     * without a series or episode and about duplicates (the first one wins).
     *
     * @param  array<int, array<int, true>>  $episodeNumbers
     */
    private function indexReviews(ImportReport $report, array $episodeNumbers): void
    {
        $rubricSeries = config('stvc-import.rubric_series');

        $rows = $this->legacy()->table('struktur_3')
            ->select(['id', 'rubriken_id', 'episodennummer'])
            ->orderBy('id')
            ->cursor();

        foreach ($rows as $row) {
            $ref = "struktur_3:{$row->id}";
            $series = $rubricSeries[(int) $row->rubriken_id] ?? null;

            if ($series === null || $row->episodennummer === null) {
                $report->warn($this->key(), $ref, "Review ohne Serie/Episodennummer (Rubrik {$row->rubriken_id}), nicht importiert");

                continue;
            }

            $number = (int) $row->episodennummer;

            if (! isset($episodeNumbers[$series][$number])) {
                $report->warn($this->key(), $ref, "keine Episode {$number} in Serie {$series}, Review nicht importiert");

                continue;
            }

            if (isset($this->reviewIds[$series][$number])) {
                $report->warn($this->key(), $ref, "weiteres Review zu Episode {$number} in Serie {$series}, ignoriert");

                continue;
            }

            $this->reviewIds[$series][$number] = (int) $row->id;
        }
    }
}
