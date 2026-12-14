<?php

namespace App\Policies;

use App\Models\PollComment;
use App\Models\User;

/** Deleting a comment on a community poll: its author, admins and global moderators. */
class PollCommentPolicy
{
    public function delete(User $user, PollComment $comment): bool
    {
        if ($comment->trashed()) {
            return false;
        }

        return $user->isForumAdmin()
            || $user->isGlobalForumModerator()
            || ($comment->user_id !== null && $comment->user_id === $user->id && $user->isVerifiedMember());
    }
}
