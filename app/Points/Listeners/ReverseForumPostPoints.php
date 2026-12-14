<?php

namespace App\Points\Listeners;

use App\Forum\Events\ForumPostDeleted;
use App\Points\PointReason;
use App\Points\Points;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Takes back the points of a deleted post: exactly what was booked. Imported posts have no
 * booking and cost the thread value once (E2); a new post that earned nothing costs nothing.
 */
class ReverseForumPostPoints implements ShouldHandleEventsAfterCommit
{
    public function handle(ForumPostDeleted $event): void
    {
        $post = $event->post;
        $fallback = null;

        if ($post->is_legacy) {
            // The thread may be deleted together with its posts.
            $fallback = $post->thread()->withTrashed()->first()?->effectivePointsPerPost();
        }

        Points::reverse($post, PointReason::ForumPost, $event->by, $fallback);
    }
}
