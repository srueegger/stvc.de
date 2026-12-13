<?php

namespace App\Policies;

use App\Models\ForumThread;
use App\Models\User;

/**
 * Reading, replying and moderation of a thread.
 */
class ForumThreadPolicy
{
    /** Deleted threads are invisible; merged ones stay visible (the route redirects to the target). */
    public function view(?User $user, ForumThread $thread): bool
    {
        return ! $thread->trashed() && $thread->forum->isVisibleTo($user);
    }

    /** Verified members in listed threads they see; closed threads only for moderators of the forum. */
    public function reply(User $user, ForumThread $thread): bool
    {
        if (! $user->isVerifiedMember() || $thread->trashed() || $thread->merged_into_id !== null || ! $thread->forum->isVisibleTo($user)) {
            return false;
        }

        return ! $thread->is_closed || $thread->forum->isModeratedBy($user);
    }

    /** Not for deleted threads: a stale menu must not act on them again. */
    public function moderate(User $user, ForumThread $thread): bool
    {
        return ! $thread->trashed()
            && $thread->forum->isVisibleTo($user) && $thread->forum->isModeratedBy($user);
    }
}
