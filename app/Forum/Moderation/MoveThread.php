<?php

namespace App\Forum\Moderation;

use App\Forum\ForumCounters;
use App\Models\Forum;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** A moderator moves a thread into another forum that the moderator moderates as well. */
class MoveThread
{
    public const SAME_FORUM_MESSAGE = 'Das Thema ist bereits in diesem Forum.';

    /**
     * @throws ValidationException
     */
    public function handle(User $moderator, ForumThread $thread, Forum $target): void
    {
        Gate::forUser($moderator)->authorize('moderate', $thread);
        Gate::forUser($moderator)->authorize('moderate', $target);

        $from = $thread->forum;

        if ($from->is($target)) {
            throw ValidationException::withMessages(['forum' => self::SAME_FORUM_MESSAGE]);
        }

        DB::transaction(function () use ($thread, $from, $target): void {
            $thread->forceFill(['forum_id' => $target->id, 'locally_modified_at' => now()])->save();
            $thread->setRelation('forum', $target);

            ForumCounters::forum($from);
            ForumCounters::forum($target);
        });

        ModerationLog::record($moderator, 'thread-moved', $thread, [
            'thread_id' => $thread->id,
            'from_forum_id' => $from->id,
            'to_forum_id' => $target->id,
        ]);

        // The forum of the posts comes from the thread: the index needs the new forum_id.
        // Last: an engine error must not skip the log.
        $thread->syncPostsToSearch();
    }
}
