<?php

namespace App\Policies;

use App\Models\Forum;
use App\Models\User;

/**
 * Reading and moderation of a forum. Creating threads follows in task 7.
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
}
