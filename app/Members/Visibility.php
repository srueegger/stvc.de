<?php

namespace App\Members;

use App\Models\User;

enum Visibility: string
{
    case Private = 'private';
    case Members = 'members';
    case Public = 'public';

    /**
     * The owner always sees everything; "members" means verified members only
     * (User::isVerifiedMember), not every signed-in account.
     */
    public function isVisibleTo(?User $viewer, User $owner): bool
    {
        if ($viewer !== null && $viewer->is($owner)) {
            return true;
        }

        return match ($this) {
            self::Private => false,
            self::Members => $viewer?->isVerifiedMember() ?? false,
            self::Public => true,
        };
    }
}
