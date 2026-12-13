<?php

namespace App\Policies;

use App\Models\Forum;
use App\Models\User;

/**
 * Reading, writing and moderation of a forum (frontend).
 * Structure maintenance in the backend (viewAny to reorder): admin only.
 */
class ForumPolicy
{
    public function view(?User $user, Forum $forum): bool
    {
        return $forum->isVisibleTo($user);
    }

    /** New threads: verified members in forums they see. */
    public function createThread(User $user, Forum $forum): bool
    {
        return $user->isVerifiedMember() && $forum->isVisibleTo($user);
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
