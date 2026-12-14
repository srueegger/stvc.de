<?php

namespace App\Points\Listeners;

use App\Forum\Events\ForumPostCreated;
use App\Points\PointReason;
use App\Points\Points;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Books the thread value for a new post (thread or reply). Runs after the commit of a
 * surrounding transaction, so a rolled back post earns nothing.
 */
class AwardForumPostPoints implements ShouldHandleEventsAfterCommit
{
    public function handle(ForumPostCreated $event): void
    {
        $post = $event->post;
        $author = $post->author;
        $thread = $post->thread;

        if ($author === null || $thread === null) {
            return;
        }

        Points::award($author, PointReason::ForumPost, $thread->effectivePointsPerPost(), $post);
    }
}
