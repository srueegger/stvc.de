<?php

namespace App\Support;

use App\Models\LegacyId;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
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
        if (static::keepsLegacyIdsOnDelete()) {
            return;
        }

        $softDeletes = in_array(SoftDeletes::class, class_uses_recursive(static::class), true);

        if ($softDeletes) {
            // Same as SoftDeletes::forceDeleted(), which only exists on soft-deleting models.
            static::registerModelEvent('forceDeleted', fn ($model) => $model->legacyIds()->delete());
        } else {
            static::deleted(fn ($model) => $model->legacyIds()->delete());
        }
    }

    /**
     * Models whose import is create-only override this: the mapping stays after a delete as a
     * tombstone, so a re-import does not recreate what was removed in the new system.
     */
    public static function keepsLegacyIdsOnDelete(): bool
    {
        return false;
    }

    /** @return MorphMany<LegacyId, $this> */
    public function legacyIds(): MorphMany
    {
        return $this->morphMany(LegacyId::class, 'model');
    }

    public static function findByLegacy(string $source, string|int $id): ?static
    {
        $query = static::query();

        $mapping = LegacyId::query()
            ->where('source', $source)
            ->where('legacy_id', (string) $id)
            ->where('model_type', $query->getModel()->getMorphClass())
            ->first();

        if ($mapping === null) {
            return null;
        }

        // Same as withTrashed() on soft-deleting models; a no-op otherwise.
        return $query->withoutGlobalScope(SoftDeletingScope::class)->find($mapping->model_id);
    }

    /**
     * @throws UniqueConstraintViolationException if (source, legacy_id) is taken
     */
    public function assignLegacyId(string $source, string|int $id): void
    {
        $this->legacyIds()->create(['source' => $source, 'legacy_id' => (string) $id]);
    }
}
