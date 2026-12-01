<?php

namespace App\Policies;

use App\Models\Redirect;
use App\Models\User;

/**
 * Redirects are site configuration: chefredaktion/admin only.
 */
class RedirectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isEditor();
    }

    public function view(User $user, Redirect $redirect): bool
    {
        return $user->isEditor();
    }

    public function create(User $user): bool
    {
        return $user->isEditor();
    }

    public function update(User $user, Redirect $redirect): bool
    {
        return $user->isEditor();
    }

    public function delete(User $user, Redirect $redirect): bool
    {
        return $user->isEditor();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isEditor();
    }
}
