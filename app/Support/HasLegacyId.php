<?php

namespace App\Support;

use App\Models\LegacyId;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Maps a model to identifiers of the old system (used by the import and redirects).
 */
trait HasLegacyId
{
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

        return $mapping === null ? null : static::query()->find($mapping->model_id);
    }

    /**
     * @throws UniqueConstraintViolationException if (source, legacy_id) is taken
     */
    public function assignLegacyId(string $source, string|int $id): void
    {
        $this->legacyIds()->create(['source' => $source, 'legacy_id' => (string) $id]);
    }
}
