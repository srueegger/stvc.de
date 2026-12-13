<?php

namespace App\Policies;

use App\Models\Forum;
use App\Models\User;

/**
 * Reading and moderation of a forum (frontend). Creating threads follows in task 7.
 * Structure maintenance in the backend (viewAny to reorder): admin only.
 */
class ForumPolicy
{
    public function view(?User $user, Forum $forum): bool
    {
        return $forum->isVisibleTo($user);
    }

    public function moderate(User $user, Forum $forum): bool
    {
        return $forum->isVisibleTo($user) && $forum->isModeratedBy($user);
    }

    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, Forum $forum): bool
    {
        return $user->hasRole('admin');
    }

    public function delete(User $user, Forum $forum): bool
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
