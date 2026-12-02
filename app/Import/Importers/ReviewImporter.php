<?php

namespace App\Import\Importers;

use App\Enums\ArticleType;
use App\Enums\ReviewSubjectType;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyRubrics;
use App\Import\Legacy\LegacyText;
use App\Import\SkipRecord;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\ReviewSubject;
use App\Publishing\PublicationStatus;

/**
 * Reviews: struktur_2 (books), struktur_4 (films), struktur_13 (games).
 *
 * Each row becomes an Article of type review plus a ReviewSubject. The legacy
 * "note" (0-15 points) becomes overall_score 0-10 (LegacyRubrics::rating). The
 * partial ratings keep their small legacy integer scale (films 0-5, games 0-4
 * observed; 0 = "none/lowest"), only NULL values are left out.
 */
class ReviewImporter extends Importer
{
    public const BOOK_SOURCE = 'stvcwebsite.struktur_2';

    public const FILM_SOURCE = 'stvcwebsite.struktur_4';

    public const GAME_SOURCE = 'stvcwebsite.struktur_13';

    private const FILM_SCORES = ['action', 'spannung', 'humor', 'erotik', 'anspruch'];

    private const GAME_SCORES = ['grafik', 'sound', 'bedienung', 'spieltiefe', 'multiplayer'];

    private LegacyRubrics $rubrics;

    public function key(): string
    {
        return 'reviews';
    }

    public function searchableModels(): array
    {
        return [Article::class];
    }

    public function run(ImportReport $report): void
    {
        $this->rubrics = new LegacyRubrics;

        foreach ([
            ['struktur_2', self::BOOK_SOURCE, ReviewSubjectType::Book],
            ['struktur_4', self::FILM_SOURCE, ReviewSubjectType::Film],
            ['struktur_13', self::GAME_SOURCE, ReviewSubjectType::Game],
        ] as [$table, $source, $type]) {
            foreach ($this->legacy()->table($table)->lazyById() as $row) {
                $this->importRow($report, $table, $source, $type, $row);
            }
        }
    }

    private function importRow(ImportReport $report, string $table, string $source, ReviewSubjectType $type, object $row): void
    {
        $ref = "{$table}:{$row->id}";
        $publishedAt = LegacyText::timestamp($row->erstellungsdatum);

        $this->upsertByLegacy(
            Article::class,
            $source,
            $row->id,
            function (Article $article) use ($row, $type, $publishedAt, $report, $ref) {
                $title = LegacyText::plain($row->titel);

                if ($title === null || $title === '') {
                    throw new SkipRecord('ohne Titel');
                }

                // Game reviews are titled "Review"/"Preview"; the game is the article series (as on the old page).
                $game = $type === ReviewSubjectType::Game ? $this->gameTitle($row) : null;
                $title = $game === null ? $title : "{$title} ({$game})";

                $article->fill([
                    'type' => ArticleType::Review,
                    'title' => $title,
                    'lead' => LegacyText::plain($row->vorschautext),
                    'body' => $this->body($row, $type),
                    'views' => (int) $row->aufrufe,
                    'article_series_id' => $type === ReviewSubjectType::Game ? $this->articleSeriesId($row) : null,
                ]);

                if ($publishedAt === null) {
                    $report->warn($this->key(), $ref, 'ohne Erstellungsdatum, als Entwurf importiert');
                }

                $article->forceFill([
                    'status' => $publishedAt !== null && (string) $row->aktiv === '1' ? PublicationStatus::Published : PublicationStatus::Draft,
                    'published_at' => $publishedAt ?? $article->published_at ?? now(),
                    'created_by' => null,
                ]);
            },
            function (Article $article) use ($row, $type, $report, $ref) {
                $author = $this->rubrics->authorForEditor($row->redakteur_id === null ? null : (int) $row->redakteur_id);
                $result = $article->authors()->sync($author === null ? [] : [$author->id]);
                $changed = $result['attached'] !== [] || $result['detached'] !== [] || $result['updated'] !== [];

                // Books carry no rating columns.
                $note = $row->note ?? null;

                if (LegacyRubrics::ratingOutOfRange($note)) {
                    $report->warn($this->key(), $ref, "Note {$note} ausserhalb der Altskala, ohne Gesamtwertung importiert");
                }

                $subject = ReviewSubject::query()->firstOrNew(['article_id' => $article->id]);
                $subject->fill([
                    'type' => $type,
                    'title' => ($type === ReviewSubjectType::Game ? $this->gameTitle($row) : null) ?? $article->title,
                    'details' => $this->details($row, $type, $report, $ref),
                    'scores' => $this->scores($row, $type),
                    'overall_score' => LegacyRubrics::rating($note),
                ]);
                $changed = $changed || ! $subject->exists || $subject->isDirty();
                $subject->save();

                return $changed;
            },
        );
    }

