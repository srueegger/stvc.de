<?php

namespace App\Policies;

use App\Models\ForumPost;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reading, quoting, reporting, editing and deleting own posts, and moderation; reading follows
 * the rules of ForumPost::scopeVisibleTo.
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

    /** Only visible posts (not hidden, also not for moderators), into a thread the member may reply to. */
    public function quote(User $user, ForumPost $post): bool
    {
        return ! $post->is_hidden && $this->view($user, $post) && $user->can('reply', $post->thread);
    }

    /** Verified members report a visible post of someone else (not hidden: already moderated). */
    public function report(User $user, ForumPost $post): bool
    {
        return $user->isVerifiedMember()
            && $post->author_id !== $user->id
            && ! $post->is_hidden
            && $this->view($user, $post);
    }

    /** The author edits the own posts at any time, as long as the member still sees them. */
    public function update(User $user, ForumPost $post): bool
    {
        return $post->author_id === $user->id
            && $user->isVerifiedMember()
            && $this->view($user, $post);
    }

    /**
     * The author deletes the own post only while it is the last one of the thread (nobody
     * replied since, hidden replies included); that also covers the first post of a thread with replies.
     */
    public function delete(User $user, ForumPost $post): bool
    {
        if (! $this->update($user, $post)) {
            return false;
        }

        return ! ForumPost::query()
            ->where('thread_id', $post->thread_id)
            ->whereKeyNot($post->id)
            ->where(fn (Builder $q) => $q
                ->where('created_at', '>', $post->created_at)
                ->orWhere(fn (Builder $q) => $q->where('created_at', $post->created_at)->where('id', '>', $post->id)))
            ->exists();
    }

    /** Not for deleted posts (also merged-away ones): a stale menu must not act on them again. */
    public function moderate(User $user, ForumPost $post): bool
    {
        $thread = $post->thread;

        return ! $post->trashed()
            && $thread !== null
            && ! $thread->trashed()
            && $thread->forum->isVisibleTo($user)
            && $thread->forum->isModeratedBy($user);
    }
}
