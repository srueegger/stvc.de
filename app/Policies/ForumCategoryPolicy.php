<?php

namespace App\Policies;

use App\Models\ForumCategory;
use App\Models\User;

/**
 * Forum structure in the backend: admin only.
 */
class ForumCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function view(User $user, ForumCategory $category): bool
    {
        return $user->hasRole('admin');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, ForumCategory $category): bool
    {
        return $user->hasRole('admin');
    }

    public function delete(User $user, ForumCategory $category): bool
    {
        return $user->hasRole('admin');
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function reorder(User $user): bool
    {
        return $user->hasRole('admin');
    }
}