    private function body(object $row, ReviewSubjectType $type): ?string
    {
        $main = LegacyText::html($type === ReviewSubjectType::Game ? $row->beschreibung : $row->inhalt);
        $parts = [$main];

        foreach (['kritik' => 'Kritik', 'fazit' => 'Fazit'] as $column => $heading) {
            $html = LegacyText::html($row->{$column} ?? null);

            if ($html !== null) {
                $parts[] = "<h2>{$heading}</h2>\n".$html;
            }
        }

        $body = implode("\n", array_filter($parts, fn (?string $part) => $part !== null));

        return $body === '' ? null : $body;
    }

    /**
     * @return array<string, mixed>
     */
    private function details(object $row, ReviewSubjectType $type, ImportReport $report, string $ref): array
    {
        $details = match ($type) {
            ReviewSubjectType::Book => [
                'isbn' => $this->text($row->isbn),
                'publisher' => $this->text($row->verlag),
                'pages' => $this->positiveInt($row->seitenanzahl),
                'price' => $row->preis === null || (float) $row->preis <= 0 ? null : round((float) $row->preis, 2),
                'volume' => $this->positiveInt($row->bandnummer),
            ],
            ReviewSubjectType::Film => [
                'year' => $this->positiveInt($row->jahr),
                'country' => $this->text($row->land),
                'runtime' => $this->positiveInt($row->spielzeit),
                'director' => $this->text($row->regie),
                'cast' => $this->text($row->darsteller),
                'original_title' => $this->text($row->originaltitel),
            ],
            ReviewSubjectType::Game => [
                'developer' => $this->text($row->entwickler),
                'publisher' => $this->text($row->publisher),
                'genre' => $this->text($row->genre),
                'release' => $this->release($row->releasetermin, $report, $ref),
                'website' => $this->website($row->offiziellewebsite, $report, $ref),
                'min_hardware' => $this->text($row->mindeste_hardware),
                'recommended_hardware' => $this->text($row->empfohlene_hardware),
            ],
        };

        return array_filter($details, fn (mixed $value) => $value !== null);
    }

    /**
     * @return array<string, int>|null
     */
    private function scores(object $row, ReviewSubjectType $type): ?array
    {
        $columns = match ($type) {
            ReviewSubjectType::Book => [],
            ReviewSubjectType::Film => self::FILM_SCORES,
            ReviewSubjectType::Game => self::GAME_SCORES,
        };

        $scores = [];

        foreach ($columns as $column) {
            if ($row->{$column} !== null && (int) $row->{$column} >= 0) {
                $scores[$column] = (int) $row->{$column};
            }
        }

        return $scores === [] ? null : $scores;
    }

    private function release(?string $value, ImportReport $report, string $ref): ?string
    {
        $text = $this->text($value);

        if ($text === null) {
            return null;
        }

        $date = LegacyText::germanDate($text);

        if ($date === null) {
            $report->warn($this->key(), $ref, "Releasetermin '{$text}' nicht lesbar, nicht uebernommen");

            return null;
        }

        return $date->format('Y-m-d');
    }

    private function website(?string $value, ImportReport $report, string $ref): ?string
    {
        $text = $this->text($value);

        if ($text === null) {
            return null;
        }

        if (! preg_match('#^https?://\S+$#i', $text)) {
            $report->warn($this->key(), $ref, 'Website ohne http(s)://, nicht uebernommen');

            return null;
        }

        return $text;
    }

    private function articleSeriesId(object $row): ?int
    {
        if (empty($row->artikelserien_id)) {
            return null;
        }

        return ArticleSeries::findByLegacy(ArticleImporter::SERIES_SOURCE, $row->artikelserien_id)?->id;
    }

    private function gameTitle(object $row): ?string
    {
        if (empty($row->artikelserien_id)) {
            return null;
        }

        return LegacyText::plain($this->legacy()->table('artikelserien')->where('id', $row->artikelserien_id)->value('titel'));
    }

    private function text(?string $value): ?string
    {
        $text = LegacyText::plain($value);

        return $text === null || trim($text) === '' ? null : trim($text);
    }

    private function positiveInt(int|string|null $value): ?int
    {
        return $value !== null && (int) $value > 0 ? (int) $value : null;
    }
}
