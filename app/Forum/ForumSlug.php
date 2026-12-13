<?php

namespace App\Forum;

use App\Models\Forum;
use Illuminate\Support\Str;

class ForumSlug
{
    /** Path segments under /forum used by fixed routes; no forum may take them. */
    public const RESERVED = ['thema', 'beitrag', 'suche', 'abos', 'moderation', 'gelesen', 'neues-thema'];

    /**
     * A unique forum slug for $name: not reserved and not used by another forum
     * ("thema" becomes "thema-1", a taken "raumschiffe" becomes "raumschiffe-1").
     * $ignoreId is the forum being edited, whose own slug does not count as taken.
     */
    public static function for(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $base = $base === '' ? 'forum' : $base;

        $slug = $base;
        $suffix = 1;

        while (in_array($slug, self::RESERVED, true) || self::taken($slug, $ignoreId)) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    /** Whether another forum (not $ignoreId) already uses $slug. */
    public static function taken(string $slug, ?int $ignoreId = null): bool
    {
        return Forum::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }
}
