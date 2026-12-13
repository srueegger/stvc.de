<?php

namespace App\Forum\Moderation;

use App\Forum\Actions\PostBody;
use App\Models\ForumPost;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A moderator edits someone else's post. edited_by_id is the moderator, so the post shows
 * "Bearbeitet von der Moderation"; the import never overwrites it afterwards.
 */
class ModeratePost
{
    /**
     * @throws ValidationException
     */
    public function handle(User $moderator, ForumPost $post, ?string $body): ForumPost
    {
        Gate::forUser($moderator)->authorize('moderate', $post);

        $post->forceFill([
            'body' => PostBody::clean($body),
            'edited_at' => now(),
            'edited_by_id' => $moderator->id,
            'locally_modified_at' => now(),
        ])->save();

        ModerationLog::record($moderator, 'post-edited', $post, [
            'post_id' => $post->id,
            'thread_id' => $post->thread_id,
        ]);

        return $post;
    }
}
