<?php

namespace App\Policies;

use App\Models\ForumThread;
use App\Models\User;

/**
 * Reading and moderation of a thread. Replying follows in task 7.
 */
class ForumThreadPolicy
{
    /** Deleted threads are invisible; merged ones stay visible (the route redirects to the target). */
    public function view(?User $user, ForumThread $thread): bool
    {
        return ! $thread->trashed() && $thread->forum->isVisibleTo($user);
    }

    public function moderate(User $user, ForumThread $thread): bool
    {
        return $thread->forum->isVisibleTo($user) && $thread->forum->isModeratedBy($user);
    }
}
