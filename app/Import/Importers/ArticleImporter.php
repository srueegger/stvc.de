<?php

namespace App\Import\Importers;

use App\Enums\ArticleType;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyRubrics;
use App\Import\Legacy\LegacyText;
use App\Import\SkipRecord;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\LegacyId;
use App\Models\Series;
use App\Models\Tag;
use App\Publishing\PublicationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Magazine: struktur_17 (news, columns, specials), struktur_5 (focus articles of
 * rubrics 4/5/11/20) and artikelserien/struktur_6 (focus series and their parts).
 *
 * News get a second legacy id (struktur_17.index = erstellungsdatum), the file
 * index of the old site that media, comments and redirects refer to.
 */
class ArticleImporter extends Importer
{
    public const NEWS_SOURCE = 'stvcwebsite.struktur_17';

    public const NEWS_INDEX_SOURCE = 'stvcwebsite.struktur_17.index';

    public const FOCUS_SOURCE = 'stvcwebsite.struktur_5';

    public const SERIES_SOURCE = 'stvcwebsite.artikelserien';

    public const PART_SOURCE = 'stvcwebsite.struktur_6';

    /** Rubrics of struktur_5 that become focus articles (12 is not part of the magazine). */
    private const FOCUS_RUBRICS = [4, 5, 11, 20];

    private const NEWS_RUBRIC = 9;

    private LegacyRubrics $rubrics;

    /** @var array<int, array{name:?string, url:?string}> */
    private array $sources = [];

    /** @var array<string, Tag> */
    private array $tags = [];

    /** @var array<int, Series|null> */
    private array $seriesByLegacyId = [];

    public function key(): string
    {
        return 'articles';
    }

    public function searchableModels(): array
    {
        return [Article::class];
    }

    public function run(ImportReport $report): void
    {
        $this->rubrics = new LegacyRubrics;
        $this->tags = [];
        $this->seriesByLegacyId = [];
        $this->loadSources($report);

        $this->importNews($report);
        $this->importFocus($report);
        $this->importArticleSeries();
        $this->importParts($report);
    }

    private function importNews(ImportReport $report): void
    {
        $subdivisions = config('stvc-import.news_subdivisions');

        foreach ($this->legacy()->table('struktur_17')->lazyById() as $row) {
            $subdivision = $subdivisions[(int) $row->unterteilung_id] ?? null;

            if ($subdivision === null) {
                $report->warn($this->key(), "struktur_17:{$row->id}", "unbekannte Unterteilung {$row->unterteilung_id}, als News ohne Tag importiert");
            }

            $type = ArticleType::from($subdivision['type'] ?? 'news');
            $subdivisionTitle = $this->rubrics->subdivisionTitle((int) $row->unterteilung_id, (int) ($row->rubriken_id ?: self::NEWS_RUBRIC));

            [$sourceName, $sourceUrl] = $this->newsSource($row);

            if ($sourceUrl !== null && ! $this->isHttpUrl($sourceUrl)) {
                $report->warn($this->key(), "struktur_17:{$row->id}", 'Quellen-URL ohne http(s)://, nicht uebernommen');
                $sourceUrl = null;
            }

            $this->upsertArticle($report, self::NEWS_SOURCE, $row, [
                'type' => $type,
                'kicker' => $this->blankToNull(LegacyText::plain($row->schlagtitel)),
                'source_name' => $sourceName,
                'source_url' => $sourceUrl,
            ], $subdivision['tag'] ?? null, $this->seriesForTitle($subdivisionTitle), [$row->redakteur_id], $row->erstellungsdatum);
        }
    }

    private function importFocus(ImportReport $report): void
    {
        $rows = $this->legacy()->table('struktur_5')->whereIn('rubriken_id', self::FOCUS_RUBRICS)->lazyById();

        foreach ($rows as $row) {
            $rubricId = (int) $row->rubriken_id;
            $title = (int) $row->unterteilung_id > 0 ? $this->rubrics->subdivisionTitle((int) $row->unterteilung_id, $rubricId) : null;

            $series = $this->rubrics->seriesForRubric($rubricId) ?? $this->seriesForTitle($title);

            $this->upsertArticle($report, self::FOCUS_SOURCE, $row, [
                'type' => ArticleType::Focus,
            ], $title, $series, [$row->redakteur_id], null);
        }
    }

    private function importArticleSeries(): void
    {
        foreach ($this->legacy()->table('artikelserien')->lazyById() as $row) {
            $this->upsertByLegacy(ArticleSeries::class, self::SERIES_SOURCE, $row->id, function (ArticleSeries $series) use ($row) {
                $title = LegacyText::plain($row->titel);

                if ($title === null) {
                    throw new SkipRecord('ohne Titel');
                }

                // The old table has no description column.
                $series->title = $title;
            });
        }
    }

