<?php

namespace App\Forum\Actions;

use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A member hides the authorship of all own forum posts written so far (deleted ones included)
 * and of the own threads: they show "Anonymes Mitglied". Not reversible. Posts written
 * afterwards show the nickname again; legacy posts and threads imported later are hidden by
 * the importers (users.forum_posts_anonymized_at). Quotes in posts of others stay as they are.
 * The search index holds no authors, so it needs no update.
 */
final class AnonymizeOwnPosts
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $now = now();

            // Query updates: neither touch updated_at nor fire model events (no reindex needed).
            // No locally_modified_at: the importers set author_hidden again themselves
            // (hiddenAuthors()), and legacy posts stay open to a re-conversion.
            $posts = ForumPost::withTrashed()->where('author_id', $user->id)->toBase()
                ->update(['author_hidden' => true]);
            $threads = ForumThread::withTrashed()->where('author_id', $user->id)->toBase()
                ->update(['author_hidden' => true]);

            $user->forceFill(['forum_posts_anonymized_at' => $now])->save();

            activity('forum')->causedBy($user)->performedOn($user)
                ->withProperties(['user_id' => $user->id, 'posts' => $posts, 'threads' => $threads])
                ->log('posts-anonymized');
        });
    }
}
