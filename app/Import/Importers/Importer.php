<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use App\Import\SkipRecord;
use App\Import\UpsertResult;
use App\Import\UpsertStatus;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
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
        $this->run($report);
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
     *
     * @param  class-string<Model>  $modelClass
     * @param  callable(Model): mixed  $fill
     * @param  (callable(Model): bool)|null  $after
     */
    protected function upsertByLegacy(string $modelClass, string $source, string|int $legacyId, callable $fill, ?callable $after = null): UpsertResult
    {
        $report = $this->report ?? throw new \LogicException('Importer must be started via execute().');
        $type = $this->key();

        try {
            /** @var Model|null $model */
            $model = $modelClass::findByLegacy($source, $legacyId);

            if ($model !== null && in_array(SoftDeletes::class, class_uses_recursive($model), true) && $model->trashed()) {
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
