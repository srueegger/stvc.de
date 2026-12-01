<?php

namespace App\Policies\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Master data (universes, series): the whole team may view,
 * only chefredaktion/admin may create, change or delete.
 */
abstract class MasterDataPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isTeamMember();
    }

    public function view(User $user, Model $record): bool
    {
        return $user->isTeamMember();
    }

    public function create(User $user): bool
    {
        return $user->isEditor();
    }

    public function update(User $user, Model $record): bool
    {
        return $user->isEditor();
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->isEditor();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isEditor();
    }

    public function reorder(User $user): bool
    {
        return $user->isEditor();
    }
}
