<?php

namespace App\Forum\Listeners;

use App\Forum\Events\ForumPostCreated;
use App\Models\ForumSubscription;
use App\Notifications\ForumReplyNotification;
use Illuminate\Database\Eloquent\Builder;

/**
 * Mails the subscribers of a thread about a new post, bundled: at most one mail per
 * subscription until the subscriber visits the thread again (ThreadController resets
 * notified_at). Not the author, not for hidden posts, only to verified members who still
 * see the forum and want mails (subscription and account setting).
 */
class NotifySubscribers
{
    public function handle(ForumPostCreated $event): void
    {
        $post = $event->post;
        $thread = $post->thread;

        if ($post->is_hidden || $thread === null || $thread->trashed()) {
            return;
        }

        $subscriptions = ForumSubscription::query()
            ->where('thread_id', $thread->id)
            ->where('notify_by_email', true)
            ->whereNull('notified_at')
            ->when($post->author_id !== null, fn (Builder $q) => $q->where('user_id', '!=', $post->author_id))
            ->whereHas('user', fn (Builder $user) => $user->where('forum_notifications', true))
            ->with('user')
            ->get();

        foreach ($subscriptions as $subscription) {
            $user = $subscription->user;

            if (! $user->isVerifiedMember() || ! $thread->forum->isVisibleTo($user)) {
                continue;
            }

            // Claimed atomically: of two replies in quick succession only one sends a mail.
            $claimed = ForumSubscription::query()
                ->whereKey($subscription->id)
                ->whereNull('notified_at')
                ->update(['notified_at' => now()]);

            if ($claimed === 1) {
                $user->notify(new ForumReplyNotification($post, $subscription));
            }
        }
    }
}
