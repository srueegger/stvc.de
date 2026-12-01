<?php

namespace App\Support;

use App\Models\LegacyId;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Maps a model to identifiers of the old system (used by the import and redirects).
 */
trait HasLegacyId
{
    /**
     * Mappings go away with a hard delete; a soft delete keeps them so a
     * re-import still finds (and does not recreate) the removed record.
     */
    public static function bootHasLegacyId(): void
    {
        $softDeletes = in_array(SoftDeletes::class, class_uses_recursive(static::class), true);

        if ($softDeletes) {
            static::forceDeleted(fn ($model) => $model->legacyIds()->delete());
        } else {
            static::deleted(fn ($model) => $model->legacyIds()->delete());
        }
    }

    public function legacyIds(): MorphMany
    {
        return $this->morphMany(LegacyId::class, 'model');
    }

    public static function findByLegacy(string $source, string|int $id): ?static
    {
        $mapping = LegacyId::query()
            ->where('source', $source)
            ->where('legacy_id', (string) $id)
            ->where('model_type', (new static)->getMorphClass())
            ->first();

        if ($mapping === null) {
            return null;
        }

        $query = static::query();

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            $query->withTrashed();
        }

        return $query->find($mapping->model_id);
    }

    /**
     * @throws UniqueConstraintViolationException if (source, legacy_id) is taken
     */
    public function assignLegacyId(string $source, string|int $id): void
    {
        $this->legacyIds()->create(['source' => $source, 'legacy_id' => (string) $id]);
    }
}