    private function importParts(ImportReport $report): void
    {
        foreach ($this->legacy()->table('struktur_6')->lazyById() as $row) {
            $articleSeries = $row->artikelserien_id === null ? null : ArticleSeries::findByLegacy(self::SERIES_SOURCE, $row->artikelserien_id);

            if ($articleSeries === null) {
                $report->warn($this->key(), "struktur_6:{$row->id}", 'Artikelserie nicht importiert, ohne Serienbezug importiert');
            }

            $this->upsertArticle($report, self::PART_SOURCE, $row, [
                'type' => ArticleType::Focus,
                'article_series_id' => $articleSeries?->id,
                'part_number' => $row->teilnummer === null ? null : (int) $row->teilnummer,
            ], null, null, [$row->redakteur_id, $row->redakteur_id_zusatz ?? null], null);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes  type-specific attributes
     * @param  list<int|string|null>  $editorIds
     * @param  int|string|null  $indexValue  erstellungsdatum to register as file index (news only)
     */
    private function upsertArticle(ImportReport $report, string $source, object $row, array $attributes, ?string $tag, ?Series $series, array $editorIds, int|string|null $indexValue): void
    {
        $ref = substr($source, strlen('stvcwebsite.')).":{$row->id}";
        $publishedAt = LegacyText::timestamp($row->erstellungsdatum);

        $this->upsertByLegacy(
            Article::class,
            $source,
            $row->id,
            function (Article $article) use ($row, $attributes, $publishedAt, $report, $ref) {
                $title = LegacyText::plain($row->titel);

                if ($title === null || $title === '') {
                    throw new SkipRecord('ohne Titel');
                }

                $article->fill($attributes + [
                    'title' => $title,
                    'lead' => LegacyText::plain($row->einleitung),
                    'body' => LegacyText::html($row->inhalt),
                    'views' => (int) $row->aufrufe,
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
            function (Article $article) use ($tag, $series, $editorIds, $indexValue, $publishedAt, $report, $ref) {
                $changed = $this->syncIds($article->authors(), $this->authorIds($editorIds));
                $changed = $this->syncIds($article->tags(), $tag === null ? [] : [$this->tag($tag)->id]) || $changed;
                $changed = $this->syncIds($article->series(), $series === null ? [] : [$series->id]) || $changed;

                if ($indexValue !== null && $publishedAt !== null) {
                    $changed = $this->linkIndex($article, (int) $indexValue, $report, $ref) || $changed;
                }

                return $changed;
            },
        );
    }

    /**
     * Registers erstellungsdatum as second legacy id; a taken index stays with
     * the first article (warning, no repointing).
     */
    private function linkIndex(Article $article, int $index, ImportReport $report, string $ref): bool
    {
        $mapping = LegacyId::query()
            ->where('source', self::NEWS_INDEX_SOURCE)
            ->where('legacy_id', (string) $index)
            ->first();

        if ($mapping === null) {
            $article->assignLegacyId(self::NEWS_INDEX_SOURCE, $index);

            return true;
        }

        if ($mapping->model_type !== $article->getMorphClass() || (int) $mapping->model_id !== $article->id) {
            $report->warn($this->key(), $ref, "Dateiindex {$index} gehoert bereits zu einer anderen News, nicht zugeordnet");
        }

        return false;
    }

    /**
     * @param  list<int|string|null>  $editorIds
     * @return list<int>
     */
    private function authorIds(array $editorIds): array
    {
        $ids = [];

        foreach ($editorIds as $editorId) {
            $author = $this->rubrics->authorForEditor($editorId === null ? null : (int) $editorId);

            if ($author !== null) {
                $ids[$author->id] = $author->id;
            }
        }

        return array_values($ids);
    }

    /**
     * @template TRelated of Model
     *
     * @param  BelongsToMany<TRelated, Article>  $relation
     * @param  list<int>  $ids
     */
    private function syncIds(BelongsToMany $relation, array $ids): bool
    {
        $result = $relation->sync($ids);

        return $result['attached'] !== [] || $result['detached'] !== [] || $result['updated'] !== [];
    }

    private function tag(string $name): Tag
    {
        return $this->tags[$name] ??= Tag::firstOrCreate(['name' => $name]);
    }

    private function seriesForTitle(?string $title): ?Series
    {
        $legacyId = $title === null ? null : (config('stvc-import.subdivision_series')[$title] ?? null);

        if ($legacyId === null) {
            return null;
        }

        if (! array_key_exists($legacyId, $this->seriesByLegacyId)) {
            $this->seriesByLegacyId[$legacyId] = Series::findByLegacy(SeriesImporter::SOURCE, $legacyId);
        }

        return $this->seriesByLegacyId[$legacyId];
    }

    /**
     * @return array{0:?string, 1:?string} name and url; newsquellen when quellenauswahl > 0
     */
    private function newsSource(object $row): array
    {
        $choice = (int) $row->quellenauswahl;

        if ($choice > 0 && isset($this->sources[$choice])) {
            return [$this->sources[$choice]['name'], $this->sources[$choice]['url']];
        }

        return [
            $this->blankToNull(LegacyText::plain($row->quellenname)),
            $this->blankToNull(LegacyText::plain($row->quellenurl)),
        ];
    }

    private function loadSources(ImportReport $report): void
    {
        $this->sources = [];

        foreach ($this->legacy()->table('newsquellen')->get() as $row) {
            $this->sources[(int) $row->id] = [
                'name' => $this->blankToNull(LegacyText::plain($row->quellenname)),
                'url' => $this->blankToNull(LegacyText::plain($row->quellenurl)),
            ];
            $this->warnRemovedEmails($report, "newsquellen:{$row->id}");
        }
    }

    private function isHttpUrl(string $url): bool
    {
        return (bool) preg_match('#^https?://\S+$#i', $url);
    }

    private function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
