<?php

namespace App\Members;

use App\Models\User;

/**
 * Keeps the site administrable: the last active admin can neither be anonymized
 * nor lose the role (ruling P12 addition).
 */
final class AdminGuard
{
    public static function isLastAdmin(User $user): bool
    {
        if (! $user->hasRole('admin') || $user->isAnonymized()) {
            return false;
        }

        return User::query()->role('admin')->whereNull('anonymized_at')->whereKeyNot($user->getKey())->doesntExist();
    }
}
