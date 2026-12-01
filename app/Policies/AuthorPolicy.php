<?php

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\MasterDataPolicy;

/**
 * Authors: the team may view; chefredaktion/admin manage the profiles,
 * including the flags is_public_profile and is_anonymized.
 */
class AuthorPolicy extends MasterDataPolicy
{
    public function updateProfileFlags(User $user): bool
    {
        return $user->isEditor();
    }
}
