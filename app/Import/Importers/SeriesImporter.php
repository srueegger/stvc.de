<?php

namespace App\Import\Importers;

use App\Enums\SeriesType;
use App\Import\ImportReport;
use App\Import\Legacy\LegacyText;
use App\Import\SkipRecord;
use App\Models\Series;
use App\Models\Universe;
use RuntimeException;

/**
 * serien → Series, mapped onto universes etc. via config('stvc-import.series').
 */
class SeriesImporter extends Importer
{
    public const SOURCE = 'stvcwebsite.serien';

    public function key(): string
    {
        return 'series';
    }

    public function run(ImportReport $report): void
    {
        $config = config('stvc-import.series');
        $universes = [];

        foreach ($this->legacy()->table('serien')->lazyById() as $row) {
            $this->upsertByLegacy(Series::class, self::SOURCE, $row->id, function (Series $series) use ($row, $config, &$universes) {
                $mapping = $config[$row->id] ?? throw new SkipRecord('Serie nicht in stvc-import.series');
                $universes[$mapping['universe']] ??= Universe::where('slug', $mapping['universe'])->first()
                    ?? throw new RuntimeException("Universum '{$mapping['universe']}' fehlt (StructureSeeder ausgefuehrt?).");

                $title = LegacyText::plain($row->titel);

                if ($title === null || $title === '') {
                    throw new SkipRecord('ohne Titel');
                }

                $series->fill([
                    'universe_id' => $universes[$mapping['universe']]->id,
                    'title' => $title,
                    'short_title' => $mapping['short_title'],
                    'type' => SeriesType::from($mapping['type']),
                    'sort' => $mapping['sort'],
                    'year_start' => $mapping['year_start'],
                    'year_end' => $mapping['year_end'],
                ]);

                if (! $series->exists) {
                    $series->is_visible = true;
                }
            });
        }
    }
}
