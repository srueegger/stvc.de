<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use App\Import\Legacy\LegacyNickname;
use App\Import\Legacy\LegacyText;
use App\Import\SkipRecord;
use App\Import\UpsertResult;
use App\Import\UpsertStatus;
use App\Models\LegacyId;
use App\Support\LegacyMapped;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Base class of all legacy importers.
 *
 * Implementers must stream legacy rows with lazyById(), cursor() or chunkById()
 * and never call ->get() on big tables.
 */
abstract class Importer
{
    private ?ImportReport $report = null;

    /** Registry key, e.g. 'series'. Also used as report type. */
    abstract public function key(): string;

    abstract public function run(ImportReport $report): void;

    /**
     * Searchable models this importer touches (reindexed after the run).
     *
     * @return list<class-string<Model>>
     */
    public function searchableModels(): array
    {
        return [];
    }

    /**
     * Entry point used by the command: remembers the report for upsertByLegacy().
     */
    final public function execute(ImportReport $report): void
    {
        $this->report = $report;
        LegacyText::takeRemovedEmails();
        LegacyNickname::flush();
        // An unreadable or invalid alias list aborts the run (the command reports it, exit 1).
        LegacyNickname::aliases();
        $this->run($report);
    }

    /**
     * Warns once for $ref when LegacyText removed e-mail addresses/mailto links since the
     * last call (resets the counter). upsertByLegacy() calls it per record.
     */
    protected function warnRemovedEmails(ImportReport $report, string $ref): void
    {
        $count = LegacyText::takeRemovedEmails();

        if ($count > 0) {
            $report->warn($this->key(), $ref, "{$count} E-Mail-Adresse(n)/mailto-Link(s) entfernt");
        }
    }

    /**
     * One warning per legacy nickname without account, most frequent first. Names the
     * nickname and its frequency only, never content.
     *
     * @param  array<string, int>  $counts  decoded nickname => occurrences
     */
    protected function warnUnresolvedNicknames(ImportReport $report, array $counts, string $unit): void
    {
        arsort($counts);

        foreach ($counts as $nickname => $count) {
            $report->warn($this->key(), "nickname:{$nickname}", "Nickname ohne Konto ({$count} {$unit})");
        }
    }

    /**
     * Create-only import: what exists is never touched. Mapped and present counts as unchanged, mapped
     * but gone (removed in the new system, tombstone) as lokal_geloescht. An unmapped record that
     * $conflict() finds locally is skipped as lokal_vorhanden with a warning (legacy ref only).
     * Otherwise $fill creates it via upsertByLegacy().
     *
     * @template TModel of Model&LegacyMapped
     *
     * @param  class-string<TModel>  $modelClass
     * @param  callable(TModel): mixed  $fill
     * @param  callable(): bool  $conflict
     */
    protected function createOnly(string $modelClass, string $source, string|int $legacyId, string $legacyRef, callable $fill, callable $conflict): void
    {
        $report = $this->report ?? throw new \LogicException('Importer must be started via execute().');
        $type = $this->key();

        $mapped = LegacyId::query()
            ->where('source', $source)
            ->where('legacy_id', (string) $legacyId)
            ->where('model_type', (new $modelClass)->getMorphClass())
            ->exists();

        if ($mapped) {
            $report->skipped($type, $modelClass::findByLegacy($source, $legacyId) === null ? 'lokal_geloescht' : 'unchanged');

            return;
        }

        if ($conflict()) {
            $report->skipped($type, 'lokal_vorhanden');
            $report->warn($type, $legacyRef, 'lokal schon vorhanden, nicht importiert');

            return;
        }

        $this->upsertByLegacy($modelClass, $source, $legacyId, $fill);
    }

    protected function legacy(): Connection
    {
        return DB::connection('legacy');
    }

    /**
     * Finds the model by its legacy mapping or creates a new one, lets $fill set
     * the attributes (forceFill for workflow fields), saves, assigns the legacy id
     * and then runs $after(Model): bool in the same transaction (e.g. relation
     * syncs; returning true marks an otherwise unchanged record as updated).
     * $fill/$after may throw SkipRecord to skip the record (rolled back).
     * Soft-deleted hits are left alone ($fill/$after are not called).
     * Other exceptions are reported as error; the run continues.
     * E-mail addresses removed by LegacyText for this record (also while preparing its
     * values before this call) are reported as one warning per record.
     *
     * @template TModel of Model&LegacyMapped
     *
     * @param  class-string<TModel>  $modelClass
     * @param  callable(TModel): mixed  $fill
     * @param  (callable(TModel): bool)|null  $after
     */
    protected function upsertByLegacy(string $modelClass, string $source, string|int $legacyId, callable $fill, ?callable $after = null): UpsertResult
    {
        $report = $this->report ?? throw new \LogicException('Importer must be started via execute().');

        try {
            return $this->upsert($report, $modelClass, $source, $legacyId, $fill, $after);
        } finally {
            $prefix = 'stvcwebsite.';
            $table = str_starts_with($source, $prefix) ? substr($source, strlen($prefix)) : $source;
            $this->warnRemovedEmails($report, "{$table}:{$legacyId}");
        }
    }

    /**
     * @template TModel of Model&LegacyMapped
     *
     * @param  class-string<TModel>  $modelClass
     * @param  callable(TModel): mixed  $fill
     * @param  (callable(TModel): bool)|null  $after
     */
    private function upsert(ImportReport $report, string $modelClass, string $source, string|int $legacyId, callable $fill, ?callable $after): UpsertResult
    {
        $type = $this->key();

        try {
            $model = $modelClass::findByLegacy($source, $legacyId);

            // trashed() exists exactly on models using SoftDeletes.
            if ($model !== null && method_exists($model, 'trashed') && $model->trashed()) {
                $report->skipped($type, 'deleted');

                return new UpsertResult(UpsertStatus::Deleted, $model);
            }

            $isNew = $model === null;
            $model ??= new $modelClass;

            $status = DB::transaction(function () use ($model, $isNew, $fill, $after, $source, $legacyId) {
                $fill($model);
                $dirty = $isNew || $model->isDirty();

                if ($dirty) {
                    $model->save();
                }

                if ($isNew) {
                    $model->assignLegacyId($source, $legacyId);
                }

                $relationsChanged = $after !== null && $after($model) === true;

                if ($isNew) {
                    return UpsertStatus::Created;
                }

                return $dirty || $relationsChanged ? UpsertStatus::Updated : UpsertStatus::Unchanged;
            });
        } catch (SkipRecord $e) {
            $report->skipped($type, $e->reason);

            return new UpsertResult(UpsertStatus::Skipped);
        } catch (Throwable $e) {
            $report->error($type, (string) $legacyId, $e);

            return new UpsertResult(UpsertStatus::Failed);
        }

        match ($status) {
            UpsertStatus::Created => $report->created($type),
            UpsertStatus::Updated => $report->updated($type),
            default => $report->skipped($type, 'unchanged'),
        };

        return new UpsertResult($status, $model);
    }
}
