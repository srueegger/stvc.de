<?php

namespace App\Console\Commands;

use App\Import\ImporterRegistry;
use App\Import\Importers\Importer;
use App\Import\ImportReport;
use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('stvc:import {types?* : Zu importierende Typen (leer = alle)} {--report= : Pfad der JSON-Berichtsdatei}')]
#[Description('Importiert die Altdaten der alten STVC-Website')]
class ImportLegacy extends Command
{
    /**
     * Searchable models; indexing is suppressed during the import and caught up afterwards.
     *
     * @var list<class-string>
     */
    private const SEARCHABLE = [Episode::class, Article::class, ArchivePage::class, Character::class];

    public function handle(ImporterRegistry $registry): int
    {
        $map = $registry->map();
        $requested = $this->argument('types');
        $keys = $requested === [] ? array_keys($map) : array_values(array_unique($requested));

        foreach ($keys as $key) {
            if (! in_array($key, $registry->keys(), true)) {
                $this->error("Unbekannter Typ '{$key}'. Erlaubt: ".implode(', ', $registry->keys()));

                return self::FAILURE;
            }

            if (! isset($map[$key])) {
                $this->error("Der Importer '{$key}' ist noch nicht implementiert.");

                return self::FAILURE;
            }
        }

        // Run in the fixed registry order regardless of the argument order.
        $keys = array_values(array_filter($registry->keys(), fn (string $k) => in_array($k, $keys, true)));

        $report = new ImportReport;

        try {
            $this->runImporters($keys, $map, $report);
        } catch (Throwable $e) {
            $this->error('Import abgebrochen: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Typ', 'Angelegt', 'Aktualisiert', 'Übersprungen', 'Warnungen', 'Fehler'],
            array_map(fn (string $type, array $c) => [$type, $c['created'], $c['updated'], $c['skipped'], $c['warnings'], $c['errors']],
                array_keys($report->counts()), $report->counts()),
        );

        $path = $this->option('report') ?: storage_path('logs/import-'.date('YmdHis').'.json');
        $report->writeTo($path);
        $this->info("Bericht: {$path}");

        $this->reindex();

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $keys
     * @param  array<string, class-string<Importer>>  $map
     */
    private function runImporters(array $keys, array $map, ImportReport $report): void
    {
        $run = function () use ($keys, $map, $report): void {
            foreach ($keys as $key) {
                $this->info("Importiere {$key} ...");
                app($map[$key])->execute($report);
            }
        };

        // Nest withoutSyncingToSearch for every searchable model.
        foreach (self::SEARCHABLE as $model) {
            $inner = $run;
            $run = fn () => $model::withoutSyncingToSearch($inner);
        }

        $run();
    }

    private function reindex(): void
    {
        foreach (self::SEARCHABLE as $model) {
            $this->callSilently('scout:import', ['model' => $model]);
        }
    }
}
