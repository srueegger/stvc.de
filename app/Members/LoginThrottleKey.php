<?php

namespace App\Members;

use Illuminate\Support\Facades\DB;
use Normalizer;

/**
 * Rate-limit key of a login identifier, folded exactly like the database compares it:
 * an email by the collation of users.email (case, accents and width ignored), a nickname
 * by the collation of users.name (case ignored, accents count, ruling P4). Every spelling
 * the database treats as the same identifier shares one key, whether an account exists
 * or not – so the lockout never tells whether an address is registered.
 *
 * The key is a hash of the collation weight: no address or nickname in the cache.
 */
final class LoginThrottleKey
{
    public const EMAIL_COLLATION = 'utf8mb4_unicode_ci';

    public const NAME_COLLATION = 'utf8mb4_uca1400_as_ci';

    public static function for(string $identifier): string
    {
        $identifier = mb_scrub($identifier, 'UTF-8');
        // Compatibility forms ("＠", "﹫") are an "@" to the email collation as well.
        $compatible = Normalizer::normalize($identifier, Normalizer::FORM_KC);
        $collation = str_contains(is_string($compatible) ? $compatible : $identifier, '@')
            ? self::EMAIL_COLLATION
            : self::NAME_COLLATION;

        $weight = DB::scalar("select hex(weight_string(convert(? using utf8mb4) collate {$collation}))", [$identifier]);

        return hash('sha256', $collation.'|'.$weight);
    }
}
