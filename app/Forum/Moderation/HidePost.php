<?php

namespace App\Forum\Moderation;

use App\Forum\ForumCounters;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A moderator hides a post (is_hidden) or shows it again. Hidden posts are visible to
 * moderators only and do not count. The first post of a thread stays visible: delete the thread instead.
 */
class HidePost
{
    public const FIRST_POST_MESSAGE = 'Den ersten Beitrag eines Themas kannst du nicht ausblenden. Lösche dafür das Thema.';

    /**
     * @throws ValidationException
     */
    public function handle(User $moderator, ForumPost $post, bool $hidden = true): void
    {
        Gate::forUser($moderator)->authorize('moderate', $post);

        /** @var ForumThread $thread policy moderate: the thread exists */
        $thread = $post->thread;

        if ($hidden && $thread->firstPost()?->is($post)) {
            throw ValidationException::withMessages(['post' => self::FIRST_POST_MESSAGE]);
        }

        if ($post->is_hidden === $hidden) {
            return;
        }

        DB::transaction(function () use ($post, $thread, $hidden): void {
            $post->forceFill(['is_hidden' => $hidden, 'locally_modified_at' => now()])->save();

            ForumCounters::thread($thread);
            ForumCounters::forum($thread->forum);
        });

        ModerationLog::record($moderator, $hidden ? 'post-hidden' : 'post-unhidden', $post, [
            'post_id' => $post->id,
            'thread_id' => $thread->id,
        ]);
    }
}
