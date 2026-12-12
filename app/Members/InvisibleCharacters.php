<?php

namespace App\Members;

use App\Search\GroupedSearch;
use Illuminate\Support\Str;

/**
 * Invisible and format characters in nicknames and login identifiers. The UCA
 * collations of users.name and users.email ignore them ("Kirk" = "Kirk\u{200B}"),
 * so they would bypass the per-identifier login limit or fake a unique nickname.
 */
final class InvisibleCharacters
{
    /**
     * Format characters (Cf: zero width space/joiners, soft hyphen, BOM, bidi marks …)
     * plus invisible letters and marks outside Cf: combining grapheme joiner, Hangul
     * fillers, Mongolian and other variation selectors, Khmer inherent vowels, tags.
     */
    public const PATTERN = '/[\p{Cf}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}\x{E0000}-\x{E0FFF}]/u';

    public static function contains(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }

    /**
     * Rate-limit key for a login identifier: invisible characters removed (the
     * collation ignores them too), then normalized like the search term, lower case.
     */
    public static function throttleKey(string $identifier): string
    {
        $stripped = preg_replace(self::PATTERN, '', mb_scrub($identifier, 'UTF-8')) ?? '';

        return Str::lower(GroupedSearch::normalize($stripped));
    }
}
