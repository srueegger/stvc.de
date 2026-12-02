<?php

namespace App\Import\Importers;

use App\Import\ImportReport;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Throwable;

abstract class Importer
{
    private ?ImportReport $report = null;

    /** Registry key, e.g. 'series'. Also used as report type. */
    abstract public function key(): string;

    abstract public function run(ImportReport $report): void;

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
     * the attributes (forceFill for workflow fields) and saves. Soft-deleted
     * matches are left alone. A failing record is reported and does not abort the run.
     *
     * @param  class-string<Model>  $modelClass
     * @param  callable(Model): mixed  $fill
     */
    protected function upsertByLegacy(string $modelClass, string $source, string|int $legacyId, callable $fill): ?Model
    {
        $report = $this->report ?? throw new \LogicException('Importer must be started via execute().');
        $type = $this->key();

        try {
            /** @var Model|null $model */
            $model = $modelClass::findByLegacy($source, $legacyId);

            if ($model !== null && in_array(SoftDeletes::class, class_uses_recursive($model), true) && $model->trashed()) {
                $report->skipped($type, 'deleted');

                return $model;
            }

            $isNew = $model === null;
            $model ??= new $modelClass;

            $fill($model);

            if (! $isNew && ! $model->isDirty()) {
                $report->skipped($type, 'unchanged');

                return $model;
            }

            DB::transaction(function () use ($model, $isNew, $source, $legacyId) {
                $model->save();

                if ($isNew) {
                    $model->assignLegacyId($source, $legacyId);
                }
            });

            $isNew ? $report->created($type) : $report->updated($type);

            return $model;
        } catch (Throwable $e) {
            $report->error($type, (string) $legacyId, $e);

            return null;
        }
    }
}
