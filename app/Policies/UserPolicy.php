<?php

namespace App\Policies;

use App\Models\User;

/**
 * Member administration: admin only. Accounts are never created or deleted in
 * the backend (deleting means anonymizing, an action), anonymized ones are read-only.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function view(User $user, User $member): bool
    {
        return $user->hasRole('admin');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, User $member): bool
    {
        return $user->hasRole('admin') && ! $member->isAnonymized();
    }

    public function delete(User $user, User $member): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
