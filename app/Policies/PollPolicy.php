<?php

namespace App\Policies;

use App\Community\Polls\CommunityPolls;
use App\Models\Poll;
use App\Models\User;

/** Community polls: asking (once per 7 days), changing and deleting, commenting. Forum polls follow their thread. */
class PollPolicy
{
    /** Confirmed members, not more often than every 7 days. */
    public function create(User $user): bool
    {
        return $user->isVerifiedMember() && app(CommunityPolls::class)->nextAllowedAt($user) === null;
    }

    /** The author changes the current poll as long as nobody has voted. */
    public function update(User $user, Poll $poll): bool
    {
        return $this->ownWithoutVotes($user, $poll) && $poll->isOpen();
    }

    /** The author deletes the own poll without votes; admins and global moderators any community poll. */
    public function delete(User $user, Poll $poll): bool
    {
        if ($poll->trashed() || $poll->isForumPoll()) {
            return false;
        }

        return $user->isForumAdmin() || $user->isGlobalForumModerator() || $this->ownWithoutVotes($user, $poll);
    }

    /** Only on the current poll. */
    public function comment(User $user, Poll $poll): bool
    {
        return $user->isVerifiedMember() && ! $poll->isForumPoll() && $poll->isOpen();
    }

    private function ownWithoutVotes(User $user, Poll $poll): bool
    {
        return ! $poll->trashed()
            && ! $poll->isForumPoll()
            && $poll->user_id === $user->id
            && $user->isVerifiedMember()
            && ! $poll->votes()->exists();
    }
}
