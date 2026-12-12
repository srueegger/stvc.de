<?php

namespace App\Policies;

use App\Models\ForumPost;
use App\Models\User;

/**
 * Reading and moderation of a post, same rules as ForumPost::scopeVisibleTo.
 * Editing, deleting and reporting own posts follow in tasks 7 and 9.
 */
class ForumPostPolicy
{
    public function view(?User $user, ForumPost $post): bool
    {
        $thread = $post->thread;

        if ($post->trashed() || $thread === null || $thread->trashed() || ! $thread->forum->isVisibleTo($user)) {
            return false;
        }

        return ! $post->is_hidden || $thread->forum->isModeratedBy($user);
    }

    public function moderate(User $user, ForumPost $post): bool
    {
        $forum = $post->thread?->forum;

        return $forum !== null && $forum->isVisibleTo($user) && $forum->isModeratedBy($user);
    }
}
