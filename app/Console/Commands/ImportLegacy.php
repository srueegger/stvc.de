<?php

namespace App\Console\Commands;

use App\Import\ImporterRegistry;
use App\Import\Importers\Importer;
use App\Import\ImportReport;
use App\Models\ArchivePage;
use App\Models\Article;
use App\Models\Character;
use App\Models\Episode;
use App\Models\ForumPost;
use App\Support\SiteCache;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('stvc:import {types?* : Zu importierende Typen (leer = alle)} {--report= : Pfad der JSON-Berichtsdatei} {--no-reindex : Suchindex nicht neu aufbauen}')]
#[Description('Importiert die Altdaten der alten STVC-Website')]
class ImportLegacy extends Command
{
    /**
     * Searchable models; indexing is suppressed during the import and caught up afterwards.
     *
     * @var list<class-string>
     */
    private const SEARCHABLE = [Episode::class, Article::class, ArchivePage::class, Character::class, ForumPost::class];

    /**
     * Importers that rewrite bodies; images and links in them are only restored by
     * the importers in FOLLOW_UPS, which therefore always run with them (ruling AE).
     *
     * @var list<string>
     */
    private const BODY_OWNERS = ['episodes', 'articles', 'reviews', 'archive', 'files'];

    /** @var list<string> */
    private const FOLLOW_UPS = ['media', 'redirects'];

    /** Number of warning groups shown in the console summary. */
    private const SUMMARY_LIMIT = 10;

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

        if (array_intersect($keys, self::BODY_OWNERS) !== []) {
            $added = array_values(array_diff(array_filter(self::FOLLOW_UPS, fn (string $k) => isset($map[$k])), $keys));

            if ($added !== []) {
                $keys = [...$keys, ...$added];
                $this->info('Inhalte werden neu geschrieben, daher laufen auch: '.implode(', ', $added));
            }
        }

        // Run in the fixed registry order regardless of the argument order.
        $keys = array_values(array_filter($registry->keys(), fn (string $k) => in_array($k, $keys, true)));

        $report = new ImportReport;
        $path = $this->option('report') ?: storage_path('logs/import-'.date('YmdHis').'.json');
        $ran = [];
        $aborted = false;

        try {
            $this->runImporters($keys, $map, $report, $ran);
        } catch (Throwable $e) {
            $aborted = true;
            $this->error('Import abgebrochen: '.$e->getMessage());
        } finally {
            $this->table(
                ['Typ', 'Angelegt', 'Aktualisiert', 'Übersprungen', 'Warnungen', 'Fehler'],
                array_map(fn (string $type, array $c) => [$type, $c['created'], $c['updated'], $c['skipped'], $c['warnings'], $c['errors']],
                    array_keys($report->counts()), $report->counts()),
            );

            foreach ($report->metrics() as $type => $metrics) {
                foreach ($metrics as $name => $value) {
                    $this->info("{$type}: {$name} = {$value}");
                }
            }

            $summary = $report->warningSummary(self::SUMMARY_LIMIT);

            if ($summary !== []) {
                $this->info('Häufigste Warnungen (alle Einzelfälle im Bericht):');
                $this->table(['Typ', 'Anzahl', 'Meldung'], array_map(fn (array $g) => [$g['type'], $g['count'], $g['message']], $summary));
            }

            try {
                $report->writeTo($path);
                $this->info("Bericht: {$path}");
            } catch (Throwable $e) {
                $aborted = true;
                $this->error("Bericht konnte nicht geschrieben werden ({$path}): ".$e->getMessage());
            }
        }

        if (! $this->option('no-reindex')) {
            $this->reindex($ran);
        }

        return $aborted ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  list<string>  $keys
     * @param  array<string, class-string<Importer>>  $map
     * @param  list<Importer>  $ran
     */
    private function runImporters(array $keys, array $map, ImportReport $report, array &$ran): void
    {
        $run = function () use ($keys, $map, $report, &$ran): void {
            foreach ($keys as $key) {
                $this->info("Importiere {$key} ...");
                $importer = app($map[$key]);
                $ran[] = $importer;
                $importer->execute($report);
            }
        };

        // Nest withoutSyncingToSearch for every searchable model.
        foreach (self::SEARCHABLE as $model) {
            $inner = $run;
            $run = fn () => $model::withoutSyncingToSearch($inner);
        }

        // Seiten-Cache: eine Versionserhoehung am Ende des Laufs statt einer pro Datensatz.
        SiteCache::deferred($run);
    }

    /**
     * @param  list<Importer>  $ran
     */
    private function reindex(array $ran): void
    {
        $models = array_unique(array_merge(...array_map(fn (Importer $i) => $i->searchableModels(), $ran) ?: [[]]));

        foreach ($models as $model) {
            try {
                $this->callSilently('scout:import', ['model' => $model]);
            } catch (Throwable $e) {
                $this->warn("Suchindex für {$model} konnte nicht aufgebaut werden: ".$e->getMessage());
            }
        }
    }
}
