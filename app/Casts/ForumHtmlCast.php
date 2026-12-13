<?php

namespace App\Casts;

use App\Forum\ForumHtml;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Forum post body: every write through Eloquent passes ForumHtml::clean().
 * Reads return the stored HTML unchanged. Bulk inserts (import) call clean() themselves.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
class ForumHtmlCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return ForumHtml::clean((string) $value);
    }
}
