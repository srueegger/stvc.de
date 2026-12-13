<?php

namespace App\Forum\Moderation;

use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** A moderator closes a thread (only moderators may still reply) or opens it again. */
class CloseThread
{
    public function handle(User $moderator, ForumThread $thread, bool $closed = true): void
    {
        Gate::forUser($moderator)->authorize('moderate', $thread);

        if ($thread->is_closed === $closed) {
            return;
        }

        $thread->forceFill(['is_closed' => $closed, 'locally_modified_at' => now()])->save();

        ModerationLog::record($moderator, $closed ? 'thread-closed' : 'thread-opened', $thread, ['thread_id' => $thread->id]);
    }
}
