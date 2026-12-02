<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * A model mapped to identifiers of the old system, implemented via the
 * HasLegacyId trait.
 *
 * @phpstan-require-extends Model
 */
interface LegacyMapped
{
    public static function findByLegacy(string $source, string|int $id): ?static;

    /**
     * @throws UniqueConstraintViolationException if (source, legacy_id) is taken
     */
    public function assignLegacyId(string $source, string|int $id): void;
}
