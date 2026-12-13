<?php

namespace App\Forum\Moderation;

use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** A moderator pins a thread to the top of its forum or unpins it. */
class PinThread
{
    public function handle(User $moderator, ForumThread $thread, bool $pinned = true): void
    {
        Gate::forUser($moderator)->authorize('moderate', $thread);

        if ($thread->is_pinned === $pinned) {
            return;
        }

        $thread->forceFill(['is_pinned' => $pinned, 'locally_modified_at' => now()])->save();

        ModerationLog::record($moderator, $pinned ? 'thread-pinned' : 'thread-unpinned', $thread, ['thread_id' => $thread->id]);
    }
}
