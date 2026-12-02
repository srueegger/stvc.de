<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use App\Import\Legacy\LegacyText;
use App\Import\SkipRecord;
use App\Models\ArchivePage;
use App\Models\ArchiveSection;
use App\Publishing\PublicationStatus;
use Illuminate\Support\Str;

/**
 * Archive pages: struktur_5 rubric 12 (Technikcenter) and struktur_11 (Kochrezepte).
 */
class ArchiveImporter extends Importer
{
    public const TECH_SOURCE = 'stvcwebsite.struktur_5';

    public const RECIPE_SOURCE = 'stvcwebsite.struktur_11';

    private const TECH_RUBRIC = 12;

    /** @var array<string, ArchiveSection> */
    private array $sections = [];

    public function key(): string
    {
        return 'archive';
    }

    public function searchableModels(): array
    {
        return [ArchivePage::class];
    }

    public function run(ImportReport $report): void
    {
        $this->sections = [];

        foreach ($this->legacy()->table('struktur_5')->where('rubriken_id', self::TECH_RUBRIC)->lazyById() as $row) {
            $this->upsertPage($report, self::TECH_SOURCE, 'struktur_5', 'technikcenter', $row, fn () => $this->techBody($row));
        }

        foreach ($this->legacy()->table('struktur_11')->lazyById() as $row) {
            $this->upsertPage($report, self::RECIPE_SOURCE, 'struktur_11', 'kochrezepte', $row, fn () => $this->recipeBody($row));
        }
    }

    private function upsertPage(ImportReport $report, string $source, string $table, string $sectionKey, object $row, callable $body): void
    {
        $ref = "{$table}:{$row->id}";
        $publishedAt = LegacyText::timestamp($row->erstellungsdatum);

        $this->upsertByLegacy(
            ArchivePage::class,
            $source,
            $row->id,
            function (ArchivePage $page) use ($row, $sectionKey, $body, $publishedAt, $report, $ref) {
                $title = LegacyText::plain($row->titel);

                if ($title === null || $title === '') {
                    throw new SkipRecord('ohne Titel');
                }

                $page->fill([
                    'archive_section_id' => $this->section($sectionKey)->id,
                    'title' => $title,
                    'body' => $body(),
                ]);

                if ($publishedAt === null) {
                    $report->warn($this->key(), $ref, 'ohne Erstellungsdatum, als Entwurf importiert');
                }

                $page->forceFill([
                    'status' => $publishedAt !== null && (string) $row->aktiv === '1' ? PublicationStatus::Published : PublicationStatus::Draft,
                    'published_at' => $publishedAt ?? $page->published_at ?? now(),
                    'created_by' => null,
                ]);
            },
        );
    }

    private function techBody(object $row): ?string
    {
        $parts = [LegacyText::html($row->einleitung), LegacyText::html($row->inhalt)];
        $body = implode("\n", array_filter($parts, fn (?string $part) => $part !== null));

        return $body === '' ? null : $body;
    }

    private function recipeBody(object $row): ?string
    {
        $ingredients = LegacyText::html($row->zutatenliste);

        $parts = [
            LegacyText::html($row->inhalt_teil1),
            $ingredients === null ? null : "<h2>Zutaten</h2>\n".$ingredients,
            LegacyText::html($row->inhalt_teil2),
        ];

        $body = implode("\n", array_filter($parts, fn (?string $part) => $part !== null));

        return $body === '' ? null : $body;
    }

    private function section(string $key): ArchiveSection
    {
        $slug = config('stvc-import.archive_sections')[$key] ?? $key;

        return $this->sections[$key] ??= ArchiveSection::firstOrCreate(['slug' => $slug], ['title' => Str::headline($slug)]);
    }
}
