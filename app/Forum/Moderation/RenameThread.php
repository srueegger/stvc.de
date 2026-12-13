<?php

namespace App\Forum\Moderation;

use App\Forum\Actions\CreateThread;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** A moderator changes title and description of a thread (same rules as for a new thread). */
class RenameThread
{
    /**
     * @throws ValidationException
     */
    public function handle(User $moderator, ForumThread $thread, string $title, ?string $description): void
    {
        Gate::forUser($moderator)->authorize('moderate', $thread);

        [$title, $description] = CreateThread::titleAndDescription($title, $description);

        $thread->forceFill(['title' => $title, 'description' => $description, 'locally_modified_at' => now()])->save();

        ModerationLog::record($moderator, 'thread-renamed', $thread, ['thread_id' => $thread->id]);

        // The index holds the thread title with every post.
        // Last: an engine error must not skip the log.
        $thread->syncPostsToSearch();
    }
}
